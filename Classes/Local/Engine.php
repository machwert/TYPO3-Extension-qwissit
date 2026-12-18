<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Rounds of own sets on this site: the same calls and answers as the rounds of the Qwissit server (App\Lms\Rounds)
 * and the engine of the WordPress plugin (class-qwissit-local-engine.php), so the same player plays them. Questions,
 * grading, progress and results stay in TYPO3; nothing goes to Qwissit, also when the site is connected.
 *
 * Start token, session and result token begin with "l1." (local, version 1): the proxy hands such calls to this
 * class instead of passing them on. The browser only ever sees numbers of answers, never which one is right.
 */
final class Engine
{
    public const PREFIX = 'l1.';
    public const TABLE = 'tx_qwissit_round';
    public const PROGRESS = 'tx_qwissit_progress';
    /** Seconds a start token is valid (once). */
    public const TOKEN_TTL = 600;
    /** Seconds a session of the player is valid. */
    public const SESSION_TTL = 28800;
    /** Seconds a result token is valid. */
    public const RESULT_TTL = 3600;
    /** Length of the explanation in the round (the learning page shows it whole). */
    public const EXPLANATION_LENGTH = 600;
    public const EXAM_MAX = 100;
    /** Longest time limit (minutes). */
    public const MAX_TIME_LIMIT = 240;
    public const REVIEWS = ['all', 'right', 'none'];
    /** Days an unfinished round is kept. */
    public const KEEP_DAYS = 30;

    // ----- Tokens --------------------------------------------------------------------------------------------------

    private static function key(Installation $installation, string $purpose): string
    {
        $system = (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? '');
        return hash_hmac('sha256', 'qwissit-local-' . $purpose . '|' . $installation->uid(), $installation->salt() . $system);
    }

    /** A signed token: l1.<round>.<expires>.<signature>. */
    public static function sign(Installation $installation, string $purpose, int $round, int $expires): string
    {
        $data = $round . '.' . $expires;
        return self::PREFIX . $data . '.' . substr(hash_hmac('sha256', $data, self::key($installation, $purpose)), 0, 40);
    }

    /** The round of a signed token of this site, or an error. */
    public static function read(Installation $installation, string $purpose, string $token): int
    {
        if (!preg_match('/^l1\.(\d{1,19})\.(\d{1,12})\.([a-f0-9]{40})$/D', $token, $m)) {
            throw new LocalError(401, $purpose . '_token', 'Token invalid');
        }
        $data = $m[1] . '.' . $m[2];
        if (!hash_equals(substr(hash_hmac('sha256', $data, self::key($installation, $purpose)), 0, 40), $m[3])) {
            throw new LocalError(401, $purpose . '_token', 'Token invalid');
        }
        if ((int)$m[2] < time()) {
            throw new LocalError(401, $purpose . '_expired', 'Token expired');
        }
        return (int)$m[1];
    }

    public static function isLocal(string $token): bool
    {
        return str_starts_with($token, self::PREFIX);
    }

    // ----- Choosing questions ----------------------------------------------------------------------------------------

    /** Of these questions those the person answered right the last time. @return int[] */
    public static function knownIds(string $learner, array $ids): array
    {
        $ids = array_values(array_map('intval', $ids));
        if ($ids === []) {
            return [];
        }
        $rows = Db::rows(self::PROGRESS, 'SELECT question FROM ' . self::PROGRESS . ' WHERE learner = ? AND last_correct = 1 AND question IN (' . Db::marks($ids) . ')', array_merge([$learner], $ids));
        return array_map('intval', array_column($rows, 'question'));
    }

    /** Practice: the questions the person does not know yet first (by chance), then the others. @return int[] */
    public static function pickPractice(array $ids, array $known, int $count): array
    {
        $known = array_flip($known);
        $new = array_values(array_filter($ids, static fn($id) => !isset($known[$id])));
        $old = array_values(array_filter($ids, static fn($id) => isset($known[$id])));
        shuffle($new);
        shuffle($old);
        return array_slice(array_merge($new, $old), 0, max(1, $count));
    }

