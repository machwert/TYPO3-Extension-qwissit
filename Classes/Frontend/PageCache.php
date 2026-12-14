<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Frontend;

use Makewert\Qwissit\Service\Db;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The pages with Qwissit elements out of the page cache. An element shows the state of its set (licence, trial)
 * as it was when the page was cached. When that state changes, the cached page offers what the set no longer
 * allows, or keeps the full set behind the trial.
 */
final class PageCache
{
    public static function flushElementPages(): void
    {
        $tags = [];
        foreach (Db::rows('tt_content', "SELECT DISTINCT pid FROM tt_content WHERE CType = 'qwissit_quiz' AND deleted = 0") as $row) {
            $tags[] = 'pageId_' . (int)$row['pid'];
        }
        if ($tags) {
            GeneralUtility::makeInstance(CacheManager::class)->flushCachesInGroupByTags('pages', $tags);
        }
    }

    /**
     * What an element shows of each set: usable in full, trial, or neither. A new catalogue with another state than
     * the kept one means the cached pages are out of date: a licence ended or came, or a free offer of Qwissit
     * began or ended, without a step in the module.
     *
     * @return array<int, string> set id => full | trial | locked
     */
    public static function states(?array $catalog): array
    {
        $states = [];
        foreach ($catalog['subjects'] ?? [] as $subject) {
            foreach ($subject['sets'] ?? [] as $set) {
                $states[(int)($set['id'] ?? 0)] = !empty($set['usable']) ? 'full' : (!empty($set['trial']) ? 'trial' : 'locked');
            }
        }
        ksort($states);
        return $states;
    }
}
