<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Frontend;

use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Service\T;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The element "Qwissit quiz", the parts that need no site: state of a set, levels, tabs and their order, size of
 * an exam, start and result screens, frames, the text about a licence.
 */
final class BlockTest extends TestCase
{
    private const SET = ['id' => 12, 'name' => 'TCCD', 'color' => '#F49700', 'usable' => true, 'courses' => [
        ['id' => 254, 'name' => 'TypoScript', 'learning_page' => true, 'levels' => ['easy' => 30, 'medium' => 7, 'hard' => 0]],
        ['id' => 255, 'name' => 'Fluid', 'levels' => ['easy' => 4]],
    ]];

    protected function setUp(): void
    {
        T::setLang('en');
    }

    private static function settings(array $flex = []): array
    {
        return Settings::fromFlex($flex + ['set' => 'q:12', 'course' => '254'], 4, 3);
    }

    public function testStateOfASetOnThisSite(): void
    {
        self::assertNull(Block::state(null, null));
        self::assertNull(Block::state([], null));
        self::assertSame('full', Block::state(['id' => 1, 'usable' => true], null));
        self::assertSame('full', Block::state(['id' => 1, 'usable' => true], ['trial' => false]));
        self::assertSame('trial', Block::state(['id' => 1, 'usable' => false], ['trial' => true]));
        self::assertSame('locked', Block::state(['id' => 1, 'usable' => false], ['trial' => false]));
        // without a course (exam of the whole set) there is no trial
        self::assertSame('locked', Block::state(['id' => 1, 'usable' => false, 'trial' => true], null));
    }

    public function testLevelsWithQuestionsInTheirOrder(): void
    {
        self::assertSame(['easy' => 30, 'medium' => 7], Block::levels(self::SET['courses'][0]));
        self::assertSame(['easy' => 1, 'hard' => 2, 'extra' => 3], Block::levels(['levels' => ['extra' => 3, 'hard' => '2', 'easy' => 1, 'unknown' => 9, 'medium' => 0]]));
        self::assertSame([], Block::levels(null));
        self::assertSame([], Block::levels(['levels' => ['easy' => -4]]));
    }

    public function testAnExamTakesNoMoreQuestionsThanThereAre(): void
    {
        $settings = self::settings(['examQuestions' => '30']);
        self::assertSame(30, Block::examSize($settings, self::SET, self::SET['courses'][0]), '37 questions: the set number');
        self::assertSame(4, Block::examSize($settings, self::SET, self::SET['courses'][1]), 'a course of 4 questions');
        self::assertSame(30, Block::examSize($settings, self::SET, null), 'the whole set: 41 questions');
        self::assertSame(12, Block::examSize(self::settings(['examQuestions' => '12']), self::SET, null));
        // a catalogue without numbers: the set number stays
        self::assertSame(30, Block::examSize($settings, ['courses' => []], null));
        self::assertSame(30, Block::examSize($settings, [], ['id' => 1]));
    }

    public function testTabsOfACourseWithALicence(): void
    {
        $course = self::SET['courses'][0];
        self::assertSame(['learn', 'practise', 'exam'], Block::tabs(self::settings(), $course, 'full'));
        self::assertSame(['practise', 'exam'], Block::tabs(self::settings(['learn' => '0']), $course, 'full'));
        self::assertSame(['learn'], Block::tabs(self::settings(['practise' => '0', 'exam' => '0']), $course, 'full'));
        self::assertSame([], Block::tabs(self::settings(['learn' => '0', 'practise' => '0', 'exam' => '0']), $course, 'full'));
        // a course without a learning page has no such tab, whatever the element says
        self::assertSame(['practise', 'exam'], Block::tabs(self::settings(), self::SET['courses'][1], 'full'));
        // a course without questions has nothing to practise
        self::assertSame(['exam'], Block::tabs(self::settings(), ['id' => 9, 'levels' => []], 'full'));
        // … and a course of an own set without questions has no exam either
        self::assertSame([], Block::tabs(self::settings(), ['id' => 9, 'local' => true, 'levels' => []], 'full'));
        self::assertSame(['learn'], Block::tabs(self::settings(), ['id' => 9, 'local' => true, 'learning_page' => true, 'levels' => []], 'full'));
    }

    public function testTabsOfATrial(): void
    {
        $course = self::SET['courses'][0];
        self::assertSame(['learn', 'practise'], Block::tabs(self::settings(), $course, 'trial'), 'no exam in a trial');
        // the one trial round is there even when the element has no practice
        self::assertSame(['practise'], Block::tabs(self::settings(['learn' => '0', 'practise' => '0']), $course, 'trial'));
        self::assertSame([], Block::tabs(self::settings(['scope' => 'exam']), null, 'trial'), 'the exam of a whole set has no trial');
    }

