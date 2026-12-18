<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Results;

use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;

/**
 * Numbers for the charts of the area "Results": people and rounds per day, week, month or year, the levels, who
 * plays, how many passed and the most played content. compute() needs no TYPO3 and no database: it gets the rows of
 * the finished rounds and the elements the backend user may see, and counts in the time zone of the website. The
 * WordPress plugin has the same calculation (class-qwissit-results-stats.php); a test compares both.
 */
final class Stats
{
    public const PERIODS = ['d', 'w', 'm', 'y'];
    public const LEVELS = ['easy', 'medium', 'hard', 'extra', 'exam', 'trial'];
    /** Sections of a period: the last 30 days, 12 weeks (Monday to Sunday) and 12 months; "y" shows every year. */
    public const SECTIONS = ['d' => 30, 'w' => 12, 'm' => 12];
    public const TOP = 10;

    /** Texts of dates and sections in the language of the backend user (English is the source text). */
    public static function names(): array
    {
        return [
            'months' => explode(',', T::__('Jan,Feb,Mar,Apr,May,Jun,Jul,Aug,Sep,Oct,Nov,Dec')),
            'weekdays' => explode(',', T::__('Mon,Tue,Wed,Thu,Fri,Sat,Sun')),
            /* %d: number of the calendar week */
            'week' => T::__('Wk %d'),
            /* 1: day, 2: number of the month, 3: short name of the month */
            'short' => T::__('%1$d %3$s'),
            /* 1: day, 2: number of the month, 3: short name of the month, 4: year */
            'full' => T::__('%1$d %3$s %4$d'),
            'range' => [
                'd' => T::__('Last 30 days'),
                'w' => T::__('Last 12 weeks'),
                'm' => T::__('Last 12 months'),
                'y' => T::__('All years'),
            ],
            /* 1: "Last 12 weeks", 2: first day, 3: last day */
            'rangeText' => T::__('%1$s · %2$s to %3$s'),
            'now' => [
                'd' => T::__('Today'),
                'w' => T::__('This week so far'),
                'm' => T::__('This month so far'),
                'y' => T::__('This year so far'),
            ],
            'compare' => [
                'd' => T::__('compared with the same weekday before'),
                /* %s: days as "Mon–Thu" */
                'w' => T::__('compared with %s of the week before'),
                /* 1: first day, 2: last day, as "1–17" */
                'm' => T::__('compared with %1$d–%2$d of the month before'),
                'm1' => T::__('compared with the first day of the month before'),
                /* %s: days as "1 Jan–17 Dec" */
                'y' => T::__('compared with %s of the year before'),
            ],
        ];
    }

    /**
     * @param iterable<array{key:string,learner:string,time:int,mode:string,grade:int,user:bool}> $rows finished rounds:
     *        key of the element, pseudonym, end as Unix time, mode, grade in percent, played by a logged-in user
     * @param array<string,array{label:string,pass:int}> $elements elements the user may see: key => name and pass
     *        mark in percent (0 = none). Rounds of any other element are not counted.
     * @param string $content "all" or the key of one element
     * @param string $period d, w, m or y
     * @param int $now Unix time of "today"
     * @param array $names see names()
     */
    public static function compute(iterable $rows, array $elements, string $content, string $period, int $now, \DateTimeZone $zone, array $names): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'w';
        $all = $content === 'all' || !isset($elements[$content]);
        $today = self::day((new \DateTimeImmutable('@' . $now))->setTimezone($zone)->format('Y-m-d'), $zone);
        $todayKey = $today->format('Y-m-d');
        [$prevFrom, $prevTo, $compare] = self::comparison($period, $today, $names);

        $dayOf = [];
        $sectionOf = [];
        $sections = [];
        $nowPeople = [];
        $prev = ['rounds' => 0, 'people' => []];
        $levels = array_fill_keys(self::LEVELS, 0);
        $who = ['users' => 0, 'guests' => 0];
        $pass = ['passed' => 0, 'failed' => 0];
        $played = [];
        $total = 0;
        $first = self::firstDay($period, $today);
        $firstYear = (int)$today->format('Y');
        $months = [];

