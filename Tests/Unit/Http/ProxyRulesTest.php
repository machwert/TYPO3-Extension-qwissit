<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Http;

use Makewert\Qwissit\Http\Middleware;
use Makewert\Qwissit\Http\Proxy;
use Makewert\Qwissit\Local\Player;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;

/**
 * The proxy passes only fixed addresses of Qwissit through this site, with headers of its own: the list of paths
 * (as the WordPress plugin and the server test know it), what is kept, and the policy that closes player and
 * learning page off from this site.
 */
final class ProxyRulesTest extends TestCase
{
    public static function allowedPaths(): array
    {
        return [
            ['GET', '/widget/v1/qwissit-widget.js'],
            ['GET', '/widget/v1/qwissit-finale.js'],
            ['HEAD', '/widget/v1/qwissit-widget.js'],
            ['GET', '/widget/v1/font/Figtree-Regular.ttf'],
            ['GET', '/pages-assets/lms-player.css'],
            ['GET', '/pages-assets/lernseite_2.js'],
            ['GET', '/pages-assets/fonts/Figtree-latin.woff2'],
            ['GET', '/question-images/sbf/see/12.svg'],
            ['GET', '/question-images/a_b-1.JPG.jpeg'],
            ['GET', '/audio/lernseite-12-de-0123456789ab-Anna.mp3'],
            ['GET', '/audio/widget-tick.json'],
            ['POST', '/lms/v1/question'],
            ['POST', '/lms/v1/answer'],
            ['POST', '/lms/v1/pause'],
            ['POST', '/lms/v1/report'],
            ['POST', '/lms/v1/learning'],
            ['POST', '/lms/v1/play'],
            ['OPTIONS', '/lms/v1/answer'],
        ];
    }

    #[DataProvider('allowedPaths')]
    public function testPathsThePlayerNeedsPass(string $method, string $path): void
    {
        self::assertTrue(Proxy::allowed($method, $path), $method . ' ' . $path);
    }

    public static function refusedPaths(): array
    {
        return [
            'empty' => ['GET', ''],
            'root' => ['GET', '/'],
            'api of the administration' => ['GET', '/lms/v1/catalog'],
            'licences' => ['GET', '/lms/v1/licenses'],
            'launch (signed calls only from the server)' => ['POST', '/lms/v1/launch'],
            'register' => ['POST', '/lms/v1/register'],
            'results' => ['POST', '/lms/v1/results'],
            'disconnect' => ['POST', '/lms/v1/site/disconnect'],
            'call as GET' => ['GET', '/lms/v1/question'],
            'play as GET' => ['GET', '/lms/v1/play'],
            'file as POST' => ['POST', '/widget/v1/qwissit-widget.js'],
            'preflight of a page' => ['OPTIONS', '/lms/v1/play'],
            'preflight of a file' => ['OPTIONS', '/widget/v1/qwissit-widget.js'],
            'DELETE' => ['DELETE', '/lms/v1/answer'],
            'PUT' => ['PUT', '/lms/v1/answer'],
            'another script' => ['GET', '/widget/v1/other.js'],
            'script below the script' => ['GET', '/widget/v1/qwissit-widget.js/x'],
            'php' => ['GET', '/pages-assets/index.php'],
            'html' => ['GET', '/pages-assets/page.html'],
            'folder below pages-assets' => ['GET', '/pages-assets/sub/file.css'],
            'traversal' => ['GET', '/question-images/../backend/config.php.png'],
            'traversal encoded later' => ['GET', '/question-images/..%2Fx.png'],
            'double slash' => ['GET', '/question-images//x.png'],
            'no extension' => ['GET', '/question-images/x'],
            'svg with query in the path' => ['GET', '/question-images/x.svg?y'],
            'audio in a folder' => ['GET', '/audio/x/y.mp3'],
            'audio wav' => ['GET', '/audio/x.wav'],
            'line end after the name' => ['GET', "/widget/v1/qwissit-widget.js\n"],
            'app' => ['GET', '/app/index.html'],
            'backend' => ['GET', '/backend/graphql.php'],
            'admin' => ['GET', '/online/admin/'],
            'local file that is not of the player' => ['GET', '/local/widget/v1/other.js'],
            'local traversal' => ['GET', '/local/widget/v1/../../../ext_emconf.php'],
            'local file as POST' => ['POST', '/local/widget/v1/qwissit-widget.js'],
            'local manifest' => ['GET', '/local/manifest.json'],
        ];
    }

