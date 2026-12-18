<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Content;

use Makewert\Qwissit\Content\Usage;
use PHPUnit\Framework\TestCase;

/** Where sets are in use: the parts that only read the list of Usage::all() (no database). */
final class UsageTest extends TestCase
{
    private static function all(): array
    {
        $page = static fn(int $pid, string $site, bool $hidden = false, array $elements = [['uid' => 1, 'hidden' => false, 'all' => false]]): array
            => ['pid' => $pid, 'title' => 'Page ' . $pid, 'site' => $site, 'hidden' => $hidden, 'elements' => $elements];
        return [
            'qwissit:12' => [3 => $page(3, 'main'), 9 => $page(9, 'second')],
            'qwissit:20' => [9 => $page(9, 'second')],
            'local:12' => [5 => $page(5, 'main', true)],
            'local:7' => [6 => $page(6, '')],
        ];
    }

    public function testPagesOfASetPerSite(): void
    {
        $all = self::all();
        self::assertSame([3, 9], array_keys(Usage::pagesOf($all, 'qwissit', 12)));
        self::assertSame([3], array_keys(Usage::pagesOf($all, 'qwissit', 12, 'main')));
        self::assertSame([9], array_keys(Usage::pagesOf($all, 'qwissit', 12, 'second')));
        self::assertSame([], Usage::pagesOf($all, 'qwissit', 12, 'third'));
        self::assertSame([], Usage::pagesOf($all, 'qwissit', 99));
        // The same number as an own set is another set.
        self::assertSame([5], array_keys(Usage::pagesOf($all, 'local', 12)));
    }

    public function testSetIdsOfASourceAndASite(): void
    {
        $all = self::all();
        self::assertSame([12, 20], Usage::setIds($all, 'qwissit'));
        self::assertSame([12], Usage::setIds($all, 'qwissit', 'main'));
        self::assertSame([12, 20], Usage::setIds($all, 'qwissit', 'second'));
        self::assertSame([12, 7], Usage::setIds($all, 'local'));
        self::assertSame([12], Usage::setIds($all, 'local', 'main'));
        self::assertSame([], Usage::setIds([], 'qwissit'));
    }

    public function testStateOfThePageInTheDefaultLanguage(): void
    {
        $visible = ['pid' => 3, 'hidden' => false, 'elements' => [['uid' => 1, 'hidden' => true, 'all' => false], ['uid' => 2, 'hidden' => false, 'all' => false]]];
        self::assertSame(['state' => 'ok', 'page' => 3], Usage::pageState($visible, 0, 'en', ['de']));
        $hiddenPage = ['hidden' => true] + $visible;
        self::assertSame(['state' => 'partial', 'page' => 3], Usage::pageState($hiddenPage, 0, 'en', []));
        $hiddenElements = ['pid' => 3, 'hidden' => false, 'elements' => [['uid' => 1, 'hidden' => true, 'all' => false]]];
        self::assertSame(['state' => 'partial', 'page' => 3], Usage::pageState($hiddenElements, 0, 'en', []));
    }

    public function testASetWithoutTheLanguageNeedsNoPage(): void
    {
        $page = ['pid' => 3, 'hidden' => false, 'elements' => [['uid' => 1, 'hidden' => false, 'all' => false]]];
        // The set names its languages and this one is not among them: no database is asked.
        self::assertSame(['state' => 'none', 'page' => 0], Usage::pageState($page, 2, 'fr', ['en', 'de']));
    }
}