    /**
     * How many questions of each pool an exam takes: in proportion to the size (largest remainder), at least one per
     * pool while the count allows. The same as App\Lms\Rounds::pickExam and the WordPress engine.
     *
     * @param array<string,int> $sizes pool => questions in it
     * @return array<string,int> pool => questions taken
     */
    public static function examQuota(array $sizes, int $count): array
    {
        $sizes = array_filter($sizes);
        $total = array_sum($sizes);
        if ($total === 0) {
            return [];
        }
        $count = min($count, $total);
        $quota = [];
        $remainders = [];
        foreach ($sizes as $key => $size) {
            $exact = $count * $size / $total;
            $quota[$key] = min($size, max($count >= count($sizes) ? 1 : 0, (int)floor($exact)));
            $remainders[$key] = $exact - floor($exact);
        }
        arsort($remainders);
        while (array_sum($quota) < $count) {
            foreach (array_keys($remainders) as $key) {
                if (array_sum($quota) < $count && $quota[$key] < $sizes[$key]) {
                    ++$quota[$key];
                }
            }
        }
        while (array_sum($quota) > $count) {
            arsort($quota);
            --$quota[array_key_first($quota)];
        }
        return $quota;
    }

    /** $count questions spread over the pools. @return int[] */
    public static function pickExam(array $pools, int $count): array
    {
        $pools = array_filter($pools);
        $quota = self::examQuota(array_map('count', $pools), $count);
        $picked = [];
        foreach ($quota as $key => $n) {
            $ids = $pools[$key];
            shuffle($ids);
            $picked = array_merge($picked, array_slice($ids, 0, $n));
        }
        shuffle($picked);
        return $picked;
    }

    // ----- Answers as numbers ----------------------------------------------------------------------------------------

    /**
     * Numbers of the answers in this round (1 … n, in an order only the salt of the round decides), keyed by the
     * answer's place in the question (1 … n). The same as App\Services\AnswerGrading::aliases.
     *
     * @return array<int,int> place => number
     */
    public static function aliases(int $questionId, int $count, string $salt): array
    {
        if ($count < 1) {
            return [];
        }
        $ranks = [];
        for ($i = 1; $i <= $count; $i++) {
            $ranks[$i] = hash_hmac('sha256', $questionId . ':' . $i, $salt);
        }
        asort($ranks, SORT_STRING);
        return array_combine(array_keys($ranks), range(1, $count));
    }

    /** Places of the right answers. @return int[] */
    private static function rightPlaces(array $question): array
    {
        $right = [];
        foreach ($question['answers'] as $i => $answer) {
            if (!empty($answer['right'])) {
                $right[] = $i + 1;
            }
        }
        return $right;
    }

    /** Numbers of places, sorted. @return int[] */
    private static function aliased(array $alias, array $places): array
    {
        $out = array_values(array_filter(array_map(static fn($p) => $alias[(int)$p] ?? null, $places), static fn($v) => $v !== null));
        sort($out);
        return $out;
    }

