<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Compat;

use Makewert\Qwissit\Compat\Typo3Version;
use PHPUnit\Framework\TestCase;

final class Typo3VersionTest extends TestCase
{
    public function testMajorIsTheOneOfTheCore(): void
    {
        $core = (new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion();
        self::assertSame($core, Typo3Version::major());
        self::assertContains($core, [11, 12, 13, 14]);
        self::assertTrue(Typo3Version::atLeast(11));
        self::assertTrue(Typo3Version::atLeast($core));
        self::assertFalse(Typo3Version::atLeast($core + 1));
        self::assertStringStartsWith($core . '.', Typo3Version::full());
    }
}
