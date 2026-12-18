<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Http;

use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Http\Endpoints;
use Makewert\Qwissit\Http\Proxy;
use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Local\Player;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

require_once __DIR__ . '/../Support/Scene.php';

/**
 * The addresses the script of the element and the player call, on an element with an own set: what the script may
 * ask for (pane, start, result, course, overview), who gets an answer (guests with a cookie, frontend users,
 * editors as a preview, nobody on hidden or restricted elements), and the proxy that plays the round – all on a
 * throwaway installation, a page and elements the test makes and removes.
 */
final class EndpointsTest extends TestCase
{
    private Scene $scene;
    private Installation $installation;
    /** @var array<string,int> */
    private array $before = [];
    private array $made = [];
    private int $page = 0;

    public static function setUpBeforeClass(): void
    {
        Scene::boot();
    }

    protected function setUp(): void
    {
        if (Scene::folder() === 0) {
            self::markTestSkipped('needs a folder with own sets (Build/e2e/stage2.sh makes one)');
        }
        $this->before = Scene::counts() + ['pages' => (int)Db::one('pages', 'SELECT COUNT(*) FROM pages'), 'tt_content' => (int)Db::one('tt_content', 'SELECT COUNT(*) FROM tt_content')];
        $this->scene = new Scene();
        $this->installation = $this->scene->installation('qwissit-functional-http');
        $this->made = $this->scene->makeSet(['easy' => 2, 'medium' => 1]);
        $this->page = $this->scene->page();
    }

    protected function tearDown(): void
    {
        Scene::logIn(0);
        if (isset($this->scene)) {
            $this->scene->cleanUp();
            $after = Scene::counts() + ['pages' => (int)Db::one('pages', 'SELECT COUNT(*) FROM pages'), 'tt_content' => (int)Db::one('tt_content', 'SELECT COUNT(*) FROM tt_content')];
            self::assertSame($this->before, $after, 'rows of the site changed by the test');
        }
    }

    private function element(array $flex = [], array $fields = []): int
    {
        return $this->scene->element($this->page, $flex + ['set' => 'l:' . $this->made['set'], 'scope' => 'course', 'course' => $this->made['course'], 'guests' => 1, 'pass' => 80], $fields);
    }

    /**
     * A call of the element's script as a visitor (no backend session).
     *
     * @return array{0:int,1:array,2:array<string,string>} status, JSON, cookies set
     */
    private function call(string $route, array $body, array $cookies = [], bool $visitor = true): array
    {
        $run = function () use ($route, $body, $cookies): array {
            $env = $this->scene->env($this->installation, Scene::request('POST', Scene::languagePath() . '_qwissit/api/' . $route, ['cookies' => $cookies, 'server' => ['REMOTE_ADDR' => '192.0.2.77']]));
            $endpoints = new Endpoints($env, $body);
            [$status, $json] = $endpoints->handle($route);
            return [$status, $json, $endpoints->cookies];
        };
        return $visitor ? Scene::asVisitor($run) : $run();
    }

    /** A call of the player through the proxy. */
    private function proxy(string $method, string $path, array $o = []): ResponseInterface
    {
        return Scene::asVisitor(function () use ($method, $path, $o): ResponseInterface {
            $env = $this->scene->env($this->installation, Scene::request($method, Scene::languagePath() . '_qwissit/p' . $path, $o));
            return (new Proxy($env))->handle($method, $path);
        });
    }

    private function json(string $path, array $body): array
    {
        $response = $this->proxy('POST', $path, ['body' => (string)json_encode($body), 'headers' => ['Content-Type' => 'application/json']]);
        return [$response->getStatusCode(), json_decode((string)$response->getBody(), true), $response];
    }

    private static function rightNumbers(int $round, int $question): array
    {
        $q = Sets::question($question);
        $alias = Engine::aliases($question, count($q['answers']), (string)Engine::round($round)['state']['salt']);
        $right = [];
        foreach ($q['answers'] as $i => $answer) {
            if (!empty($answer['right'])) {
                $right[] = $alias[$i + 1];
            }
        }
        sort($right);
        return $right;
    }