    #[DataProvider('refusedPaths')]
    public function testEverythingElseIsRefused(string $method, string $path): void
    {
        self::assertFalse(Proxy::allowed($method, $path), $method . ' ' . $path);
    }

    public function testPathsBelowLocalThatNameNoFileOfThePlayerAreRefusedWithoutLookingAtFiles(): void
    {
        self::assertSame('', Player::file('/local/widget/v1/font/Other.ttf'));
        self::assertSame('', Player::file('/local/pages-assets/other.css'));
        self::assertSame('', Player::file('/local/audio/../manifest.json'));
        self::assertSame('', Player::file('/widget/v1/qwissit-widget.js'), 'only below /local/');
        self::assertSame('', Player::file("/local/widget/v1/qwissit-widget.js\n"));
    }

    public function testWhatIsKeptOnThisSite(): void
    {
        self::assertTrue(Proxy::keeps('/widget/v1/qwissit-widget.js', 'abc'), 'a file with a version in its address');
        self::assertFalse(Proxy::keeps('/widget/v1/qwissit-widget.js', ''), 'without a version it may change any time');
        self::assertTrue(Proxy::keeps('/pages-assets/lms-player.css', '9'));
        self::assertTrue(Proxy::keeps('/question-images/x.svg', '9'));
        self::assertTrue(Proxy::keeps('/widget/v1/font/Figtree-Regular.ttf', ''), 'fonts are kept for a day without a version');
        self::assertTrue(Proxy::keeps('/pages-assets/fonts/x.woff2', ''));
        self::assertFalse(Proxy::keeps('/audio/x.mp3', '9'), 'audio has its own folder');
        self::assertFalse(Proxy::keeps('/lms/v1/play', '9'));
    }

