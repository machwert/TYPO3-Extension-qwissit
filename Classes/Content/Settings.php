<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Content;

use Makewert\Qwissit\Compat\FlexForm;
use Makewert\Qwissit\Service\Db;

/**
 * Settings of a content element "Qwissit quiz", read from its FlexForm. A call of the element's script never
 * trusts the browser: it names page and uid, and the settings are read from the saved record.
 *
 * The uid of an element is the uid of its record in the default language (also on translated pages), so rounds
 * on a German and a French page count together. A course of a "whole set" element plays under "<uid>c<course>".
 */
final class Settings
{
    public const CTYPE = 'qwissit_quiz';
    public const CTYPE_PROGRESS = 'qwissit_progress';
    public const LEVELS = ['easy', 'medium', 'hard', 'extra'];
    public const PRACTICE = [6, 12, 20];
    public const EXAM = [12, 20, 30];
    public const TABS = ['learn', 'practise', 'exam'];
    public const SCOPES = ['course', 'set', 'exam'];
    public const TRIAL_QUESTIONS = 12;
    /** Display on the page: '' = the setting of the site (Settings › Display), standard = tabs and mosaic, buttons = one button per level. */
    public const DISPLAYS = ['standard', 'buttons'];

    /**
     * Settings with defaults, checked.
     *
     * @param array $flex values of the FlexForm (set "q:12" or "l:3", scope, course, …)
     * @param int $uid uid of the element (default language)
     * @param int $page page of the element
     */
    public static function fromFlex(array $flex, int $uid, int $page): array
    {
        $bool = static function ($value, bool $fallback): bool {
            if ($value === null || $value === '') {
                return $fallback;
            }
            return !in_array(strtolower((string)$value), ['0', 'false', 'no', 'off'], true);
        };
        $setValue = (string)($flex['set'] ?? '');
        $source = str_starts_with($setValue, 'l:') ? 'local' : 'qwissit';
        $setId = max(0, (int)substr($setValue, 2));
        $course = max(0, (int)($flex['course'] ?? 0));
        $scope = (string)($flex['scope'] ?? 'course');
        $scope = in_array($scope, self::SCOPES, true) ? $scope : 'course';
        $practice = (int)($flex['questions'] ?? 20);
        $exam = (int)($flex['examQuestions'] ?? 30);
        $first = strtolower((string)($flex['firstTab'] ?? ''));
        // Order of the tabs as a short value of the FlexForm (lpe = learn, practise, exam …).
        $letters = ['l' => 'learn', 'p' => 'practise', 'e' => 'exam'];
        $code = strtolower((string)($flex['tabOrder'] ?? ''));
        $order = preg_match('/^[lpe]{3}$/D', $code) ? array_map(static fn(string $c): string => $letters[$c], str_split($code)) : [];
        $order = array_values(array_unique($order));
        $order = array_merge($order, array_values(array_diff(self::TABS, $order)));
        $settings = [
            'uid' => (string)$uid,
            'contentUid' => $uid,
            'page' => $page,
            'source' => $source,
            'set' => $setId,
            'scope' => $scope,
            'course' => $scope === 'course' ? $course : 0,
            'learn' => $bool($flex['learn'] ?? null, true),
            'practise' => $bool($flex['practise'] ?? null, true),
            'exam' => $bool($flex['exam'] ?? null, true),
            'questions' => in_array($practice, self::PRACTICE, true) ? $practice : 20,
            'examQuestions' => in_array($exam, self::EXAM, true) ? $exam : 30,
            'timeLimit' => max(0, min(600, (int)($flex['timeLimit'] ?? 0))),
            'pass' => max(0, min(100, (int)($flex['pass'] ?? 80))),
            // What the exam shows at its end besides the grade: every question, only the ones answered right, none.
            'examReview' => in_array((string)($flex['examReview'] ?? ''), \Makewert\Qwissit\Local\Engine::REVIEWS, true) ? (string)$flex['examReview'] : 'all',
            'guests' => $bool($flex['guests'] ?? null, false),
            'loginPage' => max(0, (int)($flex['loginPage'] ?? 0)),
            'lang' => '',
            'setExam' => $bool($flex['setExam'] ?? null, true),
            'tabOrder' => $order,
            'firstTab' => in_array($first, self::TABS, true) ? $first : '',
            'display' => in_array((string)($flex['display'] ?? ''), self::DISPLAYS, true) ? (string)$flex['display'] : '',
            // The round in a window over the page: '' = the setting of the site, '1' yes, '0' no.
            'window' => in_array((string)($flex['window'] ?? ''), ['0', '1'], true) ? (string)$flex['window'] : '',
        ];
        // A course element without a course is the exam of the whole set: no learning page, no levels.
        if ($settings['scope'] === 'course' && $settings['course'] === 0) {
            $settings['scope'] = 'exam';
        }
        if ($settings['scope'] === 'exam') {
            $settings['learn'] = false;
            $settings['practise'] = false;
            $settings['exam'] = true;
        }
        return $settings;
    }

