<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Http;

use Makewert\Qwissit\Http\Proxy;
use PHPUnit\Framework\TestCase;

/** The calls of a round go on with their known fields only, each sanitized (as in the WordPress plugin). */
final class ProxyTest extends TestCase
{
    public function testUnknownFieldsAreDropped(): void
    {
        $call = Proxy::cleanCall('/lms/v1/question', ['session' => 'abc.DEF-1_2', 'mosaic' => true, 'base' => 'https://evil.example', 'x' => 1]);
        self::assertSame(['session' => 'abc.DEF-1_2', 'mosaic' => 1], $call);
    }

    public function testSessionMustBeAToken(): void
    {
        self::assertSame('', Proxy::cleanCall('/lms/v1/pause', ['session' => 'a b<script>'])['session']);
        self::assertSame('', Proxy::cleanCall('/lms/v1/pause', ['session' => ['x']])['session']);
        self::assertSame('', Proxy::cleanCall('/lms/v1/pause', ['session' => str_repeat('a', 4001)])['session']);
        self::assertSame(['session' => 's', 'paused' => true], Proxy::cleanCall('/lms/v1/pause', ['session' => 's', 'paused' => 1]));
    }

    public function testAnswersArePositiveNumbersOnly(): void
    {
        $call = Proxy::cleanCall('/lms/v1/answer', ['session' => 's', 'question' => '12', 'answers' => [3, '4', -1, '0', 'x', 2.5, ['y'], '07']]);
        self::assertSame(['session' => 's', 'question' => 12, 'answers' => [3, 4, 7]], $call);
        self::assertSame([], Proxy::cleanCall('/lms/v1/answer', ['session' => 's', 'answers' => 'nope'])['answers']);
        self::assertCount(20, Proxy::cleanCall('/lms/v1/answer', ['session' => 's', 'answers' => range(1, 30)])['answers']);
        self::assertSame(0, Proxy::cleanCall('/lms/v1/answer', ['session' => 's', 'question' => -5])['question']);
    }

    public function testReportIsPlainText(): void
    {
        $call = Proxy::cleanCall('/lms/v1/report', [
            'session' => 's',
            'question' => 9,
            'reason' => 'typo',
            'message' => "  <b>Tippfehler</b> in\r\nZeile 2\x07 ✓ ",
        ]);
        self::assertSame(['session' => 's', 'question' => 9, 'reason' => 'typo', 'message' => "Tippfehler in\nZeile 2 ✓"], $call);
        self::assertSame('', Proxy::cleanCall('/lms/v1/report', ['session' => 's', 'reason' => 'drop table'])['reason']);
        self::assertSame(1000, mb_strlen(Proxy::cleanCall('/lms/v1/report', ['session' => 's', 'message' => str_repeat('ä', 1500)])['message']));
    }
}
