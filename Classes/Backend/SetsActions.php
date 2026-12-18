<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use Makewert\Qwissit\Compat\Typo3Version;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Content\Usage;
use Makewert\Qwissit\Frontend\PageCache;
use Makewert\Qwissit\Local\Import;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * What the area "Sets" changes, all through the DataHandler of TYPO3: rights, hooks, history and the recycler apply
 * as for every step of an editor. Each method returns [ok, message, uid] (uid of what was made, if anything).
 */
final class SetsActions
{
    // ----- Rights -----------------------------------------------------------------------------------------------------

    private static function user()
    {
        return $GLOBALS['BE_USER'];
    }

    /** Whether the backend user may translate into a language (admins: all). */
    public static function mayLanguage(int $languageId): bool
    {
        $user = self::user();
        return $user->isAdmin() || $user->checkLanguageAccess($languageId);
    }

    /** Whether the user may create pages with a Qwissit element (tables and content type; pages are checked apart). */
    public static function mayCreatePages(): bool
    {
        $user = self::user();
        if ($user->isAdmin()) {
            return true;
        }
        if (!$user->check('tables_modify', 'pages') || !$user->check('tables_modify', 'tt_content')) {
            return false;
        }
        // The type "Qwissit quiz" must be allowed (explicit_allowdeny). v11 needs the mode as 4th argument.
        if (Typo3Version::atLeast(12)) {
            return (bool)$user->checkAuthMode('tt_content', 'CType', Settings::CTYPE);
        }
        // @extensionScannerIgnoreLine v11 only (the mode argument went in v12)
        return (bool)$user->checkAuthMode('tt_content', 'CType', Settings::CTYPE, 'explicitAllow');
    }

    /** Whether the user may translate a page with its Qwissit elements. */
    public static function mayTranslatePage(int $pid, int $languageId): bool
    {
        $user = self::user();
        if (!self::mayLanguage($languageId)) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        $page = BackendUtility::getRecord('pages', $pid);
        return is_array($page) && $user->check('tables_modify', 'pages') && $user->check('tables_modify', 'tt_content')
            && $user->doesUserHaveAccess($page, 2) && $user->doesUserHaveAccess($page, 16);
    }

    /**
     * Pages of a site below which the user may create a page, in the order of the page tree with their depth
     * (root = 0, down to depth 4): uid => [title, depth].
     *
     * @return array<int,array{title:string,depth:int}>
     */
    public static function parentPages(Site $site): array
    {
        $user = self::user();
        $out = [];
        $walk = static function (int $pid, int $depth) use (&$walk, &$out, $user): void {
            $rows = Db::rows('pages', 'SELECT * FROM pages WHERE pid = ? AND deleted = 0 AND sys_language_uid = 0 AND doktype NOT IN (199, 255) ORDER BY sorting, uid', [$pid]);
            foreach ($rows as $row) {
                if ($user->isAdmin() || $user->doesUserHaveAccess($row, 8)) {
                    $out[(int)$row['uid']] = ['title' => (string)$row['title'], 'depth' => $depth];
                }
                if ($depth < 4) {
                    $walk((int)$row['uid'], $depth + 1);
                }
            }
        };
        $root = BackendUtility::getRecord('pages', $site->getRootPageId());
        if (is_array($root) && ($user->isAdmin() || $user->doesUserHaveAccess($root, 8))) {
            $out[(int)$root['uid']] = ['title' => (string)$root['title'], 'depth' => 0];
        }
        $walk($site->getRootPageId(), 1);
        return $out;
    }

    // ----- DataHandler ------------------------------------------------------------------------------------------------

    private static function run(array $data, array $cmd): DataHandler
    {
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        $handler->start($data, $cmd);
        if ($data !== []) {
            $handler->process_datamap();
        }
        if ($cmd !== []) {
            $handler->process_cmdmap();
        }
        return $handler;
    }

    /** First error of a DataHandler run ('' none). */
    private static function error(DataHandler $handler): string
    {
        $log = $handler->errorLog;
        return $log !== [] ? (string)reset($log) : '';
    }

    // ----- Own sets ---------------------------------------------------------------------------------------------------

