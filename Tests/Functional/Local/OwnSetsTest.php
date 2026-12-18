<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Local;

use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Event\ResultSavedEvent;
use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Privacy;
use Makewert\Qwissit\Tests\Functional\Results\RecordingDispatcher;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

require_once __DIR__ . '/../Results/ResultsTest.php';
require_once __DIR__ . '/../Support/Scene.php';

/**
 * Own sets in a booted TYPO3 with its database.
 * 6.2: a question saved with the DataHandler (as the form of TYPO3 does) is marked incomplete when an answer loses
 * "right" or an answer is deleted or hidden – and its translation with it; back to complete when fixed.
 * 7.5: a site that was never connected stores results of own sets as SOURCE_LOCAL with the event, sends nothing to
 * Qwissit, and deleting a frontend user removes its rounds and progress of own sets.
 */
final class OwnSetsTest extends TestCase
{
    private const SITE = 'qwissit-functional-never-connected';
    private const FIRST_ATTEMPT = 3000000000;

    private static int $folder = 0;
    /** @var array<string,list<int>> records made by the test, per table */
    private array $made = [];
    /** @var list<ResultSavedEvent> */
    private array $events = [];
    /** @var array<string,int> rows per table of own sets before the test (none of them may go) */
    private array $before = [];

    public static function setUpBeforeClass(): void
    {
        // The DataHandler needs a backend user: the one of the command line (admin), as the console has it.
        Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
        Bootstrap::initializeBackendAuthentication();
        $GLOBALS['LANG'] = GeneralUtility::makeInstance(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
        if ((new Typo3Version())->getMajorVersion() === 11) {
            // TYPO3 11 defines the page types (which tables a folder allows) in ext_tables.php, which the bootstrap
            // of the console does not load; the DataHandler would refuse every record.
            // @extensionScannerIgnoreLine
            Bootstrap::loadExtTables();
        }
        // The folder of the own sets of the test system (a folder like "Frontend users" may allow only its table).
        self::$folder = (int)Db::one(Sets::SET, 'SELECT s.pid FROM ' . Sets::SET . ' s JOIN pages p ON p.uid = s.pid WHERE s.deleted = 0 AND p.deleted = 0 ORDER BY s.uid LIMIT 1');
    }

    protected function setUp(): void
    {
        if (self::$folder === 0) {
            self::markTestSkipped('needs a folder with own sets (Build/e2e/stage2.sh makes one)');
        }
        $this->before = self::counts();
    }

    /** @return array<string,int> */
    private static function counts(): array
    {
        $out = [];
        foreach ([Sets::SET, Sets::COURSE, Sets::QUESTION, Sets::ANSWER, Engine::TABLE, Engine::PROGRESS, Results::TABLE] as $table) {
            $out[$table] = (int)Db::one($table, 'SELECT COUNT(*) FROM ' . $table);
        }
        return $out;
    }

    protected function tearDown(): void
    {
        // Only the records this test made: never an empty or 0 uid (l10n_parent = 0 is every original of the site).
        foreach ($this->made as $table => $uids) {
            $uids = array_values(array_filter($uids, static fn(int $uid): bool => $uid > 0));
            if ($uids === []) {
                continue;
            }
            if ($table === Sets::QUESTION) {
                $uids = array_merge($uids, array_map('intval', array_column(Db::rows($table, 'SELECT uid FROM ' . $table . ' WHERE l10n_parent IN (' . Db::marks($uids) . ')', $uids), 'uid')));
            }
            Db::execute($table, 'DELETE FROM ' . $table . ' WHERE uid IN (' . Db::marks($uids) . ')', $uids);
            // history, reference index and log of exactly these records
            Scene::forgetTraces($table, $uids);
        }
        $this->made = [];
        $installation = Db::one('tx_qwissit_installation', 'SELECT uid FROM tx_qwissit_installation WHERE site_identifier = ?', [self::SITE]);
        if ($installation) {
            Db::execute(Engine::TABLE, 'DELETE FROM ' . Engine::TABLE . ' WHERE installation = ?', [(int)$installation]);
            Db::execute(Results::TABLE, 'DELETE FROM ' . Results::TABLE . ' WHERE installation = ?', [(int)$installation]);
            Db::execute('tx_qwissit_installation', 'DELETE FROM tx_qwissit_installation WHERE uid = ?', [(int)$installation]);
        }
        while (GeneralUtility::makeInstance(EventDispatcherInterface::class) instanceof RecordingDispatcher) {
        }
        if ($this->before !== []) {
            // The data of the site is as before: the test removed what it made and nothing else.
            self::assertSame($this->before, self::counts(), 'rows of the site changed by the test');
        }
    }

    /** Run the DataHandler like the form: datamap and/or cmdmap. Gives the uids of the NEW ids. */
    private function dataHandler(array $data, array $cmd = []): array
    {
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        $handler->start($data, $cmd);
        $handler->process_datamap();
        $handler->process_cmdmap();
        self::assertSame([], $handler->errorLog, 'DataHandler errors');
        return $handler->substNEWwithIDs;
    }

    /** A set with one course and one question with two answers (the first one right), made through the DataHandler. */
    private function makeQuestion(): array
    {
        $pid = self::$folder;
        $ids = $this->dataHandler([
            Sets::SET => ['NEWset' => ['pid' => $pid, 'title' => 'Functional test set', 'courses' => 'NEWcourse']],
            Sets::COURSE => ['NEWcourse' => ['pid' => $pid, 'title' => 'Functional course', 'questions' => 'NEWq']],
            Sets::QUESTION => ['NEWq' => ['pid' => $pid, 'level' => 'easy', 'question' => 'Which one is right?', 'answers' => 'NEWa1,NEWa2']],
            Sets::ANSWER => [
                'NEWa1' => ['pid' => $pid, 'text' => 'This one', 'correct' => 1],
                'NEWa2' => ['pid' => $pid, 'text' => 'Not this one', 'correct' => 0],
            ],
        ]);
        foreach (['NEWset', 'NEWcourse', 'NEWq', 'NEWa1', 'NEWa2'] as $new) {
            self::assertGreaterThan(0, (int)($ids[$new] ?? 0), $new . ' made');
        }
        $this->made = [
            Sets::SET => [(int)$ids['NEWset']],
            Sets::COURSE => [(int)$ids['NEWcourse']],
            Sets::QUESTION => [(int)$ids['NEWq']],
            Sets::ANSWER => [(int)$ids['NEWa1'], (int)$ids['NEWa2']],
        ];
        $question = (int)$ids['NEWq'];
        self::assertSame($question, (int)Db::one(Sets::ANSWER, 'SELECT parentid FROM ' . Sets::ANSWER . ' WHERE uid = ?', [(int)$ids['NEWa1']]), 'answer belongs to the question');
        // A translation of the question (as the localisation of TYPO3 makes it; the language need not exist in a site here).
        Db::insert(Sets::QUESTION, ['pid' => $pid, 'sys_language_uid' => 1, 'l10n_parent' => $question, 'parentid' => (int)$ids['NEWcourse'], 'question' => 'Welche ist richtig?', 'level' => 'easy', 'tstamp' => time(), 'crdate' => time()]);
        return ['question' => $question, 'right' => (int)$ids['NEWa1'], 'wrong' => (int)$ids['NEWa2'], 'set' => (int)$ids['NEWset'], 'course' => (int)$ids['NEWcourse']];
    }

    /** @return array{0:int,1:int} incomplete of the original and of its translation */
    private static function flags(int $question): array
    {
        return [
            (int)Db::one(Sets::QUESTION, 'SELECT incomplete FROM ' . Sets::QUESTION . ' WHERE uid = ?', [$question]),
            (int)Db::one(Sets::QUESTION, 'SELECT incomplete FROM ' . Sets::QUESTION . ' WHERE l10n_parent = ? AND sys_language_uid = 1', [$question]),
        ];
    }

    public function testIncompleteFollowsTheDataHandler(): void
    {
        $q = $this->makeQuestion();
        self::assertSame([0, 0], self::flags($q['question']), 'complete after creation');

        $this->dataHandler([Sets::ANSWER => [$q['right'] => ['correct' => 0]]]);
        self::assertSame([1, 1], self::flags($q['question']), 'no right answer: incomplete, translation too');

        $this->dataHandler([Sets::ANSWER => [$q['right'] => ['correct' => 1]]]);
        self::assertSame([0, 0], self::flags($q['question']), 'right answer again: complete');

        $this->dataHandler([], [Sets::ANSWER => [$q['wrong'] => ['delete' => 1]]]);
        self::assertSame([1, 1], self::flags($q['question']), 'one answer left: incomplete');

        $this->dataHandler([], [Sets::ANSWER => [$q['wrong'] => ['undelete' => 1]]]);
        self::assertSame([0, 0], self::flags($q['question']), 'answer back: complete');

        $this->dataHandler([Sets::ANSWER => [$q['wrong'] => ['hidden' => 1]]]);
        self::assertSame([1, 1], self::flags($q['question']), 'one answer hidden: incomplete');

        $this->dataHandler([Sets::ANSWER => [$q['wrong'] => ['hidden' => 0]]]);
        self::assertSame([0, 0], self::flags($q['question']), 'shown again: complete');

        // The text is a required field: the form (DataHandler) does not store it empty, the question stays complete.
        $this->dataHandler([Sets::QUESTION => [$q['question'] => ['question' => '']]]);
        self::assertSame('Which one is right?', (string)Db::one(Sets::QUESTION, 'SELECT question FROM ' . Sets::QUESTION . ' WHERE uid = ?', [$q['question']]));
        self::assertSame([0, 0], self::flags($q['question']));
    }

    public function testIncompleteQuestionIsLeftOut(): void
    {
        $q = $this->makeQuestion();
        $this->dataHandler([Sets::ANSWER => [$q['right'] => ['correct' => 0]]]);
        $set = Sets::catalogSet($q['set'], 0);
        self::assertNotNull($set);
        $counted = array_sum(array_map(static fn(array $c): int => (int)array_sum($c['levels']), $set['courses']));
        self::assertSame(0, $counted, 'incomplete question not counted');
        self::assertSame([], Sets::questions($q['course']), 'not in rounds');
        $this->dataHandler([Sets::ANSWER => [$q['right'] => ['correct' => 1]]]);
        self::assertCount(1, Sets::questions($q['course']), 'complete again: in rounds');
    }

    private function neverConnected(): Installation
    {
        $installation = Installation::forSite(self::SITE, 'https://never-connected.invalid/');
        self::assertFalse($installation->isConnected());
        return $installation;
    }

    public function testNeverConnectedSiteSendsNothing(): void
    {
        $client = new Client($this->neverConnected());
        try {
            $client->request('GET', '/lms/v1/status');
            self::fail('a site without connection sent a request');
        } catch (ApiError $e) {
            // stops before any network: no site key, nothing signed, nothing sent
            self::assertSame('not_connected', $e->codeName);
        }
    }

    public function testLocalResultOnNeverConnectedSite(): void
    {
        $installation = $this->neverConnected();
        $real = GeneralUtility::makeInstance(EventDispatcherInterface::class);
        GeneralUtility::addInstance(EventDispatcherInterface::class, new RecordingDispatcher($real, $this->events));
        $element = (int)Db::one('tt_content', "SELECT uid FROM tt_content WHERE CType = 'qwissit_quiz' AND deleted = 0 ORDER BY uid LIMIT 1");
        $result = [
            'attempt' => self::FIRST_ATTEMPT + random_int(0, 999999999),
            'activity' => 't3-' . $element,
            'learner' => hash('sha256', 'qwissit-functional-local'),
            'set' => 1,
            'course' => 2,
            'mode' => 'practice',
            'level' => 'easy',
            'grade' => 75,
            'correct' => 3,
            'total' => 4,
            'finished_at' => time(),
        ];
        self::assertTrue(Results::store(new Client($installation), $result, 5, Results::SOURCE_LOCAL, ['pass' => 70, 'page' => 1]));
        self::assertCount(1, $this->events);
        $row = $this->events[0]->getRow();
        self::assertSame(Results::SOURCE_LOCAL, $row['source']);
        self::assertSame($installation->uid(), $row['installation']);
        self::assertSame(self::SITE, $this->events[0]->getSiteIdentifier());
        self::assertTrue($this->events[0]->isPassed());
        self::assertSame(1, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE . ' WHERE installation = ? AND source = ?', [$installation->uid(), Results::SOURCE_LOCAL]));
    }

