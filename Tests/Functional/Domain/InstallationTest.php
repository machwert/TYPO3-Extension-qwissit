<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Domain;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/Scene.php';

/**
 * The record of a site's connection: made once with a salt of its own, settings and kept data written and read
 * back, connected only with both keys – and the pseudonyms that hang on its salt.
 */
final class InstallationTest extends TestCase
{
    private Scene $scene;
    /** @var array<string,int> */
    private array $before = [];

    protected function setUp(): void
    {
        $this->before = Scene::counts();
        $this->scene = new Scene();
    }

    protected function tearDown(): void
    {
        $this->scene->cleanUp();
        self::assertSame($this->before, Scene::counts(), 'rows of the site changed by the test');
    }

    public function testASiteGetsOneRecordWithASaltOfItsOwn(): void
    {
        $first = $this->scene->installation('qwissit-functional-installation');
        self::assertGreaterThan(0, $first->uid());
        self::assertSame('qwissit-functional-installation', $first->siteIdentifier());
        self::assertSame('https://qwissit-functional-installation.invalid/', $first->base());
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $first->salt());
        self::assertFalse($first->isConnected());
        self::assertSame(['', '', 0, 0], [$first->siteKey(), $first->secret(), $first->connectedAt(), $first->lastSync()]);
        // asked again: the same record, the same salt
        $again = Installation::forSite('qwissit-functional-installation', 'https://another-address.invalid/');
        self::assertSame($first->uid(), $again->uid());
        self::assertSame($first->salt(), $again->salt());
        self::assertSame($first->uid(), Installation::byUid($first->uid())->uid());
        self::assertNull(Installation::byUid(2147483000));
        // another site: another salt, so the same person has another pseudonym there
        $other = $this->scene->installation('qwissit-functional-installation-b');
        self::assertNotSame($first->salt(), $other->salt());
        self::assertNotSame((new Client($first))->learnerUser(5), (new Client($other))->learnerUser(5));
        self::assertContains($first->uid(), array_map(static fn(Installation $i): int => $i->uid(), Installation::all()));
        self::assertNotContains($first->uid(), array_map(static fn(Installation $i): int => $i->uid(), Installation::connected()));
    }

    public function testPseudonymsOfUsersGuestsAndEditorsNeverMeet(): void
    {
        $client = new Client($this->scene->installation('qwissit-functional-installation'));
        $names = [$client->learnerUser(7), $client->learnerUser(8), $client->learnerEditor(7), $client->learnerGuest('7'), $client->learnerGuest(str_repeat('ab', 32))];
        self::assertCount(5, array_unique($names));
        foreach ($names as $name) {
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $name);
        }
        self::assertSame($names[0], (new Client(Installation::forSite('qwissit-functional-installation')))->learnerUser(7), 'the same again after reading the record anew');
        // which frontend user a pseudonym is: remembered once for the catch-up of results
        $uid = $client->installation()->uid();
        Results::rememberUser($uid, $names[0], 7);
        Results::rememberUser($uid, $names[0], 99);
        self::assertSame(7, Results::userOf($uid, $names[0]), 'the first entry stays');
        self::assertSame(0, Results::userOf($uid, $names[1]));
        self::assertSame(1, (int)Db::one(Results::LEARNERS, 'SELECT COUNT(*) FROM ' . Results::LEARNERS . ' WHERE installation = ?', [$uid]));
    }

    public function testSettingsAndKeptDataAreReadBack(): void
    {
        $installation = $this->scene->installation('qwissit-functional-installation');
        self::assertNull($installation->setting('background'));
        self::assertSame('fallback', $installation->setting('background', 'fallback'));
        $installation->setSettings(['background' => '#f5f0e8', 'show_fullscreen' => false, 'login_page' => 12]);
        $installation->setSettings(['login_page' => 0, 'note' => 'Größe „ä“ / <b>']);
        $read = Installation::forSite('qwissit-functional-installation');
        self::assertSame('#f5f0e8', $read->setting('background'), 'a later change keeps the other settings');
        self::assertFalse($read->setting('show_fullscreen', true), 'a stored false is not the default');
        self::assertSame(0, $read->setting('login_page', 5));
        self::assertSame('Größe „ä“ / <b>', $read->setting('note'));

        self::assertNull($read->cached('catalog_de'));
        $read->keep('catalog_de', ['subjects' => [['name' => 'Übung']]]);
        $read->keep('licences', [1, 2]);
        $kept = Installation::forSite('qwissit-functional-installation')->cached('catalog_de');
        self::assertSame(['subjects' => [['name' => 'Übung']]], $kept['data']);
        self::assertEqualsWithDelta(time(), $kept['t'], 5);
        $read->forget();
        self::assertNull(Installation::forSite('qwissit-functional-installation')->cached('catalog_de'));
        self::assertNull($read->cached('licences'));
        self::assertSame('#f5f0e8', Installation::forSite('qwissit-functional-installation')->setting('background'), 'forgetting kept data keeps the settings');

        $read->markSync();
        self::assertEqualsWithDelta(time(), Installation::forSite('qwissit-functional-installation')->lastSync(), 5);
    }

    public function testConnectedOnlyWithBothKeysAndAddressesAsReported(): void
    {
        $installation = $this->scene->installation('qwissit-functional-installation');
        $salt = $installation->salt();
        self::assertSame(['url' => 'https://qwissit-functional-installation.invalid/', 'urls' => []], $installation->addresses(), 'before 2.3.0: the base alone');
        $installation->keep('catalog_en', ['x' => 1]);
        $installation->connect('site-key', str_repeat('5e', 32), 'https://example.invalid/');
        $read = Installation::forSite('qwissit-functional-installation');
        self::assertTrue($read->isConnected());
        self::assertSame(['site-key', str_repeat('5e', 32), 'https://example.invalid/'], [$read->siteKey(), $read->secret(), $read->base()]);
        self::assertEqualsWithDelta(time(), $read->connectedAt(), 5);
        self::assertNull($read->cached('catalog_en'), 'a new connection starts without the kept catalogue');
        self::assertContains($read->uid(), array_map(static fn(Installation $i): int => $i->uid(), Installation::connected()));

        $read->setAddresses('https://example.invalid/', ['https://fr.example.invalid', 'https://es.example.invalid']);
        $addresses = Installation::forSite('qwissit-functional-installation')->addresses();
        self::assertSame(['url' => 'https://example.invalid/', 'urls' => ['https://fr.example.invalid', 'https://es.example.invalid']], $addresses);

        $read->disconnect();
        $gone = Installation::forSite('qwissit-functional-installation');
        self::assertFalse($gone->isConnected());
        self::assertSame(0, $gone->connectedAt());
        self::assertSame($salt, $gone->salt(), 'the salt stays: the people keep their pseudonyms when the site connects again');
        // one key alone is no connection
        Db::update('tx_qwissit_installation', ['site_key' => 'site-key'], ['uid' => $gone->uid()]);
        self::assertFalse(Installation::forSite('qwissit-functional-installation')->isConnected());
    }
}
