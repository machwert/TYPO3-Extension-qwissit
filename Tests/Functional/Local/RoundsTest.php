<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Local;

use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Event\ResultSavedEvent;
use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Local\LocalError;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Tests\Functional\Results\RecordingDispatcher;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

require_once __DIR__ . '/../Results/ResultsTest.php';
require_once __DIR__ . '/../Support/Scene.php';

/**
 * Whole rounds of an own set, call by call as the player makes them: start, the start token (once), questions
 * without their solution, grading by numbers, repeat until right, the result with its event, exams with a clock,
 * pause and review, previews, and the rounds of two sites kept apart. Everything on a throwaway installation.
 */
final class RoundsTest extends TestCase
{
    private Scene $scene;
    private Installation $installation;
    private Env $env;
    /** @var array<string,int> */
    private array $before = [];
    /** @var list<ResultSavedEvent> */
    private array $events = [];

    public static function setUpBeforeClass(): void
    {
        Scene::boot();
    }

    protected function setUp(): void
    {
        if (Scene::folder() === 0) {
            self::markTestSkipped('needs a folder with own sets (Build/e2e/stage2.sh makes one)');
        }
        $this->before = Scene::counts();
        $this->scene = new Scene();
        $this->installation = $this->scene->installation('qwissit-functional-rounds');
        $this->env = $this->scene->env($this->installation);
        $this->events = [];
        $real = GeneralUtility::makeInstance(EventDispatcherInterface::class);
        for ($i = 0; $i < 4; $i++) {
            GeneralUtility::addInstance(EventDispatcherInterface::class, new RecordingDispatcher($real, $this->events));
        }
    }

    protected function tearDown(): void
    {
        while (GeneralUtility::makeInstance(EventDispatcherInterface::class) instanceof RecordingDispatcher) {
        }
        if (isset($this->scene)) {
            $this->scene->cleanUp();
            self::assertSame($this->before, Scene::counts(), 'rows of the site changed by the test');
        }
    }

    private function body(array $made, string $learner, array $target = [], array $more = []): array
    {
        return $more + [
            'activity' => 't3-987654',
            'learner' => $learner,
            'target' => $target + ['set' => $made['set'], 'course' => $made['course'], 'mode' => 'level', 'level' => 'easy', 'questions' => 20],
        ];
    }

    /** Start a round and open it as the player does. @return array{0:int,1:string} round, session */
    private function open(array $made, string $learner, array $target = [], array $more = []): array
    {
        $launch = Engine::launch($this->env, [], $this->body($made, $learner, $target, $more));
        $play = Engine::play($this->env, $launch['launch_token']);
        return [(int)$launch['attempt'], $play['session']];
    }

    /** Numbers of the right answers of a question in a round (the test knows the salt, the browser never does). */
    private static function rightNumbers(int $round, int $question): array
    {
        $state = Engine::round($round)['state'];
        $q = Sets::question($question);
        $alias = Engine::aliases($question, count($q['answers']), (string)$state['salt']);
        $right = [];
        foreach ($q['answers'] as $i => $answer) {
            if (!empty($answer['right'])) {
                $right[] = $alias[$i + 1];
            }
        }
        sort($right);
        return $right;
    }

    private static function wrongNumber(int $round, int $question): int
    {
        return (int)current(array_diff([1, 2, 3], self::rightNumbers($round, $question)));
    }

    private static function assertError(int $status, string $code, callable $call): void
    {
        try {
            $call();
            self::fail('no error, expected ' . $code);
        } catch (LocalError $e) {
            self::assertSame($code, $e->codeName);
            self::assertSame($status, $e->status);
        }
    }

