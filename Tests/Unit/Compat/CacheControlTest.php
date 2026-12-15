<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Compat;

use Makewert\Qwissit\Compat\CacheControl;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\ServerRequest;

final class CacheControlTest extends TestCase
{
    private static function tsfe(): object
    {
        return new class () {
            public array $reasons = [];
            public function set_no_cache(string $reason = ''): void
            {
                $this->reasons[] = $reason;
            }
        };
    }

    public function testInstructionOfRequestIsUsedFromV13(): void
    {
        $instruction = new class () {
            public array $reasons = [];
            public function disableCache(string $reason): void
            {
                $this->reasons[] = $reason;
            }
        };
        $tsfe = self::tsfe();
        $request = (new ServerRequest('https://a.example/'))
            ->withAttribute('frontend.cache.instruction', $instruction)
            ->withAttribute('frontend.controller', $tsfe);
        CacheControl::disable($request, 'editor');
        self::assertSame(['editor'], $instruction->reasons);
        self::assertSame([], $tsfe->reasons, 'only one way may be used');
    }

    public function testFrontendControllerOfRequestBeforeV13(): void
    {
        $tsfe = self::tsfe();
        CacheControl::disable((new ServerRequest('https://a.example/'))->withAttribute('frontend.controller', $tsfe), 'editor');
        self::assertSame(['editor'], $tsfe->reasons);
    }

    public function testNothingToDoWithoutRequest(): void
    {
        CacheControl::disable(null, 'editor');
        CacheControl::disable(new ServerRequest('https://a.example/'), 'editor');
        self::assertTrue(true);
    }
}
