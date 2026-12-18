<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Api;

use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Service\T;
use Makewert\Qwissit\Tests\Support\Installations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/Installations.php';

/**
 * The client of the Qwissit API, the parts without a call: the signature (the scheme the server checks, the same as
 * the Moodle and WordPress plugins), the address of the server, pseudonyms, and finding sets and courses.
 */
final class ClientTest extends TestCase
{
    private string $server = '';

    protected function setUp(): void
    {
        $this->server = (string)getenv('QWISSIT_SERVER');
        T::setLang('en');
    }

    protected function tearDown(): void
    {
        putenv($this->server === '' ? 'QWISSIT_SERVER' : 'QWISSIT_SERVER=' . $this->server);
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['server']);
    }

    /** The same vector as web/backend/tests/Unit/WordPressPluginTest.php checks against the server. */
    public function testSignatureMatchesTheSchemeOfTheServer(): void
    {
        $client = new Client(Installations::make(['site_key' => 'site-1', 'secret' => str_repeat('5e', 32)]));
        $body = '{"learner":"abc"}';
        $headers = $client->sign('post', '/lms/v1/launch', $body, 1765540800, str_repeat('0f', 16));
        $canonical = "POST\n/lms/v1/launch\n1765540800\n" . hash('sha256', $body) . "\n" . str_repeat('0f', 16);
        self::assertSame([
            'X-Qwissit-Site' => 'site-1',
            'X-Qwissit-Timestamp' => '1765540800',
            'X-Qwissit-Nonce' => str_repeat('0f', 16),
            'X-Qwissit-Signature' => hash_hmac('sha256', $canonical, str_repeat('5e', 32)),
        ], $headers);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $headers['X-Qwissit-Signature']);
    }

    public function testEverySignedPartChangesTheSignature(): void
    {
        $client = new Client(Installations::make());
        $base = $client->sign('GET', '/lms/v1/catalog?lang=de', '', 1765540800, 'n1')['X-Qwissit-Signature'];
        self::assertSame($base, $client->sign('get', '/lms/v1/catalog?lang=de', '', 1765540800, 'n1')['X-Qwissit-Signature'], 'the method counts in capitals');
        self::assertNotSame($base, $client->sign('POST', '/lms/v1/catalog?lang=de', '', 1765540800, 'n1')['X-Qwissit-Signature']);
        self::assertNotSame($base, $client->sign('GET', '/lms/v1/catalog?lang=en', '', 1765540800, 'n1')['X-Qwissit-Signature'], 'the query is signed');
        self::assertNotSame($base, $client->sign('GET', '/lms/v1/catalog?lang=de', ' ', 1765540800, 'n1')['X-Qwissit-Signature']);
        self::assertNotSame($base, $client->sign('GET', '/lms/v1/catalog?lang=de', '', 1765540801, 'n1')['X-Qwissit-Signature']);
        self::assertNotSame($base, $client->sign('GET', '/lms/v1/catalog?lang=de', '', 1765540800, 'n2')['X-Qwissit-Signature']);
        $other = new Client(Installations::make(['secret' => str_repeat('6f', 32)]));
        self::assertNotSame($base, $other->sign('GET', '/lms/v1/catalog?lang=de', '', 1765540800, 'n1')['X-Qwissit-Signature']);
    }

    public function testASignatureWithoutTimeAndNonceTakesNowAndARandomValue(): void
    {
        $client = new Client(Installations::make());
        $a = $client->sign('GET', '/lms/v1/status', '');
        $b = $client->sign('GET', '/lms/v1/status', '');
        self::assertEqualsWithDelta(time(), (int)$a['X-Qwissit-Timestamp'], 2);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/D', $a['X-Qwissit-Nonce']);
        self::assertNotSame($a['X-Qwissit-Nonce'], $b['X-Qwissit-Nonce']);
    }

    public function testASignedCallNeedsAConnection(): void
    {
        $client = new Client(Installations::make(['site_key' => '', 'secret' => '']));
        self::assertFalse($client->isConnected());
        try {
            $client->request('GET', '/lms/v1/status');
            self::fail('no error');
        } catch (ApiError $e) {
            self::assertSame('not_connected', $e->codeName);
            self::assertSame(0, $e->status);
        }
    }

    public static function servers(): array
    {
        return [
            ['https://qwissit.ddev.site', 'https://qwissit.ddev.site'],
            ['https://qwissit.ddev.site/', 'https://qwissit.ddev.site'],
            ['http://localhost:8080/base//', 'http://localhost:8080/base'],
            ['ftp://qwissit.example', Client::DEFAULT_SERVER],
            ['qwissit.example', Client::DEFAULT_SERVER],
            ['https://qwissit.example/a b', Client::DEFAULT_SERVER],
            ["https://qwissit.example\n", Client::DEFAULT_SERVER],
            ['javascript:alert(1)', Client::DEFAULT_SERVER],
        ];
    }

    #[DataProvider('servers')]
    public function testAddressOfTheServerFromTheEnvironment(string $value, string $expected): void
    {
        putenv('QWISSIT_SERVER=' . $value);
        self::assertSame($expected, Client::server());
    }

    public function testAddressOfTheServerFromTheConfigurationOrTheDefault(): void
    {
        putenv('QWISSIT_SERVER');
        self::assertSame(Client::DEFAULT_SERVER, Client::server());
        self::assertSame('https://www.qwissit.com', Client::DEFAULT_SERVER);
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['server'] = 'https://staging.qwissit.example/';
        self::assertSame('https://staging.qwissit.example', Client::server());
        // the environment wins
        putenv('QWISSIT_SERVER=https://qwissit.ddev.site');
        self::assertSame('https://qwissit.ddev.site', Client::server());
    }

    public function testPseudonymsDifferByKindPersonAndSite(): void
    {
        $client = new Client(Installations::make(['salt' => 'salt-a']));
        $user = $client->learnerUser(7);
        self::assertSame(hash_hmac('sha256', 'u:7', 'salt-a'), $user);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $user);
        self::assertSame($user, $client->learnerUser(7), 'the same person keeps the pseudonym');
        self::assertNotSame($user, $client->learnerUser(8));
        self::assertNotSame($user, $client->learnerEditor(7), 'a backend user 7 is not the frontend user 7');
        self::assertNotSame($user, $client->learnerGuest('7'));
        self::assertNotSame($client->learnerEditor(7), $client->learnerGuest('7'));
        $other = new Client(Installations::make(['salt' => 'salt-b']));
        self::assertNotSame($user, $other->learnerUser(7), 'another site, another pseudonym');
    }

    public function testFindSetAndCourse(): void
    {
        $catalog = ['subjects' => [
            ['key' => 'typo3', 'sets' => [['id' => 12, 'name' => 'TCCD', 'courses' => [['id' => 254, 'name' => 'TypoScript'], ['id' => '255', 'name' => 'Fluid']]]]],
            ['sets' => [['id' => '20', 'name' => 'No key']]],
            ['key' => 'empty'],
        ]];
        $set = Client::findSet($catalog, 12);
        self::assertSame('TCCD', $set['name']);
        self::assertSame('typo3', $set['subject']);
        self::assertSame('', Client::findSet($catalog, 20)['subject']);
        self::assertNull(Client::findSet($catalog, 13));
        self::assertNull(Client::findSet([], 12));
        self::assertNull(Client::findSet(['subjects' => []], 12));
        self::assertSame('Fluid', Client::findCourse($set, 255)['name']);
        self::assertNull(Client::findCourse($set, 256));
        self::assertNull(Client::findCourse(null, 254));
        self::assertNull(Client::findCourse(['id' => 20], 254));
    }

    public function testKeptUntilOnlyWhileDisconnectedAndNotPast(): void
    {
        $tomorrow = date('Y-m-d', time() + 86400);
        $yesterday = date('Y-m-d', time() - 86400);
        $settings = static fn(string $day): string => (string)json_encode(['delete_after' => $day]);
        $off = ['site_key' => '', 'secret' => ''];
        self::assertSame($tomorrow, (new Client(Installations::make($off + ['settings' => $settings($tomorrow)])))->keptUntil());
        self::assertSame(date('Y-m-d'), (new Client(Installations::make($off + ['settings' => $settings(date('Y-m-d'))])))->keptUntil(), 'the last day still counts');
        self::assertSame('', (new Client(Installations::make($off + ['settings' => $settings($yesterday)])))->keptUntil());
        self::assertSame('', (new Client(Installations::make($off)))->keptUntil());
        self::assertSame('', (new Client(Installations::make(['settings' => $settings($tomorrow)])))->keptUntil(), 'a connected site keeps nothing "until"');
    }

    public function testASuggestionIsCheckedBeforeItIsSent(): void
    {
        // not connected: a text that passed the checks would fail with "not connected", the checks answer before
        $client = new Client(Installations::make(['site_key' => '', 'secret' => '']));
        self::assertSame('Please describe the set in 3 to 1000 characters.', $client->suggest('ab', '', 'en'));
        self::assertSame('Please describe the set in 3 to 1000 characters.', $client->suggest("  a \r\n ", '', 'en'));
        self::assertSame('Please describe the set in 3 to 1000 characters.', $client->suggest(str_repeat('ä', 1001), '', 'en'));
        self::assertSame('The e-mail address is not valid.', $client->suggest('Biology: genetics', 'not an address', 'en'));
        self::assertStringStartsWith('The suggestion could not be sent:', $client->suggest(str_repeat('ä', 1000), '', 'en'));
    }

    public function testApiErrorKeepsCodeStatusAndMessage(): void
    {
        $e = new ApiError('license_required', 403, 'A licence is needed.');
        self::assertSame('license_required', $e->codeName);
        self::assertSame(403, $e->status);
        self::assertSame('A licence is needed.', $e->getMessage());
        self::assertSame('unreachable', (new ApiError('unreachable'))->getMessage(), 'without a message the code is the message');
    }
}
