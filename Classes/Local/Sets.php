<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

use Makewert\Qwissit\Service\Db;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Html\SanitizerBuilderFactory;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Own sets of this TYPO3: records of the tables tx_qwissit_set → _course → _question → _answer in any folder of the
 * page tree. Read here in the shape the content element and the rounds need, in a language of the site: a
 * translation (record with l10n_parent) replaces the texts of the original field by field, level, right answers,
 * order and picture always come from the original. Incomplete or hidden questions are left out everywhere.
 */
final class Sets
{
    public const SET = 'tx_qwissit_set';
    public const COURSE = 'tx_qwissit_course';
    public const QUESTION = 'tx_qwissit_question';
    public const ANSWER = 'tx_qwissit_answer';
    public const LEVELS = ['easy', 'medium', 'hard'];
    public const COLORS = ['#4566BA', '#CF5F30', '#2E9A7F', '#8A4FBF', '#C2463F', '#2F8FB5', '#B8862B', '#5E8F3A', '#C24C8E', '#1F9A9A', '#5A55C8', '#A8456E', '#7A8B2E'];
    public const MIN_ANSWERS = 2;
    public const MAX_ANSWERS = 6;
    public const MAX_TEXT = 2000;

    /** Records of the original (default language or "all languages"), not deleted, not hidden. */
    private const LIVE = 'deleted = 0 AND hidden = 0 AND sys_language_uid IN (0, -1)';

    /** Whether the own set of an element exists (and is not hidden). */
    public static function found(array $settings): bool
    {
        return self::row((int)($settings['set'] ?? 0)) !== null;
    }

    /** The record of a set (original), or null. */
    public static function row(int $setId): ?array
    {
        return $setId > 0 ? Db::row(self::SET, 'SELECT * FROM ' . self::SET . ' WHERE uid = ? AND ' . self::LIVE, [$setId]) : null;
    }

