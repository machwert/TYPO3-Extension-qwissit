<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Backend;

use Makewert\Qwissit\Backend\FlexForm;
use Makewert\Qwissit\Backend\ItemsProc;
use Makewert\Qwissit\Backend\ResultsCharts;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Results\Stats;
use Makewert\Qwissit\Service\T;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the backend hands to TYPO3 and to the browser: the form of the content element for both generations of
 * TYPO3, its default values (a new element must behave as the settings read it), the labels of forms and records in
 * all languages, the numbers of the charts as JSON that cannot leave its script element, and the order of sets.
 */
final class FormsTest extends TestCase
{
    protected function setUp(): void
    {
        T::setLang('en');
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    public static function generations(): array
    {
        return ['TYPO3 11' => [11], 'TYPO3 12' => [12], 'TYPO3 13' => [13], 'TYPO3 14' => [14]];
    }

    #[DataProvider('generations')]
    public function testFormOfTheElementIsValidAndHasEveryFieldTheSettingsRead(int $major): void
    {
        $xml = simplexml_load_string(FlexForm::xml($major));
        self::assertNotFalse($xml, 'the form is no XML');
        $fields = [];
        foreach ($xml->sheets->children() as $sheet) {
            self::assertNotSame('', (string)$sheet->ROOT->sheetTitle);
            foreach ($sheet->ROOT->el->children() as $field) {
                self::assertArrayNotHasKey($field->getName(), $fields, 'field twice');
                $fields[$field->getName()] = $field;
            }
        }
        $read = ['set', 'scope', 'course', 'setExam', 'learn', 'practise', 'exam', 'tabOrder', 'firstTab', 'questions', 'examQuestions', 'timeLimit', 'pass', 'examReview', 'guests', 'loginPage', 'display', 'window'];
        sort($read);
        $have = array_keys($fields);
        sort($have);
        self::assertSame($read, $have);

        // numbers: "number" from TYPO3 12 on, "input" with eval int before
        $type = (string)$fields['pass']->xpath('config/type')[0];
        self::assertSame($major >= 12 ? 'number' : 'input', $type);
        self::assertSame($major >= 12 ? [] : ['int'], array_map('strval', $fields['pass']->xpath('config/eval')));

        // items: label/value from TYPO3 12 on, numbered before; no value holds a comma (the form splits there)
        foreach (['scope', 'tabOrder', 'firstTab', 'questions', 'examQuestions', 'examReview', 'display', 'window'] as $name) {
            $values = array_map('strval', $major >= 12 ? $fields[$name]->xpath('config/items/numIndex/value') : $fields[$name]->xpath('config/items/numIndex/numIndex[@index="1"]'));
            self::assertNotSame([], $values, $name);
            foreach ($values as $value) {
                self::assertStringNotContainsString(',', $value, $name);
            }
            if ($name === 'scope') {
                self::assertSame(Settings::SCOPES, $values);
            } elseif ($name === 'questions') {
                self::assertSame(array_map('strval', Settings::PRACTICE), $values);
            } elseif ($name === 'examQuestions') {
                self::assertSame(array_map('strval', Settings::EXAM), $values);
            } elseif ($name === 'examReview') {
                self::assertSame(\Makewert\Qwissit\Local\Engine::REVIEWS, $values);
            } elseif ($name === 'firstTab') {
                self::assertSame(array_merge([''], Settings::TABS), $values);
            } elseif ($name === 'display') {
                self::assertSame(array_merge([''], Settings::DISPLAYS), $values);
            } elseif ($name === 'window') {
                self::assertSame(['', '1', '0'], $values);
            }
        }
        // a change of the set or the scope loads the form again (the courses depend on the set)
        self::assertSame('reload', (string)$fields['set']->onChange);
        self::assertSame('reload', (string)$fields['scope']->onChange);
        self::assertSame('FIELD:scope:=:course', (string)$fields['course']->displayCond);
        self::assertSame('FIELD:scope:=:set', (string)$fields['setExam']->displayCond);
        // "Buttons" always plays in a window: the choice of the window only for the other displays
        self::assertSame('reload', (string)$fields['display']->onChange);
        self::assertSame('FIELD:display:!=:buttons', (string)$fields['window']->displayCond);
    }

    #[DataProvider('generations')]
    public function testANewElementStartsWithTheValuesOfTheForm(int $major): void
    {
        $defaults = FlexForm::defaults($major);
        self::assertSame(['sDEF', 'sTabs', 'sDisplay', 'sAccess'], array_keys($defaults['data']));
        $flat = [];
        foreach ($defaults['data'] as $sheet) {
            foreach ($sheet['lDEF'] as $field => $value) {
                self::assertSame(['vDEF'], array_keys($value));
                $flat[$field] = $value['vDEF'];
            }
        }
        self::assertSame('course', $flat['scope']);
        self::assertSame('0', $flat['learn'], 'a new element starts without the learning page');
        self::assertSame('lpe', $flat['tabOrder']);
        // read as the frontend reads it: with a set and a course it is a course element with these values
        $settings = Settings::fromFlex(['set' => 'q:3', 'course' => '9'] + $flat, 4, 2);
        self::assertSame('course', $settings['scope']);
        self::assertFalse($settings['learn']);
        self::assertTrue($settings['practise']);
        self::assertTrue($settings['exam']);
        self::assertTrue($settings['setExam']);
        self::assertSame(20, $settings['questions']);
        self::assertSame(30, $settings['examQuestions']);
        self::assertSame(0, $settings['timeLimit']);
        self::assertSame(80, $settings['pass']);
        self::assertFalse($settings['guests']);
        self::assertSame(0, $settings['loginPage']);
        self::assertSame(['learn', 'practise', 'exam'], $settings['tabOrder']);
        self::assertSame('', $settings['firstTab']);
        // display and window: empty = the setting of the site
        self::assertSame('', $settings['display']);
        self::assertSame('', $settings['window']);
        self::assertSame('buttons', Settings::fromFlex(['display' => 'buttons', 'window' => '1'] + $flat, 4, 2)['display']);
        self::assertSame('1', Settings::fromFlex(['window' => '1'] + $flat, 4, 2)['window']);
        self::assertSame('', Settings::fromFlex(['display' => 'tiles', 'window' => 'yes'] + $flat, 4, 2)['display']);
    }

    /** @return array<string,string> key => text of a backend label file */
    private static function labels(string $file): array
    {
        $xml = simplexml_load_string((string)file_get_contents(self::root() . '/Resources/Private/Language/' . $file));
        self::assertNotFalse($xml, $file . ' is no XML');
        $out = [];
        foreach ($xml->file->body->{'trans-unit'} as $unit) {
            // by xpath: "->target" on an XML node looks like a removed property of TYPO3 to the extension scanner
            $target = $unit->xpath('*[local-name()="target"]');
            $out[(string)$unit['id']] = $target ? (string)$target[0] : (string)$unit->source;
        }
        return $out;
    }

    public function testEveryLabelOfFormsRecordsAndModuleExistsInEveryLanguage(): void
    {
        $used = ['be' => [], 'mod' => []];
        $sources = [FlexForm::xml(11), FlexForm::xml(14), (string)file_get_contents(self::root() . '/ext_localconf.php')];
        $folders = [self::root() . '/Classes', self::root() . '/Configuration'];
        foreach ($folders as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (in_array($file->getExtension(), ['php', 'yaml', 'tsconfig', 'typoscript'], true)) {
                    $sources[] = (string)file_get_contents($file->getPathname());
                }
            }
        }
        foreach ($sources as $source) {
            preg_match_all('/locallang_(be|mod)\.xlf:([A-Za-z0-9_.\-]+)/', $source, $m, PREG_SET_ORDER);
            foreach ($m as $one) {
                $used[$one[1]][rtrim($one[2], '.')] = true;
            }
            // labels of records: Tca::LL . 'course.title'
            preg_match_all('/\bLL \. \'([A-Za-z0-9_.\-]+)\'/', $source, $m);
            foreach ($m[1] as $key) {
                $used['be'][$key] = true;
            }
        }
        self::assertGreaterThan(40, count($used['be']), 'labels found');
        foreach ($used as $kind => $keys) {
            foreach (['', 'de.', 'es.', 'fr.'] as $prefix) {
                $file = $prefix . 'locallang_' . $kind . '.xlf';
                $labels = self::labels($file);
                foreach (array_keys($keys) as $key) {
                    self::assertArrayHasKey($key, $labels, $file . ': label missing (python3 Build/labels_be.py)');
                    self::assertNotSame('', trim($labels[$key]), $file . ': label empty: ' . $key);
                }
            }
        }
    }

