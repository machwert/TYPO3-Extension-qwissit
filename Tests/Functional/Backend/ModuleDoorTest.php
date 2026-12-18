<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Backend;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Backend\ModuleController;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Authentication\AbstractUserAuthentication;
use TYPO3\CMS\Core\Session\UserSession;

require_once __DIR__ . '/../Support/Scene.php';

/**
 * The door of the backend module: a step that changes something runs only as POST of a form of the module with its
 * token. TYPO3 passes a plain link to the backend on into the module (with a fresh route token), so a link in a mail
 * or on another website must never delete the data of a person, connect, or save.
 */
final class ModuleDoorTest extends TestCase
{
    private Scene $scene;
    /** @var array<string,int> */
    private array $before = [];
    /** The test gave the backend user of the console a session. */
    private bool $session = false;

    protected function setUp(): void
    {
        Scene::boot();
        $this->scene = new Scene();
        $this->before = Scene::counts();
        // The module keeps its message for the next page in the session of the backend user, and the user of the
        // console has none: a session in memory. Nothing of it reaches the database (no row has its id).
        $property = self::sessionProperty();
        if ($property->getValue($GLOBALS['BE_USER']) === null) {
            if (method_exists($GLOBALS['BE_USER'], 'initializeUserSessionManager')) {
                $GLOBALS['BE_USER']->initializeUserSessionManager();
            }
            $property->setValue($GLOBALS['BE_USER'], UserSession::createNonFixated(bin2hex(random_bytes(20))));
            $this->session = true;
        }
    }

    protected function tearDown(): void
    {
        if ($this->session) {
            self::sessionProperty()->setValue($GLOBALS['BE_USER'], null);
        }
        $this->scene->cleanUp();
        self::assertSame($this->before, Scene::counts(), 'the test left rows behind');
    }

    private static function sessionProperty(): \ReflectionProperty
    {
        $property = new \ReflectionProperty(AbstractUserAuthentication::class, 'userSession');
        $property->setAccessible(true);
        return $property;
    }

    /** The message the module keeps for its next page. */
    private static function notice()
    {
        return $GLOBALS['BE_USER']->getSessionData('qwissit_notice');
    }

    private static function open(string $method, array $params): ResponseInterface
    {
        $o = $method === 'POST' ? ['parsed' => $params, 'query' => ['action' => $params['action'] ?? '']] : ['query' => $params];
        $request = Scene::request($method, '/typo3/module/web/qwissit', $o)->withAttribute('applicationType', 2);
        // TYPO3 12 and newer find the templates of a backend page through the route of the request
        $request = $request->withAttribute('route', new \TYPO3\CMS\Backend\Routing\Route('/module/web/qwissit', ['packageName' => 'makewert/qwissit', '_identifier' => 'web_qwissit']));
        // a page of the module renders with the doc header of TYPO3, whose hooks read the request from here
        $before = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $GLOBALS['TYPO3_REQUEST'] = $request;
        try {
            return (new ModuleController())->handle($request);
        } finally {
            $GLOBALS['TYPO3_REQUEST'] = $before;
        }
    }

    /** @return array{0:int,1:int,2:string} frontend user, result row, pseudonym */
    private function personWithAResult(): array
    {
        $installation = $this->scene->installation('qwissit-functional-door');
        $user = $this->scene->made('fe_users', Db::insert('fe_users', [
            'pid' => Scene::folder(),
            'username' => 'qw_functional_door_' . bin2hex(random_bytes(4)),
            'password' => '*',
            'disable' => 1,
            'tstamp' => time(),
            'crdate' => time(),
        ]));
        $learner = (new Client($installation))->learnerUser($user);
        $row = Db::insert(Results::TABLE, [
            'installation' => $installation->uid(),
            'source' => Results::SOURCE_QWISSIT,
            'attempt_id' => 3000000000 + random_int(1, 900000000),
            'activity' => 't3-door',
            'learner' => $learner,
            'fe_user' => $user,
            'mode' => 'easy',
            'grade' => 80,
            'correct' => 8,
            'total' => 10,
            'finished_at' => time(),
            'crdate' => time(),
        ]);
        return [$user, $row, $learner];
    }

    public function testALinkDoesNotDeleteTheDataOfAPerson(): void
    {
        [$user, $row] = $this->personWithAResult();
        T::setLang('en');

        $response = self::open('GET', ['action' => 'forget', 'who' => (string)$user]);

        self::assertContains($response->getStatusCode(), [302, 303]);
        self::assertStringContainsString('action=person', $response->getHeaderLine('Location'));
        self::assertNotNull(Db::one(Results::TABLE, 'SELECT uid FROM ' . Results::TABLE . ' WHERE uid = ?', [$row]), 'the result is still there');
        self::assertSame(['type' => 'error', 'text' => 'Nothing was changed. Please use the button on this page.'], self::notice());
    }

