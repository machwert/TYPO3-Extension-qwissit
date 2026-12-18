<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Support;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Local\Import;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * What functional tests share (the Tests namespace is not autoloaded in the test systems: require_once this file).
 * A scene works on a throwaway installation of its own – never on the connection of the test site – and removes
 * exactly the records it made: every uid is remembered, nothing is deleted by a condition that could match rows of
 * the site (l10n_parent = 0 is every original).
 */
final class Scene
{
    /** Tables of the extension a test may write to: their rows are counted before and after. */
    public const TABLES = [Sets::SET, Sets::COURSE, Sets::QUESTION, Sets::ANSWER, Engine::TABLE, Engine::PROGRESS, Results::TABLE, Results::LEARNERS, 'tx_qwissit_installation'];

    private static bool $booted = false;
    private static int $folder = -1;

    /** @var array<string,list<int>> */
    private array $made = [];
    /** @var list<string> site identifiers of throwaway installations */
    private array $sites = [];
    /** @var list<string> pseudonyms whose progress the test wrote */
    private array $learners = [];

    /** The backend user of the command line (admin) and what the DataHandler needs, once per run. */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        if (!is_object($GLOBALS['BE_USER'] ?? null)) {
            Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
            Bootstrap::initializeBackendAuthentication();
        }
        $GLOBALS['LANG'] = GeneralUtility::makeInstance(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
        // TYPO3 11 defines the page types in ext_tables.php, which the bootstrap of the console does not load.
        // @extensionScannerIgnoreLine v11 only
        if ((new Typo3Version())->getMajorVersion() === 11 && !isset($GLOBALS['PAGES_TYPES'])) {
            // @extensionScannerIgnoreLine v11 only
            Bootstrap::loadExtTables();
        }
    }

    /** The folder of the own sets of the test system (0 = none: Build/e2e/stage2.sh makes one). */
    public static function folder(): int
    {
        if (self::$folder < 0) {
            self::$folder = (int)Db::one(Sets::SET, 'SELECT s.pid FROM ' . Sets::SET . ' s JOIN pages p ON p.uid = s.pid WHERE s.deleted = 0 AND p.deleted = 0 ORDER BY s.uid LIMIT 1');
        }
        return self::$folder;
    }

    /** The site of the own sets, else the first site of the system. */
    public static function site(): Site
    {
        $site = self::folder() > 0 ? Import::site(self::folder()) : null;
        if ($site instanceof Site) {
            return $site;
        }
        $all = GeneralUtility::makeInstance(SiteFinder::class)->getAllSites();
        return reset($all);
    }

    /** @return array<string,int> rows per table */
    public static function counts(): array
    {
        $out = [];
        foreach (self::TABLES as $table) {
            $out[$table] = (int)Db::one($table, 'SELECT COUNT(*) FROM ' . $table);
        }
        return $out;
    }

    /** A throwaway installation (not connected); removed with its rounds and results by cleanUp(). */
    public function installation(string $identifier): Installation
    {
        if (!str_starts_with($identifier, 'qwissit-functional-')) {
            throw new \LogicException('a scene works on installations named qwissit-functional-… only');
        }
        $this->sites[] = $identifier;
        return Installation::forSite($identifier, 'https://' . $identifier . '.invalid/');
    }

