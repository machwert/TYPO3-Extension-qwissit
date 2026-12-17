<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Backend;

use Makewert\Qwissit\Backend\QwissitSets;
use PHPUnit\Framework\TestCase;

/** Area "Sets": state of a set of Qwissit from the fields of the catalogue, and the ends of the licences. */
final class QwissitSetsTest extends TestCase
{
    public function testStateFromCatalogueFields(): void
    {
        self::assertSame('free', QwissitSets::state(['free' => true, 'usable' => true, 'trial' => false]));
        self::assertSame('licensed', QwissitSets::state(['usable' => true, 'trial' => true]));
        self::assertSame('trial', QwissitSets::state(['usable' => false, 'trial' => true]));
        self::assertSame('expired', QwissitSets::state(['usable' => false, 'trial' => false, 'reason' => 'license_expired']));
        self::assertSame('locked', QwissitSets::state(['usable' => false, 'trial' => false, 'reason' => 'license_required']));
        self::assertSame('locked', QwissitSets::state([]));
    }

    public function testRowCountsLevelsAndLanguages(): void
    {
        $row = QwissitSets::row([
            'id' => '12', 'name' => 'TCCD', 'color' => '#F49700', 'usable' => false, 'trial' => true, 'languages' => ['en', 'de_DE'],
            'courses' => [['levels' => ['easy' => 3, 'medium' => 2]], ['levels' => ['easy' => 1, 'hard' => 4, 'extra' => 2]]],
        ]);
        self::assertSame(12, $row['id']);
        self::assertSame('trial', $row['state']);
        self::assertSame(2, $row['courses']);
        self::assertSame(['easy' => 4, 'medium' => 2, 'hard' => 4, 'extra' => 2], $row['levels']);
        self::assertSame(12, $row['questions']);
        self::assertSame(['en', 'de'], $row['languages']);
    }

    public function testLicenceMapKeepsLatestRunningEnd(): void
    {
        $map = QwissitSets::licenceMap([
            ['set' => 12, 'status' => 'active', 'valid_until' => '2027-01-17T00:00:00Z', 'can_renew' => false],
            ['set' => 12, 'status' => 'active', 'valid_until' => '2027-03-01T00:00:00Z', 'can_renew' => true],
            ['set' => 7, 'status' => 'ended', 'valid_until' => '2026-01-01T00:00:00Z'],
            ['set' => 9, 'status' => 'expired', 'valid_until' => '2026-11-30T00:00:00Z', 'can_renew' => true],
        ]);
        self::assertSame(['until' => '2027-03-01', 'renew' => true], $map[12]);
        self::assertArrayNotHasKey(7, $map);
        self::assertSame('2026-11-30', $map[9]['until']);
    }
}
