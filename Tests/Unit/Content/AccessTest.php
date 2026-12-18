<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Content;

use Makewert\Qwissit\Content\Access;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** fe_group of a record against the groups of a person, as TYPO3 counts them (-1 hide at login, -2 any login). */
final class AccessTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'no restriction, guest' => ['', [0, -1], true],
            'zero, guest' => ['0', [0, -1], true],
            'spaces only' => ['  ', [0, -1], true],
            'any login, guest' => ['-2', [0, -1], false],
            'any login, user' => ['-2', [0, -2, 3], true],
            'hide at login, guest' => ['-1', [0, -1], true],
            'hide at login, user' => ['-1', [0, -2, 3], false],
            'group, member' => ['3', [0, -2, 3], true],
            'group, other member' => ['3', [0, -2, 4], false],
            'group, guest' => ['3', [0, -1], false],
            'one of two groups' => ['3,7', [0, -2, 7], true],
            'spaces in the list' => [' 3 , 7 ', [0, -2, 7], true],
            'group 13 is not group 3' => ['13', [0, -2, 3], false],
            'group or hide at login, guest' => ['-1,3', [0, -1], true],
            'no groups at all' => ['3', [], false],
            'not a number' => ['abc', [1], false],
        ];
    }

    #[DataProvider('cases')]
    public function testGroupsMatch(string $list, array $groups, bool $expected): void
    {
        self::assertSame($expected, Access::groupsMatch($list, $groups));
    }
}
