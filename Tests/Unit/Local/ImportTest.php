<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Local;

use Makewert\Qwissit\Local\Import;
use PHPUnit\Framework\TestCase;

/**
 * Reading files of own sets: the same spreadsheet files as the WordPress plugin (Tests/Fixtures are copies of its
 * tests/fixtures) and its JSON format, so a set moves between both.
 */
final class ImportTest extends TestCase
{
    private static function fixture(string $name): array
    {
        return Import::parse((string)file_get_contents(dirname(__DIR__, 2) . '/Fixtures/' . $name), $name);
    }

    public function testCsvFromExcelInGermanWindows1252WithSemicolons(): void
    {
        $r = self::fixture('excel-de.csv');
        self::assertSame(['', 'csv', ';', 'Windows-1252', 5], [$r['fatal'], $r['type'], $r['delimiter'], $r['encoding'], Import::count($r)]);
        self::assertSame([], $r['errors']);
        [$fire, $aid] = [$r['courses'][0]['questions'], $r['courses'][1]['questions']];
        self::assertSame(['Brandschutz', 'Erste Hilfe'], array_column($r['courses'], 'name'));
        self::assertSame(['easy', 'medium', 'hard'], array_column($fire, 'level'));
        self::assertSame('Welche Nummer wählst du, wenn es brennt?', $fire[0]['question']);
        self::assertSame([true, false, true, false], array_column($fire[1]['answers'], 'right'));
        self::assertSame('-78 °C', $fire[2]['answers'][0]['t']);
        self::assertSame('Was tust du zuerst; bevor du hilfst?', $aid[0]['question']);
        self::assertSame('25 €', $aid[1]['answers'][1]['t']);
    }

    public function testCsvWithQuotesLineBreaksAndFaultyRows(): void
    {
        $r = self::fixture('libreoffice.csv');
        self::assertSame(['csv', ',', 'UTF-8', 4], [$r['type'], $r['delimiter'], $r['encoding'], Import::count($r)]);
        self::assertSame('Which sign shows an "escape route"?', $r['courses'][0]['questions'][1]['question']);
        self::assertStringContainsString("green.\nFire", $r['courses'][0]['questions'][1]['explanation']);
        self::assertSame(['Row 4', 'Row 5'], array_column($r['errors'], 0));
        self::assertStringContainsString('Unknown level', $r['errors'][0][1]);
        self::assertSame([['Row 3', 'Picture by address: please choose it in the file list after the import.']], $r['hints']);
    }

    public function testCsvFromGoogleSheetsAndUnicodeTextFromExcel(): void
    {
        $r = self::fixture('google-sheets.csv');
        self::assertSame([',', 'UTF-8', 3, []], [$r['delimiter'], $r['encoding'], Import::count($r), $r['errors']]);
        self::assertSame([true, true, false], array_column($r['courses'][0]['questions'][0]['answers'], 'right'));
        $u = self::fixture('excel-unicode.txt');
        self::assertSame(["\t", 'UTF-16', 2, ['easy', 'hard']], [$u['delimiter'], $u['encoding'], Import::count($u), array_column($u['courses'][0]['questions'], 'level')]);
    }

    /** 40 rows with semicolons, one of them faulty: 39 are taken over, the faulty one is named with its row. */
    public function testFortyRowsWithOneFaulty(): void
    {
        $lines = [implode(';', Import::COLUMNS)];
        for ($i = 1; $i <= 40; $i++) {
            $lines[] = implode(';', ['Kurs ' . (1 + $i % 2), ['einfach', 'mittel', 'schwer'][$i % 3], 'Frage ' . $i, 'A', 'B', 'C', '', '', '', $i === 17 ? '5' : '2', '', '']);
        }
        $r = Import::parse(implode("\r\n", $lines), 'liste.csv');
        self::assertSame(39, Import::count($r));
        self::assertSame([['Row 18', 'The right answer 5 is empty or not there.']], $r['errors']);
        self::assertSame(40, $r['rows']);
    }

