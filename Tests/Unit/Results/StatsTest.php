<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Results;

use Makewert\Qwissit\Results\Stats;
use PHPUnit\Framework\TestCase;

/**
 * Numbers of the charts under "Results" (OpenSpec results-charts): counted in the time zone of the website, people
 * once per section, sections without rounds with 0, the running section compared with just as many days before,
 * "passed" only with a pass mark, and only elements the user may see.
 */
final class StatsTest extends TestCase
{
    private const ELEMENTS = [
        'a' => ['label' => 'School A · Basics', 'pass' => 70],
        'b' => ['label' => 'School A · House rules', 'pass' => 0],
    ];

    private static function zone(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }

    private static function at(string $local): int
    {
        return (new \DateTimeImmutable($local, self::zone()))->getTimestamp();
    }

    private static function row(string $local, string $learner = 'anna', array $fields = []): array
    {
        return $fields + ['key' => 'a', 'learner' => $learner, 'time' => self::at($local), 'mode' => 'easy', 'grade' => 80, 'user' => true];
    }

    /** Thursday, 17 December 2026, in the afternoon. */
    private static function stats(array $rows, string $period, string $content = 'all', string $now = '2026-12-17 15:00', ?array $elements = null): array
    {
        return Stats::compute($rows, $elements ?? self::ELEMENTS, $content, $period, self::at($now), self::zone(), Stats::names());
    }

    private static function section(array $stats, string $from): array
    {
        foreach ($stats['sections'] as $section) {
            if ($section['from'] === $from) {
                return $section;
            }
        }
        self::fail('no section from ' . $from);
    }

    public function testAPersonOnTwoDaysCountsOnBothDaysAndOnceInTheWeek(): void
    {
        $rows = [self::row('2026-12-14 10:00'), self::row('2026-12-15 10:00')];
        $days = self::stats($rows, 'd');
        self::assertSame(1, self::section($days, '2026-12-14')['people']);
        self::assertSame(1, self::section($days, '2026-12-15')['people']);
        $week = self::section(self::stats($rows, 'w'), '2026-12-14');
        self::assertSame(1, $week['people']);
        self::assertSame(2, $week['rounds']);
    }

    public function testARoundShortlyBeforeMidnightCountsForItsDayInTheTimeZoneOfTheWebsite(): void
    {
        // 23:30 in Berlin is 22:30 UTC, 00:30 in Berlin is 23:30 UTC of the day before.
        $days = self::stats([self::row('2026-12-15 23:30'), self::row('2026-12-13 00:30', 'ben')], 'd');
        self::assertSame(1, self::section($days, '2026-12-15')['rounds']);
        self::assertSame(0, self::section($days, '2026-12-16')['rounds']);
        self::assertSame(1, self::section($days, '2026-12-13')['rounds']);
        self::assertSame(0, self::section($days, '2026-12-12')['rounds']);
        // The same rounds in another time zone fall on other days.
        $utc = Stats::compute([self::row('2026-12-13 00:30')], self::ELEMENTS, 'all', 'd', self::at('2026-12-17 15:00'), new \DateTimeZone('UTC'), Stats::names());
        self::assertSame(1, self::section($utc, '2026-12-12')['rounds']);
    }

    public function testSectionsWithoutRoundsShowZero(): void
    {
        $weeks = self::stats([self::row('2026-11-25 09:00')], 'w');
        self::assertCount(12, $weeks['sections']);
        self::assertSame('2026-09-28', $weeks['sections'][0]['from']);
        self::assertSame('2026-12-14', $weeks['sections'][11]['from']);
        // The running week ends today.
        self::assertSame('2026-12-17', $weeks['sections'][11]['to']);
        self::assertSame(['rounds' => 1, 'people' => 1], ['rounds' => self::section($weeks, '2026-11-23')['rounds'], 'people' => self::section($weeks, '2026-11-23')['people']]);
        self::assertSame(0, self::section($weeks, '2026-11-30')['rounds']);
        self::assertSame(0, self::section($weeks, '2026-11-30')['people']);
        self::assertSame('Wk 48', self::section($weeks, '2026-11-23')['label']);
        self::assertSame('Wk 48 · 23 Nov–29 Nov', self::section($weeks, '2026-11-23')['title']);
        self::assertCount(30, self::stats([], 'd')['sections']);
        self::assertCount(12, self::stats([], 'm')['sections']);
        self::assertSame('Last 12 weeks · 28 Sep 2026 to 17 Dec 2026', $weeks['range']);
    }