    /** Copy a set into its folder, right after it: courses, questions, answers and translations come along. */
    public static function copySet(int $setId): array
    {
        $row = Sets::row($setId) ?? Db::row(Sets::SET, 'SELECT * FROM ' . Sets::SET . ' WHERE uid = ? AND deleted = 0 AND sys_language_uid IN (0, -1)', [$setId]);
        if ($row === null || !Import::mayWrite((int)$row['pid'])) {
            return [false, T::__('Sorry, you are not allowed to do that.'), 0];
        }
        $handler = self::run([], [Sets::SET => [$setId => ['copy' => -$setId]]]);
        $copy = (int)($handler->copyMappingArray_merged[Sets::SET][$setId] ?? 0);
        if ($copy <= 0) {
            return [false, T::f('The set could not be copied: %s', self::error($handler)), 0];
        }
        // the copy gets a name and a short name of its own
        $name = T::f('%s (copy)', (string)$row['title']);
        self::run([Sets::SET => [$copy => ['title' => mb_substr($name, 0, 190), 'slug' => substr((string)$row['slug'], 0, 59) . '-copy']]], []);
        return [true, T::f('“%s” was copied.', (string)$row['title']), $copy];
    }

    /** Delete a set with courses, questions, answers and translations (recycler). Results of learners stay. */
    public static function deleteSet(int $setId): array
    {
        $row = Db::row(Sets::SET, 'SELECT * FROM ' . Sets::SET . ' WHERE uid = ? AND deleted = 0 AND sys_language_uid IN (0, -1)', [$setId]);
        if ($row === null || !Import::mayWrite((int)$row['pid'])) {
            return [false, T::__('Sorry, you are not allowed to do that.'), 0];
        }
        $handler = self::run([], [Sets::SET => [$setId => ['delete' => 1]]]);
        if ((int)Db::one(Sets::SET, 'SELECT deleted FROM ' . Sets::SET . ' WHERE uid = ?', [$setId]) !== 1) {
            return [false, T::f('The set could not be deleted: %s', self::error($handler)), 0];
        }
        PageCache::flushElementPages();
        return [true, T::f('“%s” was deleted.', (string)$row['title']), 0];
    }

    /**
     * Translate a set into a language of its site (TYPO3 "localize"): the records of the set, its courses, questions
     * and answers with the texts of the original. Returns the uid of the translation of the set.
     */
    public static function translateSet(int $setId, int $languageId): array
    {
        $row = Sets::row($setId);
        if ($row === null || !Import::mayWrite((int)$row['pid']) || !self::mayLanguage($languageId) || !isset(Import::languages((int)$row['pid'])[$languageId])) {
            return [false, T::__('Sorry, you are not allowed to do that.'), 0];
        }
        $existing = (int)Db::one(Sets::SET, 'SELECT uid FROM ' . Sets::SET . ' WHERE l10n_parent = ? AND sys_language_uid = ? AND deleted = 0', [$setId, $languageId]);
        if ($existing > 0) {
            return [true, '', $existing];
        }
        $handler = self::run([], [Sets::SET => [$setId => ['localize' => $languageId]]]);
        $uid = (int)Db::one(Sets::SET, 'SELECT uid FROM ' . Sets::SET . ' WHERE l10n_parent = ? AND sys_language_uid = ? AND deleted = 0', [$setId, $languageId]);
        if ($uid <= 0) {
            return [false, T::f('The translation could not be created: %s', self::error($handler)), 0];
        }
        // Courses → questions → answers: the inline children that did not come along with their parent.
        self::localizeChildren(Sets::COURSE, array_map('intval', array_column(Sets::courseRows($setId), 'uid')), $languageId);
        PageCache::flushElementPages();
        return [true, '', $uid];
    }

    /** Localize records of a table and, level by level, their children (only those without a translation yet). */
    private static function localizeChildren(string $table, array $uids, int $languageId): void
    {
        $children = [Sets::COURSE => Sets::QUESTION, Sets::QUESTION => Sets::ANSWER];
        if ($uids === []) {
            return;
        }
        $done = array_map('intval', array_column(Db::rows($table, 'SELECT l10n_parent FROM ' . $table . ' WHERE sys_language_uid = ? AND deleted = 0 AND l10n_parent IN (' . Db::marks($uids) . ')', array_merge([$languageId], $uids)), 'l10n_parent'));
        $cmd = [];
        foreach (array_diff($uids, $done) as $uid) {
            $cmd[$table][$uid] = ['localize' => $languageId];
        }
        if ($cmd !== []) {
            self::run([], $cmd);
        }
        if (isset($children[$table])) {
            $child = $children[$table];
            $next = array_map('intval', array_column(Db::rows($child, 'SELECT uid FROM ' . $child . ' WHERE deleted = 0 AND sys_language_uid IN (0, -1) AND parentid IN (' . Db::marks($uids) . ')', $uids), 'uid'));
            self::localizeChildren($child, $next, $languageId);
        }
    }

