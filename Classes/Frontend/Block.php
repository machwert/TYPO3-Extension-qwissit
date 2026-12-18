<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Frontend;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Backend\Links;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;

/**
 * The content element "Qwissit quiz": tabs Learning page | Practise (levels) | Exam, or a whole set as a list of
 * courses (ported from the WordPress plugin, same HTML and classes, so the script and the styles are shared).
 *
 * The page holds only what every visitor may see (names, tabs, levels). What belongs to a person – progress, a
 * running round, its start token – is asked for by the script after the page has loaded, so pages from the page
 * cache work as well.
 */
final class Block
{
    /** Sandbox of the frames: scripts, but no access to this site. */
    public const SANDBOX = 'allow-scripts';

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** How a set runs on this site: full, trial or locked; null if the catalogue does not know it. */
    public static function state(?array $set, ?array $course): ?string
    {
        if (!$set) {
            return null;
        }
        if (!empty($set['usable'])) {
            return 'full';
        }
        return $course && !empty($course['trial']) ? 'trial' : 'locked';
    }

    /** Levels of a course with questions, in their order. @return array<string,int> */
    public static function levels(?array $course): array
    {
        $levels = [];
        foreach (Settings::LEVELS as $level) {
            $count = (int)($course['levels'][$level] ?? 0);
            if ($count > 0) {
                $levels[$level] = $count;
            }
        }
        return $levels;
    }

    /**
     * Questions of an exam: the set number, at most as many as the course (or, without a course, the whole set) has.
     * The engine takes no more either.
     */
    public static function examSize(array $settings, array $set, ?array $course): int
    {
        $courses = $course !== null ? [$course] : ($set['courses'] ?? []);
        $all = 0;
        foreach ($courses as $one) {
            $all += array_sum(self::levels($one));
        }
        return $all > 0 ? min($all, (int)$settings['examQuestions']) : (int)$settings['examQuestions'];
    }

