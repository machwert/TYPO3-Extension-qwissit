<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

/**
 * The one place that asks for the version of TYPO3 (11, 12, 13 or 14): every difference between the versions is
 * decided with it, so a fix never has to be made in two copies of the code.
 */
final class Typo3Version
{
    private static ?int $major = null;

    public static function major(): int
    {
        if (self::$major === null) {
            self::$major = (new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion();
        }
        return self::$major;
    }

    public static function atLeast(int $major): bool
    {
        return self::major() >= $major;
    }

    public static function full(): string
    {
        return (new \TYPO3\CMS\Core\Information\Typo3Version())->getVersion();
    }
}
