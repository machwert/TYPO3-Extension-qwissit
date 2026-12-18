<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Frontend;

use Makewert\Qwissit\Service\T;

/**
 * The mosaic of a start screen, as in the Moodle and WordPress plugins: one tile per question of the round, in a
 * pattern of the course and in the colour of its set. Tiles of questions the learner knows get the strong tone.
 */
final class Mosaic
{
    /** Number of patterns: the courses of a set take them in the order of the catalogue. */
    const PATTERNS = 15;
    /** Colour of a set the Qwissit server names none for. */
    const DEFAULT_COLOR = '#4566BA';
    /** Step from one filled tile to the next; it shares no divisor with 6, 12, 20 or 30 tiles. */
    /**
     * Pattern for the icon of the exam: the full cube.
     */
    const ICON_EXAM = 15;

    /**
     * Patterns that look like nothing on 3 x 3 tiles get their own icon (rows of tones, top to bottom), as in Moodle.
     */
    const ICON_OWN = [
        11 => ['200', '200', '222'],
        12 => ['210', '121', '012'],
    ];

    const STEP = 7;

    /**
     * Step from one filled tile to the next on a grid: 7, or the next number that shares no divisor with the number
     * of tiles. A level with 7, 14, 21 or 28 questions has as many tiles; with a step of 7 the same one to four
     * tiles would light up again and again.
     *
     * @param int $tiles Tiles.
     * @return int
     */
    public static function step( $tiles ) {
        $tiles = max( 1, (int) $tiles );
        $step  = self::STEP;
        while ( self::divisor( $step, $tiles ) > 1 ) {
            $step++;
        }
        return $step;
    }

    /**
     * Greatest common divisor.
     *
     * @param int $a A number.
     * @param int $b A number.
     * @return int
     */
    private static function divisor( $a, $b ) {
        while ( 0 !== $b ) {
            [ $a, $b ] = [ $b, $a % $b ];
        }
        return $a;
    }

    /**
     * Columns: 6 tiles 3×2, 12 tiles 4×3, 20 tiles 5×4, 30 tiles 6×5.
     *
     * @param int $tiles Tiles.
     * @return int
     */
    public static function columns( $tiles ) {
        return max( 1, (int) ceil( sqrt( $tiles * 4 / 3 ) - 0.5 ) );
    }

    /**
     * Pattern of a course: its place among the courses of its set.
     *
     * @param array|null $set Set of the catalogue.
     * @param int        $course_id Course.
     * @return int
     */
    public static function pattern( $set, $course_id ) {
        foreach ( array_values( $set['courses'] ?? [] ) as $i => $course ) {
            if ( (int) $course['id'] === (int) $course_id ) {
                return $i % self::PATTERNS;
            }
        }
        return (int) $course_id % self::PATTERNS;
    }

    /**
     * Colour of the tiles of a set: the tile colour of the extension configuration if the site chose one, else the
     * set's.
     *
     * @param array|null $set Set.
     * @return string #RRGGBB
     */
    public static function color( $set ) {
        $tiles = Renderer::chosenColor( 'tileColor' );
        return '' !== $tiles ? $tiles : self::set_color( $set );
    }

    /**
     * Colour of a set, checked.
     *
     * @param array|null $set Set.
     * @return string #RRGGBB
     */
    public static function set_color( $set ) {
        $color = (string) ( $set['color'] ?? '' );
        return preg_match( '/^#[0-9A-Fa-f]{6}$/D', $color ) ? $color : self::DEFAULT_COLOR;
    }

