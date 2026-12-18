<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Content;

use Makewert\Qwissit\Content\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Settings of an element from the values of its FlexForm: defaults, limits, the order of the tabs, what a uid of a
 * set element plays, and the target of a round at Qwissit.
 */
final class SettingsTest extends TestCase
{
    public function testDefaultsOfAnElementWithOnlySetAndCourse(): void
    {
        $s = Settings::fromFlex(['set' => 'q:12', 'course' => '254'], 4, 3);
        self::assertSame('4', $s['uid']);
        self::assertSame(4, $s['contentUid']);
        self::assertSame(3, $s['page']);
        self::assertSame('qwissit', $s['source']);
        self::assertSame(12, $s['set']);
        self::assertSame('course', $s['scope']);
        self::assertSame(254, $s['course']);
        // An element saved before the field existed keeps the learning page (the form starts new ones without it).
        self::assertTrue($s['learn']);
        self::assertTrue($s['practise']);
        self::assertTrue($s['exam']);
        self::assertSame(20, $s['questions']);
        self::assertSame(30, $s['examQuestions']);
        self::assertSame(0, $s['timeLimit']);
        self::assertSame(80, $s['pass']);
        // An element saved before the field existed shows every question after the exam, as before.
        self::assertSame('all', $s['examReview']);
        self::assertFalse($s['guests']);
        self::assertSame(0, $s['loginPage']);
        self::assertTrue($s['setExam']);
        self::assertSame(['learn', 'practise', 'exam'], $s['tabOrder']);
        self::assertSame('', $s['firstTab']);
    }

    public function testOwnSetsCarryTheSourceLocal(): void
    {
        $s = Settings::fromFlex(['set' => 'l:7', 'course' => 3], 9, 1);
        self::assertSame('local', $s['source']);
        self::assertSame(7, $s['set']);
    }

    public static function setValues(): array
    {
        return [
            'empty' => ['', 'qwissit', 0],
            'no number' => ['q:', 'qwissit', 0],
            'negative' => ['q:-5', 'qwissit', 0],
            'text' => ['q:abc', 'qwissit', 0],
            'own without number' => ['l:', 'local', 0],
            'number with rest' => ['q:12abc', 'qwissit', 12],
        ];
    }

    #[DataProvider('setValues')]
    public function testASetValueThatIsNoSetGivesNoSet(string $value, string $source, int $set): void
    {
        $s = Settings::fromFlex(['set' => $value, 'course' => 1], 1, 1);
        self::assertSame($source, $s['source']);
        self::assertSame($set, $s['set']);
    }

    public static function numbers(): array
    {
        return [
            // field, value, expected
            ['questions', '6', 6], ['questions', '12', 12], ['questions', '20', 20], ['questions', '7', 20], ['questions', '', 20], ['questions', '-6', 20],
            ['examQuestions', '12', 12], ['examQuestions', '20', 20], ['examQuestions', '30', 30], ['examQuestions', '6', 30], ['examQuestions', '999', 30],
            ['timeLimit', '45', 45], ['timeLimit', '-3', 0], ['timeLimit', '601', 600], ['timeLimit', 'abc', 0],
            ['pass', '0', 0], ['pass', '100', 100], ['pass', '101', 100], ['pass', '-1', 0], ['pass', '55', 55],
            ['loginPage', '17', 17], ['loginPage', '-17', 0],
        ];
    }

    #[DataProvider('numbers')]
    public function testNumbersStayInsideTheirLimits(string $field, string $value, int $expected): void
    {
        $s = Settings::fromFlex(['set' => 'q:1', 'course' => 1, $field => $value], 1, 1);
        self::assertSame($expected, $s[$field]);
    }

    public function testCheckboxesReadZeroFalseNoAndOffAsOff(): void
    {
        foreach (['0', 'false', 'FALSE', 'no', 'off', 0] as $off) {
            $s = Settings::fromFlex(['set' => 'q:1', 'course' => 1, 'learn' => $off, 'practise' => $off, 'guests' => $off, 'setExam' => $off], 1, 1);
            self::assertFalse($s['learn'], var_export($off, true));
            self::assertFalse($s['practise'], var_export($off, true));
            self::assertFalse($s['guests'], var_export($off, true));
            self::assertFalse($s['setExam'], var_export($off, true));
        }
        foreach (['1', 1, 'true', 'yes', 'on'] as $on) {
            $s = Settings::fromFlex(['set' => 'q:1', 'course' => 1, 'learn' => $on, 'guests' => $on], 1, 1);
            self::assertTrue($s['learn'], var_export($on, true));
            self::assertTrue($s['guests'], var_export($on, true));
        }
        // No value: the fallback of each field.
        $s = Settings::fromFlex(['set' => 'q:1', 'course' => 1, 'learn' => '', 'guests' => ''], 1, 1);
        self::assertTrue($s['learn']);
        self::assertFalse($s['guests']);
    }

