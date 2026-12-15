<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Local;

use Makewert\Qwissit\Local\Engine;
use PHPUnit\Framework\TestCase;

/**
 * The engine of own sets answers like the one of the WordPress plugin: Tests/Fixtures/engine-cases.json is written
 * from the WordPress engine (Build/engine-fixtures.php) and checked by both test suites.
 */
final class EngineTest extends TestCase
{
    private static function cases(string $kind): array
    {
        $data = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/Fixtures/engine-cases.json'), true);
        return $data[$kind];
    }

    public function testNumbersOfAnswersAreTheOnesOfWordPressAndTheServer(): void
    {
        foreach (self::cases('aliases') as $case) {
            $alias = Engine::aliases($case['question'], $case['count'], $case['salt']);
            ksort($alias);
            self::assertSame($case['numbers'], array_values($alias), 'question ' . $case['question']);
        }
        self::assertSame([], Engine::aliases(1, 0, 'x'));
    }

    public function testExamTakesTheSameShareOfEachPool(): void
    {
        foreach (self::cases('exam') as $case) {
            $quota = Engine::examQuota($case['sizes'], $case['count']);
            ksort($quota);
            $want = $case['quota'];
            ksort($want);
            self::assertSame($want, $quota, json_encode($case['sizes']) . ' × ' . $case['count']);
        }
        // pickExam keeps the quota and takes every question once.
        $picked = Engine::pickExam(['a' => range(1, 30), 'b' => range(101, 110), 'c' => [201]], 12);
        self::assertCount(12, array_unique($picked));
        self::assertSame(1, count(array_filter($picked, static fn($id) => $id > 200)));
    }

    public function testPracticeTakesUnknownQuestionsFirst(): void
    {
        $picked = Engine::pickPractice([1, 2, 3, 4], [1, 2], 2);
        sort($picked);
        self::assertSame([3, 4], $picked);
        self::assertCount(1, Engine::pickPractice([5, 6], [], 0), 'at least one question');
    }

    public function testExplanationIsShortenedAsInWordPress(): void
    {
        foreach (self::cases('summary') as $case) {
            self::assertSame($case['text'], Engine::summary($case['html']));
        }
    }

    public function testTokensOfOwnRoundsAreKnownByTheirPrefix(): void
    {
        self::assertTrue(Engine::isLocal('l1.abc'));
        self::assertFalse(Engine::isLocal('eyJhbGciOi.x.y'));
    }
}
