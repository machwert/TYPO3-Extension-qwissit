<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Http;

use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Content\Access;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Frontend\PageCache;
use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Local\LocalError;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Endpoints of the element's script under <site language>/_qwissit/api/: pane, start, learning, result, course,
 * overview. The same JSON as the routes of the WordPress plugin, so the script is shared. The browser names only
 * page, uid, mode (and course); set, course and the rest are read from the saved content element.
 */
final class Endpoints
{
    /** Cookie of a guest: a random value, its pseudonym is made from it with the salt of the site. */
    public const GUEST_COOKIE = 'qwissit_guest';
    public const GUESTS_PER_HOUR = 10;
    public const MODES = ['easy', 'medium', 'hard', 'extra', 'exam', 'trial'];

    private Env $env;
    private array $body;

    /** The catalogue was fetched anew in this call (licenceGone). */
    private bool $refreshed = false;
    /** @var array<string,string> cookies for the answer */
    public array $cookies = [];

    public function __construct(Env $env, array $body)
    {
        $this->env = $env;
        $this->body = $body;
    }

    /** @return array{0:int,1:array} status, JSON */
    public function handle(string $route): array
    {
        try {
            switch ($route) {
                case 'pane':
                    return [200, $this->pane()];
                case 'start':
                    return [200, $this->start()];
                case 'learning':
                    return [200, $this->learning()];
                case 'result':
                    return [200, $this->result()];
                case 'course':
                    return [200, $this->course()];
                case 'overview':
                    return [200, $this->overview()];
            }
            return self::error(404, 'Not found.');
        } catch (EndpointError $e) {
            return self::error($e->status, $e->getMessage());
        }
    }

    public static function error(int $status, string $message): array
    {
        return [$status, ['code' => 'qwissit', 'message' => T::__($message), 'data' => ['status' => $status]]];
    }

    private function page(): int
    {
        $page = (int)($this->body['post'] ?? 0);
        $uid = (string)($this->body['uid'] ?? '');
        if ($page < 1 || !preg_match('/^[1-9]\d{0,9}(c[1-9]\d{0,9})?$/D', $uid)) {
            throw new EndpointError(400, 'Not found.');
        }
        return $page;
    }

    /** The element the call names (the one of the default language, visible to this person). */
    private function element(): array
    {
        $page = $this->page();
        $uid = (string)$this->body['uid'];
        $contentUid = (int)$uid;
        $row = Access::element($this->env, $page, $contentUid);
        $element = $row ? Settings::fromRow($row) : null;
        if ($element === null) {
            throw new EndpointError(404, 'Not found.');
        }
        return $element;
    }

    /** The block a call names, with set, course and state. */
    private function block(): array
    {
        $element = $this->element();
        $settings = Settings::find($element, (string)$this->body['uid']);
        if (!$settings || ($settings['source'] !== 'local' && !$this->env->client->isConnected())) {
            throw new EndpointError(404, 'Not found.');
        }
        [$set, $course] = Block::lookup($this->env, $settings);
        // A course of a set element must belong to the set.
        if (isset($settings['parent']) && $settings['course'] && !$course) {
            throw new EndpointError(404, 'Not available.');
        }
        $state = Block::state($set, $course);
        if ($state === null || $state === 'locked' || ($settings['course'] && !$course)) {
            throw new EndpointError(404, 'Not available.');
        }
        return [
            'settings' => $settings,
            'set' => $set,
            'course' => $course,
            'state' => $state,
            'activity' => Settings::activity($settings['uid']),
            'tabs' => Block::tabs($settings, $course, $state),
            // Editors of the page play previews: no result is saved.
            'preview' => $this->env->isEditor((int)$settings['page']),
        ];
    }

    private function setBlock(): array
    {
        $element = $this->element();
        if ($element['scope'] !== 'set' || (string)$this->body['uid'] !== $element['uid'] || ($element['source'] !== 'local' && !$this->env->client->isConnected())) {
            throw new EndpointError(404, 'Not found.');
        }
        [$set] = Block::lookup($this->env, $element);
        if (!$set || (empty($set['usable']) && empty($set['trial']))) {
            throw new EndpointError(404, 'Not available.');
        }
        return ['settings' => $element, 'set' => $set];
    }

