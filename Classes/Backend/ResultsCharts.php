<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Results\Stats;
use Makewert\Qwissit\Service\T;

/**
 * The charts of the module area "Results" (OpenSpec results-charts): the numbers of Stats as JSON in a
 * <script type="application/json"> (no script that runs: the content security policy of the backend stays as it
 * is), drawn by Resources/Public/JavaScript/results-charts.js, and the note "How it is counted".
 */
final class ResultsCharts
{
    /** The place of the charts with their numbers and texts. */
    public static function html(array $stats): string
    {
        $stats['lang'] = T::lang();
        $stats['texts'] = self::texts($stats);
        $json = json_encode($stats, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        return '<div data-qw-stats></div><script type="application/json" id="qw-stats">' . ($json === false ? '{}' : $json) . '</script>';
    }

    /** Texts the script shows. */
    private static function texts(array $stats): array
    {
        $levels = [];
        foreach (Stats::LEVELS as $level) {
            $levels[$level] = Block::levelName($level);
        }
        return [
            /* a share, as "64 %" */
            'percent' => str_replace('%%', '%', T::__('%d %%')),
            'people' => T::__('People'),
            'rounds' => T::__('Rounds'),
            /* 1: "This week so far", 2: "People" or "Rounds" */
            'nowPeople' => T::f('%1$s: %2$s', $stats['now']['name'], T::__('People')),
            'nowRounds' => T::f('%1$s: %2$s', $stats['now']['name'], T::__('Rounds')),
            'perPerson' => T::__('Rounds per person'),
            'samePeriod' => T::__('in the same period'),
            'running' => T::__('still running'),
            'lineTitle' => T::__('People and rounds over time'),
            'lineNote' => T::__('The last point is still running (until today).'),
            'levelsTitle' => T::__('Levels over time'),
            'levelsSub' => T::__('stacked per section of time'),
            'levelsNote' => T::__('The hatched column is still running (until today).'),
            'topTitle' => T::__('Most played content'),
            'topSub' => T::__('Rounds in the period'),
            'sharesTitle' => T::__('Shares in the period'),
            /* 1: "Last 12 weeks", 2: number of rounds */
            'sharesSub' => T::f('%1$s · finished rounds: %2$s', $stats['rangeName'], '%s'),
            'ringLevels' => T::__('Levels'),
            'roundsBelow' => T::__('Rounds'),
            'ringWho' => T::__('Who plays'),
            'users' => T::__('Logged in'),
            'guests' => T::__('Guests'),
            /* below the share in the ring: "63 % logged in" */
            'usersBelow' => T::__('logged in'),
            'ringPass' => T::__('Passed'),
            'passed' => T::__('Passed'),
            'failed' => T::__('Not passed'),
            /* below the share in the ring: "66 % passed" */
            'passedBelow' => T::__('passed'),
            'none' => T::__('No rounds in this period.'),
            'levels' => $levels,
        ];
    }

    /** "How it is counted": rounds, people, change and passed in one sentence each. */
    public static function how(): string
    {
        $e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lines = [
            [T::__('Rounds'), T::__('finished rounds, counted on the day they ended in the time zone of the website. Rounds that were started and not finished are not counted.')],
            [T::__('People'), T::__('different learners (logged in or as a guest) who finished at least one round in the section of time. Someone who plays on Monday and on Tuesday counts on both days, but only once in the week.')],
            [T::__('Change'), T::__('compared with just as many days of the section before (this week Monday to Thursday with Monday to Thursday of the week before). Otherwise every running week would look like a drop.')],
            [T::__('Passed'), T::__('rounds with a grade from the pass mark of their content on, among all rounds with a pass mark. Trial rounds and content without a pass mark are left out; without such rounds there is no ring.')],
        ];
        $html = '<details class="qw-how"><summary>' . $e(T::__('How it is counted')) . '</summary>';
        foreach ($lines as [$term, $text]) {
            $html .= '<p><b>' . $e($term) . '</b> = ' . $e($text) . '</p>';
        }
        return $html . '</details>';
    }
}