    public function testAPracticeRoundFromStartToTheStoredResult(): void
    {
        $made = $this->scene->makeSet(['easy' => 3, 'medium' => 1], [1]);
        $learner = $this->scene->learner('practice');

        // before the first round: nothing runs, nothing known
        $idle = Engine::launch($this->env, [], $this->body($made, $learner, [], ['resume_only' => true, 'with_finished' => true]));
        self::assertSame(['attempt' => null, 'launch_token' => null, 'resumed' => false, 'progress' => ['known' => 0, 'total' => 3]], $idle);

        $launch = Engine::launch($this->env, [], $this->body($made, $learner, [], ['user' => 77]));
        self::assertSame(3, $launch['total'], 'only the questions of the level');
        self::assertFalse($launch['resumed']);
        self::assertSame(Engine::TOKEN_TTL, $launch['expires_in']);
        self::assertTrue(Engine::isLocal($launch['launch_token']));
        self::assertStringEndsWith('_qwissit/p/lms/v1/play', $launch['play_url']);
        $round = (int)$launch['attempt'];
        self::assertSame('launched', Engine::round($round)['status']);
        self::assertSame(987654, Engine::round($round)['content_uid']);
        self::assertSame(77, Engine::round($round)['fe_user']);
        // the token itself is not in the database, only its hash
        self::assertSame(0, (int)Db::one(Engine::TABLE, 'SELECT COUNT(*) FROM ' . Engine::TABLE . ' WHERE token_hash = ?', [$launch['launch_token']]));

        // asked again before playing: the same round with a new token; the older token is no longer valid
        $again = Engine::launch($this->env, [], $this->body($made, $learner));
        self::assertTrue($again['resumed']);
        self::assertSame($round, $again['attempt']);
        self::assertNotSame($launch['launch_token'], $again['launch_token']);
        self::assertError(404, 'token', fn() => Engine::play($this->env, $launch['launch_token']));

        $play = Engine::play($this->env, $again['launch_token']);
        self::assertSame('playing', $play['round']['status']);
        self::assertSame($made['set'], $play['set']['id']);
        self::assertSame($made['course'], $play['course']['id']);
        self::assertSame('Functional course', $play['course']['name']);
        $session = $play['session'];
        // a start token opens the round once
        self::assertError(404, 'token', fn() => Engine::play($this->env, $again['launch_token']));
        self::assertError(404, 'token', fn() => Engine::play($this->env, 'l1.' . str_repeat('0', 40)));
        self::assertError(404, 'token', fn() => Engine::play($this->env, 'not-local'));

        $first = Engine::question($this->env, $session, true);
        self::assertFalse($first['done']);
        self::assertSame('level', $first['mode']);
        self::assertFalse($first['trial']);
        self::assertSame(3, $first['total']);
        self::assertSame(0, $first['answered']);
        self::assertNull($first['seconds_left']);
        self::assertFalse($first['pausable']);
        self::assertSame('#CF5F30', $first['color']);
        self::assertNull($first['mosaic']);
        $ids = $first['order'];
        sort($ids);
        self::assertSame($made['questions']['easy'], $ids);
        $question = $first['question'];
        self::assertSame($first['order'][0], $question['id']);
        self::assertFalse($question['retry']);
        // the browser gets numbers and texts, nothing that tells which answer is right
        self::assertSame(['id', 't'], array_keys($question['a'][0]));
        $numbers = array_column($question['a'], 'id');
        sort($numbers);
        self::assertSame([1, 2, 3], $numbers);
        self::assertStringNotContainsString('right', (string)json_encode($first));
        self::assertStringNotContainsString('correct', (string)json_encode($first));
        self::assertStringNotContainsString('salt', (string)json_encode($first));
        $two = $made['questions']['easy'][1];
        self::assertSame($question['id'] === $two ? 2 : 1, $question['n'], 'how many answers are right');

        // answers that cannot be graded change nothing
        $current = $question['id'];
        $other = current(array_diff($made['questions']['easy'], [$current]));
        self::assertError(409, 'order', fn() => Engine::answer($this->env, $session, $other, [1]));
        self::assertError(409, 'order', fn() => Engine::answer($this->env, $session, $made['questions']['medium'][0], [1]));
        self::assertError(400, 'answer', fn() => Engine::answer($this->env, $session, $current, []));
        self::assertError(400, 'answer', fn() => Engine::answer($this->env, $session, $current, [4]));
        self::assertError(400, 'answer', fn() => Engine::answer($this->env, $session, $current, ['x', -1, 0, 1.5]));
        self::assertError(400, 'answer', fn() => Engine::answer($this->env, $session, $current, [$made['answers'][$current][0]]), 'a real uid of an answer is no number of the round');
        self::assertSame(0, Engine::question($this->env, $session)['answered']);

        // wrong at the first try: told what was right, the question comes again at the end
        $right = self::rightNumbers($round, $current);
        $wrong = Engine::answer($this->env, $session, $current, [self::wrongNumber($round, $current)]);
        self::assertFalse($wrong['correct']);
        self::assertFalse($wrong['done']);
        self::assertSame($right, $wrong['right']);
        self::assertMatchesRegularExpression('/^Because of \d+\.$/', $wrong['x']);
        self::assertSame([$current], $wrong['wrong']);
        self::assertSame([], $wrong['solved']);
        self::assertSame(1, $wrong['answered']);

        // the other two: right at once – but of two right answers one alone is not right
        $firstRight = 0;
        $answers = 1;
        for ($i = 0; $i < 2; $i++) {
            $next = Engine::question($this->env, $session)['question'];
            self::assertNotSame($current, $next['id']);
            $numbers = self::rightNumbers($round, $next['id']);
            ++$answers;
            if (count($numbers) === 2) {
                $half = Engine::answer($this->env, $session, $next['id'], [$numbers[0]]);
                self::assertFalse($half['correct'], 'one of two right answers is not right');
                self::assertSame($numbers, $half['right']);
                continue;
            }
            $answer = Engine::answer($this->env, $session, $next['id'], array_map('strval', $numbers));
            self::assertTrue($answer['correct'], 'numbers as text are taken too');
            ++$firstRight;
        }
        $grade = (int)round(100 * $firstRight / 3);
        // play to the end: everything that is queued, right
        $safety = 0;
        do {
            $state = Engine::question($this->env, $session);
            if ($state['done']) {
                break;
            }
            self::assertTrue($state['question']['retry'], 'only repeats are left');
            $answer = Engine::answer($this->env, $session, $state['question']['id'], self::rightNumbers($round, $state['question']['id']));
            self::assertTrue($answer['correct']);
            ++$answers;
        } while (!$answer['done'] && ++$safety < 10);
        self::assertTrue($answer['done']);
        self::assertContains($grade, [33, 67]);
        self::assertSame($grade, $answer['grade'], 'right at the first try of three');
        self::assertSame($firstRight, $answer['first_correct']);
        self::assertSame([], $answer['wrong']);
        self::assertCount(3, $answer['solved']);
        self::assertArrayNotHasKey('review', $answer);

        // stored once on this site, as a result of an own set, with the event
        $rows = Db::rows(Results::TABLE, 'SELECT * FROM ' . Results::TABLE . ' WHERE installation = ?', [$this->installation->uid()]);
        self::assertCount(1, $rows);
        self::assertSame([Results::SOURCE_LOCAL, $round, 't3-987654', 987654, $learner, 77, $made['set'], $made['course'], 'easy', $grade, $firstRight, 3],
            [(int)$rows[0]['source'], (int)$rows[0]['attempt_id'], $rows[0]['activity'], (int)$rows[0]['content_uid'], $rows[0]['learner'], (int)$rows[0]['fe_user'], (int)$rows[0]['set_id'], (int)$rows[0]['course_id'], $rows[0]['mode'], (int)$rows[0]['grade'], (int)$rows[0]['correct'], (int)$rows[0]['total']]);
        self::assertCount(1, $this->events);
        self::assertSame('easy', $this->events[0]->getMode());
        self::assertSame($grade, $this->events[0]->getGrade());
        self::assertSame(77, $this->events[0]->getFrontendUserId());
        self::assertSame('qwissit-functional-rounds', $this->events[0]->getSiteIdentifier());
        self::assertFalse($this->events[0]->isPassed(), 'the element is gone: no pass mark');

        // what the person knows now: every question right the last time, the first try remembered
        self::assertCount(3, Engine::knownIds($learner, $made['questions']['easy']));
        $progress = Db::rows(Engine::PROGRESS, 'SELECT question, first_correct, last_correct, answer_count FROM ' . Engine::PROGRESS . ' WHERE learner = ? ORDER BY question', [$learner]);
        self::assertCount(3, $progress);
        self::assertSame($firstRight, array_sum(array_map('intval', array_column($progress, 'first_correct'))));
        self::assertSame(3, array_sum(array_map('intval', array_column($progress, 'last_correct'))));
        self::assertSame($answers, array_sum(array_map('intval', array_column($progress, 'answer_count'))));

        // a finished round answers every further call with its result and stores nothing again
        $after = Engine::answer($this->env, $session, $current, [1]);
        self::assertTrue($after['done']);
        self::assertSame($grade, $after['grade']);
        self::assertTrue(Engine::question($this->env, $session)['done']);
        self::assertCount(1, $this->events);

        // the element confirms the result token: only for this element and this person
        $confirmed = Engine::confirm($this->env, 't3-987654', $learner, $answer['result']);
        self::assertSame(['saved' => true, 'grade' => $grade, 'message' => 'Result saved: ' . $grade . ' %', 'mode' => 'easy'], $confirmed);
        self::assertFalse(Engine::confirm($this->env, 't3-987655', $learner, $answer['result'])['saved']);
        self::assertSame('This round belongs to someone else.', Engine::confirm($this->env, 't3-987654', $this->scene->learner('other'), $answer['result'])['message']);
        self::assertSame('The result could not be read.', Engine::confirm($this->env, 't3-987654', $learner, $session)['message'], 'a session is no result token');
        self::assertSame('The result could not be read.', Engine::confirm($this->env, 't3-987654', $learner, 'l1.1.9999999999.' . str_repeat('a', 40))['message']);

        // asked for the state afterwards: the finished round and the progress
        $state = Engine::launch($this->env, [], $this->body($made, $learner, [], ['resume_only' => true, 'with_finished' => true]));
        self::assertTrue($state['finished']);
        self::assertSame($round, $state['attempt']);
        self::assertSame(['known' => 3, 'total' => 3], $state['progress']);
        $plain = Engine::launch($this->env, [], $this->body($made, $learner, [], ['resume_only' => true]));
        self::assertNull($plain['attempt'], 'without with_finished only running rounds count');

        // the next start is a new round
        $new = Engine::launch($this->env, [], $this->body($made, $learner));
        self::assertNotSame($round, $new['attempt']);
        self::assertFalse($new['resumed']);

        // export and deletion of the person
        $data = Engine::learnerData($this->installation->uid(), $learner);
        self::assertCount(2, $data['rounds']);
        self::assertCount(3, $data['progress']);
        self::assertSame(5, Engine::forgetLearner($this->installation->uid(), $learner));
        self::assertSame(['rounds' => [], 'progress' => []], Engine::learnerData($this->installation->uid(), $learner));
    }