    /** course {post, uid, course}: a course of a set element (or "exam") as an element of its own. */
    private function course(): array
    {
        $block = $this->setBlock();
        $which = (string)($this->body['course'] ?? '');
        if ($which === 'exam') {
            if (!$block['settings']['setExam'] || empty($block['set']['usable'])) {
                throw new EndpointError(404, 'Not available.');
            }
            $settings = Settings::setExam($block['settings']);
            $title = T::__('Exam of the whole set');
        } elseif (preg_match('/^[1-9]\d{0,9}$/D', $which)) {
            $course = Client::findCourse($block['set'], (int)$which);
            if (!$course) {
                throw new EndpointError(404, 'Not available.');
            }
            $settings = Settings::forCourse($block['settings'], (int)$which);
            $title = (string)$course['name'];
        } else {
            throw new EndpointError(400, 'Not available.');
        }
        return ['title' => $title, 'html' => Block::render($this->env, $settings, true)];
    }

    /** overview {post, uid}: best results of this person in the courses of a set element. */
    private function overview(): array
    {
        $block = $this->setBlock();
        $who = $this->learner($block, false);
        $courses = [];
        if ($who !== null) {
            $source = $block['settings']['source'] === 'local' ? Results::SOURCE_LOCAL : Results::SOURCE_QWISSIT;
            $courses = Results::overview($this->env->client->installation()->uid(), Settings::activity($block['settings']['uid']), $who[0], $source);
        }
        return ['courses' => (object)$courses];
    }

    private function hasMode(array $block, string $mode): bool
    {
        if ($block['state'] === 'trial') {
            return $mode === 'trial' && in_array('practise', $block['tabs'], true);
        }
        if ($mode === 'exam') {
            return in_array('exam', $block['tabs'], true);
        }
        return in_array('practise', $block['tabs'], true) && isset(Block::levels($block['course'])[$mode]);
    }

    /**
     * Pseudonym of the person: the frontend user, or a guest with the cookie. Null if the element is for users only
     * or a new guest is refused.
     *
     * @return array{0:string,1:int}|null learner, frontend user (0 = guest)
     */
    public function learner(array $block, bool $create): ?array
    {
        $client = $this->env->client;
        $userId = $this->env->userId();
        if ($userId > 0) {
            $learner = $client->learnerUser($userId);
            Results::rememberUser($client->installation()->uid(), $learner, $userId);
            return [$learner, $userId];
        }
        // An editor of the page plays a preview with the backend session alone, also on an element only for
        // logged-in users; the server counts and keeps nothing of it.
        if (!empty($block['preview']) && ($editor = $this->env->backendUserId()) > 0) {
            return [$client->learnerEditor($editor), 0];
        }
        if (empty($block['settings']['guests'])) {
            return null;
        }
        $cookie = (string)($this->env->request->getCookieParams()[self::GUEST_COOKIE] ?? '');
        $random = $this->guestOf($cookie);
        if ($random === '') {
            // A cookie of an older version (the random value alone, unsigned) keeps its guest, but counts as a new one
            // for the limit: any value a script makes up looks just like it.
            $old = preg_match('/^[a-f0-9]{64}$/D', $cookie) ? $cookie : '';
            if ((!$create && $old === '') || !$this->newGuestAllowed()) {
                return null;
            }
            $random = $old !== '' ? $old : bin2hex(random_bytes(32));
            $this->cookies[self::GUEST_COOKIE] = $random . $this->guestSignature($random);
        }
        return [$client->learnerGuest($random), 0];
    }

    /** The random value of a guest cookie this site made (value + signature), or ''. */
    private function guestOf(string $cookie): string
    {
        if (!preg_match('/^[a-f0-9]{96}$/D', $cookie)) {
            return '';
        }
        $random = substr($cookie, 0, 64);
        return hash_equals($this->guestSignature($random), substr($cookie, 64)) ? $random : '';
    }

    /** Signature of a guest value with the salt of the site (32 hex), so the limit of new guests cannot be skipped. */
    private function guestSignature(string $random): string
    {
        return substr(hash_hmac('sha256', 'guest-cookie:' . $random, $this->env->client->installation()->salt()), 0, 32);
    }

