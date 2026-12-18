<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Local;

use Makewert\Qwissit\Local\Import;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/Scene.php';

/**
 * A read file becomes records: as a new set, added to a set, or replacing its questions – all or nothing – and what
 * goes out as CSV or JSON reads back the same.
 */
final class ImportApplyTest extends TestCase
{
    private const CSV = "course;level;question;answer1;answer2;answer3;correct;explanation\n"
        . "Fire safety;easy;Which number do you call?;110;112;116 117;2;The 112.\n"
        . "Fire safety;medium;Which fires does CO2 put out?;Electrical devices;Fat;Liquids;1,3;Not fat.\n"
        . "First aid;hard;What comes first?;Your own safety;The call;;1;\n";

    private Scene $scene;
    /** @var array<string,int> */
    private array $before = [];
    /** @var list<int> */
    private array $sets = [];

    public static function setUpBeforeClass(): void
    {
        Scene::boot();
    }

    protected function setUp(): void
    {
        if (Scene::folder() === 0) {
            self::markTestSkipped('needs a folder with own sets (Build/e2e/stage2.sh makes one)');
        }
        T::setLang('en');
        $this->before = Scene::counts();
        $this->scene = new Scene();
        $this->sets = [];
    }

    protected function tearDown(): void
    {
        if (isset($this->scene)) {
            foreach ($this->sets as $set) {
                $this->scene->adoptSet($set);
            }
            $this->scene->cleanUp();
            self::assertSame($this->before, Scene::counts(), 'rows of the site changed by the test');
        }
    }

    private function import(string $csv, string $target = 'new', int $set = 0, string $name = 'Functional import'): array
    {
        $result = Import::parse($csv, 'file.csv');
        self::assertSame('', $result['fatal']);
        [$id, $hints] = Import::apply($result, $target, $set, Scene::folder(), $name);
        if ($id > 0 && !in_array($id, $this->sets, true)) {
            $this->sets[] = $id;
        }
        return [$id, $hints];
    }

    /** Courses of a set with the texts of their questions per level. */
    private static function shape(int $set): array
    {
        $out = [];
        foreach (Sets::set($set)['courses'] as $course) {
            foreach (Sets::questions($course['id']) as $question) {
                $out[$course['name']][] = [$question['level'], $question['question'], array_column($question['answers'], 't'), array_keys(array_filter(array_column($question['answers'], 'right')))];
            }
            $out[$course['name']] = $out[$course['name']] ?? [];
        }
        return $out;
    }

    public function testAFileBecomesANewSetAndGoesOutTheSame(): void
    {
        [$set, $hints] = $this->import(self::CSV);
        self::assertGreaterThan(0, $set);
        self::assertSame([], $hints);
        $row = Sets::row($set);
        self::assertSame(['Functional import', 'functional-import', Scene::folder(), 2], [$row['title'], $row['slug'], (int)$row['pid'], (int)$row['courses']]);
        self::assertSame(Sets::COLORS[2], $row['color']);
        self::assertSame([
            'Fire safety' => [
                ['easy', 'Which number do you call?', ['110', '112', '116 117'], [1]],
                ['medium', 'Which fires does CO2 put out?', ['Electrical devices', 'Fat', 'Liquids'], [0, 2]],
            ],
            'First aid' => [['hard', 'What comes first?', ['Your own safety', 'The call'], [0]]],
        ], self::shape($set));
        self::assertSame(['easy' => 1, 'medium' => 1, 'hard' => 1], Sets::set($set)['levels']);
        self::assertSame('The 112.', Sets::questions(Sets::set($set)['courses'][0]['id'])[0]['explanation']);
        // the numbers the records carry for the form of TYPO3
        self::assertSame([2, 1], array_map('intval', array_column(Db::rows(Sets::COURSE, 'SELECT questions FROM ' . Sets::COURSE . ' WHERE parentid = ? ORDER BY sorting', [$set]), 'questions')));

        // CSV out and in again: the same set
        $csv = Import::csv((array)Import::toRows($set), ';');
        $back = Import::parse($csv, 'export.csv');
        self::assertSame(['', [], 3], [$back['fatal'], $back['errors'], Import::count($back)]);
        [$copy] = Import::apply($back, 'new', 0, Scene::folder(), 'Functional import copy');
        $this->sets[] = $copy;
        self::assertSame(self::shape($set), self::shape($copy));
        // JSON out and in again: the same set with its name and colour
        $json = (string)json_encode(Import::toJson($set));
        $read = Import::parse($json, 'export.json');
        self::assertSame(['', [], 3, 'Functional import'], [$read['fatal'], $read['errors'], Import::count($read), $read['set']['name']]);
        [$third] = Import::apply($read, 'new', 0, Scene::folder());
        $this->sets[] = $third;
        self::assertSame('Functional import', Sets::row($third)['title'], 'without a name the one of the file');
        self::assertSame(self::shape($set), self::shape($third));
        self::assertNull(Import::toJson(2147483000));
        self::assertNull(Import::toRows(2147483000));
    }

