<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use Makewert\Qwissit\Compat\SiteBase;
use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Compat\BackendPage;
use Makewert\Qwissit\Compat\FormToken;
use Makewert\Qwissit\Compat\Typo3Version;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Frontend\PageCache;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Results\Stats;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Privacy;
use Makewert\Qwissit\Service\T;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\RouteRedirect;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Backend module "Qwissit" (main module Web): results (everyone with access to the module, filtered by the page
 * tree), connection and licences, display and the data of a person (administrators only). Actions come as
 * ?action=; every form carries a token of TYPO3's form protection.
 */
final class ModuleController
{
    private const MODES = ['easy', 'medium', 'hard', 'extra', 'exam', 'trial'];

    /**
     * Steps that change something, with the area they belong to. They run only as POST of a form of the module (with
     * its token): TYPO3 passes a plain link to the backend on into the module with a fresh route token, so a link in
     * a mail or on another website could otherwise delete the data of a person, connect or save settings.
     */
    public const WRITING = [
        'connect' => 'connection',
        'disconnect' => 'connection',
        'addresses' => 'connection',
        'adopt' => 'connection',
        'display' => 'connection',
        'redeem' => 'connection',
        'suggest' => 'connection',
        'forget' => 'person',
        'import' => 'sets',
        'importsave' => 'sets',
        'setcopy' => 'sets',
        'setdelete' => 'sets',
        'settranslate' => 'sets',
        'pagecreate' => 'sets',
        'pagetranslate' => 'sets',
    ];

    /** Steps that only show or download something: they may come as a link. */
    public const READING = ['results', 'sets', 'setexport', 'template', 'checkout', 'buy', 'csv', 'export', 'connection', 'person'];