    public function testAGuestPlaysARoundFromTheStartScreenToTheSavedResult(): void
    {
        $uid = $this->element();
        $ask = ['post' => $this->page, 'uid' => (string)$uid];

        // the start screen: no cookie yet, nothing is made for a visitor who only looks
        [$status, $pane, $cookies] = $this->call('pane', $ask + ['mode' => 'easy']);
        self::assertSame(200, $status);
        self::assertSame([], $cookies);
        self::assertSame('easy', $pane['mode']);
        self::assertFalse($pane['preview']);
        self::assertSame('', $pane['note']);
        self::assertStringEndsWith('_qwissit/p/lms/v1/play', $pane['play']);
        self::assertStringContainsString('data-qw-start="easy"', $pane['html']);
        self::assertStringContainsString('Easy · 2 questions', $pane['html']);
        self::assertStringContainsString('Passed from 80 %.', $pane['html']);
        self::assertArrayNotHasKey('token', $pane);
        // without a mode: the first level that has questions
        self::assertSame('easy', $this->call('pane', $ask)[1]['mode']);
        self::assertSame('exam', $this->call('pane', $ask + ['mode' => 'exam'])[1]['mode']);

        // start: the guest gets a cookie and the round its start token
        [$status, $start, $cookies] = $this->call('start', $ask + ['mode' => 'easy']);
        self::assertSame(200, $status);
        // the random value of the guest and the signature of this site
        self::assertMatchesRegularExpression('/^[a-f0-9]{96}$/', $cookies[Endpoints::GUEST_COOKIE] ?? '');
        $guest = substr($cookies[Endpoints::GUEST_COOKIE], 0, 64);
        self::assertTrue(Engine::isLocal($start['token']));
        self::assertFalse($start['review']);
        self::assertStringContainsString('<iframe class="qw-frame" id="qw-player-' . $uid . '-easy"', $start['html']);
        self::assertStringContainsString('sandbox="allow-scripts"', $start['html']);
        self::assertStringNotContainsString('allow-same-origin', $start['html']);
        $round = (int)Db::one(Engine::TABLE, 'SELECT MAX(uid) FROM ' . Engine::TABLE . ' WHERE installation = ?', [$this->installation->uid()]);
        $row = Engine::round($round);
        self::assertSame('t3-' . $uid, $row['activity']);
        self::assertSame(0, $row['fe_user']);
        self::assertSame(0, $row['preview']);
        self::assertSame(2, $row['total']);
        // the pseudonym is made from the cookie with the salt of the site: the cookie itself is stored nowhere
        self::assertNotSame($guest, $row['learner']);
        self::assertSame((new \Makewert\Qwissit\Api\Client($this->installation))->learnerGuest($guest), $row['learner']);

        // the pane of the same guest shows the running round, another guest the start screen
        [, $running] = $this->call('pane', $ask + ['mode' => 'easy'], $cookies);
        self::assertTrue(Engine::isLocal($running['token']));
        self::assertNotSame($start['token'], $running['token'], 'a fresh start token; the older one is used up');
        [, $stranger] = $this->call('pane', $ask + ['mode' => 'easy'], [Endpoints::GUEST_COOKIE => str_repeat('ab', 32)]);
        self::assertSame('', $stranger['token']);
        [, $forged] = $this->call('pane', $ask + ['mode' => 'easy'], [Endpoints::GUEST_COOKIE => 'not-a-cookie']);
        self::assertArrayNotHasKey('token', $forged);
        // a value with a wrong signature is no guest of this site
        [, $unsigned, $none] = $this->call('pane', $ask + ['mode' => 'easy'], [Endpoints::GUEST_COOKIE => $guest . str_repeat('0', 32)]);
        self::assertArrayNotHasKey('token', $unsigned);
        self::assertSame([], $none);
        // a cookie of an older version (the value alone) stays the same guest and gets its signature
        [, $old, $renewed] = $this->call('pane', $ask + ['mode' => 'easy'], [Endpoints::GUEST_COOKIE => $guest]);
        self::assertTrue(Engine::isLocal($old['token']));
        self::assertSame($cookies[Endpoints::GUEST_COOKIE], $renewed[Endpoints::GUEST_COOKIE] ?? '');
        // (that call made a fresh start token again)
        $running = $old;

        // the player opens the round through the proxy: a page closed off from this site
        $page = $this->proxy('POST', '/lms/v1/play', ['parsed' => ['token' => $running['token'], 'theme' => 'dark', 'accent' => '#123456', 'base' => 'https://evil.example/']]);
        self::assertSame(200, $page->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $page->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $page->getHeaderLine('Cache-Control'));
        self::assertSame('no-referrer', $page->getHeaderLine('Referrer-Policy'));
        self::assertSame('noindex', $page->getHeaderLine('X-Robots-Tag'));
        $policy = $page->getHeaderLine('Content-Security-Policy');
        self::assertStringContainsString("default-src 'none'", $policy);
        self::assertStringContainsString('sandbox allow-scripts', $policy);
        self::assertStringNotContainsString('allow-same-origin', $policy);
        self::assertMatchesRegularExpression('#frame-ancestors https://[a-z0-9.\-]+;#', $policy);
        $html = (string)$page->getBody();
        self::assertStringContainsString('data-mode="lms"', $html);
        self::assertStringContainsString('data-theme="dark"', $html);
        self::assertStringContainsString('data-accent="#123456"', $html);
        self::assertStringContainsString('data-color="#CF5F30"', $html);
        self::assertStringContainsString('data-title="Functional course"', $html);
        self::assertStringNotContainsString('evil.example', $html, 'where the player loads from is never taken from the form');
        self::assertStringNotContainsString('qwissit.com', $html, 'nothing of an own set comes from Qwissit');
        self::assertSame(1, preg_match('/data-session="(l1\.[0-9a-f.]+)"/', $html, $m));
        $session = $m[1];
        // the files the page names are files of the extension, with their hash in the address
        self::assertSame(1, preg_match('#<script src="([^"]*)/local/widget/v1/qwissit-widget\.js\?v=l([a-f0-9]+)">#', $html, $script));
        self::assertSame(Player::manifest()['qwissit-widget.js'], $script[2]);
        // the start token is used up; the page says so instead of playing
        $used = $this->proxy('POST', '/lms/v1/play', ['parsed' => ['token' => $running['token']]]);
        self::assertSame(404, $used->getStatusCode());
        self::assertStringContainsString('class="lms-notice" data-error="token"', (string)$used->getBody());
        self::assertStringContainsString('sandbox allow-scripts', $used->getHeaderLine('Content-Security-Policy'));

        // calls of the round: JSON only, a session only
        [$status, $question, $response] = $this->json('/lms/v1/question', ['session' => $session, 'mosaic' => 1, 'base' => 'x']);
        self::assertSame(200, $status);
        self::assertSame('application/json; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('*', $response->getHeaderLine('Access-Control-Allow-Origin'), 'the sandboxed player has no origin');
        self::assertSame(2, $question['total']);
        self::assertSame('#CF5F30', $question['color']);
        self::assertSame(400, $this->proxy('POST', '/lms/v1/question', ['body' => 'session=' . $session])->getStatusCode());
        self::assertSame(400, $this->json('/lms/v1/question', ['mosaic' => 1])[0]);
        self::assertSame(400, $this->json('/lms/v1/question', ['session' => 'l1.<script>'])[0]);
        self::assertSame(400, $this->proxy('POST', '/lms/v1/question', ['body' => '{"session":"' . str_repeat('a', 70000) . '"}'])->getStatusCode());
        [$status, $bad] = $this->json('/lms/v1/question', ['session' => 'l1.1.9999999999.' . str_repeat('a', 40)]);
        self::assertSame([401, 'session_token'], [$status, $bad['error']]);
        [$status, $unknown] = $this->json('/lms/v1/report', ['session' => $session, 'question' => 1, 'reason' => 'typo']);
        self::assertSame([404, 'not_found'], [$status, $unknown['error']], 'questions of an own set are not reported to Qwissit');

        // both questions right at once
        $answer = [];
        for ($i = 0; $i < 2; $i++) {
            [, $question] = $this->json('/lms/v1/question', ['session' => $session]);
            $id = $question['question']['id'];
            [$status, $answer] = $this->json('/lms/v1/answer', ['session' => $session, 'question' => $id, 'answers' => self::rightNumbers($round, $id), 'right' => 'x']);
            self::assertSame(200, $status);
            self::assertTrue($answer['correct']);
        }
        self::assertTrue($answer['done']);
        self::assertSame(100, $answer['grade']);

        // the script hands the signed result to the site: saved for this guest, with the stamp of the pass mark
        [$status, $result] = $this->call('result', $ask + ['token' => $answer['result']], $cookies);
        self::assertSame(200, $status);
        self::assertSame(['saved' => true, 'grade' => 100, 'message' => 'Result saved: 100 %', 'mode' => 'easy', 'passed' => true], $result);
        self::assertSame(1, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE . ' WHERE installation = ? AND source = ?', [$this->installation->uid(), Results::SOURCE_LOCAL]));
        // not for someone else, not without a token, not with a session
        [, $other] = $this->call('result', $ask + ['token' => $answer['result']], [Endpoints::GUEST_COOKIE => str_repeat('cd', 32)]);
        self::assertFalse($other['saved']);
        self::assertNull($other['passed']);
        self::assertFalse($this->call('result', $ask + ['token' => $answer['result']])[1]['saved'], 'no cookie: nobody');
        self::assertFalse($this->call('result', $ask, $cookies)[1]['saved']);
        self::assertFalse($this->call('result', $ask + ['token' => str_repeat('a', 4001)], $cookies)[1]['saved']);
        self::assertFalse($this->call('result', $ask + ['token' => $session], $cookies)[1]['saved']);

        // afterwards the pane shows the finished round with its result and the way to see the animation again
        [, $done] = $this->call('pane', $ask + ['mode' => 'easy'], $cookies);
        self::assertTrue($done['review']);
        self::assertTrue($done['passed']);
        self::assertStringContainsString('Easy done · 100 %', $done['html']);
        self::assertStringContainsString('<span class="qw-pass">Passed</span>', $done['html']);
        self::assertStringContainsString('<dialog class="qw-review">', $done['html']);
        self::assertStringContainsString('data-qw-review', $done['html']);
        self::assertTrue(Engine::isLocal($done['token']));
        // the medium level of the same person is untouched
        [, $medium] = $this->call('pane', $ask + ['mode' => 'medium'], $cookies);
        self::assertSame('', $medium['token']);
        self::assertStringContainsString('Medium · 1 question', $medium['html']);
    }