    /** The explanation as the player shows it: plain text, shortened. */
    public static function summary(string $html): string
    {
        $text = Sets::plain($html);
        if (mb_strlen($text) <= self::EXPLANATION_LENGTH) {
            return $text;
        }
        $cut = mb_substr($text, 0, self::EXPLANATION_LENGTH - 1);
        $space = mb_strrpos($cut, ' ');
        return rtrim($space !== false && $space > self::EXPLANATION_LENGTH / 2 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:') . '…';
    }

    // ----- Rounds ----------------------------------------------------------------------------------------------------

    /** A round with its state, or an error. */
    public static function round(int $id): array
    {
        $row = Db::row(self::TABLE, 'SELECT * FROM ' . self::TABLE . ' WHERE uid = ?', [$id]);
        if ($row === null) {
            throw new LocalError(404, 'attempt', 'Unknown round');
        }
        $state = json_decode((string)$row['state'], true);
        $state = is_array($state) ? $state : [];
        $state['order'] = array_map('intval', (array)($state['order'] ?? []));
        $state['queue'] = array_map('intval', (array)($state['queue'] ?? []));
        $state['first'] = (array)($state['first'] ?? []);
        $state['chosen'] = (array)($state['chosen'] ?? []);
        $row['state'] = $state;
        foreach (['uid', 'installation', 'content_uid', 'fe_user', 'set_id', 'language', 'course_id', 'total', 'correct_first', 'grade', 'time_limit_s', 'pausable', 'preview', 'state_version', 'started_at', 'deadline_at', 'paused_at', 'finished_at', 'token_expires'] as $key) {
            $row[$key] = (int)$row[$key];
        }
        $row['id'] = $row['uid'];
        $deadline = $row['deadline_at'];
        $paused = $row['paused_at'];
        $row['time_up'] = $row['status'] === 'playing' && $deadline > 0 && $paused === 0 && $deadline <= time();
        $row['seconds_left'] = $deadline > 0 ? max(0, $deadline - ($paused > 0 ? $paused : time())) : null;
        return $row;
    }

    /** A round of this site (tokens of another site are refused). */
    private static function ownRound(Installation $installation, int $id): array
    {
        $round = self::round($id);
        if ($round['installation'] !== $installation->uid()) {
            throw new LocalError(404, 'attempt', 'Unknown round');
        }
        return $round;
    }

    /** Language code of the player for a language of the site (de, en, es, fr, hi, zh; English for any other). */
    public static function lang(Env $env, int $languageId): string
    {
        try {
            return T::normalize(Env::languageCode($env->site->getLanguageById($languageId)));
        } catch (\Throwable $e) {
            return $env->langCode;
        }
    }

    /** Whether the site has a language. */
    private static function hasLanguage(Env $env, int $languageId): bool
    {
        try {
            $env->site->getLanguageById($languageId);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Start a round, continue the running one or (resume_only) only say whether one runs, as App\Lms\Rounds::launch.
     *
     * @param array $body activity, learner, target (set, course, mode, level, questions, time_limit, pausable, review),
     *                    preview, resume_only, with_finished, user, locale (id of the language of the page)
     */
    public static function launch(Env $env, array $settings, array $body): array
    {
        $installation = $env->client->installation();
        $activity = (string)($body['activity'] ?? '');
        $learner = strtolower((string)($body['learner'] ?? ''));
        $parsed = Settings::parseActivity($activity);
        if ($parsed === null || !preg_match('/^[a-f0-9]{64}$/D', $learner)) {
            throw new LocalError(400, 'activity', 'Activity or learner invalid');
        }
        $target = (array)($body['target'] ?? []);
        $set = Sets::row((int)($target['set'] ?? 0));
        if ($set === null) {
            throw new LocalError(404, 'set', 'Unknown set');
        }
        $setId = (int)$set['uid'];
        $courseId = (int)($target['course'] ?? 0);
        $course = $courseId > 0 ? Sets::courseRow($courseId) : null;
        if ($courseId > 0 && ($course === null || (int)$course['parentid'] !== $setId)) {
            throw new LocalError(404, 'course', 'Unknown course of this set');
        }
        $mode = ($target['mode'] ?? '') === 'exam' ? 'exam' : 'level';
        $level = '';
        $timeLimit = 0;
        if ($mode === 'level') {
            $level = (string)($target['level'] ?? '');
            if ($course === null || !in_array($level, Sets::LEVELS, true)) {
                throw new LocalError(400, 'target', 'A level round needs a course and a level');
            }
        } else {
            $minutes = (int)($target['time_limit'] ?? 0);
            $timeLimit = $minutes > 0 ? min($minutes, self::MAX_TIME_LIMIT) * 60 : 0;
        }
        $pausable = $mode === 'exam' && $timeLimit > 0 && !empty($target['pausable']);
        $review = $mode === 'exam' && in_array($target['review'] ?? '', self::REVIEWS, true) ? (string)$target['review'] : 'all';
        $preview = !empty($body['preview']) ? 1 : 0;
        // The language of the page the element is on, if it is one of the site; else the original's.
        $asked = isset($body['locale']) && preg_match('/^\d{1,5}$/D', (string)$body['locale']) ? (int)$body['locale'] : -1;
        $asked = $asked >= 0 && self::hasLanguage($env, $asked) ? $asked : -1;
        $language = max(0, $asked);
        $levelIds = $mode === 'level' ? Sets::levelIds($courseId, $level) : [];
        $playUrl = $env->proxyUrl('lms/v1/play');
        $lang = self::lang($env, $language);

        // An unfinished round of the same activity and target is continued (same questions, the clock runs on).
        $open = Db::one(
            self::TABLE,
            'SELECT uid FROM ' . self::TABLE . " WHERE installation = ? AND activity = ? AND learner = ? AND status IN ('launched', 'playing') AND set_id = ? AND course_id = ? AND mode = ? AND level = ? AND time_limit_s = ? AND preview = ? ORDER BY uid DESC LIMIT 1",
            [$installation->uid(), $activity, $learner, $setId, $courseId, $mode, $level, $timeLimit, $preview]
        );
        if ($open !== null) {
            $round = self::round((int)$open);
            // Continued on a page in another language: the round goes on in that one, with the same questions.
            if ($asked >= 0 && $asked !== $round['language']) {
                Db::update(self::TABLE, ['language' => $asked], ['uid' => $round['id']]);
            }
            return [
                'attempt' => $round['id'],
                'launch_token' => self::issue($round['id']),
                'expires_in' => self::TOKEN_TTL,
                'play_url' => $playUrl,
                'locale' => $lang,
                'total' => $round['total'],
                'resumed' => true,
                'time_up' => $round['time_up'],
                'started_at' => $round['started_at'] ?: null,
            ];
        }
        if (!empty($body['resume_only'])) {
            $progress = $mode === 'exam' ? null : ['known' => count(self::knownIds($learner, $levelIds)), 'total' => count($levelIds)];
            $last = empty($body['with_finished']) || $mode === 'exam' ? null : Db::one(
                self::TABLE,
                'SELECT uid FROM ' . self::TABLE . " WHERE installation = ? AND activity = ? AND learner = ? AND status = 'finished' AND set_id = ? AND course_id = ? AND mode = ? AND level = ? AND preview = ? ORDER BY uid DESC LIMIT 1",
                [$installation->uid(), $activity, $learner, $setId, $courseId, $mode, $level, $preview]
            );
            if ($last !== null) {
                $round = self::round((int)$last);
                return [
                    'progress' => $progress,
                    'attempt' => $round['id'],
                    'launch_token' => self::issue($round['id']),
                    'expires_in' => self::TOKEN_TTL,
                    'play_url' => $playUrl,
                    'locale' => $lang,
                    'total' => $round['total'],
                    'resumed' => false,
                    'finished' => true,
                ];
            }
            return ['attempt' => null, 'launch_token' => null, 'resumed' => false, 'progress' => $progress];
        }
        if ($mode === 'level') {
            $size = (int)($target['questions'] ?? 0);
            $ids = in_array($size, Settings::PRACTICE, true) && $size < count($levelIds)
                ? self::pickPractice($levelIds, self::knownIds($learner, $levelIds), $size)
                : self::pickPractice($levelIds, [], count($levelIds));
        } else {
            $count = max(1, min(self::EXAM_MAX, (int)($target['questions'] ?? 30)));
            $ids = self::pickExam(Sets::examPools($setId, $courseId), $count);
        }
        if ($ids === []) {
            throw new LocalError(409, 'no_questions', 'This target has no questions');
        }
        $queue = $ids;
        shuffle($queue);
        $id = Db::insert(self::TABLE, [
            'installation' => $installation->uid(),
            'activity' => $activity,
            'content_uid' => $parsed[0],
            'learner' => $learner,
            'fe_user' => max(0, (int)($body['user'] ?? 0)),
            'set_id' => $setId,
            'language' => $language,
            'course_id' => $courseId,
            'mode' => $mode,
            'level' => $level,
            'state' => (string)json_encode(['order' => $queue, 'queue' => $queue, 'first' => (object)[], 'chosen' => (object)[], 'salt' => bin2hex(random_bytes(16))]),
            'total' => count($ids),
            'time_limit_s' => $timeLimit,
            'pausable' => $pausable ? 1 : 0,
            'review_mode' => $review,
            'preview' => $preview,
            'status' => 'launched',
            'created_at' => time(),
        ]);
        return [
            'attempt' => $id,
            'launch_token' => self::issue($id),
            'expires_in' => self::TOKEN_TTL,
            'play_url' => $playUrl,
            'locale' => $lang,
            'total' => count($ids),
            'resumed' => false,
        ];
    }

    /** A new start token of a round (10 minutes, once); an older one of the round is no longer valid. */
    private static function issue(int $id): string
    {
        $token = self::PREFIX . bin2hex(random_bytes(20));
        Db::update(self::TABLE, ['token_hash' => hash('sha256', $token), 'token_expires' => time() + self::TOKEN_TTL], ['uid' => $id]);
        return $token;
    }

    /**
     * The player opens a round with its start token: once, within 10 minutes. Starts the clock of an exam.
     *
     * @return array session, round, set, course (in the language of the round)
     */
    public static function play(Env $env, string $token): array
    {
        $installation = $env->client->installation();
        $hash = hash('sha256', $token);
        $row = self::isLocal($token) ? Db::row(self::TABLE, 'SELECT uid, installation, token_expires FROM ' . self::TABLE . ' WHERE token_hash = ?', [$hash]) : null;
        if ($row === null || (int)$row['installation'] !== $installation->uid()) {
            throw new LocalError(404, 'token', 'Unknown start token');
        }
        // Used once: the token is gone afterwards; a second call with it finds nothing.
        $used = Db::execute(self::TABLE, 'UPDATE ' . self::TABLE . ' SET token_hash = NULL WHERE uid = ? AND token_hash = ?', [(int)$row['uid'], $hash]);
        if ($used !== 1) {
            throw new LocalError(410, 'token_used', 'This start token was already used');
        }
        if ((int)$row['token_expires'] < time()) {
            throw new LocalError(410, 'token_expired', 'This start token has expired');
        }
        $round = self::round((int)$row['uid']);
        if ($round['status'] === 'launched') {
            $now = time();
            Db::execute(
                self::TABLE,
                'UPDATE ' . self::TABLE . " SET status = 'playing', started_at = ?, deadline_at = ? WHERE uid = ? AND status = 'launched'",
                [$now, $round['time_limit_s'] > 0 ? $now + $round['time_limit_s'] : 0, $round['id']]
            );
            $round = self::round($round['id']);
        }
        $set = Sets::set($round['set_id'], $round['language']);
        $course = null;
        foreach ($set['courses'] ?? [] as $one) {
            if ($one['id'] === $round['course_id']) {
                $course = $one;
            }
        }
        return [
            'session' => self::sign($installation, 'session', $round['id'], time() + self::SESSION_TTL),
            'round' => $round,
            'set' => $set,
            'course' => $course,
        ];
    }

    private static function sessionRound(Installation $installation, string $session): array
    {
        return self::ownRound($installation, self::read($installation, 'session', $session));
    }

    /** The current question without its solution, and the state of the mosaic (POST /lms/v1/question). */
    public static function question(Env $env, string $session, bool $withMosaic = false): array
    {
        $installation = $env->client->installation();
        $round = self::sessionRound($installation, $session);
        if ($round['status'] === 'launched') {
            throw new LocalError(409, 'not_started', 'Round not started');
        }
        if ($round['time_up']) {
            $round = self::finish($round);
        }
        $response = self::status($env, $round);
        if ($withMosaic) {
            $set = Sets::row($round['set_id']);
            $response['mosaic'] = null;
            $response['color'] = Sets::color((string)($set['color'] ?? ''));
        }
        if ($round['status'] === 'finished') {
            return $response + ['done' => true] + self::resultPayload($installation, $round);
        }
        if ($round['paused_at'] > 0) {
            return $response + ['done' => false];
        }
        $id = (int)$round['state']['queue'][0];
        $question = Sets::question($id, $round['language']);
        if ($question === null || count($question['answers']) < Sets::MIN_ANSWERS) {
            // Deleted or made incomplete meanwhile: counts as right and leaves the round.
            $state = $round['state'];
            array_shift($state['queue']);
            $state['first'][(string)$id] = 1;
            if (self::saveState($round, $state) && !$state['queue']) {
                $round['state'] = $state;
                ++$round['state_version'];
                self::finish($round);
            }
            return self::question($env, $session, $withMosaic);
        }
        $alias = self::aliases($id, count($question['answers']), (string)($round['state']['salt'] ?? ''));
        $answers = [];
        foreach ($question['answers'] as $i => $answer) {
            $answers[] = ['id' => $alias[$i + 1], 't' => (string)$answer['t']];
        }
        return $response + [
            'done' => false,
            'question' => [
                'id' => $id,
                'q' => $question['question'],
                'a' => $answers,
                'n' => count(self::rightPlaces($question)),
                'img' => Sets::image($question),
                'retry' => isset($round['state']['first'][(string)$id]),
            ],
        ];
    }

    /** Stop the clock of an exam or let it run again (POST /lms/v1/pause). */
    public static function pause(Env $env, string $session, bool $paused): array
    {
        $installation = $env->client->installation();
        $round = self::sessionRound($installation, $session);
        if ($round['status'] !== 'playing' || !$round['pausable'] || $round['deadline_at'] === 0) {
            throw new LocalError(409, 'not_pausable', 'This round cannot be paused');
        }
        if ($paused && $round['paused_at'] === 0 && !$round['time_up']) {
            Db::execute(self::TABLE, 'UPDATE ' . self::TABLE . ' SET paused_at = ? WHERE uid = ? AND paused_at = 0', [time(), $round['id']]);
        } elseif (!$paused && $round['paused_at'] > 0) {
            $stood = max(0, time() - $round['paused_at']);
            Db::execute(self::TABLE, 'UPDATE ' . self::TABLE . ' SET deadline_at = deadline_at + ?, paused_at = 0 WHERE uid = ? AND paused_at > 0', [$stood, $round['id']]);
        }
        $round = self::round($round['id']);
        if ($round['time_up']) {
            $round = self::finish($round);
            return self::status($env, $round) + ['done' => true, 'time_up' => true] + self::resultPayload($installation, $round);
        }
        return self::status($env, $round) + ['done' => false];
    }

    /**
     * Grade the current question (POST /lms/v1/answer). One answer at a time per round: a lock of TYPO3, and in any
     * case the state is only written if nobody wrote it meanwhile (state_version).
     */
    public static function answer(Env $env, string $session, int $questionId, array $picked): array
    {
        $installation = $env->client->installation();
        $id = self::read($installation, 'session', $session);
        $locker = null;
        try {
            $locker = GeneralUtility::makeInstance(LockFactory::class)->createLocker('qwissit_round_' . $id);
            $locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE);
        } catch (\Throwable $e) {
            $locker = null;
        }
        try {
            return self::graded($env, $installation, self::ownRound($installation, $id), $questionId, $picked);
        } finally {
            if ($locker !== null) {
                $locker->release();
            }
        }
    }

    private static function graded(Env $env, Installation $installation, array $round, int $questionId, array $picked): array
    {
        if ($round['status'] === 'finished') {
            return self::status($env, $round) + ['done' => true] + self::resultPayload($installation, $round);
        }
        if ($round['status'] !== 'playing') {
            throw new LocalError(409, 'not_started', 'Round not started');
        }
        if ($round['time_up']) {
            $round = self::finish($round);
            return self::status($env, $round) + ['done' => true, 'time_up' => true] + self::resultPayload($installation, $round);
        }
        if ($round['paused_at'] > 0) {
            throw new LocalError(409, 'paused', 'The exam is paused');
        }
        $state = $round['state'];
        if (($state['queue'][0] ?? null) !== $questionId) {
            throw new LocalError(409, 'order', 'This is not the current question');
        }
        $question = Sets::question($questionId, $round['language']);
        $chosen = [];
        foreach ($picked as $value) {
            if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int)$value > 0) {
                $chosen[] = (int)$value;
            }
        }
        $chosen = array_values(array_unique($chosen));
        if ($chosen === [] || $question === null) {
            throw new LocalError(400, 'answer', 'No valid answer');
        }
        $alias = self::aliases($questionId, count($question['answers']), (string)($state['salt'] ?? ''));
        $place = array_flip($alias);
        if (array_diff($chosen, array_keys($place))) {
            throw new LocalError(400, 'answer', 'Answer ids do not belong to the question');
        }
        $places = array_map(static fn($n) => $place[$n], $chosen);
        sort($places);
        $right = self::rightPlaces($question);
        $correct = $places === $right;
        $key = (string)$questionId;
        if (!isset($state['first'][$key])) {
            $state['first'][$key] = $correct ? 1 : 0;
        }
        array_shift($state['queue']);
        if ($round['mode'] !== 'exam' && !$correct) {
            $state['queue'][] = $questionId; // Again at the end until right.
        }
        if ($round['mode'] === 'exam') {
            $state['chosen'][$key] = $places;
        }
        if (!self::saveState($round, $state)) {
            throw new LocalError(409, 'busy', 'The round is busy, try again');
        }
        // An exam tells nothing before its end: its answers count for the progress when it is over (finish()).
        if ($round['mode'] !== 'exam') {
            self::progress($round['learner'], $questionId, $correct);
        }
        $round['state'] = $state;
        ++$round['state_version'];
        if (!$state['queue']) {
            $round = self::finish($round);
        }
        $response = self::status($env, $round) + ['done' => $round['status'] === 'finished'];
        if ($round['mode'] !== 'exam') {
            $response += [
                'correct' => $correct,
                'right' => self::aliased($alias, $right),
                'x' => self::summary($question['explanation']),
            ];
        }
        return $round['status'] === 'finished' ? $response + self::resultPayload($installation, $round) : $response;
    }