    /** Settings of a tt_content row (any language: its record in the default language counts). */
    public static function fromRow(array $row): ?array
    {
        if (($row['CType'] ?? '') !== self::CTYPE) {
            return null;
        }
        $uid = self::defaultUid($row);
        if ($uid !== (int)$row['uid']) {
            $default = Db::row('tt_content', 'SELECT uid, pid, CType, pi_flexform FROM tt_content WHERE uid = ? AND deleted = 0', [$uid]);
            if ($default !== null && $default['CType'] === self::CTYPE) {
                $row = $default + $row;
            }
        }
        $flex = FlexForm::toArray((string)($row['pi_flexform'] ?? ''));
        return self::fromFlex(is_array($flex) ? $flex : [], $uid, (int)$row['pid']);
    }

    /** uid of the record in the default language. */
    public static function defaultUid(array $row): int
    {
        $parent = (int)($row['l18n_parent'] ?? 0);
        return ((int)($row['sys_language_uid'] ?? 0)) > 0 && $parent > 0 ? $parent : (int)$row['uid'];
    }

    /** Activity id at Qwissit. */
    public static function activity(string $uid): string
    {
        return 't3-' . $uid;
    }

    /** Element uid and play uid of an activity id: [contentUid, uid] or null. */
    public static function parseActivity(string $activity): ?array
    {
        return preg_match('/^t3-([1-9]\d{0,9})((?:c[1-9]\d{0,9})?)$/D', $activity, $m) ? [(int)$m[1], $m[1] . $m[2]] : null;
    }

    /**
     * Settings of what a uid plays, or null. A set element plays under its own uid the exam of the whole set, and
     * under "<uid>c<course>" each of its courses; whether the course belongs to the set is checked by the caller.
     */
    public static function find(array $element, string $uid): ?array
    {
        if ($uid === $element['uid']) {
            if ($element['scope'] !== 'set') {
                return $element;
            }
            return $element['setExam'] ? self::setExam($element) : null;
        }
        if ($element['scope'] === 'set' && preg_match('/^' . preg_quote($element['uid'], '/') . 'c([1-9]\d{0,9})$/D', $uid, $m)) {
            return self::forCourse($element, (int)$m[1]);
        }
        return null;
    }

    public static function forCourse(array $settings, int $course): array
    {
        return [
            'scope' => 'course',
            'course' => $course,
            'uid' => $settings['uid'] . 'c' . $course,
            'parent' => $settings['uid'],
            'setExam' => false,
        ] + $settings;
    }

    public static function setExam(array $settings): array
    {
        return [
            'scope' => 'exam',
            'course' => 0,
            'learn' => false,
            'practise' => false,
            'exam' => true,
            'parent' => $settings['uid'],
        ] + $settings;
    }

    /** Target of a round at Qwissit. */
    public static function target(array $settings, string $mode): array
    {
        $target = ['set' => $settings['set'], 'course' => $settings['course'] ?: null];
        if ($mode === 'trial') {
            return $target + ['mode' => 'trial'];
        }
        if ($mode === 'exam') {
            return $target + [
                'mode' => 'exam',
                'questions' => $settings['examQuestions'],
                'time_limit' => $settings['timeLimit'],
                'pausable' => false,
                'review' => (string)($settings['examReview'] ?? 'all'),
            ];
        }
        return $target + ['mode' => 'level', 'level' => $mode, 'questions' => $settings['questions']];
    }
}