    public function testDeletingAUserRemovesLocalRoundsAndProgress(): void
    {
        $installation = $this->neverConnected();
        $userId = 2000000000 + random_int(0, 99999999);
        $learner = (new Client($installation))->learnerUser($userId);
        Db::insert(Engine::TABLE, ['installation' => $installation->uid(), 'activity' => 't3-1', 'learner' => $learner, 'fe_user' => $userId, 'set_id' => 1, 'mode' => 'practice', 'level' => 'easy', 'state' => '{}', 'status' => 'finished', 'created_at' => time()]);
        Db::insert(Engine::PROGRESS, ['learner' => $learner, 'question' => 999999001, 'first_correct' => 1, 'last_correct' => 1, 'answer_count' => 1, 'last_answered' => time()]);
        Db::insert(Results::TABLE, ['installation' => $installation->uid(), 'source' => Results::SOURCE_LOCAL, 'attempt_id' => self::FIRST_ATTEMPT + random_int(0, 999999999), 'activity' => 't3-1', 'content_uid' => 1, 'learner' => $learner, 'fe_user' => $userId, 'mode' => 'practice', 'grade' => 50, 'crdate' => time()]);

        [$removed, $open] = Privacy::forgetUser($userId);

        self::assertTrue($removed);
        self::assertSame(0, (int)Db::one(Engine::TABLE, 'SELECT COUNT(*) FROM ' . Engine::TABLE . ' WHERE learner = ?', [$learner]), 'rounds gone');
        self::assertSame(0, (int)Db::one(Engine::PROGRESS, 'SELECT COUNT(*) FROM ' . Engine::PROGRESS . ' WHERE learner = ?', [$learner]), 'progress gone');
        self::assertSame(0, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE . ' WHERE learner = ?', [$learner]), 'results gone');
        // nothing queued for Qwissit on the site that was never connected
        self::assertSame([], (array)Installation::forSite(self::SITE)->setting('delete_queue', []));
    }
}
