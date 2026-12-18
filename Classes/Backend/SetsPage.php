<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Compat\SiteBase;
use Makewert\Qwissit\Compat\Typo3Version;
use Makewert\Qwissit\Content\Usage;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Local\Import;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Area "Sets" of the backend module, with two subtabs: "In use" (sets in a Qwissit content element: own sets on
 * top, sets of Qwissit of the chosen site below) and "Add" (new set, import, own sets not in use yet, more sets of
 * Qwissit with search). Languages as pills, licence in the row, "Put on a new page", translating a set or a page
 * with its element; the import (CSV or JSON, preview first) is a view of its own. Records are kept with the forms of
 * TYPO3; what the page changes goes through the DataHandler (SetsActions).
 */
final class SetsPage
{
    /** Seconds a preview of an import is kept. */
    public const KEEP = 3600;
    /** Rows of "More sets of Qwissit" before "Show more". */
    public const FIRST = 8;

    private ServerRequestInterface $request;
    /** @var callable(array):string URL of the module */
    private $url;
    /** @var callable(string,string,string,array):string form of the module */
    private $form;
    private bool $admin;
    /** @var array<string,array>|null */
    private ?array $usage = null;
    private ?Site $site = null;
    private ?QwissitSets $qwissit = null;

    public function __construct(ServerRequestInterface $request, callable $url, callable $form, bool $admin = false)
    {
        $this->request = $request;
        $this->url = $url;
        $this->form = $form;
        $this->admin = $admin;
    }

    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function url(array $params): string
    {
        return ($this->url)($params);
    }

    private function form(string $action, string $inner, string $class = 'qw-inline', array $params = []): string
    {
        return ($this->form)($action, $inner, $class, $params);
    }

    private function param(string $name): string
    {
        return (string)($this->request->getQueryParams()[$name] ?? '');
    }

    private function hidden(array $fields): string
    {
        $out = '';
        foreach ($fields as $name => $value) {
            $out .= '<input type="hidden" name="' . $this->e((string)$name) . '" value="' . $this->e((string)$value) . '">';
        }
        return $out;
    }

    /** The current subtab: use (start) or add. */
    private function tab(): string
    {
        return $this->param('tab') === 'add' ? 'add' : 'use';
    }

    /** Address of a view of the area, with the chosen site. */
    private function sets(array $params = []): string
    {
        $base = ['action' => 'sets', 'tab' => $this->tab()];
        if ($this->site() !== null && count($this->sites()) > 1) {
            $base['site'] = $this->site()->getIdentifier();
        }
        return $this->url($params + $base);
    }

    // ----- Links into TYPO3 -------------------------------------------------------------------------------------------