    public function testTheColoursAreSettingsOfTheSiteNotOfTheExtensionConfiguration(): void
    {
        // one place for the display: module Qwissit › Settings › Display (the extension configuration offers nothing)
        self::assertFileDoesNotExist(self::root() . '/ext_conf_template.txt');
        self::assertSame(['accentColor' => 'accent_color', 'mainColor' => 'main_color', 'tileColor' => 'tile_color'], \Makewert\Qwissit\Frontend\Renderer::COLOURS);
        $module = (string)file_get_contents(self::root() . '/Classes/Backend/ModuleController.php');
        self::assertStringContainsString("name=\"colour_field\"", $module);
    }

    public function testNumbersOfTheChartsCannotLeaveTheirScriptElement(): void
    {
        $evil = '</script><script>alert(1)</script><!-- & \' "';
        $html = ResultsCharts::html(['now' => ['name' => $evil], 'rangeName' => $evil, 'top' => [['name' => $evil, 'rounds' => 3]]]);
        self::assertStringStartsWith('<div data-qw-stats></div><script type="application/json" id="qw-stats">', $html);
        self::assertStringEndsWith('</script>', $html);
        $json = substr($html, strlen('<div data-qw-stats></div><script type="application/json" id="qw-stats">'), -strlen('</script>'));
        self::assertStringNotContainsString('<', $json);
        self::assertStringNotContainsString('>', $json);
        self::assertStringNotContainsString('&', $json);
        self::assertStringNotContainsString("'", $json);
        $data = json_decode($json, true);
        self::assertIsArray($data);
        self::assertSame($evil, $data['top'][0]['name'], 'the text itself arrives unchanged');
        self::assertSame('en', $data['lang']);
        self::assertSame('%d %', $data['texts']['percent']);
        self::assertSame($evil . ': People', $data['texts']['nowPeople']);
        self::assertSame($evil . ' · finished rounds: %s', $data['texts']['sharesSub']);
        self::assertSame(Stats::LEVELS, array_keys($data['texts']['levels']));
        foreach ($data['texts'] as $key => $text) {
            self::assertNotSame('', $text, $key);
        }
    }

