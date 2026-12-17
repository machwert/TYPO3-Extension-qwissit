<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Api;

use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Service\Db;
use PHPUnit\Framework\TestCase;

/**
 * A renamed site identifier (OpenSpec site-addresses): the site takes over its orphaned connection – the one whose
 * identifier is no site any more and whose address is that of the site. Works on throwaway rows with made-up keys
 * and addresses (no call to Qwissit); every row it wrote is removed by uid afterwards.
 */
final class OrphanTest extends TestCase
{
    private const BASE = 'https://orphan-test.invalid/';

    /** @var list<int> uids of tx_qwissit_installation written here */
    private array $rows = [];

    protected function tearDown(): void
    {
        foreach ($this->rows as $uid) {
            if ($uid > 0) {
                Db::delete('tx_qwissit_learner', ['installation' => $uid]);
                Db::delete('tx_qwissit_installation', ['uid' => $uid]);
            }
        }
        foreach (['qwissit-functional-renamed', 'qwissit-functional-two'] as $identifier) {
            Db::delete('tx_qwissit_installation', ['site_identifier' => $identifier]);
        }
    }

    /** A connected row of a site that does not exist (any more) */
    private function orphan(string $identifier, string $base = self::BASE, array $urls = []): int
    {
        $uid = Db::insert('tx_qwissit_installation', [
            'site_identifier' => $identifier, 'base' => $base, 'site_key' => 'ORPHANTEST' . bin2hex(random_bytes(6)),
            'secret' => str_repeat('a', 64), 'salt' => bin2hex(random_bytes(32)), 'connected_at' => time() - 86400, 'crdate' => time(),
            'addresses' => json_encode(['url' => rtrim($base, '/'), 'urls' => $urls]),
        ]);
        $this->rows[] = $uid;
        return $uid;
    }

    private function remember(Installation $installation): Installation
    {
        $this->rows[] = $installation->uid();
        return $installation;
    }

    public function testRenamedIdentifierKeepsTheConnection(): void
    {
        $uid = $this->orphan('qwissit-functional-old');
        $salt = Installation::byUid($uid)->salt();
        $site = $this->remember(Installation::forSite('qwissit-functional-renamed', self::BASE));
        self::assertSame($uid, $site->uid(), 'same row');
        self::assertSame($salt, $site->salt(), 'same salt: same pseudonyms');
        self::assertTrue($site->isConnected());
        self::assertSame('qwissit-functional-renamed', $site->siteIdentifier());
        self::assertNull(Db::row('tx_qwissit_installation', 'SELECT uid FROM tx_qwissit_installation WHERE site_identifier = ?', ['qwissit-functional-old']));
    }

    public function testLanguageDomainOfTheOrphanCounts(): void
    {
        $uid = $this->orphan('qwissit-functional-old', 'https://orphan-main.invalid/', ['https://orphan-test.invalid']);
        self::assertSame($uid, $this->remember(Installation::forSite('qwissit-functional-renamed', self::BASE))->uid());
    }

    public function testTwoOrphansAreOfferedNotTaken(): void
    {
        $first = $this->orphan('qwissit-functional-old-1');
        $second = $this->orphan('qwissit-functional-old-2');
        $site = $this->remember(Installation::forSite('qwissit-functional-two', self::BASE));
        self::assertNotContains($site->uid(), [$first, $second], 'a new row');
        self::assertFalse($site->isConnected());
        $orphans = array_map(static fn(Installation $i) => $i->uid(), Installation::orphans(self::BASE));
        self::assertSame([$first, $second], $orphans);

        // what the new row collected meanwhile goes along with the chosen connection
        Db::insert('tx_qwissit_learner', ['installation' => $site->uid(), 'learner' => str_repeat('c', 64), 'crdate' => time()]);
        $adopted = $site->adopt(Installation::byUid($second));
        self::assertSame($second, $adopted->uid());
        self::assertSame('qwissit-functional-two', $adopted->siteIdentifier());
        self::assertNull(Installation::byUid($site->uid()), 'the empty row is gone');
        self::assertSame(1, (int)Db::one('tx_qwissit_learner', 'SELECT COUNT(*) FROM tx_qwissit_learner WHERE installation = ?', [$second]));
        self::assertSame('qwissit-functional-old-1', Installation::byUid($first)->siteIdentifier(), 'the other one stays');
    }

    public function testExistingSiteIsNeverAnOrphan(): void
    {
        $this->orphan('qwissit-functional-live');
        self::assertSame([], Installation::orphans(self::BASE, ['qwissit-functional-live']));
        self::assertCount(1, Installation::orphans(self::BASE, ['other']));
        // not connected rows are no candidates either
        $uid = $this->orphan('qwissit-functional-gone');
        Db::update('tx_qwissit_installation', ['site_key' => '', 'secret' => ''], ['uid' => $uid]);
        self::assertCount(1, Installation::orphans(self::BASE, ['other']), 'only the connected one');
    }
}