    /** Limit of new guests per address and hour, so no script fills Qwissit with pseudonyms. */
    private function newGuestAllowed(): bool
    {
        $limit = (int)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['guestsPerHour'] ?? self::GUESTS_PER_HOUR);
        if ($limit <= 0) {
            return true;
        }
        $cache = GeneralUtility::makeInstance(CacheManager::class)->getCache('qwissit');
        $key = 'guests_' . substr(hash_hmac('sha256', $this->env->clientIp() . '|' . gmdate('YmdH'), $this->env->client->installation()->salt()), 0, 20);
        $count = (int)$cache->get($key);
        if ($count >= $limit) {
            return false;
        }
        $cache->set($key, $count + 1, [], 3600);
        return true;
    }

    private function launchBody(array $block, string $learner, string $mode, bool $resumeOnly, bool $withFinished = false): array
    {
        return [
            'with_finished' => $withFinished,
            'activity' => $block['activity'],
            'learner' => $learner,
            'lang' => $this->env->langCode,
            'target' => Settings::target($block['settings'], $mode),
            'preview' => $block['preview'],
            'resume_only' => $resumeOnly,
            // Own sets: the language of the page (stays on this site).
            'locale' => $block['settings']['source'] === 'local' ? (string)$this->env->languageId : '',
            // Where the player loads its files from: part of the signed call, the browser cannot choose it.
            'base' => $this->env->proxyBase(),
            // The address of this page: Qwissit lets the player be framed there if it is a reported address.
            'origin' => $this->env->origin(),
        ];
    }

    /** @throws ApiError|LocalError */
    private function launch(array $block, array $body): array
    {
        if ($block['settings']['source'] === 'local') {
            return Engine::launch($this->env, $block['settings'], $body);
        }
        unset($body['user'], $body['locale']);
        return $this->env->client->request('POST', '/lms/v1/launch', $body, true, Client::ROUND_TIMEOUT);
    }

    private function common(array $block): array
    {
        return [
            'preview' => $block['preview'],
            'note' => $block['state'] === 'trial' ? Block::licenceNote($this->env, $block['set'], 'trial') : '',
            'play' => $this->env->proxyUrl('lms/v1/play'),
        ];
    }

    /**
     * Qwissit refuses a round for want of a licence, though the kept catalogue still had one (it ended or was
     * refunded within the minutes the catalogue is kept): a fresh catalogue, the pages out of the page cache. True
     * once per call, so the caller can answer with the state that runs now.
     */
    private function licenceGone(\Throwable $e): bool
    {
        if ($this->refreshed || !$e instanceof ApiError || !in_array($e->codeName, ['license_required', 'license_expired'], true)) {
            return false;
        }
        $this->refreshed = true;
        $this->env->client->installation()->forget();
        PageCache::flushElementPagesForVisitor();
        return true;
    }

    private function refused(\Throwable $e): string
    {
        $code = $e instanceof ApiError || $e instanceof LocalError ? $e->codeName : 'local';
        if ($code === 'unreachable') {
            $text = T::__('Qwissit cannot be reached at the moment. Please try again later.');
        } elseif ($code === 'site_blocked') {
            // Visitors get no reason; administrators learn what happened and whom to ask.
            $text = T::__('Qwissit is not available on this website at the moment.')
                . ($this->env->isAdmin() ? ' ' . \Makewert\Qwissit\Backend\ModuleController::blockedText() : '');
        } else {
            $text = T::__('The round cannot start.') . ($this->env->isAdmin() ? ' (' . $code . ')' : '');
        }
        return '<div class="qw-note">' . htmlspecialchars($text) . '</div>';
    }

    /** pane {post, uid, mode}: the start screen of a mode for this person, or the running round. */
    private function pane(): array
    {
        $block = $this->block();
        $mode = (string)($this->body['mode'] ?? '');
        $default = $block['state'] === 'trial' ? 'trial' : (in_array('practise', $block['tabs'], true) ? (string)array_key_first(Block::levels($block['course'])) : 'exam');
        if ($mode === '') {
            $mode = $default;
        } elseif ($mode !== 'exam' && in_array($mode, self::MODES, true) && !$this->hasMode($block, $mode) && $this->hasMode($block, $default)) {
            // The page came from the page cache while the set ran otherwise (levels of a licence that has ended, or
            // the trial before a licence): the start screen of what runs now, and the page out of the cache.
            $mode = $default;
            PageCache::flushPageForVisitor((int)$block['settings']['page']);
        }
        if (!in_array($mode, self::MODES, true) || !$this->hasMode($block, $mode)) {
            throw new EndpointError(400, 'Not available.');
        }
        $answer = $this->common($block) + ['mode' => $mode];
        $who = $this->learner($block, false);
        if ($who === null) {
            $answer['html'] = empty($block['settings']['guests'])
                ? Block::loginScreen($this->env, $block['settings'], $block['set'], $block['course'])
                : Block::startScreen($block['settings'], $block['set'], $block['course'], $mode, null, [null, 0], true);
            return $answer;
        }
        try {
            $launch = $this->launch($block, $this->launchBody($block, $who[0], $mode, true, $mode !== 'exam'));
        } catch (ApiError | LocalError $e) {
            if ($this->licenceGone($e)) {
                $this->body['mode'] = '';
                return $this->pane();
            }
            return $answer + ['html' => $this->refused($e)];
        }
        return $answer + $this->screen($block, $who[0], $mode, $launch);
    }

    /** Screen for a launch: the running round (token for the player), the finished one or the start screen. */
    private function screen(array $block, string $learner, string $mode, array $launch): array
    {
        $installation = $this->env->client->installation()->uid();
        $standing = Results::standing($installation, $block['activity'], $learner, $mode);
        $progress = is_array($launch['progress'] ?? null) ? $launch['progress'] : null;
        $token = (string)($launch['launch_token'] ?? '');
        $frame = Block::frame('qw-player-' . $block['settings']['uid'] . '-' . $mode, 'Qwissit');
        if ($token !== '' && empty($launch['finished'])) {
            $note = !empty($launch['time_up']) ? '<div class="qw-note">' . htmlspecialchars(T::__('The time of this exam is up. Its result follows.')) . '</div>' : '';
            return ['html' => $note . '<p class="qw-saved" hidden></p>' . $frame, 'token' => $token, 'review' => false];
        }
        if ($token !== '') {
            $last = Results::lastRound($installation, $block['activity'], $learner, $mode);
            if ($last) {
                return [
                    'html' => Block::finishedScreen($block['settings'], $block['set'], $block['course'], $mode, $last, $standing, $progress)
                        . '<dialog class="qw-review">' . $frame . '</dialog>',
                    'token' => $token,
                    'review' => true,
                    'passed' => self::passes($block['settings'], (int)$last['grade']),
                ];
            }
        }
        return ['html' => Block::startScreen($block['settings'], $block['set'], $block['course'], $mode, $progress, $standing, true), 'token' => ''];
    }

    /** start {post, uid, mode}: open a new round (or continue the running one) and give its start token. */
    private function start(): array
    {
        $block = $this->block();
        $mode = (string)($this->body['mode'] ?? '');
        if (!in_array($mode, self::MODES, true) || !$this->hasMode($block, $mode)) {
            throw new EndpointError(400, 'Not available.');
        }
        $answer = $this->common($block) + ['mode' => $mode];
        $who = $this->learner($block, true);
        if ($who === null) {
            $answer['html'] = empty($block['settings']['guests'])
                ? Block::loginScreen($this->env, $block['settings'], $block['set'], $block['course'])
                : '<div class="qw-note">' . htmlspecialchars(T::__('Too many new guests from your network. Please try again later or log in.')) . '</div>';
            return $answer;
        }
        try {
            $launch = $this->launch($block, $this->launchBody($block, $who[0], $mode, false) + ['user' => $who[1]]);
        } catch (ApiError | LocalError $e) {
            if ($this->licenceGone($e)) {
                // the start screen of what runs now (the trial), one click to start it
                $this->body['mode'] = '';
                return $this->pane();
            }
            return $answer + ['html' => $this->refused($e)];
        }
        return $answer + $this->screen($block, $who[0], $mode, $launch);
    }

    /** learning {post, uid}: start token of the learning page (no person needed). */
    private function learning(): array
    {
        $block = $this->block();
        if (!in_array('learn', $block['tabs'], true) || $block['settings']['source'] === 'local') {
            throw new EndpointError(400, 'Not available.');
        }
        try {
            $launch = $this->env->client->request('POST', '/lms/v1/learning/launch', [
                'course' => $block['settings']['course'],
                'lang' => $this->env->langCode,
                'base' => $this->env->proxyBase(),
                'origin' => $this->env->origin(),
            ], true, Client::ROUND_TIMEOUT);
        } catch (ApiError $e) {
            return ['token' => '', 'message' => T::__('The learning page cannot be loaded at the moment.')];
        }
        return ['token' => (string)$launch['launch_token'], 'url' => $this->env->proxyUrl('lms/v1/learning')];
    }

    /** result {post, uid, token}: the signed result of the player, confirmed by Qwissit and stored. */
    private function result(): array
    {
        $block = $this->block();
        $who = $this->learner($block, false);
        $token = (string)($this->body['token'] ?? '');
        if ($who === null || $token === '' || strlen($token) > 4000) {
            return ['saved' => false, 'message' => T::__('The result could not be saved.')];
        }
        $out = Engine::isLocal($token)
            ? Engine::confirm($this->env, $block['activity'], $who[0], $token)
            : Results::confirm($this->env->client, $block['settings'], $block['activity'], $who[0], $who[1], $token);
        // the player presses a stamp "Passed" or "Not passed" onto the finished picture (none without a pass mark)
        $out['passed'] = (!empty($out['saved']) || !empty($out['preview'])) ? self::passes($block['settings'], (int)($out['grade'] ?? 0)) : null;
        return $out;
    }

    /** Whether a grade reaches the pass mark of the element; null without a pass mark (0). */
    private static function passes(array $settings, int $grade): ?bool
    {
        return (int)$settings['pass'] > 0 ? $grade >= (int)$settings['pass'] : null;
    }
}