    public function testChartsWithTextThatIsNoUtf8StillGiveJson(): void
    {
        $html = ResultsCharts::html(['now' => ['name' => "\xff"], 'rangeName' => 'x']);
        self::assertStringContainsString('<script type="application/json" id="qw-stats">{}</script>', $html);
    }

    public function testHowItIsCountedIsPlainText(): void
    {
        $html = ResultsCharts::how();
        self::assertStringStartsWith('<details class="qw-how"><summary>How it is counted</summary>', $html);
        self::assertSame(4, substr_count($html, '<p><b>'));
        self::assertSame('', preg_replace('@</?(details|summary|p|b)( class="qw-how")?>@', '', (string)preg_replace('/[^<>]*(<[^>]*>)?/', '$1', $html)), 'only the tags of the note');
    }

    public function testSetsAreSortedByNameWithUmlautsAtTheirLetter(): void
    {
        $sorted = array_column(ItemsProc::sorted([['name' => 'Zebra'], ['name' => 'apple'], ['name' => 'Ärzte'], ['name' => 'Banana'], ['id' => 5], ['name' => 'Set 10'], ['name' => 'Set 9']]), 'name');
        self::assertSame(['apple', 'Banana'], array_values(array_intersect($sorted, ['apple', 'Banana'])), 'capitals do not come first');
        self::assertLessThan(array_search('Zebra', $sorted, true), array_search('Banana', $sorted, true));
        if (class_exists(\Collator::class)) {
            self::assertLessThan(array_search('Banana', $sorted, true), array_search('Ärzte', $sorted, true), 'Ä sorts at A');
        }
        self::assertCount(6, $sorted);
        self::assertSame([], ItemsProc::sorted([]));
        // sets with the same name can be told apart in the list, a name that stands alone stays as it is
        self::assertSame(
            [2 => 'House rules [2]', 5 => 'house rules [5]', 7 => 'Fire safety'],
            ItemsProc::distinctNames([['id' => 2, 'name' => 'House rules'], ['id' => '5', 'name' => 'house rules'], ['id' => 7, 'name' => 'Fire safety']])
        );
        self::assertSame([], ItemsProc::distinctNames([]));
    }
}