    /** Write the state if nobody wrote it since it was read. */
    private static function saveState(array $round, array $state): bool
    {
        $state['first'] = (object)$state['first'];
        $state['chosen'] = (object)$state['chosen'];
        return Db::execute(
            self::TABLE,
            'UPDATE ' . self::TABLE . ' SET state = ?, state_version = state_version + 1, answered_at = CASE WHEN answered_at = 0 THEN ? ELSE answered_at END WHERE uid = ? AND state_version = ?',
            [(string)json_encode($state), time(), $round['id'], $round['state_version']]
        ) === 1;
    }

    /** Progress of a person: the first answer ever stays, the last one is updated. */
    private static function progress(string $learner, int $questionId, bool $correct): void
    {
        $known = Db::row(self::PROGRESS, 'SELECT uid FROM ' . self::PROGRESS . ' WHERE learner = ? AND question = ?', [$learner, $questionId]);
        if ($known === null) {
            try {
                Db::insert(self::PROGRESS, [
                    'learner' => $learner,
                    'question' => $questionId,
                    'first_correct' => $correct ? 1 : 0,
                    'last_correct' => $correct ? 1 : 0,
                    'answer_count' => 1,
                    'last_answered' => time(),
                ]);
                return;
            } catch (\Throwable $e) {
                // written at the same moment by another call: update below
            }
        }
        Db::execute(self::PROGRESS, 'UPDATE ' . self::PROGRESS . ' SET last_correct = ?, answer_count = answer_count + 1, last_answered = ? WHERE learner = ? AND question = ?', [$correct ? 1 : 0, time(), $learner, $questionId]);
    }

