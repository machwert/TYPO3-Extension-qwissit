<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Support;

use Makewert\Qwissit\Domain\Installation;

/**
 * An installation for tests that need no database: the row is set as given (the constructor is private, and
 * Installation::forSite() reads and writes the table). Methods that save (setSettings, keep, connect …) must not be
 * called on it.
 */
final class Installations
{
    public static function make(array $row = []): Installation
    {
        $class = new \ReflectionClass(Installation::class);
        $installation = $class->newInstanceWithoutConstructor();
        $property = $class->getProperty('row');
        $property->setAccessible(true);
        $property->setValue($installation, $row + [
            'uid' => 1,
            'site_identifier' => 'unit',
            'base' => 'https://unit.example/',
            'site_key' => 'site-1',
            'secret' => str_repeat('5e', 32),
            'salt' => str_repeat('a1', 32),
            'settings' => '',
            'catalog' => '',
            'addresses' => '',
            'connected_at' => 1765540800,
            'last_sync' => 0,
        ]);
        return $installation;
    }
}