    public function testWhatTheScriptCannotAskFor(): void
    {
        $uid = $this->element();
        $ask = ['post' => $this->page, 'uid' => (string)$uid];
        self::assertSame(200, $this->call('pane', $ask)[0]);
        foreach ([
            'an unknown mode' => [400, 'pane', $ask + ['mode' => 'everything']],
            'start of a level without questions' => [400, 'start', $ask + ['mode' => 'hard']],
            'start of extra (own sets have three levels)' => [400, 'start', $ask + ['mode' => 'extra']],
            'start of a trial (own sets need no licence)' => [400, 'start', $ask + ['mode' => 'trial']],
            'start without a mode' => [400, 'start', $ask],
            'start of an unknown mode' => [400, 'start', $ask + ['mode' => 'EASY']],
            'the learning page through Qwissit' => [400, 'learning', $ask],
            'no page' => [400, 'pane', ['uid' => (string)$uid]],
            'no element' => [400, 'pane', ['post' => $this->page]],
            'uid with a line end' => [400, 'pane', ['post' => $this->page, 'uid' => $uid . "\n"]],
            'uid that is no number' => [400, 'pane', ['post' => $this->page, 'uid' => $uid . ' OR 1=1']],
            'uid 0' => [400, 'pane', ['post' => $this->page, 'uid' => '0']],
            'another page' => [404, 'pane', ['post' => Scene::site()->getRootPageId(), 'uid' => (string)$uid]],
            'an element that does not exist' => [404, 'pane', ['post' => $this->page, 'uid' => '2147483000']],
            'a course in a course element' => [404, 'pane', ['post' => $this->page, 'uid' => $uid . 'c' . $this->made['course']]],
            'course of an element that is no set element' => [404, 'course', $ask + ['course' => (string)$this->made['course']]],
            'overview of an element that is no set element' => [404, 'overview', $ask],
            'an unknown route' => [404, 'everything', $ask],
        ] as $name => [$expected, $route, $body]) {
            [$status, $json] = $this->call($route, $body);
            self::assertSame($expected, $status, $name);
            self::assertSame(['code' => 'qwissit', 'data' => ['status' => $expected]], ['code' => $json['code'], 'data' => $json['data']], $name);
            self::assertArrayNotHasKey('html', $json, $name);
        }
        // a page from the page cache may ask for a mode the set no longer offers (a level whose questions went, the
        // trial after a licence came): the pane answers with the start screen of what runs now
        foreach (['hard', 'extra', 'trial'] as $mode) {
            [$status, $json] = $this->call('pane', $ask + ['mode' => $mode]);
            self::assertSame([200, 'easy'], [$status, $json['mode']], $mode);
            self::assertStringContainsString('data-qw-start="easy"', $json['html'], $mode);
        }
        self::assertSame(0, (int)Db::one(Engine::TABLE, 'SELECT COUNT(*) FROM ' . Engine::TABLE . ' WHERE installation = ?', [$this->installation->uid()]), 'no round was made');
    }

