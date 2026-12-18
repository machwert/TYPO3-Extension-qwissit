<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Frontend;

use Makewert\Qwissit\Compat\CacheControl;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Local\Learning;
use Makewert\Qwissit\Results\Results;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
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

    /** Record of the content element. */
    private function row(): array
    {
        if ($this->cObj === null) {
            return [];
        }
        // ContentObjectRenderer::$data is current API; the scanner confuses it with a removed GifBuilder property.
        // @extensionScannerIgnoreLine
        $data = $this->cObj->data;
        return (array)$data;
    }

    /** Content element "Qwissit quiz" (cached with the page; personal parts come through the script). */
    #[\TYPO3\CMS\Core\Attribute\AsAllowedCallable]
    public function quiz(string $content, array $conf, ?ServerRequestInterface $request = null): string
    {
        $request = $request ?? ($GLOBALS['TYPO3_REQUEST'] ?? null);
        $env = $request instanceof ServerRequestInterface ? Env::fromRequest($request) : null;
        $row = $this->row();
        $settings = $row ? Settings::fromRow($row) : null;
        if ($env === null || $settings === null) {
            return '';
        }
        // An editor or administrator sees hints and licence notes: that page is not kept for other visitors.
        if ($env->isEditor((int)$settings['page']) || $env->isAdmin()) {
            CacheControl::disable($request, 'Qwissit: page seen with a backend session');
        }
        // Learning pages of own sets render their content elements with the TypoScript of this page.
        Learning::$cObj = $this->cObj;
        try {
            $html = Block::render($env, $settings);
        } finally {
            Learning::$cObj = null;
        }
        if ($html === '') {
            // Nothing for this visitor, a hint for editors (set deleted, not connected, locked): such a page is not
            // kept, or an editor would get the empty page of a guest from the cache.
            CacheControl::disable($request, 'Qwissit: element without content for this visitor');
            return '';
        }
        $this->assets();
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
                    $back = (string)$env->site->getRouter()->generateUri((int)($this->row()['pid'] ?? 0), ['_language' => $env->language]);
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
            // a trial: its round first, the levels and the exam greyed out (they come with a licence)
            $trial = Block::state($set, $course) === 'trial';
            if ($trial) {
                $shown = array_merge(['trial'], array_values(array_diff($shown, ['trial', 'extra'])));
            }
            $link = '';
            if ($settings) {
                try {
                    $url = (string)$env->site->getRouter()->generateUri($item['page'], ['_language' => $env->language]);
                    $link = '<a class="qw-ghost" href="' . $e($url) . '">' . $e(T::__('To the page')) . '</a>';
                } catch (\Throwable $ex) {
                    $link = '';
                }
            }
            $pattern = $course ? Mosaic::pattern($set, (int)$course['id']) : Mosaic::ICON_EXAM;
            $pass = (int)($settings['pass'] ?? 0);
            $html .= '<section class="qw-progress-item"><header>' . Mosaic::icon(Mosaic::color($set), $pattern) . '<div><b>' . $e($title) . '</b><small>' . $e($set ? (string)$set['name'] : '') . '</small></div>' . $link . '</header><div class="qw-progress-levels">';
            foreach ($shown as $mode) {
                $best = $item['best'][$mode] ?? null;
                $off = $trial && $mode !== 'trial' && $best === null;
                $passed = !$off && $best !== null && $pass > 0 && $best >= $pass;
                $status = $off ? T::__('With a licence') : ($best === null ? T::__('not played yet')
                    : ($passed ? T::f('Passed · %d %%', $best) : ($pass > 0 ? T::f('%1$d %% · passed from %2$d %%', $best, $pass) : T::f('best result %d %%', $best))));
                $html .= '<div' . ($off ? ' class="qw-off" aria-disabled="true"' : '') . '>'
                    . Mosaic::progress_icon(Mosaic::color($set), $mode === 'exam' ? Mosaic::ICON_EXAM : $pattern, $off ? null : $best, $off)
                    . '<b>' . $e(Block::levelName($mode)) . '</b><span' . ($passed ? ' class="qw-ok"' : '') . '>' . $e(str_replace(' %', "\u{00A0}%", $status)) . '</span></div>';
            }
            $html .= '</div></section>';
        }
        return $html . '</div></div>';
    }

    /** The colours a site can choose (module Qwissit › Settings › Display): key => name of the site's setting. */
    public const COLOURS = ['accentColor' => 'accent_color', 'mainColor' => 'main_color', 'tileColor' => 'tile_color'];

    /**
     * A colour the site chose (accentColor, mainColor, tileColor), '' = none. The setting of the site counts (module
     * Qwissit › Settings › Display; saved empty = none). A site that never saved one falls back to the extension
     * configuration, where the colours were until 2.5.0 / 1.5.0. Not #rrggbb, or the old default of the key
     * (earlier versions kept it): not chosen.
     *
     * @param Installation|null $installation The site; null = the site of the request.
     */
    public static function chosenColor(string $key, ?Installation $installation = null): string
    {
        if ($installation === null) {
            try {
                $env = Env::current();
                $installation = $env !== null ? $env->client->installation() : null;
            } catch (\Throwable $e) {
                $installation = null;
            }
        }
        $saved = $installation !== null && isset(self::COLOURS[$key]) ? $installation->setting(self::COLOURS[$key]) : null;
        return is_string($saved) ? self::plainColor($key, $saved) : self::plainColor($key, self::configuredColor($key));
    }

    /** The value of the extension configuration (before 2.5.1 / 1.5.1 the only place of the colours). */
    private static function configuredColor(string $key): string
    {
        static $conf = null;
        if ($conf === null) {
            try {
                $conf = (array)GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('qwissit');
            } catch (\Throwable $e) {
                $conf = [];
            }
        }
        return (string)($conf[$key] ?? '');
    }

    private static function plainColor(string $key, string $value): string
    {
        $value = strtolower(trim($value));
        $old = ['accentColor' => '#e8b04b', 'mainColor' => '#2a3352'][$key] ?? '';
        return preg_match('/^#[0-9a-f]{6}$/D', $value) && $value !== $old ? $value : '';
    }

    /**
     * The two colours of the site (accent: start buttons, active tab, passed circle; main: the
     * circles of the courses), with a readable text colour on each. Empty while none is chosen (the main colour is
     * then the colour of the set, --qw-set on the element, qwissit.css). The chosen level takes the tile colour (Block).
     */
    public static function colorCss(): string
    {
        $vars = '';
        foreach (['accentColor' => '--qw-accent', 'mainColor' => '--qw-mosaic'] as $key => $var) {
            $value = self::chosenColor($key);
            if ($value === '') {
                continue;
            }
            $on = self::luminance($value) > 0.45 ? '#1a1f36' : '#fff';
            $vars .= $var . ':' . $value . ';' . ($var === '--qw-accent' ? '--qw-on-accent' : '--qw-on-mosaic') . ':' . $on . ';'
                . ($var === '--qw-mosaic' ? '--qw-tile:' . $value . ';' : '');
        }
        return $vars === '' ? '' : ':where(.qw-block:not(.qw-embedded)){' . $vars . '}';
    }

    public static function luminance(string $hex): float
    {
        $l = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $w) {
            $c = hexdec(substr($hex, 1 + 2 * $i, 2)) / 255;
            $l += $w * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
        }
        return $l;
    }

    private function assets(bool $script = true): void
    {
        $assets = GeneralUtility::makeInstance(AssetCollector::class);
        // AssetCollector::addStyleSheet() is current API; the scanner confuses it with the old DocumentTemplate.
        // @extensionScannerIgnoreLine
        $assets->addStyleSheet('qwissit', 'EXT:qwissit/Resources/Public/Css/qwissit.css');
        $colors = self::colorCss();
        if ($colors !== '') {
            $assets->addInlineStyleSheet('qwissit-colors', $colors);
        }
        if ($script) {
            $assets->addJavaScript('qwissit', 'EXT:qwissit/Resources/Public/JavaScript/qwissit.js', ['defer' => 'defer']);
        }
    }
}