        foreach ($rows as $row) {
            $key = (string)$row['key'];
            if (!isset($elements[$key]) || (!$all && $key !== $content)) {
                continue;
            }
            $time = (int)$row['time'];
            // Every time zone is whole quarters of an hour away from UTC: one lookup per quarter of an hour.
            $quarter = intdiv($time, 900);
            $day = $dayOf[$quarter] ??= (new \DateTimeImmutable('@' . $time))->setTimezone($zone)->format('Y-m-d');
            if ($day > $todayKey || ($first !== null && $day < $first)) {
                continue;
            }
            $section = $sectionOf[$day] ??= self::section($period, $day, $zone);
            $learner = (string)$row['learner'];
            $mode = (string)$row['mode'];
            $sections[$section] ??= ['rounds' => 0, 'people' => [], 'levels' => array_fill_keys(self::LEVELS, 0)];
            ++$sections[$section]['rounds'];
            $sections[$section]['people'][$learner] = true;
            if (isset($levels[$mode])) {
                ++$sections[$section]['levels'][$mode];
                ++$levels[$mode];
            }
            ++$total;
            ++$who[!empty($row['user']) ? 'users' : 'guests'];
            $mark = (int)$elements[$key]['pass'];
            if ($mark > 0 && $mode !== 'trial') {
                ++$pass[(int)$row['grade'] >= $mark ? 'passed' : 'failed'];
            }
            $played[$key] = ($played[$key] ?? 0) + 1;
            if ($day >= $prevFrom && $day <= $prevTo) {
                ++$prev['rounds'];
                $prev['people'][$learner] = true;
            }
            if ($period === 'y') {
                $firstYear = min($firstYear, (int)substr($day, 0, 4));
                $month = substr($day, 0, 7);
                $months[$month] ??= ['rounds' => 0, 'people' => []];
                ++$months[$month]['rounds'];
                $months[$month]['people'][$learner] = true;
            }
        }

        $list = [];
        foreach (self::frames($period, $today, $firstYear, $zone) as [$section, $from, $to]) {
            $data = $sections[$section] ?? null;
            $list[] = [
                'label' => self::label($period, $from, $names),
                'title' => self::title($period, $from, $to, $names),
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'people' => $data ? count($data['people']) : 0,
                'rounds' => $data ? $data['rounds'] : 0,
                'levels' => $data ? $data['levels'] : array_fill_keys(self::LEVELS, 0),
            ];
        }
        $last = $list[count($list) - 1];
        // All years: the lines over time have a point per month, from January of the first year to this month.
        $perMonth = null;
        if ($period === 'y') {
            $perMonth = [];
            $thisMonth = $today->modify('first day of this month');
            for ($from = self::day($firstYear . '-01-01', $zone); $from <= $thisMonth; $from = $from->modify('+1 month')) {
                $data = $months[$from->format('Y-m')] ?? null;
                $perMonth[] = [
                    // always with the year ("Feb 25"): the axis shows only some of the months
                    'label' => $names['months'][(int)$from->format('n') - 1] . ' ' . $from->format('y'),
                    'title' => self::title('m', $from, $from, $names),
                    'people' => $data ? count($data['people']) : 0,
                    'rounds' => $data ? $data['rounds'] : 0,
                ];
            }
        }
        $prevPeople = count($prev['people']);
        $change = static fn(int $now, int $before): ?int => $before > 0 ? (int)round(($now - $before) / $before * 100) : null;

        $shown = ['easy', 'medium', 'hard'];
        foreach (['extra', 'exam', 'trial'] as $level) {
            if ($levels[$level] > 0) {
                $shown[] = $level;
            }
        }
        $top = [];
        if ($all) {
            foreach ($played as $key => $rounds) {
                $top[] = ['label' => (string)$elements[$key]['label'], 'rounds' => $rounds];
            }
            usort($top, static fn(array $a, array $b): int => [$b['rounds'], $a['label']] <=> [$a['rounds'], $b['label']]);
            $top = array_slice($top, 0, self::TOP);
        }