    // ----- Pages ------------------------------------------------------------------------------------------------------

    /**
     * A hidden page below a parent with one element "Qwissit quiz" for the whole set ("q:<id>" or "l:<uid>"), at the
     * end of the subpages. Returns the uid of the new page.
     */
    public static function createPage(Site $site, string $set, string $title, int $parent): array
    {
        $title = trim($title);
        if (!preg_match('/^[ql]:[1-9]\d{0,9}$/D', $set) || $title === '' || !self::mayCreatePages() || !isset(self::parentPages($site)[$parent])) {
            return [false, T::__('Sorry, you are not allowed to do that.'), 0];
        }
        $last = (int)Db::one('pages', 'SELECT uid FROM pages WHERE pid = ? AND deleted = 0 AND sys_language_uid = 0 ORDER BY sorting DESC, uid DESC LIMIT 1', [$parent]);
        $flex = FlexForm::defaults(Typo3Version::major());
        $flex['data']['sDEF']['lDEF']['set'] = ['vDEF' => $set];
        $flex['data']['sDEF']['lDEF']['scope'] = ['vDEF' => 'set'];
        $data = [
            'pages' => ['NEW1' => ['pid' => $last > 0 ? -$last : $parent, 'title' => mb_substr($title, 0, 255), 'hidden' => 1, 'doktype' => 1]],
            'tt_content' => ['NEW2' => ['pid' => 'NEW1', 'CType' => Settings::CTYPE, 'colPos' => 0, 'sys_language_uid' => 0, 'pi_flexform' => $flex]],
        ];
        $handler = self::run($data, []);
        $page = (int)($handler->substNEWwithIDs['NEW1'] ?? 0);
        $element = (int)($handler->substNEWwithIDs['NEW2'] ?? 0);
        if ($page <= 0 || $element <= 0) {
            return [false, T::f('The page could not be created: %s', self::error($handler)), 0];
        }
        return [true, '', $page];
    }

    /**
     * Translate a page with its Qwissit elements into a language (TYPO3 "Translate", connected mode). The page
     * translation stays hidden. Other content of the page is not translated here. Returns the uid of the page.
     */
    public static function translatePage(int $pid, int $languageId): array
    {
        $site = Usage::site($pid);
        if ($site === null || !self::mayTranslatePage($pid, $languageId) || $languageId <= 0 || !isset(Usage::languages($site)[$languageId])) {
            return [false, T::__('Sorry, you are not allowed to do that.'), 0];
        }
        $page = Usage::pageTranslation($pid, $languageId);
        if ($page === null) {
            $handler = self::run([], ['pages' => [$pid => ['localize' => $languageId]]]);
            $page = Usage::pageTranslation($pid, $languageId);
            if ($page === null) {
                return [false, T::f('The translation could not be created: %s', self::error($handler)), 0];
            }
            self::run(['pages' => [(int)$page['uid'] => ['hidden' => 1]]], []);
        }
        $cmd = [];
        $originals = [];
        foreach (Db::rows('tt_content', "SELECT uid, header, hidden FROM tt_content WHERE pid = ? AND CType = 'qwissit_quiz' AND deleted = 0 AND sys_language_uid = 0 ORDER BY sorting", [$pid]) as $row) {
            if (Usage::elementTranslation((int)$row['uid'], $languageId) === null) {
                $cmd['tt_content'][(int)$row['uid']] = ['localize' => $languageId];
                $originals[(int)$row['uid']] = $row;
            }
        }
        if ($cmd !== []) {
            $handler = self::run([], $cmd);
            if (self::error($handler) !== '') {
                return [false, T::f('The translation could not be created: %s', self::error($handler)), $pid];
            }
            // The element shows the set in the language by itself: visible as its original (the page stays hidden),
            // with the heading of the original instead of "(copy 1)" that hideAtCopy/prependAtCopy of tt_content give.
            $data = [];
            foreach ($originals as $uid => $original) {
                $translation = Usage::elementTranslation($uid, $languageId);
                if ($translation !== null) {
                    $data['tt_content'][(int)$translation['uid']] = ['hidden' => (int)$original['hidden'], 'header' => (string)$original['header']];
                }
            }
            if ($data !== []) {
                self::run($data, []);
            }
        }
        return [true, '', $pid];
    }
}
