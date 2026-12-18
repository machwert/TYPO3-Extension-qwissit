<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Service;

use Makewert\Qwissit\Service\T;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Texts of the extension: the English text is the key. Every text the classes use must be in the language files,
 * translated, and with the same placeholders – a translation with another placeholder makes vsprintf() fail on the
 * page of a visitor in that language.
 */
final class TextsTest extends TestCase
{
    private const LANGUAGES = ['de', 'es', 'fr'];
    private const STR = "'((?:[^'\\\\\\\\]|\\\\\\\\.)*)'";

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array{0:list<string>,1:list<array{0:string,1:string}>} texts and plural pairs used in Classes/ */
    private static function used(): array
    {
        $texts = [];
        $plurals = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/Classes', \FilesystemIterator::SKIP_DOTS));
        $unquote = static fn(string $s): string => str_replace(["\\'", '\\\\'], ["'", '\\'], $s);
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = (string)file_get_contents($file->getPathname());
            preg_match_all('/T::(?:__|f)\(\s*' . self::STR . '/', $source, $m);
            foreach ($m[1] as $text) {
                $texts[$unquote($text)] = true;
            }
            preg_match_all('/T::n\(\s*' . self::STR . '\s*,\s*' . self::STR . '/', $source, $m, PREG_SET_ORDER);
            foreach ($m as $pair) {
                $plurals[$unquote($pair[1]) . "\0" . $unquote($pair[2])] = [$unquote($pair[1]), $unquote($pair[2])];
            }
        }
        return [array_map('strval', array_keys($texts)), array_values($plurals)];
    }

    /** @return array<string,string> id => target (source for the English file) */
    private static function file(string $language): array
    {
        $path = self::root() . '/Resources/Private/Language/' . ($language === 'en' ? '' : $language . '.') . 'locallang.xlf';
        $xml = simplexml_load_string((string)file_get_contents($path));
        self::assertNotFalse($xml, $path . ' is no XML');
        $out = [];
        foreach ($xml->file->body->{'trans-unit'} as $unit) {
            $id = (string)$unit['id'];
            self::assertArrayNotHasKey($id, $out, 'text twice in ' . basename($path) . ': ' . $id);
            // by xpath: "->target" on an XML node looks like a removed property of TYPO3 to the extension scanner
            $target = $unit->xpath('*[local-name()="target"]');
            $out[$id] = $language === 'en' ? (string)$unit->source : (string)($target[0] ?? '');
        }
        return $out;
    }

    /**
     * Placeholders of a text: the plain ones in their order, the numbered ones by their number.
     *
     * @return array{0:list<string>,1:array<int,string>}
     */
    private static function placeholders(string $text): array
    {
        preg_match_all('/%(?:(\d+)\$)?[-+0 ]*\d*(?:\.\d+)?([sdfu%])/', $text, $m, PREG_SET_ORDER);
        $plain = [];
        $numbered = [];
        foreach ($m as $one) {
            if ($one[2] === '%') {
                continue;
            }
            if ($one[1] !== '') {
                $numbered[(int)$one[1]] = $one[2];
            } else {
                $plain[] = $one[2];
            }
        }
        ksort($numbered);
        return [$plain, $numbered];
    }

    /**
     * A translation takes the same values as its English text. Plain placeholders: the same ones in the same order.
     * Numbered ones: a translation may leave values out or take others of the same call (a date is "17 Dec" in
     * English and "17.12." in German: '%1$d %3$s' and '%1$d.%2$d.'), but never a value the call does not give, and
     * never a number as text where both use the same value.
     */
    private static function assertSameValues(string $text, string $translation, string $language): void
    {
        [$plain, $numbered] = self::placeholders($text);
        [$plainT, $numberedT] = self::placeholders($translation);
        $where = $language . ': translation of "' . $text . '": ' . $translation;
        self::assertSame($plain, $plainT, 'other placeholders – ' . $where);
        if ($numbered === []) {
            self::assertSame([], $numberedT, 'numbered placeholders only in the translation – ' . $where);
            return;
        }
        self::assertLessThanOrEqual(max(array_keys($numbered)), $numberedT === [] ? 0 : max(array_keys($numberedT)), 'a value the call does not give – ' . $where);
        foreach (array_intersect_key($numberedT, $numbered) as $number => $type) {
            self::assertSame($numbered[$number], $type, 'value ' . $number . ' of another kind – ' . $where);
        }
        // it can be formatted with the values of the English text
        self::assertIsString(vsprintf($translation, array_fill(0, max(array_keys($numbered)), 3)));
    }

    public function testEveryTextOfTheClassesIsInTheEnglishFile(): void
    {
        [$texts, $plurals] = self::used();
        self::assertGreaterThan(300, count($texts), 'texts found in Classes/');
        $english = self::file('en');
        foreach ($texts as $text) {
            self::assertArrayHasKey($text, $english, 'missing in locallang.xlf (run python3 Build/translations.py): ' . $text);
        }
        foreach ($plurals as [$single, $plural]) {
            self::assertArrayHasKey($single, $english, 'missing in locallang.xlf: ' . $single);
            self::assertArrayHasKey($plural, $english, 'missing in locallang.xlf: ' . $plural);
        }
    }

    public static function languages(): array
    {
        return array_map(static fn(string $l): array => [$l], array_combine(self::LANGUAGES, self::LANGUAGES));
    }

    #[DataProvider('languages')]
    public function testEveryTextIsTranslatedWithTheSamePlaceholders(string $language): void
    {
        [$texts, $plurals] = self::used();
        foreach ($plurals as $pair) {
            $texts[] = $pair[0];
            $texts[] = $pair[1];
        }
        $translated = self::file($language);
        $missing = [];
        foreach (array_unique($texts) as $text) {
            if (!isset($translated[$text]) || trim($translated[$text]) === '') {
                $missing[] = $text;
                continue;
            }
            self::assertSameValues($text, $translated[$text], $language);
        }
        self::assertSame([], $missing, $language . ': texts without translation');
    }

    public function testThePluralFormsOfATextTakeTheSameValues(): void
    {
        foreach (self::used()[1] as [$single, $plural]) {
            [$plainS, $numberedS] = self::placeholders($single);
            [$plainP, $numberedP] = self::placeholders($plural);
            // "%d question" / "%d questions": the singular may leave the number out, never ask for more
            self::assertLessThanOrEqual(count($plainP) + count($numberedP), count($plainS) + count($numberedS), $single);
            self::assertSame($numberedP === [], $numberedS === [], 'one form numbers its values, the other not: ' . $single);
            foreach (self::LANGUAGES as $language) {
                $translated = self::file($language);
                self::assertSameValues($plural, $translated[$plural] ?? '', $language);
            }
        }
    }

    public function testLanguagesOfQwissit(): void
    {
        foreach (['de' => 'de', 'DE' => 'de', 'de_DE' => 'de', 'de-CH' => 'de', ' fr ' => 'fr', 'es_MX' => 'es', 'zh_CN' => 'zh', 'hi' => 'hi', 'en_GB' => 'en',
            'it' => 'en', 'default' => 'de', '' => 'en', 'x' => 'en', 'deutsch' => 'de'] as $code => $expected) {
            self::assertSame($expected, T::normalize((string)$code), var_export($code, true));
        }
    }

    public function testEnglishIsTheTextItself(): void
    {
        T::setLang('en_US');
        self::assertSame('en', T::lang());
        self::assertSame('Start round', T::__('Start round'));
        self::assertSame('A text nobody translated', T::__('A text nobody translated'));
        self::assertSame('Passed from 80 %.', T::f('Passed from %d %%.', 80));
        self::assertSame('3 of 7', T::f('%1$d of %2$d', 3, 7));
        self::assertSame('1 course', T::n('%d course', '%d courses', 1));
        self::assertSame('0 courses', T::n('%d course', '%d courses', 0));
        self::assertSame('2 courses', T::n('%d course', '%d courses', 2));
        // with values of its own the number is not put in front
        self::assertSame('Easy · 1 question', T::n('%1$s · %2$d question', '%1$s · %2$d questions', 1, 'Easy', 1));
        self::assertSame('5 questions from all 3 courses', T::n('%1$d question from all %2$d courses', '%1$d questions from all %2$d courses', 5, 5, 3));
    }
}