    public function testAddKeepsWhatIsThereAndReplaceTakesTheFile(): void
    {
        [$set] = $this->import(self::CSV);
        $more = "course;level;question;answer1;answer2;correct\n"
            . "FIRE SAFETY;hard;Where is the assembly point?;At the gate;In the yard;1\n"
            . "Evacuation;easy;Which way out?;The marked one;The lift;1\n";
        [$same] = $this->import($more, 'add', $set);
        self::assertSame($set, $same);
        $shape = self::shape($set);
        self::assertSame(['Fire safety', 'First aid', 'Evacuation'], array_keys($shape), 'a course with the same name is the same course, in any case of letters');
        self::assertCount(3, $shape['Fire safety']);
        self::assertSame('Where is the assembly point?', $shape['Fire safety'][2][1], 'added at the end');
        self::assertCount(1, $shape['First aid']);
        self::assertSame(3, (int)Sets::row($set)['courses']);

        // replace: the questions of the courses in the file are the ones of the file, other courses go
        $fireSafety = Sets::set($set)['courses'][0]['id'];
        [$same] = $this->import($more, 'replace', $set);
        self::assertSame($set, $same);
        $shape = self::shape($set);
        self::assertSame(['Fire safety', 'Evacuation'], array_keys($shape));
        self::assertSame([['hard', 'Where is the assembly point?', ['At the gate', 'In the yard'], [0]]], $shape['Fire safety']);
        self::assertSame($fireSafety, Sets::set($set)['courses'][0]['id'], 'the course stays the same record (its learning page stays)');
        self::assertSame(2, (int)Sets::row($set)['courses']);
        // removed like in the list module: marked as deleted, not gone
        self::assertSame(1, (int)Db::one(Sets::COURSE, 'SELECT COUNT(*) FROM ' . Sets::COURSE . ' WHERE parentid = ? AND deleted = 1', [$set]));
        self::assertSame(0, (int)Db::one(Sets::ANSWER, 'SELECT COUNT(*) FROM ' . Sets::ANSWER . ' a JOIN ' . Sets::QUESTION . ' q ON q.uid = a.parentid WHERE q.deleted = 1 AND a.deleted = 0 AND q.parentid = ?', [$fireSafety]), 'answers of removed questions are removed too');
    }

    public function testNothingIsWrittenWhenTheImportIsRefused(): void
    {
        $result = Import::parse(self::CSV, 'file.csv');
        // a set that is not there
        self::assertSame([0, ['Set not found.']], Import::apply($result, 'add', 2147483000, Scene::folder()));
        self::assertSame([0, ['Set not found.']], Import::apply($result, 'replace', 0, Scene::folder()));
        // nobody is logged in to the backend
        $refused = Scene::asVisitor(static fn(): array => Import::apply($result, 'new', 0, Scene::folder(), 'Functional refused'));
        self::assertSame([0, ['You may not create records in this folder.']], $refused);
        [$set] = $this->import(self::CSV);
        $before = Scene::counts();
        self::assertSame(0, Scene::asVisitor(static fn(): array => Import::apply($result, 'replace', $set, Scene::folder()))[0]);
        self::assertSame($before, Scene::counts(), 'nothing written, nothing removed');
        // an error on the way rolls everything back: no half set stays
        $broken = $result;
        $broken['courses'][1]['questions'][0]['level'] = str_repeat('x', 5000);
        try {
            Import::apply($broken, 'new', 0, Scene::folder(), 'Functional broken');
            // a database that cuts the value instead of refusing it wrote a whole set: remove it
            $this->sets[] = (int)Db::one(Sets::SET, 'SELECT MAX(uid) FROM ' . Sets::SET . ' WHERE title = ?', ['Functional broken']);
        } catch (\Throwable $e) {
            self::assertSame(0, (int)Db::one(Sets::SET, 'SELECT COUNT(*) FROM ' . Sets::SET . ' WHERE title = ?', ['Functional broken']));
            self::assertSame($before, Scene::counts(), 'rolled back');
        }
    }

    public function testFaultyRowsAreLeftOutAndNamed(): void
    {
        $csv = "Kurs;Stufe;Frage;Antwort 1;Antwort 2;Richtig\n"
            . "Brandschutz;Leicht;Welche Nummer?;110;112;2\n"
            . "Brandschutz;Schwierig;Ohne Stufe?;a;b;1\n"
            . "Brandschutz;Leicht;Ohne richtige Antwort?;a;b;\n"
            . "Brandschutz;Leicht;Richtige Antwort leer?;a;;2\n"
            . ";Leicht;Ohne Kurs?;a;b;1\n"
            . "\n"
            . "Brandschutz;Mittel;=SUMME(A1)?;'=1+1;'-5;1\n";
        $result = Import::parse($csv, 'fehler.csv');
        self::assertSame('', $result['fatal']);
        self::assertSame(6, $result['rows'], 'the empty row does not count');
        self::assertSame(['Row 3', 'Row 4', 'Row 5', 'Row 6'], array_column($result['errors'], 0));
        self::assertSame(2, Import::count($result));
        [$set] = Import::apply($result, 'new', 0, Scene::folder(), 'Functional faulty');
        $this->sets[] = $set;
        $shape = self::shape($set);
        self::assertSame(['Brandschutz'], array_keys($shape));
        // the apostrophe that kept a formula from running in a spreadsheet is no part of the text
        self::assertSame(['medium', '=SUMME(A1)?', ['=1+1', '-5'], [0]], $shape['Brandschutz'][1]);
        // and it is back when the set goes out again
        $csv = Import::csv((array)Import::toRows($set), ';');
        self::assertStringContainsString("'=SUMME(A1)?;'=1+1;'-5", $csv);
    }
}