        return [
            'period' => $period,
            'all' => $all,
            'range' => sprintf($names['rangeText'], $names['range'][$period], self::full(self::day($list[0]['from'], $zone), $names), self::full($today, $names)),
            'rangeName' => $names['range'][$period],
            'sections' => $list,
            'months' => $perMonth,
            'shown' => $shown,
            'now' => [
                'name' => $names['now'][$period],
                'people' => $last['people'],
                'rounds' => $last['rounds'],
                'perPerson' => $last['people'] > 0 ? round($last['rounds'] / $last['people'], 1) : null,
                // Without rounds in the days compared there is no change to show.
                'peopleChange' => $prev['rounds'] > 0 ? $change($last['people'], $prevPeople) : null,
                'roundsChange' => $change($last['rounds'], $prev['rounds']),
                'compare' => $compare,
            ],
            'rings' => [
                'rounds' => $total,
                'levels' => $levels,
                'who' => $who,
                'pass' => $pass['passed'] + $pass['failed'] > 0 ? $pass : null,
            ],
            'top' => $top,
        ];
    }

    /**
     * The numbers for elements of the module: reads the finished rounds of the period (one query, a few columns)
     * and counts them in the time zone of TYPO3.
     *
     * @param array<string,array{installation:int,activity:string,label:string,settings:?array}> $list elements the
     *        backend user may see ("<installation>:<activity>" => element), as the choice of the module lists them
     */
    public static function forElements(array $list, string $content, string $period, ?int $now = null): array
    {
        $now ??= time();
        $zone = new \DateTimeZone(date_default_timezone_get());
        $elements = [];
        foreach ($list as $key => $item) {
            $elements[(string)$key] = ['label' => (string)$item['label'], 'pass' => (int)($item['settings']['pass'] ?? 0)];
        }
        $period = in_array($period, self::PERIODS, true) ? $period : 'w';
        return self::compute(self::rows($list, $content, self::since($period, $now, $zone)), $elements, $content, $period, $now, $zone, self::names());
    }

    /**
     * Finished rounds from a time on, row by row. The query narrows to the activities of the list; which
     * installation an activity belongs to is checked by compute() with the key.
     *
     * @return \Generator<array{key:string,learner:string,time:int,mode:string,grade:int,user:bool}>
     */
    public static function rows(array $list, string $content, int $since): \Generator
    {
        if (isset($list[$content])) {
            $list = [$content => $list[$content]];
        }
        $activities = array_values(array_unique(array_map(static fn(array $item): string => (string)$item['activity'], $list)));
        if ($activities === []) {
            return;
        }
        $sql = 'SELECT installation, activity, learner, fe_user, mode, grade, finished_at FROM ' . Results::TABLE . ' WHERE finished_at >= ?';
        $params = [$since];
        // Very many elements: no list in the query, compute() leaves the other rounds out.
        if (count($activities) <= 500) {
            $sql .= ' AND activity IN (' . Db::marks($activities) . ')';
            $params = array_merge($params, $activities);
        }
        $result = Db::connection(Results::TABLE)->executeQuery($sql, $params);
        while (($row = $result->fetchAssociative()) !== false) {
            yield [
                'key' => $row['installation'] . ':' . $row['activity'],
                // A pseudonym belongs to its installation: the same person on two sites counts twice.
                'learner' => $row['installation'] . ':' . $row['learner'],
                'time' => (int)$row['finished_at'],
                'mode' => (string)$row['mode'],
                'grade' => (int)$row['grade'],
                'user' => (int)$row['fe_user'] > 0,
            ];
        }
    }

    /** First day (Y-m-d) of the rounds a period needs, null for all of them (year). */
    public static function firstDay(string $period, \DateTimeImmutable $today): ?string
    {
        switch ($period) {
            case 'd':
                return $today->modify('-' . (self::SECTIONS['d'] - 1) . ' days')->format('Y-m-d');
            case 'w':
                return self::monday($today)->modify('-' . (self::SECTIONS['w'] - 1) . ' weeks')->format('Y-m-d');
            case 'm':
                return $today->modify('first day of this month')->modify('-' . (self::SECTIONS['m'] - 1) . ' months')->format('Y-m-d');
        }
        return null;
    }

    /** Unix time from which the rounds of a period are needed (0 = all), for the query. */
    public static function since(string $period, int $now, \DateTimeZone $zone): int
    {
        $today = self::day((new \DateTimeImmutable('@' . $now))->setTimezone($zone)->format('Y-m-d'), $zone);
        $first = self::firstDay(in_array($period, self::PERIODS, true) ? $period : 'w', $today);
        return $first === null ? 0 : (new \DateTimeImmutable($first . ' 00:00:00', $zone))->getTimestamp();
    }

    /** A day at noon: adding days and months never slips over a change of the clock. */
    private static function day(string $day, \DateTimeZone $zone): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day . ' 12:00:00', $zone);
    }

    private static function monday(\DateTimeImmutable $day): \DateTimeImmutable
    {
        return $day->modify('-' . ((int)$day->format('N') - 1) . ' days');
    }

    /** The section a day belongs to. */
    private static function section(string $period, string $day, \DateTimeZone $zone): string
    {
        switch ($period) {
            case 'd':
                return $day;
            case 'w':
                return self::day($day, $zone)->format('o-W');
            case 'm':
                return substr($day, 0, 7);
        }
        return substr($day, 0, 4);
    }

    /**
     * The sections of the chart, oldest first; the last one is still running and ends today.
     *
     * @return list<array{0:string,1:\DateTimeImmutable,2:\DateTimeImmutable}> section, first and last day
     */
    private static function frames(string $period, \DateTimeImmutable $today, int $firstYear, \DateTimeZone $zone): array
    {
        $frames = [];
        if ($period === 'y') {
            $year = (int)$today->format('Y');
            for ($y = $firstYear; $y <= $year; $y++) {
                $frames[] = [(string)$y, self::day($y . '-01-01', $zone), $y === $year ? $today : self::day($y . '-12-31', $zone)];
            }
            return $frames;
        }
        for ($i = self::SECTIONS[$period] - 1; $i >= 0; $i--) {
            if ($period === 'd') {
                $from = $to = $today->modify('-' . $i . ' days');
            } elseif ($period === 'w') {
                $from = self::monday($today)->modify('-' . $i . ' weeks');
                $to = $from->modify('+6 days');
            } else {
                $from = $today->modify('first day of this month')->modify('-' . $i . ' months');
                $to = $from->modify('last day of this month');
            }
            $frames[] = [self::section($period, $from->format('Y-m-d'), $zone), $from, $i === 0 ? $today : $to];
        }
        return $frames;
    }

    /**
     * The days the running section is compared with: just as many days from the start of the section before.
     *
     * @return array{0:string,1:string,2:string} first day, last day (Y-m-d) and the comparison in words
     */
    private static function comparison(string $period, \DateTimeImmutable $today, array $names): array
    {
        if ($period === 'd') {
            $day = $today->modify('-7 days')->format('Y-m-d');
            return [$day, $day, $names['compare']['d']];
        }
        if ($period === 'w') {
            $days = (int)$today->format('N');
            $from = self::monday($today)->modify('-7 days');
            $words = $names['weekdays'][0] . ($days > 1 ? '–' . $names['weekdays'][$days - 1] : '');
            return [$from->format('Y-m-d'), $from->modify('+' . ($days - 1) . ' days')->format('Y-m-d'), sprintf($names['compare']['w'], $words)];
        }
        if ($period === 'm') {
            $from = $today->modify('first day of this month')->modify('-1 month');
            // A shorter month before ends on its last day.
            $days = min((int)$today->format('j'), (int)$from->format('t'));
            $words = $days > 1 ? sprintf($names['compare']['m'], 1, $days) : $names['compare']['m1'];
            return [$from->format('Y-m-d'), $from->modify('+' . ($days - 1) . ' days')->format('Y-m-d'), $words];
        }
        $year = (int)$today->format('Y') - 1;
        $from = $today->setDate($year, 1, 1);
        $month = (int)$today->format('n');
        $to = $today->setDate($year, $month, min((int)$today->format('j'), (int)$today->setDate($year, $month, 1)->format('t')));
        $words = self::short($from, $names) . ($to > $from ? '–' . self::short($to, $names) : '');
        return [$from->format('Y-m-d'), $to->format('Y-m-d'), sprintf($names['compare']['y'], $words)];
    }

    private static function short(\DateTimeImmutable $day, array $names): string
    {
        return sprintf($names['short'], (int)$day->format('j'), (int)$day->format('n'), $names['months'][(int)$day->format('n') - 1]);
    }

    private static function full(\DateTimeImmutable $day, array $names): string
    {
        return sprintf($names['full'], (int)$day->format('j'), (int)$day->format('n'), $names['months'][(int)$day->format('n') - 1], (int)$day->format('Y'));
    }

    /** Text below the axis: "17 Dec", "Wk 51", "Dec" ("Jan 26" at the turn of the year), "2026". */
    private static function label(string $period, \DateTimeImmutable $from, array $names): string
    {
        switch ($period) {
            case 'd':
                return self::short($from, $names);
            case 'w':
                return sprintf($names['week'], (int)$from->format('W'));
            case 'm':
                return $names['months'][(int)$from->format('n') - 1] . ($from->format('n') === '1' ? ' ' . $from->format('y') : '');
        }
        return $from->format('Y');
    }

    /** Heading of the tooltip: "Thu 17 Dec 2026", "Wk 48 · 23 Nov–29 Nov", "Dec 2026", "2026". */
    private static function title(string $period, \DateTimeImmutable $from, \DateTimeImmutable $to, array $names): string
    {
        switch ($period) {
            case 'd':
                return $names['weekdays'][(int)$from->format('N') - 1] . ' ' . self::full($from, $names);
            case 'w':
                return sprintf($names['week'], (int)$from->format('W')) . ' · ' . self::short($from, $names) . '–' . self::short($to, $names);
            case 'm':
                return $names['months'][(int)$from->format('n') - 1] . ' ' . $from->format('Y');
        }
        return $from->format('Y');
    }
}