    public function testWhatCannotStart(): void
    {
        $made = $this->scene->makeSet(['easy' => 2]);
        $learner = $this->scene->learner('refused');
        $launch = fn(array $target = [], array $more = []) => Engine::launch($this->env, [], $this->body($made, $learner, $target, $more));

        self::assertError(400, 'activity', fn() => $launch([], ['activity' => 'wp-5']));
        self::assertError(400, 'activity', fn() => $launch([], ['activity' => "t3-5\n"]));
        self::assertError(400, 'activity', fn() => $launch([], ['learner' => 'someone']));
        self::assertError(400, 'activity', fn() => $launch([], ['learner' => str_repeat('g', 64)]));
        self::assertError(404, 'set', fn() => $launch(['set' => 0]));
        self::assertError(404, 'set', fn() => $launch(['set' => 2147483000]));
        self::assertError(404, 'course', fn() => $launch(['course' => 2147483000]));
        self::assertError(400, 'target', fn() => $launch(['course' => 0]));
        self::assertError(400, 'target', fn() => $launch(['level' => 'extra']));
        self::assertError(400, 'target', fn() => $launch(['level' => '']));
        self::assertError(409, 'no_questions', fn() => $launch(['level' => 'hard']));
        // a course of another set
        $other = $this->scene->makeSet(['easy' => 1], [], 'Functional other set');
        self::assertError(404, 'course', fn() => $launch(['course' => $other['course']]));
        // a hidden set does not start
        Db::update(Sets::SET, ['hidden' => 1], ['uid' => $made['set']]);
        self::assertError(404, 'set', fn() => $launch());
        Db::update(Sets::SET, ['hidden' => 0], ['uid' => $made['set']]);
        self::assertSame(0, (int)Db::one(Engine::TABLE, 'SELECT COUNT(*) FROM ' . Engine::TABLE . ' WHERE installation = ?', [$this->installation->uid()]), 'no round was made');
        // a capital pseudonym is the same person
        $upper = $launch([], ['learner' => strtoupper($learner)]);
        self::assertSame($learner, Engine::round((int)$upper['attempt'])['learner']);
        // a round that was not opened yet answers no question
        $session = Engine::sign($this->installation, 'session', (int)$upper['attempt'], time() + 60);
        self::assertError(409, 'not_started', fn() => Engine::question($this->env, $session));
        self::assertError(409, 'not_started', fn() => Engine::answer($this->env, $session, $made['questions']['easy'][0], [1]));
        self::assertError(409, 'not_pausable', fn() => Engine::pause($this->env, $session, true));
        self::assertError(404, 'attempt', fn() => Engine::question($this->env, Engine::sign($this->installation, 'session', 2147483000, time() + 60)));
    }

