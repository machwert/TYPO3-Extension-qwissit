<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Local;

use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Local\LocalError;
use Makewert\Qwissit\Local\Questions;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\T;
use Makewert\Qwissit\Tests\Support\Installations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/Installations.php';

/**
 * Own sets without a database: the signed tokens of a round, what a complete question is, colours and plain text,
 * and how an exam spreads over the levels.
 */
final class RulesTest extends TestCase
{
    protected function setUp(): void
    {
        T::setLang('en');
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = str_repeat('k', 96);
    }

    public function testATokenIsReadBackOnlyForItsPurposeAndItsSite(): void
    {
        $site = Installations::make(['uid' => 5, 'salt' => 'salt-a']);
        $token = Engine::sign($site, 'start', 4711, time() + 600);
        self::assertMatchesRegularExpression('/^l1\.4711\.\d+\.[a-f0-9]{40}$/D', $token);
        self::assertTrue(Engine::isLocal($token));
        self::assertSame(4711, Engine::read($site, 'start', $token));

        foreach ([
            'another purpose' => [$site, 'session'],
            'another site' => [Installations::make(['uid' => 6, 'salt' => 'salt-a']), 'start'],
            'another salt' => [Installations::make(['uid' => 5, 'salt' => 'salt-b']), 'start'],
        ] as $name => [$installation, $purpose]) {
            try {
                Engine::read($installation, $purpose, $token);
                self::fail($name . ': token accepted');
            } catch (LocalError $e) {
                self::assertSame(401, $e->status, $name);
                self::assertSame($purpose . '_token', $e->codeName, $name);
            }
        }
    }

    public function testATokenDependsOnTheEncryptionKeyOfTheSystem(): void
    {
        $site = Installations::make(['uid' => 5, 'salt' => 'salt-a']);
        $token = Engine::sign($site, 'start', 1, time() + 600);
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = str_repeat('x', 96);
        $this->expectException(LocalError::class);
        Engine::read($site, 'start', $token);
    }

    public static function forged(): array
    {
        return [
            'empty' => [''],
            'no prefix' => ['4711.9999999999.' . str_repeat('a', 40)],
            'another prefix' => ['l2.4711.9999999999.' . str_repeat('a', 40)],
            'wrong signature' => ['l1.4711.9999999999.' . str_repeat('a', 40)],
            'short signature' => ['l1.4711.9999999999.' . str_repeat('a', 39)],
            'capitals' => ['l1.4711.9999999999.' . str_repeat('A', 40)],
            'no round' => ['l1..9999999999.' . str_repeat('a', 40)],
            'negative round' => ['l1.-1.9999999999.' . str_repeat('a', 40)],
            'a part more' => ['l1.4711.9999999999.' . str_repeat('a', 40) . '.x'],
            'token of qwissit' => ['eyJhbGciOiJIUzI1NiJ9.eyJhIjoxfQ.c2ln'],
        ];
    }

    #[DataProvider('forged')]
    public function testAForgedTokenIsRefused(string $token): void
    {
        try {
            Engine::read(Installations::make(), 'result', $token);
            self::fail('token accepted');
        } catch (LocalError $e) {
            self::assertSame(401, $e->status);
            self::assertSame('result_token', $e->codeName);
        }
    }

    public function testAChangedTokenIsRefused(): void
    {
        $site = Installations::make();
        $token = Engine::sign($site, 'result', 4711, time() + 600);
        [$prefix, $round, $expires, $signature] = explode('.', $token);
        $changes = [
            'another round' => implode('.', [$prefix, '4712', $expires, $signature]),
            'a longer life' => implode('.', [$prefix, $round, (string)((int)$expires + 1), $signature]),
            'a line end' => $token . "\n",
            'a space' => ' ' . $token,
        ];
        foreach ($changes as $name => $changed) {
            try {
                Engine::read($site, 'result', $changed);
                self::fail($name . ': token accepted');
            } catch (LocalError $e) {
                self::assertSame('result_token', $e->codeName, $name);
            }
        }
    }

