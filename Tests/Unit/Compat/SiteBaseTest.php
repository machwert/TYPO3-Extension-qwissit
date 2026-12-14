<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Compat;

use Makewert\Qwissit\Compat\SiteBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;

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
}
