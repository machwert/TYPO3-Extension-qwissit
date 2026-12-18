<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Frontend;

use Makewert\Qwissit\Frontend\Mosaic;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The mosaic of a start screen and the icons of the courses: grid, pattern, tones, filled tiles, texts. */
final class MosaicTest extends TestCase
{
    public function testColumnsOfTheRoundSizes(): void
    {
        self::assertSame(3, Mosaic::columns(6));
        self::assertSame(4, Mosaic::columns(12));
        self::assertSame(5, Mosaic::columns(20));
        self::assertSame(6, Mosaic::columns(30));
        self::assertSame(1, Mosaic::columns(1));
        self::assertSame(1, Mosaic::columns(0));
        for ($tiles = 1; $tiles <= 40; $tiles++) {
            $cols = Mosaic::columns($tiles);
            self::assertGreaterThanOrEqual(1, $cols);
            self::assertLessThanOrEqual($tiles, $cols, $tiles . ' tiles');
        }
    }

    public function testPatternIsThePlaceOfTheCourseInItsSet(): void
    {
        $set = ['courses' => [['id' => 254], ['id' => '255'], ['id' => 300]]];
        self::assertSame(0, Mosaic::pattern($set, 254));
        self::assertSame(1, Mosaic::pattern($set, 255));
        self::assertSame(2, Mosaic::pattern($set, '300'));
        // a course the set does not list: from its id
        self::assertSame(301 % Mosaic::PATTERNS, Mosaic::pattern($set, 301));
        self::assertSame(7, Mosaic::pattern(null, 7));
        // more courses than patterns: they start again
        $many = ['courses' => array_map(static fn(int $i): array => ['id' => 100 + $i], range(0, 19))];
        self::assertSame(2, Mosaic::pattern($many, 117));
    }

    public function testColourOfASetIsChecked(): void
    {
        self::assertSame('#F49700', Mosaic::set_color(['color' => '#F49700']));
        self::assertSame(Mosaic::DEFAULT_COLOR, Mosaic::set_color(['color' => 'red']));
        self::assertSame(Mosaic::DEFAULT_COLOR, Mosaic::set_color(['color' => '#fff']));
        self::assertSame(Mosaic::DEFAULT_COLOR, Mosaic::set_color(['color' => '#F49700;background:url(x)']));
        self::assertSame(Mosaic::DEFAULT_COLOR, Mosaic::set_color([]));
        self::assertSame(Mosaic::DEFAULT_COLOR, Mosaic::set_color(null));
    }

    public function testEveryToneIsOneOfThree(): void
    {
        for ($pattern = 0; $pattern < Mosaic::PATTERNS + 2; $pattern++) {
            for ($tiles = 1; $tiles <= 30; $tiles++) {
                $cols = Mosaic::columns($tiles);
                $rows = (int)ceil($tiles / $cols);
                for ($i = 0; $i < $tiles; $i++) {
                    $tone = Mosaic::tone($pattern, $i % $cols, intdiv($i, $cols), $cols, $rows);
                    self::assertContains($tone, [0, 1, 2], 'pattern ' . $pattern . ', ' . $tiles . ' tiles, tile ' . $i);
                }
            }
        }
    }

    public function testPatternsDifferOnTheGridOfARound(): void
    {
        $seen = [];
        for ($pattern = 0; $pattern < Mosaic::PATTERNS; $pattern++) {
            $key = '';
            for ($i = 0; $i < 20; $i++) {
                $key .= Mosaic::tone($pattern, $i % 5, intdiv($i, 5), 5, 4);
            }
            self::assertArrayNotHasKey($key, $seen, 'pattern ' . $pattern . ' looks like pattern ' . ($seen[$key] ?? ''));
            $seen[$key] = $pattern;
        }
    }

    public static function fills(): array
    {
        return [
            'nothing known' => [20, ['known' => 0, 'total' => 40], 0],
            'no progress' => [20, null, 0],
            'no questions' => [20, ['known' => 3, 'total' => 0], 0],
            'all known' => [20, ['known' => 40, 'total' => 40], 20],
            'more than all' => [20, ['known' => 45, 'total' => 40], 20],
            'half' => [20, ['known' => 20, 'total' => 40], 10],
            'one of many: at least one tile' => [20, ['known' => 1, 'total' => 400], 1],
            'nearly all: one tile stays open' => [20, ['known' => 399, 'total' => 400], 19],
            'six tiles' => [6, ['known' => 5, 'total' => 12], 2],
        ];
    }

    #[DataProvider('fills')]
    public function testFilledTilesAreTheShareOfKnownQuestions(int $tiles, ?array $progress, int $expected): void
    {
        self::assertSame($expected, Mosaic::filled($tiles, $progress));
    }