    public static function tabOrders(): array
    {
        return [
            ['lpe', ['learn', 'practise', 'exam']],
            ['ple', ['practise', 'learn', 'exam']],
            ['pel', ['practise', 'exam', 'learn']],
            ['elp', ['exam', 'learn', 'practise']],
            ['ELP', ['exam', 'learn', 'practise']],
            // a letter twice: the missing tab comes last
            ['ppe', ['practise', 'exam', 'learn']],
            ['', ['learn', 'practise', 'exam']],
            ['xyz', ['learn', 'practise', 'exam']],
            ['lp', ['learn', 'practise', 'exam']],
            ['learn,practise,exam', ['learn', 'practise', 'exam']],
        ];
    }

    #[DataProvider('tabOrders')]
    public function testOrderOfTheTabsAlwaysNamesAllThree(string $code, array $expected): void
    {
        self::assertSame($expected, Settings::fromFlex(['set' => 'q:1', 'course' => 1, 'tabOrder' => $code], 1, 1)['tabOrder']);
    }

    public function testFirstTabOnlyAKnownTab(): void
    {
        self::assertSame('exam', Settings::fromFlex(['set' => 'q:1', 'course' => 1, 'firstTab' => 'Exam'], 1, 1)['firstTab']);
        self::assertSame('', Settings::fromFlex(['set' => 'q:1', 'course' => 1, 'firstTab' => 'results'], 1, 1)['firstTab']);
    }

    public function testACourseElementWithoutCourseIsTheExamOfTheWholeSet(): void
    {
        $s = Settings::fromFlex(['set' => 'q:12', 'scope' => 'course', 'course' => '', 'learn' => '1', 'practise' => '1', 'exam' => '0'], 4, 3);
        self::assertSame('exam', $s['scope']);
        self::assertSame(0, $s['course']);
        self::assertFalse($s['learn']);
        self::assertFalse($s['practise']);
        self::assertTrue($s['exam'], 'the exam is the only thing such an element has');
    }

    public function testScopeSetAndExamDropTheCourse(): void
    {
        $set = Settings::fromFlex(['set' => 'q:12', 'scope' => 'set', 'course' => '254'], 4, 3);
        self::assertSame('set', $set['scope']);
        self::assertSame(0, $set['course']);
        $exam = Settings::fromFlex(['set' => 'q:12', 'scope' => 'exam', 'course' => '254'], 4, 3);
        self::assertSame('exam', $exam['scope']);
        self::assertSame(0, $exam['course']);
        // an unknown scope is a course element
        self::assertSame('course', Settings::fromFlex(['set' => 'q:12', 'scope' => 'everything', 'course' => '254'], 4, 3)['scope']);
    }

    public function testUidOfTheDefaultLanguage(): void
    {
        self::assertSame(4, Settings::defaultUid(['uid' => 4, 'sys_language_uid' => 0, 'l18n_parent' => 0]));
        self::assertSame(4, Settings::defaultUid(['uid' => 9, 'sys_language_uid' => 1, 'l18n_parent' => 4]));
        // a translation in free mode (no parent) counts on its own
        self::assertSame(9, Settings::defaultUid(['uid' => 9, 'sys_language_uid' => 1, 'l18n_parent' => 0]));
        // "all languages" is its own record
        self::assertSame(9, Settings::defaultUid(['uid' => 9, 'sys_language_uid' => -1, 'l18n_parent' => 4]));
        self::assertSame(9, Settings::defaultUid(['uid' => 9]));
    }

    public function testRowOfAnotherContentTypeHasNoSettings(): void
    {
        self::assertNull(Settings::fromRow(['uid' => 1, 'pid' => 1, 'CType' => 'text']));
        self::assertNull(Settings::fromRow(['uid' => 1, 'pid' => 1, 'CType' => Settings::CTYPE_PROGRESS]));
        self::assertNull(Settings::fromRow(['uid' => 1, 'pid' => 1]));
    }

    public static function activities(): array
    {
        return [
            ['t3-4', [4, '4']],
            ['t3-11c254', [11, '11c254']],
            ['t3-4294967295', [4294967295, '4294967295']],
            ['t3-0', null],
            ['t3-04', null],
            ['t3-4c0', null],
            ['t3-4c', null],
            ['t3-4c5c6', null],
            ['t3-12345678901', null],
            ['wp-4', null],
            ['t3-4 ', null],
            ["t3-4\n", null],
            ['t3--4', null],
            ['', null],
        ];
    }

