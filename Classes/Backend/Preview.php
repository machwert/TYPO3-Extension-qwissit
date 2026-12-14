<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use Makewert\Qwissit\Compat\SiteBase;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Content\Settings;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/** Text of an element in the page module (shared by the hook of v11 and the preview renderer from v12). */
final class Preview
{
    public static function html(array $row): string
    {
        $lang = (string)($GLOBALS['BE_USER']->user['lang'] ?? 'en');
        T::setLang($lang === '' || $lang === 'default' ? 'en' : $lang);
        $e = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES);
        if (($row['CType'] ?? '') === Settings::CTYPE_PROGRESS) {
            return '<p>' . $e(T::__('Shows the logged-in visitor their own Qwissit results.')) . '</p>';
        }
        $settings = Settings::fromRow($row);
        if ($settings === null || !$settings['set']) {
            return '<p><em>' . $e(T::__('Qwissit: choose a set in the content element.')) . '</em></p>';
        }
        $set = null;
        if ($settings['source'] === 'local') {
            $set = Sets::catalogSet($settings['set'], 0);
        } else {
            try {
                $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId((int)$row['pid']);
                $client = new Client(Installation::forSite($site->getIdentifier(), SiteBase::of($site)));
                $kept = $client->installation()->cached('catalog_' . T::lang()) ?? $client->installation()->cached('catalog_en');
                $set = is_array($kept['data'] ?? null) ? Client::findSet($kept['data'], $settings['set']) : null;
            } catch (\Throwable $ex) {
                $set = null;
            }
        }
        $name = $set ? (string)$set['name'] : T::f('Set %s', ($settings['source'] === 'local' ? 'l:' : 'q:') . $settings['set']);
        $course = $set && $settings['course'] ? Client::findCourse($set, (int)$settings['course']) : null;
        $what = $settings['scope'] === 'set' ? T::__('Whole set: list of all courses')
            : ($settings['scope'] === 'exam' ? T::__('Exam of the whole set') : ($course ? (string)$course['name'] : T::f('Course %d', $settings['course'])));
        $tabs = [];
        foreach (['learn' => 'Learning page', 'practise' => 'Practise', 'exam' => 'Exam'] as $tab => $label) {
            if ($settings[$tab]) {
                $tabs[] = T::__($label);
            }
        }
        return '<p><strong>' . $e($name) . '</strong><br>' . $e($what) . '</p>'
            . ($settings['scope'] === 'course' ? '<p>' . $e(implode(' · ', $tabs)) . '</p>' : '')
            . '<p>' . $e($settings['guests'] ? T::__('Guests may play') : T::__('Only logged-in users play')) . '</p>';
    }
}