    /**
     * Tone of a tile in a pattern: 0 (lightest) to 2 (darkest).
     *
     * @param int $pattern Pattern.
     * @param int $c Column.
     * @param int $r Row.
     * @param int $cols Columns.
     * @param int $rows Rows.
     * @return int
     */
    public static function tone( $pattern, $c, $r, $cols, $rows ) {
        $edge   = min( $c, $r, $cols - 1 - $c, $rows - 1 - $r );
        $corner = ( 0 === $c || $cols - 1 === $c ) && ( 0 === $r || $rows - 1 === $r );
        $midcol = intdiv( $cols - 1, 2 );
        $midrow = intdiv( $rows - 1, 2 );
        switch ( $pattern % self::PATTERNS ) {
            case 0:
                return ( $c + $r ) % 3;
            case 1:
                return min( $cols, $rows ) < 3 ? ( 0 === $c || $cols - 1 === $c ? 2 : 0 ) : [2, 0, 1][ $edge % 3 ];
            case 2:
                return ( $c + $r ) % 2 ? 0 : 2;
            case 3:
                return min( 2, intdiv( ( $c + $rows - 1 - $r ) * 3, $cols + $rows - 1 ) );
            case 4:
                return (int) round( abs( $c - ( $cols - 1 ) / 2 ) + abs( $r - ( $rows - 1 ) / 2 ) ) % 3;
            case 5:
                return $c % 3;
            case 6:
                return $c === $midcol || $r === $midrow ? 2 : ( ( $c + $r ) % 2 ? 1 : 0 );
            case 7:
                return ( intdiv( $c, 2 ) + intdiv( $r, 2 ) ) % 3;
            case 8:
                return ( $c - $r + 9 ) % 3;
            case 9:
                return $corner ? 2 : ( ( $c + $r ) % 2 ? 0 : 1 );
            case 10:
                return $r % 3;
            case 11:
                return 0 === $c % 2 && 0 === $r % 2 ? 2 : ( $c % 2 && $r % 2 ? 1 : 0 );
            case 12:
                return min( 2, intdiv( $c * 3, $cols ) );
            case 13:
                return ( $c + ( $r % 2 ? 2 : 0 ) ) % 4 < 2 ? 2 : 0;
            default:
                return 0 === ( $c + $r % 2 ) % 3 ? 2 : ( 0 === $r || $rows - 1 === $r ? 1 : 0 );
        }
    }

    /**
     * How many tiles are filled: the share of the questions the learner knows.
     *
     * @param int        $tiles Tiles.
     * @param array|null $progress known and total, null = nothing to show.
     * @return int
     */
    public static function filled( $tiles, $progress ) {
        $known = (int) ( $progress['known'] ?? 0 );
        $total = (int) ( $progress['total'] ?? 0 );
        if ( $known <= 0 || $total <= 0 ) {
            return 0;
        }
        return $known >= $total ? $tiles : max( 1, min( $tiles - 1, intdiv( $known * $tiles, $total ) ) );
    }

    /**
     * The mosaic with its line of text.
     *
     * @param int        $tiles Questions of the round.
     * @param int        $pattern Pattern of the course.
     * @param string     $color Colour of the set.
     * @param array|null $progress known and total questions.
     * @param bool       $caption With the line about the known questions (read by screen readers).
     * @return string HTML
     */
    public static function render( $tiles, $pattern, $color, $progress = null, $caption = true ) {
        $tiles  = max( 1, (int) $tiles );
        $cols   = self::columns( $tiles );
        $rows   = (int) ceil( $tiles / $cols );
        $filled = self::filled( $tiles, $progress );
        $on     = [];
        $step   = self::step( $tiles );
        for ( $k = 0; $k < $filled; $k++ ) {
            $on[ ( $pattern + $k * $step ) % $tiles ] = true;
        }
        $html = '';
        for ( $i = 0; $i < $tiles; $i++ ) {
            $tone  = self::tone( $pattern, $i % $cols, intdiv( $i, $cols ), $cols, $rows );
            $html .= '<i class="qw-t' . $tone . ( isset( $on[ $i ] ) ? ' qw-on' : '' ) . '"></i>';
        }
        $color = preg_match( '/^#[0-9A-Fa-f]{6}$/D', $color ) ? $color : self::DEFAULT_COLOR;
        $art   = '<div class="qw-mosaic" aria-hidden="true" style="--qw-cols:' . $cols . ';--qw-color:' . htmlspecialchars($color, ENT_QUOTES) . '">' . $html . '</div>';
        if ( ! $caption ) {
            return '<div class="qw-art">' . $art . '</div>';
        }
        $known = (int) ( $progress['known'] ?? 0 );
        $total = (int) ( $progress['total'] ?? 0 );
        if ( 0 === $filled ) {
            $text = T::__('One tile for each question of the round');
        } elseif ( $known >= $total ) {
            /* translators: %d: number of questions */
            $text = T::n('You know the %d question of this level', 'You know all %d questions of this level', $total);
        } else {
            /* translators: 1: questions known, 2: questions of the level */
            $text = sprintf(T::__('You know %1$d of %2$d questions of this level'), $known, $total );
        }
        return '<div class="qw-art">' . $art . '<p class="qw-mosaiccap">' . htmlspecialchars($text) . '</p></div>';
    }

