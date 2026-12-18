<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Http;

use Makewert\Qwissit\Http\Middleware;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\Response;

require_once __DIR__ . '/../Support/Scene.php';

/**
 * The door of the extension's addresses below every language of the site: which requests are its own, that the
 * endpoints answer only JSON calls of this site's own pages, and that nothing of it is kept or indexed. The calls
 * here are refused before anything is read or written.
 */
final class MiddlewareTest extends TestCase
{
    private static bool $hadInstallation = true;

    public static function setUpBeforeClass(): void
    {
        // the middleware looks up the connection of the real site; a site without one gets its record on first use
        self::$hadInstallation = Db::one('tx_qwissit_installation', 'SELECT uid FROM tx_qwissit_installation WHERE site_identifier = ?', [Scene::site()->getIdentifier()]) !== null;
    }

    public static function tearDownAfterClass(): void
    {
        if (!self::$hadInstallation) {
            Db::execute('tx_qwissit_installation', "DELETE FROM tx_qwissit_installation WHERE site_identifier = ? AND site_key = ''", [Scene::site()->getIdentifier()]);
        }
    }

    private static function send(string $method, string $rest, array $o = []): ResponseInterface
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response('php://temp', 202);
            }
        };
        $request = Scene::request($method, Scene::languagePath() . $rest, $o);
        return Scene::asVisitor(static fn(): ResponseInterface => (new Middleware())->process($request, $handler));
    }

    private static function own(): string
    {
        $uri = Scene::request()->getUri();
        return $uri->getScheme() . '://' . $uri->getAuthority();
    }

    private static function assertRefused(int $status, ResponseInterface $response, string $message = ''): void
    {
        self::assertSame($status, $response->getStatusCode(), $message);
        self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'), $message);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'), $message);
        self::assertSame('noindex', $response->getHeaderLine('X-Robots-Tag'), $message);
        self::assertSame('', $response->getHeaderLine('Set-Cookie'), $message);
        $json = json_decode((string)$response->getBody(), true);
        self::assertSame(['code' => 'qwissit', 'data' => ['status' => $status]], ['code' => $json['code'] ?? null, 'data' => $json['data'] ?? null], $message);
    }

    public function testOnlyAddressesOfTheExtensionAreAnswered(): void
    {
        self::assertSame(202, self::send('GET', '')->getStatusCode(), 'a page of the site');
        self::assertSame(202, self::send('GET', 'some/page')->getStatusCode());
        self::assertSame(202, self::send('POST', '_qwissitx/api/pane')->getStatusCode());
        self::assertSame(202, self::send('GET', 'qwissit/api/pane')->getStatusCode());
        // below another path than the base of the language the address is a page like any other
        self::assertSame(202, self::send('GET', 'deep/_qwissit/api/pane')->getStatusCode());
        $other = self::send('GET', '_qwissit/other');
        self::assertSame(404, $other->getStatusCode());
        self::assertSame('Not found', (string)$other->getBody());
        self::assertSame('noindex', $other->getHeaderLine('X-Robots-Tag'));
        self::assertSame(404, self::send('GET', '_qwissit/')->getStatusCode());
    }

    public function testEndpointsAnswerOnlyJsonCallsOfThisSitesOwnPages(): void
    {
        $json = ['Content-Type' => 'application/json'];
        $body = (string)json_encode(['post' => 2147483000, 'uid' => '2147483000']);
        foreach (['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'] as $method) {
            self::assertRefused(404, self::send($method, '_qwissit/api/pane', ['headers' => $json, 'body' => $body]), $method);
        }
        self::assertRefused(404, self::send('POST', '_qwissit/api/everything', ['headers' => $json, 'body' => $body]));
        self::assertRefused(404, self::send('POST', '_qwissit/api/pane/extra', ['headers' => $json, 'body' => $body]));
        self::assertRefused(404, self::send('POST', '_qwissit/api/', ['headers' => $json, 'body' => $body]));

        // a form of another site can send text/plain or a form, never JSON without a preflight
        foreach (['', 'text/plain', 'application/x-www-form-urlencoded', 'multipart/form-data; boundary=x', 'text/json'] as $type) {
            self::assertRefused(403, self::send('POST', '_qwissit/api/pane', ['headers' => ['Content-Type' => $type], 'body' => $body]), 'content type ' . $type);
        }
        // the browser names where the call comes from
        self::assertRefused(403, self::send('POST', '_qwissit/api/pane', ['headers' => $json + ['Origin' => 'https://evil.example'], 'body' => $body]));
        self::assertRefused(403, self::send('POST', '_qwissit/api/pane', ['headers' => $json + ['Origin' => 'null'], 'body' => $body]), 'a sandboxed frame');
        self::assertRefused(403, self::send('POST', '_qwissit/api/pane', ['headers' => $json + ['Origin' => str_replace('https://', 'http://', self::own())], 'body' => $body]), 'the same host without TLS');
        self::assertRefused(403, self::send('POST', '_qwissit/api/pane', ['headers' => $json + ['Origin' => self::own() . '.evil.example'], 'body' => $body]));
        foreach (['cross-site', 'same-site', 'none'] as $site) {
            self::assertRefused(403, self::send('POST', '_qwissit/api/pane', ['headers' => $json + ['Sec-Fetch-Site' => $site], 'body' => $body]), 'Sec-Fetch-Site ' . $site);
        }
        self::assertRefused(403, self::send('POST', '_qwissit/api/pane', ['headers' => $json + ['Origin' => self::own(), 'Sec-Fetch-Site' => 'cross-site'], 'body' => $body]));

        // a call of an own page: read, and the element it names is not there
        $own = $json + ['Origin' => self::own(), 'Sec-Fetch-Site' => 'same-origin'];
        self::assertRefused(404, self::send('POST', '_qwissit/api/pane', ['headers' => $own, 'body' => $body]));
        self::assertRefused(404, self::send('POST', '_qwissit/api/pane', ['headers' => ['Content-Type' => 'application/json; charset=utf-8'], 'body' => $body]), 'a client without Origin (curl) gets the same answer as a browser');
        self::assertRefused(404, self::send('POST', '_qwissit/api/pane', ['headers' => $json + ['Origin' => strtoupper(self::own())], 'body' => $body]), 'the origin in capitals is the same origin');
        foreach (['pane', 'start', 'learning', 'result', 'course', 'overview'] as $route) {
            self::assertRefused(404, self::send('POST', '_qwissit/api/' . $route, ['headers' => $own, 'body' => $body]), $route);
        }

        // what is no JSON object or list, or too long
        foreach (['', 'post=1&uid=2', '{"post":1', '"text"', '5', 'null', 'true'] as $bad) {
            self::assertRefused(400, self::send('POST', '_qwissit/api/pane', ['headers' => $own, 'body' => $bad]), 'body ' . $bad);
        }
        self::assertRefused(400, self::send('POST', '_qwissit/api/pane', ['headers' => $own, 'body' => (string)json_encode(['post' => 1, 'uid' => '2', 'pad' => str_repeat('a', 8192)])]), 'more than 8192 bytes');
        self::assertRefused(400, self::send('POST', '_qwissit/api/pane', ['headers' => $own, 'body' => '{}']), 'no page, no element');
        self::assertRefused(400, self::send('POST', '_qwissit/api/pane', ['headers' => $own, 'body' => '[]']));
    }

    public function testTheProxyBelowTheSameDoor(): void
    {
        foreach ([['GET', '_qwissit/p/lms/v1/catalog'], ['POST', '_qwissit/p/lms/v1/launch'], ['GET', '_qwissit/p/'], ['GET', '_qwissit/p/local/manifest.json'], ['GET', '_qwissit/p/question-images/../x.png'], ['DELETE', '_qwissit/p/widget/v1/qwissit-widget.js']] as [$method, $path]) {
            $response = self::send($method, $path);
            self::assertSame(404, $response->getStatusCode(), $method . ' ' . $path);
            self::assertSame('text/plain; charset=utf-8', $response->getHeaderLine('Content-Type'));
        }
        // a file of the own player needs no connection and no Qwissit
        $file = self::send('GET', '_qwissit/p/local/widget/v1/qwissit-widget.js');
        self::assertSame(200, $file->getStatusCode());
        self::assertSame('text/javascript; charset=utf-8', $file->getHeaderLine('Content-Type'));
        self::assertSame('noindex', $file->getHeaderLine('X-Robots-Tag'));
        // a start token of an own round that does not exist: the hint page, closed off like the player
        $page = self::send('POST', '_qwissit/p/lms/v1/play', ['parsed' => ['token' => 'l1.' . str_repeat('0', 40)]]);
        self::assertSame(404, $page->getStatusCode());
        self::assertStringContainsString('data-error="token"', (string)$page->getBody());
        self::assertStringContainsString('sandbox allow-scripts', $page->getHeaderLine('Content-Security-Policy'));
        self::assertSame('no-store', $page->getHeaderLine('Cache-Control'));
        // a call of a round without a valid session
        $call = self::send('POST', '_qwissit/p/lms/v1/question', ['headers' => ['Content-Type' => 'application/json'], 'body' => '{"session":"l1.1.9999999999.' . str_repeat('a', 40) . '"}']);
        self::assertSame(401, $call->getStatusCode());
        self::assertSame('session_token', json_decode((string)$call->getBody(), true)['error']);
    }
}