    public function testExamOfTheWholeSetHasOnlyTheExam(): void
    {
        self::assertSame(['exam'], Block::tabs(self::settings(['scope' => 'exam']), null, 'full'));
    }

    public static function orders(): array
    {
        return [
            ['lpe', ['learn', 'practise', 'exam']],
            ['ple', ['practise', 'learn', 'exam']],
            ['pel', ['practise', 'exam', 'learn']],
            ['elp', ['exam', 'learn', 'practise']],
        ];
    }

    #[DataProvider('orders')]
    public function testTabsFollowTheChosenOrder(string $code, array $expected): void
    {
        self::assertSame($expected, Block::tabs(self::settings(['tabOrder' => $code]), self::SET['courses'][0], 'full'));
    }

    public function testFirstTabIsTheChosenOneIfItIsThere(): void
    {
        self::assertSame('exam', Block::firstTab(['firstTab' => 'exam'], ['learn', 'practise', 'exam']));
        self::assertSame('learn', Block::firstTab(['firstTab' => ''], ['learn', 'practise', 'exam']));
        self::assertSame('practise', Block::firstTab(['firstTab' => 'learn'], ['practise', 'exam']), 'the chosen tab is not there');
        self::assertSame('', Block::firstTab(['firstTab' => 'exam'], []));
        self::assertSame('practise', Block::firstTab([], ['practise']));
    }

    public function testNamesOfTheLevels(): void
    {
        self::assertSame('Easy', Block::levelName('easy'));
        self::assertSame('Exam', Block::levelName('exam'));
        self::assertSame('Trial', Block::levelName('trial'));
        self::assertSame('somethingelse', Block::levelName('somethingelse'));
    }

    public function testFrameIsClosedOffFromTheSite(): void
    {
        $frame = Block::frame('qw-4-learning', 'Learning "page"', ['data-x' => '"><script>']);
        self::assertStringContainsString('sandbox="allow-scripts"', $frame);
        self::assertStringNotContainsString('allow-same-origin', $frame);
        self::assertStringContainsString('referrerpolicy="no-referrer"', $frame);
        self::assertStringContainsString('title="Learning &quot;page&quot;"', $frame);
        self::assertStringContainsString('data-x="&quot;&gt;&lt;script&gt;"', $frame);
        self::assertStringNotContainsString(' src=', $frame, 'the page comes by a form post, never by an address');
    }

    public function testFullScreenButton(): void
    {
        $button = Block::fullButton();
        self::assertStringContainsString('data-qw-full', $button);
        self::assertStringContainsString('aria-pressed="false"', $button);
        self::assertStringContainsString('data-enter="Full screen"', $button);
        self::assertStringContainsString('data-exit="Exit full screen"', $button);
    }

    public function testStartScreenOfALevel(): void
    {
        $settings = self::settings(['questions' => '20', 'pass' => '0']);
        $course = self::SET['courses'][0];
        $html = Block::startScreen($settings, self::SET, $course, 'easy', null, [null, 0], true);
        self::assertStringContainsString('<h3>Easy · 20 questions</h3>', $html);
        self::assertStringContainsString('30 questions in this level, 20 per round. Unseen ones come first.', $html);
        self::assertStringContainsString('<button type="button" class="qw-go" data-qw-start="easy">Start round</button>', $html);
        self::assertSame(20, substr_count($html, '<i class="qw-t'));
        self::assertStringNotContainsString('Passed from', $html);

        // a level with fewer questions than a round has
        $medium = Block::startScreen($settings, self::SET, $course, 'medium', null, [null, 0], true);
        self::assertStringContainsString('<h3>Medium · 7 questions</h3>', $medium);
        self::assertStringContainsString('7 questions in this level, 7 per round.', $medium);
        self::assertSame(7, substr_count($medium, '<i class="qw-t'));

        $one = Block::startScreen($settings, self::SET, ['id' => 254, 'levels' => ['hard' => 1]], 'hard', null, [null, 0], true);
        self::assertStringContainsString('<h3>Hard · 1 question</h3>', $one);
        self::assertStringContainsString('1 question in this level, 1 per round.', $one);
    }

