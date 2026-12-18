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
    /**
     * Names for a list to choose from: sets that share their name get their uid behind it, so that they can be told
     * apart (as the list module does); a name that stands alone stays as it is.
     *
     * @param list<array{id:int|string,name:string}> $sets
     * @return array<int,string> uid => name
     */
    public static function distinctNames(array $sets): array
    {
        $count = array_count_values(array_map(static fn(array $set): string => mb_strtolower(trim((string)$set['name'])), $sets));
        $names = [];
        foreach ($sets as $set) {
            $name = (string)$set['name'];
            $names[(int)$set['id']] = $count[mb_strtolower(trim($name))] > 1 ? $name . ' [' . (int)$set['id'] . ']' : $name;
        }
        return $names;
    }

    public function sets(array &$params): void
    {
        $this->useBackendLanguage();
        $client = self::clientFor((int)($params['flexParentDatabaseRow']['pid'] ?? $params['row']['pid'] ?? 0));
        $items = [];
        $own = self::sorted(Sets::all());
        if ($own) {
            $items[] = $this->item(T::__('Own sets of this site'), '--div--');
            $names = self::distinctNames($own);
            foreach ($own as $set) {
                $items[] = $this->item($names[(int)$set['id']] . ($set['hidden'] ? ' – ' . T::__('hidden') : ''), 'l:' . (int)$set['id']);
            }
        }
        if ($client === null || !$client->isConnected()) {
            $items[] = $this->item(T::__('Not connected to Qwissit: connect the site in the module Qwissit.'), '--div--');
        } else {
            try {
                $catalog = $client->catalog(T::lang());
                // Subjects and their sets A to Z (own sets stay first).
                foreach (self::sorted($catalog['subjects'] ?? []) as $subject) {
                    $items[] = $this->item((string)$subject['name'], '--div--');
                    foreach (self::sorted($subject['sets'] ?? []) as $set) {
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
            $client = self::clientFor((int)($params['flexParentDatabaseRow']['pid'] ?? $params['row']['pid'] ?? 0));
            if ($client !== null && $client->isConnected()) {
                try {
                    $set = Client::findSet($client->catalog(T::lang()), (int)substr($value, 2));
                } catch (ApiError $e) {
                    $set = null;
                }
            }
        }
        // Empty first: a new element, or the set was changed (its course belongs to the other set), asks for a course.
        $items = [$this->item('', ''), $this->item(T::__('No course: exam of the whole set'), '0')];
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
        // A course of another set (the set was just changed) is dropped: the choice shows empty. Only a course that is
        // nowhere any more stays as "not available", so saving does not lose it unnoticed.
        if ($current !== '' && $current !== '0' && !in_array($current, array_map(fn($i) => $this->valueOf($i), $items), true)
            && !$this->courseOfOtherSet((int)$current, $params)) {
            $items[] = $this->item(T::f('Course %s (not available)', $current), $current);
        }
        $params['items'] = $items;
    }

    private function useBackendLanguage(): void
    {
        $lang = (string)($GLOBALS['BE_USER']->user['lang'] ?? $GLOBALS['BE_USER']->uc['lang'] ?? 'en');
        T::setLang($lang === '' || $lang === 'default' ? 'en' : $lang);
    }

    /** Whether a course belongs to another set of this site (own sets or the catalogue). */
    private function courseOfOtherSet(int $course, array $params): bool
    {
        foreach (Sets::all() as $own) {
            $set = Sets::catalogSet((int)$own['id'], 0);
            foreach ($set['courses'] ?? [] as $c) {
                if ((int)$c['id'] === $course) {
                    return true;
                }
            }
        }
        $client = self::clientFor((int)($params['flexParentDatabaseRow']['pid'] ?? $params['row']['pid'] ?? 0));
        if ($client === null || !$client->isConnected()) {
            return false;
        }
        try {
            $catalog = $client->catalog(T::lang());
        } catch (ApiError $e) {
            return false;
        }
        foreach ($catalog['subjects'] ?? [] as $subject) {
            foreach ($subject['sets'] ?? [] as $set) {
                if (Client::findCourse($set, $course)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Sets or subjects by name, A to Z (umlauts as their base letter where intl is there). */
    public static function sorted(array $sets): array
    {
        $collator = class_exists(\Collator::class) ? new \Collator(T::lang()) : null;
        usort($sets, static function ($a, $b) use ($collator): int {
            $x = (string)($a['name'] ?? '');
            $y = (string)($b['name'] ?? '');
            return $collator !== null ? (int)$collator->compare($x, $y) : strnatcasecmp($x, $y);
        });
        return $sets;
    }

    /** The client of the site of a page (the element's page). */
    public static function clientFor(int $pid): ?Client
    {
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