    public function testPracticeOfSixTakesTheQuestionsNotKnownYetFirst(): void
    {
        $made = $this->scene->makeSet(['easy' => 8]);
        $learner = $this->scene->learner('six');
        $known = array_slice($made['questions']['easy'], 0, 4);
        foreach ($known as $id) {
            Db::insert(Engine::PROGRESS, ['learner' => $learner, 'question' => $id, 'first_correct' => 1, 'last_correct' => 1, 'answer_count' => 1, 'last_answered' => time()]);
        }
        $launch = Engine::launch($this->env, [], $this->body($made, $learner, ['questions' => 6]));
        self::assertSame(6, $launch['total']);
        $order = Engine::round((int)$launch['attempt'])['state']['order'];
        self::assertCount(4, array_diff($order, $known), 'all four unknown questions are in the round');
        self::assertCount(2, array_intersect($order, $known));
        // a size the element does not offer plays the whole level
        $all = Engine::launch($this->env, [], $this->body($made, $this->scene->learner('all'), ['questions' => 7]));
        self::assertSame(8, $all['total']);
        // a level with fewer questions than the size plays them all
        self::assertSame(8, Engine::launch($this->env, [], $this->body($made, $this->scene->learner('twenty'), ['questions' => 20]))['total']);
    }

    public function testRoundsOfTwoSitesAndTwoPeopleStayApart(): void
    {
        $made = $this->scene->makeSet(['easy' => 2]);
        $anna = $this->scene->learner('anna');
        $ben = $this->scene->learner('ben');
        [$roundAnna, $sessionAnna] = $this->open($made, $anna);
        [$roundBen] = $this->open($made, $ben);
        self::assertNotSame($roundAnna, $roundBen, 'everyone has a round of their own');

        // the same person on another element or level gets another round
        $elsewhere = Engine::launch($this->env, [], $this->body($made, $anna, [], ['activity' => 't3-987655']));
        self::assertFalse($elsewhere['resumed']);
        $preview = Engine::launch($this->env, [], $this->body($made, $anna, [], ['preview' => true]));
        self::assertFalse($preview['resumed'], 'a preview never continues a real round');

        // a second site of the same TYPO3: its tokens do not open rounds of the first one
        $otherSite = $this->scene->installation('qwissit-functional-rounds-b');
        $otherEnv = $this->scene->env($otherSite);
        self::assertError(401, 'session_token', fn() => Engine::question($otherEnv, $sessionAnna));
        $forged = Engine::sign($otherSite, 'session', $roundAnna, time() + 60);
        self::assertError(404, 'attempt', fn() => Engine::question($otherEnv, $forged), 'signed by the other site, but the round is not its own');
        self::assertError(401, 'session_token', fn() => Engine::question($this->env, $forged));
        $token = Engine::launch($this->env, [], $this->body($made, $this->scene->learner('carl')))['launch_token'];
        self::assertError(404, 'token', fn() => Engine::play($otherEnv, $token));
        self::assertSame('launched', Engine::round((int)Db::one(Engine::TABLE, 'SELECT MAX(uid) FROM ' . Engine::TABLE . ' WHERE installation = ?', [$this->installation->uid()]))['status'], 'the token was not used up by the other site');
        Engine::play($this->env, $token);

        // a session cannot be used as a start token or the other way round
        self::assertError(404, 'token', fn() => Engine::play($this->env, $sessionAnna));
        self::assertError(401, 'session_token', fn() => Engine::question($this->env, Engine::sign($this->installation, 'result', $roundAnna, time() + 60)));
        self::assertError(401, 'session_expired', fn() => Engine::question($this->env, Engine::sign($this->installation, 'session', $roundAnna, time() - 5)));
    }