    private function route(string $route, array $params): string
    {
        try {
            return (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute($route, $params);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function editUrl(string $table, int $uid, string $what = 'edit'): string
    {
        return $this->route('record_edit', ['edit' => [$table => [$uid => $what]], 'returnUrl' => $this->sets()]);
    }

    /** The list module of a folder (v14 calls it "records" and shows one language at a time). */
    private function listUrl(int $pid, int $languageId = 0): string
    {
        if (Typo3Version::atLeast(14)) {
            $url = $this->route('records', ['id' => $pid] + ($languageId > 0 ? ['languages' => [$languageId]] : []));
            if ($url !== '') {
                return $url;
            }
        }
        return $this->route('web_list', ['id' => $pid]);
    }

    /** The page module of a page, in a language (v11 SET[language], v12/v13 language, v14 languages). */
    public static function pageModuleUrl(int $pid, int $languageId = 0): string
    {
        $params = ['id' => $pid];
        if ($languageId > 0) {
            if (Typo3Version::atLeast(14)) {
                $params['languages'] = [$languageId];
            } elseif (Typo3Version::atLeast(12)) {
                $params['language'] = $languageId;
            } else {
                $params['SET'] = ['language' => $languageId];
            }
        }
        try {
            return (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('web_layout', $params);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** Scheme and host of this backend, for absolute addresses of pictures in an export. */
    private function host(): string
    {
        $params = $this->request->getAttribute('normalizedParams');
        return $params instanceof NormalizedParams ? rtrim($params->getRequestHost(), '/') : '';
    }

    // ----- Data -------------------------------------------------------------------------------------------------------

    /** Folders a new set may go into: pid => title. */
    private function folders(): array
    {
        $rows = Db::rows('pages', 'SELECT uid, title FROM pages WHERE deleted = 0 AND doktype = 254 AND sys_language_uid = 0 ORDER BY title, uid');
        $out = [];
        foreach ($rows as $row) {
            if (Import::mayWrite((int)$row['uid'])) {
                // The title alone: the page ID in brackets looked like a number of sets.
                $out[(int)$row['uid']] = (string)$row['title'];
            }
        }
        return $out;
    }

    /** Incomplete questions of a set (originals, not hidden). */
    private function incomplete(int $setId): int
    {
        $courses = array_map('intval', array_column(Sets::courseRows($setId), 'uid'));
        if ($courses === []) {
            return 0;
        }
        return (int)Db::one(Sets::QUESTION, 'SELECT COUNT(*) FROM ' . Sets::QUESTION . ' WHERE deleted = 0 AND hidden = 0 AND sys_language_uid IN (0, -1) AND incomplete = 1 AND parentid IN (' . Db::marks($courses) . ')', $courses);
    }

    /** Last change of a set, its courses or its questions (any language). */
    private function changed(int $setId): int
    {
        $last = (int)Db::one(Sets::SET, 'SELECT MAX(tstamp) FROM ' . Sets::SET . ' WHERE uid = ? OR l10n_parent = ?', [$setId, $setId]);
        $courses = array_map('intval', array_column(Db::rows(Sets::COURSE, 'SELECT uid FROM ' . Sets::COURSE . ' WHERE parentid = ? AND deleted = 0', [$setId]), 'uid'));
        if ($courses !== []) {
            $last = max($last, (int)Db::one(Sets::COURSE, 'SELECT MAX(tstamp) FROM ' . Sets::COURSE . ' WHERE uid IN (' . Db::marks($courses) . ') OR l10n_parent IN (' . Db::marks($courses) . ')', array_merge($courses, $courses)));
            $last = max($last, (int)Db::one(Sets::QUESTION, 'SELECT MAX(tstamp) FROM ' . Sets::QUESTION . ' WHERE parentid IN (' . Db::marks($courses) . ')', $courses));
        }
        return $last;
    }

    /**
     * State of the translation of a set per language of its site: complete (every text of the set, its courses,
     * questions and answers has a translation record), partial or missing.
     *
     * @return array<int,array{title:string,code:string,state:string,done:int,total:int}>
     */
    public static function translationStates(array $set): array
    {
        $courses = array_column($set['courses'], 'id');
        $questions = [];
        foreach ($courses as $courseId) {
            foreach (Sets::questions((int)$courseId) as $q) {
                $questions[] = $q['id'];
            }
        }
        $answers = $questions === [] ? [] : array_map('intval', array_column(Db::rows(Sets::ANSWER, 'SELECT uid FROM ' . Sets::ANSWER . ' WHERE deleted = 0 AND hidden = 0 AND sys_language_uid IN (0, -1) AND parentid IN (' . Db::marks($questions) . ')', $questions), 'uid'));
        $total = 1 + count($courses) + count($questions) + count($answers);
        $out = [];
        foreach (Import::languages($set['pid']) as $languageId => $language) {
            $records = count(Sets::overlays(Sets::SET, [$set['id']], $languageId));
            $done = self::translated(Sets::SET, 'title', [$set['id']], $languageId)
                + self::translated(Sets::COURSE, 'title', $courses, $languageId)
                + self::translated(Sets::QUESTION, 'question', $questions, $languageId)
                + self::translated(Sets::ANSWER, 'text', $answers, $languageId);
            $state = $records === 0 ? 'missing' : ($done >= $total ? 'complete' : 'partial');
            $out[$languageId] = ['title' => $language['title'], 'code' => $language['code'], 'state' => $state, 'done' => $done, 'total' => $total];
        }
        return $out;
    }

    /**
     * Translations of records that are translated: their text differs from the original, or they were edited after
     * TYPO3 made them ("localize" copies the texts of the original, so a fresh translation is not translated yet).
     * A text without letters (110, 2 m) reads the same in every language and counts as translated.
     */
    private static function translated(string $table, string $field, array $uids, int $languageId): int
    {
        $uids = array_values(array_filter(array_map('intval', $uids)));
        if ($uids === [] || $languageId <= 0) {
            return 0;
        }
        $rows = Db::rows($table, 'SELECT o.' . $field . ' AS t, p.' . $field . ' AS o, o.tstamp, o.crdate FROM ' . $table . ' o JOIN ' . $table . ' p ON p.uid = o.l10n_parent'
            . ' WHERE o.deleted = 0 AND o.hidden = 0 AND o.sys_language_uid = ? AND o.l10n_parent IN (' . Db::marks($uids) . ')', array_merge([$languageId], $uids));
        $done = 0;
        foreach ($rows as $row) {
            $done += (string)$row['t'] !== (string)$row['o'] || (int)$row['tstamp'] > (int)$row['crdate'] || !preg_match('/\p{L}/u', (string)$row['t']) ? 1 : 0;
        }
        return $done;
    }

    private function usage(): array
    {
        return $this->usage ??= Usage::all();
    }

    /** @return Site[] */
    private function sites(): array
    {
        return GeneralUtility::makeInstance(SiteFinder::class)->getAllSites();
    }

    /** The chosen site: ?site=, else the site of the page chosen in the page tree, else the first one. */
    private function site(): ?Site
    {
        if ($this->site !== null) {
            return $this->site;
        }
        $sites = $this->sites();
        $id = $this->param('site') !== '' ? $this->param('site') : (string)(((array)$this->request->getParsedBody())['site'] ?? '');
        if (!isset($sites[$id]) && (int)$this->param('id') > 0) {
            $site = Usage::site((int)$this->param('id'));
            $id = $site !== null ? $site->getIdentifier() : '';
        }
        return $this->site = $sites[$id] ?? (reset($sites) ?: null);
    }

    /** The sets of Qwissit of the chosen site, or null when the site is not connected. */
    private function qwissit(): ?QwissitSets
    {
        if ($this->qwissit !== null) {
            return $this->qwissit;
        }
        $site = $this->site();
        if ($site === null) {
            return null;
        }
        $client = new Client(Installation::forSite($site->getIdentifier(), SiteBase::of($site)));
        return $client->installation()->isConnected() ? $this->qwissit = new QwissitSets($client) : null;
    }

    /** Own sets the user may read, split: [in use, not in use]. */
    private function ownSplit(): array
    {
        $in = [];
        $out = [];
        foreach (Sets::all() as $set) {
            if (Usage::pagesOf($this->usage(), 'local', $set['id']) !== []) {
                $in[] = $set;
            } else {
                $out[] = $set;
            }
        }
        return [$in, $out];
    }

    /** Sets of Qwissit of the chosen site: [in use (id => row), the others that run (id => row)]. */
    private function qwissitSplit(): array
    {
        $qwissit = $this->qwissit();
        if ($qwissit === null) {
            return [[], []];
        }
        $sets = $qwissit->sets();
        $in = [];
        foreach (Usage::setIds($this->usage(), 'qwissit', $this->site()->getIdentifier()) as $id) {
            $in[$id] = $sets[$id] ?? ['id' => $id, 'name' => T::f('Set %s (not available)', (string)$id), 'color' => '', 'state' => 'locked', 'courses' => 0, 'questions' => 0, 'levels' => [], 'languages' => [], 'missing' => true];
        }
        uasort($in, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        $others = array_filter($sets, static fn(array $s): bool => !isset($in[$s['id']]) && in_array($s['state'], QwissitSets::RUNNING, true));
        return [$in, $others];
    }

    // ----- Page -------------------------------------------------------------------------------------------------------

    public function page(): string
    {
        if ($this->param('view') === 'import') {
            return '<p class="qw-crumb"><a href="' . $this->e($this->url(['action' => 'sets', 'tab' => 'add'])) . '">' . $this->e(T::__('Sets')) . '</a> › ' . $this->e(T::__('Import')) . '</p>'
                . $this->importCard();
        }
        [$ownIn, $ownOut] = $this->ownSplit();
        [$qwIn, $qwOut] = $this->qwissitSplit();
        $tab = $this->tab();
        $html = '<nav class="qw-nav qw-sub" aria-label="' . $this->e(T::__('Sets')) . '" data-qw-import="' . $this->e($this->url(['action' => 'sets', 'view' => 'import'])) . '">';
        foreach (['use' => [T::__('In use'), count($ownIn) + count($qwIn)], 'add' => [T::__('Add'), count($ownOut) + count($qwOut)]] as $key => [$label, $count]) {
            $html .= '<a href="' . $this->e($this->sets(['tab' => $key])) . '"' . ($key === $tab ? ' aria-current="page"' : '') . '>' . $this->e($label) . ' <span>(' . $count . ')</span></a>';
        }
        $html .= '</nav>';
        $html .= $tab === 'use' ? $this->inUse($ownIn, $qwIn) : $this->add($ownIn, $ownOut, $qwOut);
        return $html . $this->dialogs();
    }

    /** "In use": own sets in an element, below them the sets of Qwissit of the chosen site in an element. */
    private function inUse(array $ownIn, array $qwIn): string
    {
        $html = '<div class="qw-card"><h2>' . $this->e(T::__('Own sets')) . ' <span class="qw-count">(' . count($ownIn) . ')</span></h2>';
        $html .= $ownIn ? $this->ownTable($ownIn, false)
            : '<p class="qw-muted">' . $this->e(T::__('No own set is in a content element yet. New sets and sets not used yet are under')) . ' <a href="' . $this->e($this->sets(['tab' => 'add'])) . '">' . $this->e(T::__('Add')) . '</a>.</p>';
        $html .= '</div>' . $this->siteSwitch();
        $missing = $this->qwissitMissing();
        if ($missing !== '') {
            return $html . $missing;
        }
        $html .= $this->copyNote() . '<div class="qw-card"><h2>' . $this->e(T::__('Sets of Qwissit on this website')) . ' <span class="qw-count">(' . count($qwIn) . ')</span></h2>';
        $html .= $qwIn ? $this->qwissitTable($qwIn) : '<p class="qw-muted">' . $this->e(T::__('No set of Qwissit is in a content element of this site yet.')) . '</p>';
        return $html . '</div>';
    }

    /** "Add": new set, import, own sets not in use yet; more sets of Qwissit with search. */
    private function add(array $ownIn, array $ownOut, array $qwOut): string
    {
        $folders = $this->folders();
        $all = array_merge($ownIn, $ownOut);
        if ($all === []) {
            $html = '<div class="qw-card"><h2>' . $this->e(T::__('Own sets')) . ' <span class="qw-count">(0)</span></h2><p>'
                . $this->e(T::__('No own sets yet. A set has courses, and each course has questions in the levels Easy, Medium and Hard. They run on this website without Qwissit, without a licence and without limits.')) . '</p>';
            $html .= $folders ? '<div class="qw-row">' . $this->newSet($all, $folders, true) . '<a class="btn btn-default" href="' . $this->e($this->url(['action' => 'sets', 'view' => 'import'])) . '">' . $this->e(T::__('Import questions')) . '</a></div>'
                : '<p class="qw-muted">' . $this->e(T::__('To create a set, first create a folder in the page tree (page type "Folder") on which you may edit content.')) . '</p>';
            $html .= '</div>';
        } else {
            $html = '<div class="qw-card"><h2>' . $this->e(T::__('Own sets')) . ' <span class="qw-count">(' . $this->e(T::f('%d not used yet', count($ownOut))) . ')</span>'
                . ($folders ? ' ' . $this->newSet($all, $folders, false) . ' <a class="btn btn-default" href="' . $this->e($this->url(['action' => 'sets', 'view' => 'import'])) . '">' . $this->e(T::__('Import')) . '</a>' : '') . '</h2>';
            $html .= $ownOut ? $this->ownTable($ownOut, true) : '<p class="qw-muted">' . $this->e(T::__('Every own set is in a content element.')) . '</p>';
            $html .= '</div>';
        }
        $html .= $this->siteSwitch();
        $missing = $this->qwissitMissing();
        if ($missing !== '') {
            return $html . $missing;
        }
        return $html . $this->copyNote() . $this->moreCard($qwOut) . $this->suggestCard();
    }

    /** "New set": one folder with sets → a button; several → a choice; no set yet → every writable folder. */
    private function newSet(array $sets, array $folders, bool $primary): string
    {
        $withSets = array_intersect_key($folders, array_flip(array_column($sets, 'pid')));
        $choice = $withSets ?: $folders;
        $class = $primary ? 'btn btn-primary' : 'btn btn-default';
        if (count($choice) === 1) {
            return '<a class="' . $class . '" href="' . $this->e($this->editUrl(Sets::SET, (int)array_key_first($choice), 'new')) . '">' . $this->e(T::__('New set')) . '</a>';
        }
        // links, no script: the backend of TYPO3 13/14 allows no inline handlers; <details> opens without one
        $html = '<details class="qw-drop"><summary class="' . $class . '">' . $this->e(T::__('New set')) . ' ▾</summary><ul>';
        foreach ($choice as $pid => $title) {
            $html .= '<li><a href="' . $this->e($this->editUrl(Sets::SET, $pid, 'new')) . '">' . $this->e(T::f('in “%s”', $title)) . '</a></li>';
        }
        return $html . '</ul></details>';
    }

    private function siteSwitch(): string
    {
        $sites = $this->sites();
        if (count($sites) < 2 || $this->site() === null) {
            return '';
        }
        $html = '<div class="qw-site"><span>' . $this->e(T::__('Website')) . '</span>';
        foreach ($sites as $id => $site) {
            $html .= '<a class="btn btn-default btn-sm" href="' . $this->e($this->url(['action' => 'sets', 'tab' => $this->tab(), 'site' => $id])) . '"'
                . ($id === $this->site()->getIdentifier() ? ' aria-current="page"' : '') . '>' . $this->e($id) . ' <span class="qw-muted">' . $this->e((string)preg_replace('#^https?://#', '', rtrim(SiteBase::of($site), '/'))) . '</span></a>';
        }
        return $html . '</div>';
    }

    /** Instead of the tables of Qwissit: no site, or the chosen site is not connected (or blocked). */
    private function qwissitMissing(): string
    {
        if ($this->site() === null) {
            return '<div class="qw-card"><h2>' . $this->e(T::__('Sets of Qwissit')) . '</h2><p>' . $this->e(T::__('This TYPO3 has no site yet. Create a site in the module Site Management first.')) . '</p></div>';
        }
        $settings = $this->admin ? ' <a href="' . $this->e($this->url(['action' => 'connection', 'site' => $this->site()->getIdentifier()])) . '">' . $this->e(T::__('Settings')) . '</a>' : '';
        if ($this->qwissit() === null) {
            return '<div class="qw-card"><h2>' . $this->e(T::__('Sets of Qwissit')) . '</h2><p>' . $this->e(T::__('This site is not connected with Qwissit yet. Once it is, the sets of Qwissit appear here.')) . $settings . '</p></div>';
        }
        if ($this->qwissit()->isBlocked()) {
            return '<div class="qw-card"><h2>' . $this->e(T::__('Sets of Qwissit')) . '</h2><p>' . $this->e(ModuleController::blockedText()) . '</p></div>';
        }
        return '';
    }

    private function copyNote(): string
    {
        return $this->qwissit() !== null && $this->qwissit()->isCopy()
            ? '<div class="alert alert-warning">' . $this->e(T::__('Qwissit cannot be reached at the moment. The list shows the sets as last known, without the ends of the licences.')) . '</div>' : '';
    }

    // ----- Building blocks --------------------------------------------------------------------------------------------

    private function cube(string $color): string
    {
        $color = Sets::color($color);
        $html = '<span class="qw-cube" aria-hidden="true">';
        for ($i = 0; $i < 9; $i++) {
            $html .= '<b style="background:' . $this->e($color) . ($i % 2 ? ';opacity:.55' : '') . '"></b>';
        }
        return $html . '</span>';
    }

    private function levels(array $levels): string
    {
        $html = '';
        foreach (Sets::LEVELS as $level) {
            if (!empty($levels[$level])) {
                $html .= '<span class="qw-lv">' . $this->e(Block::levelName($level) . ' ' . (int)$levels[$level]) . '</span>';
            }
        }
        return $html;
    }

    private function date(int $time): string
    {
        $format = (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] ?? 'd.m.Y');
        return $time > 0 ? date($format, $time) : '–';
    }

    private function pill(string $text, string $class, string $title, string $href = ''): string
    {
        return $href !== ''
            ? '<a class="qw-pill ' . $class . '" href="' . $this->e($href) . '" title="' . $this->e($title) . '">' . $this->e($text) . '</a>'
            : '<span class="qw-pill ' . $class . '" title="' . $this->e($title) . '">' . $this->e($text) . '</span>';
    }

    /** Pages with an element of a set, linked into the page module; hidden ones marked, unreadable ones counted. */
    private function usedOn(array $pages): string
    {
        if ($pages === []) {
            return '<span class="qw-muted">–</span>';
        }
        $html = '';
        $other = 0;
        foreach ($pages as $page) {
            if (!Sets::pageReadable($page['pid'])) {
                $other++;
                continue;
            }
            $html .= '<div><a href="' . $this->e(self::pageModuleUrl($page['pid'])) . '" title="' . $this->e(T::__('Open in the page module')) . '">' . $this->e($this->pagePath($page['pid'])) . '</a>'
                . ($page['hidden'] ? ' <span class="qw-hidden">' . $this->e(T::__('hidden')) . '</span>' : '') . '</div>';
        }
        if ($other > 0) {
            $html .= '<div class="qw-muted">' . $this->e(T::n('+%d page', '+%d pages', $other)) . '</div>';
        }
        return $html;
    }

    /** "Parent › Page" (the root page of a site is left out). */
    private function pagePath(int $pid): string
    {
        $page = BackendUtility::getRecord('pages', $pid, 'uid, pid, title, is_siteroot');
        if (!is_array($page)) {
            return '#' . $pid;
        }
        $parent = (int)$page['pid'] > 0 && empty($page['is_siteroot']) ? BackendUtility::getRecord('pages', (int)$page['pid'], 'title, is_siteroot') : null;
        return (is_array($parent) && empty($parent['is_siteroot']) ? $parent['title'] . ' › ' : '') . $page['title'];
    }

    // ----- Own sets ---------------------------------------------------------------------------------------------------

    private function ownTable(array $sets, bool $add): string
    {
        $canPut = $add && $this->site() !== null && SetsActions::mayCreatePages() && SetsActions::parentPages($this->site()) !== [];
        $html = '<div class="table-fit qw-scroll"><table class="table table-striped qw-sets"><thead><tr><th>' . $this->e(T::__('Name')) . '</th><th>' . $this->e(T::__('Languages')) . '</th><th class="qw-num">'
            . $this->e(T::__('Courses')) . '</th><th>' . $this->e(T::__('Questions')) . '</th>' . ($add ? '' : '<th>' . $this->e(T::__('Used on')) . '</th>') . '<th>' . $this->e(T::__('Changed')) . '</th>' . ($canPut ? '<th></th>' : '') . '</tr></thead><tbody>';
        foreach ($sets as $one) {
            $set = Sets::set($one['id']);
            $pages = Usage::pagesOf($this->usage(), 'local', $one['id']);
            if ($set === null) {
                // hidden: listed by name only
                $html .= '<tr><td><div class="qw-name">' . $this->cube('') . '<div><a href="' . $this->e($this->editUrl(Sets::SET, $one['id'])) . '"><b>' . $this->e($one['name']) . '</b></a> <span class="qw-hidden">' . $this->e(T::__('hidden')) . '</span></div></div></td>'
                    . '<td></td><td></td><td></td>' . ($add ? '' : '<td>' . $this->usedOn($pages) . '</td>') . '<td>' . $this->e($this->date($this->changed($one['id']))) . '</td>' . ($canPut ? '<td></td>' : '') . '</tr>';
                continue;
            }
            $folder = BackendUtility::getRecord('pages', $set['pid'], 'title');
            $states = self::translationStates($set);
            $missing = $this->incomplete($set['id']);
            $html .= '<tr><td><div class="qw-name">' . $this->cube($set['color']) . '<div><a href="' . $this->e($this->editUrl(Sets::SET, $set['id'])) . '" title="' . $this->e(T::__('Edit in the form')) . '"><b>' . $this->e($set['name']) . '</b></a>'
                . '<div class="qw-folder">' . $this->e(T::__('Folder')) . ' <a href="' . $this->e($this->listUrl($set['pid'])) . '" title="' . $this->e(T::__('List module')) . '">' . $this->e((string)($folder['title'] ?? '#' . $set['pid'])) . '</a></div>'
                . $this->ownActions($set, $states) . '</div></div></td>'
                . '<td>' . $this->ownPills($set, $states) . '</td><td class="qw-num">' . count($set['courses']) . '</td>'
                . '<td><b>' . (int)$set['questions'] . '</b><br>' . $this->levels($set['levels'])
                . ($missing > 0 ? '<br><span class="qw-warn">' . $this->e(T::n('%d incomplete', '%d incomplete', $missing)) . '</span>' : '') . '</td>'
                . ($add ? '' : '<td>' . $this->usedOn($pages) . '</td>') . '<td>' . $this->e($this->date($this->changed($set['id']))) . '</td>'
                . ($canPut ? '<td><a class="btn btn-default btn-sm" href="' . $this->e($this->sets(['put' => 'l:' . $set['id']])) . '">' . $this->e(T::__('Put on a new page')) . '</a></td>' : '') . '</tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** Language pills of an own set: the default language filled, ✓ translated, ◐ partly, "+ XX" create, "XX –". */
    private function ownPills(array $set, array $states): string
    {
        $site = Usage::site($set['pid']);
        if ($site === null) {
            return '<span class="qw-muted">–</span>';
        }
        $default = $site->getDefaultLanguage();
        $html = '<div class="qw-pills">' . $this->pill(strtoupper(substr(\Makewert\Qwissit\Service\Env::languageCode($default), 0, 2)), 'is-orig', T::f('%s: original language', (string)$default->getTitle()));
        $write = Import::mayWrite($set['pid']);
        foreach ($states as $languageId => $state) {
            $code = strtoupper($state['code']);
            if ($state['state'] === 'complete') {
                $html .= $this->pill($code . ' ✓', 'is-ok', T::f('%s: translated', $state['title']), $this->listUrl($set['pid'], $languageId));
            } elseif ($state['state'] === 'partial') {
                $html .= $this->pill($code . ' ◐', 'is-part', T::f('%1$s: partly translated (%2$d of %3$d texts)', $state['title'], $state['done'], $state['total']), $this->listUrl($set['pid'], $languageId));
            } elseif ($write && SetsActions::mayLanguage($languageId)) {
                $html .= $this->pill('+ ' . $code, 'is-add', T::f('Create translation: %s', $state['title']), $this->sets(['tr' => $set['id'], 'lang' => $languageId]));
            } else {
                $html .= $this->pill($code . ' –', '', T::f('%s: not translated', $state['title']));
            }
        }
        return $html . '</div>';
    }

    /** Copy · Export ▾ · Delete, each only with the right for it. The name opens the form (no "Edit"). */
    private function ownActions(array $set, array $states): string
    {
        $write = Import::mayWrite($set['pid']);
        $parts = [];
        if ($write) {
            $parts[] = $this->form('setcopy', $this->hidden(['set' => $set['id'], 'tab' => $this->tab()]) . '<button type="submit" class="qw-link">' . $this->e(T::__('Copy')) . '</button>');
        }
        $export = '<details class="qw-drop"><summary class="qw-link">' . $this->e(T::__('Export')) . ' ▾</summary><ul>'
            . '<li><a href="' . $this->e($this->url(['action' => 'setexport', 'set' => $set['id'], 'as' => 'json'])) . '">JSON</a></li>';
        $site = Usage::site($set['pid']);
        $export .= '<li><a href="' . $this->e($this->url(['action' => 'setexport', 'set' => $set['id'], 'as' => 'csv'])) . '">CSV' . ($site !== null ? ' (' . $this->e((string)$site->getDefaultLanguage()->getTitle()) . ')' : '') . '</a></li>';
        foreach ($states as $languageId => $state) {
            if ($state['state'] !== 'missing') {
                $export .= '<li><a href="' . $this->e($this->url(['action' => 'setexport', 'set' => $set['id'], 'as' => 'csv', 'language' => $languageId])) . '">CSV ' . $this->e(strtoupper($state['code'])) . '</a></li>';
            }
        }
        $parts[] = $export . '</ul></details>';
        if ($write) {
            $parts[] = '<a class="qw-del" href="' . $this->e($this->sets(['del' => $set['id']])) . '">' . $this->e(T::__('Delete')) . '</a>';
        }
        return '<div class="qw-acts">' . implode(' <span aria-hidden="true">·</span> ', $parts) . '</div>';
    }

    // ----- Sets of Qwissit --------------------------------------------------------------------------------------------

    private function licenceCell(array $set, array $licences): string
    {
        $state = $set['state'];
        $class = ['licensed' => 'qw-ok', 'trial' => 'qw-warn', 'expired' => 'qw-err', 'locked' => 'qw-err'][$state] ?? '';
        $html = '<span class="' . $class . '">' . $this->e(QwissitSets::stateText($state)) . '</span>';
        $licence = $licences[$set['id']] ?? null;
        if ($state === 'licensed' && $licence !== null && $licence['until'] !== '') {
            $html .= '<br><span class="qw-muted">' . $this->e(T::f('until %s', $this->date((int)strtotime($licence['until'])))) . '</span>';
        }
        if ($this->admin && empty($set['missing']) && $this->site() !== null) {
            $sid = ['site' => $this->site()->getIdentifier(), 'set' => $set['id']];
            if (in_array($state, ['trial', 'locked'], true)) {
                $html .= '<br>' . $this->form('checkout', $this->hidden($sid + ['kind' => 'new']) . '<button type="submit" class="qw-link">' . $this->e(T::__('Get a licence')) . '</button>');
            } elseif ($state === 'expired' || ($licence !== null && $licence['renew'])) {
                $html .= '<br>' . $this->form('checkout', $this->hidden($sid + ['kind' => 'renew']) . '<button type="submit" class="qw-link">' . $this->e(T::__('Renew')) . '</button>');
            }
        }
        return $html;
    }

    /** Sets of Qwissit in elements of the chosen site. */
    private function qwissitTable(array $sets): string
    {
        $licences = $this->qwissit()->licences();
        $languages = Usage::languages($this->site());
        $html = '<div class="table-fit qw-scroll"><table class="table table-striped qw-sets"><thead><tr><th>' . $this->e(T::__('Name')) . '</th><th class="qw-num">' . $this->e(T::__('Courses')) . '</th><th>'
            . $this->e(T::__('Questions')) . '</th><th>' . $this->e(T::__('Languages')) . '</th><th>' . $this->e(T::__('Used on')) . '</th><th>' . $this->e(T::__('Licence')) . '</th></tr></thead><tbody>';
        foreach ($sets as $set) {
            $pages = Usage::pagesOf($this->usage(), 'qwissit', $set['id'], $this->site()->getIdentifier());
            $pills = '';
            foreach ($pages as $page) {
                if (!Sets::pageReadable($page['pid'])) {
                    continue;
                }
                $one = $this->pagePills($set, $page, $languages);
                $pills .= count($pages) > 1 ? '<div class="qw-grp"><small>' . $this->e($this->pagePath($page['pid'])) . '</small>' . $one . '</div>' : $one;
            }
            $html .= '<tr><td><div class="qw-name">' . $this->cube($set['color']) . '<b>' . $this->e($set['name']) . '</b></div></td><td class="qw-num">' . (int)$set['courses'] . '</td>'
                . '<td><b>' . (int)$set['questions'] . '</b><br>' . $this->levels($set['levels']) . '</td><td>' . $pills . '</td><td>' . $this->usedOn($pages) . '</td><td>' . $this->licenceCell($set, $licences) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** Pills of one page with a set of Qwissit, one per language of the site. */
    private function pagePills(array $set, array $page, array $languages): string
    {
        $html = '<div class="qw-pills">';
        foreach ($languages as $languageId => $language) {
            $code = strtoupper($language['code']);
            $state = Usage::pageState($page, $languageId, $language['code'], $set['languages']);
            switch ($state['state']) {
                case 'ok':
                    $html .= $this->pill($code . ' ✓', 'is-ok', T::f('%s: page translated, element visible', $language['title']), self::pageModuleUrl($page['pid'], $languageId));
                    break;
                case 'partial':
                    $html .= $this->pill($code . ' ◐', 'is-part', T::f('%s: page hidden, or the element is hidden or missing', $language['title']), self::pageModuleUrl($page['pid'], $languageId));
                    break;
                case 'add':
                    $html .= SetsActions::mayTranslatePage($page['pid'], $languageId)
                        ? $this->pill('+ ' . $code, 'is-add', T::f('Translate the page with the element: %s', $language['title']), $this->sets(['pt' => $page['pid'], 'lang' => $languageId, 'set' => $set['id']]))
                        : $this->pill($code . ' –', '', T::f('%s: no page yet', $language['title']));
                    break;
                default:
                    $html .= $this->pill($code . ' –', '', T::f('%s: the set does not have this language', $language['title']));
            }
        }
        return $html . '</div>';
    }

    /** More sets of Qwissit that run and are on no page yet: search, the first 8, "Show more". */
    private function moreCard(array $sets): string
    {
        $all = $this->param('more') === '1';
        $licences = $this->qwissit()->licences();
        $languages = Usage::languages($this->site());
        $canPut = SetsActions::mayCreatePages() && SetsActions::parentPages($this->site()) !== [];
        $html = '<div class="qw-card" data-qw-search-card><h2>' . $this->e(T::__('More sets of Qwissit')) . ' <span class="qw-count">(' . count($sets) . ')</span></h2>'
            . '<div class="qw-tools"><span class="qw-muted">' . $this->e(T::__('Put one of these sets on a new page: a hidden page with the Qwissit element opens in the page module.')) . '</span>'
            // shown by backend.js; without a script the table shows every set
            . '<input type="search" class="form-control" data-qw-search hidden placeholder="' . $this->e(T::__('Search sets')) . '" aria-label="' . $this->e(T::__('Search sets')) . '"></div>'
            . '<div class="table-fit qw-scroll"><table class="table table-striped qw-sets"><thead><tr><th>' . $this->e(T::__('Name')) . '</th><th class="qw-num">' . $this->e(T::__('Courses')) . '</th><th>'
            . $this->e(T::__('Questions')) . '</th><th>' . $this->e(T::__('Languages')) . '</th><th>' . $this->e(T::__('Licence')) . '</th>' . ($canPut ? '<th></th>' : '') . '</tr></thead><tbody>';
        $i = 0;
        foreach ($sets as $set) {
            $pills = '<div class="qw-pills">';
            foreach ($languages as $language) {
                $code = strtoupper($language['code']);
                $has = $set['languages'] === [] || in_array($language['code'], $set['languages'], true);
                $pills .= $has ? $this->pill($code . ' ✓', 'is-ok', T::f('%s: the set has this language', $language['title']))
                    : $this->pill($code . ' –', '', T::f('%s: the set does not have this language', $language['title']));
            }
            $pills .= '</div>';
            $extra = !$all && $i >= self::FIRST;
            $html .= '<tr data-qw-name="' . $this->e(mb_strtolower($set['name'])) . '"' . ($extra ? ' data-qw-extra hidden' : '') . '><td><div class="qw-name">' . $this->cube($set['color']) . '<b>' . $this->e($set['name']) . '</b></div></td>'
                . '<td class="qw-num">' . (int)$set['courses'] . '</td><td><b>' . (int)$set['questions'] . '</b><br>' . $this->levels($set['levels']) . '</td><td>' . $pills . '</td><td>' . $this->licenceCell($set, $licences) . '</td>'
                . ($canPut ? '<td><a class="btn btn-default btn-sm" href="' . $this->e($this->sets(['put' => 'q:' . $set['id']])) . '">' . $this->e(T::__('Put on a new page')) . '</a></td>' : '') . '</tr>';
            $i++;
        }
        $html .= '<tr data-qw-nomatch' . ($sets ? ' hidden' : '') . '><td colspan="' . ($canPut ? 6 : 5) . '">' . $this->e($sets ? T::__('No set matches the search.') : T::__('Every set of Qwissit that runs on this site is in a content element.')) . '</td></tr>';
        $html .= '</tbody></table></div>';
        if (!$all && count($sets) > self::FIRST) {
            $html .= '<p class="qw-more"><a class="btn btn-default" data-qw-more href="' . $this->e($this->sets(['more' => 1])) . '">' . $this->e(T::__('Show more')) . ' <span class="qw-muted">(' . (count($sets) - self::FIRST) . ')</span></a></p>';
        }
        return $html . '</div>';
    }

    private function suggestCard(): string
    {
        $html = '<div class="qw-card"><h2>' . $this->e(T::__('Your set is not there?')) . '</h2><p class="qw-muted">';
        if ($this->admin) {
            return $html . $this->e(T::__('Suggest a set to us – for an exam, a subject or a curriculum.')) . ' <a href="' . $this->e($this->url(['action' => 'connection', 'site' => $this->site()->getIdentifier()])) . '#qwissit-suggest">'
                . $this->e(T::__('Suggest a set')) . '</a></p></div>';
        }
        return $html . $this->e(T::__('An administrator can suggest a new set to Qwissit under Settings.')) . '</p></div>';
    }

    // ----- Dialogs ----------------------------------------------------------------------------------------------------

    /** The dialog the address asks for (delete, translate, put on a new page), open over the page. */
    private function dialogs(): string
    {
        $q = $this->request->getQueryParams();
        if (!empty($q['del'])) {
            return $this->deleteDialog((int)$q['del']);
        }
        if (!empty($q['tr'])) {
            return $this->translateSetDialog((int)$q['tr'], (int)($q['lang'] ?? 0));
        }
        if (!empty($q['pt'])) {
            return $this->translatePageDialog((int)$q['pt'], (int)($q['lang'] ?? 0), (int)($q['set'] ?? 0));
        }
        if (!empty($q['put'])) {
            return $this->putDialog((string)$q['put']);
        }
        return '';
    }

    /** A dialog over the page: the form does it, Cancel goes back to the page (focus on Cancel). */
    private function dialog(string $title, string $html, string $action, array $fields, string $button, string $class = 'btn btn-primary', array $params = []): string
    {
        $cancel = '<a class="btn btn-default" autofocus href="' . $this->e($this->sets()) . '">' . $this->e(T::__('Cancel')) . '</a>';
        $inner = $this->hidden($fields + ['tab' => $this->tab()]) . $html . '<div class="qw-row qw-end">' . $cancel . '<button type="submit" class="' . $class . '">' . $this->e($button) . '</button></div>';
        return '<dialog class="qw-dialog" open aria-labelledby="qwissit-dialog-title"><div class="qw-card"><h2 id="qwissit-dialog-title">' . $this->e($title) . '</h2>'
            . $this->form($action, $inner, '', $params) . '</div></dialog>';
    }

    private function deleteDialog(int $setId): string
    {
        $set = Sets::set($setId) ?? Sets::set($setId, 0);
        $row = Db::row(Sets::SET, 'SELECT uid, pid, title FROM ' . Sets::SET . ' WHERE uid = ? AND deleted = 0 AND sys_language_uid IN (0, -1)', [$setId]);
        if ($row === null || !Import::mayWrite((int)$row['pid'])) {
            return '';
        }
        $courses = $set !== null ? count($set['courses']) : count(Sets::courseRows($setId));
        $questions = $set !== null ? (int)$set['questions'] : 0;
        $html = '<p>' . $this->e(T::f('%1$s and %2$s are deleted, with their translations. Results of the learners stay under Results.', T::n('%d course', '%d courses', $courses), T::n('%d question', '%d questions', $questions))) . '</p>';
        $pages = Usage::pagesOf($this->usage(), 'local', $setId);
        if ($pages) {
            $html .= '<p class="qw-warn">' . $this->e(T::f('Content elements on %s show “Set not found” afterwards.', implode(', ', array_map(fn($p) => $this->pagePath($p['pid']), $pages)))) . '</p>';
        }
        $html .= '<p class="qw-muted">' . $this->e(T::__('Like every delete in TYPO3, the records can be restored from the recycler.')) . '</p>';
        return $this->dialog(T::f('Delete “%s”?', (string)$row['title']), $html, 'setdelete', ['set' => $setId], T::__('Delete set'), 'btn btn-danger');
    }

    private function translateSetDialog(int $setId, int $languageId): string
    {
        $set = Sets::row($setId);
        $languages = $set !== null ? Import::languages((int)$set['pid']) : [];
        if ($set === null || !isset($languages[$languageId]) || !Import::mayWrite((int)$set['pid'])) {
            return '';
        }
        $html = '<p>' . $this->e(T::f('TYPO3 creates the %s records of the set, its courses, questions and answers with the texts of the original and opens the form. Then replace the texts.', $languages[$languageId]['title'])) . '</p>';
        return $this->dialog(T::f('Translate “%1$s” into %2$s', (string)$set['title'], $languages[$languageId]['title']), $html, 'settranslate', ['set' => $setId, 'lang' => $languageId], T::__('Create translation'));
    }

    private function translatePageDialog(int $pid, int $languageId, int $setId): string
    {
        $site = Usage::site($pid);
        $languages = $site !== null ? Usage::languages($site) : [];
        $page = BackendUtility::getRecord('pages', $pid, 'title');
        if (!isset($languages[$languageId]) || $languageId <= 0 || !is_array($page)) {
            return '';
        }
        $title = $languages[$languageId]['title'];
        $html = '<p>' . $this->e(T::f('TYPO3 creates the %1$s page with the Qwissit element (mode “Translate”) and opens it in the page module. The element shows the questions in %1$s by itself; the page stays hidden until you publish it.', $title)) . '</p>'
            . '<p class="qw-muted">' . $this->e(T::__('Other content of the page is not translated here: translate it in the page module as usual.')) . '</p>';
        return $this->dialog(T::f('Translate page “%1$s” into %2$s', (string)$page['title'], $title), $html, 'pagetranslate', ['page' => $pid, 'lang' => $languageId, 'site' => $site->getIdentifier()], T::__('Create translation'));
    }

    private function putDialog(string $set): string
    {
        $site = $this->site();
        if ($site === null || !preg_match('/^([ql]):([1-9]\d{0,9})$/D', $set, $m) || !SetsActions::mayCreatePages()) {
            return '';
        }
        $name = '';
        if ($m[1] === 'l') {
            $row = Sets::row((int)$m[2]);
            $name = $row !== null ? (string)$row['title'] : '';
        } elseif ($this->qwissit() !== null) {
            $name = (string)($this->qwissit()->sets()[(int)$m[2]]['name'] ?? '');
        }
        $parents = SetsActions::parentPages($site);
        if ($name === '' || $parents === []) {
            return '';
        }
        $options = '';
        foreach ($parents as $uid => $parent) {
            $options .= '<option value="' . $uid . '">' . str_repeat('&nbsp;&nbsp;&nbsp;', $parent['depth']) . $this->e($parent['title']) . '</option>';
        }
        $html = '<p class="qw-muted">' . $this->e(T::__('A hidden page with one Qwissit content element for the whole set is created and opens in the page module. Make it visible there when it is ready.')) . '</p>'
            . '<p><label for="qw-put-title"><b>' . $this->e(T::__('Title of the page')) . '</b></label><input type="text" class="form-control" id="qw-put-title" name="title" required maxlength="255" value="' . $this->e($name) . '"></p>'
            . '<p><label for="qw-put-parent"><b>' . $this->e(T::__('Below the page')) . '</b></label><select class="form-select form-control" id="qw-put-parent" name="parent">' . $options . '</select></p>'
            . '<p class="qw-muted">' . $this->e(T::__('Only pages of the chosen website on which you may create pages. The element follows the language of the page.')) . '</p>';
        return $this->dialog(T::f('Put “%s” on a new page', $name), $html, 'pagecreate', ['set' => $set, 'site' => $site->getIdentifier()], T::__('Create page'));
    }

    // ----- Import -----------------------------------------------------------------------------------------------------

    private function importCard(): string
    {
        $sets = Sets::all();
        $folders = $this->folders();
        $preview = $this->kept($this->param('preview'));
        $html = '<div class="qw-card" id="qwissit-import"><h2>' . $this->e(T::__('Import questions')) . '</h2>';
        if ($preview === null) {
            if (!$folders && !$sets) {
                return $html . '<p class="qw-muted">' . $this->e(T::__('To create a set, first create a folder in the page tree (page type "Folder") on which you may edit content.')) . '</p></div>';
            }
            $html .= str_replace('<form ', '<form enctype="multipart/form-data" ', $this->form('import', '<input type="hidden" name="MAX_FILE_SIZE" value="' . Import::MAX_BYTES . '">'
                . '<label for="qw-file">' . $this->e(T::__('File')) . '</label><input type="file" id="qw-file" name="file" accept=".csv,.txt,.tsv,.json,text/csv,application/json" required>'
                . '<button type="submit" class="btn btn-default">' . $this->e(T::__('Show preview')) . '</button>'
                . '<a href="' . $this->e($this->url(['action' => 'template'])) . '">' . $this->e(T::__('Download the template (CSV)')) . '</a>', 'qw-row'))
                . '<p class="qw-muted">' . $this->e(T::__('CSV from a spreadsheet or JSON of an export, at most 2 MB and 5,000 questions.') . ' '
                . T::f('Columns of the CSV: %s. The column correct names the right answers by their number, e.g. 2 or 1,3.', implode(', ', Import::COLUMNS))) . '</p>';
            return $html . '</div>';
        }
        [$token, $result] = $preview;
        $count = Import::count($result);
        $errors = count($result['errors']);
        $facts = [(string)($result['file'] ?? '')];
        if ($result['type'] === 'csv') {
            $names = [';' => T::__('semicolon'), ',' => T::__('comma'), "\t" => T::__('tab')];
            $facts[] = T::f('separated by %s', $names[$result['delimiter']] ?? $result['delimiter']);
        }
        $facts[] = (string)$result['encoding'];
        $facts[] = T::n('%d row', '%d rows', (int)$result['rows']);
        $html .= '<p>' . $this->e(T::__('Read:')) . ' <b>' . $this->e(implode(' · ', array_filter($facts))) . '</b></p>';
        $html .= '<p><span class="qw-ok">' . $this->e(T::n('%d question is taken over', '%d questions are taken over', $count)) . '</span>'
            . ($errors ? ' · <span class="qw-err">' . $this->e(T::n('%d row with an error', '%d rows with an error', $errors)) . '</span>' : '') . '</p>';
        if ($result['courses']) {
            $html .= '<div class="table-fit"><table class="table table-striped"><thead><tr><th>' . $this->e(T::__('Course')) . '</th>';
            foreach (Sets::LEVELS as $level) {
                $html .= '<th>' . $this->e(Block::levelName($level)) . '</th>';
            }
            $html .= '<th>' . $this->e(T::__('Together')) . '</th></tr></thead><tbody>';
            foreach ($result['courses'] as $course) {
                $per = array_count_values(array_column($course['questions'], 'level'));
                $html .= '<tr><td>' . $this->e($course['name']) . '</td>';
                foreach (Sets::LEVELS as $level) {
                    $html .= '<td>' . (empty($per[$level]) ? '–' : (int)$per[$level]) . '</td>';
                }
                $html .= '<td><b>' . count($course['questions']) . '</b></td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        if ($result['errors']) {
            $html .= '<div class="alert alert-danger"><b>' . $this->e(T::n('%d row is not taken over:', '%d rows are not taken over:', $errors)) . '</b><br>'
                . implode('<br>', array_map(fn($e) => $this->e($e[0] . ': ' . $e[1]), array_slice($result['errors'], 0, 200))) . ($errors > 200 ? '<br>…' : '') . '</div>';
        }
        if ($result['hints']) {
            $html .= '<div class="alert alert-warning">' . implode('<br>', array_map(fn($e) => $this->e($e[0] . ': ' . $e[1]), array_slice($result['hints'], 0, 200))) . '</div>';
        }
        $languages = array_keys((array)($result['set']['texts'] ?? []));
        if ($languages) {
            $html .= '<p class="qw-muted">' . $this->e(T::f('Translations in the file: %s. They go into the languages of the site with the same code.', implode(', ', $languages))) . '</p>';
        }
        // The language of the file against the default language of each site the file may go into.
        $notes = [];
        $writable = array_filter($sets, static fn($s) => Import::mayWrite($s['pid']));
        foreach (array_unique(array_merge(array_keys($folders), array_column($writable, 'pid'))) as $pid) {
            [$kind, $note] = Import::languageNote($result, (int)$pid);
            if ($note !== '') {
                $notes[$note] = $kind;
            }
        }
        if ($notes) {
            $html .= '<div class="alert ' . (in_array('mismatch', $notes, true) ? 'alert-warning' : 'alert-info') . '">'
                . implode('<br>', array_map(fn($n) => $this->e($n), array_keys($notes))) . '</div>';
        }
        if ($count === 0) {
            return $html . '<p><a class="btn btn-default" href="' . $this->e($this->url(['action' => 'sets', 'view' => 'import'])) . '">' . $this->e(T::__('Choose another file')) . '</a></p></div>';
        }
        $name = (string)($result['set']['name'] ?? '');
        $name = $name !== '' ? $name : ucfirst(trim((string)preg_replace('/[-_]+/', ' ', (string)pathinfo((string)($result['file'] ?? ''), PATHINFO_FILENAME))));
        $inner = '<input type="hidden" name="preview" value="' . $this->e($token) . '">';
        if ($folders) {
            $inner .= '<div class="qw-row"><label><input type="radio" name="target" value="new" checked> ' . $this->e(T::__('Create a new set')) . '</label>'
                . '<input type="text" name="name" class="form-control" style="max-width:300px" value="' . $this->e($name) . '" aria-label="' . $this->e(T::__('Name of the new set')) . '">'
                . '<select name="folder" class="form-select form-control" style="max-width:300px" aria-label="' . $this->e(T::__('Folder')) . '">';
            foreach ($folders as $pid => $title) {
                $inner .= '<option value="' . $pid . '">' . $this->e($title) . '</option>';
            }
            $inner .= '</select></div>';
        }
        if ($writable) {
            $inner .= '<div class="qw-row"><label><input type="radio" name="target" value="add"' . ($folders ? '' : ' checked') . '> ' . $this->e(T::__('Add to a set')) . '</label>'
                . '<span class="qw-muted">' . $this->e(T::__('(courses with the same name get the questions, others are created)')) . '</span></div>'
                . '<div class="qw-row"><label><input type="radio" name="target" value="replace"> ' . $this->e(T::__('Replace a set')) . '</label>'
                . '<span class="qw-muted">' . $this->e(T::__('(all its questions so far are deleted; courses with the same name keep their content elements)')) . '</span></div>'
                . '<div class="qw-row"><label for="qw-import-set">' . $this->e(T::__('Set')) . '</label><select id="qw-import-set" name="set" class="form-select form-control" style="max-width:320px">';
            foreach ($writable as $one) {
                $inner .= '<option value="' . (int)$one['id'] . '">' . $this->e($one['name']) . '</option>';
            }
            $inner .= '</select></div>';
        }
        $inner .= '<div class="qw-row"><button type="submit" class="btn btn-primary">' . $this->e(T::n('Save %d question', 'Save %d questions', $count)) . '</button>'
            . '<a class="btn btn-default" href="' . $this->e($this->url(['action' => 'sets', 'tab' => 'add'])) . '">' . $this->e(T::__('Cancel')) . '</a></div>';
        return $html . $this->form('importsave', $inner, 'qw-import') . '</div>';
    }

    // ----- Import and export ------------------------------------------------------------------------------------------

    private static function dir(): string
    {
        $dir = Environment::getVarPath() . '/qwissit';
        if (!is_dir($dir)) {
            GeneralUtility::mkdir_deep($dir);
        }
        return $dir;
    }

    /** File of a kept preview of this backend user. */
    private function file(string $token): string
    {
        $user = (int)($GLOBALS['BE_USER']->user['uid'] ?? 0);
        $key = substr(hash_hmac('sha256', $user . '|' . $token, (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? '')), 0, 32);
        return self::dir() . '/import-' . $key . '.json';
    }

    /** @return array{0:string,1:array}|null token and read file */
    private function kept(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/D', $token)) {
            return null;
        }
        $file = $this->file($token);
        if (!is_file($file) || (int)filemtime($file) < time() - self::KEEP) {
            return null;
        }
        $result = json_decode((string)file_get_contents($file), true);
        return is_array($result) ? [$token, $result] : null;
    }

    /** Remove previews older than an hour. */
    private static function clean(): void
    {
        foreach (glob(self::dir() . '/import-*.json') ?: [] as $file) {
            if ((int)@filemtime($file) < time() - self::KEEP) {
                @unlink($file);
            }
        }
    }

    /** Upload: read the file and keep what was read for the preview. @return array{0:string,1:string} token, fatal error */
    public function upload(): array
    {
        self::clean();
        $file = $this->request->getUploadedFiles()['file'] ?? null;
        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            $error = $file instanceof UploadedFileInterface ? $file->getError() : UPLOAD_ERR_NO_FILE;
            return ['', in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? T::__('The file is larger than 2 MB.') : T::__('Please choose a file.')];
        }
        // PSR-7 UploadedFileInterface::getSize(), not the icon sizes the scanner thinks of.
        // @extensionScannerIgnoreLine
        if ((int)$file->getSize() > Import::MAX_BYTES) {
            return ['', T::__('The file is larger than 2 MB.')];
        }
        $name = (string)$file->getClientFilename();
        $result = Import::parse((string)$file->getStream(), $name);
        if ($result['fatal'] !== '') {
            return ['', (string)$result['fatal']];
        }
        $result['file'] = (string)preg_replace('/[^A-Za-z0-9._ -]/u', '', basename($name));
        $token = bin2hex(random_bytes(12));
        file_put_contents($this->file($token), (string)json_encode($result, JSON_UNESCAPED_UNICODE));
        return [$token, ''];
    }

    /** Save a kept preview. @return array{0:bool,1:string} ok, message */
    public function save(): array
    {
        $post = (array)$this->request->getParsedBody();
        $kept = $this->kept((string)($post['preview'] ?? ''));
        $target = (string)($post['target'] ?? '');
        if ($kept === null || !in_array($target, ['new', 'add', 'replace'], true)) {
            return [false, T::__('The preview has expired. Please choose the file again.')];
        }
        [$token, $result] = $kept;
        [$setId, $hints] = Import::apply($result, $target, (int)($post['set'] ?? 0), (int)($post['folder'] ?? 0), (string)($post['name'] ?? ''));
        @unlink($this->file($token));
        if ($setId <= 0) {
            return [false, implode(' ', $hints)];
        }
        \Makewert\Qwissit\Frontend\PageCache::flushElementPages();
        return [true, trim(T::n('%d question saved.', '%d questions saved.', Import::count($result)) . ' ' . implode(' ', $hints))];
    }

    /** Download a set as JSON or CSV (in a language of the site), or the template. */
    public function download(string $format): ResponseInterface
    {
        if ($format === 'template') {
            return $this->send('qwissit-template.csv', 'text/csv', Import::csv(Import::templateRows(), Import::exportDelimiter()));
        }
        $params = $this->request->getQueryParams();
        $setId = (int)($params['set'] ?? 0);
        $set = Sets::row($setId);
        $readable = false;
        foreach (Sets::all() as $one) {
            $readable = $readable || $one['id'] === $setId;
        }
        if ($set === null || !$readable) {
            return $this->send('error.txt', 'text/plain', T::__('Set not found.'), 404);
        }
        $slug = (string)$set['slug'] !== '' ? (string)$set['slug'] : 'set-' . $setId;
        if ($format === 'json') {
            return $this->send('qwissit-' . $slug . '.json', 'application/json', (string)json_encode(Import::toJson($setId, $this->host()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $languageId = (int)($params['language'] ?? 0);
        $languages = Import::languages((int)$set['pid']);
        $languageId = isset($languages[$languageId]) ? $languageId : 0;
        $suffix = $languageId > 0 ? '-' . $languages[$languageId]['code'] : '';
        return $this->send('qwissit-' . $slug . $suffix . '.csv', 'text/csv', Import::csv(Import::toRows($setId, $languageId, $this->host()) ?? [], Import::exportDelimiter()));
    }

    private function send(string $name, string $type, string $body, int $status = 200): ResponseInterface
    {
        $response = new Response('php://temp', $status, [
            'Content-Type' => $type . '; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $name) . '"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->getBody()->write($body);
        return $response;
    }
}
