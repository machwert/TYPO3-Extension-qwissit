<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Import and export of own sets: CSV from a spreadsheet and the JSON format "qwissit-local-set" of the WordPress
 * plugin (class-qwissit-import.php), so sets move between both. Translations in the JSON are matched to the
 * languages of the site by their two-letter code; a language the site does not have is left out with a hint.
 */
final class Import
{
    public const MAX_BYTES = 2097152;
    public const MAX_QUESTIONS = 5000;
    public const FORMAT = 'qwissit-local-set';
    public const COLUMNS = ['course', 'level', 'question', 'answer1', 'answer2', 'answer3', 'answer4', 'answer5', 'answer6', 'correct', 'explanation', 'image_url'];
    public const ALIASES = [
        'course' => ['course', 'kurs', 'curso', 'cours'],
        'level' => ['level', 'stufe', 'nivel', 'niveau', 'difficulty', 'schwierigkeit'],
        'question' => ['question', 'frage', 'pregunta'],
        'correct' => ['correct', 'right', 'richtig', 'richtige', 'correcta', 'correctas', 'correcte', 'correctes', 'bonne', 'bonnes'],
        'explanation' => ['explanation', 'erläuterung', 'erlaeuterung', 'erklärung', 'explicación', 'explicacion', 'explication'],
        'image_url' => ['imageurl', 'image', 'bild', 'bildurl', 'imagen', 'imagenurl', 'picture'],
    ];
    public const ANSWER_PREFIXES = ['answer', 'antwort', 'respuesta', 'réponse', 'reponse'];

    // ----- Texts ------------------------------------------------------------------------------------------------------

