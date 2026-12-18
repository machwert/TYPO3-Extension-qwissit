<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Results;

use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Results\Stats;
use Makewert\Qwissit\Service\Db;
use PHPUnit\Framework\TestCase;

/**
 * Numbers of the charts under "Results" read from the table of the results (OpenSpec results-charts): only the
 * elements of the list count (another page tree stays out, also for "all"), a round counts on its day in the time
 * zone of TYPO3, and a frontend user is "logged in". The rows belong to an installation that does not exist.
 */
final class StatsTest extends TestCase
{
    private const FIRST_ATTEMPT = 3100000000;
    private const INSTALLATION = 999999;

    private int $attempt = self::FIRST_ATTEMPT;

    protected function setUp(): void
    {
        self::cleanUp();
    }

    protected function tearDown(): void
    {
        self::cleanUp();
    }

    private static function cleanUp(): void
    {
        Db::execute(Results::TABLE, 'DELETE FROM ' . Results::TABLE . ' WHERE installation = ? AND attempt_id >= ?', [self::INSTALLATION, self::FIRST_ATTEMPT]);
    }

    private function round(string $activity, string $local, string $learner, array $fields = []): void
    {
        Db::insert(Results::TABLE, $fields + [
            'installation' => self::INSTALLATION,
            'source' => 0,
            'attempt_id' => $this->attempt++,
            'activity' => $activity,
            'content_uid' => 999001,
            'page' => 999001,
            'learner' => hash('sha256', $learner),
            'fe_user' => 0,
            'mode' => 'easy',
            'grade' => 80,
            'finished_at' => (new \DateTimeImmutable($local))->getTimestamp(),
            'crdate' => time(),
        ]);
    }

    /** Elements as ModuleController::activities() lists them. */
    private static function elements(array $passMarks): array
    {
        $list = [];
        foreach ($passMarks as $activity => $pass) {
            $list[self::INSTALLATION . ':' . $activity] = [
                'installation' => self::INSTALLATION,
                'activity' => $activity,
                'label' => 'School A · ' . $activity,
                'settings' => $pass === null ? null : ['pass' => $pass],
            ];
        }
        return $list;
    }

    public function testOnlyTheElementsOfTheListCountAlsoForAll(): void
    {
        $now = (new \DateTimeImmutable('2026-12-17 15:00'))->getTimestamp();
        $this->round('t3-999001', '2026-12-14 10:00', 'anna', ['fe_user' => 7, 'grade' => 70]);
        $this->round('t3-999001', '2026-12-15 23:30', 'anna', ['fe_user' => 7, 'grade' => 60]);
        $this->round('t3-999001', '2026-12-16 00:10', 'guest', ['mode' => 'exam']);
        $this->round('t3-999002', '2026-12-16 09:00', 'ben');
        // "School B": an element on a page the backend user may not read is not in the list.
        $this->round('t3-999003', '2026-12-16 09:00', 'cem');
        $this->round('t3-999003', '2026-12-17 09:00', 'dana');

        $list = self::elements(['t3-999001' => 70, 't3-999002' => null]);
        $week = Stats::forElements($list, 'all', 'w', $now);
        self::assertSame(4, $week['rings']['rounds']);
        self::assertSame(3, $week['now']['people']);
        self::assertSame(['users' => 2, 'guests' => 2], $week['rings']['who']);
        // The element that is gone has no pass mark; the exam round of the guest passed with 80 %.
        self::assertSame(['passed' => 2, 'failed' => 1], $week['rings']['pass']);
        self::assertSame(['School A · t3-999001', 'School A · t3-999002'], array_column($week['top'], 'label'));
        self::assertSame([3, 1], array_column($week['top'], 'rounds'));

        // 23:30 counts for its day, ten past midnight for the next one.
        $days = array_column(Stats::forElements($list, 'all', 'd', $now)['sections'], 'rounds', 'from');
        self::assertSame([1, 1, 2, 0], [$days['2026-12-14'], $days['2026-12-15'], $days['2026-12-16'], $days['2026-12-17']]);

        // One element; an element outside the list cannot be chosen (the numbers stay those of "all").
        $one = Stats::forElements($list, self::INSTALLATION . ':t3-999002', 'w', $now);
        self::assertSame(1, $one['rings']['rounds']);
        self::assertNull($one['rings']['pass']);
        self::assertSame([], $one['top']);
        $foreign = Stats::forElements($list, self::INSTALLATION . ':t3-999003', 'w', $now);
        self::assertTrue($foreign['all']);
        self::assertSame(4, $foreign['rings']['rounds']);
    }

    public function testTheSameActivityOfAnotherInstallationStaysOut(): void
    {
        $now = (new \DateTimeImmutable('2026-12-17 15:00'))->getTimestamp();
        $this->round('t3-999001', '2026-12-14 10:00', 'anna');
        $this->round('t3-999001', '2026-12-14 11:00', 'ben', ['installation' => self::INSTALLATION - 1]);
        try {
            $year = Stats::forElements(self::elements(['t3-999001' => 0]), 'all', 'y', $now);
            self::assertSame(1, $year['rings']['rounds']);
            self::assertSame(['2026'], array_column($year['sections'], 'label'));
        } finally {
            Db::execute(Results::TABLE, 'DELETE FROM ' . Results::TABLE . ' WHERE installation = ? AND attempt_id >= ?', [self::INSTALLATION - 1, self::FIRST_ATTEMPT]);
        }
    }
}