    /**
     * A request to the site as the frontend middlewares hand it on: site, language and server parameters are known.
     *
     * @param array{headers?:array<string,string>,body?:string,parsed?:array,cookies?:array<string,string>,query?:array,server?:array<string,string>,language?:int} $o
     */
    public static function request(string $method = 'POST', string $path = '/', array $o = []): ServerRequestInterface
    {
        $site = self::site();
        try {
            $language = $site->getLanguageById((int)($o['language'] ?? 0));
        } catch (\Throwable $e) {
            $language = $site->getDefaultLanguage();
        }
        $base = $site->getBase();
        $host = $base->getHost() !== '' ? $base->getHost() : 'functional.invalid';
        $server = ($o['server'] ?? []) + ['HTTP_HOST' => $host, 'HTTPS' => 'on', 'SERVER_PORT' => '443', 'REMOTE_ADDR' => '192.0.2.10', 'REQUEST_URI' => $path, 'SCRIPT_NAME' => '/index.php'];
        $body = new Stream('php://temp', 'rw+');
        $body->write((string)($o['body'] ?? ''));
        $body->rewind();
        $request = (new ServerRequest('https://' . $host . $path, $method, $body, $o['headers'] ?? [], $server))
            ->withAttribute('site', $site)
            ->withAttribute('language', $language)
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams($server))
            ->withCookieParams($o['cookies'] ?? [])
            ->withQueryParams($o['query'] ?? []);
        return isset($o['parsed']) ? $request->withParsedBody($o['parsed']) : $request;
    }

    /** Path of the language of a request with a slash at the end, as the extension builds its addresses. */
    public static function languagePath(int $languageId = 0): string
    {
        $site = self::site();
        try {
            $language = $site->getLanguageById($languageId);
        } catch (\Throwable $e) {
            $language = $site->getDefaultLanguage();
        }
        $path = trim((string)$language->getBase()->getPath(), '/');
        return '/' . $path . ($path === '' ? '' : '/');
    }

    /**
     * What a frontend request of the extension works with, on $installation instead of the connection of the site
     * (built without the constructor, which would look up or make the installation of the real site).
     */
    public function env(Installation $installation, ?ServerRequestInterface $request = null): Env
    {
        $request = $request ?? self::request();
        $language = $request->getAttribute('language');
        $env = (new \ReflectionClass(Env::class))->newInstanceWithoutConstructor();
        $env->request = $request;
        $env->site = $request->getAttribute('site');
        $env->language = $language;
        $env->langCode = T::normalize(Env::languageCode($language));
        // @extensionScannerIgnoreLine
        $env->languageId = $language->getLanguageId();
        $env->client = new Client($installation);
        $current = new \ReflectionProperty(Env::class, 'current');
        $current->setAccessible(true);
        $current->setValue(null, $env);
        T::setLang('en');
        return $env;
    }

    /** A visible page below the root of the site, written straight into the table (no log, no cache is touched). */
    public function page(array $fields = []): int
    {
        $name = 'qwissit-functional-' . bin2hex(random_bytes(4));
        return $this->made('pages', Db::insert('pages', $fields + [
            'pid' => self::site()->getRootPageId(),
            'title' => $name,
            'slug' => '/' . $name,
            'doktype' => 1,
            'hidden' => 0,
            'sys_language_uid' => 0,
            'perms_userid' => 1,
            'perms_user' => 31,
            'tstamp' => time(),
            'crdate' => time(),
        ]));
    }

    /** A Qwissit element on a page with the values of its form (set, scope, course, guests …). */
    public function element(int $page, array $flex, array $fields = []): int
    {
        return $this->made('tt_content', Db::insert('tt_content', $fields + [
            'pid' => $page,
            'CType' => 'qwissit_quiz',
            'colPos' => 0,
            'hidden' => 0,
            'sys_language_uid' => 0,
            'pi_flexform' => self::flexXml($flex),
            'tstamp' => time(),
            'crdate' => time(),
        ]));
    }

    /** The values of the element's form as TYPO3 stores them (every field in the sheet the form has it in). */
    public static function flexXml(array $flex): string
    {
        $sheets = ['sDEF' => ['set', 'scope', 'course', 'setExam'], 'sTabs' => ['learn', 'practise', 'exam', 'tabOrder', 'firstTab', 'questions', 'examQuestions', 'timeLimit', 'pass', 'examReview'], 'sDisplay' => ['display', 'window'], 'sAccess' => ['guests', 'loginPage']];
        $xml = '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data>';
        foreach ($sheets as $sheet => $names) {
            $fields = '';
            foreach ($names as $name) {
                if (array_key_exists($name, $flex)) {
                    $fields .= '<field index="' . $name . '"><value index="vDEF">' . htmlspecialchars((string)$flex[$name], ENT_XML1) . '</value></field>';
                }
            }
            // A sheet without fields is left out, as TYPO3 does: an empty one reads as a string and breaks the form.
            if ($fields !== '') {
                $xml .= '<sheet index="' . $sheet . '"><language index="lDEF">' . $fields . '</language></sheet>';
            }
        }
        return $xml . '</data></T3FlexForms>';
    }

    /** Forget what this process remembers of pages (a real request starts without it), after a page was changed. */
    public static function forgetPages(): void
    {
        GeneralUtility::makeInstance(CacheManager::class)->getCache('runtime')->flush();
    }

    /** Run something as a visitor without a backend session (the tests themselves run as the admin of the console). */
    public static function asVisitor(callable $call)
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        unset($GLOBALS['BE_USER']);
        try {
            return $call();
        } finally {
            $GLOBALS['BE_USER'] = $user;
        }
    }

    /** A frontend user is logged in from now on (0 = nobody, as before). */
    public static function logIn(int $userId, array $groups = []): void
    {
        $context = GeneralUtility::makeInstance(Context::class);
        if ($userId <= 0) {
            $context->setAspect('frontend.user', new UserAspect());
            return;
        }
        $user = (new \ReflectionClass(FrontendUserAuthentication::class))->newInstanceWithoutConstructor();
        $user->userid_column = 'uid';
        $user->user = ['uid' => $userId, 'username' => 'functional', 'usergroup' => implode(',', $groups)];
        $user->groupData = ['uid' => $groups, 'title' => [], 'pid' => []];
        $context->setAspect('frontend.user', new UserAspect($user, $groups === [] ? null : array_merge([0, -2], $groups)));
    }

    /** Run the DataHandler like the form of TYPO3. @return array<string,int> uids of the NEW ids */
    public function dataHandler(array $data, array $cmd = []): array
    {
        self::boot();
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        $handler->start($data, $cmd);
        $handler->process_datamap();
        $handler->process_cmdmap();
        if ($handler->errorLog !== []) {
            throw new \RuntimeException('DataHandler: ' . implode(' | ', $handler->errorLog));
        }
        return array_map('intval', $handler->substNEWwithIDs);
    }

    /**
     * An own set with one course, made through the DataHandler. Every question has three answers, the first one right
     * (questions named in $two have two right answers: the first and the second).
     *
     * @param array<string,int> $levels level => number of questions
     * @param list<int> $two numbers (from 0) of questions with two right answers
     * @return array{set:int,course:int,questions:array<string,list<int>>,answers:array<int,list<int>>}
     */
    public function makeSet(array $levels = ['easy' => 3], array $two = [], string $title = 'Functional rounds set', string $color = '#CF5F30'): array
    {
        $pid = self::folder();
        $questions = [];
        $answers = [];
        $names = [];
        $n = 0;
        foreach ($levels as $level => $count) {
            for ($i = 0; $i < $count; $i++, $n++) {
                $names[] = 'NEWq' . $n;
                $questions['NEWq' . $n] = [
                    'pid' => $pid,
                    'level' => $level,
                    'question' => 'Question ' . $n . ' (' . $level . ')?',
                    'explanation' => '<p>Because of <b>' . $n . '</b>.</p>',
                    'answers' => 'NEWa' . $n . 'x0,NEWa' . $n . 'x1,NEWa' . $n . 'x2',
                ];
                for ($a = 0; $a < 3; $a++) {
                    $answers['NEWa' . $n . 'x' . $a] = ['pid' => $pid, 'text' => 'Answer ' . $n . '.' . $a, 'correct' => $a === 0 || ($a === 1 && in_array($n, $two, true)) ? 1 : 0];
                }
            }
        }
        $ids = $this->dataHandler([
            Sets::SET => ['NEWset' => ['pid' => $pid, 'title' => $title, 'color' => $color, 'courses' => 'NEWcourse']],
            Sets::COURSE => ['NEWcourse' => ['pid' => $pid, 'title' => 'Functional course', 'questions' => implode(',', $names)]],
            Sets::QUESTION => $questions,
            Sets::ANSWER => $answers,
        ]);
        $out = ['set' => (int)($ids['NEWset'] ?? 0), 'course' => (int)($ids['NEWcourse'] ?? 0), 'questions' => [], 'answers' => []];
        $this->made[Sets::SET][] = $out['set'];
        $this->made[Sets::COURSE][] = $out['course'];
        $n = 0;
        foreach ($levels as $level => $count) {
            $out['questions'][$level] = [];
            for ($i = 0; $i < $count; $i++, $n++) {
                $question = (int)($ids['NEWq' . $n] ?? 0);
                $out['questions'][$level][] = $question;
                $this->made[Sets::QUESTION][] = $question;
                for ($a = 0; $a < 3; $a++) {
                    $answer = (int)($ids['NEWa' . $n . 'x' . $a] ?? 0);
                    $out['answers'][$question][] = $answer;
                    $this->made[Sets::ANSWER][] = $answer;
                }
            }
        }
        if ($out['set'] < 1 || $out['course'] < 1 || in_array(0, $this->made[Sets::QUESTION], true) || in_array(0, $this->made[Sets::ANSWER], true)) {
            throw new \RuntimeException('the set of the test was not made');
        }
        return $out;
    }

    /**
     * Remember every record of a set the test made by other means than makeSet (import, copy): the set, its courses,
     * questions and answers, also the removed ones, and the translations of each.
     */
    public function adoptSet(int $setId): void
    {
        if ($setId <= 0) {
            return;
        }
        $parents = [$setId];
        foreach ([Sets::SET, Sets::COURSE, Sets::QUESTION, Sets::ANSWER] as $table) {
            $marks = Db::marks($parents);
            $rows = $table === Sets::SET
                ? Db::rows($table, 'SELECT uid FROM ' . $table . ' WHERE uid IN (' . $marks . ') OR l10n_parent IN (' . $marks . ')', array_merge($parents, $parents))
                : Db::rows($table, 'SELECT uid FROM ' . $table . ' WHERE parentid IN (' . $marks . ')', $parents);
            $uids = array_values(array_filter(array_map('intval', array_column($rows, 'uid'))));
            if ($uids === []) {
                return;
            }
            if ($table !== Sets::SET) {
                $more = Db::rows($table, 'SELECT uid FROM ' . $table . ' WHERE l10n_parent IN (' . Db::marks($uids) . ')', $uids);
                $uids = array_values(array_unique(array_merge($uids, array_filter(array_map('intval', array_column($more, 'uid'))))));
            }
            foreach ($uids as $uid) {
                $this->made[$table][] = $uid;
            }
            if ($table === Sets::COURSE) {
                // the content elements of the learning pages of the courses (a copy of a set copies them too)
                foreach (Db::rows('tt_content', 'SELECT uid FROM tt_content WHERE tx_qwissit_course IN (' . Db::marks($uids) . ')', $uids) as $row) {
                    $this->made['tt_content'][] = (int)$row['uid'];
                }
            }
            $parents = $uids;
        }
    }

    /** Remember a record the test made itself, to remove it afterwards. */
    public function made(string $table, int $uid): int
    {
        $this->made[$table][] = $uid;
        return $uid;
    }

    /** A pseudonym of a person of this test; its progress is removed afterwards. */
    public function learner(string $name): string
    {
        $learner = hash('sha256', 'qwissit-functional-' . $name . '-' . bin2hex(random_bytes(6)));
        $this->learners[] = $learner;
        return $learner;
    }

    /** What the scene made, to hand it to a later process (a browser test makes, plays and removes in three). */
    public function state(): array
    {
        return ['made' => $this->made, 'sites' => $this->sites, 'learners' => $this->learners];
    }

    public static function fromState(array $state): self
    {
        $scene = new self();
        foreach ((array)($state['made'] ?? []) as $table => $uids) {
            if (preg_match('/^[a-z0-9_]+$/D', (string)$table)) {
                $scene->made[(string)$table] = array_values(array_filter(array_map('intval', (array)$uids), static fn(int $uid): bool => $uid > 0));
            }
        }
        $scene->sites = array_values(array_filter(array_map('strval', (array)($state['sites'] ?? [])), static fn(string $s): bool => str_starts_with($s, 'qwissit-functional-')));
        $scene->learners = array_values(array_filter(array_map('strval', (array)($state['learners'] ?? [])), static fn(string $l): bool => (bool)preg_match('/^[a-f0-9]{64}$/D', $l)));
        return $scene;
    }

    /**
     * What TYPO3 noted about exactly these records of a test (history, reference index, log of the DataHandler):
     * a test system that runs the tests every day would grow by it.
     *
     * @param list<int> $uids
     */
    public static function forgetTraces(string $table, array $uids): void
    {
        $uids = array_values(array_unique(array_filter(array_map('intval', $uids), static fn(int $uid): bool => $uid > 0)));
        if ($uids === []) {
            return;
        }
        foreach (['sys_history', 'sys_refindex', 'sys_log'] as $log) {
            try {
                Db::execute($log, 'DELETE FROM ' . $log . ' WHERE tablename = ? AND recuid IN (' . Db::marks($uids) . ')', array_merge([$table], $uids));
            } catch (\Throwable $e) {
                // a version without this table or column: nothing to tidy
            }
        }
    }

    /** Remove what the scene made: its records by uid, its installations with their rounds and results. */
    public function cleanUp(): void
    {
        foreach ($this->made as $table => $uids) {
            $uids = array_values(array_unique(array_filter($uids, static fn(int $uid): bool => $uid > 0)));
            if ($uids === []) {
                continue;
            }
            Db::execute($table, 'DELETE FROM ' . $table . ' WHERE uid IN (' . Db::marks($uids) . ')', $uids);
            self::forgetTraces($table, $uids);
            if (in_array($table, [Sets::SET, Sets::COURSE, Sets::QUESTION, Sets::ANSWER], true)) {
                // translations of exactly these records
                Db::execute($table, 'DELETE FROM ' . $table . ' WHERE l10n_parent IN (' . Db::marks($uids) . ')', $uids);
            }
        }
        // rounds and results of the sets of the test on any installation (a browser test plays on the connection of the
        // site itself): the uid of a set of the test is nobody else's
        $sets = array_values(array_unique(array_filter($this->made[Sets::SET] ?? [], static fn(int $uid): bool => $uid > 0)));
        if ($sets !== []) {
            Db::execute(Engine::TABLE, 'DELETE FROM ' . Engine::TABLE . ' WHERE set_id IN (' . Db::marks($sets) . ')', $sets);
            Db::execute(Results::TABLE, 'DELETE FROM ' . Results::TABLE . ' WHERE source = ' . Results::SOURCE_LOCAL . ' AND set_id IN (' . Db::marks($sets) . ')', $sets);
        }
        // sessions of backend users of the test
        $users = array_values(array_unique(array_filter($this->made['be_users'] ?? [], static fn(int $uid): bool => $uid > 0)));
        if ($users !== []) {
            try {
                Db::execute('be_sessions', 'DELETE FROM be_sessions WHERE ses_userid IN (' . Db::marks($users) . ')', $users);
            } catch (\Throwable $e) {
                // sessions kept elsewhere (Redis): they end by themselves
            }
        }
        // what anybody answered to the questions of the test (guests and users of a test have pseudonyms of their own)
        $questions = array_values(array_unique(array_filter($this->made[Sets::QUESTION] ?? [], static fn(int $uid): bool => $uid > 0)));
        if ($questions !== []) {
            Db::execute(Engine::PROGRESS, 'DELETE FROM ' . Engine::PROGRESS . ' WHERE question IN (' . Db::marks($questions) . ')', $questions);
        }
        $this->made = [];
        foreach ($this->learners as $learner) {
            Db::delete(Engine::PROGRESS, ['learner' => $learner]);
        }
        $this->learners = [];
        foreach (array_unique($this->sites) as $identifier) {
            $uids = array_map('intval', array_column(Db::rows('tx_qwissit_installation', 'SELECT uid FROM tx_qwissit_installation WHERE site_identifier = ?', [$identifier]), 'uid'));
            foreach ($uids as $uid) {
                if ($uid > 0) {
                    Db::delete(Engine::TABLE, ['installation' => $uid]);
                    Db::delete(Results::TABLE, ['installation' => $uid]);
                    Db::delete(Results::LEARNERS, ['installation' => $uid]);
                    Db::delete('tx_qwissit_installation', ['uid' => $uid]);
                }
            }
        }
        $this->sites = [];
    }
}