    public function testTheFolderOfTheAudioStaysBounded(): void
    {
        $dir = sys_get_temp_dir() . '/qwissit-audio-test-' . bin2hex(random_bytes(6));
        mkdir($dir);
        try {
            foreach (['old' => 300, 'mid' => 200, 'new' => 100] as $name => $age) {
                file_put_contents($dir . '/' . $name, str_repeat('x', 1000));
                touch($dir . '/' . $name, time() - $age);
            }
            file_put_contents($dir . '/loading.part', str_repeat('x', 5000));
            self::assertSame(0, Proxy::audioRoom(3000, $dir), 'within the limit nothing goes; a file being fetched does not count');
            self::assertSame(2, Proxy::audioRoom(1500, $dir));
            self::assertSame(['loading.part', 'new'], array_map('basename', glob($dir . '/*') ?: []), 'the files fetched longest ago went');
            self::assertSame(1, Proxy::audioRoom(0, $dir));
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
    }

    public function testOwnHeadersOfEveryAnswer(): void
    {
        $headers = Proxy::ownHeaders('/widget/v1/qwissit-widget.js');
        self::assertSame(['Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex', 'Content-Security-Policy' => Proxy::FILE_CSP], $headers);
        // a page of the player or the learning page gets its policy in headersFor()
        self::assertArrayNotHasKey('Content-Security-Policy', Proxy::ownHeaders('/lms/v1/play'));
        // a picture opened on its own runs no script (SVG)
        $image = Proxy::ownHeaders('/question-images/x.svg');
        self::assertSame("default-src 'none'; style-src 'unsafe-inline'; sandbox", $image['Content-Security-Policy']);
    }

    public function testOnlyKnownHeadersOfQwissitArePassedOn(): void
    {
        self::assertNotContains('set-cookie', Proxy::HEADERS);
        self::assertNotContains('location', Proxy::HEADERS);
        self::assertNotContains('access-control-allow-origin', Proxy::HEADERS);
        self::assertContains('content-type', Proxy::HEADERS);
        self::assertContains('content-security-policy', Proxy::HEADERS);
    }

    public function testPlayerAndLearningPageAreAlwaysSandboxed(): void
    {
        self::assertTrue(Proxy::isFramePage('/lms/v1/play'));
        self::assertTrue(Proxy::isFramePage('/lms/v1/learning'));
        self::assertFalse(Proxy::isFramePage('/lms/v1/question'));
        self::assertFalse(Proxy::isFramePage('/widget/v1/qwissit-widget.js'));

        // Qwissit sent no policy: the page gets the sandbox alone
        $none = Proxy::headersFor('/lms/v1/play', ['Content-Type' => 'text/html']);
        self::assertSame('sandbox allow-scripts', $none['Content-Security-Policy']);
        self::assertSame('text/html', $none['Content-Type']);
        // a policy without sandbox gets it
        $added = Proxy::headersFor('/lms/v1/learning', ['content-security-policy' => "default-src 'none'; script-src 'self';"]);
        self::assertSame("default-src 'none'; script-src 'self'; sandbox allow-scripts", $added['Content-Security-Policy']);
        self::assertArrayNotHasKey('content-security-policy', $added, 'one policy header, not two');
        // a policy with sandbox stays as it is
        $kept = Proxy::headersFor('/lms/v1/play', ['Content-Security-Policy' => "default-src 'none'; sandbox allow-scripts"]);
        self::assertSame("default-src 'none'; sandbox allow-scripts", $kept['Content-Security-Policy']);
        $first = Proxy::headersFor('/lms/v1/play', ['Content-Security-Policy' => 'SANDBOX; default-src *']);
        self::assertSame('SANDBOX; default-src *', $first['Content-Security-Policy']);
        // a word that only contains "sandbox" is no sandbox
        $word = Proxy::headersFor('/lms/v1/play', ['Content-Security-Policy' => 'report-uri /sandboxed']);
        self::assertSame('report-uri /sandboxed; sandbox allow-scripts', $word['Content-Security-Policy']);
        // never "allow-same-origin": the page must not reach this site
        self::assertStringNotContainsString('allow-same-origin', $none['Content-Security-Policy']);
    }

    public function testFilesAndCallsGetTypeAndPolicyOfThisSite(): void
    {
        // whatever Qwissit answers: a call is JSON, a file what its ending says, and opened on its own it runs nothing
        $call = Proxy::headersFor('/lms/v1/question', ['content-type' => 'text/html', 'Content-Security-Policy' => 'default-src *']);
        self::assertSame(Proxy::FILE_CSP, $call['Content-Security-Policy']);
        self::assertSame('application/json; charset=utf-8', $call['Content-Type']);
        self::assertArrayNotHasKey('content-type', $call, 'one type header, not two');
        self::assertSame('noindex', $call['X-Robots-Tag']);
        $script = Proxy::headersFor('/widget/v1/qwissit-widget.js', ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => 'default-src *', 'ETag' => '"x"']);
        self::assertSame(Proxy::FILE_CSP, $script['Content-Security-Policy']);
        self::assertSame('text/javascript; charset=utf-8', $script['Content-Type']);
        self::assertSame('"x"', $script['ETag']);
        self::assertSame('text/css; charset=utf-8', Proxy::headersFor('/pages-assets/learn.css', ['Content-Type' => 'text/html'])['Content-Type']);
        self::assertSame('font/woff2', Proxy::headersFor('/pages-assets/fonts/x.woff2', [])['Content-Type']);
        self::assertSame('image/svg+xml', Proxy::headersFor('/question-images/x.svg', ['Content-Type' => 'text/html'])['Content-Type']);
        self::assertSame('', Proxy::typeOf('/lms/v1/play'));
        self::assertSame('', Proxy::typeOf('/lms/v1/learning'));
        foreach (Proxy::GET as $pattern) {
            preg_match_all('/\\\.\(?([a-z0-9?|]+)\)?\$/', $pattern, $m);
            foreach (explode('|', str_replace('jpe?g', 'jpg|jpeg', $m[1][0] ?? '')) as $ending) {
                self::assertArrayHasKey($ending, Proxy::TYPES, 'every ending the proxy passes has its type');
            }
        }
        // the policy of this site for pictures wins over one of Qwissit
        $image = Proxy::headersFor('/question-images/x.svg', ['Content-Security-Policy' => 'default-src *']);
        self::assertSame(Proxy::IMAGE_CSP, $image['Content-Security-Policy']);
    }

