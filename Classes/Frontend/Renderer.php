<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Frontend;

use Makewert\Qwissit\Compat\CacheControl;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Output of the content elements (TypoScript USER / USER_INT). TYPO3 11 sets the content object as property, from
 * 12 through setContentObjectRenderer() and the request comes as third argument.
 */
// AsAllowedCallable: TYPO3 14 calls a userFunc only with it; older versions ignore the unknown attribute.
final class Renderer
{
    public ?ContentObjectRenderer $cObj = null;

    public function setContentObjectRenderer(ContentObjectRenderer $cObj): void
    {
        $this->cObj = $cObj;
    }

    /** Content element "Qwissit quiz" (cached with the page; personal parts come through the script). */
    #[\TYPO3\CMS\Core\Attribute\AsAllowedCallable]
    public function quiz(string $content, array $conf, ?ServerRequestInterface $request = null): string
    {
        $request = $request ?? ($GLOBALS['TYPO3_REQUEST'] ?? null);
        $env = $request instanceof ServerRequestInterface ? Env::fromRequest($request) : null;
        $row = $this->cObj ? (array)$this->cObj->data : [];
        $settings = $row ? Settings::fromRow($row) : null;
        if ($env === null || $settings === null) {
            return '';
        }
        // An editor or administrator sees hints and licence notes: that page is not kept for other visitors.
        if ($env->isEditor((int)$settings['page']) || $env->isAdmin()) {
            CacheControl::disable($request, 'Qwissit: page seen with a backend session');
        }
        $html = Block::render($env, $settings);
        if ($html !== '') {
            $this->assets();
        }
        return $html;
    }

    /** Content element "My progress": the results of the logged-in visitor on this site (not cached). */
    #[\TYPO3\CMS\Core\Attribute\AsAllowedCallable]
    public function progress(string $content, array $conf, ?ServerRequestInterface $request = null): string
    {
        $request = $request ?? ($GLOBALS['TYPO3_REQUEST'] ?? null);
        $env = $request instanceof ServerRequestInterface ? Env::fromRequest($request) : null;
        if ($env === null) {
            return '';
        }
        $e = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES);
        $this->assets(false);
        $userId = $env->userId();
        if ($userId <= 0) {
            $login = (int)$env->client->installation()->setting('login_page', 0);
            $text = $e(T::__('Log in to see your progress.'));
            if ($login > 0) {
                try {
                    $back = (string)$env->site->getRouter()->generateUri((int)($this->cObj->data['pid'] ?? 0), ['_language' => $env->language]);
                    $url = (string)$env->site->getRouter()->generateUri($login, ['_language' => $env->language, 'redirect_url' => $back]);
                    $text = '<a href="' . $e($url) . '">' . $text . '</a>';
                } catch (\Throwable $ex) {
                    // Without a link.
                }
            }
            return '<div class="qw-block qw-hint"><p>' . $text . '</p></div>';
        }
        $installation = $env->client->installation()->uid();
        $raw = Db::rows(
            Results::TABLE,
            'SELECT activity, content_uid, page, mode, MAX(grade) AS best, MAX(finished_at) AS last FROM ' . Results::TABLE
            . ' WHERE installation = ? AND learner = ? GROUP BY activity, content_uid, page, mode ORDER BY MAX(finished_at) DESC',
            [$installation, $env->client->learnerUser($userId)]
        );
        if (!$raw) {
            return '<div class="qw-block qw-hint"><p>' . $e(T::__('No rounds played yet.')) . '</p></div>';
        }
        $items = [];
        foreach ($raw as $r) {
            $items[$r['activity']]['content'] = (int)$r['content_uid'];
            $items[$r['activity']]['page'] = (int)$r['page'];
            $items[$r['activity']]['best'][$r['mode']] = (int)$r['best'];
        }
        $modes = ['easy', 'medium', 'hard', 'extra', 'exam', 'trial'];
        $html = '<div class="qw-block"><div class="qw-body qw-progress">';
        foreach ($items as $activity => $item) {
            $parsed = Settings::parseActivity((string)$activity);
            $settings = $parsed ? Results::elementSettings($parsed[0], $parsed[1]) : null;
            $set = null;
            $course = null;
            if ($settings) {
                [$set, $course] = Block::lookup($env, $settings);
            }
            $title = $course ? (string)$course['name'] : ($set ? (string)$set['name'] : T::__('Removed content'));
            $shown = array_values(array_intersect($modes, array_merge(array_keys(Block::levels($course)), $settings && $settings['exam'] ? ['exam'] : [], array_keys($item['best']))));
            $link = '';
            if ($settings) {
                try {
                    $url = (string)$env->site->getRouter()->generateUri($item['page'], ['_language' => $env->language]);
                    $link = '<a class="qw-ghost" href="' . $e($url) . '">' . $e(T::__('To the page')) . '</a>';
                } catch (\Throwable $ex) {
                    $link = '';
                }
            }
            $html .= '<section class="qw-progress-item"><header><div><b>' . $e($title) . '</b><small>' . $e($set ? (string)$set['name'] : '') . '</small></div>' . $link . '</header><div class="qw-progress-levels">';
            foreach ($shown as $mode) {
                $best = $item['best'][$mode] ?? null;
                $html .= '<div>' . Mosaic::render(20, Mosaic::pattern($set, $course ? (int)$course['id'] : 0), Mosaic::color($set), $best === null ? null : ['known' => $best, 'total' => 100], false)
                    . '<b>' . $e(Block::levelName($mode)) . '</b><span>' . $e($best === null ? T::__('not played yet') : T::f('best result %d %%', $best)) . '</span></div>';
            }
            $html .= '</div></section>';
        }
        return $html . '</div></div>';
    }

    private function assets(bool $script = true): void
    {
        $assets = GeneralUtility::makeInstance(AssetCollector::class);
        $assets->addStyleSheet('qwissit', 'EXT:qwissit/Resources/Public/Css/qwissit.css');
        if ($script) {
            $assets->addJavaScript('qwissit', 'EXT:qwissit/Resources/Public/JavaScript/qwissit.js', ['defer' => 'defer']);
        }
    }
}
