<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Frontend;

use Makewert\Qwissit\Frontend\PageCache;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;

require_once __DIR__ . '/../Support/Scene.php';

/**
 * What a visitor can set off in the page cache: the page of the element only, and at most once a minute, so nobody
 * keeps the page cache of the site empty by calling api/pane again and again. Works on entries of its own (pages
 * that do not exist) in the caches "pages" and "qwissit".
 */
final class PageCacheTest extends TestCase
{
    private const PAGES = [999999001, 999999002];

    protected function setUp(): void
    {
        Scene::boot();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    private function clean(): void
    {
        $manager = GeneralUtility::makeInstance(CacheManager::class);
        foreach (self::PAGES as $page) {
            $manager->getCache('qwissit')->remove('pageflush_page_' . $page);
            $manager->getCache('pages')->remove('qwissit-test-' . $page);
        }
        $manager->getCache('qwissit')->remove('pageflush_all');
    }

    private static function cached(int $page): void
    {
        GeneralUtility::makeInstance(CacheManager::class)->getCache('pages')->set('qwissit-test-' . $page, ['content' => 'page ' . $page], ['pageId_' . $page], 3600);
    }

    private static function isCached(int $page): bool
    {
        return GeneralUtility::makeInstance(CacheManager::class)->getCache('pages')->has('qwissit-test-' . $page);
    }

    public function testAVisitorFlushesOnlyThePageOfTheElementAndOnlyOnceAMinute(): void
    {
        [$one, $two] = self::PAGES;
        self::cached($one);
        self::cached($two);
        self::assertTrue(PageCache::flushPageForVisitor($one));
        self::assertFalse(self::isCached($one), 'the page of the element is out of the cache');
        self::assertTrue(self::isCached($two), 'another page stays');

        // again within the minute: nothing happens
        self::cached($one);
        self::assertFalse(PageCache::flushPageForVisitor($one));
        self::assertTrue(self::isCached($one));
        // another page has a minute of its own
        self::assertTrue(PageCache::flushPageForVisitor($two));
        self::assertFalse(self::isCached($two));
        self::assertFalse(PageCache::flushPageForVisitor(0), 'no page, nothing to flush');
    }

    public function testAfterARefusedLicenceAllElementPagesGoOnceAMinute(): void
    {
        self::assertTrue(PageCache::flushElementPagesForVisitor());
        self::assertFalse(PageCache::flushElementPagesForVisitor());
        self::assertSame(60, PageCache::VISITOR_SECONDS);
    }

    public function testTheEndpointsLetVisitorsFlushOnlyThroughTheThrottle(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 3) . '/Classes/Http/Endpoints.php');
        self::assertSame(0, substr_count($code, 'PageCache::flushElementPages()'), 'a visitor never empties every element page directly');
        self::assertSame(1, substr_count($code, 'PageCache::flushPageForVisitor('));
        self::assertSame(1, substr_count($code, 'PageCache::flushElementPagesForVisitor()'));
    }
}