    public function testAnExpiredTokenSaysSo(): void
    {
        $site = Installations::make();
        try {
            Engine::read($site, 'start', Engine::sign($site, 'start', 4711, time() - 1));
            self::fail('token accepted');
        } catch (LocalError $e) {
            self::assertSame(401, $e->status);
            self::assertSame('start_expired', $e->codeName);
        }
        self::assertSame(4711, Engine::read($site, 'start', Engine::sign($site, 'start', 4711, time() + 2)));
    }

    public function testErrorOfARoundAnswersLikeTheServer(): void
    {
        $e = new LocalError(410, 'token_used', 'This start token was already used');
        self::assertSame(410, $e->status);
        self::assertSame(['error' => 'token_used', 'message' => 'This start token was already used'], $e->body());
        $bare = new LocalError();
        self::assertSame(400, $bare->status);
        self::assertSame(['error' => 'local', 'message' => 'local'], $bare->body());
    }

    public function testNumbersOfAnswersHideTheirPlaces(): void
    {
        $alias = Engine::aliases(17, 4, 'salt-of-the-round');
        ksort($alias);
        self::assertSame([1, 2, 3, 4], array_keys($alias));
        $numbers = array_values($alias);
        sort($numbers);
        self::assertSame([1, 2, 3, 4], $numbers, 'every number once');
        self::assertSame(Engine::aliases(17, 4, 'salt-of-the-round'), Engine::aliases(17, 4, 'salt-of-the-round'), 'the same in every call of a round');
        // another round or another question: over many questions the order differs
        $same = 0;
        for ($question = 1; $question <= 40; $question++) {
            $same += Engine::aliases($question, 4, 'salt-a') === Engine::aliases($question, 4, 'salt-b') ? 1 : 0;
        }
        self::assertLessThan(20, $same);
        self::assertSame([1 => 1], Engine::aliases(17, 1, 'x'));
        self::assertSame([], Engine::aliases(17, -3, 'x'));
    }

    public static function quotas(): array
    {
        return [
            'no questions' => [[], 12, []],
            'empty pools' => [['a' => 0, 'b' => 0], 12, []],
            'one pool' => [['a' => 40], 12, ['a' => 12]],
            'fewer questions than asked' => [['a' => 3, 'b' => 2], 12, ['a' => 3, 'b' => 2]],
            'equal pools' => [['a' => 10, 'b' => 10, 'c' => 10], 12, ['a' => 4, 'b' => 4, 'c' => 4]],
            'a small pool keeps one question' => [['a' => 100, 'b' => 1, 'c' => 1], 12, ['a' => 10, 'b' => 1, 'c' => 1]],
            'more pools than questions' => [['a' => 5, 'b' => 5, 'c' => 5, 'd' => 5], 2, null],
            'an empty pool is left out' => [['a' => 6, 'b' => 0], 4, ['a' => 4]],
        ];
    }

    #[DataProvider('quotas')]
    public function testShareOfEveryPoolInAnExam(array $sizes, int $count, ?array $expected): void
    {
        $quota = Engine::examQuota($sizes, $count);
        if ($expected !== null) {
            ksort($quota);
            self::assertSame($expected, $quota);
        }
        self::assertSame(min($count, array_sum($sizes)), array_sum($quota), 'exactly as many questions as asked, or all there are');
        foreach ($quota as $pool => $taken) {
            self::assertGreaterThanOrEqual(0, $taken);
            self::assertLessThanOrEqual($sizes[$pool], $taken, 'no more than the pool has');
        }
    }

    public function testAnExamNeverTakesAQuestionTwiceOrMoreThanAsked(): void
    {
        for ($run = 0; $run < 25; $run++) {
            $pools = ['easy' => range(1, 1 + $run), 'medium' => range(100, 100 + ($run * 3) % 7), 'hard' => $run % 4 === 0 ? [] : range(200, 203)];
            $count = 1 + $run % 12;
            $picked = Engine::pickExam($pools, $count);
            $all = array_merge(...array_values($pools));
            self::assertCount(min($count, count($all)), $picked);
            self::assertSame(count($picked), count(array_unique($picked)));
            self::assertSame([], array_diff($picked, $all));
        }
        self::assertSame([], Engine::pickExam([], 12));
    }