    /** @return string[] learn, practise, exam */
    public static function tabs(array $settings, ?array $course, string $state): array
    {
        $tabs = [];
        if ($settings['learn'] && $course && !empty($course['learning_page'])) {
            $tabs[] = 'learn';
        }
        if ($state === 'trial') {
            $tabs = $course ? array_merge($tabs, ['practise']) : [];
        } else {
            if ($settings['practise'] && self::levels($course)) {
                $tabs[] = 'practise';
            }
            // A course of an own set without questions has no exam either.
            if ($settings['exam'] && !(!empty($course['local']) && !self::levels($course))) {
                $tabs[] = 'exam';
            }
        }
        $order = $settings['tabOrder'] ?? Settings::TABS;
        usort($tabs, static fn($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
        return $tabs;
    }

    public static function firstTab(array $settings, array $tabs): string
    {
        $chosen = (string)($settings['firstTab'] ?? '');
        return $chosen !== '' && in_array($chosen, $tabs, true) ? $chosen : (string)($tabs[0] ?? '');
    }

    public static function levelName(string $mode): string
    {
        $names = [
            'easy' => T::__('Easy'),
            'medium' => T::__('Medium'),
            'hard' => T::__('Hard'),
            'extra' => T::__('Extra'),
            'exam' => T::__('Exam'),
            'trial' => T::__('Trial'),
        ];
        return $names[$mode] ?? $mode;
    }

    /** Set and course of an element: from the catalogue of the page's language, or from the own sets of this site. */
    public static function lookup(Env $env, array $settings): array
    {
        if (($settings['source'] ?? 'qwissit') === 'local') {
            $set = Sets::catalogSet((int)$settings['set'], $env->languageId);
            $course = $set && $settings['course'] ? Client::findCourse($set, (int)$settings['course']) : null;
            return [$set, $course];
        }
        $catalog = $env->client->pageCatalog($env->langCode);
        $set = Client::findSet($catalog, (int)$settings['set']);
        $course = $settings['course'] ? Client::findCourse($set, (int)$settings['course']) : null;
        return [$set, $course];
    }

    /** Whether an editor (backend session on this page) looks at it: hints instead of nothing. */
    private static function editor(Env $env, array $settings): bool
    {
        return $env->isEditor((int)$settings['page']);
    }

    /**
     * The element on a page.
     *
     * @param bool $embedded a course inside a set element (loaded by its script): without own frame
     */
    public static function render(Env $env, array $settings, bool $embedded = false): string
    {
        $editor = self::editor($env, $settings);
        $hint = static fn(string $text): string => $editor ? '<div class="qw-block qw-hint"><p>' . self::e($text) . '</p></div>' : '';
        if (($settings['source'] ?? '') === 'local' && !Sets::found($settings)) {
            return $hint(T::__('Qwissit: set not found. It was deleted or is not in a folder you can reach.'));
        }
        if ($settings['scope'] === 'set') {
            return self::renderSet($env, $settings);
        }
        if ($settings['source'] !== 'local' && !$env->client->isConnected()) {
            return $hint(T::__('Qwissit: this site is not connected yet (backend module Qwissit › Settings).'));
        }
        if (!$settings['set']) {
            return $hint(T::__('Qwissit: choose a set in the content element.'));
        }
        [$set, $course] = self::lookup($env, $settings);
        $state = self::state($set, $course);
        if ($state === null || ($settings['course'] && !$course)) {
            return $hint(T::__('Qwissit: this set or course is not available.'));
        }
        if ($state === 'locked') {
            return $env->isAdmin() ? '<div class="qw-block">' . self::head($set, $course, $settings) . '<div class="qw-body">' . self::licenceNote($env, $set, 'locked') . '</div></div>' : '';
        }
        $tabs = self::tabs($settings, $course, $state);
        if (!$tabs) {
            return $hint(T::__('Qwissit: this content element has nothing to show (no tab chosen).'));
        }
        $display = $embedded ? 'standard' : self::display($env, $settings);
        $config = ['post' => (int)$settings['page'], 'uid' => (string)$settings['uid'], 'rest' => $env->restBase(), 'close' => T::__('Close')];
        if (self::inWindow($env, $settings, $display)) {
            // Rounds play in a window over the page (qwissit.js): its title, and the button for a round still running.
            $config += ['window' => true, 'title' => $course ? (string)$course['name'] : (string)$set['name'], 'continue' => T::__('Continue the round')];
        }
        if ($display === 'buttons') {
            return self::renderButtons($env, $settings, $set, $course, $state, $tabs, $config) ?? $hint(T::__('Qwissit: the display "Buttons" needs the tab Practise or Exam.'));
        }
        $labels = ['learn' => T::__('Learning page'), 'practise' => T::__('Practise'), 'exam' => T::__('Exam')];
        $id = 'qw-' . $settings['uid'];
        $html = '<div class="qw-block' . ($embedded ? ' qw-embedded' : '') . '" id="' . self::e($id) . '"' . ($embedded ? '' : self::backgroundAttrs($env, $set))
            . ' data-qwissit="' . self::e((string)json_encode($config, JSON_UNESCAPED_SLASHES)) . '">';
        $html .= self::head($set, $course, $settings, !$embedded && self::fullScreen($env));
        $first = self::firstTab($settings, $tabs);
        if (count($tabs) > 1) {
            $html .= '<div class="qw-tabs" role="tablist">';
            foreach ($tabs as $tab) {
                $html .= '<button type="button" role="tab" id="' . self::e($id . '-t-' . $tab) . '" aria-controls="' . self::e($id . '-' . $tab)
                    . '" aria-selected="' . ($tab === $first ? 'true' : 'false') . '" data-qw-tab="' . self::e($tab) . '">' . self::e($labels[$tab]) . '</button>';
            }
            $html .= '</div>';
        }
        $html .= '<div class="qw-body">';
        foreach ($tabs as $tab) {
            $html .= '<div class="qw-pane" role="tabpanel" id="' . self::e($id . '-' . $tab) . '" data-qw-pane="' . self::e($tab) . '"' . ($tab === $first ? '' : ' hidden') . '>';
            if ($tab === 'learn' && $settings['source'] === 'local') {
                // An own set: its content elements right here, no frame.
                $html .= \Makewert\Qwissit\Local\Learning::render($course);
            } elseif ($tab === 'learn') {
                $html .= self::frame($id . '-learning', T::__('Learning page'));
                if ($state === 'trial') {
                    $html .= self::trialEndNote($env);
                }
            } else {
                if ($tab === 'practise' && $state === 'full') {
                    // The chosen level in the colour of the set's tiles, as the mosaic beside it.
                    $tone = Mosaic::color($set);
                    $html .= '<div class="qw-levels" role="group" aria-label="' . self::e(T::__('Levels')) . '" style="'
                        . self::e('--qw-level:' . $tone . ';--qw-on-level:' . (Renderer::luminance(strtolower($tone)) > 0.45 ? '#1a1f36' : '#fff')) . '">';
                    foreach (array_keys(self::levels($course)) as $j => $level) {
                        $html .= '<button type="button" data-qw-level="' . self::e($level) . '" aria-pressed="' . ($j === 0 ? 'true' : 'false') . '">' . self::e(self::levelName($level)) . '</button>';
                    }
                    $html .= '</div>';
                }
                // Filled by the script; until then the start screen without anything personal.
                $mode = $tab === 'exam' ? 'exam' : ($state === 'trial' ? 'trial' : (string)array_key_first(self::levels($course)));
                $html .= '<div class="qw-slot" aria-live="polite">' . self::startScreen($settings, $set, $course, $mode, null, [null, 0], false, true) . '</div>';
            }
            $html .= '</div>';
        }
        $html .= '<div class="qw-admin-note">' . ($state === 'trial' ? self::licenceNote($env, $set, 'trial') : '') . '</div></div>' . ($embedded ? '' : self::credit($env)) . '</div>';
        return $html;
    }

    /**
     * Display "Buttons": one button per level (and for the exam), each starts its round in a window over the page.
     * Null if there is no round to start (only the learning page chosen).
     */
    private static function renderButtons(Env $env, array $settings, array $set, ?array $course, string $state, array $tabs, array $config): ?string
    {
        $modes = self::buttonModes($course, $state, $tabs);
        if ($modes === []) {
            return null;
        }
        $title = $course ? (string)$course['name'] : (string)$set['name'];
        return '<div class="qw-block qw-buttons"' . self::backgroundAttrs($env, $set) . self::buttonsAttrs($settings, $config) . '>'
            . self::buttonsInside($title, $modes)
            . '<div class="qw-admin-note">' . ($state === 'trial' ? self::licenceNote($env, $set, 'trial') : '') . '</div>' . self::credit($env) . '</div>';
    }

    /** What the buttons of a course start: its levels (or the trial round) and its exam. */
    private static function buttonModes(?array $course, string $state, array $tabs): array
    {
        $modes = [];
        if (in_array('practise', $tabs, true)) {
            if ($state === 'trial') {
                $modes['trial'] = T::__('Practise');
            } else {
                foreach (array_keys(self::levels($course)) as $level) {
                    $modes[$level] = self::levelName($level);
                }
            }
        }
        if (in_array('exam', $tabs, true)) {
            $modes['exam'] = T::__('Exam');
        }
        return $modes;
    }

    /** Data of an element with buttons for the script: its calls, and the window its rounds play in. */
    private static function windowConfig(Env $env, array $settings, string $title): array
    {
        return ['post' => (int)$settings['page'], 'uid' => (string)$settings['uid'], 'rest' => $env->restBase(), 'close' => T::__('Close'),
            'window' => true, 'title' => $title, 'continue' => T::__('Continue the round')];
    }

    private static function buttonsAttrs(array $settings, array $config): string
    {
        return ' id="' . self::e('qw-' . $settings['uid']) . '" data-qwissit="' . self::e((string)json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"';
    }

    /** The buttons of a course in the list of a set element: an element of its own for the script (no title). */
    private static function directButtons(Env $env, array $settings, string $title, array $modes): string
    {
        if ($modes === []) {
            return '';
        }
        return '<div class="qw-block qw-embedded qw-crow-buttons"' . self::buttonsAttrs($settings, self::windowConfig($env, $settings, $title)) . '>'
            . self::buttonsInside($title, $modes, false) . '</div>';
    }

    private static function buttonsInside(string $title, array $modes, bool $withTitle = true): string
    {
        $play = '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M4 2.5v11l9-5.5z" fill="currentColor"/></svg>';
        $html = ($withTitle ? '<p class="qw-buttons-title">' . self::e($title) . ' <span class="qw-pv" hidden>' . self::e(T::__('Preview – does not count')) . '</span></p>' : '')
            . '<div class="qw-btn-group" role="group" aria-label="' . self::e($title) . '">';
        foreach ($modes as $mode => $label) {
            $html .= '<button type="button" data-qw-go="' . self::e($mode) . '" aria-haspopup="dialog">' . $play . '<span>' . self::e($label) . '</span></button>';
        }
        return $html . '</div>';
    }

    /** Display of an element: its own choice, else the setting of the site (standard by default). */
    public static function display(Env $env, array $settings): string
    {
        $display = (string)($settings['display'] ?? '');
        if ($display === '') {
            $display = (string)$env->client->installation()->setting('display', 'standard');
        }
        return in_array($display, Settings::DISPLAYS, true) ? $display : 'standard';
    }

    /** Whether the rounds of an element play in a window over the page ("Buttons" always; off by default). */
    public static function inWindow(Env $env, array $settings, string $display): bool
    {
        if ($display === 'buttons') {
            return true;
        }
        $own = (string)($settings['window'] ?? '');
        return $own === '' ? (bool)$env->client->installation()->setting('open_window', false) : $own === '1';
    }

    public static function trialEndNote(Env $env): string
    {
        $text = $env->isAdmin()
            ? T::__('Here the trial of the learning page ends. With a licence visitors read the whole learning page, practise all questions in the levels and take the exam.')
            : T::__('That was the trial: the beginning of the learning page and 12 questions to practise. The whole learning page, all questions and the exam come as soon as this website unlocks the set.');
        return '<div class="qw-note qw-endnote" role="status">' . self::e($text) . '</div>';
    }

    /** Background of the elements, a setting of the site: "transparent" (default), '' (white) or #rrggbb. */
    public static function background(Env $env): string
    {
        $kind = (string)$env->client->installation()->setting('background', 'transparent');
        if ($kind === 'theme') {
            return '';
        }
        if ($kind !== 'custom') {
            return 'transparent';
        }
        $color = strtolower((string)$env->client->installation()->setting('background_color', ''));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/D', $color, $m)) {
            $color = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        return preg_match('/^#[0-9a-f]{6}$/D', $color) ? $color : '';
    }

    /**
     * Attributes of the root of an element: its background, and the colour of its set (--qw-set), which the circles of
     * the courses take unless the site chose a main colour.
     */
    private static function backgroundAttrs(Env $env, ?array $set = null): string
    {
        $bg = self::background($env);
        $style = $bg !== '' && $bg !== 'transparent' ? '--qw-bg:' . $bg . ';' : '';
        if ($set) {
            $color = strtolower(Mosaic::color($set));
            $style .= '--qw-set:' . $color . ';--qw-on-set:' . (Renderer::luminance($color) > 0.45 ? '#1a1f36' : '#fff') . ';';
        }
        return ($bg === 'transparent' ? ' data-qw-bg="transparent"' : '') . ($style !== '' ? ' style="' . self::e($style) . '"' : '');
    }

    /** The small link to qwissit.com below an element: only if an administrator switched it on. */
    public static function credit(Env $env): string
    {
        if (!$env->client->installation()->setting('show_link', false)) {
            return '';
        }
        return '<p class="qw-credit"><a href="https://www.qwissit.com/" target="_blank" rel="noopener" title="www.qwissit.com"><span class="qw-mark" aria-hidden="true"><i></i><i></i><i></i><i></i></span><b>Qwissit.com</b></a></p>';
    }

    /**
     * A set element: all courses of the set as a list with the own progress (filled by the script), the exam of the
     * whole set below. A course opens in the same element. The list comes from the catalogue, so courses Qwissit
     * adds later appear without editing the page.
     */
    public static function renderSet(Env $env, array $settings): string
    {
        $editor = self::editor($env, $settings);
        $hint = static fn(string $text): string => $editor ? '<div class="qw-block qw-hint"><p>' . self::e($text) . '</p></div>' : '';
        if ($settings['source'] !== 'local' && !$env->client->isConnected()) {
            return $hint(T::__('Qwissit: this site is not connected yet (backend module Qwissit › Settings).'));
        }
        if (!$settings['set']) {
            return $hint(T::__('Qwissit: choose a set in the content element.'));
        }
        [$set] = self::lookup($env, $settings);
        if (!$set || empty($set['courses'])) {
            return $hint(T::__('Qwissit: this set or course is not available.'));
        }
        $state = !empty($set['usable']) ? 'full' : (!empty($set['trial']) ? 'trial' : 'locked');
        if ($state === 'locked') {
            return $env->isAdmin() ? '<div class="qw-block">' . self::setHead($set) . '<div class="qw-body">' . self::licenceNote($env, $set, 'locked') . '</div></div>' : '';
        }
        $courses = $state === 'trial' ? array_values(array_filter($set['courses'], static fn($c) => !empty($c['trial']))) : $set['courses'];
        // Display "Buttons": the same list, each course with its buttons; a round opens in a window, not in the list.
        $direct = self::display($env, $settings) === 'buttons';
        $config = [
            'post' => (int)$settings['page'],
            'uid' => (string)$settings['uid'],
            'rest' => $env->restBase(),
            'pass' => $settings['pass'],
            'labels' => [
                'easy' => self::levelName('easy'),
                'medium' => self::levelName('medium'),
                'hard' => self::levelName('hard'),
                'extra' => self::levelName('extra'),
                'trial' => self::levelName('trial'),
                'none' => T::__('not played yet'),
                'best' => T::__('best result %d %%'),
                'of' => T::__('%1$d of %2$d'),
                'sum' => T::__('%1$d of %2$d courses passed in all levels'),
            ],
        ];
        $html = '<div class="qw-block qw-set" id="' . self::e('qwissit-' . $settings['uid']) . '"' . self::backgroundAttrs($env, $set)
            . ' data-qwissit-set="' . self::e((string)json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '">';
        $html .= '<div class="qw-set-list">' . self::setHead($set, self::fullScreen($env)) . '<div class="qw-body">';
        $html .= '<p class="qw-sum">' . self::e(($state === 'trial'
            ? T::__('One trial round of 12 questions per course.')
            : ($direct ? T::__('Choose a course and a level.') : T::__('Choose a course: learning page, practice in levels and exam.')))
            . ($settings['pass'] > 0 ? ' ' . T::f('Passed from %d %%.', $settings['pass']) : '')) . '<span data-qw-sum></span></p><div class="qw-rows">';
        foreach ($courses as $i => $course) {
            // the circles of the row: the trial round, or the levels the course has (Extra only once played)
            $dots = $state === 'trial' ? 'trial' : implode(',', array_diff(array_keys(self::levels($course)), ['extra']));
            $inside = Mosaic::icon(Mosaic::color($set), Mosaic::pattern($set, (int)$course['id']))
                . '<span class="qw-crow-name"><b>' . self::e((string)$course['name']) . '</b><small>' . self::e(T::f('Course %d', $i + 1)) . '</small></span>'
                . '<span class="qw-dots" data-qw-dots></span>';
            if ($direct) {
                $one = Settings::forCourse($settings, (int)$course['id']);
                $html .= '<div class="qw-crow qw-crow-go" data-qw-course="' . (int)$course['id'] . '" data-qw-levels="' . self::e($dots) . '">' . $inside
                    . self::directButtons($env, $one, (string)$course['name'], self::buttonModes($course, $state, self::tabs($one, $course, $state))) . '</div>';
                continue;
            }
            $html .= '<button type="button" class="qw-crow" data-qw-course="' . (int)$course['id'] . '" data-qw-levels="' . self::e($dots) . '">' . $inside . '</button>';
        }
        if ($settings['setExam'] && $state === 'full') {
            $size = self::examSize($settings, ['courses' => $courses], null);
            $text = T::n('%1$d question from all %2$d courses', '%1$d questions from all %2$d courses', $size, $size, count($courses));
            $inside = Mosaic::icon(Mosaic::color($set), Mosaic::ICON_EXAM)
                . '<span class="qw-crow-name"><b>' . self::e(T::__('Exam of the whole set')) . '</b><small>' . self::e($text) . '</small></span><span class="qw-dots" data-qw-dots></span>';
            // the uid of the element itself names the exam of the whole set (Settings::find)
            $html .= $direct
                ? '<div class="qw-crow qw-crow-exam qw-crow-go" data-qw-course="exam">' . $inside . self::directButtons($env, $settings, T::__('Exam of the whole set'), ['exam' => T::__('Exam')]) . '</div>'
                : '<button type="button" class="qw-crow qw-crow-exam" data-qw-course="exam">' . $inside . '</button>';
        }
        // The learning pages of own sets, for courses opened in this element.
        $html .= '</div>' . ($settings['source'] === 'local' ? \Makewert\Qwissit\Local\Learning::templates($courses) : '') . ($state === 'trial' ? self::licenceNote($env, $set, 'trial') : '') . '</div></div>';
        $html .= '<div class="qw-set-course" hidden><div class="qw-back"><button type="button" data-qw-back>' . self::e(T::__('← All courses')) . '</button>' . (self::fullScreen($env) ? self::fullButton() : '') . '</div><div class="qw-set-slot"></div></div>';
        return $html . self::credit($env) . '</div>';
    }

    private static function setHead(array $set, bool $full = false): string
    {
        $count = count($set['courses'] ?? []);
        $sub = T::n('%d course', '%d courses', $count);
        $sub = empty($set['local']) ? 'Qwissit · ' . $sub : $sub;
        return '<div class="qw-head"><div><b>' . self::e((string)$set['name']) . '</b><small>' . self::e($sub) . '</small></div>' . ($full ? self::fullButton() : '') . '</div>';
    }

    private static function head(array $set, ?array $course, array $settings, bool $full = false): string
    {
        $title = $course ? (string)$course['name'] : (string)$set['name'];
        $sub = $course ? (string)$set['name'] . ' · Qwissit' : ($settings['course'] ? 'Qwissit' : T::__('Exam of the whole set') . ' · Qwissit');
        if (!empty($set['local'])) {
            $sub = $course ? (string)$set['name'] : T::__('Exam of the whole set');
        }
        $icon = Mosaic::icon(Mosaic::color($set), $course ? Mosaic::pattern($set, (int)$course['id']) : Mosaic::ICON_EXAM);
        return '<div class="qw-head"><div class="qw-head-title">' . $icon . '<div><b>' . self::e($title) . '</b><small>' . self::e($sub) . '</small></div></div>'
            . '<div class="qw-head-end"><span class="qw-pv" hidden>' . self::e(T::__('Preview – does not count')) . '</span>' . ($full ? self::fullButton() : '') . '</div></div>';
    }

    /** Whether the elements of this site show the full-screen button (setting of the module, on by default). */
    public static function fullScreen(Env $env): bool
    {
        return (bool)$env->client->installation()->setting('show_fullscreen', true);
    }

    public static function fullButton(): string
    {
        $enter = T::__('Full screen');
        $icon = '<svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<path class="qw-full-in" d="M2 6V2h4M10 2h4v4M14 10v4h-4M6 14H2v-4"/><path class="qw-full-out" d="M6 2v4H2M14 6h-4V2M10 14v-4h4M2 10h4v4"/></svg>';
        return '<button type="button" class="qw-fullbtn" data-qw-full aria-pressed="false" title="' . self::e($enter) . '" data-enter="' . self::e($enter)
            . '" data-exit="' . self::e(T::__('Exit full screen')) . '">' . $icon . '<span>' . self::e($enter) . '</span></button>';
    }

    /** A frame for a page that comes through the proxy (player, learning page), closed off from this site. */
    public static function frame(string $id, string $title, array $data = []): string
    {
        $attrs = '';
        foreach ($data as $name => $value) {
            $attrs .= ' ' . $name . '="' . self::e((string)$value) . '"';
        }
        return '<iframe class="qw-frame" id="' . self::e($id) . '" name="' . self::e($id) . '" title="' . self::e($title) . '" sandbox="' . self::SANDBOX . '" allow="autoplay" referrerpolicy="no-referrer"' . $attrs . '></iframe>';
    }

    /**
     * Start screen of a mode.
     *
     * @param array|null $progress known and total questions
     * @param array $standing best percent or null, rounds
     */
    public static function startScreen(array $settings, array $set, ?array $course, string $mode, ?array $progress, array $standing, bool $canPlay, bool $placeholder = false): string
    {
        [$best, $rounds] = $standing;
        $levels = self::levels($course);
        if ($mode === 'exam') {
            $tiles = self::examSize($settings, $set, $course);
            $title = T::n('Exam · %d question', 'Exam · %d questions', $tiles);
            if ($settings['timeLimit'] > 0) {
                $title .= ' · ' . T::f('%d minutes', $settings['timeLimit']);
            }
            // An exam that does not show every question at its end says so before it starts.
            $review = (string)($settings['examReview'] ?? 'all');
            if ($review === 'none') {
                $text = T::__('Questions from all levels. At the end you see your grade, but not which answers were right.');
            } elseif ($review === 'right') {
                $text = T::__('Questions from all levels. At the end you see your grade and the questions you answered right.');
            } else {
                $text = T::__('Questions from all levels. You see what was right at the end.');
            }
            $button = T::__('Start exam');
        } elseif ($mode === 'trial') {
            $tiles = Settings::TRIAL_QUESTIONS;
            $title = T::f('Trial · %d questions', $tiles);
            $text = T::__('Mixed from all levels. Questions answered wrongly come again at the end.');
            $button = T::__('Start round');
        } else {
            $all = (int)($levels[$mode] ?? 0);
            $tiles = $all > 0 ? min($all, $settings['questions']) : $settings['questions'];
            $title = T::n('%1$s · %2$d question', '%1$s · %2$d questions', $tiles, self::levelName($mode), $tiles);
            $known = (int)($progress['known'] ?? 0);
            if ($known > 0 && $best !== null) {
                $text = T::f('So far %1$d of %2$d questions of this level right · best result %3$d %%', $known, (int)$progress['total'], $best);
            } elseif ($known > 0) {
                $text = T::f('So far %1$d of %2$d questions of this level right', $known, (int)$progress['total']);
            } else {
                $text = T::n('%1$d question in this level, %2$d per round. Unseen ones come first.', '%1$d questions in this level, %2$d per round. Unseen ones come first.', $all, $all, $tiles);
            }
            $button = $rounds > 0 ? T::__('New round') : T::__('Start round');
        }
        if ($settings['pass'] > 0) {
            $text = rtrim($text);
            $text .= $text === '' || in_array(mb_substr($text, -1), ['.', '!', '?', '。'], true) ? ' ' : '. ';
            $text .= T::f('Passed from %d %%.', $settings['pass']);
        }
        $action = $placeholder ? '<button type="button" class="qw-go" disabled>' . self::e($button) . '</button>'
            : ($canPlay ? '<button type="button" class="qw-go" data-qw-start="' . self::e($mode) . '">' . self::e($button) . '</button>' : '');
        return '<div class="qw-start">' . self::mosaic($set, $course, $tiles, $mode === 'exam' ? null : $progress)
            . '<div class="qw-startinfo"><h3>' . self::e($title) . '</h3><p>' . self::e($text) . '</p>' . $action . '</div></div>';
    }

    /** Screen after a finished round of a level: its result and the start of a new one. */
    public static function finishedScreen(array $settings, array $set, ?array $course, string $mode, array $last, array $standing, ?array $progress): string
    {
        [$best, $rounds] = $standing;
        $tiles = max(1, (int)$last['total']);
        $title = T::f('%1$s done · %2$d %%', self::levelName($mode), (int)$last['grade']);
        $text = T::n('%1$d of %2$d right at the first try. Best result so far: %3$d %% · %4$d round.', '%1$d of %2$d right at the first try. Best result so far: %3$d %% · %4$d rounds.', (int)$rounds, (int)$last['correct'], $tiles, (int)$best, $rounds);
        $passed = $settings['pass'] > 0 && $best !== null && $best >= $settings['pass'];
        // also the trial: the list of a whole set counts a course only once its round reached the pass mark
        // the badge stands above the heading, what is missing goes into the text
        $badge = '';
        if ($passed) {
            $badge = '<span class="qw-pass">' . self::e(T::__('Passed')) . '</span>';
        } elseif ($settings['pass'] > 0) {
            $badge = '<span class="qw-pass qw-fail">' . self::e(T::__('Not passed')) . '</span>';
            $text .= ' ' . str_replace(' %', "\u{00A0}%", T::f('You need at least %d %%. Play a new round.', $settings['pass']));
        }
        $art = self::mosaic($set, $course, $tiles, $progress);
        if ($settings['pass'] > 0) {
            // the stamp of the finale, on the small mosaic as well
            $art = '<div class="qw-stamped">' . $art . '<span class="qw-stamp' . ($passed ? '' : ' qw-stamp-fail') . '" aria-hidden="true">'
                . self::e($passed ? T::__('Passed') : T::__('Not passed')) . '</span></div>';
        }
        return '<div class="qw-start">' . $art
            . '<div class="qw-startinfo">' . $badge . '<h3>' . self::e($title) . '</h3><p>' . self::e($text) . '</p><div class="qw-row">'
            . '<button type="button" class="qw-go" data-qw-start="' . self::e($mode) . '">' . self::e(T::__('New round')) . '</button>'
            . '<button type="button" class="qw-ghost" data-qw-review>' . self::e(T::__('See the animation again')) . '</button>'
            . '</div></div></div>';
    }

    /** A guest on an element only for users: the way to log in. */
    public static function loginScreen(Env $env, array $settings, array $set, ?array $course): string
    {
        $link = self::loginUrl($env, $settings);
        return '<div class="qw-start">' . self::mosaic($set, $course, 20, null)
            . '<div class="qw-startinfo"><h3>' . self::e(T::__('Please log in to practise')) . '</h3><p>'
            . self::e(T::__('Your progress is saved in your account on this website.')) . '</p>'
            . ($link !== '' ? '<a class="qw-go" href="' . self::e($link) . '">' . self::e(T::__('Log in')) . '</a>' : '') . '</div></div>';
    }

    /** Address of the login page of the element (or of the site's setting), with the way back to this page. */
    public static function loginUrl(Env $env, array $settings): string
    {
        $page = (int)($settings['loginPage'] ?: $env->client->installation()->setting('login_page', 0));
        if ($page <= 0) {
            return '';
        }
        try {
            $back = (string)$env->site->getRouter()->generateUri((int)$settings['page'], ['_language' => $env->language]);
            return (string)$env->site->getRouter()->generateUri($page, ['_language' => $env->language, 'redirect_url' => $back]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function mosaic(array $set, ?array $course, int $tiles, ?array $progress): string
    {
        return Mosaic::render($tiles, Mosaic::pattern($set, $course ? (int)$course['id'] : 0), Mosaic::color($set), $progress);
    }

    /** What a trial or a set without a licence means, with the price from (also in the element form). */
    public static function licenceText(array $set, string $state): string
    {
        $price = (int)($set['license']['price_from'] ?? 0);
        $one = (int)($set['license']['months'] ?? 0) === 1 && ($set['license']['currency'] ?? '') === 'EUR';
        $amount = $price % 100 === 0 ? number_format($price / 100, 0, ',', '.') : number_format($price / 100, 2, ',', '.');
        $from = $price > 0 && $one ? ' ' . T::f('From %s net for one month.', $amount . ' €') : '';
        $text = $state === 'trial'
            ? T::f('%s runs as a trial – one round of 12 free questions per course and the beginning of the learning page. A licence adds the levels Easy, Medium and Hard, the whole learning page and the exam.', $set['name'])
            : T::f('%s needs a licence. Visitors do not see this content element until then.', $set['name']);
        return $text . $from;
    }

    /** Note for administrators on a set without a licence, with the way to the licence in the backend. */
    public static function licenceNote(Env $env, array $set, string $state): string
    {
        if (!$env->isAdmin()) {
            return '';
        }
        $module = Links::fromFrontend(['action' => 'connection', 'site' => $env->site->getIdentifier()]);
        return '<div class="qw-note qw-note-admin"><b>' . self::e(T::__('Only visible to administrators:')) . '</b> ' . self::e(self::licenceText($set, $state))
            . '<div class="qw-row"><a class="qw-go" href="' . self::e(Links::fromFrontend(['action' => 'buy', 'site' => $env->site->getIdentifier(), 'set' => (int)$set['id']])) . '" target="_blank" rel="noopener">' . self::e(T::__('Get a licence')) . '</a>'
            . '<a class="qw-ghost" href="' . self::e($module . '#qwissit-key') . '" target="_blank" rel="noopener">' . self::e(T::__('Enter a licence key')) . '</a></div></div>';
    }
}