    #[DataProvider('activities')]
    public function testActivityIdsAreReadStrictly(string $activity, ?array $expected): void
    {
        self::assertSame($expected, Settings::parseActivity($activity));
    }

    public function testActivityRoundTrip(): void
    {
        self::assertSame('t3-11c254', Settings::activity('11c254'));
        self::assertSame([11, '11c254'], Settings::parseActivity(Settings::activity('11c254')));
    }

    public function testWhatAUidOfACourseElementPlays(): void
    {
        $element = Settings::fromFlex(['set' => 'q:12', 'course' => '254'], 4, 3);
        self::assertSame($element, Settings::find($element, '4'));
        self::assertNull(Settings::find($element, '4c254'), 'a course element has no courses below it');
        self::assertNull(Settings::find($element, '5'));
        self::assertNull(Settings::find($element, ''));
    }

    public function testWhatAUidOfASetElementPlays(): void
    {
        $element = Settings::fromFlex(['set' => 'q:12', 'scope' => 'set', 'pass' => '70'], 11, 9);
        $exam = Settings::find($element, '11');
        self::assertNotNull($exam);
        self::assertSame('exam', $exam['scope']);
        self::assertSame(0, $exam['course']);
        self::assertSame('11', $exam['uid'], 'the exam of the set counts under the uid of the element');
        self::assertSame('11', $exam['parent']);
        self::assertFalse($exam['learn']);
        self::assertFalse($exam['practise']);
        self::assertTrue($exam['exam']);
        self::assertSame(70, $exam['pass']);

        $course = Settings::find($element, '11c254');
        self::assertNotNull($course);
        self::assertSame('course', $course['scope']);
        self::assertSame(254, $course['course']);
        self::assertSame('11c254', $course['uid']);
        self::assertSame('11', $course['parent']);
        self::assertSame(11, $course['contentUid']);
        self::assertFalse($course['setExam']);
        self::assertSame(12, $course['set']);

        foreach (['11c0', '11c', '11c254c3', '12c254', '111c254', '11C254', '11c254 ', '1c254', '11c-3', '11c2.5'] as $forged) {
            self::assertNull(Settings::find($element, $forged), $forged);
        }
    }

    public function testASetElementWithoutExamPlaysNothingUnderItsOwnUid(): void
    {
        $element = Settings::fromFlex(['set' => 'q:12', 'scope' => 'set', 'setExam' => '0'], 11, 9);
        self::assertNull(Settings::find($element, '11'));
        self::assertNotNull(Settings::find($element, '11c254'));
    }

    public function testWhatTheExamShowsAtItsEnd(): void
    {
        foreach (['all' => 'all', 'right' => 'right', 'none' => 'none', 'wrong' => 'all', '' => 'all', 'NONE' => 'all'] as $value => $expected) {
            self::assertSame($expected, Settings::fromFlex(['set' => 'q:1', 'course' => 1, 'examReview' => (string)$value], 1, 1)['examReview'], (string)$value);
        }
    }

    public function testTargetOfARound(): void
    {
        $s = Settings::fromFlex(['set' => 'q:12', 'course' => '254', 'questions' => '12', 'examQuestions' => '20', 'timeLimit' => '45'], 4, 3);
        self::assertSame(['set' => 12, 'course' => 254, 'mode' => 'level', 'level' => 'medium', 'questions' => 12], Settings::target($s, 'medium'));
        self::assertSame(['set' => 12, 'course' => 254, 'mode' => 'trial'], Settings::target($s, 'trial'));
        self::assertSame(
            ['set' => 12, 'course' => 254, 'mode' => 'exam', 'questions' => 20, 'time_limit' => 45, 'pausable' => false, 'review' => 'all'],
            Settings::target($s, 'exam')
        );
        // what the exam shows at its end goes to Qwissit (or the engine of own sets) with the round
        foreach (['right', 'none'] as $review) {
            $chosen = Settings::fromFlex(['set' => 'q:12', 'course' => '254', 'examReview' => $review], 4, 3);
            self::assertSame($review, Settings::target($chosen, 'exam')['review']);
            self::assertSame($review, Settings::target(Settings::setExam($chosen), 'exam')['review'], 'the exam of a set element as well');
            self::assertArrayNotHasKey('review', Settings::target($chosen, 'easy'));
        }
        // The exam of a whole set names no course.
        $exam = Settings::fromFlex(['set' => 'q:12', 'scope' => 'exam'], 4, 3);
        self::assertNull(Settings::target($exam, 'exam')['course']);
    }
}
