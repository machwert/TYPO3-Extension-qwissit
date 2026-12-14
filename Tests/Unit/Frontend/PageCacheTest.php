<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Frontend;

use Makewert\Qwissit\Frontend\PageCache;
use PHPUnit\Framework\TestCase;

final class PageCacheTest extends TestCase
{
    private static function catalog(array $sets): array
    {
        return ['subjects' => [['key' => 'typo3', 'sets' => $sets]]];
    }

    public function testStateOfEachSet(): void
    {
        $states = PageCache::states(self::catalog([
            ['id' => 36, 'usable' => false, 'trial' => true],
            ['id' => 12, 'usable' => true, 'trial' => true],
            ['id' => 7, 'usable' => false, 'trial' => false],
        ]));
        self::assertSame([7 => 'locked', 12 => 'full', 36 => 'trial'], $states);
    }

    public function testEndedLicenceIsAChange(): void
    {
        $before = self::catalog([['id' => 12, 'usable' => true, 'trial' => true, 'title' => 'TCCD']]);
        $after = self::catalog([['id' => 12, 'usable' => false, 'trial' => true, 'title' => 'TCCD']]);
        self::assertNotSame(PageCache::states($before), PageCache::states($after));
    }

    public function testOtherFieldsAndOrderAreNoChange(): void
    {
        $before = self::catalog([['id' => 12, 'usable' => true, 'title' => 'TCCD'], ['id' => 36, 'trial' => true]]);
        $after = self::catalog([['id' => 36, 'trial' => true, 'questions' => 99], ['id' => 12, 'usable' => true, 'title' => 'TCCD 14']]);
        self::assertSame(PageCache::states($before), PageCache::states($after));
    }

    public function testEmptyCatalogue(): void
    {
        self::assertSame([], PageCache::states(null));
        self::assertSame([], PageCache::states([]));
    }
}