    public function testOnAThursdayTheWeekIsComparedWithMondayToThursdayOfTheWeekBefore(): void
    {
        $rows = [
            // this week: 3 rounds of 2 people
            self::row('2026-12-14 09:00'), self::row('2026-12-16 09:00'), self::row('2026-12-17 09:00', 'ben'),
            // week before, Monday to Thursday: 2 rounds of 1 person
            self::row('2026-12-07 09:00'), self::row('2026-12-10 23:59'),
            // Friday to Sunday of the week before are not compared
            self::row('2026-12-11 00:01', 'ben'), self::row('2026-12-13 12:00', 'cem'),
        ];
        $now = self::stats($rows, 'w')['now'];
        self::assertSame('This week so far', $now['name']);
        self::assertSame(2, $now['people']);
        self::assertSame(3, $now['rounds']);
        self::assertSame(1.5, $now['perPerson']);
        self::assertSame(100, $now['peopleChange']);
        self::assertSame(50, $now['roundsChange']);
        self::assertSame('compared with Mon–Thu of the week before', $now['compare']);
    }

    public function testWithoutRoundsInTheDaysComparedThereIsNoChange(): void
    {
        $now = self::stats([self::row('2026-12-17 09:00'), self::row('2026-12-11 09:00')], 'w')['now'];
        self::assertNull($now['peopleChange']);
        self::assertNull($now['roundsChange']);
        // Nobody played yet in the running section: no "rounds per person".
        self::assertNull(self::stats([], 'w')['now']['perPerson']);
    }

    public function testDayMonthAndYearCompareTheSameDays(): void
    {
        $rows = [
            self::row('2026-12-17 09:00'), self::row('2026-12-17 10:00', 'ben'),
            self::row('2026-12-10 09:00'),                  // same weekday before
            self::row('2026-11-17 09:00'),                  // 1–17 of the month before
            self::row('2026-11-18 09:00', 'ben'),           // not compared
            self::row('2025-12-17 23:00'),                  // 1 Jan–17 Dec of the year before
            self::row('2025-12-18 09:00', 'ben'),           // not compared
        ];
        $day = self::stats($rows, 'd')['now'];
        self::assertSame(['Today', 2, 100, 'compared with the same weekday before'], [$day['name'], $day['rounds'], $day['roundsChange'], $day['compare']]);
        $month = self::stats($rows, 'm')['now'];
        self::assertSame([3, 200, 'compared with 1–17 of the month before'], [$month['rounds'], $month['roundsChange'], $month['compare']]);
        $year = self::stats($rows, 'y')['now'];
        self::assertSame([5, 400, 'compared with 1 Jan–17 Dec of the year before'], [$year['rounds'], $year['roundsChange'], $year['compare']]);
    }

    public function testAShorterMonthBeforeEndsOnItsLastDay(): void
    {
        $rows = [self::row('2027-03-30 09:00'), self::row('2027-02-28 09:00'), self::row('2027-02-01 09:00', 'ben')];
        $now = self::stats($rows, 'm', 'all', '2027-03-30 12:00')['now'];
        self::assertSame('compared with 1–28 of the month before', $now['compare']);
        self::assertSame(-50, $now['roundsChange']);
        // On a Monday and on the first day of a month one day is compared.
        self::assertSame('compared with Mon of the week before', self::stats([], 'w', 'all', '2026-12-14 08:00')['now']['compare']);
        self::assertSame('compared with the first day of the month before', self::stats([], 'm', 'all', '2026-12-01 08:00')['now']['compare']);
    }

    public function testMonthsAndYears(): void
    {
        $rows = [self::row('2026-01-31 23:30'), self::row('2024-06-01 00:10'), self::row('2026-12-01 08:00', 'ben')];
        $months = self::stats($rows, 'm');
        self::assertSame(['Jan 26', 'Feb', 'Dec'], [$months['sections'][0]['label'], $months['sections'][1]['label'], $months['sections'][11]['label']]);
        self::assertSame('Jan 2026', $months['sections'][0]['title']);
        self::assertSame(1, $months['sections'][0]['rounds']);
        self::assertSame('2026-01-31', $months['sections'][0]['to']);
        // The round of 2024 is outside the last 12 months.
        self::assertSame(2, $months['rings']['rounds']);
        $years = self::stats($rows, 'y');
        self::assertSame(['2024', '2025', '2026'], array_column($years['sections'], 'label'));
        self::assertSame([1, 0, 2], array_column($years['sections'], 'rounds'));
        self::assertSame('All years · 1 Jan 2024 to 17 Dec 2026', $years['range']);
        // The lines of all years have a point per month: January of the first year to the running month.
        self::assertCount(36, $years['months']);
        self::assertSame(['Jan 24', 'Jun 24', 'Dec 26'], [$years['months'][0]['label'], $years['months'][5]['label'], $years['months'][35]['label']]);
        self::assertSame(['Jun 2024', 1, 1], [$years['months'][5]['title'], $years['months'][5]['rounds'], $years['months'][5]['people']]);
        self::assertSame([0, 1, 1], [$years['months'][6]['rounds'], $years['months'][24]['rounds'], $years['months'][35]['rounds']]);
        self::assertNull($months['months']);
        // Without any round the chart shows the running year.
        self::assertSame(['2026'], array_column(self::stats([], 'y')['sections'], 'label'));
    }

