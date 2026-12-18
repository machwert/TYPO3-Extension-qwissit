<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Functional\Local;

use Makewert\Qwissit\Backend\SetsActions;
use Makewert\Qwissit\Backend\SetsPage;
use Makewert\Qwissit\Content\Usage;
use Makewert\Qwissit\Local\Import;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Tests\Functional\Support\Scene;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

require_once __DIR__ . '/../Support/Scene.php';

/**
 * Area "Sets" of the module (OpenSpec typo3-sets-overview) in a booted TYPO3 with its database.
 * 1.2: a set counts as in use with an element in the default language, also on a hidden page; a deleted element
 *      and a translated element do not count.
 * 4.2: pills of a page with a set of Qwissit per language: page and element translated and visible (ok), page
 *      translation hidden (partial), no page yet (add), language the set lacks (none).
 * 2.2–2.4: translating an own set makes a translation of the set, each course, question and answer; a copy has as many
 *      records as the original; deleting removes the set with everything below it.
 * Everything the test makes is removed again; the rows of the site are counted before and after.
 */
final class SetsPageTest extends TestCase
{
    private const NAME = 'Qwissit functional sets page';
    private const FAKE = 999990;

    private static int $folder = 0;
    private static ?Site $site = null;
    /** @var int[] */
    private array $pages = [];
    /** @var int[] */
    private array $sets = [];
    /** @var array<string,int> */
    private array $before = [];

