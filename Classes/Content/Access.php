<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Content;

use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Whether the person of a request may use a content element: only what this person may see on the site – the
 * element is not hidden, in its time, for the person's groups, and its page is visible to the person.
 */
final class Access
{
    /**
     * The visible Qwissit element with this uid (default language) on this page, or null.
     *
     * @return array<string,mixed>|null tt_content row
     */
    public static function element(Env $env, int $page, int $uid, string $ctype = Settings::CTYPE): ?array
    {
        // The live record only: a version in a workspace has a uid of its own and is not published yet.
        $row = Db::row('tt_content', 'SELECT * FROM tt_content WHERE uid = ? AND pid = ? AND deleted = 0 AND t3ver_wsid = 0', [$uid, $page]);
        if ($row === null || $row['CType'] !== $ctype || !self::onSite($page, $env) || !self::visible($env, $row) || !self::pageVisible($page, $env)) {
            return null;
        }
        return $row;
    }

    /**
     * The page belongs to the site of the request: an element of another site of this TYPO3 is not played with the
     * connection and the licences of this one.
     */
    public static function onSite(int $page, Env $env): bool
    {
        try {
            return GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($page)->getIdentifier() === $env->site->getIdentifier();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Hidden, start and end time, groups of a record (the editor of the page sees hidden ones too). */
    public static function visible(Env $env, array $row): bool
    {
        $now = time();
        if (!empty($row['hidden']) && !$env->isEditor((int)$row['pid'])) {
            return false;
        }
        if ((int)($row['starttime'] ?? 0) > $now || ((int)($row['endtime'] ?? 0) > 0 && (int)$row['endtime'] <= $now)) {
            return false;
        }
        return self::groupsMatch((string)($row['fe_group'] ?? ''), $env->groupIds());
    }

    /** fe_group of a record against the groups of the person (0 = all, -1 = only without login, -2 = any login). */
    public static function groupsMatch(string $list, array $groups): bool
    {
        $list = trim($list);
        if ($list === '' || $list === '0') {
            return true;
        }
        foreach (GeneralUtility::intExplode(',', $list, true) as $group) {
            if (in_array($group, $groups, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The page is visible to the person. An editor of the page sees it hidden too (a page made with "Put on a new
     * page" or a translation from the module starts hidden, and the editor tries it there before publishing it).
     */
    public static function pageVisible(int $page, ?Env $env = null): bool
    {
        if ($env !== null && $env->isEditor($page)) {
            return Db::row('pages', 'SELECT uid FROM pages WHERE uid = ? AND deleted = 0', [$page]) !== null;
        }
        return GeneralUtility::makeInstance(PageRepository::class)->getPage($page) !== [] && self::parentsVisible($page);
    }

    /**
     * No page above closes this one off: a parent page with "Extend to subpages" that is hidden, outside its time or
     * for other groups hides its whole branch. TYPO3 checks this when it resolves a page; the routes of the
     * extension answer before that, so they check it here.
     */
    public static function parentsVisible(int $page): bool
    {
        $groups = array_map('intval', (array)GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('frontend.user', 'groupIds', [0, -1]));
        $now = time();
        $seen = [];
        $row = Db::row('pages', 'SELECT pid FROM pages WHERE uid = ? AND deleted = 0', [$page]);
        while ($row !== null && (int)$row['pid'] > 0 && !isset($seen[(int)$row['pid']]) && count($seen) < 100) {
            $uid = (int)$row['pid'];
            $seen[$uid] = true;
            $row = Db::row('pages', 'SELECT pid, hidden, starttime, endtime, fe_group, extendToSubpages FROM pages WHERE uid = ?', [$uid]);
            if ($row === null) {
                return false;
            }
            if (empty($row['extendToSubpages'])) {
                continue;
            }
            if (!empty($row['hidden']) || (int)$row['starttime'] > $now || ((int)$row['endtime'] > 0 && (int)$row['endtime'] <= $now)
                || !self::groupsMatch((string)$row['fe_group'], $groups)) {
                return false;
            }
        }
        return true;
    }
}
