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

    /** A site with these settings (no database: the row only). */
    private static function site(array $settings): \Makewert\Qwissit\Domain\Installation
    {
        $class = new \ReflectionClass(\Makewert\Qwissit\Domain\Installation::class);
        $site = $class->newInstanceWithoutConstructor();
        $row = $class->getProperty('row');
        $row->setAccessible(true);
        $row->setValue($site, ['uid' => 1, 'settings' => json_encode($settings)]);
        return $site;
    }

    public function testTheSettingOfTheSiteCountsBeforeTheExtensionConfiguration(): void
    {
        self::configure(['accentColor' => '#ffee00', 'mainColor' => '#101820', 'tileColor' => '#00aa55']);
        // a site that never saved its colours keeps what the extension configuration held
        $never = self::site(['background' => 'theme']);
        self::assertSame('#ffee00', Renderer::chosenColor('accentColor', $never));
        self::assertSame('#101820', Renderer::chosenColor('mainColor', $never));
        self::assertSame('#00aa55', Renderer::chosenColor('tileColor', $never));
        // saved: the site's colours, and a field saved empty means "none", not the old value
        $saved = self::site(['accent_color' => '#AA0000', 'main_color' => '', 'tile_color' => '#0000aa']);
        self::assertSame('#aa0000', Renderer::chosenColor('accentColor', $saved));
        self::assertSame('', Renderer::chosenColor('mainColor', $saved));
        self::assertSame('#0000aa', Renderer::chosenColor('tileColor', $saved));
        // the standard accent and what is no colour count as not chosen here as well
        $plain = self::site(['accent_color' => '#e8b04b', 'main_color' => 'red;}', 'tile_color' => null]);
        self::assertSame('', Renderer::chosenColor('accentColor', $plain));
        self::assertSame('', Renderer::chosenColor('mainColor', $plain));
        self::assertSame('#00aa55', Renderer::chosenColor('tileColor', $plain), 'null = never saved');
        self::assertSame('', Renderer::chosenColor('unknown', $saved));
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