    public function testAnExamWithClockPauseAndReview(): void
    {
        $made = $this->scene->makeSet(['easy' => 4, 'medium' => 2, 'hard' => 2]);
        $learner = $this->scene->learner('exam');
        $target = ['mode' => 'exam', 'questions' => 4, 'time_limit' => 30, 'pausable' => true, 'review' => 'right'];
        $launch = Engine::launch($this->env, [], $this->body($made, $learner, $target));
        self::assertSame(4, $launch['total']);
        $round = (int)$launch['attempt'];
        $row = Engine::round($round);
        self::assertSame(['exam', '', 1800, 1, 'right'], [$row['mode'], $row['level'], $row['time_limit_s'], $row['pausable'], $row['review_mode']]);
        self::assertSame(0, $row['deadline_at'], 'the clock starts when the player opens the round');
        // every level gives its share: 4 of 8 → 2 easy, 1 medium, 1 hard
        $order = $row['state']['order'];
        self::assertCount(2, array_intersect($order, $made['questions']['easy']));
        self::assertCount(1, array_intersect($order, $made['questions']['medium']));
        self::assertCount(1, array_intersect($order, $made['questions']['hard']));

        $session = Engine::play($this->env, $launch['launch_token'])['session'];
        $first = Engine::question($this->env, $session);
        self::assertSame('exam', $first['mode']);
        self::assertGreaterThan(1790, $first['seconds_left']);
        self::assertLessThanOrEqual(1800, $first['seconds_left']);
        self::assertTrue($first['pausable']);
        self::assertFalse($first['paused']);

        // an exam does not tell whether an answer was right
        $id = $first['question']['id'];
        $answer = Engine::answer($this->env, $session, $id, self::rightNumbers($round, $id));
        self::assertArrayNotHasKey('correct', $answer);
        self::assertArrayNotHasKey('right', $answer);
        self::assertArrayNotHasKey('x', $answer);
        self::assertFalse($answer['done']);
        self::assertSame([$id], $answer['solved'], 'answered, right or not');
        // nothing of the progress either: "known" stays empty and the answer counts only when the exam is over
        self::assertSame([], $first['known']);
        self::assertSame([], $answer['known']);
        self::assertSame([], Engine::knownIds($learner, $order), 'no progress while the exam runs');

        // pause: no question, no answer, the clock stands
        $paused = Engine::pause($this->env, $session, true);
        self::assertTrue($paused['paused']);
        self::assertFalse($paused['done']);
        $waiting = Engine::question($this->env, $session);
        self::assertArrayNotHasKey('question', $waiting);
        self::assertTrue($waiting['paused']);
        $second = Engine::round($round)['state']['queue'][0];
        self::assertError(409, 'paused', fn() => Engine::answer($this->env, $session, $second, [1]));
        // 100 seconds later the pause ends: the deadline moves by the time the clock stood
        $deadline = Engine::round($round)['deadline_at'];
        Db::execute(Engine::TABLE, 'UPDATE ' . Engine::TABLE . ' SET paused_at = paused_at - 100 WHERE uid = ?', [$round]);
        $resumed = Engine::pause($this->env, $session, false);
        self::assertFalse($resumed['paused']);
        self::assertEqualsWithDelta($deadline + 100, Engine::round($round)['deadline_at'], 2);
        self::assertGreaterThan(1780, $resumed['seconds_left']);

        // a wrong answer is not asked again in an exam
        $wrong = Engine::answer($this->env, $session, $second, [self::wrongNumber($round, $second)]);
        self::assertSame(2, $wrong['answered']);
        self::assertNotSame($second, Engine::question($this->env, $session)['question']['id']);
        self::assertFalse(Engine::question($this->env, $session)['question']['retry']);

        // the time runs out: the next call ends the exam, open questions count as wrong
        Db::update(Engine::TABLE, ['deadline_at' => time() - 1], ['uid' => $round]);
        $third = Engine::round($round)['state']['queue'][0];
        $late = Engine::answer($this->env, $session, $third, self::rightNumbers($round, $third));
        self::assertTrue($late['done']);
        self::assertTrue($late['time_up']);
        self::assertSame(25, $late['grade'], 'one of four right; the late answer does not count');
        self::assertSame(1, $late['first_correct']);
        self::assertNull($late['seconds_left']);
        self::assertFalse($late['pausable']);
        // the review as the element chose it: only the questions answered right, with the solution
        self::assertSame('right', $late['review_mode']);
        self::assertSame([], $late['known']);
        self::assertSame([$id], Engine::knownIds($learner, $order), 'the answers count for the progress at the end');
        self::assertSame(2, (int)Db::one(Engine::PROGRESS, 'SELECT COUNT(*) FROM ' . Engine::PROGRESS . ' WHERE learner = ?', [$learner]), 'the right and the wrong answer, not the late one');
        self::assertCount(1, $late['review']);
        $review = $late['review'][0];
        self::assertSame($id, $review['id']);
        self::assertTrue($review['correct']);
        self::assertSame(self::rightNumbers($round, $id), $review['chosen']);
        self::assertSame(1, array_sum(array_column($review['a'], 'c')));
        self::assertNull($review['img']);

        $rows = Db::rows(Results::TABLE, 'SELECT mode, grade, correct, total, course_id FROM ' . Results::TABLE . ' WHERE installation = ?', [$this->installation->uid()]);
        self::assertSame([['exam', 25, 1, 4, $made['course']]], array_map(static fn(array $r): array => [$r['mode'], (int)$r['grade'], (int)$r['correct'], (int)$r['total'], (int)$r['course_id']], $rows));
        self::assertCount(1, $this->events);
        self::assertSame('Result saved: 25 %', Engine::confirm($this->env, 't3-987654', $learner, $late['result'])['message']);
        // a finished exam cannot be paused, an exam of a whole set takes its share per course
        self::assertError(409, 'not_pausable', fn() => Engine::pause($this->env, $session, true));
    }