    public function testStartScreenShowsProgressAndTheBestResult(): void
    {
        $settings = self::settings(['pass' => '0']);
        $course = self::SET['courses'][0];
        $known = Block::startScreen($settings, self::SET, $course, 'easy', ['known' => 12, 'total' => 30], [null, 0], true);
        self::assertStringContainsString('So far 12 of 30 questions of this level right</p>', $known);
        $best = Block::startScreen($settings, self::SET, $course, 'easy', ['known' => 12, 'total' => 30], [85, 3], true);
        self::assertStringContainsString('So far 12 of 30 questions of this level right · best result 85 %', $best);
        self::assertStringContainsString('>New round</button>', $best);
        self::assertSame(8, substr_count($best, ' qw-on'), '12 of 30 known: 8 of 20 tiles');
    }

    public function testStartScreenNamesThePassMark(): void
    {
        $course = self::SET['courses'][0];
        $level = Block::startScreen(self::settings(['pass' => '80']), self::SET, $course, 'easy', null, [null, 0], true);
        self::assertStringContainsString('Unseen ones come first. Passed from 80 %.', $level);
        // a text without a full stop at its end gets one
        $known = Block::startScreen(self::settings(['pass' => '80']), self::SET, $course, 'easy', ['known' => 12, 'total' => 30], [null, 0], true);
        self::assertStringContainsString('of this level right. Passed from 80 %.', $known);
    }

    public function testStartScreenOfAnExam(): void
    {
        $settings = self::settings(['examQuestions' => '20', 'timeLimit' => '45']);
        $html = Block::startScreen($settings, self::SET, self::SET['courses'][0], 'exam', ['known' => 30, 'total' => 30], [90, 2], true);
        self::assertStringContainsString('<h3>Exam · 20 questions · 45 minutes</h3>', $html);
        self::assertStringContainsString('data-qw-start="exam">Start exam</button>', $html);
        self::assertStringNotContainsString(' qw-on', $html, 'the mosaic of an exam shows no progress');
        $noLimit = Block::startScreen(self::settings(['examQuestions' => '30']), self::SET, self::SET['courses'][1], 'exam', null, [null, 0], true);
        self::assertStringContainsString('<h3>Exam · 4 questions</h3>', $noLimit);
        self::assertStringNotContainsString('minutes', $noLimit);
        // an exam that does not show every question at its end says so before it starts; a level never does
        self::assertStringNotContainsString('At the end you see', $html);
        self::assertStringContainsString('<p>Questions from all levels. You see what was right at the end.', $html);
        $none = self::settings(['examReview' => 'none']);
        $noneHtml = Block::startScreen($none, self::SET, self::SET['courses'][0], 'exam', null, [null, 0], true);
        self::assertStringContainsString('<p>Questions from all levels. At the end you see your grade, but not which answers were right.', $noneHtml);
        // one sentence about the end, not two that contradict each other
        self::assertStringNotContainsString('You see what was right at the end.', $noneHtml);
        self::assertStringNotContainsString('At the end you see', Block::startScreen($none, self::SET, self::SET['courses'][0], 'easy', null, [null, 0], true));
        $right = self::settings(['examReview' => 'right']);
        $rightHtml = Block::startScreen($right, self::SET, self::SET['courses'][0], 'exam', null, [null, 0], true);
        self::assertStringContainsString('<p>Questions from all levels. At the end you see your grade and the questions you answered right.', $rightHtml);
        self::assertStringNotContainsString('You see what was right at the end.', $rightHtml);
    }

    public function testStartScreenOfATrial(): void
    {
        $html = Block::startScreen(self::settings(), self::SET, self::SET['courses'][0], 'trial', null, [null, 0], true);
        self::assertStringContainsString('<h3>Trial · 12 questions</h3>', $html);
        self::assertStringContainsString('data-qw-start="trial"', $html);
        self::assertSame(12, substr_count($html, '<i class="qw-t'));
    }

    public function testStartScreenWithoutTheRightToPlayHasNoButton(): void
    {
        $settings = self::settings();
        $course = self::SET['courses'][0];
        self::assertStringNotContainsString('<button', Block::startScreen($settings, self::SET, $course, 'easy', null, [null, 0], false));
        // the page from the page cache: a button that does nothing until the script has asked for this person
        $placeholder = Block::startScreen($settings, self::SET, $course, 'easy', null, [null, 0], false, true);
        self::assertStringContainsString('<button type="button" class="qw-go" disabled>Start round</button>', $placeholder);
        self::assertStringNotContainsString('data-qw-start', $placeholder);
    }

    public function testNamesOfTheCatalogueAreNeverPrintedAsHtml(): void
    {
        $set = ['id' => 12, 'name' => '<img src=x onerror=alert(1)>', 'color' => '#F49700', 'usable' => true];
        $course = ['id' => 1, 'name' => '<b>x</b>', 'levels' => ['easy' => 5]];
        $html = Block::startScreen(self::settings(), $set, $course, 'easy', null, [null, 0], true);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<b>x', $html);
        $done = Block::finishedScreen(self::settings(), $set, $course, 'easy', ['total' => 5, 'correct' => 5, 'grade' => 100], [100, 1], null);
        self::assertStringNotContainsString('<img', $done);
    }

