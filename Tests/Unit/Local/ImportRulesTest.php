<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Local;

use Makewert\Qwissit\Local\Import;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\T;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The small rules of the import: texts, levels, names of columns, delimiter, encoding, what a question needs, and
 * the CSV that goes out (ImportTest reads whole files).
 */
final class ImportRulesTest extends TestCase
{
    protected function setUp(): void
    {
        T::setLang('en');
    }

    public function testATextOfOneLineHasNoTagsAndNoLineBreaks(): void
    {
        self::assertSame('Burning fat in a pan', Import::line("  Burning <b>fat</b>\n\tin  a pan "));
        self::assertSame('alert(1)', Import::line('<script>alert(1)</script>'));
        self::assertSame('', Import::line(" \n "));
        self::assertSame(Sets::MAX_TEXT, mb_strlen(Import::line(str_repeat('ä', Sets::MAX_TEXT + 50))));
        self::assertSame('äöü', Import::line('äöüß', 3));
    }

    public function testATextOfSeveralLinesKeepsItsLineBreaks(): void
    {
        self::assertSame("Which sign\nshows the way?", Import::lines("Which  sign\r\nshows <i>the</i>\tway?"));
        self::assertSame("a\n\nb", Import::lines("a\r\r\r\r\rb"), 'at most one empty line');
        self::assertSame(Sets::MAX_TEXT, mb_strlen(Import::lines(str_repeat('x', Sets::MAX_TEXT + 1))));
    }

    public static function levels(): array
    {
        return [
            ['easy', 'easy'], ['Easy', 'easy'], [' EINFACH ', 'easy'], ['leicht', 'easy'], ['Fácil', 'easy'], ['facile', 'easy'], ['1', 'easy'],
            ['medium', 'medium'], ['Mittel', 'medium'], ['medio', 'medium'], ['Moyen', 'medium'], ['Intermédiaire', 'medium'], ['2', 'medium'],
            ['hard', 'hard'], ['schwer', 'hard'], ['DIFÍCIL', 'hard'], ['difficile', 'hard'], ['3', 'hard'],
            ['extra', ''], ['exam', ''], ['', ''], ['4', ''], ['easy medium', ''], ['0', ''],
        ];
    }

    #[DataProvider('levels')]
    public function testLevelFromItsNameInFourLanguages(string $text, string $expected): void
    {
        self::assertSame($expected, Import::parseLevel($text));
    }

    public static function columns(): array
    {
        return [
            ['course', 'course'], ['Kurs', 'course'], [' CURSO ', 'course'], ['cours', 'course'],
            ['Level', 'level'], ['Stufe', 'level'], ['Schwierigkeit', 'level'], ['niveau', 'level'],
            ['Frage', 'question'], ['pregunta', 'question'],
            ['answer1', 'answer1'], ['Answer 2', 'answer2'], ['answer_3', 'answer3'], ['Antwort-4', 'answer4'], ['Respuesta 5', 'answer5'], ['Réponse 6', 'answer6'], ['reponse.1', 'answer1'],
            ['correct', 'correct'], ['Richtig', 'correct'], ['richtige', 'correct'], ['Bonnes', 'correct'],
            ['Erläuterung', 'explanation'], ['Erklärung', 'explanation'], ['explicación', 'explanation'], ['explication', 'explanation'],
            ['image_url', 'image_url'], ['Image URL', 'image_url'], ['Bild', 'image_url'],
            ['answer7', ''], ['answer0', ''], ['answer', ''], ['answer12', ''], ['notes', ''], ['', ''],
        ];
    }

    #[DataProvider('columns')]
    public function testNamesOfColumns(string $name, string $expected): void
    {
        self::assertSame($expected, Import::column($name));
    }

    public function testEveryColumnOfTheTemplateIsKnown(): void
    {
        foreach (Import::COLUMNS as $column) {
            self::assertSame($column, Import::column($column));
        }
        $rows = Import::templateRows();
        self::assertSame(Import::COLUMNS, $rows[0]);
        foreach ($rows as $row) {
            self::assertCount(count(Import::COLUMNS), $row);
        }
    }