    public static function setUpBeforeClass(): void
    {
        Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
        Bootstrap::initializeBackendAuthentication();
        $GLOBALS['LANG'] = GeneralUtility::makeInstance(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
        if ((new Typo3Version())->getMajorVersion() === 11) {
            // see OwnSetsTest: v11 defines the page types in ext_tables.php
            // @extensionScannerIgnoreLine
            Bootstrap::loadExtTables();
        }
        self::$folder = (int)Db::one(Sets::SET, 'SELECT s.pid FROM ' . Sets::SET . ' s JOIN pages p ON p.uid = s.pid WHERE s.deleted = 0 AND p.deleted = 0 ORDER BY s.uid LIMIT 1');
        self::$site = self::$folder > 0 ? Usage::site(self::$folder) : null;
    }

    protected function setUp(): void
    {
        if (self::$folder === 0 || self::$site === null) {
            self::markTestSkipped('needs a folder with own sets in a site (Build/e2e/stage2.sh makes one)');
        }
        $this->before = self::counts();
    }

    /** @return array<string,int> */
    private static function counts(): array
    {
        $out = [];
        foreach ([Sets::SET, Sets::COURSE, Sets::QUESTION, Sets::ANSWER, 'pages', 'tt_content'] as $table) {
            $out[$table] = (int)Db::one($table, 'SELECT COUNT(*) FROM ' . $table);
        }
        return $out;
    }

    protected function tearDown(): void
    {
        if ($this->pages !== []) {
            $pages = array_map('intval', array_column(Db::rows('pages', 'SELECT uid FROM pages WHERE uid IN (' . Db::marks($this->pages) . ') OR l10n_parent IN (' . Db::marks($this->pages) . ')', array_merge($this->pages, $this->pages)), 'uid'));
            $elements = array_map('intval', array_column(Db::rows('tt_content', 'SELECT uid FROM tt_content WHERE pid IN (' . Db::marks($pages) . ')', $pages), 'uid'));
            Db::execute('tt_content', 'DELETE FROM tt_content WHERE pid IN (' . Db::marks($pages) . ')', $pages);
            Db::execute('pages', 'DELETE FROM pages WHERE uid IN (' . Db::marks($pages) . ')', $pages);
            // history, reference index and log of exactly these records
            Scene::forgetTraces('tt_content', $elements);
            Scene::forgetTraces('pages', $pages);
        }
        // the set tree: sets with translations, then each level below them (originals and translations)
        $ids = $this->sets;
        foreach ([Sets::SET => null, Sets::COURSE => 'parentid', Sets::QUESTION => 'parentid', Sets::ANSWER => 'parentid'] as $table => $field) {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if ($ids === []) {
                break;
            }
            $sql = $field === null
                ? 'SELECT uid FROM ' . $table . ' WHERE uid IN (' . Db::marks($ids) . ') OR l10n_parent IN (' . Db::marks($ids) . ')'
                : 'SELECT uid FROM ' . $table . ' WHERE ' . $field . ' IN (' . Db::marks($ids) . ')';
            $rows = array_map('intval', array_column(Db::rows($table, $sql, $field === null ? array_merge($ids, $ids) : $ids), 'uid'));
            if ($rows !== []) {
                Db::execute($table, 'DELETE FROM ' . $table . ' WHERE uid IN (' . Db::marks($rows) . ')', $rows);
                Scene::forgetTraces($table, $rows);
            }
            $ids = $rows;
        }
        $this->pages = [];
        $this->sets = [];
        if ($this->before !== []) {
            self::assertSame($this->before, self::counts(), 'rows of the site changed by the test');
        }
    }

    private function dataHandler(array $data, array $cmd = []): DataHandler
    {
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        $handler->start($data, $cmd);
        $handler->process_datamap();
        $handler->process_cmdmap();
        self::assertSame([], $handler->errorLog, 'DataHandler errors');
        return $handler;
    }

    private static function flex(string $set): array
    {
        return ['data' => ['sDEF' => ['lDEF' => ['set' => ['vDEF' => $set], 'scope' => ['vDEF' => 'set']]]]];
    }

    /** A page below the root of the site with Qwissit elements: [page, [element uid …]]. */
    private function page(bool $hidden, array $sets): array
    {
        $data = ['pages' => ['NEWp' => ['pid' => self::$site->getRootPageId(), 'title' => self::NAME, 'hidden' => $hidden ? 1 : 0, 'doktype' => 1]]];
        foreach ($sets as $i => $set) {
            $data['tt_content']['NEWc' . $i] = ['pid' => 'NEWp', 'CType' => 'qwissit_quiz', 'colPos' => 0, 'sys_language_uid' => 0, 'pi_flexform' => self::flex($set)];
        }
        $ids = $this->dataHandler($data)->substNEWwithIDs;
        $this->pages[] = (int)$ids['NEWp'];
        $elements = [];
        foreach (array_keys($sets) as $i) {
            $elements[] = (int)$ids['NEWc' . $i];
        }
        return [(int)$ids['NEWp'], $elements];
    }

    /** Languages of the site other than the default one: id => code. */
    private static function otherLanguages(): array
    {
        $out = [];
        foreach (Usage::languages(self::$site) as $id => $language) {
            if ($id > 0) {
                $out[$id] = $language['code'];
            }
        }
        return $out;
    }

    public function testInUseCountsDefaultLanguageAlsoOnHiddenPages(): void
    {
        [$page, $elements] = $this->page(true, ['q:' . (self::FAKE + 1), 'q:' . (self::FAKE + 2)]);
        // a deleted element does not count
        $this->dataHandler([], ['tt_content' => [$elements[1] => ['delete' => 1]]]);
        // an element of another language with its own set does not count either
        Db::insert('tt_content', ['pid' => $page, 'CType' => 'qwissit_quiz', 'sys_language_uid' => 1, 'l18n_parent' => 0, 'pi_flexform' => '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="set"><value index="vDEF">q:' . (self::FAKE + 3) . '</value></field></language></sheet></data></T3FlexForms>']);
        $usage = Usage::all();
        $pages = Usage::pagesOf($usage, 'qwissit', self::FAKE + 1);
        self::assertArrayHasKey($page, $pages, 'set on a hidden page is in use');
        self::assertTrue($pages[$page]['hidden'], 'page marked hidden');
        self::assertSame(self::$site->getIdentifier(), $pages[$page]['site']);
        self::assertSame([], Usage::pagesOf($usage, 'qwissit', self::FAKE + 2), 'deleted element: not in use');
        self::assertSame([], Usage::pagesOf($usage, 'qwissit', self::FAKE + 3), 'element of another language: not in use');
        self::assertContains(self::FAKE + 1, Usage::setIds($usage, 'qwissit', self::$site->getIdentifier()));
        self::assertNotContains(self::FAKE + 1, Usage::setIds($usage, 'qwissit', 'another-site'));
    }

    public function testPillsOfAPagePerLanguage(): void
    {
        // Sites with one language (v12/v13 test systems) check what needs no translation; the rest needs the languages.
        $languages = self::otherLanguages();
        [$page, $elements] = $this->page(false, ['q:' . (self::FAKE + 4)]);
        $entry = Usage::pagesOf(Usage::all(), 'qwissit', self::FAKE + 4)[$page];
        self::assertSame('ok', Usage::pageState($entry, 0, '', [])['state'], 'default language: visible');
        $ids = array_keys($languages);
        $first = $ids[0] ?? self::FAKE;
        $code = $languages[$first] ?? 'xx';
        $codes = array_values($languages) ?: ['xx'];
        self::assertSame('add', Usage::pageState($entry, $first, $code, $codes)['state'], 'no page yet');
        self::assertSame('none', Usage::pageState($entry, $first, $code, ['yy'])['state'], 'set lacks the language');
        if ($languages === []) {
            return;
        }

        // first language: page and element translated by the module, page published → ok
        [$ok] = SetsActions::translatePage($page, $first);
        self::assertTrue($ok);
        $translation = Usage::pageTranslation($page, $first);
        self::assertNotNull($translation);
        self::assertSame(1, (int)$translation['hidden'], 'page translation starts hidden');
        $element = Usage::elementTranslation($elements[0], $first);
        self::assertNotNull($element, 'element translated with the page');
        self::assertSame(0, (int)$element['hidden'], 'element translation visible');
        self::assertSame('partial', Usage::pageState($entry, $first, $code, $codes)['state'], 'hidden page: partial');
        $this->dataHandler(['pages' => [(int)$translation['uid'] => ['hidden' => 0]]]);
        self::assertSame('ok', Usage::pageState($entry, $first, $code, $codes)['state'], 'published: ok');

        // second language: page translated without element → partial
        if (isset($ids[1])) {
            $this->dataHandler([], ['pages' => [$page => ['localize' => $ids[1]]]]);
            self::assertSame('partial', Usage::pageState($entry, $ids[1], $languages[$ids[1]], $codes)['state'], 'no element: partial');
        }
    }

    /** An own set with two courses (one question each, two answers) in the folder. */
    private function makeSet(): int
    {
        $pid = self::$folder;
        $ids = $this->dataHandler([
            Sets::SET => ['NEWs' => ['pid' => $pid, 'title' => self::NAME, 'slug' => 'qwissit-functional', 'courses' => 'NEWc1,NEWc2']],
            Sets::COURSE => [
                'NEWc1' => ['pid' => $pid, 'title' => 'Course one', 'questions' => 'NEWq1'],
                'NEWc2' => ['pid' => $pid, 'title' => 'Course two', 'questions' => 'NEWq2'],
            ],
            Sets::QUESTION => [
                'NEWq1' => ['pid' => $pid, 'level' => 'easy', 'question' => 'First?', 'answers' => 'NEWa1,NEWa2'],
                'NEWq2' => ['pid' => $pid, 'level' => 'hard', 'question' => 'Second?', 'answers' => 'NEWa3,NEWa4'],
            ],
            Sets::ANSWER => [
                'NEWa1' => ['pid' => $pid, 'text' => 'Yes', 'correct' => 1],
                'NEWa2' => ['pid' => $pid, 'text' => 'No', 'correct' => 0],
                'NEWa3' => ['pid' => $pid, 'text' => '42', 'correct' => 1],
                'NEWa4' => ['pid' => $pid, 'text' => 'Seven', 'correct' => 0],
            ],
        ])->substNEWwithIDs;
        $this->sets[] = (int)$ids['NEWs'];
        return (int)$ids['NEWs'];
    }

    /** Records of a set per table and language: [table => [language => n]]. */
    private static function tree(int $setId): array
    {
        // walk deleted records too, count only those not deleted (a delete must reach every level)
        $sets = array_map('intval', array_column(Db::rows(Sets::SET, 'SELECT uid FROM ' . Sets::SET . ' WHERE uid = ? OR l10n_parent = ?', [$setId, $setId]), 'uid'));
        $out = [];
        $ids = $sets;
        foreach ([Sets::SET => 'uid', Sets::COURSE => 'parentid', Sets::QUESTION => 'parentid', Sets::ANSWER => 'parentid'] as $table => $field) {
            $rows = $ids === [] ? [] : Db::rows($table, 'SELECT uid, sys_language_uid, deleted FROM ' . $table . ' WHERE ' . $field . ' IN (' . Db::marks($ids) . ')', $ids);
            $out[$table] = array_count_values(array_map('intval', array_column(array_filter($rows, static fn($r) => (int)$r['deleted'] === 0), 'sys_language_uid')));
            ksort($out[$table]);
            $ids = array_map('intval', array_column($rows, 'uid'));
        }
        return $out;
    }

    public function testTranslateCopyAndDeleteAnOwnSet(): void
    {
        $setId = $this->makeSet();
        $languages = Import::languages(self::$folder);
        if ($languages !== []) {
            $language = (int)array_key_first($languages);
            [$ok, , $uid] = SetsActions::translateSet($setId, $language);
            self::assertTrue($ok, 'translation made');
            self::assertGreaterThan(0, $uid);
            $tree = self::tree($setId);
            self::assertSame([0 => 1, $language => 1], $tree[Sets::SET]);
            self::assertSame([0 => 2, $language => 2], $tree[Sets::COURSE]);
            self::assertSame([0 => 2, $language => 2], $tree[Sets::QUESTION]);
            self::assertSame([0 => 4, $language => 4], $tree[Sets::ANSWER]);
            // texts copied from the original: not translated yet (only "42" reads the same in every language)
            $state = SetsPage::translationStates(Sets::set($setId))[$language];
            self::assertSame('partial', $state['state']);
            self::assertSame(1, $state['done']);
        }
        [$ok, , $copy] = SetsActions::copySet($setId);
        self::assertTrue($ok, 'copy made');
        $this->sets[] = $copy;
        self::assertSame(self::tree($setId), self::tree($copy), 'the copy has as many records per language');
        self::assertSame(self::NAME . ' (copy)', (string)Db::one(Sets::SET, 'SELECT title FROM ' . Sets::SET . ' WHERE uid = ?', [$copy]));

        [$ok] = SetsActions::deleteSet($copy);
        self::assertTrue($ok, 'deleted');
        self::assertSame([Sets::SET => [], Sets::COURSE => [], Sets::QUESTION => [], Sets::ANSWER => []], self::tree($copy), 'nothing of the copy left');
        self::assertNotSame([], self::tree($setId)[Sets::ANSWER], 'the original stays');
    }
}