    public function testResultScreenOfAPassedRound(): void
    {
        $settings = self::settings(['pass' => '80']);
        $html = Block::finishedScreen($settings, self::SET, self::SET['courses'][0], 'easy', ['total' => 20, 'correct' => 18, 'grade' => 90], [90, 1], ['known' => 18, 'total' => 30]);
        self::assertStringContainsString('<h3>Easy done · 90 %</h3>', $html);
        self::assertStringContainsString('18 of 20 right at the first try. Best result so far: 90 % · 1 round.', $html);
        self::assertStringContainsString('<span class="qw-pass">Passed</span>', $html);
        self::assertStringContainsString('<span class="qw-stamp" aria-hidden="true">Passed</span>', $html);
        self::assertStringContainsString('data-qw-start="easy">New round</button>', $html);
        self::assertStringContainsString('data-qw-review', $html);
        self::assertStringNotContainsString('You need at least', $html);
    }

    public function testResultScreenBelowThePassMark(): void
    {
        $settings = self::settings(['pass' => '80']);
        $html = Block::finishedScreen($settings, self::SET, self::SET['courses'][0], 'easy', ['total' => 20, 'correct' => 10, 'grade' => 50], [60, 3], null);
        self::assertStringContainsString('<span class="qw-pass qw-fail">Not passed</span>', $html);
        self::assertStringContainsString('qw-stamp qw-stamp-fail', $html);
        self::assertStringContainsString('Best result so far: 60 % · 3 rounds.', $html);
        self::assertStringContainsString("You need at least 80\u{00A0}%. Play a new round.", $html);
    }

    public function testThePassMarkCountsFromItsValueOn(): void
    {
        $settings = self::settings(['pass' => '80']);
        $at = Block::finishedScreen($settings, self::SET, null, 'easy', ['total' => 20, 'correct' => 16, 'grade' => 80], [80, 1], null);
        self::assertStringContainsString('<span class="qw-pass">Passed</span>', $at);
        $below = Block::finishedScreen($settings, self::SET, null, 'easy', ['total' => 20, 'correct' => 15, 'grade' => 79], [79, 1], null);
        self::assertStringContainsString('qw-fail', $below);
    }

    public function testResultScreenWithoutAPassMarkHasNoBadgeAndNoStamp(): void
    {
        $html = Block::finishedScreen(self::settings(['pass' => '0']), self::SET, self::SET['courses'][0], 'easy', ['total' => 0, 'correct' => 0, 'grade' => 0], [0, 1], null);
        self::assertStringNotContainsString('qw-pass', $html);
        self::assertStringNotContainsString('qw-stamp', $html);
        self::assertSame(1, substr_count($html, '<i class="qw-t'), 'a round without questions still shows one tile');
    }

    public static function prices(): array
    {
        return [
            'whole euros' => [['price_from' => 500, 'months' => 1, 'currency' => 'EUR'], 'From 5 € net for one month.'],
            'with cents' => [['price_from' => 119, 'months' => 1, 'currency' => 'EUR'], 'From 1,19 € net for one month.'],
            'thousands' => [['price_from' => 120000, 'months' => 1, 'currency' => 'EUR'], 'From 1.200 € net for one month.'],
            'no price' => [['price_from' => 0, 'months' => 1, 'currency' => 'EUR'], ''],
            'another term' => [['price_from' => 500, 'months' => 12, 'currency' => 'EUR'], ''],
            'another currency' => [['price_from' => 500, 'months' => 1, 'currency' => 'USD'], ''],
            'nothing' => [[], ''],
        ];
    }

    #[DataProvider('prices')]
    public function testTextAboutALicenceNamesThePriceOnlyWhenItIsKnown(array $licence, string $from): void
    {
        $set = ['id' => 12, 'name' => 'TCCD', 'license' => $licence];
        $trial = Block::licenceText($set, 'trial');
        self::assertStringStartsWith('TCCD runs as a trial', $trial);
        $locked = Block::licenceText($set, 'locked');
        self::assertStringStartsWith('TCCD needs a licence.', $locked);
        if ($from === '') {
            self::assertStringNotContainsString('From ', $trial);
            self::assertStringNotContainsString('From ', $locked);
        } else {
            self::assertStringEndsWith(' ' . $from, $trial);
            self::assertStringEndsWith(' ' . $from, $locked);
        }
    }
}
