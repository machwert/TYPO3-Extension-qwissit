<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Api;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Privacy;
use PHPUnit\Framework\TestCase;

/**
 * Disconnect with 30 days kept (OpenSpec keep-data-after-disconnect) against the local Qwissit: the day comes back
 * and is remembered, deletions of persons wait meanwhile and go out right after connecting again; "delete now"
 * leaves nothing to send. Works on an installation of its own (site identifier below, same address as the test
 * site): the rounds and licences of the real test site stay untouched. Afterwards it is disconnected at Qwissit and
 * its row here is gone. Registering is limited to 5 an hour per IP at Qwissit; one run registers 3 times.
 */
final class DisconnectTest extends TestCase
{
    private const SITE = 'qwissit-functional-disconnect';
    /** A frontend user id no test system has: forgetting it removes nothing here */
    private const NOBODY = 987654321;

    private ?Installation $installation = null;
    private string $base = '';

    protected function setUp(): void
    {
        $real = Installation::connected()[0] ?? null;
        if ($real === null) {
            self::markTestSkipped('needs a connected site (its address is used)');
        }
        $this->base = $real->base();
        $this->installation = Installation::forSite(self::SITE, $this->base);
        (new Client($this->installation))->register($this->base);
    }

    protected function tearDown(): void
    {
        if ($this->installation !== null) {
            $installation = Installation::byUid($this->installation->uid());
            if ($installation !== null && $installation->isConnected()) {
                (new Client($installation))->disconnect(false);
            }
            Db::delete('tx_qwissit_installation', ['uid' => $this->installation->uid()]);
        }
    }

    /** Privacy works on its own copies of the installation: read the row again */
    private function fresh(): Installation
    {
        return $this->installation = Installation::byUid($this->installation->uid());
    }

    public function testKeepRemembersTheDayAndSendsWaitingDeletionsAfterConnecting(): void
    {
        $client = new Client($this->installation);
        $done = $client->disconnect(true);

        self::assertSame(date('Y-m-d', strtotime('+30 days')), $done['delete_after']);
        self::assertFalse($this->installation->isConnected());
        self::assertSame($done['delete_after'], $client->keptUntil());
        self::assertNotSame('', (string)$this->installation->setting('transfer', ''));

        // a person deleted while disconnected waits: Qwissit still has the data
        Privacy::forgetUser(self::NOBODY);
        $learner = $client->learnerUser(self::NOBODY);
        $client = new Client($this->fresh());
        self::assertArrayHasKey($learner, (array)$this->installation->setting('delete_queue', []));

        $client->register($this->base);
        self::assertTrue($this->installation->isConnected());
        self::assertSame('', $client->keptUntil());
        self::assertSame('', (string)$this->installation->setting('transfer', ''));
        self::assertSame([], (array)$this->installation->setting('delete_queue', []), 'sent right after connecting');
    }

    public function testDeleteNowLeavesNothingToSend(): void
    {
        $client = new Client($this->installation);
        $this->installation->setSettings(['delete_queue' => [str_repeat('c', 64) => time()]]);
        $done = $client->disconnect(false);

        self::assertSame('', $done['delete_after']);
        self::assertSame('', $client->keptUntil());
        self::assertSame([], (array)$this->installation->setting('delete_queue', []), 'everything is gone at Qwissit');

        Privacy::forgetUser(self::NOBODY);
        self::assertSame([], (array)$this->fresh()->setting('delete_queue', []), 'nothing left at Qwissit to delete');
    }
}