    /**
     * End a round: open questions count as wrong, grade = right at the first try / total. The result is stored on
     * this site (not for previews) and announced with the event ResultSavedEvent.
     */
    public static function finish(array $round): array
    {
        $state = $round['state'];
        $answered = (array)$state['first'];
        foreach ($state['order'] as $id) {
            if (!isset($state['first'][(string)$id])) {
                $state['first'][(string)$id] = 0;
            }
        }
        $state['queue'] = [];
        $correct = count(array_filter($state['first'], static fn($v) => (int)$v === 1));
        $grade = (int)round(100 * $correct / max(1, $round['total']));
        $state['first'] = (object)$state['first'];
        $state['chosen'] = (object)$state['chosen'];
        // Only the call that ends the round stores the result: the command and a last answer at the same moment do not both.
        $ended = Db::execute(
            self::TABLE,
            'UPDATE ' . self::TABLE . " SET state = ?, state_version = state_version + 1, status = 'finished', correct_first = ?, grade = ?, finished_at = ? WHERE uid = ? AND status <> 'finished'",
            [(string)json_encode($state), $correct, $grade, time(), $round['id']]
        );
        $round = self::round($round['id']);
        if ($ended === 1 && $round['mode'] === 'exam') {
            // The answers of an exam count now, not while it ran: nothing could be read from the progress meanwhile.
            foreach ($answered as $id => $right) {
                self::progress($round['learner'], (int)$id, (int)$right === 1);
            }
        }
        if ($ended === 1 && !$round['preview']) {
            $installation = Installation::byUid($round['installation']);
            if ($installation !== null) {
                $parsed = Settings::parseActivity($round['activity']);
                $element = $parsed ? Results::elementSettings($parsed[0], $parsed[1]) : null;
                Results::store(new Client($installation), self::resultRow($round), $round['fe_user'], Results::SOURCE_LOCAL, $element);
            }
        }
        return $round;
    }

