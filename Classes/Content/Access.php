<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Content;

use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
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
        $row = Db::row('tt_content', 'SELECT * FROM tt_content WHERE uid = ? AND pid = ? AND deleted = 0', [$uid, $page]);
        if ($row === null || $row['CType'] !== $ctype || !self::visible($env, $row) || !self::pageVisible($page)) {
            return null;
        }
        return $row;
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

    public static function pageVisible(int $page): bool
    {
        return GeneralUtility::makeInstance(PageRepository::class)->getPage($page) !== [];
    }
}