    public function testDeletingTheDataOfAPersonAsksFirst(): void
    {
        [$user, $row] = $this->personWithAResult();
        T::setLang('en');
        $name = (string)Db::one('fe_users', 'SELECT username FROM fe_users WHERE uid = ?', [$user]);
        $token = static fn(): array => ['qwissit_token' => \Makewert\Qwissit\Compat\FormToken::generate(Scene::request('POST', '/typo3/module/web/qwissit', []), 'forget')];

        // the list names the person; a name in the address finds nobody (only the uid may stand there)
        $list = (string)self::open('GET', ['action' => 'person'])->getBody();
        self::assertStringContainsString('who=' . $user . '"', $list);
        self::assertStringContainsString($name, $list);
        self::assertStringContainsString('No frontend user found.', (string)self::open('GET', ['action' => 'person', 'who' => $name])->getBody());

        // the button of the page: a dialog, nothing is deleted
        $response = self::open('POST', ['action' => 'forget', 'who' => (string)$user] + $token());
        self::assertSame(200, $response->getStatusCode());
        $page = (string)$response->getBody();
        self::assertStringContainsString('<dialog class="qw-dialog" open', $page);
        self::assertStringContainsString('Delete the data of this person?', $page);
        self::assertStringContainsString('name="confirm" value="1"', $page);
        self::assertNotNull(Db::one(Results::TABLE, 'SELECT uid FROM ' . Results::TABLE . ' WHERE uid = ?', [$row]), 'the result is still there');

        // the button of the dialog deletes
        $response = self::open('POST', ['action' => 'forget', 'who' => (string)$user, 'confirm' => '1'] + $token());
        self::assertContains($response->getStatusCode(), [302, 303]);
        self::assertStringContainsString('who=' . $user, $response->getHeaderLine('Location'));
        self::assertNull(Db::one(Results::TABLE, 'SELECT uid FROM ' . Results::TABLE . ' WHERE uid = ?', [$row]));
        self::assertSame('success', self::notice()['type']);
    }

    public function testResultsGoOnlyWhenTheFrontendUserIsReallyDeleted(): void
    {
        [$user, $row] = $this->personWithAResult();
        $hook = new \Makewert\Qwissit\Hooks\DataHandlerHook();
        $dataHandler = \TYPO3\CMS\Core\Utility\GeneralUtility::makeInstance(\TYPO3\CMS\Core\DataHandling\DataHandler::class);
        self::assertFalse(method_exists($hook, 'processCmdmap_deleteAction'), 'that hook runs before TYPO3 checks the rights on the record');
        // TYPO3 refused the delete (the user is still there): the results stay
        $hook->processCmdmap_postProcess('delete', 'fe_users', $user, '1', $dataHandler);
        self::assertSame(1, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE . ' WHERE uid = ?', [$row]));
        // another command on the user changes nothing either
        $hook->processCmdmap_postProcess('copy', 'fe_users', $user, '1', $dataHandler);
        self::assertSame(1, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE . ' WHERE uid = ?', [$row]));
        // deleted: the results go
        Db::update('fe_users', ['deleted' => 1], ['uid' => $user]);
        $hook->processCmdmap_postProcess('delete', 'fe_users', $user, '1', $dataHandler);
        self::assertSame(0, (int)Db::one(Results::TABLE, 'SELECT COUNT(*) FROM ' . Results::TABLE . ' WHERE uid = ?', [$row]));
    }

    public function testNoWritingStepRunsFromALink(): void
    {
        [$user, $row] = $this->personWithAResult();
        $installations = Db::rows('tx_qwissit_installation', 'SELECT uid, site_key, settings, addresses FROM tx_qwissit_installation ORDER BY uid');
        $counts = Scene::counts();
        foreach (ModuleController::WRITING as $step => $area) {
            $response = self::open('GET', ['action' => $step, 'who' => (string)$user, 'confirm' => '1', 'keep' => '0', 'set' => '1', 'lang' => '1', 'page' => '1',
                'key' => 'QW-TEST', 'wish' => 'A set about something', 'background' => 'custom', 'background_color' => '#123456', 'title' => 'From a link', 'parent' => '1', 'preview' => 'x']);
            self::assertContains($response->getStatusCode(), [302, 303], $step);
            self::assertStringContainsString('action=' . $area, $response->getHeaderLine('Location'), $step);
            self::assertSame($counts, Scene::counts(), $step . ' changed rows');
        }
        self::assertSame($installations, Db::rows('tx_qwissit_installation', 'SELECT uid, site_key, settings, addresses FROM tx_qwissit_installation ORDER BY uid'), 'connections and settings are untouched');
        self::assertNotNull(Db::one(Results::TABLE, 'SELECT uid FROM ' . Results::TABLE . ' WHERE uid = ?', [$row]));
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        [$user, $row] = $this->personWithAResult();
        $counts = Scene::counts();
        foreach (array_keys(ModuleController::WRITING) as $step) {
            foreach ([[], ['qwissit_token' => ''], ['qwissit_token' => str_repeat('a', 40)]] as $token) {
                $response = self::open('POST', ['action' => $step, 'who' => (string)$user, 'confirm' => '1'] + $token);
                self::assertSame(403, $response->getStatusCode(), $step . ' ' . json_encode($token));
                self::assertSame($counts, Scene::counts(), $step . ' changed rows');
            }
        }
        // a form of a reading step needs its token as well
        self::assertSame(403, self::open('POST', ['action' => 'export', 'who' => (string)$user])->getStatusCode());
        self::assertNotNull(Db::one(Results::TABLE, 'SELECT uid FROM ' . Results::TABLE . ' WHERE uid = ?', [$row]));
    }
}
