<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Compat;

use Makewert\Qwissit\Compat\CacheControl;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\ServerRequest;

final class CacheControlTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TSFE']);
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
        $tsfe = new class () {
            public bool $called = false;
            public function set_no_cache(string $reason = ''): void
            {
                $this->called = true;
            }
        };
        $GLOBALS['TSFE'] = $tsfe;
        CacheControl::disable((new ServerRequest('https://a.example/'))->withAttribute('frontend.cache.instruction', $instruction), 'editor');
        self::assertSame(['editor'], $instruction->reasons);
        self::assertFalse($tsfe->called, 'only one way may be used');
    }

    public function testTsfeBeforeV13(): void
    {
        $tsfe = new class () {
            public string $reason = '';
            public function set_no_cache(string $reason = ''): void
            {
                $this->reason = $reason;
            }
        };
        $GLOBALS['TSFE'] = $tsfe;
        CacheControl::disable(new ServerRequest('https://a.example/'), 'editor');
        self::assertSame('editor', $tsfe->reason);
    }

    public function testNothingToDoWithoutRequestAndTsfe(): void
    {
        CacheControl::disable(null, 'editor');
        self::assertArrayNotHasKey('TSFE', $GLOBALS);
    }
}