    public function testOnlyWhoMaySeeTheElementGetsAnAnswer(): void
    {
        $ask = fn(int $uid): array => ['post' => $this->page, 'uid' => (string)$uid, 'mode' => 'easy'];
        $hidden = $this->element([], ['hidden' => 1]);
        $later = $this->element([], ['starttime' => time() + 3600]);
        $over = $this->element([], ['endtime' => time() - 3600]);
        $members = $this->element([], ['fe_group' => '2147483001']);
        $anyLogin = $this->element([], ['fe_group' => '-2']);
        $deleted = $this->element([], ['deleted' => 1]);
        $text = $this->element([], ['CType' => 'text']);
        $draft = $this->element([], ['t3ver_wsid' => 1, 't3ver_state' => 1]);
        $open = $this->element();
        foreach (['a version in a workspace' => $draft, 'hidden' => $hidden, 'not yet' => $later, 'over' => $over, 'for a group' => $members, 'for logged-in users' => $anyLogin, 'deleted' => $deleted, 'another kind of element' => $text] as $name => $uid) {
            self::assertSame(404, $this->call('pane', $ask($uid))[0], $name);
            self::assertSame(404, $this->call('start', $ask($uid))[0], $name);
            self::assertSame(404, $this->call('result', $ask($uid) + ['token' => 'l1.x'])[0], $name);
        }
        self::assertSame(200, $this->call('pane', $ask($open))[0]);

        // a frontend user of the group
        Scene::logIn(2000000123, [2147483001]);
        self::assertSame(200, $this->call('pane', $ask($members))[0]);
        self::assertSame(200, $this->call('pane', $ask($anyLogin))[0]);
        self::assertSame(404, $this->call('pane', $ask($hidden))[0]);
        Scene::logIn(2000000124, [2147483002]);
        self::assertSame(404, $this->call('pane', $ask($members))[0], 'a user of another group');
        Scene::logIn(0);

        // the editor of the page sees the hidden element and plays a preview
        [$status, $preview] = $this->call('pane', $ask($hidden), [], false);
        self::assertSame(200, $status);
        self::assertTrue($preview['preview']);
        [$status, $start, $cookies] = $this->call('start', $ask($hidden), [], false);
        self::assertSame(200, $status);
        self::assertSame([], $cookies, 'an editor needs no guest cookie');
        self::assertTrue(Engine::isLocal($start['token']));
        $round = Engine::round((int)Db::one(Engine::TABLE, 'SELECT MAX(uid) FROM ' . Engine::TABLE . ' WHERE installation = ?', [$this->installation->uid()]));
        self::assertSame(1, $round['preview']);
        self::assertSame(0, $round['fe_user']);
        // still not on a deleted one or one of another kind
        self::assertSame(404, $this->call('pane', $ask($deleted), [], false)[0]);
        self::assertSame(404, $this->call('pane', $ask($text), [], false)[0]);

        // a hidden page: nobody but its editor
        Db::update('pages', ['hidden' => 1], ['uid' => $this->page]);
        Scene::forgetPages();
        self::assertSame(404, $this->call('pane', $ask($open))[0], 'a visitor on a hidden page');
        self::assertSame(200, $this->call('pane', $ask($open), [], false)[0], 'its editor');
        // a page for a group, a page whose time is over
        Db::update('pages', ['hidden' => 0, 'fe_group' => '2147483001'], ['uid' => $this->page]);
        Scene::forgetPages();
        self::assertSame(404, $this->call('pane', $ask($open))[0], 'a visitor on a page for a group');
        Db::update('pages', ['fe_group' => '', 'endtime' => time() - 3600], ['uid' => $this->page]);
        Scene::forgetPages();
        self::assertSame(404, $this->call('pane', $ask($open))[0], 'a visitor on a page whose time is over');
        Db::update('pages', ['endtime' => 0, 'deleted' => 1], ['uid' => $this->page]);
        Scene::forgetPages();
        self::assertSame(404, $this->call('pane', $ask($open), [], false)[0], 'a deleted page for nobody');
        Db::update('pages', ['deleted' => 0], ['uid' => $this->page]);
        Scene::forgetPages();
        self::assertSame(200, $this->call('pane', $ask($open))[0]);
    }

