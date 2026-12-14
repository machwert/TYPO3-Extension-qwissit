<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Command;

use Makewert\Qwissit\Compat\BackendPage;
use Makewert\Qwissit\Compat\CacheControl;
use Makewert\Qwissit\Compat\FormToken;
use Makewert\Qwissit\Compat\SiteBase;
use Makewert\Qwissit\Compat\Typo3Version;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * qwissit:selftest-compat – runs every switch between the TYPO3 versions (Classes/Compat/, Service/Db) against the
 * TYPO3 it is called in and prints one line per check. Exit code 1 if one fails. Used by Build/check.sh in v11–v14.
 */
final class SelftestCompatCommand extends Command
{
    /** @var list<array{bool,string,string}> */
    private array $results = [];

    protected function configure(): void
    {
        $this->setDescription('Qwissit: check the version switches of the extension against this TYPO3.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->check('Typo3Version', fn() => $this->typo3Version());
        $this->check('SiteBase', fn() => $this->siteBase());
        $this->check('SiteBase sites', fn() => $this->sites());
        $this->check('CacheControl', fn() => $this->cacheControl());
        $this->check('FormToken', fn() => $this->formToken());
        $this->check('BackendPage', fn() => $this->backendPage());
        $this->check('userFunc', fn() => $this->userFunc());
        $this->check('Preview', fn() => $this->preview());
        $this->check('Db', fn() => $this->db());
        $this->check('Cache qwissit', fn() => $this->cache());
        $this->check('Texts (XLIFF)', fn() => $this->texts());

        $failed = 0;
        foreach ($this->results as [$ok, $name, $detail]) {
            $failed += $ok ? 0 : 1;
            $output->writeln(sprintf('%s %-15s %s', $ok ? 'OK  ' : 'FAIL', $name, $detail));
        }
        $output->writeln(sprintf('TYPO3 %s, PHP %s, qwissit %s: %d of %d checks passed', Typo3Version::full(), PHP_VERSION, \Makewert\Qwissit\Api\Client::version(),
            count($this->results) - $failed, count($this->results)));
        return $failed === 0 ? 0 : 1;
    }

    /** @param callable(): string $check gives a detail, throws on failure */
    private function check(string $name, callable $check): void
    {
        try {
            $this->results[] = [true, $name, $check()];
        } catch (\Throwable $e) {
            $this->results[] = [false, $name, $e->getMessage()];
        }
    }

    private static function expect(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    private function typo3Version(): string
    {
        $core = (new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion();
        self::expect(Typo3Version::major() === $core, 'major ' . Typo3Version::major() . ' <> core ' . $core);
        self::expect(Typo3Version::atLeast($core) && !Typo3Version::atLeast($core + 1), 'atLeast() is wrong');
        self::expect(in_array($core, [11, 12, 13, 14], true), 'TYPO3 ' . $core . ' is not supported');
        return 'major ' . $core;
    }

    private function siteBase(): string
    {
        $request = (new ServerRequest('https://schule.example/x', 'GET'))
            ->withAttribute('normalizedParams', new NormalizedParams(
                ['HTTP_HOST' => 'schule.example', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/var/www/html/public/index.php'],
                [], '/var/www/html/public/index.php', '/var/www/html/public'));
        $cases = [
            ['https://a.example/', null, 'https://a.example/'],
            ['//a.example/en/', null, 'https://a.example/en/'],
            ['/', $request, 'https://schule.example/'],
            ['/schule/en/', $request, 'https://schule.example/schule/en/'],
        ];
        foreach ($cases as [$base, $req, $want]) {
            $got = SiteBase::absolute(new Uri($base), $req);
            self::expect($got === $want, '"' . $base . '" gave "' . $got . '", expected "' . $want . '"');
        }
        return count($cases) . ' bases';
    }

    private function sites(): string
    {
        $sites = GeneralUtility::makeInstance(SiteFinder::class)->getAllSites();
        $out = [];
        foreach ($sites as $site) {
            $base = SiteBase::ofDefaultLanguage($site);
            // Without a request a base without host stays relative on the command line of v14 (no getIndpEnv).
            $out[] = $site->getIdentifier() . '=' . ($base === '' || $base[0] === '/' ? '(no host in CLI) ' . $base : $base);
        }
        return $out === [] ? 'no site' : implode(', ', $out);
    }

    private function cacheControl(): string
    {
        $instructionClass = 'TYPO3\\CMS\\Frontend\\Cache\\CacheInstruction';
        if (Typo3Version::atLeast(13)) {
            self::expect(class_exists($instructionClass), 'CacheInstruction missing');
            $instruction = new $instructionClass();
            CacheControl::disable((new ServerRequest('https://a.example/'))->withAttribute('frontend.cache.instruction', $instruction), 'qwissit selftest');
            self::expect(!$instruction->isCachingAllowed(), 'caching still allowed');
            return 'request attribute frontend.cache.instruction';
        }
        $tsfe = 'TYPO3\\CMS\\Frontend\\Controller\\TypoScriptFrontendController';
        self::expect(method_exists($tsfe, 'set_no_cache'), 'TSFE::set_no_cache() missing');
        $fake = new class () {
            public string $reason = '';
            public function set_no_cache(string $reason = ''): void
            {
                $this->reason = $reason;
            }
        };
        $before = $GLOBALS['TSFE'] ?? null;
        $GLOBALS['TSFE'] = $fake;
        try {
            CacheControl::disable(new ServerRequest('https://a.example/'), 'qwissit selftest');
        } finally {
            $GLOBALS['TSFE'] = $before;
        }
        self::expect($fake->reason === 'qwissit selftest', 'set_no_cache() not called');
        return 'TSFE::set_no_cache()';
    }

    private function formToken(): string
    {
        $factory = 'TYPO3\\CMS\\Core\\FormProtection\\FormProtectionFactory';
        $way = method_exists($factory, 'createFromRequest') ? 'createFromRequest()' : 'static get()';
        self::expect(Typo3Version::atLeast(12) === ($way === 'createFromRequest()'), $way . ' in TYPO3 ' . Typo3Version::major());
        if (!Typo3Version::atLeast(12)) {
            // v11 on the command line: get() gives the protection of the CLI backend user, which has no session to
            // keep a token in. The module (Build/e2e/connect.js) proves the round trip; here only the way is checked.
            $method = new \ReflectionMethod($factory, 'get');
            self::expect($method->isStatic() && $method->isPublic(), 'FormProtectionFactory::get() is not public static');
            return $way . ' (token round trip in the module)';
        }
        // On the command line there is no user: TYPO3 gives the disabled protection, the call path is what counts.
        $request = (new ServerRequest('https://a.example/typo3/'))->withAttribute('applicationType', 2);
        $token = FormToken::generate($request, 'selftest');
        self::expect(FormToken::valid($request, 'selftest', $token), 'token not valid');
        self::expect(!FormToken::valid($request, 'selftest', ''), 'empty token accepted');
        return $way;
    }

    private function backendPage(): string
    {
        self::expect(class_exists(\TYPO3\CMS\Backend\Template\ModuleTemplateFactory::class), 'ModuleTemplateFactory missing');
        $template = \TYPO3\CMS\Backend\Template\ModuleTemplate::class;
        if (Typo3Version::atLeast(12)) {
            self::expect(method_exists($template, 'renderResponse'), 'ModuleTemplate::renderResponse() missing');
            $file = ExtensionManagementUtility::extPath('qwissit') . 'Resources/Private/Templates/Module.html';
            self::expect(is_file($file), 'Templates/Module.html missing');
            self::expect(is_file(ExtensionManagementUtility::extPath('qwissit') . 'Configuration/Backend/Modules.php'), 'Modules.php missing');
            return 'Fluid layout Module + Modules.php';
        }
        self::expect(method_exists($template, 'setContent') && method_exists($template, 'renderContent'), 'setContent()/renderContent() missing');
        self::expect(is_file(ExtensionManagementUtility::extPath('qwissit') . 'ext_tables.php'), 'ext_tables.php missing (module of v11)');
        // BackendPage is only touched to be sure it loads in this version.
        self::expect(class_exists(BackendPage::class), 'BackendPage does not load');
        return 'setContent() + ext_tables.php';
    }

    private function userFunc(): string
    {
        $method = new \ReflectionMethod(\Makewert\Qwissit\Frontend\Renderer::class, 'quiz');
        $attribute = 'TYPO3\\CMS\\Core\\Attribute\\AsAllowedCallable';
        if (Typo3Version::atLeast(14)) {
            self::expect(class_exists($attribute), 'AsAllowedCallable missing');
            foreach (['quiz', 'progress'] as $name) {
                $attrs = (new \ReflectionMethod(\Makewert\Qwissit\Frontend\Renderer::class, $name))->getAttributes($attribute);
                self::expect($attrs !== [], 'Renderer::' . $name . '() without #[AsAllowedCallable]');
            }
            return 'quiz/progress with #[AsAllowedCallable]';
        }
        self::expect($method->isPublic(), 'Renderer::quiz() not public');
        return 'attribute not needed';
    }

    private function preview(): string
    {
        $item = \TYPO3\CMS\Backend\View\BackendLayout\Grid\GridColumnItem::class;
        if (Typo3Version::atLeast(14)) {
            self::expect(method_exists($item, 'getRow'), 'GridColumnItem::getRow() missing');
            return 'getRow()';
        }
        self::expect(method_exists($item, 'getRecord'), 'GridColumnItem::getRecord() missing');
        return 'getRecord() is the row';
    }

    private function db(): string
    {
        $counts = [];
        foreach (['tx_qwissit_installation', 'tx_qwissit_result', 'tx_qwissit_learner'] as $table) {
            $counts[] = $table . '=' . (int)Db::one($table, 'SELECT COUNT(*) FROM ' . $table);
        }
        // Write, read and delete a row with a learner key no real one can have (real keys are hex).
        $key = 'selftest-' . bin2hex(random_bytes(6));
        $uid = Db::insert('tx_qwissit_learner', ['installation' => 0, 'learner' => $key, 'fe_user' => 0, 'crdate' => time()]);
        try {
            $row = Db::row('tx_qwissit_learner', 'SELECT uid, learner FROM tx_qwissit_learner WHERE uid = ?', [$uid]);
            self::expect(($row['learner'] ?? '') === $key, 'row not read back');
            self::expect(Db::update('tx_qwissit_learner', ['fe_user' => 1], ['uid' => $uid]) === 1, 'update failed');
            self::expect(count(Db::rows('tx_qwissit_learner', 'SELECT uid FROM tx_qwissit_learner WHERE uid IN (' . Db::marks([$uid, 0]) . ')', [$uid, 0])) === 1, 'IN (…) failed');
        } finally {
            Db::delete('tx_qwissit_learner', ['uid' => $uid]);
        }
        self::expect(Db::one('tx_qwissit_learner', 'SELECT uid FROM tx_qwissit_learner WHERE uid = ?', [$uid]) === null, 'row not deleted');
        return implode(', ', $counts);
    }

    private function texts(): string
    {
        $want = ['de' => 'Üben', 'es' => 'Practicar', 'fr' => 'S’entraîner', 'en' => 'Practise'];
        $before = T::lang();
        $out = [];
        try {
            foreach ($want as $lang => $text) {
                T::setLang($lang);
                self::expect(T::__('Practise') === $text, $lang . ': "' . T::__('Practise') . '", expected "' . $text . '"');
                $out[] = $lang;
            }
        } finally {
            T::setLang($before);
        }
        return implode(', ', $out);
    }

    private function cache(): string
    {
        $cache = GeneralUtility::makeInstance(CacheManager::class)->getCache('qwissit');
        $id = 'selftest_' . bin2hex(random_bytes(4));
        $cache->set($id, 'ok', [], 60);
        $got = $cache->get($id);
        $cache->remove($id);
        self::expect($got === 'ok', 'set/get failed');
        return (new \ReflectionClass($cache->getBackend()))->getShortName();
    }
}
