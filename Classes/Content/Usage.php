<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Content;

use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Where sets are in use: every Qwissit content element ("Qwissit quiz") in the default language that is not deleted,
 * on a page that is not deleted. Hidden elements and hidden pages count (a page being prepared uses its set too).
 * One query per call; the site of each page comes from the SiteFinder, kept per page.
 */
final class Usage
{
    /** @var array<int,?Site> */
    private static array $sites = [];

    /**
     * Pages per set: "local:<uid>" (own set) or "qwissit:<id>" => page uid => page.
     *
     * @return array<string,array<int,array{pid:int,title:string,site:string,hidden:bool,elements:list<array{uid:int,hidden:bool}>}>>
     */
    public static function all(): array
    {
        $rows = Db::rows(
            'tt_content',
            'SELECT c.uid, c.pid, c.CType, c.pi_flexform, c.hidden, c.sys_language_uid, c.l18n_parent, p.title, p.hidden AS page_hidden'
            . ' FROM tt_content c JOIN pages p ON p.uid = c.pid'
            . " WHERE c.CType = 'qwissit_quiz' AND c.deleted = 0 AND c.sys_language_uid IN (0, -1) AND p.deleted = 0"
            . ' ORDER BY p.title, c.pid, c.sorting, c.uid'
        );
        $out = [];
        foreach ($rows as $row) {
            $settings = Settings::fromRow($row);
            if ($settings === null || $settings['set'] <= 0) {
                continue;
            }
            $key = $settings['source'] . ':' . $settings['set'];
            $pid = (int)$row['pid'];
            if (!isset($out[$key][$pid])) {
                $site = self::site($pid);
                $out[$key][$pid] = [
                    'pid' => $pid,
                    'title' => (string)$row['title'],
                    'site' => $site !== null ? $site->getIdentifier() : '',
                    'hidden' => (bool)$row['page_hidden'],
                    'elements' => [],
                ];
            }
            $out[$key][$pid]['elements'][] = ['uid' => (int)$row['uid'], 'hidden' => (bool)$row['hidden'], 'all' => (int)$row['sys_language_uid'] === -1];
        }
        return $out;
    }

    /** Pages with an element of a set, only those of one site (all sites with ''). */
    public static function pagesOf(array $all, string $source, int $setId, string $site = ''): array
    {
        $pages = $all[$source . ':' . $setId] ?? [];
        return $site === '' ? $pages : array_filter($pages, static fn(array $p): bool => $p['site'] === $site);
    }

    /** Ids of the sets of a source in use (on one site, or anywhere with ''). @return int[] */
    public static function setIds(array $all, string $source, string $site = ''): array
    {
        $ids = [];
        foreach ($all as $key => $pages) {
            [$s, $id] = explode(':', $key, 2);
            if ($s === $source && self::pagesOf($all, $s, (int)$id, $site) !== []) {
                $ids[] = (int)$id;
            }
        }
        return $ids;
    }

    /** The site of a page, or null (kept per page). */
    public static function site(int $pid): ?Site
    {
        if (!array_key_exists($pid, self::$sites)) {
            try {
                self::$sites[$pid] = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($pid);
            } catch (\Throwable $e) {
                self::$sites[$pid] = null;
            }
        }
        return self::$sites[$pid];
    }

    /** Languages of a site, default first: id => [code, title]. @return array<int,array{code:string,title:string}> */
    public static function languages(Site $site): array
    {
        $out = [];
        foreach ($site->getAllLanguages() as $language) {
            // SiteLanguage::getLanguageId() is current API; the scanner confuses it with an old event method.
            // @extensionScannerIgnoreLine
            $id = $language->getLanguageId();
            $out[$id] = ['code' => strtolower(substr(Env::languageCode($language), 0, 2)), 'title' => (string)$language->getTitle()];
        }
        ksort($out);
        return $out;
    }

    /** The translation of a page in a language (not deleted), or null. */
    public static function pageTranslation(int $pid, int $languageId): ?array
    {
        return Db::row('pages', 'SELECT uid, hidden FROM pages WHERE l10n_parent = ? AND sys_language_uid = ? AND deleted = 0', [$pid, $languageId]);
    }

    /** The translation of a content element in a language (not deleted), or null. */
    public static function elementTranslation(int $uid, int $languageId): ?array
    {
        return Db::row('tt_content', 'SELECT uid, hidden FROM tt_content WHERE l18n_parent = ? AND sys_language_uid = ? AND deleted = 0', [$uid, $languageId]);
    }

    /**
     * State of a page with an element of a set in a language of its site: ok (page and element there and visible),
     * partial (hidden, or the element is missing), add (no page in that language yet), none (the set lacks the
     * language).
     *
     * @param array $page an entry of all()
     * @param string[] $setLanguages codes the set has ([] = unknown: every language)
     * @return array{state:string,page:int} page = uid of the page record in that language (0 if none)
     */
    public static function pageState(array $page, int $languageId, string $code, array $setLanguages): array
    {
        if ($languageId === 0) {
            $visible = !$page['hidden'] && array_filter($page['elements'], static fn($e) => !$e['hidden']) !== [];
            return ['state' => $visible ? 'ok' : 'partial', 'page' => $page['pid']];
        }
        if ($setLanguages !== [] && !in_array($code, $setLanguages, true)) {
            return ['state' => 'none', 'page' => 0];
        }
        $translation = self::pageTranslation($page['pid'], $languageId);
        if ($translation === null) {
            return ['state' => 'add', 'page' => 0];
        }
        $visible = false;
        foreach ($page['elements'] as $element) {
            if ($element['all']) {
                $visible = $visible || !$element['hidden'];
                continue;
            }
            $tr = self::elementTranslation($element['uid'], $languageId);
            $visible = $visible || ($tr !== null && !(bool)$tr['hidden']);
        }
        return ['state' => $visible && !(bool)$translation['hidden'] ? 'ok' : 'partial', 'page' => (int)$translation['uid']];
    }
}