    public function testAnElementForUsersOnlyAsksGuestsToLogInAndKeepsTheResultOfAUser(): void
    {
        $uid = $this->element(['guests' => 0]);
        $ask = ['post' => $this->page, 'uid' => (string)$uid, 'mode' => 'easy'];
        foreach (['pane', 'start'] as $route) {
            [$status, $json, $cookies] = $this->call($route, $ask);
            self::assertSame(200, $status);
            self::assertStringContainsString('Please log in to practise', $json['html']);
            self::assertStringNotContainsString('data-qw-start', $json['html']);
            self::assertArrayNotHasKey('token', $json);
            self::assertSame([], $cookies, 'no cookie for a guest who cannot play');
        }
        // a guest cookie of another element does not help here
        [, $json] = $this->call('start', $ask, [Endpoints::GUEST_COOKIE => str_repeat('ab', 32)]);
        self::assertArrayNotHasKey('token', $json);
        self::assertSame(0, (int)Db::one(Engine::TABLE, 'SELECT COUNT(*) FROM ' . Engine::TABLE . ' WHERE installation = ?', [$this->installation->uid()]));

        // a frontend user plays: the round and the result carry the user, the pseudonym is remembered for the catch-up
        Scene::logIn(2000000123);
        [, $start, $cookies] = $this->call('start', $ask);
        self::assertSame([], $cookies);
        self::assertTrue(Engine::isLocal($start['token']));
        $learner = (new \Makewert\Qwissit\Api\Client($this->installation))->learnerUser(2000000123);
        self::assertSame(2000000123, Results::userOf($this->installation->uid(), $learner));
        $round = (int)Db::one(Engine::TABLE, 'SELECT uid FROM ' . Engine::TABLE . ' WHERE installation = ? AND learner = ?', [$this->installation->uid(), $learner]);
        self::assertSame(2000000123, Engine::round($round)['fe_user']);
        $session = Engine::play($this->scene->env($this->installation), $start['token'])['session'];
        // one right, one wrong at the first try: 50 %, below the pass mark of 80
        $first = true;
        $answer = [];
        do {
            [, $question] = $this->json('/lms/v1/question', ['session' => $session]);
            $id = $question['question']['id'];
            $right = self::rightNumbers($round, $id);
            [, $answer] = $this->json('/lms/v1/answer', ['session' => $session, 'question' => $id, 'answers' => $first ? array_values(array_diff([1, 2, 3], $right)) : $right]);
            $first = false;
        } while (empty($answer['done']));
        self::assertSame(50, $answer['grade']);
        [, $result] = $this->call('result', $ask + ['token' => $answer['result']]);
        self::assertSame([true, 50, false], [$result['saved'], $result['grade'], $result['passed']]);
        self::assertSame(2000000123, (int)Db::one(Results::TABLE, 'SELECT fe_user FROM ' . Results::TABLE . ' WHERE installation = ? AND attempt_id = ?', [$this->installation->uid(), $round]));
        [, $done] = $this->call('pane', $ask);
        self::assertFalse($done['passed']);
        self::assertStringContainsString('qw-pass qw-fail', $done['html']);
        self::assertStringContainsString('You need at least 80', $done['html']);
        // another user has nothing of it
        Scene::logIn(2000000124);
        [, $other] = $this->call('pane', $ask);
        self::assertSame('', $other['token']);
        self::assertFalse($this->call('result', $ask + ['token' => $answer['result']])[1]['saved']);
        Scene::logIn(0);
        // an element without a pass mark stamps nothing
        $free = $this->element(['pass' => 0]);
        [, $pane] = $this->call('pane', ['post' => $this->page, 'uid' => (string)$free, 'mode' => 'easy']);
        self::assertStringNotContainsString('Passed from', $pane['html']);
    }