    /**
     * Own sets for the choice of the content element and the module: those in pages the backend user may see and
     * only if the user may read the table (normal rights of TYPO3). Hidden ones too, marked.
     *
     * @return list<array{id:int,name:string,pid:int,hidden:bool}>
     */
    public static function all(): array
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (is_object($user) && !$user->isAdmin() && !$user->check('tables_select', self::SET)) {
            return [];
        }
        $rows = Db::rows(self::SET, 'SELECT uid, pid, title, hidden FROM ' . self::SET . ' WHERE deleted = 0 AND sys_language_uid IN (0, -1) ORDER BY title, uid');
        $out = [];
        foreach ($rows as $row) {
            if (is_object($user) && !self::pageReadable((int)$row['pid'])) {
                continue;
            }
            $out[] = ['id' => (int)$row['uid'], 'name' => (string)$row['title'], 'pid' => (int)$row['pid'], 'hidden' => (bool)$row['hidden']];
        }
        return $out;
    }

    /** Whether the backend user may read a page (admins: all). */
    public static function pageReadable(int $pid): bool
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!is_object($user)) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        return is_array(BackendUtility::readPageAccess($pid, $user->getPagePermsClause(1)));
    }

    /** Overlays of records in a language: l10n_parent => row. @return array<int,array> */
    public static function overlays(string $table, array $uids, int $languageId): array
    {
        $uids = array_values(array_filter(array_map('intval', $uids)));
        if ($languageId <= 0 || $uids === []) {
            return [];
        }
        $rows = Db::rows($table, 'SELECT * FROM ' . $table . ' WHERE deleted = 0 AND hidden = 0 AND sys_language_uid = ? AND l10n_parent IN (' . Db::marks($uids) . ')', array_merge([$languageId], $uids));
        $by = [];
        foreach ($rows as $row) {
            $by[(int)$row['l10n_parent']] = $row;
        }
        return $by;
    }

    /** A text of the overlay if it has one, else the original's. */
    private static function text(array $row, ?array $overlay, string $field): string
    {
        $text = trim((string)($overlay[$field] ?? ''));
        return $text !== '' ? $text : (string)($row[$field] ?? '');
    }

    /** Courses of a set (originals in their order). @return list<array> */
    public static function courseRows(int $setId): array
    {
        return Db::rows(self::COURSE, 'SELECT * FROM ' . self::COURSE . ' WHERE parentid = ? AND ' . self::LIVE . ' ORDER BY sorting, uid', [$setId]);
    }

    /** Questions per course and level that count (complete, not hidden): [course => [level => n]]. */
    public static function counts(array $courseIds): array
    {
        $courseIds = array_values(array_filter(array_map('intval', $courseIds)));
        if ($courseIds === []) {
            return [];
        }
        $rows = Db::rows(
            self::QUESTION,
            'SELECT parentid, level, COUNT(*) AS n FROM ' . self::QUESTION . ' WHERE ' . self::LIVE . ' AND incomplete = 0 AND parentid IN (' . Db::marks($courseIds) . ') GROUP BY parentid, level',
            $courseIds
        );
        $by = [];
        foreach ($rows as $row) {
            $by[(int)$row['parentid']][(string)$row['level']] = (int)$row['n'];
        }
        return $by;
    }

    /**
     * Content elements of the learning pages (originals, visible, in their order): [course => [uid, …]]. The language
     * of the page comes in when they are rendered (overlay of RECORDS).
     */
    public static function contentIds(array $courseIds): array
    {
        $courseIds = array_values(array_filter(array_map('intval', $courseIds)));
        if ($courseIds === []) {
            return [];
        }
        $rows = Db::rows(
            'tt_content',
            'SELECT uid, tx_qwissit_course FROM tt_content WHERE deleted = 0 AND hidden = 0 AND sys_language_uid IN (0, -1)'
            . ' AND tx_qwissit_course IN (' . Db::marks($courseIds) . ') ORDER BY sorting, uid',
            $courseIds
        );
        $by = [];
        foreach ($rows as $row) {
            $by[(int)$row['tx_qwissit_course']][] = (int)$row['uid'];
        }
        return $by;
    }

    /**
     * A set in a language of the site with its courses and their questions per level, or null.
     *
     * @return array|null id, slug, name, color, learning, pid, courses (id, name, levels, content), levels, questions
     */
    public static function set(int $setId, int $languageId = 0): ?array
    {
        $row = self::row($setId);
        if ($row === null) {
            return null;
        }
        $overlay = self::overlays(self::SET, [$setId], $languageId)[$setId] ?? null;
        $courses = self::courseRows($setId);
        $counts = self::counts(array_column($courses, 'uid'));
        $names = self::overlays(self::COURSE, array_column($courses, 'uid'), $languageId);
        $content = self::contentIds(array_column($courses, 'uid'));
        $set = [
            'id' => $setId,
            'pid' => (int)$row['pid'],
            'slug' => (string)$row['slug'],
            'name' => self::text($row, $overlay, 'title'),
            'color' => self::color((string)$row['color']),
            'learning' => (bool)$row['learning_page'],
            'language' => $languageId,
            'levels' => array_fill_keys(self::LEVELS, 0),
            'courses' => [],
        ];
        foreach ($courses as $course) {
            $id = (int)$course['uid'];
            $levels = [];
            foreach (self::LEVELS as $level) {
                $levels[$level] = (int)($counts[$id][$level] ?? 0);
                $set['levels'][$level] += $levels[$level];
            }
            $set['courses'][] = ['id' => $id, 'name' => self::text($course, $names[$id] ?? null, 'title'), 'levels' => $levels, 'content' => $content[$id] ?? []];
        }
        $set['questions'] = array_sum($set['levels']);
        return $set;
    }

    /** Colour of a set, checked (#RRGGBB). */
    public static function color(string $color): string
    {
        $color = trim($color);
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/iD', $color, $m)) {
            $color = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        return preg_match('/^#[0-9a-f]{6}$/iD', $color) ? strtoupper($color) : self::COLORS[2];
    }

    /**
     * An own set in the shape of a set of the Qwissit catalogue, so the content element shows it the same way:
     * always usable, no trial, no licence; a course has a learning page if the set offers one and the course has
     * content elements for it.
     */
    public static function catalogSet(int $setId, int $languageId): ?array
    {
        $set = self::set($setId, $languageId);
        if ($set === null) {
            return null;
        }
        $courses = [];
        foreach ($set['courses'] as $course) {
            $courses[] = [
                'id' => $course['id'],
                'set_id' => $set['id'],
                'name' => $course['name'],
                'levels' => $course['levels'],
                'learning_page' => $set['learning'] && $course['content'] !== [],
                'content' => $course['content'],
                'trial' => false,
                'local' => true,
            ];
        }
        return [
            'id' => $set['id'],
            'slug' => $set['slug'],
            'name' => $set['name'],
            'color' => $set['color'],
            'local' => true,
            'usable' => true,
            'trial' => false,
            'license' => null,
            'learning' => $set['learning'],
            'courses' => $courses,
        ];
    }

    /** The course of a question's course row, or null. */
    public static function courseRow(int $courseId): ?array
    {
        return Db::row(self::COURSE, 'SELECT * FROM ' . self::COURSE . ' WHERE uid = ? AND ' . self::LIVE, [$courseId]);
    }

    /**
     * Questions of a course that count, in a language: originals in their order, with the texts of a translation.
     *
     * @param string $level one level, '' for all (easy, medium, hard)
     * @return list<array> id, course_id, level, question, answers (list of {t, right}), explanation, image_alt, image
     */
    public static function questions(int $courseId, string $level = '', int $languageId = 0): array
    {
        $sql = 'SELECT * FROM ' . self::QUESTION . ' WHERE parentid = ? AND ' . self::LIVE . ' AND incomplete = 0';
        $params = [$courseId];
        if ($level !== '') {
            $sql .= ' AND level = ?';
            $params[] = $level;
        }
        $rows = Db::rows(self::QUESTION, $sql . ' ORDER BY sorting, uid', $params);
        if ($level === '') {
            usort($rows, static fn($a, $b) => [array_search($a['level'], self::LEVELS, true), (int)$a['sorting'], (int)$a['uid']]
                <=> [array_search($b['level'], self::LEVELS, true), (int)$b['sorting'], (int)$b['uid']]);
        }
        return self::decodeAll($rows, $languageId);
    }

    /** A question that counts, in a language, or null. */
    public static function question(int $id, int $languageId = 0): ?array
    {
        $row = Db::row(self::QUESTION, 'SELECT * FROM ' . self::QUESTION . ' WHERE uid = ? AND ' . self::LIVE . ' AND incomplete = 0', [$id]);
        return $row ? (self::decodeAll([$row], $languageId)[0] ?? null) : null;
    }

    /** Ids of the questions of a course in a level that count. @return int[] */
    public static function levelIds(int $courseId, string $level): array
    {
        return array_map('intval', array_column(Db::rows(self::QUESTION, 'SELECT uid FROM ' . self::QUESTION . ' WHERE parentid = ? AND level = ? AND ' . self::LIVE . ' AND incomplete = 0 ORDER BY uid', [$courseId, $level]), 'uid'));
    }

    /** Pools of an exam: per level of a course, or per course of the set. @return array<string,int[]> */
    public static function examPools(int $setId, int $courseId): array
    {
        $courseIds = $courseId > 0 ? [$courseId] : array_map('intval', array_column(self::courseRows($setId), 'uid'));
        if ($courseIds === []) {
            return [];
        }
        $rows = Db::rows(self::QUESTION, 'SELECT uid, parentid, level FROM ' . self::QUESTION . ' WHERE ' . self::LIVE . ' AND incomplete = 0 AND parentid IN (' . Db::marks($courseIds) . ') ORDER BY uid', $courseIds);
        $pools = [];
        foreach ($rows as $row) {
            $pools[$courseId > 0 ? (string)$row['level'] : (string)$row['parentid']][] = (int)$row['uid'];
        }
        return $pools;
    }

    /** Answers of questions (originals, with text, in their order): question => list of rows. */
    private static function answers(array $questionIds): array
    {
        $questionIds = array_values(array_filter(array_map('intval', $questionIds)));
        if ($questionIds === []) {
            return [];
        }
        $rows = Db::rows(self::ANSWER, 'SELECT * FROM ' . self::ANSWER . ' WHERE ' . self::LIVE . ' AND parentid IN (' . Db::marks($questionIds) . ') ORDER BY sorting, uid', $questionIds);
        $by = [];
        foreach ($rows as $row) {
            if (trim((string)$row['text']) !== '') {
                $by[(int)$row['parentid']][] = $row;
            }
        }
        return $by;
    }

    /** @return list<array> */
    private static function decodeAll(array $rows, int $languageId): array
    {
        $ids = array_map(static fn($r) => (int)$r['uid'], $rows);
        $answers = self::answers($ids);
        $overlays = self::overlays(self::QUESTION, $ids, $languageId);
        $answerIds = [];
        foreach ($answers as $list) {
            foreach ($list as $answer) {
                $answerIds[] = (int)$answer['uid'];
            }
        }
        $answerOverlays = self::overlays(self::ANSWER, $answerIds, $languageId);
        $out = [];
        foreach ($rows as $row) {
            $id = (int)$row['uid'];
            $overlay = $overlays[$id] ?? null;
            $list = [];
            foreach ($answers[$id] ?? [] as $answer) {
                $list[] = ['t' => self::text($answer, $answerOverlays[(int)$answer['uid']] ?? null, 'text'), 'right' => (bool)$answer['correct']];
            }
            $out[] = [
                'id' => $id,
                'course_id' => (int)$row['parentid'],
                'level' => (string)$row['level'],
                'question' => self::text($row, $overlay, 'question'),
                'answers' => $list,
                'explanation' => self::text($row, $overlay, 'explanation'),
                'image_alt' => self::text($row, $overlay, 'image_alt'),
                'image' => (int)$row['image'],
            ];
        }
        return $out;
    }

    /**
     * The picture of a question for the player and the learning page: url, alt, ratio; null without one.
     * The address is that of this site (file list), so the player page allows it.
     */
    public static function image(array $question): ?array
    {
        if (empty($question['image'])) {
            return null;
        }
        $uid = (int)Db::one('sys_file_reference', 'SELECT uid FROM sys_file_reference WHERE tablenames = ? AND fieldname = ? AND uid_foreign = ? AND deleted = 0 AND hidden = 0 ORDER BY sorting_foreign LIMIT 1', [self::QUESTION, 'image', (int)$question['id']]);
        if ($uid <= 0) {
            return null;
        }
        try {
            $reference = GeneralUtility::makeInstance(ResourceFactory::class)->getFileReferenceObject($uid);
            $url = (string)$reference->getPublicUrl();
        } catch (\Throwable $e) {
            return null;
        }
        if ($url === '') {
            return null;
        }
        // TYPO3 11 gives a path without the leading slash.
        if (!preg_match('#^(https?:)?//|^/#', $url)) {
            $url = '/' . $url;
        }
        $width = (int)$reference->getProperty('width');
        $height = (int)$reference->getProperty('height');
        $alt = trim((string)$question['image_alt']);
        return [
            'url' => $url,
            'alt' => $alt !== '' ? $alt : (string)$reference->getProperty('alternative'),
            'ratio' => $width > 0 && $height > 0 ? round($width / $height, 3) : null,
        ];
    }

    /**
     * The explanation as HTML for the learning page: links of TYPO3 (t3://page, t3://file) resolved, everything run
     * through the HTML sanitizer of the core, so no script of an editor reaches a visitor.
     */
    public static function explanationHtml(string $html, ?Site $site = null, int $languageId = 0): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        // Script and style go with their content (the sanitizer would show them as text).
        $html = trim((string)preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $html));
        if (!preg_match('/<(p|ul|ol|div|h[1-6]|table|blockquote)\b/i', $html)) {
            $html = '<p>' . nl2br($html) . '</p>';
        }
        $html = (string)preg_replace_callback('/href="(t3:\/\/[^"]*)"/i', static function (array $m) use ($site, $languageId): string {
            $url = self::t3Link(html_entity_decode($m[1], ENT_QUOTES), $site, $languageId);
            return $url !== '' ? 'href="' . htmlspecialchars($url, ENT_QUOTES) . '"' : '';
        }, $html);
        $sanitizer = GeneralUtility::makeInstance(SanitizerBuilderFactory::class)->build('default')->build();
        return $sanitizer->sanitize($html);
    }

    /** Address of a link of TYPO3 to a page or a file; '' for any other. */
    private static function t3Link(string $link, ?Site $site, int $languageId): string
    {
        $parts = parse_url($link);
        parse_str((string)($parts['query'] ?? ''), $query);
        try {
            if (($parts['host'] ?? '') === 'page' && $site !== null && (int)($query['uid'] ?? 0) > 0) {
                $language = $site->getLanguageById($languageId);
                return (string)$site->getRouter()->generateUri((int)$query['uid'], ['_language' => $language]);
            }
            if (($parts['host'] ?? '') === 'file' && (int)($query['uid'] ?? 0) > 0) {
                $url = (string)GeneralUtility::makeInstance(ResourceFactory::class)->getFileObject((int)$query['uid'])->getPublicUrl();
                return $url !== '' && !preg_match('#^(https?:)?//|^/#', $url) ? '/' . $url : $url;
            }
        } catch (\Throwable $e) {
            return '';
        }
        return '';
    }

    /** Plain text of the explanation (for the player), as the summary of the round shortens it. */
    public static function plain(string $html): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', str_replace(['</p>', '<br>', '<br />', '</li>'], [' </p>', ' <br>', ' <br />', ' </li>'], $html))), ENT_QUOTES, 'UTF-8')));
    }
}