    public function testPlainAnswer(): void
    {
        $response = Proxy::plain(404, 'Not found');
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('text/plain; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('noindex', $response->getHeaderLine('X-Robots-Tag'));
        self::assertSame('Not found', (string)$response->getBody());
    }

    public function testCallsKeepOnlyTheirFields(): void
    {
        // every path: the session and nothing that is not its own
        $all = ['session' => 'tok.en', 'question' => 5, 'answers' => [1], 'paused' => true, 'mosaic' => 1, 'reason' => 'typo', 'message' => 'x', 'base' => 'https://evil.example', 'locale' => 3];
        self::assertSame(['session', 'mosaic'], array_keys(Proxy::cleanCall('/lms/v1/question', $all)));
        self::assertSame(['session', 'question', 'answers'], array_keys(Proxy::cleanCall('/lms/v1/answer', $all)));
        self::assertSame(['session', 'paused'], array_keys(Proxy::cleanCall('/lms/v1/pause', $all)));
        self::assertSame(['session', 'question', 'reason', 'message'], array_keys(Proxy::cleanCall('/lms/v1/report', $all)));
        self::assertSame(['session'], array_keys(Proxy::cleanCall('/lms/v1/unknown', $all)));
    }

    public function testNumbersOfAnswersArePositiveIntegersOnly(): void
    {
        $call = Proxy::cleanCall('/lms/v1/answer', ['session' => 's', 'question' => '17', 'answers' => [2, '3', 0, -1, 1.5, '4a', null, [5], true, 4294967296, 6]]);
        self::assertSame(17, $call['question']);
        self::assertSame([2, 3, 6], $call['answers']);
        self::assertSame(0, Proxy::cleanCall('/lms/v1/answer', ['session' => 's', 'question' => '1e3', 'answers' => 'x'])['question']);
        self::assertSame([], Proxy::cleanCall('/lms/v1/answer', ['session' => 's', 'question' => 1, 'answers' => 'x'])['answers']);
        self::assertCount(20, Proxy::cleanCall('/lms/v1/answer', ['session' => 's', 'question' => 1, 'answers' => range(1, 50)])['answers']);
        self::assertSame('', Proxy::cleanCall('/lms/v1/answer', ['session' => ['a'], 'question' => 1])['session']);
        self::assertSame('', Proxy::cleanCall('/lms/v1/answer', ['session' => "tok\n", 'question' => 1])['session']);
        self::assertSame('', Proxy::cleanCall('/lms/v1/answer', ['session' => str_repeat('a', 4001)])['session']);
        self::assertSame(str_repeat('a', 4000), Proxy::cleanCall('/lms/v1/answer', ['session' => str_repeat('a', 4000)])['session']);
    }

    public function testMessageOfAReportIsPlainText(): void
    {
        $call = Proxy::cleanCall('/lms/v1/report', ['session' => 's', 'question' => 3, 'reason' => 'hack', 'message' => "  <b>Wrong</b>\r\n<script>x()</script>answer\x00\x07 here  "]);
        self::assertSame('', $call['reason']);
        self::assertSame("Wrong\nx()answer here", $call['message']);
        $long = Proxy::cleanCall('/lms/v1/report', ['session' => 's', 'question' => 3, 'reason' => 'other', 'message' => str_repeat('ä', 1500)]);
        self::assertSame('other', $long['reason']);
        self::assertSame(1000, mb_strlen($long['message']));
        self::assertSame('', Proxy::cleanCall('/lms/v1/report', ['session' => 's', 'message' => ['x']])['message']);
    }

    public function testRequestsThatAreNotOfTheExtensionGoOn(): void
    {
        $handler = new class implements RequestHandlerInterface {
            public int $calls = 0;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->calls++;
                return new Response('php://temp', 202);
            }
        };
        $middleware = new Middleware();
        self::assertSame(202, $middleware->process(new ServerRequest('https://unit.example/some/page', 'GET'), $handler)->getStatusCode());
        self::assertSame(202, $middleware->process(new ServerRequest('https://unit.example/_qwissitx/api/pane', 'POST'), $handler)->getStatusCode());
        // an address of the extension without a site (no site matched the request) is no business of the extension
        self::assertSame(202, $middleware->process(new ServerRequest('https://unit.example/_qwissit/api/pane', 'POST'), $handler)->getStatusCode());
        self::assertSame(3, $handler->calls);
        self::assertSame(['pane', 'start', 'learning', 'result', 'course', 'overview'], Middleware::ROUTES);
    }
}