    public function testNoMoreThanTenNewGuestsPerHourFromOneAddress(): void
    {
        $uid = $this->element();
        $ask = ['post' => $this->page, 'uid' => (string)$uid, 'mode' => 'easy'];
        $limit = (int)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['guestsPerHour'] ?? Endpoints::GUESTS_PER_HOUR);
        if ($limit <= 0) {
            // the test system switched the limit off: every guest starts
            self::assertTrue(Engine::isLocal($this->call('start', $ask)[1]['token']));
            return;
        }
        for ($i = 0; $i < $limit; $i++) {
            [, $start, $cookies] = $this->call('start', $ask);
            self::assertTrue(Engine::isLocal($start['token'] ?? ''), 'guest ' . ($i + 1));
        }
        [$status, $refused, $none] = $this->call('start', $ask);
        self::assertSame(200, $status);
        self::assertSame([], $none);
        self::assertArrayNotHasKey('token', $refused);
        self::assertStringContainsString('Too many new guests from your network.', $refused['html']);
        // a guest who has a cookie already plays on
        self::assertTrue(Engine::isLocal($this->call('start', $ask, $cookies)[1]['token']));
        // a value a script makes up is no known guest: it counts as a new one and gets nothing either
        [, $made, $none] = $this->call('start', $ask, [Endpoints::GUEST_COOKIE => hash('sha256', 'made-up')]);
        self::assertSame([], $none);
        self::assertArrayNotHasKey('token', $made);
        [, $signed] = $this->call('start', $ask, [Endpoints::GUEST_COOKIE => hash('sha256', 'made-up') . str_repeat('a', 32)]);
        self::assertArrayNotHasKey('token', $signed);
        self::assertSame($limit, (int)Db::one(Engine::TABLE, 'SELECT COUNT(*) FROM ' . Engine::TABLE . ' WHERE installation = ?', [$this->installation->uid()]));
    }

    public function testAPageAboveThatClosesItsBranchClosesTheElement(): void
    {
        // "Extend to subpages": the page of the element is open itself, a page above it is for a group only
        $above = $this->scene->page(['extendToSubpages' => 1, 'fe_group' => '987654']);
        $between = $this->scene->page(['pid' => $above]);
        $page = $this->scene->page(['pid' => $between]);
        $uid = $this->scene->element($page, ['set' => 'l:' . $this->made['set'], 'scope' => 'course', 'course' => $this->made['course'], 'guests' => 1, 'pass' => 80]);
        $ask = ['post' => $page, 'uid' => (string)$uid, 'mode' => 'easy'];
        foreach (['pane', 'start', 'learning'] as $route) {
            self::assertSame(404, $this->call($route, $ask)[0], $route . ' for a visitor');
        }
        Scene::logIn(7, [5]);
        self::assertSame(404, $this->call('pane', $ask)[0], 'a user of another group');
        Scene::logIn(7, [987654]);
        self::assertSame(200, $this->call('pane', $ask)[0], 'a user of the group');
        Scene::logIn(0);
        // the editor of the page tries it there all the same
        self::assertSame(200, $this->call('pane', $ask, [], false)[0]);
        // without "Extend to subpages" the page above says nothing about this one; hidden or out of its time it does
        foreach ([[['extendToSubpages' => 0], 200], [['fe_group' => '', 'hidden' => 1], 404], [['hidden' => 0, 'starttime' => time() + 3600], 404],
            [['starttime' => 0, 'endtime' => time() - 60], 404], [['endtime' => 0], 200]] as [$fields, $status]) {
            Db::update('pages', $fields + ['extendToSubpages' => 1], ['uid' => $above]);
            Scene::forgetPages();
            self::assertSame($status, $this->call('pane', $ask)[0], json_encode($fields));
        }
    }

    public function testASetElementOpensItsCoursesAndShowsWhatThePersonReached(): void
    {
        $uid = $this->scene->element($this->page, ['set' => 'l:' . $this->made['set'], 'scope' => 'set', 'guests' => 1, 'pass' => 0, 'setExam' => 1]);
        $ask = ['post' => $this->page, 'uid' => (string)$uid];
        $course = (string)$this->made['course'];

        [$status, $opened] = $this->call('course', $ask + ['course' => $course]);
        self::assertSame(200, $status);
        self::assertSame('Functional course', $opened['title']);
        self::assertStringContainsString('qw-block', $opened['html']);
        self::assertStringContainsString($uid . 'c' . $course, $opened['html']);
        [$status, $exam] = $this->call('course', $ask + ['course' => 'exam']);
        self::assertSame([200, 'Exam of the whole set'], [$status, $exam['title']]);
        self::assertSame(400, $this->call('course', $ask)[0]);
        self::assertSame(400, $this->call('course', $ask + ['course' => 'all'])[0]);
        self::assertSame(400, $this->call('course', $ask + ['course' => $course . "\n"])[0]);
        self::assertSame(404, $this->call('course', $ask + ['course' => '2147483000'])[0]);
        $other = $this->scene->makeSet(['easy' => 1], [], 'Functional other set');
        self::assertSame(404, $this->call('course', $ask + ['course' => (string)$other['course']])[0], 'a course of another set');
        self::assertSame(404, $this->call('pane', ['post' => $this->page, 'uid' => $uid . 'c' . $other['course'], 'mode' => 'easy'])[0]);

        // nobody yet: an empty list (as an object, also for the script)
        [$status, $overview] = $this->call('overview', $ask);
        self::assertSame(200, $status);
        self::assertEquals(new \stdClass(), $overview['courses']);

        // a guest plays the course inside the set element
        $inner = ['post' => $this->page, 'uid' => $uid . 'c' . $course, 'mode' => 'easy'];
        [, $start, $cookies] = $this->call('start', $inner);
        $round = (int)Db::one(Engine::TABLE, 'SELECT MAX(uid) FROM ' . Engine::TABLE . ' WHERE installation = ?', [$this->installation->uid()]);
        self::assertSame('t3-' . $uid . 'c' . $course, Engine::round($round)['activity']);
        $session = Engine::play($this->scene->env($this->installation), $start['token'])['session'];
        $answer = [];
        do {
            [, $question] = $this->json('/lms/v1/question', ['session' => $session]);
            $id = $question['question']['id'];
            [, $answer] = $this->json('/lms/v1/answer', ['session' => $session, 'question' => $id, 'answers' => self::rightNumbers($round, $id)]);
        } while (empty($answer['done']));
        [, $result] = $this->call('result', $inner + ['token' => $answer['result']], $cookies);
        self::assertTrue($result['saved']);
        self::assertNull($result['passed'], 'no pass mark, no stamp');
        [, $overview] = $this->call('overview', $ask, $cookies);
        self::assertEquals((object)[$course => ['easy' => 100]], $overview['courses']);
        self::assertEquals(new \stdClass(), $this->call('overview', $ask)[1]['courses'], 'another visitor sees nothing of it');

        // without the exam of the whole set there is none to open
        $plain = $this->scene->element($this->page, ['set' => 'l:' . $this->made['set'], 'scope' => 'set', 'guests' => 1, 'setExam' => 0]);
        self::assertSame(404, $this->call('course', ['post' => $this->page, 'uid' => (string)$plain, 'course' => 'exam'])[0]);
        // a set that is gone
        $gone = $this->scene->element($this->page, ['set' => 'l:2147483000', 'scope' => 'set', 'guests' => 1]);
        self::assertSame(404, $this->call('overview', ['post' => $this->page, 'uid' => (string)$gone])[0]);
        self::assertSame(404, $this->call('course', ['post' => $this->page, 'uid' => (string)$gone, 'course' => $course])[0]);
    }

    public function testFilesOfTheOwnPlayerComeFromThisSite(): void
    {
        $manifest = Player::manifest();
        self::assertArrayHasKey('qwissit-widget.js', $manifest);
        self::assertArrayHasKey('qwissit-finale.js', $manifest);
        self::assertArrayHasKey('lms-player.css', $manifest);
        $types = ['js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'ttf' => 'font/ttf', 'mp3' => 'audio/mpeg'];
        foreach ($manifest as $file => $hash) {
            self::assertFileExists(Player::dir() . $file);
            $path = str_starts_with($file, 'font/') ? '/local/widget/v1/' . $file
                : (str_starts_with($file, 'audio/') ? '/local/' . $file : (str_ends_with($file, '.css') ? '/local/pages-assets/' . $file : '/local/widget/v1/' . $file));
            self::assertSame($file, Player::file($path), 'every file of the manifest has its address');
            $response = $this->proxy('GET', $path, ['query' => ['v' => 'l' . $hash]]);
            self::assertSame(200, $response->getStatusCode(), $path);
            self::assertSame($types[pathinfo($file, PATHINFO_EXTENSION)], $response->getHeaderLine('Content-Type'), $path);
            self::assertSame('public, max-age=31536000, immutable', $response->getHeaderLine('Cache-Control'), $path);
            self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'), $path);
            self::assertSame('*', $response->getHeaderLine('Access-Control-Allow-Origin'), $path);
            self::assertSame((string)filesize(Player::dir() . $file), $response->getHeaderLine('Content-Length'), $path);
        }
        // without a version in the address a file is kept for a day only
        $plain = $this->proxy('GET', '/local/widget/v1/qwissit-widget.js');
        self::assertSame('public, max-age=86400', $plain->getHeaderLine('Cache-Control'));
        self::assertSame(file_get_contents(Player::dir() . 'qwissit-widget.js'), (string)$plain->getBody());
        self::assertSame('public, max-age=86400', $this->proxy('GET', '/local/widget/v1/qwissit-widget.js', ['query' => ['v' => '../x']])->getHeaderLine('Cache-Control'));
        self::assertSame(200, $this->proxy('HEAD', '/local/pages-assets/lms-player.css')->getStatusCode());
        foreach (['/local/manifest.json', '/local/widget/v1/other.js', '/local/widget/v1/../../../ext_emconf.php', '/local/audio/widget-nothing.mp3', '/local/', '/local/widget/v1/qwissit-widget.js/'] as $path) {
            self::assertSame(404, $this->proxy('GET', $path)->getStatusCode(), $path);
        }
        self::assertSame(404, $this->proxy('POST', '/local/widget/v1/qwissit-widget.js')->getStatusCode());
    }

    public function testAudioIsFetchedOnlySoOftenPerAddressAndHour(): void
    {
        $before = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioPerHour'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioPerHour'] = 2;
        // the count hangs on the salt of the throwaway installation: fresh in every test
        $from = fn(string $ip): Proxy => new Proxy($this->scene->env($this->installation, Scene::request('GET', Scene::languagePath() . '_qwissit/p/audio/x.mp3', ['server' => ['REMOTE_ADDR' => $ip]])));
        try {
            self::assertTrue($from('198.51.100.7')->audioFetchAllowed());
            self::assertTrue($from('198.51.100.7')->audioFetchAllowed());
            self::assertFalse($from('198.51.100.7')->audioFetchAllowed(), 'the third fetch of this address in the hour');
            self::assertTrue($from('203.0.113.7')->audioFetchAllowed(), 'another address has its own count');
            $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioPerHour'] = 0;
            self::assertTrue($from('198.51.100.7')->audioFetchAllowed(), '0 switches the limit off');
        } finally {
            if ($before === null) {
                unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioPerHour']);
            } else {
                $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioPerHour'] = $before;
            }
        }
    }

    public function testASiteThatIsNotConnectedPassesNothingOnToQwissit(): void
    {
        // files and pages of Qwissit: not found, without asking Qwissit
        foreach ([['GET', '/widget/v1/qwissit-widget.js'], ['GET', '/pages-assets/lms-player.css'], ['GET', '/question-images/x.svg'], ['GET', '/audio/x.mp3'], ['POST', '/lms/v1/learning']] as [$method, $path]) {
            self::assertSame(404, $this->proxy($method, $path)->getStatusCode(), $method . ' ' . $path);
        }
        self::assertSame(404, $this->proxy('POST', '/lms/v1/play', ['parsed' => ['token' => 'eyJhbGciOiJIUzI1NiJ9.e30.c2ln']])->getStatusCode(), 'a start token of Qwissit');
        self::assertSame(404, $this->json('/lms/v1/question', ['session' => 'eyJhbGciOiJIUzI1NiJ9.e30.c2ln'])[0], 'a session of Qwissit');
        // paths the proxy never passes
        foreach ([['GET', '/lms/v1/catalog'], ['POST', '/lms/v1/launch'], ['POST', '/lms/v1/register'], ['GET', '/backend/graphql.php'], ['GET', '/question-images/../x.png'], ['DELETE', '/lms/v1/answer']] as [$method, $path]) {
            $response = $this->proxy($method, $path);
            self::assertSame(404, $response->getStatusCode(), $method . ' ' . $path);
            self::assertSame('Not found', (string)$response->getBody());
        }
        // the preflight of a call of the sandboxed player
        $preflight = $this->proxy('OPTIONS', '/lms/v1/answer');
        self::assertSame(204, $preflight->getStatusCode());
        self::assertSame('POST', $preflight->getHeaderLine('Access-Control-Allow-Methods'));
        self::assertSame('Content-Type, Accept', $preflight->getHeaderLine('Access-Control-Allow-Headers'));
        self::assertSame(404, $this->proxy('OPTIONS', '/lms/v1/play')->getStatusCode());
    }
}