    /** A finished round as a result (the fields of Qwissit's result confirmation). */
    public static function resultRow(array $round): array
    {
        return [
            'attempt' => $round['id'],
            'activity' => $round['activity'],
            'learner' => $round['learner'],
            'set' => $round['set_id'],
            'course' => $round['course_id'] ?: null,
            'mode' => $round['mode'],
            'level' => $round['level'],
            'grade' => $round['grade'],
            'correct' => $round['correct_first'],
            'total' => $round['total'],
            'finished_at' => $round['finished_at'],
            'preview' => (bool)$round['preview'],
        ];
    }

    /** Progress for the player: mosaic order, solved and wrong of this round, known before, time left. */
    private static function status(Env $env, array $round): array
    {
        $state = $round['state'];
        $solved = [];
        $wrong = [];
        $queued = array_flip($state['queue']);
        foreach (array_keys($state['first']) as $id) {
            if ($round['mode'] === 'exam' || !isset($queued[(int)$id])) {
                $solved[] = (int)$id;
            } else {
                $wrong[] = (int)$id;
            }
        }
        $playing = $round['status'] === 'playing';
        return [
            'mode' => $round['mode'] === 'exam' ? 'exam' : 'level',
            'trial' => false,
            'locale' => self::lang($env, $round['language']),
            'total' => $round['total'],
            'answered' => count($state['first']),
            'order' => $state['order'],
            'solved' => $solved,
            'wrong' => $wrong,
            // Known from earlier rounds: a level shows it, an exam starts blank and must not tell right from wrong.
            'known' => $round['mode'] === 'exam' ? [] : self::knownIds($round['learner'], $state['order']),
            'seconds_left' => $round['deadline_at'] > 0 && $playing ? (int)$round['seconds_left'] : null,
            'pausable' => $round['pausable'] && $round['deadline_at'] > 0 && $playing,
            'paused' => $round['paused_at'] > 0 && $playing,
        ];
    }