    /**
     * Tone of a tile in the icon: the pattern of the course on 3 x 3 tiles, the full cube for an exam.
     *
     * @param int $pattern 0 to PATTERNS - 1, or ICON_EXAM.
     * @param int $c Column, 0 to 2.
     * @param int $r Row, 0 to 2.
     * @return int 0 (lightest) to 2 (strongest)
     */
    public static function icon_tone( $pattern, $c, $r ) {
        if ( self::ICON_EXAM === $pattern ) {
            return 2;
        }
        $pattern = ( ( $pattern % self::PATTERNS ) + self::PATTERNS ) % self::PATTERNS;
        return isset( self::ICON_OWN[ $pattern ] ) ? (int) self::ICON_OWN[ $pattern ][ $r ][ $c ] : self::tone( $pattern, $c, $r, 3, 3 );
    }

    /**
     * The icon of a course as in the Moodle plugin: a square in the colour of the set, on it white tiles in the
     * pattern of the course.
     *
     * @param string $color Colour of the set, #RRGGBB.
     * @param int    $pattern 0 to PATTERNS - 1, or ICON_EXAM.
     * @return string SVG
     */
    public static function icon( $color, $pattern ) {
        $color = preg_match( '/^#[0-9A-Fa-f]{6}$/D', (string) $color ) ? $color : self::DEFAULT_COLOR;
        $svg   = '<svg class="qw-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
            . '<rect width="24" height="24" rx="5.5" fill="' . htmlspecialchars($color, ENT_QUOTES) . '"/>';
        for ( $r = 0; $r < 3; $r++ ) {
            for ( $c = 0; $c < 3; $c++ ) {
                $svg .= '<rect x="' . round( 3.4 + $c * 6.17, 2 ) . '" y="' . round( 3.4 + $r * 6.17, 2 )
                    . '" width="4.87" height="4.87" rx="1.5" fill="#fff" opacity="'
                    . ['.28', '.6', '1'][ self::icon_tone( $pattern, $c, $r ) ] . '"/>';
            }
        }
        return $svg . '</svg>';
    }

    /**
     * The icon of a course as a measure of progress ("My progress"): of its nine tiles in the pattern of the course
     * as many light up as the percent reached, the others are only outlined. Grey when the level is not available.
     *
     * @param string   $color Colour of the set, #RRGGBB.
     * @param int      $pattern 0 to PATTERNS - 1, or ICON_EXAM.
     * @param int|null $percent Best result, null = not played.
     * @param bool     $off The level needs a licence.
     * @return string SVG
     */
    public static function progress_icon( $color, $pattern, $percent, $off = false ) {
        $color = $off ? '#b9bdc8' : ( preg_match( '/^#[0-9A-Fa-f]{6}$/D', (string) $color ) ? $color : self::DEFAULT_COLOR );
        $lit   = null === $percent ? 0 : (int) round( max( 0, min( 100, (int) $percent ) ) * 9 / 100 );
        $svg   = '<svg class="qw-icon qw-picon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
            . '<rect width="24" height="24" rx="4" fill="' . htmlspecialchars( $color, ENT_QUOTES ) . '"/>';
        for ( $i = 0; $i < 9; $i++ ) {
            $c = $i % 3;
            $r = intdiv( $i, 3 );
            $x = round( 3 + $c * 6.25, 2 );
            $y = round( 3 + $r * 6.25, 2 );
            $svg .= $i < $lit
                ? '<rect x="' . $x . '" y="' . $y . '" width="5.5" height="5.5" rx="1.3" fill="#fff" opacity="' . ['.28', '.6', '1'][ self::icon_tone( $pattern, $c, $r ) ] . '"/>'
                : '<rect x="' . ( $x + .25 ) . '" y="' . ( $y + .25 ) . '" width="5" height="5" rx="1.1" fill="none" stroke="#fff" stroke-width=".45" opacity=".6"/>';
        }
        return $svg . '</svg>';
    }
}
