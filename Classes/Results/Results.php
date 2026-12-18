<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Results;

use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Event\ResultSavedEvent;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Results of the rounds on this site: one row per finished round. A result comes from the player (signed token,
 * confirmed by Qwissit) or – when the browser was gone – from the hourly catch-up (command qwissit:sync-results).
 */
final class Results
{
    public const TABLE = 'tx_qwissit_result';
    public const LEARNERS = 'tx_qwissit_learner';
    public const SOURCE_QWISSIT = 0;
    public const SOURCE_LOCAL = 1;

    /** Mode as this site keeps it: easy, medium, hard, extra, exam or trial; '' for anything else. */
    public static function mode(array $result): string
    {
        $mode = (string)($result['mode'] ?? '');
        if ($mode === 'exam' || $mode === 'trial') {
            return $mode;
        }
        $level = (string)($result['level'] ?? '');
        return in_array($level, Settings::LEVELS, true) ? $level : '';
    }

    /** Remember which frontend user a pseudonym belongs to (for the results of the catch-up). */
    public static function rememberUser(int $installation, string $learner, int $userId): void
    {
        $known = Db::one(self::LEARNERS, 'SELECT fe_user FROM ' . self::LEARNERS . ' WHERE installation = ? AND learner = ?', [$installation, $learner]);
        if ($known === null) {
            try {
                Db::insert(self::LEARNERS, ['installation' => $installation, 'learner' => $learner, 'fe_user' => $userId, 'crdate' => time()]);
            } catch (\Throwable $e) {
                // Written by a call at the same moment.
            }
        }
    }

    public static function userOf(int $installation, string $learner): int
    {
        return (int)Db::one(self::LEARNERS, 'SELECT fe_user FROM ' . self::LEARNERS . ' WHERE installation = ? AND learner = ?', [$installation, $learner]);
    }

    /**
     * Store a result once (installation, source and attempt are unique) and announce it.
     *
     * @param array $element settings of the content element (for the pass mark), null if it is gone
     * @return bool stored now
     */
    public static function store(Client $client, array $result, int $userId, int $source = self::SOURCE_QWISSIT, ?array $element = null): bool
    {
        $mode = self::mode($result);
        $activity = Settings::parseActivity((string)($result['activity'] ?? ''));
        if ($mode === '' || $activity === null || !preg_match('/^[a-f0-9]{64}$/D', (string)($result['learner'] ?? ''))) {
            return false;
        }
        $installation = $client->installation();
        $row = [
            'installation' => $installation->uid(),
            'source' => $source === self::SOURCE_LOCAL ? self::SOURCE_LOCAL : self::SOURCE_QWISSIT,
            'attempt_id' => (int)$result['attempt'],
            'activity' => (string)$result['activity'],
            'content_uid' => $activity[0],
            'page' => (int)($element['page'] ?? self::pageOf($activity[0])),
            'learner' => (string)$result['learner'],
            'fe_user' => max(0, $userId),
            'set_id' => (int)($result['set'] ?? 0),
            'course_id' => isset($result['course']) ? (int)$result['course'] : 0,
            'mode' => $mode,
            'grade' => max(0, min(100, (int)$result['grade'])),
            'correct' => (int)($result['correct'] ?? 0),
            'total' => (int)($result['total'] ?? 0),
            'finished_at' => (int)($result['finished_at'] ?? time()),
            'crdate' => time(),
        ];
        try {
            Db::insert(self::TABLE, $row);
        } catch (\Throwable $e) {
            // The unique key lets one row in when the browser and the catch-up store at the same moment.
            return false;
        }
        $pass = (int)($element['pass'] ?? 0);
        $row['pass'] = $pass;
        $row['passed'] = $mode !== 'trial' && $pass > 0 && $row['grade'] >= $pass;
        $row['site'] = $installation->siteIdentifier();
        GeneralUtility::makeInstance(EventDispatcherInterface::class)->dispatch(new ResultSavedEvent($row));
        return true;
    }

    public static function pageOf(int $contentUid): int
    {
        return (int)Db::one('tt_content', 'SELECT pid FROM tt_content WHERE uid = ?', [$contentUid]);
    }