    /** Result token and grade of a finished round; an exam adds its review as the element chose it. */
    private static function resultPayload(Installation $installation, array $round): array
    {
        $finished = $round['finished_at'];
        $payload = [
            'grade' => $round['grade'],
            'first_correct' => $round['correct_first'],
            'result' => self::sign($installation, 'result', $round['id'], ($finished ?: time()) + self::RESULT_TTL),
        ];
        if ($round['mode'] !== 'exam') {
            return $payload;
        }
        $mode = in_array($round['review_mode'], self::REVIEWS, true) ? $round['review_mode'] : 'all';
        $review = [];
        foreach ($mode === 'none' ? [] : $round['state']['order'] as $n => $id) {
            $right = (int)($round['state']['first'][(string)$id] ?? 0) === 1;
            $q = $mode === 'right' && !$right ? null : Sets::question($id, $round['language']);
            if ($q === null) {
                continue;
            }
            $alias = self::aliases($id, count($q['answers']), (string)($round['state']['salt'] ?? ''));
            $answers = [];
            foreach ($q['answers'] as $i => $answer) {
                $answers[] = ['id' => $alias[$i + 1], 't' => (string)$answer['t'], 'c' => empty($answer['right']) ? 0 : 1];
            }
            $image = Sets::image($q);
            $review[] = [
                'id' => $id,
                'n' => $n + 1,
                'q' => $q['question'],
                'a' => $answers,
                'img' => $image ? ['url' => $image['url'], 'alt' => $image['alt']] : null,
                'chosen' => self::aliased($alias, array_map('intval', (array)($round['state']['chosen'][(string)$id] ?? []))),
                'correct' => $right,
                'x' => self::summary($q['explanation']),
            ];
        }
        return $payload + ['review_mode' => $mode, 'review' => $review];
    }

