<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Frontend;

use Makewert\Qwissit\Frontend\Mosaic;
use Makewert\Qwissit\Frontend\Renderer;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The colours of the extension configuration (accent, main, tiles). The configuration is read once per process, so
 * every test runs in a process of its own.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ColoursTest extends TestCase
{
    private static function configure(array $conf): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit'] = $conf;
    }

    public function testNothingChosenGivesNoCssAndTheColourOfTheSet(): void
    {
        self::configure(['accentColor' => '#e8b04b', 'mainColor' => '', 'tileColor' => '']);
        self::assertSame('', Renderer::chosenColor('accentColor'), 'the default accent is "nothing chosen"');
        self::assertSame('', Renderer::chosenColor('mainColor'));
        self::assertSame('', Renderer::colorCss());
        self::assertSame('#F49700', Mosaic::color(['color' => '#F49700']));
    }

    public function testWithoutAnyConfigurationNothingIsChosen(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']);
        self::assertSame('', Renderer::chosenColor('accentColor'));
        self::assertSame('', Renderer::colorCss());
        self::assertSame(Mosaic::DEFAULT_COLOR, Mosaic::color([]));
    }

    public function testTheFormerMainColourCountsAsNotChosen(): void
    {
        self::configure(['mainColor' => '#2A3352']);
        self::assertSame('', Renderer::chosenColor('mainColor'));
        self::assertSame('', Renderer::colorCss());
    }

    public function testChosenColoursBecomeCssWithAReadableTextColour(): void
    {
        self::configure(['accentColor' => ' #FFEE00 ', 'mainColor' => '#101820', 'tileColor' => '#00AA55']);
        self::assertSame('#ffee00', Renderer::chosenColor('accentColor'));
        self::assertSame(
            ':where(.qw-block:not(.qw-embedded)){--qw-accent:#ffee00;--qw-on-accent:#1a1f36;--qw-mosaic:#101820;--qw-on-mosaic:#fff;--qw-tile:#101820;}',
            Renderer::colorCss()
        );
        // the tile colour of the site wins over the colour of the set
        self::assertSame('#00aa55', Mosaic::color(['color' => '#F49700']));
        self::assertSame('#F49700', Mosaic::set_color(['color' => '#F49700']));
    }

    public function testAValueThatIsNoColourNeverReachesTheCss(): void
    {
        self::configure(['accentColor' => 'red;}body{display:none', 'mainColor' => '#12345', 'tileColor' => "#123456\n"]);
        self::assertSame('', Renderer::chosenColor('accentColor'));
        self::assertSame('', Renderer::chosenColor('mainColor'));
        // spaces and line ends around a value are cut off, the colour stays
        self::assertSame('#123456', Renderer::chosenColor('tileColor'));
        self::assertSame('', Renderer::colorCss());
    }

    public function testLuminance(): void
    {
        self::assertEqualsWithDelta(1.0, Renderer::luminance('#ffffff'), 0.0001);
        self::assertEqualsWithDelta(0.0, Renderer::luminance('#000000'), 0.0001);
        self::assertGreaterThan(0.45, Renderer::luminance('#e8b04b'), 'dark text on the accent of Qwissit');
        self::assertLessThan(0.45, Renderer::luminance('#2a3352'), 'white text on the dark blue');
        self::assertEqualsWithDelta(0.2126, Renderer::luminance('#ff0000'), 0.0001);
        self::assertEqualsWithDelta(0.7152, Renderer::luminance('#00ff00'), 0.0001);
        self::assertEqualsWithDelta(0.0722, Renderer::luminance('#0000ff'), 0.0001);
    }
}
