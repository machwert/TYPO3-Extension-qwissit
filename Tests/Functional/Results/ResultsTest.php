<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Results;

use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Event\ResultSavedEvent;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Results in a booted TYPO3 with its database: stored once per attempt (5.1), ResultSavedEvent with all fields and
 * "passed" (5.5), a forged result token of the player stores nothing (5.1, asks the local Qwissit).
 */
final class ResultsTest extends TestCase
{
    private const FIRST_ATTEMPT = 3000000000;

    private static ?Installation $installation = null;
    private static ?array $element = null;

    /** @var list<ResultSavedEvent> */
    private array $events = [];

    public static function setUpBeforeClass(): void
    {
        self::$installation = Installation::connected()[0] ?? null;
        $row = Db::row('tt_content', "SELECT * FROM tt_content WHERE CType = 'qwissit_quiz' AND deleted = 0 AND sys_language_uid = 0 ORDER BY uid LIMIT 1");
        $settings = $row ? Settings::fromRow($row) : null;
        self::$element = $settings ? Settings::find($settings, (string)$settings['uid']) ?? $settings : null;
    }

    protected function setUp(): void
    {
        if (self::$installation === null || self::$element === null) {
            self::markTestSkipped('needs a connected site with a Qwissit content element');
        }
        self::cleanUp();
        // The test listener: the next dispatches go through RecordingDispatcher (and on to the real dispatcher).
        $this->events = [];
        $real = GeneralUtility::makeInstance(EventDispatcherInterface::class);
        for ($i = 0; $i < 3; $i++) {
            GeneralUtility::addInstance(EventDispatcherInterface::class, new RecordingDispatcher($real, $this->events));
        }
    }

    protected function tearDown(): void
    {
        // Take the unused test dispatchers off the queue of makeInstance (purgeInstances would drop TYPO3's singletons).
        while (GeneralUtility::makeInstance(EventDispatcherInterface::class) instanceof RecordingDispatcher) {
        }
        self::cleanUp();
    }

    private static function cleanUp(): void
    {
        Db::execute(Results::TABLE, 'DELETE FROM ' . Results::TABLE . ' WHERE attempt_id >= ?', [self::FIRST_ATTEMPT]);
    }

    private function client(): Client
    {
        return new Client(self::$installation);
    }

    private function fakeResult(array $fields = []): array
    {
        return $fields + [
            'attempt' => self::FIRST_ATTEMPT + random_int(0, 999999999),
            'activity' => Settings::activity((string)self::$element['uid']),
            'learner' => hash('sha256', 'qwissit-functional-test'),
            'set' => (int)self::$element['set'],
            'mode' => 'practice',
            'level' => 'easy',
            'grade' => 80,
            'correct' => 8,
            'total' => 10,
            'finished_at' => 1765000000,
        ];
    }

    private static function rows(int $attempt): array
    {
        return Db::rows(Results::TABLE, 'SELECT * FROM ' . Results::TABLE . ' WHERE attempt_id = ?', [$attempt]);
    }

    public function testStoredOnceAndAnnouncedOnce(): void
    {
        $result = $this->fakeResult();
        self::assertTrue(Results::store($this->client(), $result, 17, Results::SOURCE_QWISSIT, ['pass' => 70, 'page' => 5]));
        // The same attempt again (browser and catch-up at the same moment): no second row, no second event.
        self::assertFalse(Results::store($this->client(), $result, 17, Results::SOURCE_QWISSIT, ['pass' => 70, 'page' => 5]));
        self::assertCount(1, self::rows($result['attempt']));
        self::assertCount(1, $this->events);
    }