    public function testRefusedFilesAndLevels(): void
    {
        self::assertStringContainsString('Missing: level', Import::parse("course;question;answer1;answer2;correct\nA;B;C;D;1\n")['fatal']);
        self::assertSame('The file is larger than 2 MB.', Import::parse(str_repeat('x', Import::MAX_BYTES + 1))['fatal']);
        self::assertSame(['', 'medium', 'hard', 'easy', ''], array_map([Import::class, 'parseLevel'], ['extra', 'Mittel', 'Difícil', ' FACILE ', '']));
        self::assertStringContainsString('qwissit-local-set', Import::parse('{"format":"other","version":1,"courses":[]}', 'a.json')['fatal']);
    }

    public function testExportedCsvCannotStartAFormulaAndReadsBackTheSame(): void
    {
        $csv = Import::csv([Import::COLUMNS, ['Kurs', 'easy', '=HYPERLINK("x")', '+1', '@a', '-2', '', '', '', '1', 'ok', '']], ';');
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertStringContainsString(";\"'=HYPERLINK(\"\"x\"\")\";'+1;'@a;'-2;", $csv);
        $back = Import::parse($csv, 'x.csv');
        self::assertSame('=HYPERLINK("x")', $back['courses'][0]['questions'][0]['question']);
        self::assertSame(['+1', '@a', '-2'], array_column($back['courses'][0]['questions'][0]['answers'], 't'));
    }

    /** JSON of WordPress (version 2): translations by locale, matched by their two-letter code. */
    public function testJsonOfWordPressWithTranslations(): void
    {
        $data = [
            'format' => 'qwissit-local-set', 'version' => 2,
            'set' => ['name' => 'Hausordnung', 'color' => '#CF5F30', 'learning' => false, 'locale' => 'de_DE'],
            'courses' => [
                ['name' => 'Brandschutz', 'questions' => [
                    ['level' => 'easy', 'question' => 'Welche Nummer?', 'answers' => [['t' => '110', 'right' => false], ['t' => '112', 'right' => true]], 'explanation' => '<strong>112</strong>'],
                    ['level' => 'hard', 'question' => 'Welche Brände?', 'answers' => [['t' => 'A', 'right' => true], ['t' => 'B', 'right' => false], ['t' => 'C', 'right' => true]], 'explanation' => ''],
                ]],
            ],
            'translations' => [
                'fr_FR' => ['set' => 'Règlement', 'courses' => [['name' => 'Incendie', 'questions' => [
                    ['question' => 'Quel numéro ?', 'answers' => ['110', '112'], 'explanation' => '', 'image_alt' => ''],
                    ['question' => '', 'answers' => [], 'explanation' => '', 'image_alt' => ''],
                ]]]],
                'de_DE_formal' => ['set' => 'gleich', 'courses' => []],
            ],
        ];
        $r = Import::parse((string)json_encode($data), 'set.json');
        self::assertSame(['', 'json', 2, []], [$r['fatal'], $r['type'], Import::count($r), $r['errors']]);
        self::assertSame(['de', ['fr' => ['name' => 'Règlement']]], [$r['set']['locale'], $r['set']['texts']], 'the own language is no translation');
        self::assertSame(['fr' => ['name' => 'Incendie']], $r['courses'][0]['texts']);
        $first = $r['courses'][0]['questions'][0];
        self::assertSame(['Welche Nummer?', 'easy', '<strong>112</strong>', [false, true]], [$first['question'], $first['level'], $first['explanation'], array_column($first['answers'], 'right')]);
        self::assertSame('Quel numéro ?', $first['texts']['fr']['question']);
        self::assertSame(['de', 'fr', 'en', 'zh', ''], array_map([Import::class, 'code'], ['de_DE', 'fr-FR', 'en.UTF-8', 'zh_Hans_CN', '']));
    }

    public function testSlug(): void
    {
        self::assertSame(['hausordnung-fuer-gaeste', 'set', 'crepe-a-la-francaise'], array_map([Import::class, 'slug'], ['Hausordnung für Gäste', '!!!', 'Crêpe à la française']));
    }
}