    public function testLevelsAndWhoPlays(): void
    {
        $rows = [
            self::row('2026-12-15 09:00', 'anna', ['mode' => 'easy']),
            self::row('2026-12-15 09:10', 'anna', ['mode' => 'medium']),
            self::row('2026-12-16 09:00', 'guest1', ['mode' => 'exam', 'user' => false]),
            self::row('2026-12-16 09:00', 'guest2', ['mode' => 'easy', 'user' => false]),
        ];
        $stats = self::stats($rows, 'w');
        self::assertSame(['easy' => 2, 'medium' => 1, 'hard' => 0, 'extra' => 0, 'exam' => 1, 'trial' => 0], $stats['rings']['levels']);
        self::assertSame(['easy' => 2, 'medium' => 1, 'hard' => 0, 'extra' => 0, 'exam' => 1, 'trial' => 0], self::section($stats, '2026-12-14')['levels']);
        // Extra and trial only show when there are such rounds.
        self::assertSame(['easy', 'medium', 'hard', 'exam'], $stats['shown']);
        self::assertSame(['users' => 2, 'guests' => 2], $stats['rings']['who']);
        self::assertSame(4, $stats['rings']['rounds']);
        self::assertSame(3, self::section($stats, '2026-12-14')['people']);
    }

    public function testPassedCountsOnlyRoundsWithAPassMarkAndNoTrialRounds(): void
    {
        $rows = [
            self::row('2026-12-15 09:00', 'anna', ['grade' => 70]),
            self::row('2026-12-15 09:10', 'anna', ['grade' => 69]),
            self::row('2026-12-15 09:20', 'anna', ['grade' => 100, 'mode' => 'trial']),
            self::row('2026-12-15 09:30', 'anna', ['grade' => 100, 'key' => 'b']),
        ];
        self::assertSame(['passed' => 1, 'failed' => 1], self::stats($rows, 'w')['rings']['pass']);
        self::assertSame(['passed' => 1, 'failed' => 1], self::stats($rows, 'w', 'a')['rings']['pass']);
        // An element without a pass mark: no ring "Passed".
        $b = self::stats($rows, 'w', 'b');
        self::assertNull($b['rings']['pass']);
        self::assertSame(1, $b['rings']['rounds']);
        self::assertFalse($b['all']);
        self::assertSame([], $b['top']);
    }

    public function testOnlyElementsTheUserMaySeeAreCounted(): void
    {
        $rows = [self::row('2026-12-15 09:00'), self::row('2026-12-15 09:00', 'ben', ['key' => 'school-b']), self::row('2026-12-16 09:00', 'cem', ['key' => 'school-b'])];
        $stats = self::stats($rows, 'w');
        self::assertSame(1, $stats['rings']['rounds']);
        self::assertSame(1, self::section($stats, '2026-12-14')['people']);
        self::assertSame([['label' => 'School A · Basics', 'rounds' => 1]], $stats['top']);
        // An element the user may not see cannot be chosen either: the numbers stay those of "all".
        $chosen = self::stats($rows, 'w', 'school-b');
        self::assertTrue($chosen['all']);
        self::assertSame(1, $chosen['rings']['rounds']);
    }

    public function testMostPlayedContentShowsTheTenWithTheMostRounds(): void
    {
        $elements = [];
        $rows = [];
        for ($i = 1; $i <= 12; $i++) {
            $elements['e' . $i] = ['label' => sprintf('Element %02d', $i), 'pass' => 0];
            for ($n = 0; $n < ($i === 12 ? 2 : $i); $n++) {
                $rows[] = self::row('2026-12-15 09:00', 'anna', ['key' => 'e' . $i]);
            }
        }
        $top = self::stats($rows, 'w', 'all', '2026-12-17 15:00', $elements)['top'];
        self::assertCount(10, $top);
        self::assertSame(['label' => 'Element 11', 'rounds' => 11], $top[0]);
        // Same number of rounds: by name.
        self::assertSame(['Element 02', 'Element 12'], [$top[9]['label'], $top[10]['label'] ?? 'Element 12']);
    }

    public function testRoundsOfTheFutureAndBeforeThePeriodAreLeftOut(): void
    {
        $stats = self::stats([self::row('2026-12-18 09:00'), self::row('2026-11-17 23:59'), self::row('2026-11-18 00:00', 'ben')], 'd');
        self::assertSame(1, $stats['rings']['rounds']);
        self::assertSame('2026-11-18', $stats['sections'][0]['from']);
        self::assertSame(self::at('2026-11-18 00:00'), Stats::since('d', self::at('2026-12-17 15:00'), self::zone()));
        self::assertSame(self::at('2026-09-28 00:00'), Stats::since('w', self::at('2026-12-17 15:00'), self::zone()));
        self::assertSame(self::at('2026-01-01 00:00'), Stats::since('m', self::at('2026-12-17 15:00'), self::zone()));
        self::assertSame(0, Stats::since('y', self::at('2026-12-17 15:00'), self::zone()));
    }
}