    public function testEventCarriesAllFields(): void
    {
        $result = $this->fakeResult(['course' => 4]);
        Results::store($this->client(), $result, 17, Results::SOURCE_QWISSIT, ['pass' => 70, 'page' => 5]);
        self::assertCount(1, $this->events);
        $event = $this->events[0];
        self::assertInstanceOf(ResultSavedEvent::class, $event);
        $row = $event->getRow();
        foreach (['installation', 'source', 'attempt_id', 'activity', 'content_uid', 'page', 'learner', 'fe_user', 'set_id', 'course_id', 'mode', 'grade', 'correct', 'total', 'finished_at', 'crdate', 'pass', 'passed', 'site'] as $field) {
            self::assertArrayHasKey($field, $row, $field);
        }
        self::assertSame(self::$installation->uid(), $row['installation']);
        self::assertSame($result['attempt'], $row['attempt_id']);
        self::assertSame((int)self::$element['uid'], $row['content_uid']);
        self::assertSame(5, $row['page']);
        self::assertSame(4, $row['course_id']);
        self::assertSame('easy', $event->getMode());
        self::assertSame(80, $event->getGrade());
        self::assertSame(17, $event->getFrontendUserId());
        self::assertSame((int)self::$element['uid'], $event->getContentUid());
        self::assertSame(self::$installation->siteIdentifier(), $event->getSiteIdentifier());
        self::assertSame(1765000000, $row['finished_at']);
        self::assertTrue($event->isPassed());
        // The row in the table is the one of the event.
        $stored = self::rows($result['attempt'])[0];
        self::assertSame(17, (int)$stored['fe_user']);
        self::assertSame(80, (int)$stored['grade']);
    }

    /** @return iterable<string, array{array, ?array, bool}> */
    public static function passCases(): iterable
    {
        yield 'grade at the pass mark' => [['grade' => 70], ['pass' => 70], true];
        yield 'grade below' => [['grade' => 69], ['pass' => 70], false];
        yield 'element without pass mark' => [['grade' => 100], ['pass' => 0], false];
        yield 'trial round never passes' => [['grade' => 100, 'mode' => 'trial'], ['pass' => 50], false];
        yield 'exam' => [['grade' => 90, 'mode' => 'exam', 'level' => null], ['pass' => 60], true];
        yield 'element gone' => [['grade' => 100], null, false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('passCases')]
    public function testPassed(array $fields, ?array $element, bool $passed): void
    {
        self::assertTrue(Results::store($this->client(), $this->fakeResult($fields), 0, Results::SOURCE_QWISSIT, $element));
        self::assertSame($passed, $this->events[0]->isPassed());
        self::assertSame((int)($element['pass'] ?? 0), $this->events[0]->getRow()['pass']);
    }

    public function testUnknownModeOrLearnerStoresNothing(): void
    {
        self::assertFalse(Results::store($this->client(), $this->fakeResult(['mode' => 'practice', 'level' => 'bogus']), 0));
        self::assertFalse(Results::store($this->client(), $this->fakeResult(['learner' => 'not-a-pseudonym']), 0));
        self::assertFalse(Results::store($this->client(), $this->fakeResult(['activity' => 'wp-12']), 0));
        self::assertSame([], $this->events);
    }

    /** @return iterable<string, array{string}> */
    public static function forgedTokens(): iterable
    {
        yield 'made up' => ['forged.token.value'];
        // Shape of a real token (payload.signature), payload claims a perfect exam, signature made up.
        $payload = rtrim(strtr(base64_encode((string)json_encode(['attempt' => 1, 'grade' => 100, 'mode' => 'exam', 'exp' => time() + 600])), '+/', '-_'), '=');
        yield 'signature made up' => [$payload . '.' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=')];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('forgedTokens')]
    public function testForgedTokenStoresNothing(string $token): void
    {
        $before = (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE);
        $answer = Results::confirm($this->client(), self::$element, Settings::activity((string)self::$element['uid']), hash('sha256', 'qwissit-functional-test'), 17, $token);
        self::assertFalse($answer['saved']);
        self::assertArrayNotHasKey('preview', $answer);
        self::assertSame($before, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE));
        self::assertSame([], $this->events);
        // Qwissit itself refused the token (not a connection error that would look the same in the answer).
        try {
            $this->client()->request('POST', '/lms/v1/result/confirm', ['token' => $token]);
            self::fail('Qwissit confirmed a forged token');
        } catch (ApiError $e) {
            self::assertSame(400, $e->status);
            self::assertStringStartsWith('result_', $e->codeName);
        }
    }
}

/** Records every event and passes it on. */
final class RecordingDispatcher implements EventDispatcherInterface
{
    private EventDispatcherInterface $real;
    /** @var list<object> */
    private array $events;

    public function __construct(EventDispatcherInterface $real, array &$events)
    {
        $this->real = $real;
        $this->events = &$events;
    }

    public function dispatch(object $event)
    {
        // only what the extension announces: in TYPO3 11 the DataHandler sends its own events through here as well
        if (strpos(get_class($event), 'Makewert\\Qwissit\\') === 0) {
            $this->events[] = $event;
        }
        return $this->real->dispatch($event);
    }
}