    public function testDelimiterIsTheOneUsedMostOutsideQuotes(): void
    {
        self::assertSame(';', Import::delimiter("course;level;question\na,b;c"));
        self::assertSame(',', Import::delimiter("course,level,question\na;b;c;d;e"), 'only the first line counts');
        self::assertSame("\t", Import::delimiter("course\tlevel\tquestion"));
        self::assertSame(';', Import::delimiter('"a,b,c,d";"e,f";g'), 'commas inside quotes do not count');
        self::assertSame(';', Import::delimiter('course'), 'one column: any delimiter will do');
        self::assertSame(';', Import::delimiter(''));
    }

    public function testEncodings(): void
    {
        self::assertSame(['Frage ä', 'UTF-8 (BOM)'], Import::toUtf8("\xEF\xBB\xBFFrage ä"));
        self::assertSame(['Frage ä', 'UTF-8'], Import::toUtf8('Frage ä'));
        self::assertSame(['Frage ä', 'Windows-1252'], Import::toUtf8("Frage \xE4"));
        self::assertSame(['€ „x“', 'Windows-1252'], Import::toUtf8("\x80 \x84x\x93"), 'Windows-1252, not Latin-1');
        self::assertSame(['Frage ä', 'UTF-16'], Import::toUtf8("\xFF\xFE" . mb_convert_encoding('Frage ä', 'UTF-16LE', 'UTF-8')));
        self::assertSame(['Frage ä', 'UTF-16'], Import::toUtf8("\xFE\xFF" . mb_convert_encoding('Frage ä', 'UTF-16BE', 'UTF-8')));
        self::assertSame(['', 'UTF-8'], Import::toUtf8(''));
    }

    public function testAQuestionNeedsTextTwoAnswersARightOneAndALevel(): void
    {
        [$clean, $errors] = Import::validate([
            'question' => " Which <b>number</b>?\r\n ",
            'answers' => [['t' => ' 110 ', 'right' => false], ['t' => '112', 'right' => 1], ['t' => '  ', 'right' => true], '116 117'],
            'level' => 'easy',
            'explanation' => ' The 112. ',
        ]);
        self::assertSame([], $errors);
        self::assertSame('Which number?', $clean['question']);
        self::assertSame([['t' => '110', 'right' => false], ['t' => '112', 'right' => true], ['t' => '116 117', 'right' => false]], $clean['answers'], 'empty answers are left out, a plain text is a wrong answer');
        self::assertSame('easy', $clean['level']);
        self::assertSame('The 112.', $clean['explanation']);
    }

    public static function faulty(): array
    {
        $ok = ['question' => 'Q?', 'answers' => [['t' => 'a', 'right' => true], ['t' => 'b', 'right' => false]], 'level' => 'easy'];
        $seven = array_map(static fn(int $i): array => ['t' => 'a' . $i, 'right' => $i === 1], range(1, 7));
        return [
            'no text' => [['question' => ' <br> '] + $ok, 'The question has no text.'],
            'one answer' => [['answers' => [['t' => 'a', 'right' => true]]] + $ok, 'At least 2 answers are needed.'],
            'no answers' => [['answers' => []] + $ok, 'At least 2 answers are needed.'],
            'second answer empty' => [['answers' => [['t' => 'a', 'right' => true], ['t' => ' ', 'right' => false]]] + $ok, 'At least 2 answers are needed.'],
            'seven answers' => [['answers' => $seven] + $ok, 'At most 6 answers are possible.'],
            'none right' => [['answers' => [['t' => 'a', 'right' => false], ['t' => 'b', 'right' => 0]]] + $ok, 'Mark at least one answer as right.'],
            'level extra' => [['level' => 'extra'] + $ok, 'Choose a level: easy, medium or hard.'],
            'no level' => [['level' => ''] + $ok, 'Choose a level: easy, medium or hard.'],
        ];
    }

    #[DataProvider('faulty')]
    public function testAFaultyQuestionIsNotStored(array $data, string $error): void
    {
        [$clean, $errors] = Import::validate($data);
        self::assertNull($clean);
        self::assertContains($error, $errors);
    }

