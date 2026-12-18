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
    /**
     * A visitor can set off a flush (api/pane with a level the cached page offered, a start Qwissit refuses): at most
     * once in this many seconds, so nobody keeps the page cache of the site empty by calling it again and again.
     */
    public const VISITOR_SECONDS = 60;

    /** After a step of an editor or administrator, or a new catalogue: every page with a Qwissit element. */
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
     * A visitor found the page of an element out of date: this page only (other pages go when they are visited),
     * at most once a minute per page. True if it was flushed.
     */
    public static function flushPageForVisitor(int $page): bool
    {
        if ($page <= 0 || !self::once('page_' . $page)) {
            return false;
        }
        GeneralUtility::makeInstance(CacheManager::class)->flushCachesInGroupByTags('pages', ['pageId_' . $page]);
        return true;
    }

    /** A visitor's round showed that a licence is gone: every element page, at most once a minute. */
    public static function flushElementPagesForVisitor(): bool
    {
        if (!self::once('all')) {
            return false;
        }
        self::flushElementPages();
        return true;
    }

    /** Whether the flush named $key may run now (and note that it ran). */
    private static function once(string $key): bool
    {
        $cache = GeneralUtility::makeInstance(CacheManager::class)->getCache('qwissit');
        $entry = 'pageflush_' . $key;
        if ($cache->has($entry)) {
            return false;
        }
        $cache->set($entry, '1', [], self::VISITOR_SECONDS);
        return true;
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