    /**
     * The result token of a round of an own set: the engine stored the result when the round ended; here only the
     * signature, the element and the person are checked. Nothing goes to Qwissit.
     *
     * @return array{saved:bool,grade:int,message:string,mode:string,preview?:bool}
     */
    public static function confirm(Env $env, string $activity, string $learner, string $token): array
    {
        $fail = static fn(string $message): array => ['saved' => false, 'grade' => 0, 'message' => $message, 'mode' => ''];
        $installation = $env->client->installation();
        try {
            $round = self::ownRound($installation, self::read($installation, 'result', $token));
        } catch (LocalError $e) {
            return $fail(T::__('The result could not be read.'));
        }
        if ($round['status'] !== 'finished') {
            return $fail(T::__('The result could not be read.'));
        }
        if ($round['activity'] !== $activity || !hash_equals($learner, $round['learner'])) {
            return $fail(T::__('This round belongs to someone else.'));
        }
        $mode = Results::mode(self::resultRow($round));
        if ($round['preview']) {
            return ['saved' => false, 'preview' => true, 'grade' => $round['grade'], 'message' => T::__('Preview: the result is not saved.'), 'mode' => $mode];
        }
        return ['saved' => true, 'grade' => $round['grade'], 'message' => T::f('Result saved: %d %%', $round['grade']), 'mode' => $mode];
    }

    // ----- Command ---------------------------------------------------------------------------------------------------

    /** End exams whose time is up (the command, and every call of a round). @return int rounds ended */
    public static function expire(): int
    {
        $ids = Db::rows(self::TABLE, 'SELECT uid FROM ' . self::TABLE . " WHERE status = 'playing' AND deadline_at > 0 AND paused_at = 0 AND deadline_at <= ? ORDER BY uid LIMIT 200", [time()]);
        $ended = 0;
        foreach ($ids as $row) {
            $round = self::round((int)$row['uid']);
            if ($round['time_up']) {
                self::finish($round);
                ++$ended;
            }
        }
        return $ended;
    }

    /** Remove rounds that were never finished, after 30 days. @return int rounds removed */
    public static function clean(): int
    {
        return Db::execute(self::TABLE, 'DELETE FROM ' . self::TABLE . " WHERE status <> 'finished' AND created_at < ?", [time() - self::KEEP_DAYS * 86400]);
    }

    // ----- People ----------------------------------------------------------------------------------------------------

    /** Rounds and what a person knows per question, for the export of the data of a person. */
    public static function learnerData(int $installation, string $learner): array
    {
        $rounds = Db::rows(self::TABLE, 'SELECT uid, activity, set_id, course_id, mode, level, status, grade, correct_first, total, created_at, finished_at FROM ' . self::TABLE . ' WHERE installation = ? AND learner = ? ORDER BY uid', [$installation, $learner]);
        $progress = Db::rows(self::PROGRESS, 'SELECT question, first_correct, last_correct, answer_count, last_answered FROM ' . self::PROGRESS . ' WHERE learner = ? ORDER BY last_answered', [$learner]);
        return ['rounds' => $rounds, 'progress' => $progress];
    }

    /** Delete the rounds and the progress of a person in own sets. @return int rows removed */
    public static function forgetLearner(int $installation, string $learner): int
    {
        return Db::delete(self::TABLE, ['installation' => $installation, 'learner' => $learner])
            + Db::delete(self::PROGRESS, ['learner' => $learner]);
    }
}