    /** A text of one line: no tags, no control characters, spaces collapsed. */
    public static function line(string $text, int $max = Sets::MAX_TEXT): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', strip_tags($text)));
        return mb_substr($text, 0, $max);
    }

    /** A text of several lines (the question): no tags, line breaks kept. */
    public static function lines(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", strip_tags($text));
        $text = (string)preg_replace('/[ \t]+/u', ' ', $text);
        return mb_substr(trim((string)preg_replace('/\n{3,}/', "\n\n", $text)), 0, Sets::MAX_TEXT);
    }

    /** A level from a text of a table: the key or its name in German, English, Spanish or French. */
    public static function parseLevel(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $names = [
            'easy' => ['easy', 'einfach', 'leicht', 'fácil', 'facil', 'facile', '1'],
            'medium' => ['medium', 'mittel', 'medio', 'moyen', 'intermédiaire', 'intermediaire', '2'],
            'hard' => ['hard', 'schwer', 'difícil', 'dificil', 'difficile', '3'],
        ];
        foreach ($names as $level => $words) {
            if (in_array($text, $words, true)) {
                return $level;
            }
        }
        return '';
    }

    /**
     * Check a question as an import gives it.
     *
     * @return array{0:array|null,1:string[]} clean question (null if not storable), errors
     */
    public static function validate(array $data): array
    {
        $question = self::lines((string)($data['question'] ?? ''));
        $answers = [];
        foreach ((array)($data['answers'] ?? []) as $answer) {
            $text = self::line((string)(is_array($answer) ? ($answer['t'] ?? '') : $answer));
            if ($text !== '') {
                $answers[] = ['t' => $text, 'right' => is_array($answer) && !empty($answer['right'])];
            }
        }
        $errors = Questions::problems($question, $answers);
        $level = (string)($data['level'] ?? '');
        if (!in_array($level, Sets::LEVELS, true)) {
            $errors[] = T::__('Choose a level: easy, medium or hard.');
        }
        if ($errors) {
            return [null, $errors];
        }
        return [[
            'question' => $question,
            'answers' => $answers,
            'level' => $level,
            'explanation' => trim((string)($data['explanation'] ?? '')),
            'image_alt' => '',
        ], []];
    }

    // ----- Reading ----------------------------------------------------------------------------------------------------

    /** Read a file: CSV or JSON. */
    public static function parse(string $bytes, string $filename = ''): array
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            return self::fatal(T::__('The file is larger than 2 MB.'));
        }
        $trimmed = ltrim($bytes, "\xEF\xBB\xBF \t\r\n");
        if (str_ends_with(strtolower($filename), '.json') || str_starts_with($trimmed, '{')) {
            return self::parseJson($trimmed);
        }
        return self::parseCsv($bytes);
    }

    public static function fatal(string $message): array
    {
        return ['type' => '', 'delimiter' => '', 'encoding' => '', 'rows' => 0, 'set' => null, 'courses' => [], 'errors' => [], 'hints' => [], 'fatal' => $message];
    }

    /** Text as UTF-8: with or without BOM, UTF-16 (Excel "Unicode text") or Windows-1252 (older Excel). */
    public static function toUtf8(string $bytes): array
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            return [substr($bytes, 3), 'UTF-8 (BOM)'];
        }
        if (str_starts_with($bytes, "\xFF\xFE") || str_starts_with($bytes, "\xFE\xFF")) {
            $from = str_starts_with($bytes, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE';
            return [(string)mb_convert_encoding(substr($bytes, 2), 'UTF-8', $from), 'UTF-16'];
        }
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return [$bytes, 'UTF-8'];
        }
        return [(string)mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'), 'Windows-1252'];
    }

    /** Delimiter of a CSV: the one found most often in the first line outside quotes (; , or tab). */
    public static function delimiter(string $text): string
    {
        $line = (string)strtok($text, "\n");
        $line = (string)preg_replace('/"[^"]*"/', '', $line);
        $count = [';' => substr_count($line, ';'), ',' => substr_count($line, ','), "\t" => substr_count($line, "\t")];
        arsort($count);
        return (string)array_key_first($count);
    }

    /** Name of a column as the extension knows it, or ''. */
    public static function column(string $name): string
    {
        $key = (string)preg_replace('/[\s_\-.]+/u', '', mb_strtolower(trim($name)));
        foreach (self::ALIASES as $column => $names) {
            if (in_array($key, $names, true)) {
                return $column;
            }
        }
        foreach (self::ANSWER_PREFIXES as $prefix) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '([1-6])$/uD', $key, $m)) {
                return 'answer' . $m[1];
            }
        }
        return '';
    }

    /** A cell as written: a leading apostrophe that kept a formula from running (export) is removed. */
    private static function cell(string $cell): string
    {
        $cell = trim($cell);
        return preg_match('/^\'[=+\-@]/', $cell) ? substr($cell, 1) : $cell;
    }

    public static function parseCsv(string $bytes): array
    {
        [$text, $encoding] = self::toUtf8($bytes);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (trim($text) === '') {
            return self::fatal(T::__('The file is empty.'));
        }
        $delimiter = self::delimiter($text);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $header = fgetcsv($stream, 0, $delimiter, '"', '');
        $map = [];
        foreach ((array)$header as $i => $name) {
            $column = self::column((string)$name);
            if ($column !== '' && !isset($map[$column])) {
                $map[$column] = $i;
            }
        }
        $missing = array_diff(['course', 'level', 'question', 'answer1', 'answer2', 'correct'], array_keys($map));
        if ($missing) {
            fclose($stream);
            return self::fatal(T::f('The first row must name the columns. Missing: %s. The template shows how.', implode(', ', $missing)));
        }
        $result = array_merge(self::fatal(''), ['type' => 'csv', 'delimiter' => $delimiter, 'encoding' => $encoding]);
        $courses = [];
        $row = 1;
        $count = 0;
        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            ++$row;
            if (!array_filter(array_map('trim', array_map('strval', (array)$cells)), 'strlen')) {
                continue;
            }
            ++$result['rows'];
            $get = static fn(string $column): string => isset($map[$column]) ? self::cell((string)($cells[$map[$column]] ?? '')) : '';
            $where = T::f('Row %d', $row);
            $course = self::line($get('course'), 190);
            if ($course === '') {
                $result['errors'][] = [$where, T::__('The column course is empty.')];
                continue;
            }
            $level = self::parseLevel($get('level'));
            if ($level === '') {
                $result['errors'][] = [$where, T::f('Unknown level “%s” (easy, medium or hard).', $get('level'))];
                continue;
            }
            $texts = [];
            for ($i = 1; $i <= 6; $i++) {
                $texts[$i] = $get('answer' . $i);
            }
            $right = array_values(array_unique(array_map('intval', preg_split('/[^0-9]+/', $get('correct'), -1, PREG_SPLIT_NO_EMPTY) ?: [])));
            $wrong = array_filter($right, static fn($n) => $n < 1 || $n > 6 || $texts[$n] === '');
            if ($wrong) {
                $result['errors'][] = [$where, T::f('The right answer %s is empty or not there.', implode(', ', $wrong))];
                continue;
            }
            if (!$right) {
                $result['errors'][] = [$where, T::__('No answer is marked as right (column correct).')];
                continue;
            }
            $answers = [];
            foreach ($texts as $n => $answer) {
                if ($answer !== '') {
                    $answers[] = ['t' => $answer, 'right' => in_array($n, $right, true)];
                }
            }
            [$clean, $errors] = self::validate(['question' => $get('question'), 'answers' => $answers, 'level' => $level, 'explanation' => $get('explanation')]);
            if ($clean === null) {
                $result['errors'][] = [$where, implode(' ', $errors)];
                continue;
            }
            if ($get('image_url') !== '') {
                $result['hints'][] = [$where, T::__('Picture by address: please choose it in the file list after the import.')];
            }
            if (++$count > self::MAX_QUESTIONS) {
                fclose($stream);
                return self::fatal(T::__('More than 5,000 questions: please split the file.'));
            }
            $courses[$course][] = $clean;
        }
        fclose($stream);
        foreach ($courses as $name => $questions) {
            $result['courses'][] = ['name' => (string)$name, 'questions' => $questions, 'texts' => []];
        }
        return $result;
    }

    public static function parseJson(string $text): array
    {
        $data = json_decode($text, true);
        // The key of the file format, not the localization parsers the scanner thinks of.
        // @extensionScannerIgnoreLine
        if (!is_array($data) || ($data['format'] ?? '') !== self::FORMAT || !in_array((int)($data['version'] ?? 0), [1, 2], true) || !is_array($data['courses'] ?? null)) {
            return self::fatal(T::__('This JSON file is not an export of own sets (format qwissit-local-set).'));
        }
        $set = is_array($data['set'] ?? null) ? $data['set'] : [];
        $own = self::code((string)($set['locale'] ?? ''));
        // Version 2: translations per language, in the order of the courses and their questions.
        $tr = [];
        foreach (is_array($data['translations'] ?? null) ? $data['translations'] : [] as $locale => $one) {
            $code = self::code((string)$locale);
            if ($code !== '' && is_array($one) && $code !== $own) {
                $tr[$code] = $one;
            }
        }
        $result = array_merge(self::fatal(''), [
            'type' => 'json',
            'encoding' => 'UTF-8',
            'set' => [
                'name' => self::line((string)($set['name'] ?? ''), 190),
                'color' => strtoupper((string)($set['color'] ?? '')),
                'learning' => !array_key_exists('learning', $set) || !empty($set['learning']),
                'locale' => $own,
                'texts' => array_map(static fn($one) => ['name' => self::line((string)($one['set'] ?? ''), 190)], $tr),
            ],
        ]);
        $count = 0;
        foreach (array_values($data['courses']) as $c => $course) {
            $name = self::line((string)($course['name'] ?? ''), 190);
            $list = [];
            $names = [];
            foreach ($tr as $code => $one) {
                $names[$code] = ['name' => self::line((string)($one['courses'][$c]['name'] ?? ''), 190)];
            }
            foreach (array_values(is_array($course['questions'] ?? null) ? $course['questions'] : []) as $q => $question) {
                ++$result['rows'];
                $where = T::f('Course %1$d, question %2$d', $c + 1, $q + 1);
                if ($name === '') {
                    $result['errors'][] = [$where, T::__('The course has no name.')];
                    continue;
                }
                $answers = [];
                foreach (is_array($question['answers'] ?? null) ? $question['answers'] : [] as $answer) {
                    $answers[] = ['t' => (string)(is_array($answer) ? ($answer['t'] ?? '') : $answer), 'right' => is_array($answer) && !empty($answer['right'])];
                }
                [$clean, $errors] = self::validate([
                    'question' => (string)($question['question'] ?? ''),
                    'answers' => $answers,
                    'level' => self::parseLevel((string)($question['level'] ?? '')),
                    'explanation' => (string)($question['explanation'] ?? ''),
                ]);
                if ($clean === null) {
                    $result['errors'][] = [$where, implode(' ', $errors)];
                    continue;
                }
                if ((string)($question['image_url'] ?? '') !== '') {
                    $result['hints'][] = [$where, T::__('Picture by address: please choose it in the file list after the import.')];
                }
                $clean['image_alt'] = self::line((string)($question['image_alt'] ?? ''), 255);
                $clean['texts'] = [];
                foreach ($tr as $code => $one) {
                    $text = $one['courses'][$c]['questions'][$q] ?? null;
                    if (is_array($text)) {
                        $clean['texts'][$code] = $text;
                    }
                }
                if (++$count > self::MAX_QUESTIONS) {
                    return self::fatal(T::__('More than 5,000 questions: please split the file.'));
                }
                $list[] = $clean;
            }
            if ($name !== '') {
                $result['courses'][] = ['name' => $name, 'questions' => $list, 'texts' => $names];
            }
        }
        return $result;
    }

    /**
     * A JSON in another language than the main language of the site, with a translation into that main language: its
     * translation becomes the originals and the language of the file a translation (records of TYPO3 are originals
     * only in the main language). A text missing in the main language keeps the one of the file.
     *
     * @return array{0:array,1:int} the read file in the main language, questions without a text in it
     */
    public static function swap(array $result, string $to): array
    {
        $from = (string)($result['set']['locale'] ?? '');
        if ($from === '' || $to === '' || $from === $to || !isset($result['set']['texts'][$to])) {
            return [$result, 0];
        }
        $missing = 0;
        $name = self::line((string)($result['set']['texts'][$to]['name'] ?? ''), 190);
        $texts = $result['set']['texts'];
        unset($texts[$to]);
        $texts[$from] = ['name' => (string)$result['set']['name']];
        $result['set'] = array_merge($result['set'], ['name' => $name !== '' ? $name : $result['set']['name'], 'locale' => $to, 'texts' => $texts]);
        foreach ($result['courses'] as $c => $course) {
            $name = self::line((string)($course['texts'][$to]['name'] ?? ''), 190);
            $texts = $course['texts'];
            unset($texts[$to]);
            $texts[$from] = ['name' => $course['name']];
            $result['courses'][$c]['name'] = $name !== '' ? $name : $course['name'];
            $result['courses'][$c]['texts'] = $texts;
            foreach ($course['questions'] as $q => $question) {
                $text = (array)($question['texts'][$to] ?? []);
                $texts = $question['texts'];
                unset($texts[$to]);
                $texts[$from] = [
                    'question' => $question['question'],
                    'explanation' => $question['explanation'],
                    'image_alt' => (string)($question['image_alt'] ?? ''),
                    'answers' => array_column($question['answers'], 't'),
                ];
                $answers = array_values(array_map('strval', (array)($text['answers'] ?? [])));
                // Answers only when they stand at the same places; each empty one keeps the file's.
                $fits = count($answers) === count($question['answers']);
                [$clean] = self::anyText($text) ? self::validate([
                    'question' => trim((string)($text['question'] ?? '')) !== '' ? (string)$text['question'] : $question['question'],
                    'answers' => array_map(static fn($a, $i) => ['t' => $fits && trim($answers[$i]) !== '' ? $answers[$i] : $a['t'], 'right' => $a['right']], $question['answers'], array_keys($question['answers'])),
                    'level' => $question['level'],
                    'explanation' => (string)($text['explanation'] ?? ''),
                ]) : [null];
                if ($clean === null) {
                    ++$missing;
                    $clean = $question;
                } else {
                    $clean['image_alt'] = self::line((string)($text['image_alt'] ?? ''), 255);
                }
                $clean['texts'] = $texts;
                $result['courses'][$c]['questions'][$q] = $clean;
            }
        }
        return [$result, $missing];
    }

    /** Two-letter code of a locale (de_DE, fr-FR, de_DE_formal, en.UTF-8 …), or ''. */
    public static function code(string $locale): string
    {
        return preg_match('/^([a-z]{2,3})(?:[_\-.].*)?$/iD', trim($locale), $m) ? strtolower($m[1]) : '';
    }

    public static function count(array $result): int
    {
        return array_sum(array_map(static fn($c) => count($c['questions']), $result['courses']));
    }

    // ----- Languages of a site ----------------------------------------------------------------------------------------

    /** The site of a page, or null. */
    public static function site(int $pid): ?Site
    {
        try {
            return GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($pid);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Languages of the site of a page except the default one: id => [code, locale, title]. */
    public static function languages(int $pid): array
    {
        $site = self::site($pid);
        if ($site === null) {
            return [];
        }
        $out = [];
        foreach ($site->getAllLanguages() as $language) {
            // SiteLanguage::getLanguageId() is current API; the scanner confuses it with an old event method.
            // @extensionScannerIgnoreLine
            $id = $language->getLanguageId();
            if ($id > 0) {
                $out[$id] = ['code' => self::code(Env::languageCode($language)), 'locale' => self::locale($language), 'title' => (string)$language->getTitle()];
            }
        }
        return $out;
    }

    /**
     * What the import does with the language of the file on the site of a page.
     *
     * @return array{0:string,1:string} kind ('' nothing to say, csv, swap, mismatch) and text
     */
    public static function languageNote(array $result, int $pid): array
    {
        $site = self::site($pid);
        if ($site === null) {
            return ['', ''];
        }
        $default = $site->getDefaultLanguage();
        $own = self::code(self::locale($default));
        $title = (string)$default->getTitle();
        $from = (string)($result['set']['locale'] ?? '');
        if ($from === '') {
            return self::languages($pid) !== [] ? ['csv', T::f('A CSV file names no language: its texts are saved in the default language of the site (%s).', $title)] : ['', ''];
        }
        if ($from === $own) {
            return ['', ''];
        }
        $name = (string)(GeneralUtility::makeInstance(\TYPO3\CMS\Core\Localization\Locales::class)->getLanguages()[$from] ?? strtoupper($from));
        foreach (self::languages($pid) as $language) {
            if ($language['code'] === $from) {
                $name = $language['title'];
            }
        }
        if (isset($result['set']['texts'][$own])) {
            return ['swap', T::f('The file is in %1$s. Its texts in %2$s, the default language of the site, become the originals, %1$s a translation.', $name, $title)];
        }
        return ['mismatch', T::f('The file is in %1$s and has no texts in %2$s, the default language of the site: they are saved as %2$s originals. Better import it into a folder of a site with the default language %1$s.', $name, $title)];
    }

    /** Locale of the default language of the site of a page (de_DE …), '' without a site. */
    public static function defaultLocale(int $pid): string
    {
        $site = self::site($pid);
        return $site !== null ? self::locale($site->getDefaultLanguage()) : '';
    }

    /** Locale of a site language as WordPress writes it (de_DE). */
    private static function locale(\TYPO3\CMS\Core\Site\Entity\SiteLanguage $language): string
    {
        $locale = (string)($language->toArray()['locale'] ?? '');
        $locale = str_replace('-', '_', (string)preg_replace('/[.@].*$/', '', $locale));
        return preg_match('/^[a-z]{2,3}(_[A-Za-z0-9]{2,8})?$/iD', $locale) ? $locale : self::code(Env::languageCode($language));
    }

    // ----- Saving -----------------------------------------------------------------------------------------------------

    /**
     * Whether the backend user may write own sets into a page (rights on the four tables, on the default language and
     * on the page). Never in a workspace: own sets have no versions, so everything written is live at once.
     */
    public static function mayWrite(int $pid): bool
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!is_object($user) || (int)($user->workspace ?? 0) !== 0) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        if (!$user->checkLanguageAccess(0)) {
            return false;
        }
        foreach ([Sets::SET, Sets::COURSE, Sets::QUESTION, Sets::ANSWER] as $table) {
            if (!$user->check('tables_modify', $table)) {
                return false;
            }
        }
        $page = \TYPO3\CMS\Backend\Utility\BackendUtility::getRecord('pages', $pid);
        return is_array($page) && $user->doesUserHaveAccess($page, 16);
    }

    private static function insert(string $table, int $pid, array $fields, int $sorting, int $language = 0, int $parent = 0): int
    {
        $now = time();
        // Sets are sorted by their title (no field sorting), courses, questions and answers by hand.
        if ($table !== Sets::SET) {
            $fields['sorting'] = $sorting;
        }
        return Db::insert($table, $fields + [
            'pid' => $pid,
            'tstamp' => $now,
            'crdate' => $now,
            'sys_language_uid' => $language,
            'l10n_parent' => $parent,
            'l10n_source' => $parent,
            'l10n_diffsource' => '',
        ]);
    }

    private static function nextSorting(string $table, int $parentid): int
    {
        return (int)Db::one($table, 'SELECT MAX(sorting) FROM ' . $table . ' WHERE parentid = ? AND deleted = 0', [$parentid]) + 256;
    }

    /** Delete records softly (as the list module does), with their translations. */
    private static function remove(string $table, array $uids): void
    {
        $uids = array_values(array_filter(array_map('intval', $uids)));
        if ($uids === []) {
            return;
        }
        $marks = Db::marks($uids);
        Db::execute($table, 'UPDATE ' . $table . ' SET deleted = 1, tstamp = ? WHERE uid IN (' . $marks . ') OR l10n_parent IN (' . $marks . ')', array_merge([time()], $uids, $uids));
    }

    /** Whether the backend user may write a language (as the DataHandler checks it). */
    private static function mayLanguage(int $languageId): bool
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        return is_object($user) && ($user->isAdmin() || $user->checkLanguageAccess($languageId));
    }

    /** Whether the backend user may change content elements (the learning page of a course is made of them). */
    private static function mayContent(): bool
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        return is_object($user) && ($user->isAdmin() || $user->check('tables_modify', 'tt_content'));
    }

    private static function hasContent(int $courseId): bool
    {
        return Db::row('tt_content', 'SELECT uid FROM tt_content WHERE tx_qwissit_course = ? AND deleted = 0', [$courseId]) !== null;
    }

    /** The content elements of the learning page of a course and of its translations. */
    private static function removeContent(int $courseId): void
    {
        $ids = array_merge([$courseId], array_map('intval', array_column(Db::rows(Sets::COURSE, 'SELECT uid FROM ' . Sets::COURSE . ' WHERE l10n_parent = ?', [$courseId]), 'uid')));
        $marks = Db::marks($ids);
        Db::execute('tt_content', 'UPDATE tt_content SET deleted = 1, tstamp = ? WHERE tx_qwissit_course IN (' . $marks . ')', array_merge([time()], $ids));
    }

    private static function removeQuestions(int $courseId): void
    {
        $ids = array_column(Db::rows(Sets::QUESTION, 'SELECT uid FROM ' . Sets::QUESTION . ' WHERE parentid = ? AND deleted = 0 AND sys_language_uid IN (0, -1)', [$courseId]), 'uid');
        if ($ids) {
            $answers = array_column(Db::rows(Sets::ANSWER, 'SELECT uid FROM ' . Sets::ANSWER . ' WHERE parentid IN (' . Db::marks($ids) . ') AND deleted = 0', $ids), 'uid');
            self::remove(Sets::ANSWER, $answers);
            self::remove(Sets::QUESTION, $ids);
        }
    }

    /**
     * Save a read file: as a new set in a folder, added to a set or replacing its questions. Courses with the same
     * name are the same course (their content elements stay); with "replace" courses that are not in the file are
     * removed. Translations of a JSON go into the languages of the site with the same two-letter code.
     *
     * @return array{0:int,1:string[]} set (0 = refused), hints
     */
    public static function apply(array $result, string $target, int $setId, int $pid, string $name = ''): array
    {
        // All or nothing: an import that fails halfway leaves no half set behind.
        $connection = Db::connection(Sets::SET);
        $connection->beginTransaction();
        try {
            $done = self::write($result, $target, $setId, $pid, $name);
            $done[0] > 0 ? $connection->commit() : $connection->rollBack();
            return $done;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /** @return array{0:int,1:string[]} */
    private static function write(array $result, string $target, int $setId, int $pid, string $name): array
    {
        $hints = [];
        if ($target === 'new') {
            if (!self::mayWrite($pid)) {
                return [0, [T::__('You may not create records in this folder.')]];
            }
            $title = self::line($name !== '' ? $name : (string)($result['set']['name'] ?? ''), 190);
            $title = $title !== '' ? $title : T::__('Imported set');
            $color = strtoupper((string)($result['set']['color'] ?? ''));
            $setId = self::insert(Sets::SET, $pid, [
                'title' => $title,
                'slug' => self::slug($title),
                'color' => preg_match('/^#[0-9A-F]{6}$/D', $color) ? $color : Sets::COLORS[2],
                'learning_page' => !empty($result['set']['learning'] ?? true) ? 1 : 0,
            ], 256);
        }
        $set = Sets::row($setId) ?? Db::row(Sets::SET, 'SELECT * FROM ' . Sets::SET . ' WHERE uid = ? AND deleted = 0', [$setId]);
        if ($set === null || !self::mayWrite((int)$set['pid'])) {
            return [0, [T::__('Set not found.')]];
        }
        $pid = (int)$set['pid'];
        // Languages of the file → languages of the site (two-letter code).
        $languages = [];
        foreach (self::languages($pid) as $id => $language) {
            $languages[$language['code']] = $id;
        }
        $own = self::code(self::defaultLocale($pid));
        [$kind, $note] = self::languageNote($result, $pid);
        if ($kind === 'swap' || $kind === 'mismatch') {
            $hints[] = $note;
        }
        [$result, $missing] = self::swap($result, $own);
        if ($missing > 0) {
            $hints[] = T::n('%d question has no usable text in the default language of the site and keeps the one of the file.', '%d questions have no usable text in the default language of the site and keep the one of the file.', $missing);
        }
        $wanted = array_keys((array)($result['set']['texts'] ?? []));
        foreach ($wanted as $code) {
            if ($code === $own) {
                $hints[] = T::f('The translation “%s” was left out: it is the main language of this site.', $code);
            } elseif (!isset($languages[$code])) {
                $hints[] = T::f('The translation “%s” was left out: this site has no such language.', $code);
            }
        }
        $languages = array_intersect_key($languages, array_flip(array_diff($wanted, [$own])));
        foreach ($languages as $code => $languageId) {
            if (!self::mayLanguage($languageId)) {
                $hints[] = T::f('The translation “%s” was left out: you may not edit this language.', $code);
                unset($languages[$code]);
            }
        }
        $have = [];
        foreach (Sets::courseRows($setId) as $course) {
            $have[mb_strtolower((string)$course['title'])] = (int)$course['uid'];
        }
        $keep = [];
        $setTr = [];
        $sorting = self::nextSorting(Sets::COURSE, $setId);
        foreach ($result['courses'] as $course) {
            $key = mb_strtolower($course['name']);
            if (!isset($have[$key])) {
                $have[$key] = self::insert(Sets::COURSE, $pid, ['parentid' => $setId, 'title' => $course['name']], $sorting);
                $sorting += 256;
            } elseif ($target === 'replace' && !isset($keep[$have[$key]])) {
                self::removeQuestions($have[$key]);
            }
            $courseId = $have[$key];
            $keep[$courseId] = true;
            $courseTr = [];
            $qSorting = self::nextSorting(Sets::QUESTION, $courseId);
            foreach ($course['questions'] as $question) {
                $questionId = self::insert(Sets::QUESTION, $pid, [
                    'parentid' => $courseId,
                    'level' => $question['level'],
                    'question' => $question['question'],
                    'explanation' => $question['explanation'],
                    'image_alt' => (string)($question['image_alt'] ?? ''),
                    'answers' => count($question['answers']),
                ], $qSorting);
                $answerIds = [];
                foreach ($question['answers'] as $i => $answer) {
                    $answerIds[] = self::insert(Sets::ANSWER, $pid, ['parentid' => $questionId, 'text' => $answer['t'], 'correct' => !empty($answer['right']) ? 1 : 0], ($i + 1) * 256);
                }
                foreach ($languages as $code => $languageId) {
                    $text = $question['texts'][$code] ?? null;
                    if (!is_array($text) || !self::anyText($text)) {
                        continue;
                    }
                    $setTr[$languageId] = true;
                    $courseTr[$languageId] = $courseTr[$languageId] ?? self::courseTranslation($courseId, $languageId, $pid, (string)($course['texts'][$code]['name'] ?? ''), $setId, (string)($result['set']['texts'][$code]['name'] ?? ''));
                    self::questionTranslation($questionId, $answerIds, $question, $text, $languageId, $pid, $courseTr[$languageId], $qSorting);
                }
                $qSorting += 256;
            }
            Db::update(Sets::COURSE, ['questions' => (int)Db::one(Sets::QUESTION, 'SELECT COUNT(*) FROM ' . Sets::QUESTION . ' WHERE parentid = ? AND deleted = 0', [$courseId])], ['uid' => $courseId]);
        }
        // a translated name of the set alone (no question translated) still counts
        foreach ($languages as $code => $languageId) {
            if (empty($setTr[$languageId]) && trim((string)($result['set']['texts'][$code]['name'] ?? '')) !== '') {
                self::setTranslation($setId, $languageId, $pid, (string)$result['set']['texts'][$code]['name']);
            }
        }
        if ($target === 'replace') {
            $kept = false;
            foreach (Sets::courseRows($setId) as $course) {
                if (!isset($keep[(int)$course['uid']])) {
                    self::removeQuestions((int)$course['uid']);
                    if (self::mayContent()) {
                        self::removeContent((int)$course['uid']);
                    } elseif (!$kept && self::hasContent((int)$course['uid'])) {
                        $kept = true;
                        $hints[] = T::__('The content of the learning pages of removed courses was kept: you may not edit content elements.');
                    }
                    self::remove(Sets::COURSE, [(int)$course['uid']]);
                }
            }
        }
        Db::update(Sets::SET, ['courses' => count(Sets::courseRows($setId)), 'tstamp' => time()], ['uid' => $setId]);
        return [$setId, $hints];
    }

    private static function anyText(array $text): bool
    {
        foreach (['question', 'explanation', 'image_alt'] as $field) {
            if (trim((string)($text[$field] ?? '')) !== '') {
                return true;
            }
        }
        foreach ((array)($text['answers'] ?? []) as $answer) {
            if (trim((string)$answer) !== '') {
                return true;
            }
        }
        return false;
    }

    /** The translation record of a set in a language (made if missing; uid). */
    private static function setTranslation(int $setId, int $languageId, int $pid, string $name): int
    {
        $uid = (int)Db::one(Sets::SET, 'SELECT uid FROM ' . Sets::SET . ' WHERE l10n_parent = ? AND sys_language_uid = ? AND deleted = 0', [$setId, $languageId]);
        if ($uid > 0) {
            if (trim($name) !== '') {
                Db::update(Sets::SET, ['title' => self::line($name, 190)], ['uid' => $uid]);
            }
            return $uid;
        }
        $original = Db::row(Sets::SET, 'SELECT * FROM ' . Sets::SET . ' WHERE uid = ?', [$setId]) ?? [];
        // A translation record needs a title in the form; without a translated one it keeps the original's.
        return self::insert(Sets::SET, $pid, [
            'title' => trim($name) !== '' ? self::line($name, 190) : (string)($original['title'] ?? ''),
            'slug' => (string)($original['slug'] ?? ''),
            'color' => (string)($original['color'] ?? Sets::COLORS[2]),
            'learning_page' => (int)($original['learning_page'] ?? 1),
        ], 0, $languageId, $setId);
    }

    /** The translation record of a course (with the one of its set), made if missing; uid. */
    private static function courseTranslation(int $courseId, int $languageId, int $pid, string $name, int $setId, string $setName): int
    {
        $setTr = self::setTranslation($setId, $languageId, $pid, $setName);
        $uid = (int)Db::one(Sets::COURSE, 'SELECT uid FROM ' . Sets::COURSE . ' WHERE l10n_parent = ? AND sys_language_uid = ? AND deleted = 0', [$courseId, $languageId]);
        if ($uid > 0) {
            if (trim($name) !== '') {
                Db::update(Sets::COURSE, ['title' => self::line($name, 190)], ['uid' => $uid]);
            }
            return $uid;
        }
        $original = Db::row(Sets::COURSE, 'SELECT * FROM ' . Sets::COURSE . ' WHERE uid = ?', [$courseId]) ?? [];
        return self::insert(Sets::COURSE, $pid, [
            'parentid' => $setTr,
            'title' => trim($name) !== '' ? self::line($name, 190) : (string)($original['title'] ?? ''),
        ], (int)($original['sorting'] ?? 0), $languageId, $courseId);
    }

    /**
     * A translated question with its answers. Level, right answers and order stay the original's; a translation with
     * another number of answers than the question is not taken (no translated answer may stand at another's place).
     */
    private static function questionTranslation(int $questionId, array $answerIds, array $question, array $text, int $languageId, int $pid, int $courseTr, int $sorting): void
    {
        $answers = array_values(array_map('strval', (array)($text['answers'] ?? [])));
        $fits = !isset($text['answers']) || count($answers) === count($question['answers']) || array_filter($answers, 'strlen') === [];
        $uid = self::insert(Sets::QUESTION, $pid, [
            'parentid' => $courseTr,
            'level' => $question['level'],
            'question' => self::lines((string)($text['question'] ?? '')) ?: $question['question'],
            'explanation' => trim((string)($text['explanation'] ?? '')),
            'image_alt' => self::line((string)($text['image_alt'] ?? ''), 255),
            'answers' => count($answerIds),
        ], $sorting, $languageId, $questionId);
        foreach ($answerIds as $i => $answerId) {
            $translated = $fits ? self::line($answers[$i] ?? '') : '';
            self::insert(Sets::ANSWER, $pid, [
                'parentid' => $uid,
                'text' => $translated !== '' ? $translated : (string)$question['answers'][$i]['t'],
                'correct' => !empty($question['answers'][$i]['right']) ? 1 : 0,
            ], ($i + 1) * 256, $languageId, $answerId);
        }
    }

    /** A short name from a name: lower case letters, digits and dashes. */
    public static function slug(string $name): string
    {
        $slug = strtolower((string)preg_replace('/[^A-Za-z0-9]+/', '-', (string)iconv('UTF-8', 'ASCII//TRANSLIT', str_replace(['ä', 'ö', 'ü', 'Ä', 'Ö', 'Ü', 'ß'], ['ae', 'oe', 'ue', 'Ae', 'Oe', 'Ue', 'ss'], $name))));
        $slug = substr(trim($slug, '-'), 0, 56);
        return $slug !== '' ? $slug : 'set';
    }

    // ----- Export -----------------------------------------------------------------------------------------------------

    /** A set as JSON of the format qwissit-local-set (version 2, translations as locales). */
    public static function toJson(int $setId, string $host = ''): ?array
    {
        $set = Sets::set($setId);
        if ($set === null) {
            return null;
        }
        $courses = [];
        $lists = [];
        foreach ($set['courses'] as $course) {
            $questions = [];
            $lists[$course['id']] = Sets::questions($course['id']);
            foreach ($lists[$course['id']] as $q) {
                $item = ['level' => $q['level'], 'question' => $q['question'], 'answers' => $q['answers'], 'explanation' => $q['explanation']];
                $image = Sets::image($q);
                if ($image) {
                    $item['image_url'] = str_starts_with($image['url'], '/') && !str_starts_with($image['url'], '//') ? $host . $image['url'] : $image['url'];
                    $item['image_alt'] = $q['image_alt'];
                }
                $questions[] = $item;
            }
            $courses[] = ['name' => $course['name'], 'questions' => $questions];
        }
        $data = [
            'format' => self::FORMAT,
            'version' => 2,
            'set' => ['name' => $set['name'], 'color' => $set['color'], 'learning' => $set['learning'], 'locale' => self::defaultLocale($set['pid'])],
            'courses' => $courses,
        ];
        // The translations of the languages of the site that have any, in the order of the courses and questions
        // above; an untranslated text is empty.
        $translations = [];
        foreach (self::languages($set['pid']) as $languageId => $language) {
            $setTr = Sets::overlays(Sets::SET, [$setId], $languageId)[$setId] ?? null;
            $courseTr = Sets::overlays(Sets::COURSE, array_column($set['courses'], 'id'), $languageId);
            $tc = [];
            $any = $setTr !== null || $courseTr !== [];
            foreach ($set['courses'] as $course) {
                $list = $lists[$course['id']];
                $qTr = Sets::overlays(Sets::QUESTION, array_column($list, 'id'), $languageId);
                $any = $any || $qTr !== [];
                $translated = $qTr !== [] ? Sets::questions($course['id'], '', $languageId) : $list;
                $tq = [];
                foreach ($list as $n => $q) {
                    $over = $qTr[$q['id']] ?? null;
                    $tq[] = [
                        'question' => $over ? trim((string)$over['question']) : '',
                        'answers' => $over ? array_map(static fn($a) => (string)$a['t'], $translated[$n]['answers']) : [],
                        'explanation' => $over ? trim((string)$over['explanation']) : '',
                        'image_alt' => $over ? trim((string)$over['image_alt']) : '',
                    ];
                }
                $tc[] = ['name' => trim((string)($courseTr[$course['id']]['title'] ?? '')), 'questions' => $tq];
            }
            if ($any) {
                $translations[$language['locale']] = ['set' => trim((string)($setTr['title'] ?? '')), 'courses' => $tc];
            }
        }
        if ($translations) {
            $data['translations'] = $translations;
        }
        return $data;
    }

    /** Rows of a set as CSV cells (header first), in the original or a language of the site. */
    public static function toRows(int $setId, int $languageId = 0, string $host = ''): ?array
    {
        $set = Sets::set($setId, $languageId);
        if ($set === null) {
            return null;
        }
        $rows = [self::COLUMNS];
        foreach ($set['courses'] as $course) {
            foreach (Sets::questions($course['id'], '', $languageId) as $q) {
                $row = [$course['name'], Block::levelName($q['level']), $q['question']];
                $correct = [];
                for ($i = 0; $i < 6; $i++) {
                    $row[] = $q['answers'][$i]['t'] ?? '';
                    if (!empty($q['answers'][$i]['right'])) {
                        $correct[] = $i + 1;
                    }
                }
                $image = Sets::image($q);
                $row[] = implode(',', $correct);
                $row[] = $q['explanation'];
                $row[] = $image ? (str_starts_with($image['url'], '/') && !str_starts_with($image['url'], '//') ? $host . $image['url'] : $image['url']) : '';
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /** Delimiter of exported files: a semicolon where the decimal mark is a comma (German, French, Spanish …). */
    public static function exportDelimiter(): string
    {
        return in_array(T::lang(), ['en', 'zh', 'hi'], true) ? ',' : ';';
    }

    /** CSV text of rows: UTF-8 with BOM, no cell starts a formula in a spreadsheet. */
    public static function csv(array $rows, string $delimiter): string
    {
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            $cells = array_map(static fn($c) => preg_match('/^[=+\-@\t\r]/', (string)$c) ? "'" . $c : (string)$c, $row);
            fputcsv($out, $cells, $delimiter, '"', '');
        }
        rewind($out);
        $text = (string)stream_get_contents($out);
        fclose($out);
        return "\xEF\xBB\xBF" . $text;
    }

    /** The template: the columns and two examples. */
    public static function templateRows(): array
    {
        return [
            self::COLUMNS,
            [T::__('Fire safety'), Block::levelName('easy'), T::__('Which number do you call when there is a fire?'), '110', '112', '116 117', '', '', '', '2', T::__('The 112 reaches the fire brigade and the ambulance, also without an area code.'), ''],
            [T::__('Fire safety'), Block::levelName('medium'), T::__('Which fires do you put out with a CO2 extinguisher?'), T::__('Burning electrical devices'), T::__('Burning fat in a pan'), T::__('Burning liquids such as petrol'), T::__('Embers in paper and wood'), '', '', '1,3', T::__('CO2 suits electrical devices and liquids. On embers it does not cool enough, on fat it can cause an explosion.'), ''],
        ];
    }
}