    public function testSixAnswersAllRightAreFine(): void
    {
        $six = array_map(static fn(int $i): array => ['t' => 'a' . $i, 'right' => true], range(1, 6));
        [$clean, $errors] = Import::validate(['question' => 'Q?', 'answers' => $six, 'level' => 'hard']);
        self::assertSame([], $errors);
        self::assertCount(6, $clean['answers']);
    }

    public function testAFileThatIsTooLargeOrNoTableIsRefused(): void
    {
        $large = Import::parse(str_repeat('a', Import::MAX_BYTES + 1), 'big.csv');
        self::assertSame('The file is larger than 2 MB.', $large['fatal']);
        self::assertSame([], $large['courses']);
        self::assertNotSame('', Import::parse('{"format": "something else"}', 'x.json')['fatal']);
        self::assertNotSame('', Import::parse('{broken', 'x.json')['fatal']);
        self::assertNotSame('', Import::parse('', 'empty.csv')['fatal']);
        self::assertNotSame('', Import::parse("name;price\nx;1\n", 'other.csv')['fatal'], 'a table without the columns of questions');
        // a JSON file is known by its first sign as well
        $json = Import::parse("\xEF\xBB\xBF \n" . json_encode(['format' => Import::FORMAT, 'version' => 2, 'set' => ['name' => 'S', 'color' => '#cf5f30'], 'courses' => [['name' => 'C', 'questions' => [['question' => 'Q?', 'level' => 'Leicht', 'answers' => [['t' => 'a', 'right' => true], ['t' => 'b', 'right' => false]]]]]]]), 'export.txt');
        self::assertSame(['', 'json', 1, []], [$json['fatal'], $json['type'], Import::count($json), $json['errors']]);
        self::assertSame(['S', '#CF5F30', true], [$json['set']['name'], $json['set']['color'], $json['set']['learning']]);
        self::assertSame('easy', $json['courses'][0]['questions'][0]['level']);
        self::assertNotSame('', Import::parse(json_encode(['format' => Import::FORMAT, 'version' => 3, 'courses' => []]), 'x.json')['fatal'], 'a version this extension does not know');
    }

    public function testCsvThatGoesOutNeverStartsAFormula(): void
    {
        $csv = Import::csv([['=1+1', '+49 30', '-5', '@SUM(A1)', "\tx", 'plain', '110'], ['a;b', 'say "hi"', "two\nlines", '', '', '', '']], ';');
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = explode("\n", substr($csv, 3));
        self::assertSame("'=1+1;\"'+49 30\";'-5;'@SUM(A1);\"'\tx\";plain;110", $lines[0]);
        self::assertStringContainsString('"a;b";"say ""hi""";"two', $lines[1]);
    }

    public function testCountAndCodeAndSlug(): void
    {
        self::assertSame(3, Import::count(['courses' => [['questions' => [1, 2]], ['questions' => []], ['questions' => [3]]]]));
        self::assertSame(0, Import::count(['courses' => []]));
        self::assertSame('de', Import::code('de_DE'));
        self::assertSame('de', Import::code(' de-CH '));
        self::assertSame('fr', Import::code('FR'));
        self::assertSame('en', Import::code('en_US.UTF-8'));
        self::assertSame('fil', Import::code('fil_PH'));
        self::assertSame('', Import::code('german'));
        self::assertSame('', Import::code(''));
        self::assertSame('', Import::code('d'));
        self::assertSame('strasse-aeoeue', Import::slug('Straße ÄÖÜ'));
        self::assertSame('set', Import::slug('!!!'));
        self::assertSame('set', Import::slug(''));
        self::assertLessThanOrEqual(56, strlen(Import::slug(str_repeat('long name ', 20))));
        self::assertDoesNotMatchRegularExpression('/^-|-$/', Import::slug(str_repeat('long name ', 20)));
    }

    public function testDelimiterOfAnExportFollowsTheLanguageOfTheSpreadsheet(): void
    {
        self::assertSame(',', Import::exportDelimiter());
        T::setLang('de');
        self::assertSame(';', Import::exportDelimiter(), 'a German Excel opens semicolons');
        T::setLang('fr');
        self::assertSame(';', Import::exportDelimiter());
        T::setLang('en');
    }
}