    /**
     * A level with 7, 14, 21 or 28 questions has as many tiles (a round takes no more than the level has): the
     * mosaic must light as many tiles as the share says there too, not only on 6, 12, 20 and 30 tiles.
     */
    public function testAsManyTilesLightUpAsAreFilledOnEveryGrid(): void
    {
        for ($tiles = 1; $tiles <= 30; $tiles++) {
            for ($pattern = 0; $pattern < Mosaic::PATTERNS; $pattern++) {
                foreach ([[1, 1], [1, 2], [2, 3], [1, 1000]] as [$known, $total]) {
                    $progress = ['known' => $known, 'total' => $total];
                    $html = Mosaic::render($tiles, $pattern, '#112233', $progress);
                    self::assertSame($tiles, substr_count($html, '<i class="qw-t'), $tiles . ' tiles');
                    self::assertSame(
                        Mosaic::filled($tiles, $progress),
                        substr_count($html, ' qw-on'),
                        $tiles . ' tiles, pattern ' . $pattern . ', ' . $known . ' of ' . $total . ' known'
                    );
                }
            }
        }
    }

    public function testRenderNamesGridColourAndCaption(): void
    {
        $html = Mosaic::render(12, 0, '#F49700');
        self::assertStringContainsString('--qw-cols:4;--qw-color:#F49700', $html);
        self::assertStringContainsString('aria-hidden="true"', $html);
        self::assertStringContainsString('<p class="qw-mosaiccap">One tile for each question of the round</p>', $html);
        self::assertStringNotContainsString('qw-on', $html);

        $all = Mosaic::render(12, 0, '#F49700', ['known' => 30, 'total' => 30]);
        self::assertStringContainsString('You know all 30 questions of this level', $all);
        $one = Mosaic::render(1, 0, '#F49700', ['known' => 1, 'total' => 1]);
        self::assertStringContainsString('You know the 1 question of this level', $one);
        $some = Mosaic::render(12, 0, '#F49700', ['known' => 7, 'total' => 30]);
        self::assertStringContainsString('You know 7 of 30 questions of this level', $some);

        $bare = Mosaic::render(12, 0, '#F49700', null, false);
        self::assertStringNotContainsString('qw-mosaiccap', $bare);
    }

    public function testRenderNeverPrintsAColourThatIsNone(): void
    {
        $html = Mosaic::render(6, 0, '"><script>alert(1)</script>');
        self::assertStringNotContainsString('<script', $html);
        self::assertStringContainsString('--qw-color:' . Mosaic::DEFAULT_COLOR, $html);
        self::assertStringContainsString('fill="' . Mosaic::DEFAULT_COLOR . '"', Mosaic::icon('javascript:x', 0));
        self::assertStringContainsString('fill="' . Mosaic::DEFAULT_COLOR . '"', Mosaic::progress_icon('', 0, 50));
        // no tiles at all is still one tile, not a division by zero
        self::assertSame(1, substr_count(Mosaic::render(0, 0, '#112233'), '<i class="qw-t'));
    }

    public function testIconHasNineTilesAndTheExamTheFullCube(): void
    {
        $icon = Mosaic::icon('#112233', 3);
        self::assertSame(10, substr_count($icon, '<rect'), 'ground and nine tiles');
        self::assertStringContainsString('fill="#112233"', $icon);
        $exam = Mosaic::icon('#112233', Mosaic::ICON_EXAM);
        self::assertSame(9, substr_count($exam, 'opacity="1"'));
        for ($pattern = -3; $pattern < 40; $pattern++) {
            for ($i = 0; $i < 9; $i++) {
                self::assertContains(Mosaic::icon_tone($pattern, $i % 3, intdiv($i, 3)), [0, 1, 2], 'pattern ' . $pattern);
            }
        }
        // the icons of their own (patterns that look like nothing on 3 x 3 tiles)
        self::assertSame(2, Mosaic::icon_tone(11, 0, 0));
        self::assertSame(0, Mosaic::icon_tone(11, 1, 0));
        self::assertSame(2, Mosaic::icon_tone(11, 2, 2));
        self::assertSame(1, Mosaic::icon_tone(12, 1, 0));
    }

    public static function percents(): array
    {
        return [[null, 0], [0, 0], [5, 0], [6, 1], [50, 5], [94, 8], [95, 9], [100, 9], [250, 9], [-20, 0]];
    }

    #[DataProvider('percents')]
    public function testProgressIconLightsTilesByPercent(?int $percent, int $lit): void
    {
        $icon = Mosaic::progress_icon('#112233', 0, $percent);
        self::assertSame($lit, substr_count($icon, 'width="5.5"'));
        self::assertSame(9 - $lit, substr_count($icon, 'stroke="#fff"'));
    }

    public function testProgressIconOfALevelWithoutLicenceIsGrey(): void
    {
        $icon = Mosaic::progress_icon('#112233', 0, 80, true);
        self::assertStringContainsString('fill="#b9bdc8"', $icon);
        self::assertStringNotContainsString('#112233', $icon);
    }
}