    /**
     * Confirm a result token of the player and store it.
     *
     * @return array{saved:bool,grade:int,message:string,mode:string,preview?:bool}
     */
    public static function confirm(Client $client, array $settings, string $activity, string $learner, int $userId, string $token): array
    {
        $fail = static fn(string $message): array => ['saved' => false, 'grade' => 0, 'message' => $message, 'mode' => ''];
        if (strlen($token) > 4000) {
            return $fail(T::__('The result could not be read.'));
        }
        try {
            $result = $client->request('POST', '/lms/v1/result/confirm', ['token' => $token], true, Client::ROUND_TIMEOUT);
        } catch (ApiError $e) {
            return $fail($e->codeName === 'already_confirmed' ? T::__('This result is saved already.') : T::__('The result could not be confirmed. It is saved within the hour.'));
        }
        if (empty($result['valid']) || ($result['activity'] ?? '') !== $activity || !hash_equals($learner, (string)($result['learner'] ?? ''))) {
            return $fail(T::__('This round belongs to someone else.'));
        }
        $grade = max(0, min(100, (int)$result['grade']));
        if (!empty($result['preview'])) {
            return ['saved' => false, 'preview' => true, 'grade' => $grade, 'message' => T::__('Preview: the result is not saved.'), 'mode' => self::mode($result)];
        }
        if ((int)($result['set'] ?? 0) !== (int)$settings['set'] || !self::store($client, $result, $userId, self::SOURCE_QWISSIT, $settings)) {
            return $fail(T::__('The result could not be saved.'));
        }
        $mode = self::mode($result);
        $message = $mode === 'trial' ? T::f('Trial round saved: %d %%', $grade) : T::f('Result saved: %d %%', $grade);
        return ['saved' => true, 'grade' => $grade, 'message' => $message, 'mode' => $mode];
    }

    /**
     * The catch-up of one installation: results Qwissit has and this site not (exam time ran out, tab closed).
     *
     * @return int results stored
     */
    public static function sync(Client $client): int
    {
        $client->installation()->markSync();
        if (!$client->isConnected()) {
            return 0;
        }
        \Makewert\Qwissit\Service\Privacy::retry($client);
        try {
            $pending = $client->request('POST', '/lms/v1/results/pending', []);
        } catch (ApiError $e) {
            return 0;
        }
        $stored = 0;
        $ack = [];
        foreach ($pending['results'] ?? [] as $result) {
            $activity = Settings::parseActivity((string)($result['activity'] ?? ''));
            if ($activity === null) {
                $ack[] = (int)$result['attempt'];
                continue;
            }
            $element = self::elementSettings($activity[0], $activity[1]);
            $result['set'] = $element ? $element['set'] : 0;
            $user = self::userOf($client->installation()->uid(), (string)$result['learner']);
            if (self::store($client, $result, $user, self::SOURCE_QWISSIT, $element)) {
                ++$stored;
            }
            $ack[] = (int)$result['attempt'];
        }
        if ($ack) {
            try {
                $client->request('POST', '/lms/v1/results/ack', ['attempts' => $ack]);
            } catch (ApiError $e) {
                // Asked again in an hour; the unique key keeps the rows single.
            }
        }
        return $stored;
    }

    /** Settings of what an activity plays (element and uid), null if the element is gone. */
    public static function elementSettings(int $contentUid, string $uid): ?array
    {
        $row = Db::row('tt_content', 'SELECT * FROM tt_content WHERE uid = ? AND deleted = 0', [$contentUid]);
        $element = $row ? Settings::fromRow($row) : null;
        return $element ? Settings::find($element, $uid) : null;
    }

    /** @return array{0:int|null,1:int} best percent (null = none), rounds */
    public static function standing(int $installation, string $activity, string $learner, string $mode): array
    {
        $row = Db::row(self::TABLE, 'SELECT MAX(grade) AS best, COUNT(*) AS rounds FROM ' . self::TABLE . ' WHERE installation = ? AND activity = ? AND learner = ? AND mode = ?', [$installation, $activity, $learner, $mode]);
        $rounds = (int)($row['rounds'] ?? 0);
        return [$rounds > 0 ? (int)$row['best'] : null, $rounds];
    }

    /** @return array|null grade, correct, total of the last round */
    public static function lastRound(int $installation, string $activity, string $learner, string $mode): ?array
    {
        return Db::row(self::TABLE, 'SELECT grade, correct, total FROM ' . self::TABLE . ' WHERE installation = ? AND activity = ? AND learner = ? AND mode = ? ORDER BY finished_at DESC, uid DESC LIMIT 1', [$installation, $activity, $learner, $mode]);
    }

    /** Best results of a person in the courses of a set element: [course|'exam' => [mode => best]]. */
    public static function overview(int $installation, string $base, string $learner, int $source): array
    {
        $rows = Db::rows(
            self::TABLE,
            'SELECT activity, mode, MAX(grade) AS best FROM ' . self::TABLE . ' WHERE installation = ? AND learner = ? AND source = ? AND (activity = ? OR activity LIKE ?) GROUP BY activity, mode',
            [$installation, $learner, $source, $base, addcslashes($base, '%_') . 'c%']
        );
        $courses = [];
        foreach ($rows as $row) {
            $key = $row['activity'] === $base ? 'exam' : substr((string)$row['activity'], strlen($base) + 1);
            $courses[$key][(string)$row['mode']] = (int)$row['best'];
        }
        return $courses;
    }

    public static function deleteLearner(int $installation, string $learner): int
    {
        Db::delete(self::LEARNERS, ['installation' => $installation, 'learner' => $learner]);
        return Db::delete(self::TABLE, ['installation' => $installation, 'learner' => $learner]);
    }
}