    public function testExamSettingsAndReviewModes(): void
    {
        $made = $this->scene->makeSet(['easy' => 2, 'medium' => 1]);
        // without a time limit an exam is not pausable and has no clock
        $free = Engine::launch($this->env, [], $this->body($made, $this->scene->learner('free'), ['mode' => 'exam', 'pausable' => true, 'review' => 'nonsense', 'questions' => 500, 'course' => 0]));
        self::assertSame(3, $free['total'], 'as many questions as there are');
        $row = Engine::round((int)$free['attempt']);
        self::assertSame([0, 0, 'all', 0], [$row['time_limit_s'], $row['pausable'], $row['review_mode'], $row['course_id']]);
        $session = Engine::play($this->env, $free['launch_token'])['session'];
        self::assertNull(Engine::question($this->env, $session)['seconds_left']);
        self::assertError(409, 'not_pausable', fn() => Engine::pause($this->env, $session, true));
        // the longest time limit is four hours; a negative one is none
        $long = Engine::round((int)Engine::launch($this->env, [], $this->body($made, $this->scene->learner('long'), ['mode' => 'exam', 'time_limit' => 100000]))['attempt']);
        self::assertSame(Engine::MAX_TIME_LIMIT * 60, $long['time_limit_s']);
        $none = Engine::round((int)Engine::launch($this->env, [], $this->body($made, $this->scene->learner('none'), ['mode' => 'exam', 'time_limit' => -5]))['attempt']);
        self::assertSame(0, $none['time_limit_s']);

        // review "all": every question with what was chosen; review "none": nothing
        foreach (['all' => 3, 'none' => 0] as $mode => $entries) {
            $learner = $this->scene->learner('review-' . $mode);
            [$round, $session] = $this->open($made, $learner, ['mode' => 'exam', 'review' => $mode]);
            $last = [];
            foreach (Engine::round($round)['state']['order'] as $n => $id) {
                $last = Engine::answer($this->env, $session, $id, $n === 0 ? self::rightNumbers($round, $id) : [self::wrongNumber($round, $id)]);
            }
            self::assertTrue($last['done']);
            self::assertSame(33, $last['grade']);
            self::assertSame($mode, $last['review_mode']);
            self::assertCount($entries, $last['review']);
            if ($mode === 'all') {
                self::assertSame([true, false, false], array_column($last['review'], 'correct'));
                self::assertSame([1, 2, 3], array_column($last['review'], 'n'));
                self::assertSame('Because of 0.', Sets::plain((string)Sets::question($made['questions']['easy'][0])['explanation']));
                foreach ($last['review'] as $entry) {
                    self::assertCount(1, $entry['chosen']);
                }
            }
        }
        self::assertCount(2, $this->events);
    }

