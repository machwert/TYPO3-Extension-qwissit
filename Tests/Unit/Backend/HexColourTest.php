<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Backend;

use Makewert\Qwissit\Backend\ModuleController;
use PHPUnit\Framework\TestCase;

/** Settings › Display: the colour of your own typed as hex value. */
final class HexColourTest extends TestCase
{
    public function testHexValues(): void
    {
        self::assertSame('#c0ffee', ModuleController::hex('#C0FFEE'));
        self::assertSame('#c0ffee', ModuleController::hex(' c0ffee '));
        self::assertSame('#33aa77', ModuleController::hex('#3a7'));
        self::assertSame('', ModuleController::hex('#12345'));
        self::assertSame('', ModuleController::hex('red'));
        self::assertSame('', ModuleController::hex('#f5f0e8"><script>'));
    }
}