    public function testPracticeFillsUpWithKnownQuestions(): void
    {
        $picked = Engine::pickPractice([1, 2, 3, 4, 5], [1, 2, 3], 4);
        self::assertCount(4, $picked);
        self::assertContains(4, $picked);
        self::assertContains(5, $picked);
        sort($picked);
        self::assertCount(4, array_unique($picked));
        // the first places belong to the unknown ones
        for ($run = 0; $run < 10; $run++) {
            $first = array_slice(Engine::pickPractice([1, 2, 3, 4, 5], [1, 2, 3], 5), 0, 2);
            sort($first);
            self::assertSame([4, 5], $first);
        }
        self::assertSame([], Engine::pickPractice([], [], 6));
        self::assertCount(3, Engine::pickPractice([1, 2, 3], [1, 2, 3], 20), 'everything known: all of them again');
    }

    public function testExplanationOfARoundIsShortPlainText(): void
    {
        self::assertSame('The 112 reaches the fire brigade.', Engine::summary('<p>The <b>112</b> reaches<br>the fire brigade.</p><script>alert(1)</script>'));
        $long = Engine::summary('<p>' . str_repeat('word ', 300) . '</p>');
        self::assertLessThanOrEqual(Engine::EXPLANATION_LENGTH, mb_strlen($long));
        self::assertStringEndsWith('word…', $long);
        self::assertSame('', Engine::summary(''));
        self::assertSame('', Engine::summary('<style>p{color:red}</style>'));
        // one long word without a space is cut hard
        self::assertSame(Engine::EXPLANATION_LENGTH, mb_strlen(Engine::summary(str_repeat('ä', 900))));
    }

    public function testPlainTextKeepsWordsApart(): void
    {
        self::assertSame('One Two Three Four', Sets::plain('<p>One</p><p>Two<br>Three</p><ul><li>Four</li></ul>'));
        self::assertSame('5 < 7 & "x"', Sets::plain('5 &lt; 7 &amp; &quot;x&quot;'));
        self::assertSame('a b', Sets::plain("a\n\n\t b<style>.x{}</style><script>y()</script>"));
        self::assertSame('', Sets::plain(''));
    }

    public function testColourOfAnOwnSet(): void
    {
        self::assertSame('#CF5F30', Sets::color('#cf5f30'));
        self::assertSame('#AABBCC', Sets::color(' #abc '));
        self::assertSame(Sets::COLORS[2], Sets::color(''));
        self::assertSame(Sets::COLORS[2], Sets::color('red'));
        self::assertSame(Sets::COLORS[2], Sets::color('#12345'));
        self::assertSame(Sets::COLORS[2], Sets::color('#cf5f30;x'));
        self::assertSame(Sets::COLORS[2], Sets::color("#cf5f3\n"));
        foreach (Sets::COLORS as $color) {
            self::assertSame($color, Sets::color($color));
        }
    }

    public function testWhatIsMissingInAQuestion(): void
    {
        $two = [['t' => 'a', 'right' => true], ['t' => 'b', 'right' => false]];
        self::assertSame([], Questions::problems('Q?', $two));
        self::assertSame(['The question has no text.'], Questions::problems("  \n", $two));
        self::assertSame(['At least 2 answers are needed.'], Questions::problems('Q?', []));
        self::assertSame(['At least 2 answers are needed.'], Questions::problems('Q?', [['t' => 'a', 'right' => true]]));
        self::assertSame(['Mark at least one answer as right.'], Questions::problems('Q?', [['t' => 'a', 'right' => false], ['t' => 'b', 'right' => false]]));
        self::assertSame(['At most 6 answers are possible.'], Questions::problems('Q?', array_fill(0, 7, ['t' => 'a', 'right' => true])));
        self::assertSame([], Questions::problems('Q?', array_fill(0, 6, ['t' => 'a', 'right' => true])));
        self::assertCount(3, Questions::problems('', [['t' => 'a', 'right' => false]]), 'every reason is named');
        // records that are no question have no original
        self::assertSame(0, Questions::originalOf('tt_content', 5));
        self::assertSame(0, Questions::originalOf(Sets::QUESTION, 0));
    }
}
