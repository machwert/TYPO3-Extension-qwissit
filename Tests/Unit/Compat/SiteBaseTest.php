<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Compat;

use Makewert\Qwissit\Compat\SiteBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\Site;

final class SiteBaseTest extends TestCase
{
    private static function request(string $host): ServerRequest
    {
        $server = ['HTTP_HOST' => $host, 'HTTPS' => 'on', 'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/var/www/html/public/index.php'];
        return (new ServerRequest('https://' . $host . '/', 'GET'))
            ->withAttribute('normalizedParams', new NormalizedParams($server, [], '/var/www/html/public/index.php', '/var/www/html/public'));
    }

    public static function bases(): array
    {
        return [
            'full base stays' => ['https://a.example/', 'https://a.example/'],
            'full base with language' => ['https://a.example/fr/', 'https://a.example/fr/'],
            'no scheme gets https' => ['//a.example/en/', 'https://a.example/en/'],
            'slash gets host of request' => ['/', 'https://schule.example/'],
            'sub path gets host of request' => ['/schule/en/', 'https://schule.example/schule/en/'],
        ];
    }

    #[DataProvider('bases')]
    public function testAbsolute(string $base, string $expected): void
    {
        self::assertSame($expected, SiteBase::absolute(new Uri($base), self::request('schule.example')));
    }

    public function testHostOfBaseWinsOverRequest(): void
    {
        self::assertSame('https://a.example/', SiteBase::absolute(new Uri('https://a.example/'), self::request('other.example')));
    }

    public function testRequestWithoutHostKeepsTheBaseRelative(): void
    {
        $request = (new ServerRequest('/', 'GET'))->withAttribute('normalizedParams', new NormalizedParams([], [], '', ''));
        self::assertSame('/schule/', SiteBase::absolute(new Uri('/schule/'), $request));
    }

    /** Site with English at the root, German under its own domain, French under a path, Italian on a port (site-addresses) */
    public function testAddressesOfLanguagesWithHostsOfTheirOwn(): void
    {
        $site = new Site('main', 1, [
            'base' => 'https://example.com/',
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/', 'enabled' => true],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => 'https://example.de/', 'enabled' => true],
                ['languageId' => 2, 'title' => 'Français', 'locale' => 'fr_FR.UTF-8', 'base' => '/fr/', 'enabled' => true],
                ['languageId' => 3, 'title' => 'Italiano', 'locale' => 'it_IT.UTF-8', 'base' => 'https://Example.it:8443/it/', 'enabled' => false],
            ],
        ]);
        self::assertSame(['url' => 'https://example.com/', 'urls' => ['https://example.de', 'https://example.it:8443']],
            SiteBase::addresses($site, self::request('example.com')));
        // paths of the same host only: nothing more than the main address
        $plain = new Site('plain', 1, ['base' => '/schule/', 'languages' => [
            ['languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/schule/', 'enabled' => true],
            ['languageId' => 1, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/schule/en/', 'enabled' => true],
        ]]);
        self::assertSame(['url' => 'https://schule.example/schule/', 'urls' => []], SiteBase::addresses($plain, self::request('schule.example')));
    }

    public function testSameAddresses(): void
    {
        self::assertTrue(SiteBase::sameAddresses(['url' => 'https://a.example/', 'urls' => ['https://b.example', 'https://c.example']],
            ['url' => 'https://A.example', 'urls' => ['https://c.example/', 'https://b.example']]));
        self::assertFalse(SiteBase::sameAddresses(['url' => 'https://a.example/', 'urls' => []], ['url' => 'https://a.example/', 'urls' => ['https://b.example']]));
        self::assertFalse(SiteBase::sameAddresses(['url' => 'https://a.example/', 'urls' => []], ['url' => 'https://new.example/', 'urls' => []]));
        self::assertSame('http://a.example:8080', SiteBase::origin('HTTP://A.example:8080/x/'));
        self::assertSame('', SiteBase::origin('/relative/'));
    }
}