    private ServerRequestInterface $request;
    private string $notice = '';
    private string $noticeType = 'success';
    /** The request runs in the whole window (route qwissit_checkout), not in the frame of the module. */
    private bool $window = false;
    /** Qwissit answered that it blocked this installation (online admin): no "connect again", a contact instead. */
    private bool $blocked = false;

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->request = $request;
        $lang = (string)($GLOBALS['BE_USER']->user['lang'] ?? 'en');
        T::setLang($lang === '' || $lang === 'default' ? 'en' : $lang);
        $action = (string)($request->getQueryParams()['action'] ?? $request->getParsedBody()['action'] ?? 'results');
        $admin = $this->isAdmin();
        $adminOnly = ['connection', 'connect', 'disconnect', 'addresses', 'adopt', 'display', 'redeem', 'checkout', 'buy', 'suggest', 'person', 'forget', 'export'];
        if (in_array($action, $adminOnly, true) && !$admin) {
            return $this->forbidden();
        }
        if (isset(self::WRITING[$action]) && $request->getMethod() !== 'POST') {
            return $this->back(self::WRITING[$action], 'error', T::__('Nothing was changed. Please use the button on this page.'));
        }
        if ($request->getMethod() === 'POST') {
            $post = (array)$request->getParsedBody();
            // Not "token": that name belongs to the route token of TYPO3, which reads it from the form first.
            if (!FormToken::valid($request, $action, (string)($post['qwissit_token'] ?? ''))) {
                return $this->forbidden();
            }
        }
        switch ($action) {
            case 'sets':
                return $this->page('sets', $this->setsPage()->page());
            case 'import':
                [$token, $error] = $this->setsPage()->upload();
                return $error !== '' ? $this->back('sets', 'error', $error, ['view' => 'import']) : new RedirectResponse($this->url(['action' => 'sets', 'view' => 'import', 'preview' => $token]));
            case 'importsave':
                [$ok, $message] = $this->setsPage()->save();
                return $this->back('sets', $ok ? 'success' : 'error', $message, $ok ? ['tab' => 'add'] : ['view' => 'import']);
            case 'setexport':
                return $this->setsPage()->download((string)($request->getQueryParams()['as'] ?? 'json'));
            case 'template':
                return $this->setsPage()->download('template');
            case 'setcopy':
            case 'setdelete':
            case 'settranslate':
            case 'pagecreate':
            case 'pagetranslate':
                return $this->setsAction($action);
            case 'checkout':
                return $this->checkout($admin);
            case 'buy':
                // Link of a note on a page: the module runs in its frame here, where the purchase page cannot open.
                // The card asks once more, and its button opens the purchase page in the whole window.
                return $this->window ? $this->checkout($admin) : $this->page('connection', $this->buyCard() . $this->connectionPage());
            case 'csv':
                return $this->csv();
            case 'connect':
                return $this->connect();
            case 'disconnect':
                return $this->disconnect();
            case 'addresses':
                return $this->addresses();
            case 'adopt':
                return $this->adopt();
            case 'display':
                return $this->display();
            case 'redeem':
                return $this->redeem();
            case 'suggest':
                return $this->suggest();
            case 'forget':
                return $this->forget();
            case 'export':
                return $this->export();
            case 'connection':
                return $this->page('connection', $this->connectionPage());
            case 'person':
                return $this->page('person', $this->personPage());
        }
        return $this->page('results', $this->resultsPage(), true);
    }

    /**
     * Route qwissit_checkout: the form "Get a licence" / "Renew" of the module posts here into the whole window, so
     * that the purchase page of Qwissit opens there (with its address in the address bar) and not in the frame.
     */
    public function checkoutRoute(ServerRequestInterface $request): ResponseInterface
    {
        $this->window = true;
        return $this->handle($request->withQueryParams(['action' => 'checkout'] + $request->getQueryParams()));
    }

    private function setsPage(): SetsPage
    {
        return new SetsPage($this->request, fn(array $params): string => $this->url($params), fn(string $action, string $inner, string $class, array $params = []): string => $this->form($action, $inner, $class, $params), $this->isAdmin());
    }

    /**
     * A step of the area "Sets" (POST): copy, delete or translate an own set, put a set on a new page, translate a
     * page with its Qwissit elements. Afterwards to the form, the page module or back to the area with a message.
     */
    private function setsAction(string $action): ResponseInterface
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->forbidden();
        }
        $post = (array)$this->request->getParsedBody();
        $tab = ($post['tab'] ?? '') === 'add' ? 'add' : 'use';
        $site = $this->site();
        $back = ['tab' => $tab] + ($site !== null && count($this->sites()) > 1 ? ['site' => $site->getIdentifier()] : []);
        $set = (int)($post['set'] ?? 0);
        $language = (int)($post['lang'] ?? 0);
        switch ($action) {
            case 'setcopy':
                [$ok, $message] = SetsActions::copySet($set);
                return $this->back('sets', $ok ? 'success' : 'error', $message, $ok ? ['tab' => 'add'] + $back : $back);
            case 'setdelete':
                [$ok, $message] = SetsActions::deleteSet($set);
                return $this->back('sets', $ok ? 'success' : 'error', $message, $back);
            case 'settranslate':
                [$ok, $message, $uid] = SetsActions::translateSet($set, $language);
                if (!$ok) {
                    return $this->back('sets', 'error', $message, $back);
                }
                // the form of the translation; back to the area afterwards
                return new RedirectResponse((string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('record_edit', [
                    'edit' => [\Makewert\Qwissit\Local\Sets::SET => [$uid => 'edit']],
                    'returnUrl' => $this->url(['action' => 'sets'] + $back),
                ]));
            case 'pagecreate':
                if ($site === null) {
                    return $this->back('sets', 'error', T::__('Not found.'), $back);
                }
                [$ok, $message, $uid] = SetsActions::createPage($site, (string)($post['set'] ?? ''), (string)($post['title'] ?? ''), (int)($post['parent'] ?? 0));
                return $ok ? new RedirectResponse(SetsPage::pageModuleUrl($uid)) : $this->back('sets', 'error', $message, $back);
            case 'pagetranslate':
                $pid = (int)($post['page'] ?? 0);
                [$ok, $message] = SetsActions::translatePage($pid, $language);
                return $ok ? new RedirectResponse(SetsPage::pageModuleUrl($pid, $language)) : $this->back('sets', 'error', $message, $back);
        }
        return $this->forbidden();
    }

    private function isAdmin(): bool
    {
        return is_object($GLOBALS['BE_USER'] ?? null) && $GLOBALS['BE_USER']->isAdmin();
    }

    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function url(array $params = [], bool $absolute = false): string
    {
        $builder = GeneralUtility::makeInstance(UriBuilder::class);
        return (string)$builder->buildUriFromRoute(Links::ROUTE, $params, $absolute ? UriBuilder::ABSOLUTE_URL : UriBuilder::ABSOLUTE_PATH);
    }

    /** A page of the module for the whole window: the backend with the module in its frame (TYPO3 11–14). */
    private function windowUrl(array $params = [], bool $absolute = false): string
    {
        $builder = GeneralUtility::makeInstance(UriBuilder::class);
        return (string)$builder->buildUriWithRedirect('main', [], RouteRedirect::create(Links::ROUTE, $params), $absolute ? UriBuilder::ABSOLUTE_URL : UriBuilder::ABSOLUTE_PATH);
    }

    private function forbidden(): ResponseInterface
    {
        $response = new Response('php://temp', 403, ['Content-Type' => 'text/plain; charset=utf-8']);
        $response->getBody()->write(T::__('Sorry, you are not allowed to do that.'));
        return $response;
    }

    /** Back to a page of the module with a message (kept in the session of the backend user for one view). */
    private function back(string $action, string $type, string $text, array $params = []): ResponseInterface
    {
        $GLOBALS['BE_USER']->setAndSaveSessionData('qwissit_notice', ['type' => $type, 'text' => $text]);
        return new RedirectResponse($this->window ? $this->windowUrl(['action' => $action] + $params) : $this->url(['action' => $action] + $params));
    }

    private function form(string $action, string $inner, string $class = 'qw-inline', array $params = []): string
    {
        // The purchase page of Qwissit opens in the whole window: the module runs in a frame, and a page with
        // payment belongs in a window whose address bar shows where it comes from (route qwissit_checkout).
        $address = $action === 'checkout'
            ? (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute('qwissit_checkout', $params)
            : $this->url(['action' => $action] + $params);
        return '<form method="post" class="' . $class . '"' . ($action === 'checkout' ? ' target="_top"' : '') . ' action="' . $this->e($address) . '">'
            . '<input type="hidden" name="action" value="' . $this->e($action) . '">'
            . '<input type="hidden" name="qwissit_token" value="' . $this->e(FormToken::generate($this->request, $action)) . '">' . $inner . '</form>';
    }

    private function button(string $action, string $label, array $fields = [], string $class = 'btn btn-default', array $params = []): string
    {
        $hidden = '';
        foreach ($fields as $name => $value) {
            $hidden .= '<input type="hidden" name="' . $this->e((string)$name) . '" value="' . $this->e((string)$value) . '">';
        }
        return $this->form($action, $hidden . '<button type="submit" class="' . $class . '">' . $this->e($label) . '</button>', 'qw-inline', $params);
    }

    /** @return Site[] */
    private function sites(): array
    {
        return GeneralUtility::makeInstance(SiteFinder::class)->getAllSites();
    }

    private function site(): ?Site
    {
        $sites = $this->sites();
        $id = (string)($this->request->getQueryParams()['site'] ?? $this->request->getParsedBody()['site'] ?? '');
        return $sites[$id] ?? (reset($sites) ?: null);
    }

    private function client(Site $site): Client
    {
        return new Client(Installation::forSite($site->getIdentifier(), SiteBase::of($site)));
    }

    private function page(string $current, string $body, bool $charts = false): ResponseInterface
    {
        $notice = $GLOBALS['BE_USER']->getSessionData('qwissit_notice');
        $GLOBALS['BE_USER']->setAndSaveSessionData('qwissit_notice', null);
        // TYPO3 14 names the module in the bar above already: the heading is only there for screen readers. TYPO3 11–13
        // show no such bar (BackendPage leaves out their empty doc header), so there the heading is visible, with the
        // tiles of the module icon before it (as the bar of TYPO3 14 shows them: text colour and the blue accent of the
        // light scheme).
        if (Typo3Version::atLeast(14)) {
            $html = '<div class="qw-be"><h1 class="qw-sr">' . $this->e(T::__('Qwissit')) . '</h1><nav class="qw-nav">';
        } else {
            $icon = '<svg class="qw-title-icon" xmlns="http://www.w3.org/2000/svg" viewBox="5 5 14 14" width="22" height="22" aria-hidden="true">'
                . '<rect x="5" y="5" width="6.5" height="6.5" rx="1.5" fill="currentColor"/><rect x="12.5" y="5" width="6.5" height="6.5" rx="1.5" fill="#2266c3"/>'
                . '<rect x="5" y="12.5" width="6.5" height="6.5" rx="1.5" fill="#2266c3"/><rect x="12.5" y="12.5" width="6.5" height="6.5" rx="1.5" fill="currentColor"/></svg>';
            // at the top right, on the line of the tabs (.qw-top puts it there; first in the page for screen readers)
            $html = '<div class="qw-be"><div class="qw-top"><h1 class="qw-title">' . $icon . $this->e(T::__('Qwissit')) . '</h1><nav class="qw-nav">';
        }
        $tabs = ['results' => T::__('Results'), 'sets' => T::__('Sets')];
        if ($this->isAdmin()) {
            $tabs['connection'] = T::__('Settings');
            $tabs['person'] = T::__('Data of a person');
        }
        foreach ($tabs as $action => $label) {
            $html .= '<a href="' . $this->e($this->url(['action' => $action])) . '"' . ($action === $current ? ' aria-current="page"' : '') . '>' . $this->e($label) . '</a>';
        }
        $html .= Typo3Version::atLeast(14) ? '</nav>' : '</nav></div>';
        if (is_array($notice) && !empty($notice['text'])) {
            $html .= '<div class="alert alert-' . ($notice['type'] === 'error' ? 'danger' : 'success') . '">' . $this->e((string)$notice['text']) . '</div>';
        }
        return BackendPage::response($this->request, 'Qwissit', $html . $body . '</div>', $charts);
    }

    // ----- Results -----------------------------------------------------------------------------------------------

    /** The catch-up when no scheduled task ran for an hour (as WP-Cron): at most once an hour per installation. */
    private function catchUp(): void
    {
        foreach (Installation::connected() as $installation) {
            if ($installation->lastSync() < time() - 3600) {
                Results::sync(new Client($installation));
            }
        }
    }

    /** Elements with results the backend user may see (read access to the page). */
    private function activities(): array
    {
        $rows = Db::rows(Results::TABLE, 'SELECT installation, activity, content_uid, page, MAX(finished_at) AS last FROM ' . Results::TABLE . ' GROUP BY installation, activity, content_uid, page ORDER BY MAX(finished_at) DESC');
        $list = [];
        $user = $GLOBALS['BE_USER'];
        foreach ($rows as $row) {
            $page = (int)$row['page'];
            $record = BackendUtility::getRecord('pages', $page);
            if (!$user->isAdmin() && (!is_array($record) || !$user->doesUserHaveAccess($record, 1))) {
                continue;
            }
            $parsed = Settings::parseActivity((string)$row['activity']);
            $settings = $parsed ? Results::elementSettings($parsed[0], $parsed[1]) : null;
            $name = '';
            if ($settings) {
                $name = $this->elementName($settings);
            }
            $title = is_array($record) ? (string)$record['title'] : '#' . $page;
            $key = $row['installation'] . ':' . $row['activity'];
            $list[$key] = [
                'installation' => (int)$row['installation'],
                'activity' => (string)$row['activity'],
                'label' => $title . ($name !== '' ? ' · ' . $name : '') . ($settings ? '' : ' · ' . T::__('content element removed')),
                'settings' => $settings,
            ];
        }
        return $list;
    }

    private function elementName(array $settings): string
    {
        $installation = null;
        try {
            $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId((int)$settings['page']);
            $installation = Installation::forSite($site->getIdentifier(), SiteBase::of($site));
        } catch (\Throwable $e) {
            return '';
        }
        if (($settings['source'] ?? '') === 'local') {
            $set = \Makewert\Qwissit\Local\Sets::catalogSet((int)$settings['set'], 0);
            $course = $set && $settings['course'] ? Client::findCourse($set, (int)$settings['course']) : null;
            return $course ? (string)$course['name'] : (string)($set['name'] ?? '');
        }
        $kept = $installation->cached('catalog_' . T::lang()) ?? $installation->cached('catalog_en');
        $set = is_array($kept['data'] ?? null) ? Client::findSet($kept['data'], (int)$settings['set']) : null;
        $course = $set && $settings['course'] ? Client::findCourse($set, (int)$settings['course']) : null;
        return $course ? (string)$course['name'] : (string)($set['name'] ?? '');
    }

    /** Per person best result per mode, rounds and last round of an element. */
    private function rows(int $installation, string $activity): array
    {
        $raw = Db::rows(
            Results::TABLE,
            'SELECT learner, MAX(fe_user) AS fe_user, mode, MAX(grade) AS best, COUNT(*) AS rounds, MAX(finished_at) AS last FROM ' . Results::TABLE
            . ' WHERE installation = ? AND activity = ? GROUP BY learner, mode',
            [$installation, $activity]
        );
        $people = [];
        foreach ($raw as $r) {
            $key = (string)$r['learner'];
            if (!isset($people[$key])) {
                $user = (int)$r['fe_user'] > 0 ? BackendUtility::getRecord('fe_users', (int)$r['fe_user'], 'uid,pid,username,name,first_name,last_name') : null;
                $name = $user ? trim((string)($user['name'] ?: trim($user['first_name'] . ' ' . $user['last_name']))) : '';
                // The name only for someone who may read frontend users and their folder; else the row stays a pseudonym.
                $named = $user && $this->mayReadUsers((int)$user['pid']);
                $people[$key] = [
                    'name' => $named ? ($name !== '' ? $name . ' (' . $user['username'] . ')' : (string)$user['username'])
                        : ((int)$r['fe_user'] > 0 ? ($user ? T::__('Logged-in user') . ' · ' . substr($key, 0, 4) : T::__('Deleted user')) : T::__('Guest') . ' · ' . substr($key, 0, 4)),
                    'best' => [],
                    'rounds' => 0,
                    'last' => 0,
                ];
            }
            $people[$key]['best'][(string)$r['mode']] = (int)$r['best'];
            $people[$key]['rounds'] += (int)$r['rounds'];
            $people[$key]['last'] = max($people[$key]['last'], (int)$r['last']);
        }
        uasort($people, static fn($a, $b) => $b['last'] <=> $a['last']);
        return array_values($people);
    }

    /** @var array<int,bool> */
    private array $userFolders = [];

    /** Whether the backend user may read frontend users in this folder (right on the table and on the page). */
    private function mayReadUsers(int $pid): bool
    {
        $user = $GLOBALS['BE_USER'];
        if ($user->isAdmin()) {
            return true;
        }
        if (!isset($this->userFolders[$pid])) {
            $page = BackendUtility::getRecord('pages', $pid);
            $this->userFolders[$pid] = $user->check('tables_select', 'fe_users') && is_array($page) && $user->doesUserHaveAccess($page, 1);
        }
        return $this->userFolders[$pid];
    }

    private function columns(?array $settings, array $rows): array
    {
        $seen = [];
        foreach ($rows as $row) {
            $seen += $row['best'];
        }
        $modes = ['easy', 'medium', 'hard'];
        if (isset($seen['extra'])) {
            $modes[] = 'extra';
        }
        if (!$settings || $settings['exam'] || isset($seen['exam'])) {
            $modes[] = 'exam';
        }
        if (isset($seen['trial'])) {
            $modes[] = 'trial';
        }
        return $modes;
    }

    private function date(int $time): string
    {
        $format = (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] ?? 'd.m.Y');
        return $time > 0 ? date($format, $time) : '–';
    }

    private function resultsPage(): string
    {
        $this->catchUp();
        $list = $this->activities();
        $last = 0;
        foreach (Installation::connected() as $installation) {
            $last = max($last, $installation->lastSync());
        }
        $syncNote = $last > 0 ? '<p class="qw-muted">' . $this->e(T::f('Results of closed tabs were last fetched on %s.', $this->date($last) . ' ' . date('H:i', $last))) . '</p>' : '';
        if (!$list) {
            return '<div class="qw-card"><p>' . $this->e(T::__('No results yet. They appear here when someone finishes a round in a Qwissit content element.')) . '</p>' . $syncNote . '</div>';
        }
        $query = $this->request->getQueryParams();
        // The choice stands in the address (ids only): "all" or the key of an element, and the period.
        $current = (string)($query['activity'] ?? 'all');
        if (!isset($list[$current])) {
            $current = 'all';
        }
        $period = in_array($query['period'] ?? '', Stats::PERIODS, true) ? (string)$query['period'] : 'w';
        $stats = Stats::forElements($list, $current, $period);

        $html = '<div class="qw-results"><div class="qw-card"><form method="get" action="' . $this->e($this->url()) . '" class="qw-choice">';
        foreach ($this->hiddenRouteParams() as $name => $value) {
            $html .= '<input type="hidden" name="' . $this->e($name) . '" value="' . $this->e($value) . '">';
        }
        $html .= '<input type="hidden" name="action" value="results"><input type="hidden" name="period" value="' . $this->e($period) . '">'
            . '<label for="qw-activity">' . $this->e(T::__('Content')) . '</label>'
            . '<select id="qw-activity" name="activity" class="form-select form-control" data-qw-submit>'
            . '<option value="all"' . ($current === 'all' ? ' selected' : '') . '>' . $this->e(T::__('All content elements')) . '</option>';
        foreach ($list as $key => $entry) {
            $html .= '<option value="' . $this->e($key) . '"' . ($key === $current ? ' selected' : '') . '>' . $this->e($entry['label']) . '</option>';
        }
        $html .= '</select><noscript><button class="btn btn-default">' . $this->e(T::__('Show')) . '</button></noscript><span class="qw-space"></span>'
            . '<div class="qw-seg" role="group" aria-label="' . $this->e(T::__('Period')) . '">';
        foreach (['d' => T::__('Day'), 'w' => T::__('Week'), 'm' => T::__('Month'), 'y' => T::__('Year')] as $key => $label) {
            $html .= '<a href="' . $this->e($this->url(['action' => 'results', 'activity' => $current, 'period' => $key])) . '"' . ($key === $period ? ' aria-current="true"' : '') . '>' . $this->e($label) . '</a>';
        }
        $html .= '</div></form><p class="qw-mut">' . $this->e($stats['range']) . '</p></div>' . ResultsCharts::html($stats);

        if ($current === 'all') {
            $html .= '<div class="qw-card"><h2>' . $this->e(T::__('People')) . '</h2><p class="qw-mut">'
                . $this->e(T::__('Choose a content above to see the people with their best results.')) . '</p></div>';
        } else {
            $item = $list[$current];
            $rows = $this->rows($item['installation'], $item['activity']);
            $modes = $this->columns($item['settings'], $rows);
            $pass = $item['settings'] ? (int)$item['settings']['pass'] : 0;
            $html .= '<div class="qw-card"><div class="qw-head"><h2>' . $this->e(T::__('People')) . '</h2><span class="qw-space"></span>'
                . '<a class="btn btn-default" href="' . $this->e($this->url(['action' => 'csv', 'activity' => $current])) . '">' . $this->e(T::__('Download CSV')) . '</a></div>'
                . '<div class="table-fit qw-scroll"><table class="table table-striped table-hover"><thead><tr><th>' . $this->e(T::__('Person')) . '</th>';
            foreach ($modes as $mode) {
                $html .= '<th>' . $this->e(Block::levelName($mode)) . '</th>';
            }
            $html .= '<th>' . $this->e(T::__('Rounds')) . '</th><th>' . $this->e(T::__('Last')) . '</th></tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr><td>' . $this->e($row['name']) . '</td>';
                foreach ($modes as $mode) {
                    $value = $row['best'][$mode] ?? null;
                    if ($value === null) {
                        $html .= '<td>–</td>';
                        continue;
                    }
                    $passed = $mode !== 'trial' && $pass > 0 && $value >= $pass;
                    $html .= '<td><span class="qw-pct' . ($passed ? ' qw-passed' : '') . '">' . $this->e($value . ' %') . '</span></td>';
                }
                $html .= '<td>' . (int)$row['rounds'] . '</td><td>' . $this->e($this->date((int)$row['last'])) . '</td></tr>';
            }
            $html .= '</tbody></table></div><p class="qw-mut">' . $this->e(T::__('Best result per level.') . ($pass > 0 ? ' ' . T::f('Green = passed (from %d %%).', $pass) : '')) . '</p></div>';
        }
        return $html . '<div class="qw-card">' . ResultsCharts::how() . $syncNote . '</div></div>';
    }

    /** In v11 the route goes as a parameter of index.php; a GET form must keep it (and the token). */
    private function hiddenRouteParams(): array
    {
        $query = (string)parse_url($this->url(), PHP_URL_QUERY);
        parse_str($query, $params);
        return array_map('strval', array_filter($params, 'is_scalar'));
    }

    private function csv(): ResponseInterface
    {
        $key = (string)($this->request->getQueryParams()['activity'] ?? '');
        $list = $this->activities();
        if (!isset($list[$key])) {
            return $this->forbidden();
        }
        $item = $list[$key];
        $rows = $this->rows($item['installation'], $item['activity']);
        $modes = $this->columns($item['settings'], $rows);
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        $head = [T::__('Person')];
        foreach ($modes as $mode) {
            $head[] = Block::levelName($mode);
        }
        $head[] = T::__('Rounds');
        $head[] = T::__('Last');
        fputcsv($out, $head, ',', '"', '');
        foreach ($rows as $row) {
            // A name never starts a formula in a spreadsheet.
            $line = [preg_match('/^[=+\-@\t\r]/', $row['name']) ? "'" . $row['name'] : $row['name']];
            foreach ($modes as $mode) {
                $line[] = isset($row['best'][$mode]) ? (string)$row['best'][$mode] : '';
            }
            $line[] = (string)$row['rounds'];
            $line[] = gmdate('Y-m-d H:i:s', (int)$row['last']);
            fputcsv($out, $line, ',', '"', '');
        }
        rewind($out);
        $csv = (string)stream_get_contents($out);
        fclose($out);
        $response = new Response('php://temp', 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="qwissit-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $item['activity']) . '.csv"',
            'Cache-Control' => 'no-store',
        ]);
        $response->getBody()->write($csv);
        return $response;
    }

    // ----- Settings (connection and licences) ---------------------------------------------------------------------

    private function connectionPage(): string
    {
        $sites = $this->sites();
        if (!$sites) {
            return '<div class="qw-card"><p>' . $this->e(T::__('This TYPO3 has no site yet. Create a site in the module Site Management first.')) . '</p></div>';
        }
        $site = $this->site();
        $client = $this->client($site);
        $installation = $client->installation();
        $params = $this->request->getQueryParams();
        $html = '';
        if (count($sites) > 1) {
            $html .= '<div class="qw-card"><p>' . $this->e(T::__('Every site in Site Management is a website of its own: it is connected on its own, with its own licences.')) . '</p><div class="qw-nav">';
            foreach ($sites as $id => $s) {
                $state = Installation::forSite($id, SiteBase::of($s))->isConnected() ? ' ✓' : '';
                $html .= '<a href="' . $this->e($this->url(['action' => 'connection', 'site' => $id])) . '"' . ($id === $site->getIdentifier() ? ' aria-current="page"' : '') . '>'
                    . $this->e($id . ' · ' . SiteBase::of($s) . $state) . '</a>';
            }
            $html .= '</div></div>';
        }
        if (isset($params['bought'])) {
            $this->licenceChanged($client);
            $html .= '<div class="alert alert-info">' . $this->e(T::__('Back from the purchase page. A paid licence shows up below within a minute.')) . '</div>';
        }
        $sid = ['site' => $site->getIdentifier()];
        $data = '<p>' . $this->e(T::__('Only a pseudonym per person, the rounds played and the answers are sent. No names, no e-mail addresses. Player files run through this website: visitors do not connect to qwissit.com.')) . '</p>';
        if ($installation->isConnected() && $installation->setting('show_link') === null) {
            $html .= '<div class="qw-card" id="qwissit-link"><h2>' . $this->e(T::__('Link to Qwissit.com')) . '</h2><p><b>'
                . $this->e(T::__('Should a small link “Qwissit.com” appear at the bottom right below the Qwissit content elements?')) . '</b></p><p>'
                . $this->e(T::__('It applies to all content elements of this site, for free and paid sets. Visitors see where the questions come from; the link opens www.qwissit.com in a new tab. You can change it at any time under Display.')) . '</p>'
                . '<div class="qw-row">' . $this->button('display', T::__('Yes, show the link'), ['site' => $site->getIdentifier(), 'show_link' => '1', 'link_field' => '1', 'keep_background' => '1'])
                . $this->button('display', T::__('No'), ['site' => $site->getIdentifier(), 'show_link' => '0', 'link_field' => '1', 'keep_background' => '1']) . '</div></div>';
        }
        if (!$installation->isConnected()) {
            $keptUntil = $client->keptUntil();
            if ($keptUntil !== '') {
                // disconnected with keep: Qwissit still has the learning state, connecting again carries on
                $html .= '<div class="alert alert-info">' . $this->e(T::f('Disconnected on %1$s. Qwissit keeps the learning progress of this site until %2$s. Connect again within that time and everyone carries on where they were.',
                    $this->date((int)$installation->setting('disconnected_at', 0)), $this->date((int)strtotime($keptUntil)))) . '</div>';
            }
            $html .= $this->orphansCard($site);
            $html .= '<div class="qw-card"><h2>' . $this->e(T::__('Use sets of Qwissit')) . '</h2><p>'
                . $this->e(T::f('Ready-made sets for certifications and exams come from Qwissit. Connecting registers the site %s with Qwissit (address of the site, TYPO3 and extension version) and gives it its own key. Until then this website sends nothing to Qwissit.', SiteBase::of($site))) . '</p>' . $data
                . '<p>' . $this->e(T::__('Terms and privacy:')) . ' <a href="https://www.qwissit.com/en/lms-licence-terms" target="_blank" rel="noopener">' . $this->e(T::__('licence terms')) . '</a> · '
                . '<a href="https://www.qwissit.com/en/privacy" target="_blank" rel="noopener">' . $this->e(T::__('privacy policy')) . '</a></p>'
                . '<p>' . $this->button('connect', T::__('Connect with Qwissit'), $sid, 'btn btn-primary') . '</p></div>';
        } else {
            // The licences first: their answer tells whether Qwissit blocked this installation.
            $licences = $this->licences($client, $site);
            $state = $this->blocked
                ? '<span class="qw-err">' . $this->e(T::__('Blocked by Qwissit')) . '</span> '
                : '<span class="qw-ok">' . $this->e(T::__('Connected')) . '</span> ';
            $html .= '<div class="qw-card"><h2>' . $this->e(T::__('Connection')) . '</h2><p>' . $state
                . ($this->blocked ? '· ' : $this->e(T::f('since %s', $this->date($installation->connectedAt()))) . ' · ') . $this->e(SiteBase::of($site)) . '</p>'
                . ($this->blocked ? '<p>' . $this->e(self::blockedText()) . '</p>' : '')
                . '<p>' . $this->e(T::f('A licence applies to all pages of this site (%s). Every other site in Site Management is a website of its own with its own licences.',
                    self::domains($installation->addresses()))) . '</p>' . $data
                . '<div class="qw-row"><a class="btn btn-default" href="' . $this->e($this->url(['action' => 'connection', 'check' => 1] + $sid)) . '">' . $this->e(T::__('Check connection')) . '</a>'
                . $this->button('disconnect', T::__('Disconnect'), $sid) . '</div>';
            if (isset($params['check'])) {
                $html .= '<ul class="list-unstyled">';
                foreach ($this->check($client, $site) as [$state, $text]) {
                    $mark = ['ok' => ['✓', 'qw-ok'], 'warn' => ['!', 'qw-warn'], 'error' => ['✗', 'qw-err']][$state];
                    $html .= '<li><span class="' . $mark[1] . '">' . $mark[0] . '</span> ' . $this->e($text) . '</li>';
                }
                $html .= '</ul>';
            }
            $html .= '</div>' . ($this->blocked ? '' : $this->addressesCard($installation, $site)) . $licences;
        }
        $html .= $this->displayCard($client, $site);
        if ($installation->isConnected()) {
            $html .= $this->suggestCard($site);
        }
        return $html . $this->privacyCard();
    }

    /** A text for the privacy policy of the website, in the language of the backend user. */
    private function privacyCard(): string
    {
        return '<div class="qw-card" id="qwissit-privacy"><h2>' . $this->e(T::__('Text for your privacy policy')) . '</h2><p>'
            . $this->e(T::__('This website uses Qwissit (makewert, Germany) for learning quizzes. When you play a round, a pseudonym made on this website (no name, no e-mail address), the rounds and your answers are sent to Qwissit to put the questions together and score them. Your browser does not connect to Qwissit: everything runs through this website. Results are stored on this website. Guests get a cookie with a random value so that their progress stays. Legal basis: Art. 6(1)(b) GDPR for logged-in users, Art. 6(1)(f) GDPR for guests.'))
            . '</p></div>';
    }

    private function displayCard(Client $client, Site $site): string
    {
        $installation = $client->installation();
        $kind = (string)$installation->setting('background', 'transparent');
        $color = (string)$installation->setting('background_color', '#f5f0e8');
        $login = (int)$installation->setting('login_page', 0);
        $inner = '<input type="hidden" name="site" value="' . $this->e($site->getIdentifier()) . '">';
        if ($installation->isConnected() && $installation->setting('show_link') !== null) {
            $inner .= '<input type="hidden" name="link_field" value="1"><div class="form-check"><input type="checkbox" class="form-check-input" id="qw-show-link" name="show_link" value="1"'
                . ($installation->setting('show_link') ? ' checked' : '') . '> <label class="form-check-label" for="qw-show-link">' . $this->e(T::__('Show a small link to qwissit.com below the Qwissit content elements')) . '</label></div>';
        }
        $inner .= '<input type="hidden" name="full_field" value="1"><div class="form-check"><input type="checkbox" class="form-check-input" id="qw-show-full" name="show_fullscreen" value="1"'
            . ($installation->setting('show_fullscreen', true) ? ' checked' : '') . '> <label class="form-check-label" for="qw-show-full">' . $this->e(T::__('Show the full-screen button on the Qwissit content elements')) . '</label></div>';
        $display = (string)$installation->setting('display', 'standard');
        $inner .= '<input type="hidden" name="window_field" value="1"><div class="form-check mt-3"><input type="checkbox" class="form-check-input" id="qw-open-window" name="open_window" value="1"'
            . ($installation->setting('open_window', false) ? ' checked' : '') . '> <label class="form-check-label" for="qw-open-window">' . $this->e(T::__('Open in a window of its own')) . '</label></div>'
            . '<p class="qw-muted">' . $this->e(T::__('A round opens over the page and is played there to the end; closing the window leads back to the same place on the page.')) . '</p>';
        $inner .= '<div class="mt-2"><label for="qw-display">' . $this->e(T::__('Display on the page')) . '</label> <select class="form-select" style="max-width:520px" id="qw-display" name="display">';
        foreach (['standard' => T::__('Standard: tabs, levels and mosaic'), 'buttons' => T::__('Buttons: one button per level, the round opens in a window')] as $value => $label) {
            $inner .= '<option value="' . $value . '"' . ($display === $value ? ' selected' : '') . '>' . $this->e($label) . '</option>';
        }
        $inner .= '</select><p class="qw-muted">' . $this->e(T::__('Both apply to all Qwissit content elements of this site; a content element can choose otherwise (tab Display).')) . '</p></div>';
        $inner .= '<fieldset class="mt-3"><legend class="h5">' . $this->e(T::__('Background')) . '</legend>';
        foreach (['transparent' => T::__('Transparent: the background of the page shows through'), 'theme' => T::__('White'), 'custom' => T::__('Colour of your own')] as $value => $label) {
            $inner .= '<div class="form-check"><input class="form-check-input" type="radio" id="qw-bg-' . $value . '" name="background" value="' . $value . '"' . ($kind === $value ? ' checked' : '') . '> '
                . '<label class="form-check-label" for="qw-bg-' . $value . '">' . $this->e($label) . '</label>'
                . ($value === 'custom' ? ' <span class="qw-colour"><input type="color" data-qw-pick value="' . $this->e($color) . '" aria-label="' . $this->e(T::__('Colour of your own')) . '">'
                    . ' <input type="text" class="form-control" data-qw-hex name="background_color" value="' . $this->e($color) . '" maxlength="7" size="8" spellcheck="false" pattern="#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})" aria-label="' . $this->e(T::__('Hex value, e.g. #f5f0e8')) . '" placeholder="#f5f0e8"></span>' : '') . '</div>';
        }
        $inner .= '<p class="qw-muted">' . $this->e(T::__('Background of the content elements, the learning page and the player. The boxes with questions and answers stay lightly tinted, and the text stays dark: choose a light colour.')) . '</p></fieldset>';
        // The colours of the site. A site that never saved them shows what the extension configuration held (where
        // they were before): saving takes these values over, an emptied field means the standard.
        $inner .= '<fieldset class="mt-3"><legend class="h5">' . $this->e(T::__('Colours')) . '</legend><input type="hidden" name="colour_field" value="1">';
        $colours = [
            'accentColor' => [T::__('Accent colour'), T::__('Buttons “Start round” and “New round”, the active tab, the circle of a passed course. Empty = the standard (#e8b04b).'), '#e8b04b'],
            'mainColor' => [T::__('Main colour'), T::__('Circles of the courses. Empty = the colour of each set.'), '#2a3352'],
            'tileColor' => [T::__('Tile colour'), T::__('Tiles of the mosaic and the board of the round, instead of the colour of each set. Empty = the colour of each set.'), '#2a3352'],
        ];
        foreach ($colours as $key => [$label, $help, $standard]) {
            $value = \Makewert\Qwissit\Frontend\Renderer::chosenColor($key, $installation);
            $name = \Makewert\Qwissit\Frontend\Renderer::COLOURS[$key];
            $inner .= '<div class="qw-colour-row"><label for="qw-' . $name . '">' . $this->e($label) . '</label> <span class="qw-colour">'
                . '<input type="color" data-qw-pick value="' . $this->e($value !== '' ? $value : $standard) . '" aria-label="' . $this->e($label) . '">'
                . ' <input type="text" class="form-control" data-qw-hex id="qw-' . $name . '" name="' . $name . '" value="' . $this->e($value) . '" maxlength="7" size="8" spellcheck="false" pattern="#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})" placeholder="' . $this->e(T::__('Standard')) . '"></span>'
                . '<p class="qw-muted">' . $this->e($help) . '</p></div>';
        }
        $inner .= '</fieldset>';
        $inner .= '<div class="mt-3"><label for="qw-login">' . $this->e(T::__('Login page for guests (page uid)')) . '</label> <input type="number" min="0" class="form-control" style="max-width:160px" id="qw-login" name="login_page" value="' . $login . '">'
            . '<p class="qw-muted">' . $this->e(T::__('Shown on content elements only for logged-in users, unless the element names its own login page.')) . '</p></div>';
        return '<div class="qw-card" id="qwissit-display"><h2>' . $this->e(T::__('Display')) . '</h2>'
            . $this->form('display', $inner . '<p><button type="submit" class="btn btn-default">' . $this->e(T::__('Save')) . '</button></p>', '') . '</div>';
    }

    private function suggestCard(Site $site): string
    {
        $inner = '<input type="hidden" name="site" value="' . $this->e($site->getIdentifier()) . '">'
            . '<p><label for="qw-wish"><b>' . $this->e(T::__('Your suggestion')) . '</b></label><textarea id="qw-wish" name="wish" rows="3" class="form-control" required minlength="3" maxlength="1000" placeholder="'
            . $this->e(T::__('e.g. “Biology: genetics” or “Basics of project management”')) . '"></textarea></p>'
            . '<p><label for="qw-email"><b>' . $this->e(T::__('E-mail for an answer (optional)')) . '</b></label><input type="email" id="qw-email" name="email" class="form-control" style="max-width:400px" maxlength="255"></p>'
            . '<p class="qw-muted">' . $this->e(T::__('Your text, the language and – only if you give it – your e-mail address go to Qwissit (qwissit.com). We use the address only for questions and to let you know when the set is ready.')) . '</p>'
            . '<p><button type="submit" class="btn btn-default">' . $this->e(T::__('Send suggestion')) . '</button></p>';
        return '<div class="qw-card" id="qwissit-suggest"><h2>' . $this->e(T::__('Your set is not there?')) . '</h2><p>'
            . $this->e(T::__('Suggest a set to us – for an exam, a subject or a curriculum. We usually create new sets within 3 working days; then you find it here in the choice.')) . '</p>'
            . $this->form('suggest', $inner, '') . '</div>';
    }

    /** The set of a link "Get a licence" from a note on a page, with the button to the purchase page. */
    private function buyCard(): string
    {
        $site = $this->site();
        $setId = max(0, (int)($this->request->getQueryParams()['set'] ?? 0));
        if ($site === null || $setId === 0 || !$this->client($site)->installation()->isConnected()) {
            return '';
        }
        try {
            $set = Client::findSet($this->client($site)->catalog(T::lang()), $setId);
        } catch (ApiError $e) {
            $set = null;
        }
        if (!$set) {
            return '';
        }
        return '<div class="qw-card" id="qwissit-buy"><h2>' . $this->e(T::__('Get a licence')) . '</h2><p><b>' . $this->e((string)$set['name']) . '</b></p><p>'
            . $this->e(T::__('The purchase page of Qwissit opens in this window. Afterwards it leads back here.')) . '</p><p>'
            . $this->button('checkout', T::__('Get a licence'), ['set' => $setId, 'kind' => 'new', 'site' => $site->getIdentifier()], 'btn btn-primary') . '</p></div>';
    }

    private function statusText(string $status): string
    {
        $texts = ['active' => T::__('active'), 'expired' => T::__('expired'), 'ended' => T::__('ended')];
        return $texts[$status] ?? $status;
    }

    /** Sets used in Qwissit elements of the pages of a site. */
    private function usedSets(Site $site): array
    {
        return \Makewert\Qwissit\Content\Usage::setIds(\Makewert\Qwissit\Content\Usage::all(), 'qwissit', $site->getIdentifier());
    }

    private function licences(Client $client, Site $site): string
    {
        $lang = T::lang();
        $sid = ['site' => $site->getIdentifier()];
        $html = '<div class="qw-card" id="qwissit-licences"><h2>' . $this->e(T::__('Licences')) . '</h2>';
        try {
            $licences = $client->request('GET', '/lms/v1/licenses?lang=' . rawurlencode($lang))['licenses'] ?? [];
            $catalog = $client->catalog($lang);
        } catch (ApiError $e) {
            $this->blocked = $e->codeName === 'site_blocked';
            return $html . '<p>' . $this->e($this->blocked ? self::blockedText() : T::__('Qwissit cannot be reached at the moment.')) . '</p></div>';
        }
        $used = [];
        foreach ($this->usedSets($site) as $setId) {
            $set = Client::findSet($catalog, $setId);
            if ($set && empty($set['usable'])) {
                $used[$setId] = $set;
            }
        }
        $current = [];
        foreach ($licences as $l) {
            if (($l['status'] ?? 'active') !== 'ended') {
                $current[(int)$l['set']] = true;
            }
        }
        $rows = '';
        foreach ($licences as $l) {
            $actions = '';
            $status = (string)($l['status'] ?? 'active');
            if ($status === 'ended') {
                if (isset($current[(int)$l['set']])) {
                    continue;
                }
                $current[(int)$l['set']] = true;
                $actions .= $this->button('checkout', T::__('Get a licence'), ['set' => $l['set'], 'kind' => 'new'] + $sid, 'btn btn-primary');
            }
            if (!empty($l['can_renew'])) {
                $actions .= $this->button('checkout', T::__('Renew'), ['set' => $l['set'], 'kind' => 'renew'] + $sid);
            }
            unset($used[(int)$l['set']]);
            $months = (int)($l['months'] ?? 0);
            $term = $months > 0 ? T::n('%d month', '%d months', $months) : '–';
            $until = !empty($l['valid_until']) ? $this->date((int)strtotime((string)$l['valid_until'])) : '–';
            $rows .= '<tr><td>' . $this->e((string)$l['set_name']) . '</td><td>' . $this->e($term) . '</td><td>' . $this->e($until) . '</td><td>' . $this->e($this->statusText($status)) . '</td><td>' . $actions . '</td></tr>';
        }
        foreach ($used as $set) {
            $rows .= '<tr><td>' . $this->e((string)$set['name']) . '</td><td colspan="3">' . $this->e(!empty($set['trial']) ? T::__('Trial – no licence') : T::__('No licence')) . '</td><td>'
                . $this->button('checkout', T::__('Get a licence'), ['set' => $set['id'], 'kind' => 'new'] + $sid, 'btn btn-primary') . '</td></tr>';
        }
        if ($rows === '') {
            $html .= '<p>' . $this->e(T::__('No licences yet. Free sets need none; paid sets run as a trial until a licence is there.')) . '</p>';
        } else {
            $html .= '<div class="table-fit"><table class="table table-striped"><thead><tr><th>' . $this->e(T::__('Set')) . '</th><th>' . $this->e(T::__('Term')) . '</th><th>'
                . $this->e(T::__('Valid until')) . '</th><th>' . $this->e(T::__('Status')) . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
                . '<p class="qw-muted">' . $this->e(T::__('A licence is for everyone on this website, with no limit on the number of people. It ends by itself; from 30 days before the end (7 days for a licence of one month) it can be renewed here.')) . '</p>';
        }
        $key = '<input type="hidden" name="site" value="' . $this->e($site->getIdentifier()) . '"><div class="qw-row"><label for="qwissit-key-field">' . $this->e(T::__('Licence key')) . '</label>'
            . '<input type="text" id="qwissit-key-field" name="key" class="form-control" style="max-width:360px" autocomplete="off" required>'
            . '<button type="submit" class="btn btn-default">' . $this->e(T::__('Redeem')) . '</button></div>';
        return $html . '<div id="qwissit-key">' . $this->form('redeem', $key, '') . '</div></div>';
    }

    /** Self-check: reachability, signature, proxy (as a browser sees it), scheduled task. */
    private function check(Client $client, Site $site): array
    {
        $rows = [];
        $start = microtime(true);
        try {
            $status = $client->request('GET', '/lms/v1/status', null, true, Client::ROUND_TIMEOUT);
            $rows[] = ['ok', T::f('Qwissit reachable (%d ms)', (int)round((microtime(true) - $start) * 1000))];
            $rows[] = ['ok', T::__('Signature correct')];
            if (($status['status'] ?? 'active') !== 'active') {
                $rows[] = ['warn', T::f('Qwissit names this installation as "%s".', (string)$status['status'])];
            }
        } catch (ApiError $e) {
            $rows[] = $e->codeName === 'unreachable'
                ? ['error', T::__('Qwissit cannot be reached from this server.') . ' ' . $e->getMessage()]
                : ($e->codeName === 'site_blocked'
                    ? ['error', self::blockedText()]
                    : ['error', T::__('Qwissit refuses the signature of this site. Connect again.') . ' (' . $e->codeName . ')']);
        }
        $base = rtrim(SiteBase::ofDefaultLanguage($site), '/');
        $code = 0;
        $type = '';
        try {
            $probe = GeneralUtility::makeInstance(RequestFactory::class)->request($base . '/_qwissit/p/widget/v1/qwissit-widget.js', 'GET', ['timeout' => 20, 'http_errors' => false, 'verify' => false]);
            $code = $probe->getStatusCode();
            $type = $probe->getHeaderLine('Content-Type');
        } catch (\Throwable $e) {
            $code = 0;
        }
        $rows[] = $code === 200 && str_contains($type, 'javascript')
            ? ['ok', T::__('Proxy delivers player, fonts and pictures')]
            : ['error', T::f('The proxy of this site does not answer as expected (HTTP %d). Check that requests to unknown paths reach TYPO3 (index.php).', $code)];
        $last = $client->installation()->lastSync();
        $rows[] = $last === 0
            ? ['warn', T::__('The command qwissit:sync-results has not run yet. Plan it hourly in the Scheduler (task "Execute console commands").')]
            : ($last < time() - 2 * 3600
                ? ['warn', T::f('The command qwissit:sync-results last ran on %s. Plan it hourly in the Scheduler.', $this->date($last) . ' ' . date('H:i', $last))]
                : ['ok', T::f('Results of closed tabs were last fetched on %s.', $this->date($last) . ' ' . date('H:i', $last))]);
        return $rows;
    }

    /** Text for an installation Qwissit blocked (it is unblocked there, not by connecting again). */
    public static function blockedText(): string
    {
        return T::__('Qwissit has blocked the connection of this site: rounds cannot start, results already saved stay on this website. Questions to contact@qwissit.com.');
    }

    private function connect(): ResponseInterface
    {
        $site = $this->site();
        if ($site === null) {
            return $this->back('connection', 'error', T::__('Not found.'));
        }
        try {
            $addresses = SiteBase::addresses($site);
            $moved = $this->client($site)->register($addresses['url'], $addresses['urls']);
        } catch (ApiError $e) {
            return $this->back('connection', 'error', T::f('Connecting failed: %s', $e->getMessage()), ['site' => $site->getIdentifier()]);
        }
        return $this->back('connection', 'success', T::__('This site is connected with Qwissit.')
            . ($moved > 0 ? ' ' . T::n('%d running licence of this site is back.', '%d running licences of this site are back.', $moved) : ''), ['site' => $site->getIdentifier()]);
    }

    /**
     * Disconnect, after a dialog with two ways: keep (main button) – Qwissit keeps rounds and progress of all learners
     * of this site for 30 days, connecting again within that time carries on – or delete now (red). Results saved
     * here stay, running licences come back when the site connects again (transfer code).
     */
    private function disconnect(): ResponseInterface
    {
        $site = $this->site();
        if ($site === null) {
            return $this->back('connection', 'error', T::__('Not found.'));
        }
        $sid = ['site' => $site->getIdentifier()];
        $client = $this->client($site);
        $body = (array)$this->request->getParsedBody();
        if (empty($body['confirm'])) {
            $running = 0;
            try {
                foreach ($client->request('GET', '/lms/v1/licenses?lang=' . rawurlencode(T::lang()))['licenses'] ?? [] as $licence) {
                    $running += ($licence['status'] ?? '') === 'active' ? 1 : 0;
                }
            } catch (ApiError $e) {
                // the dialog says it without a number
            }
            $text = '<p>' . $this->e(T::__('Qwissit keeps the rounds and progress of all learners of this site for 30 days and deletes them then. If this site connects again within that time, everyone carries on where they were. Results saved on this website stay.')) . '</p><p>'
                . $this->e($running > 0
                    ? T::n('%d licence of this site is running. It is kept: when this site connects again, it comes back.', '%d licences of this site are running. They are kept: when this site connects again, they come back.', $running)
                    : T::__('Licences of this site are kept: when this site connects again, running ones come back.')) . '</p><p>'
                . $this->e(T::__('“Disconnect and delete now” deletes rounds and progress at Qwissit at once. This cannot be undone.')) . '</p>';
            return $this->page('connection', $this->dialog(T::__('Disconnect from Qwissit?'), $text,
                $this->button('disconnect', T::__('Disconnect (keep data for 30 days)'), $sid + ['confirm' => 1, 'keep' => 1], 'btn btn-primary')
                . $this->button('disconnect', T::__('Disconnect and delete now'), $sid + ['confirm' => 1, 'keep' => 0], 'btn btn-danger'), $sid) . $this->connectionPage());
        }
        try {
            $done = $client->disconnect(!empty($body['keep']));
        } catch (ApiError $e) {
            $text = $e->codeName === 'site_blocked' ? self::blockedText() : T::f('Qwissit could not be reached, so the site stays connected: %s', $e->getMessage());
            return $this->back('connection', 'error', $text, $sid);
        }
        if ($done['delete_after'] !== '') {
            // the date stands in the notice of the connection page right below
            return $this->back('connection', 'success', T::__('The connection was removed. Results on this site stay.'), $sid);
        }
        return $this->back('connection', 'success', T::__('The connection was removed. Qwissit deleted the data of the learners of this site. Results on this site stay.')
            . ' ' . T::n('%d round was deleted.', '%d rounds were deleted.', $done['attempts']), $sid);
    }

    /** Domains of an address list for texts: "example.com, example.de" (the main one with its path) */
    private static function domains(array $addresses): string
    {
        $bare = static fn(string $url): string => (string)preg_replace('#^https?://#i', '', rtrim($url, '/'));
        return implode(', ', array_map($bare, array_merge([(string)$addresses['url']], (array)$addresses['urls'])));
    }

    /**
     * The addresses of the site differ from those reported to Qwissit (new language domain, domain move, or this is
     * a copy of the website): show both and offer to report them again – only after a dialog, never by itself.
     */
    private function addressesCard(Installation $installation, Site $site): string
    {
        $now = SiteBase::addresses($site);
        $reported = $installation->addresses();
        if (SiteBase::sameAddresses($now, $reported)) {
            return '';
        }
        return '<div class="qw-card qw-note" id="qwissit-addresses"><h2>' . $this->e(T::__('Addresses of this site changed')) . '</h2>'
            . '<p>' . $this->e(T::__('The players of Qwissit run only under the addresses this site reported to Qwissit. The site has other addresses now.')) . '</p>'
            . '<ul class="list-unstyled"><li>' . $this->e(T::f('Reported to Qwissit: %s', self::domains($reported))) . '</li>'
            . '<li>' . $this->e(T::f('Addresses of the site now: %s', self::domains($now))) . '</li></ul>'
            . '<p>' . $this->e(T::__('Is this a copy of the website (staging, test)? Then leave it as it is: a copy is an installation of its own.')) . '</p>'
            . '<p>' . $this->button('addresses', T::__('Update addresses at Qwissit'), ['site' => $site->getIdentifier()]) . '</p></div>';
    }

    /** "Update addresses at Qwissit": a dialog first (Cancel has the focus), then the complete list goes to Qwissit. */
    private function addresses(): ResponseInterface
    {
        $site = $this->site();
        if ($site === null) {
            return $this->back('connection', 'error', T::__('Not found.'));
        }
        $sid = ['site' => $site->getIdentifier()];
        $client = $this->client($site);
        if (!$client->installation()->isConnected()) {
            return $this->back('connection', 'error', T::__('Not found.'), $sid);
        }
        $now = SiteBase::addresses($site);
        $reported = $client->installation()->addresses();
        if (empty(((array)$this->request->getParsedBody())['confirm'])) {
            $text = '<p>' . $this->e(T::f('Qwissit then knows this site under: %s. Licences, rounds and progress stay with the connection.', self::domains($now))) . '</p>';
            if (strtolower(rtrim($now['url'], '/')) !== strtolower(rtrim($reported['url'], '/'))) {
                $text .= '<p><b>' . $this->e(T::f('The website under %1$s plays no rounds any more afterwards; %2$s becomes the main address.', self::domains(['url' => $reported['url'], 'urls' => []]), self::domains(['url' => $now['url'], 'urls' => []]))) . '</b></p>';
            }
            $text .= '<p>' . $this->e(T::__('Only confirm on the website itself, not on a copy of it (staging, test).')) . '</p>';
            return $this->page('connection', $this->dialog(T::__('Update addresses at Qwissit?'), $text,
                $this->button('addresses', T::__('Update addresses'), $sid + ['confirm' => 1], 'btn btn-primary'), $sid) . $this->connectionPage());
        }
        try {
            $client->updateAddresses($now['url'], $now['urls']);
        } catch (ApiError $e) {
            return $this->back('connection', 'error', $e->codeName === 'site_blocked' ? self::blockedText() : T::f('Qwissit could not be reached, nothing changed: %s', $e->getMessage()), $sid);
        }
        return $this->back('connection', 'success', T::f('Qwissit knows this site under %s now.', self::domains($now)), $sid);
    }

    /**
     * Connections whose site is gone and whose address is that of this site (a renamed site identifier). With exactly
     * one, Installation::forSite took it over already; with several the admin chooses one here.
     */
    private function orphansCard(Site $site): string
    {
        $orphans = Installation::orphans(SiteBase::of($site));
        if (!$orphans) {
            return '';
        }
        $rows = '';
        foreach ($orphans as $orphan) {
            $licences = 0;
            try {
                foreach ((new Client($orphan))->request('GET', '/lms/v1/licenses?lang=' . rawurlencode(T::lang()))['licenses'] ?? [] as $licence) {
                    $licences += ($licence['status'] ?? 'active') === 'active' ? 1 : 0;
                }
            } catch (ApiError $e) {
                // shown without a number of licences
            }
            $rows .= '<li>' . $this->e(T::f('Site “%1$s”, connected since %2$s', $orphan->siteIdentifier(), $this->date($orphan->connectedAt()))
                . ' · ' . T::n('%d running licence', '%d running licences', $licences)) . ' '
                . $this->button('adopt', T::__('Take over this connection'), ['site' => $site->getIdentifier(), 'orphan' => $orphan->uid()]) . '</li>';
        }
        return '<div class="qw-card qw-note" id="qwissit-orphans"><h2>' . $this->e(T::__('Earlier connections of this address')) . '</h2>'
            . '<p>' . $this->e(T::__('These connections belong to sites that no longer exist in Site Management, for example after renaming the identifier of the site. Take over the one that belonged to this site: its licences, rounds and progress stay.')) . '</p>'
            . '<ul class="list-unstyled qw-orphans">' . $rows . '</ul></div>';
    }

    /** Take over an orphaned connection for this site, after a dialog. */
    private function adopt(): ResponseInterface
    {
        $site = $this->site();
        if ($site === null) {
            return $this->back('connection', 'error', T::__('Not found.'));
        }
        $sid = ['site' => $site->getIdentifier()];
        $body = (array)$this->request->getParsedBody();
        $uid = (int)($body['orphan'] ?? 0);
        $orphan = null;
        foreach (Installation::orphans(SiteBase::of($site)) as $candidate) {
            $orphan = $candidate->uid() === $uid ? $candidate : $orphan;
        }
        $installation = $this->client($site)->installation();
        if ($orphan === null || $installation->isConnected()) {
            return $this->back('connection', 'error', T::__('Not found.'), $sid);
        }
        if (empty($body['confirm'])) {
            $text = '<p>' . $this->e(T::f('This site takes over the connection of the former site “%1$s” (connected since %2$s) with its licences, rounds and progress.', $orphan->siteIdentifier(), $this->date($orphan->connectedAt()))) . '</p>';
            return $this->page('connection', $this->dialog(T::__('Take over this connection?'), $text,
                $this->button('adopt', T::__('Take over'), $sid + ['orphan' => $uid, 'confirm' => 1], 'btn btn-primary'), $sid) . $this->connectionPage());
        }
        $installation->adopt($orphan);
        return $this->back('connection', 'success', T::__('This site uses the connection it had before.'), $sid);
    }

    /** A dialog over the page: title, text, the button that does it, and Cancel (back to the page, nothing changes). */
    private function dialog(string $title, string $html, string $button, array $sid, string $area = 'connection'): string
    {
        // open in the page; backend.js makes it modal (top layer: above the module, whose body contains its own layout)
        return '<dialog class="qw-dialog" open aria-labelledby="qwissit-dialog-title"><div class="qw-card">'
            . '<h2 id="qwissit-dialog-title">' . $this->e($title) . '</h2>' . $html
            . '<div class="qw-row">' . $button . '<a class="btn btn-default" autofocus href="' . $this->e($this->url(['action' => $area] + $sid)) . '">' . $this->e(T::__('Cancel')) . '</a></div>'
            . '</div></dialog>';
    }

    private function display(): ResponseInterface
    {
        $site = $this->site();
        if ($site === null) {
            return $this->back('connection', 'error', T::__('Not found.'));
        }
        $post = (array)$this->request->getParsedBody();
        $installation = $this->client($site)->installation();
        $values = [];
        if (!empty($post['link_field'])) {
            $values['show_link'] = !empty($post['show_link']);
        }
        if (!empty($post['full_field'])) {
            $values['show_fullscreen'] = !empty($post['show_fullscreen']);
        }
        if (!empty($post['window_field'])) {
            $values['open_window'] = !empty($post['open_window']);
            $display = (string)($post['display'] ?? 'standard');
            $values['display'] = in_array($display, \Makewert\Qwissit\Content\Settings::DISPLAYS, true) ? $display : 'standard';
        }
        if (empty($post['keep_background'])) {
            $kind = (string)($post['background'] ?? 'transparent');
            $values['background'] = in_array($kind, ['transparent', 'theme', 'custom'], true) ? $kind : 'transparent';
            $color = self::hex((string)($post['background_color'] ?? ''));
            if ($color !== '') {
                $values['background_color'] = $color;
            }
            $values['login_page'] = max(0, (int)($post['login_page'] ?? 0));
        }
        if (!empty($post['colour_field'])) {
            // '' = none chosen (the standard); from now on the site's setting counts, not the extension configuration
            foreach (\Makewert\Qwissit\Frontend\Renderer::COLOURS as $name) {
                $values[$name] = self::hex((string)($post[$name] ?? ''));
            }
        }
        $installation->setSettings($values);
        PageCache::flushElementPages();
        return $this->back('connection', 'success', T::__('Saved.'), ['site' => $site->getIdentifier()]);
    }

    /** A colour typed as hex value (#aabbcc, aabbcc, #abc), as #aabbcc; '' if it is none. */
    public static function hex(string $value): string
    {
        $value = strtolower(ltrim(trim($value), '#'));
        if (preg_match('/^[0-9a-f]{3}$/D', $value)) {
            $value = $value[0] . $value[0] . $value[1] . $value[1] . $value[2] . $value[2];
        }
        return preg_match('/^[0-9a-f]{6}$/D', $value) ? '#' . $value : '';
    }

    private function suggest(): ResponseInterface
    {
        $site = $this->site();
        $post = (array)$this->request->getParsedBody();
        $error = $site ? $this->client($site)->suggest((string)($post['wish'] ?? ''), (string)($post['email'] ?? ''), T::lang()) : T::__('Not found.');
        if ($error !== '') {
            return $this->back('connection', 'error', $error, ['site' => $site ? $site->getIdentifier() : '']);
        }
        return $this->back('connection', 'success', T::__('Thank you! Your suggestion has reached Qwissit. It should be available to choose within 3 working days.'), ['site' => $site->getIdentifier()]);
    }

    private function redeem(): ResponseInterface
    {
        $site = $this->site();
        if ($site === null) {
            return $this->back('connection', 'error', T::__('Not found.'));
        }
        $client = $this->client($site);
        $sid = ['site' => $site->getIdentifier()];
        $post = (array)$this->request->getParsedBody();
        $key = trim((string)($post['key'] ?? ''));
        try {
            if (empty($post['confirm'])) {
                // First ask what the key would do: a key for a set with a running licence extends it, after a dialog.
                $answer = $client->request('POST', '/lms/v1/license/redeem', ['key' => $key, 'check' => true]);
                $check = is_array($answer['check'] ?? null) ? $answer['check'] : null;
                if ($check !== null && !empty($check['extends'])) {
                    return $this->page('connection', $this->extendDialog($client, $check, $key, $sid) . $this->connectionPage());
                }
                if ($check === null) {
                    // Qwissit from before the check redeemed it straight away
                    $this->licenceChanged($client);
                    return $this->back('connection', 'success', T::__('The licence is active.'), $sid);
                }
            }
            $client->request('POST', '/lms/v1/license/redeem', ['key' => $key]);
        } catch (ApiError $e) {
            $text = $e->codeName === 'key_moodle_only' ? T::__('This key is valid for Moodle only.')
                : ($e->codeName === 'key_redeemed' ? T::__('This key is redeemed on this site already.') : T::f('The key could not be redeemed: %s', $e->getMessage()));
            return $this->back('connection', 'error', $text, $sid);
        }
        $this->licenceChanged($client);
        return $this->back('connection', 'success', T::__('The licence is active.'), ['site' => $site->getIdentifier()]);
    }

    private function extendDialog(Client $client, array $check, string $key, array $sid): string
    {
        try {
            $set = Client::findSet($client->catalog(T::lang()), (int)$check['set']);
        } catch (ApiError $e) {
            $set = null;
        }
        $months = (int)($check['months'] ?? 0);
        $text = '<p>' . $this->e(T::f(
            'This key is for %1$s, %2$s. The licence for this set runs until %3$s. Redeemed, the key extends it until %4$s; one licence stays.',
            $set ? (string)$set['name'] : '#' . (int)$check['set'],
            $months > 0 ? T::n('%d month', '%d months', $months) : '–',
            $this->date((int)strtotime((string)$check['current_until'])),
            $this->date((int)strtotime((string)$check['until']))
        )) . '</p>';
        return $this->dialog(T::__('Extend the licence?'), $text,
            $this->button('redeem', T::__('Redeem and extend'), $sid + ['key' => $key, 'confirm' => 1], 'btn btn-primary'), $sid);
    }

    /**
     * Purchase or renewal: to the purchase page of Qwissit, back to the module afterwards. A form of the module
     * (POST with token) or the link "Get a licence" of a note on the page (GET, administrators only).
     */
    private function checkout(bool $admin): ResponseInterface
    {
        if (!$admin) {
            return $this->forbidden();
        }
        $site = $this->site();
        if ($site === null) {
            return $this->back('connection', 'error', T::__('Not found.'));
        }
        $client = $this->client($site);
        $input = $this->request->getMethod() === 'POST' ? (array)$this->request->getParsedBody() : $this->request->getQueryParams();
        $set = max(0, (int)($input['set'] ?? 0));
        $kind = in_array($input['kind'] ?? 'new', ['new', 'renew'], true) ? (string)($input['kind'] ?? 'new') : 'new';
        try {
            $link = $client->request('POST', '/lms/v1/license/checkout', [
                'set' => $set,
                'kind' => $kind,
                // Back into the backend with the module in its frame (the purchase page is in the whole window).
                // without token: the backend may have a new session when the buyer comes back from PayPal
                'return_url' => Links::fromFrontend(['action' => 'connection', 'site' => $site->getIdentifier(), 'bought' => $set], true),
                'lang' => T::lang(),
            ]);
        } catch (ApiError $e) {
            return $this->back('connection', 'error', T::f('The purchase page could not be opened: %s', $e->getMessage()), ['site' => $site->getIdentifier()]);
        }
        if (($link['status'] ?? '') === 'licensed' || empty($link['url'])) {
            $this->licenceChanged($client);
            return $this->back('connection', 'success', T::__('This set has a licence already.'), ['site' => $site->getIdentifier()]);
        }
        // The purchase page lies at Qwissit: only an address of the configured server.
        $url = (string)$link['url'];
        if (parse_url($url, PHP_URL_HOST) !== parse_url(Client::server(), PHP_URL_HOST)) {
            return $this->back('connection', 'error', T::f('The purchase page could not be opened: %s', 'host'), ['site' => $site->getIdentifier()]);
        }
        return new RedirectResponse($url);
    }

    /** A licence came or changed: fresh catalogue and the pages with Qwissit elements out of the page cache. */
    private function licenceChanged(Client $client): void
    {
        $client->installation()->forget();
        PageCache::flushElementPages();
    }

    // ----- Data of a person ----------------------------------------------------------------------------------------

    /** Rows of the list of people shown at first; the others come with "Show more" or with the search. */
    private const PEOPLE_FIRST = 50;

    /**
     * The frontend user of the request. Only the uid ever stands in an address: a name or an e-mail address is
     * content and stays out of addresses, logs and the browser history (the list is searched in the browser).
     */
    private function personUser(): ?array
    {
        $input = $this->request->getMethod() === 'POST' ? (array)$this->request->getParsedBody() : $this->request->getQueryParams();
        $who = trim((string)($input['who'] ?? ''));
        if ($who === '' || !ctype_digit($who)) {
            return null;
        }
        return Db::row('fe_users', 'SELECT uid, username, name, first_name, last_name, email FROM fe_users WHERE uid = ? AND deleted = 0', [(int)$who]);
    }

    private static function personName(array $user): string
    {
        return trim((string)($user['name'] ?: trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))));
    }

    /**
     * The frontend users something is saved of, on all sites of this TYPO3: results, or rounds in own sets. Newest
     * result first.
     *
     * @return list<array{uid:int,username:string,name:string,email:string,results:int,last:int}>
     */
    private function people(): array
    {
        $found = [];
        foreach (Db::rows(Results::TABLE, 'SELECT fe_user, COUNT(*) AS results, MAX(finished_at) AS last FROM ' . Results::TABLE . ' WHERE fe_user > 0 GROUP BY fe_user') as $row) {
            $found[(int)$row['fe_user']] = ['results' => (int)$row['results'], 'last' => (int)$row['last']];
        }
        $rounds = \Makewert\Qwissit\Local\Engine::TABLE;
        foreach (Db::rows($rounds, 'SELECT DISTINCT fe_user FROM ' . $rounds . ' WHERE fe_user > 0') as $row) {
            $found += [(int)$row['fe_user'] => ['results' => 0, 'last' => 0]];
        }
        $people = [];
        foreach (array_chunk(array_keys($found), 500) as $uids) {
            $sql = 'SELECT uid, username, name, first_name, last_name, email FROM fe_users WHERE deleted = 0 AND uid IN (' . implode(',', array_map('intval', $uids)) . ')';
            foreach (Db::rows('fe_users', $sql) as $user) {
                $people[] = ['uid' => (int)$user['uid'], 'username' => (string)$user['username'], 'name' => self::personName($user), 'email' => (string)$user['email']]
                    + $found[(int)$user['uid']];
            }
        }
        usort($people, static fn(array $a, array $b): int => [$b['last'], $a['username']] <=> [$a['last'], $b['username']]);
        return $people;
    }

    /** Results of a frontend user on all sites of this TYPO3. */
    private function personResults(int $userId): array
    {
        $out = [];
        foreach (Installation::all() as $installation) {
            $learner = (new Client($installation))->learnerUser($userId);
            foreach (Db::rows(Results::TABLE, 'SELECT * FROM ' . Results::TABLE . ' WHERE installation = ? AND learner = ? ORDER BY finished_at', [$installation->uid(), $learner]) as $row) {
                $out[] = [
                    'site' => $installation->siteIdentifier(),
                    'activity' => $row['activity'],
                    'page' => (int)$row['page'],
                    'mode' => $row['mode'],
                    'grade' => (int)$row['grade'],
                    'correct' => (int)$row['correct'],
                    'total' => (int)$row['total'],
                    'finished_at' => gmdate('c', (int)$row['finished_at']),
                ];
            }
        }
        return $out;
    }

    private function personPage(): string
    {
        $who = trim((string)($this->request->getQueryParams()['who'] ?? ''));
        $user = $this->personUser();
        if ($user !== null) {
            return $this->personCard($user);
        }
        $html = '';
        if ($who !== '') {
            $html .= '<div class="alert alert-danger">' . $this->e(T::__('No frontend user found.')) . '</div>';
        }
        return $html . $this->peopleCard();
    }

    /** The list: everyone something is saved of, with a search in the browser; below it the way to anyone else. */
    private function peopleCard(): string
    {
        $people = $this->people();
        $all = !empty($this->request->getQueryParams()['more']);
        $html = '<div class="qw-card" data-qw-search-card><h2>' . $this->e(T::__('Data of a person')) . ' <span class="qw-count">(' . count($people) . ')</span></h2>'
            . '<div class="qw-tools"><span class="qw-muted">' . $this->e(T::__('The frontend users with results on the sites of this TYPO3. Choose a person to see, export or delete what is saved – here and at Qwissit. When a frontend user is deleted, this happens by itself.')) . '</span>'
            // shown by backend.js; without a script the list is complete with "Show more"
            . '<input type="search" class="form-control" data-qw-search hidden placeholder="' . $this->e(T::__('Search people')) . '" aria-label="' . $this->e(T::__('Search people')) . '"></div>'
            . '<div class="table-fit qw-scroll"><table class="table table-striped table-hover qw-people"><thead><tr><th>' . $this->e(T::__('User name')) . '</th><th>' . $this->e(T::__('Name')) . '</th><th>'
            . $this->e(T::__('E-mail')) . '</th><th class="qw-num">' . $this->e(T::__('Results')) . '</th><th>' . $this->e(T::__('Last')) . '</th></tr></thead><tbody>';
        foreach ($people as $i => $person) {
            $extra = !$all && $i >= self::PEOPLE_FIRST;
            $html .= '<tr data-qw-name="' . $this->e(mb_strtolower($person['username'] . ' ' . $person['name'] . ' ' . $person['email'])) . '"' . ($extra ? ' data-qw-extra hidden' : '') . '>'
                . '<td><a class="qw-link" href="' . $this->e($this->url(['action' => 'person', 'who' => $person['uid']])) . '"><b>' . $this->e($person['username']) . '</b></a></td>'
                . '<td>' . $this->e($person['name']) . '</td><td>' . $this->e($person['email']) . '</td>'
                . '<td class="qw-num">' . $person['results'] . '</td><td>' . $this->e($this->date($person['last'])) . '</td></tr>';
        }
        $html .= '<tr data-qw-nomatch' . ($people ? ' hidden' : '') . '><td colspan="5">' . $this->e($people ? T::__('No person matches the search.') : T::__('No results of a logged-in person yet.')) . '</td></tr>'
            . '</tbody></table></div>';
        if (!$all && count($people) > self::PEOPLE_FIRST) {
            $html .= '<p class="qw-more"><a class="btn btn-default" data-qw-more href="' . $this->e($this->url(['action' => 'person', 'more' => 1])) . '">' . $this->e(T::__('Show more'))
                . ' <span class="qw-muted">(' . (count($people) - self::PEOPLE_FIRST) . ')</span></a></p>';
        }
        // Someone who started a round and never finished one has no result here, but a round at Qwissit.
        $html .= '</div><div class="qw-card"><h2>' . $this->e(T::__('Someone is not in the list?')) . '</h2><p class="qw-muted">'
            . $this->e(T::__('A frontend user who started a round but finished none has no result here, yet rounds at Qwissit. Open the person with the uid of the frontend user (list module). Guests cannot be found: they are known only by a random value in a cookie of their browser.'))
            . '</p><form method="get" action="' . $this->e($this->url()) . '" class="qw-row">';
        foreach ($this->hiddenRouteParams() as $name => $value) {
            $html .= '<input type="hidden" name="' . $this->e($name) . '" value="' . $this->e($value) . '">';
        }
        return $html . '<input type="hidden" name="action" value="person"><label for="qw-who">' . $this->e(T::__('uid of the frontend user')) . '</label>'
            . '<input type="number" min="1" step="1" inputmode="numeric" id="qw-who" name="who" class="form-control" style="max-width:140px" required>'
            . '<button class="btn btn-default">' . $this->e(T::__('Show')) . '</button></form></div>';
    }

    /** One person: who it is, the results, export and delete (after a dialog). */
    private function personCard(array $user, string $dialog = ''): string
    {
        $results = $this->personResults((int)$user['uid']);
        $name = self::personName($user);
        $who = ['who' => (string)$user['uid']];
        $html = $dialog . '<p><a class="qw-link" href="' . $this->e($this->url(['action' => 'person'])) . '">← ' . $this->e(T::__('All people')) . '</a></p>'
            . '<div class="qw-card"><h2>' . $this->e((string)$user['username']) . '</h2>'
            . '<p class="qw-muted">' . $this->e(implode(' · ', array_filter([$name, (string)$user['email'], 'uid ' . (int)$user['uid'], T::n('%d result', '%d results', count($results))]))) . '</p>'
            . '<div class="qw-row">' . $this->button('export', T::__('Export as JSON'), $who)
            . $this->button('forget', T::__('Delete the data of this person'), $who, 'btn btn-danger') . '</div>';
        if ($results === []) {
            return $html . '<p>' . $this->e(T::__('No results are saved of this person on this TYPO3. Rounds that were started may still be at Qwissit; deleting removes them as well.')) . '</p></div>';
        }
        $sites = count(array_unique(array_column($results, 'site'))) > 1 || count($this->sites()) > 1;
        $html .= '<div class="table-fit qw-scroll"><table class="table table-striped"><thead><tr>' . ($sites ? '<th>' . $this->e(T::__('Site')) . '</th>' : '') . '<th>' . $this->e(T::__('Page')) . '</th><th>'
            . $this->e(T::__('Level')) . '</th><th>' . $this->e(T::__('Result')) . '</th><th>' . $this->e(T::__('Correct')) . '</th><th>' . $this->e(T::__('Finished')) . '</th></tr></thead><tbody>';
        $titles = [];
        foreach (array_reverse($results) as $row) {
            if (!isset($titles[$row['page']])) {
                $page = $row['page'] > 0 ? BackendUtility::getRecord('pages', $row['page'], 'title') : null;
                $titles[$row['page']] = is_array($page) ? (string)$page['title'] : '–';
            }
            $time = (int)strtotime((string)$row['finished_at']);
            $html .= '<tr>' . ($sites ? '<td>' . $this->e((string)$row['site']) . '</td>' : '') . '<td>' . $this->e($titles[$row['page']]) . '</td><td>' . $this->e(Block::levelName((string)$row['mode'])) . '</td>'
                . '<td>' . $this->e($row['grade'] . ' %') . '</td><td>' . $this->e(T::f('%1$d of %2$d', $row['correct'], $row['total'])) . '</td>'
                . '<td>' . $this->e($this->date($time) . ' ' . date('H:i', $time)) . '</td></tr>';
        }
        return $html . '</tbody></table></div></div>';
    }

    private function export(): ResponseInterface
    {
        $user = $this->personUser();
        if ($user === null) {
            return $this->back('person', 'error', T::__('No frontend user found.'));
        }
        $own = [];
        foreach (Installation::all() as $installation) {
            $data = \Makewert\Qwissit\Local\Engine::learnerData($installation->uid(), (new Client($installation))->learnerUser((int)$user['uid']));
            if ($data['rounds'] !== [] || $data['progress'] !== []) {
                $own[$installation->siteIdentifier()] = $data;
            }
        }
        $json = (string)json_encode(['user' => (int)$user['uid'], 'username' => (string)$user['username'], 'results' => $this->personResults((int)$user['uid']), 'own_sets' => (object)$own], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response = new Response('php://temp', 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="qwissit-user-' . (int)$user['uid'] . '.json"',
            'Cache-Control' => 'no-store',
        ]);
        $response->getBody()->write($json);
        return $response;
    }

    /** Delete what is saved of a person, here and at Qwissit – after a dialog (Cancel has the focus). */
    private function forget(): ResponseInterface
    {
        $user = $this->personUser();
        if ($user === null) {
            return $this->back('person', 'error', T::__('No frontend user found.'));
        }
        if (empty(((array)$this->request->getParsedBody())['confirm'])) {
            $who = ['who' => (string)$user['uid']];
            $text = '<p>' . $this->e(T::f('The results, rounds and progress of “%s” are deleted on all sites of this TYPO3 and at Qwissit. The frontend user itself stays. This cannot be undone.', (string)$user['username'])) . '</p>';
            return $this->page('person', $this->personCard($user, $this->dialog(T::__('Delete the data of this person?'), $text,
                $this->button('forget', T::__('Delete the data'), $who + ['confirm' => 1], 'btn btn-danger'), $who, 'person')));
        }
        [$removed, $open] = Privacy::forgetUser((int)$user['uid']);
        $text = ($removed ? T::__('The results on this TYPO3 were deleted.') : T::__('There were no results on this TYPO3.'))
            . ' ' . ($open ? T::__('Qwissit could not be reached; the deletion there is sent again within the hour.') : T::__('The data at Qwissit were deleted as well.'));
        return $this->back('person', 'success', $text, ['who' => (int)$user['uid']]);
    }
}
