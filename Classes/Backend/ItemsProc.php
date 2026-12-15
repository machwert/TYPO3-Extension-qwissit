<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use Makewert\Qwissit\Compat\SiteBase;
use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Compat\Typo3Version;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Choices of the FlexForm: the sets of the catalogue of the element's site (grouped by subject, with the state on
 * this site) and the own sets; the courses of the chosen set.
 */
final class ItemsProc
{
    public function sets(array &$params): void
    {
        $this->useBackendLanguage();
        $client = $this->client($params);
        $items = [];
        $own = Sets::all();
        if ($own) {
            $items[] = $this->item(T::__('Own sets of this site'), '--div--');
            foreach ($own as $set) {
                $items[] = $this->item((string)$set['name'] . ($set['hidden'] ? ' – ' . T::__('hidden') : ''), 'l:' . (int)$set['id']);
            }
        }
        if ($client === null || !$client->isConnected()) {
            $items[] = $this->item(T::__('Not connected to Qwissit: connect the site in the module Qwissit.'), '--div--');
        } else {
            try {
                $catalog = $client->catalog(T::lang());
                foreach ($catalog['subjects'] ?? [] as $subject) {
                    $items[] = $this->item((string)$subject['name'], '--div--');
                    foreach ($subject['sets'] ?? [] as $set) {
                        $state = !empty($set['usable']) ? '' : (!empty($set['trial']) ? ' – ' . T::__('trial') : ' – ' . T::__('licence needed'));
                        $items[] = $this->item((string)$set['name'] . $state, 'q:' . (int)$set['id']);
                    }
                }
            } catch (ApiError $e) {
                $items[] = $this->item(T::__('Qwissit cannot be reached at the moment.'), '--div--');
            }
        }
        // Keep a chosen set that is not in the lists (any more), so saving does not drop it.
        $current = $this->value($params['row']['set'] ?? '');
        if ($current !== '' && !in_array($current, array_map(fn($i) => $this->valueOf($i), $items), true)) {
            $items[] = $this->item(T::f('Set %s (not available)', $current), $current);
        }
        $params['items'] = array_merge([$this->item('', '')], $items);
    }

    public function courses(array &$params): void
    {
        $this->useBackendLanguage();
        $value = $this->value($params['row']['set'] ?? '');
        $items = [$this->item('', '0')];
        $set = null;
        if (str_starts_with($value, 'l:')) {
            $set = Sets::catalogSet((int)substr($value, 2), 0);
        } elseif (str_starts_with($value, 'q:')) {
            $client = $this->client($params);
            if ($client !== null && $client->isConnected()) {
                try {
                    $set = Client::findSet($client->catalog(T::lang()), (int)substr($value, 2));
                } catch (ApiError $e) {
                    $set = null;
                }
            }
        }
        $items[0] = $this->item(T::__('No course: exam of the whole set'), '0');
        foreach ($set['courses'] ?? [] as $course) {
            $levels = Block::levels($course);
            $count = array_sum($levels);
            $label = (string)$course['name'] . ($count > 0 ? ' (' . T::n('%d question', '%d questions', $count) . ')' : '');
            if (empty($set['usable']) && empty($set['local'])) {
                $label .= !empty($course['trial']) ? ' – ' . T::__('trial') : ' – ' . T::__('licence needed');
            }
            $items[] = $this->item($label, (string)(int)$course['id']);
        }
        $current = $this->value($params['row']['course'] ?? '');
        if ($current !== '' && $current !== '0' && !in_array($current, array_map(fn($i) => $this->valueOf($i), $items), true)) {
            $items[] = $this->item(T::f('Course %s (not available)', $current), $current);
        }
        $params['items'] = $items;
    }

    private function useBackendLanguage(): void
    {
        $lang = (string)($GLOBALS['BE_USER']->user['lang'] ?? $GLOBALS['BE_USER']->uc['lang'] ?? 'en');
        T::setLang($lang === '' || $lang === 'default' ? 'en' : $lang);
    }

    /** The client of the site of the element's page. */
    private function client(array $params): ?Client
    {
        $pid = (int)($params['flexParentDatabaseRow']['pid'] ?? $params['row']['pid'] ?? 0);
        if ($pid <= 0) {
            return null;
        }
        try {
            $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($pid);
        } catch (\Throwable $e) {
            return null;
        }
        return new Client(Installation::forSite($site->getIdentifier(), SiteBase::of($site)));
    }

    /** A select value as FormEngine gives it (string or list). */
    private function value($value): string
    {
        if (is_array($value)) {
            $value = reset($value);
        }
        return is_scalar($value) ? (string)$value : '';
    }

    private function item(string $label, string $value): array
    {
        return Typo3Version::atLeast(12) ? ['label' => $label, 'value' => $value] : [$label, $value];
    }

    private function valueOf(array $item): string
    {
        return (string)($item['value'] ?? $item[1] ?? '');
    }
}