    public function testAPreviewStoresNoResult(): void
    {
        $made = $this->scene->makeSet(['easy' => 1]);
        $learner = $this->scene->learner('editor');
        [$round, $session] = $this->open($made, $learner, [], ['preview' => true]);
        $id = $made['questions']['easy'][0];
        $answer = Engine::answer($this->env, $session, $id, self::rightNumbers($round, $id));
        self::assertTrue($answer['done']);
        self::assertSame(100, $answer['grade']);
        self::assertSame(0, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE . ' WHERE installation = ?', [$this->installation->uid()]));
        self::assertSame([], $this->events);
        $confirmed = Engine::confirm($this->env, 't3-987654', $learner, $answer['result']);
        self::assertFalse($confirmed['saved']);
        self::assertTrue($confirmed['preview']);
        self::assertSame(100, $confirmed['grade']);
    }

    public function testAQuestionThatIsGoneLeavesTheRoundAndCountsAsRight(): void
    {
        $made = $this->scene->makeSet(['easy' => 2]);
        $learner = $this->scene->learner('gone');
        [$round, $session] = $this->open($made, $learner);
        $first = Engine::question($this->env, $session)['question']['id'];
        $second = current(array_diff($made['questions']['easy'], [$first]));
        // the editor deletes the current question while the round runs
        Db::update(Sets::QUESTION, ['deleted' => 1], ['uid' => $first]);
        $next = Engine::question($this->env, $session);
        self::assertSame($second, $next['question']['id']);
        self::assertSame(1, $next['answered']);
        // and the last one too: the round ends by itself
        Db::update(Sets::QUESTION, ['deleted' => 1], ['uid' => $second]);
        $end = Engine::question($this->env, $session);
        self::assertTrue($end['done']);
        self::assertSame(100, $end['grade']);
        self::assertSame('finished', Engine::round($round)['status']);
        self::assertCount(1, $this->events);
    }

    public function testTheCommandEndsExamsWhoseTimeIsUpAndRemovesOldUnfinishedRounds(): void
    {
        $made = $this->scene->makeSet(['easy' => 2]);
        [$exam] = $this->open($made, $this->scene->learner('late'), ['mode' => 'exam', 'time_limit' => 1]);
        [$paused, $pausedSession] = $this->open($made, $this->scene->learner('paused'), ['mode' => 'exam', 'time_limit' => 1, 'pausable' => true]);
        Engine::pause($this->env, $pausedSession, true);
        [$running] = $this->open($made, $this->scene->learner('running'), ['mode' => 'exam', 'time_limit' => 1]);
        Db::update(Engine::TABLE, ['deadline_at' => time() - 10], ['uid' => $exam]);
        Db::update(Engine::TABLE, ['deadline_at' => time() - 10], ['uid' => $paused]);
        self::assertTrue(Engine::round($exam)['time_up']);
        self::assertFalse(Engine::round($paused)['time_up'], 'a paused clock does not run out');
        self::assertFalse(Engine::round($running)['time_up']);

        // rounds of the test system itself are not touched by the test: the command is run only if none is waiting
        $mine = '(' . implode(',', [$exam, $paused, $running]) . ')';
        $foreign = (int)Db::one(Engine::TABLE, 'SELECT COUNT(*) FROM ' . Engine::TABLE . " WHERE status = 'playing' AND deadline_at > 0 AND paused_at = 0 AND deadline_at <= ? AND uid NOT IN " . $mine, [time()]);
        if ($foreign === 0) {
            self::assertSame(1, Engine::expire());
            self::assertSame(0, Engine::expire(), 'ended once');
        } else {
            Engine::finish(Engine::round($exam));
        }
        self::assertSame('finished', Engine::round($exam)['status']);
        self::assertSame(0, Engine::round($exam)['grade']);
        self::assertSame('playing', Engine::round($paused)['status']);
        self::assertSame('playing', Engine::round($running)['status']);
        self::assertCount(1, $this->events);
        // ended twice at the same moment (command and last answer): one result
        Engine::finish(Engine::round($exam));
        self::assertSame(1, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE . ' WHERE installation = ?', [$this->installation->uid()]));
        self::assertCount(1, $this->events);

        // unfinished rounds go after 30 days, finished ones stay
        $old = time() - (Engine::KEEP_DAYS + 1) * 86400;
        Db::update(Engine::TABLE, ['created_at' => $old], ['uid' => $exam]);
        Db::update(Engine::TABLE, ['created_at' => $old], ['uid' => $paused]);
        $foreignOld = (int)Db::one(Engine::TABLE, 'SELECT COUNT(*) FROM ' . Engine::TABLE . " WHERE status <> 'finished' AND created_at < ? AND uid NOT IN " . $mine, [time() - Engine::KEEP_DAYS * 86400]);
        if ($foreignOld === 0) {
            self::assertSame(1, Engine::clean());
            self::assertNull(Db::row(Engine::TABLE, 'SELECT uid FROM ' . Engine::TABLE . ' WHERE uid = ?', [$paused]));
        }
        self::assertNotNull(Db::row(Engine::TABLE, 'SELECT uid FROM ' . Engine::TABLE . ' WHERE uid = ?', [$exam]), 'a finished round is kept');
        self::assertNotNull(Db::row(Engine::TABLE, 'SELECT uid FROM ' . Engine::TABLE . ' WHERE uid = ?', [$running]));
    }

    public function testARoundFollowsTheLanguageOfThePage(): void
    {
        $made = $this->scene->makeSet(['easy' => 1]);
        $learner = $this->scene->learner('language');
        // a language the site does not have: the original
        $launch = Engine::launch($this->env, [], $this->body($made, $learner, [], ['locale' => '4711']));
        self::assertSame(0, Engine::round((int)$launch['attempt'])['language']);
        self::assertContains($launch['locale'], ['de', 'en', 'es', 'fr', 'hi', 'zh']);
        self::assertSame(0, Engine::round((int)Engine::launch($this->env, [], $this->body($made, $this->scene->learner('l2'), [], ['locale' => '-1']))['attempt'])['language']);
        self::assertSame(0, Engine::round((int)Engine::launch($this->env, [], $this->body($made, $this->scene->learner('l3'), [], ['locale' => '1; DROP']))['attempt'])['language']);
        // a translation of the question is played in its language, graded by the answers of the original
        // @extensionScannerIgnoreLine weak match by name only: SiteLanguage::getLanguageId()
        $languages = array_values(array_filter(Scene::site()->getLanguages(), static fn($l): bool => $l->getLanguageId() > 0));
        if ($languages !== []) {
            // @extensionScannerIgnoreLine
            $languageId = $languages[0]->getLanguageId();
            $question = $made['questions']['easy'][0];
            $this->scene->made(Sets::QUESTION, Db::insert(Sets::QUESTION, ['pid' => Scene::folder(), 'sys_language_uid' => $languageId, 'l10n_parent' => $question, 'parentid' => $made['course'], 'question' => 'Übersetzte Frage?', 'level' => 'easy', 'tstamp' => time(), 'crdate' => time()]));
            $again = Engine::launch($this->env, [], $this->body($made, $learner, [], ['locale' => (string)$languageId]));
            self::assertTrue($again['resumed'], 'the same round, continued on the page of the other language');
            self::assertSame($languageId, Engine::round((int)$again['attempt'])['language']);
            $session = Engine::play($this->env, $again['launch_token'])['session'];
            $shown = Engine::question($this->env, $session);
            self::assertSame('Übersetzte Frage?', $shown['question']['q']);
            self::assertCount(3, $shown['question']['a'], 'answers without a translation show the original');
        }
    }
}
