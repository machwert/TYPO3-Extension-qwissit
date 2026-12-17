<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Service\T;

/**
 * The sets of Qwissit for one site, for the area "Sets" of the module: the catalogue of the site (kept 10 minutes;
 * when Qwissit cannot be reached, the last copy with a note), the state of each set (free, licensed, trial, expired,
 * locked) and the end of running licences (/lms/v1/licenses, kept 10 minutes as well).
 */
final class QwissitSets
{
    public const RUNNING = ['free', 'licensed', 'trial'];

    private Client $client;
    /** @var array<int,array>|null */
    private ?array $sets = null;
    /** The catalogue is the last copy: Qwissit could not be reached. */
    private bool $copy = false;
    private bool $blocked = false;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    public function client(): Client
    {
        return $this->client;
    }

    /**
     * State of a set of the catalogue: free (no licence needed), licensed (usable with a licence), trial (a sample
     * runs), expired (a licence ended) or locked (a licence is needed).
     */
    public static function state(array $set): string
    {
        if (!empty($set['free'])) {
            return 'free';
        }
        if (!empty($set['usable'])) {
            return 'licensed';
        }
        if (!empty($set['trial'])) {
            return 'trial';
        }
        return ($set['reason'] ?? '') === 'license_expired' ? 'expired' : 'locked';
    }

    public static function stateText(string $state): string
    {
        $texts = [
            'free' => T::__('Free'),
            'licensed' => T::__('Licence active'),
            'trial' => T::__('Trial'),
            'expired' => T::__('Licence expired'),
            'locked' => T::__('Licence needed'),
        ];
        return $texts[$state] ?? '';
    }

    /**
     * A set of the catalogue in the shape of the table: id, name, color, state, courses, questions, levels, languages.
     */
    public static function row(array $set): array
    {
        $levels = array_fill_keys(['easy', 'medium', 'hard'], 0);
        foreach ($set['courses'] ?? [] as $course) {
            foreach (Block::levels($course) as $level => $count) {
                $levels[$level] = ($levels[$level] ?? 0) + $count;
            }
        }
        return [
            'id' => (int)$set['id'],
            'name' => (string)($set['name'] ?? ''),
            'color' => (string)($set['color'] ?? ''),
            'state' => self::state($set),
            'courses' => count($set['courses'] ?? []),
            'questions' => (int)($set['questions'] ?? array_sum($levels)),
            'levels' => $levels,
            'languages' => array_values(array_map(static fn($l): string => strtolower(substr((string)$l, 0, 2)), (array)($set['languages'] ?? []))),
        ];
    }

    /** All sets of the catalogue of the site in the language of the backend user, by name. @return array<int,array> */
    public function sets(): array
    {
        if ($this->sets !== null) {
            return $this->sets;
        }
        $lang = T::lang();
        try {
            $catalog = $this->client->catalog($lang);
        } catch (ApiError $e) {
            $this->blocked = $e->codeName === 'site_blocked';
            $this->copy = true;
            $kept = $this->client->installation()->cached('catalog_' . $lang) ?? $this->client->installation()->cached('catalog_en');
            $catalog = is_array($kept['data'] ?? null) ? $kept['data'] : [];
        }
        $out = [];
        foreach ($catalog['subjects'] ?? [] as $subject) {
            foreach ($subject['sets'] ?? [] as $set) {
                $id = (int)($set['id'] ?? 0);
                if ($id > 0 && !isset($out[$id])) {
                    $out[$id] = self::row($set);
                }
            }
        }
        uasort($out, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        return $this->sets = $out;
    }

    /** Whether the list is the last copy (Qwissit could not be reached). */
    public function isCopy(): bool
    {
        $this->sets();
        return $this->copy;
    }

    public function isBlocked(): bool
    {
        $this->sets();
        return $this->blocked;
    }

    /**
     * Running licences: set => [until (Y-m-d or ''), renew (can be renewed now)]. Kept 10 minutes like the catalogue;
     * [] when Qwissit cannot be reached.
     *
     * @return array<int,array{until:string,renew:bool}>
     */
    public function licences(): array
    {
        if ($this->isCopy()) {
            return [];
        }
        $installation = $this->client->installation();
        $kept = $installation->cached('licences');
        if ($kept !== null && $kept['t'] > time() - Client::CATALOG_MINUTES * 60 && is_array($kept['data'])) {
            return self::licenceMap($kept['data']);
        }
        try {
            $list = $this->client->request('GET', '/lms/v1/licenses?lang=' . rawurlencode(T::lang()))['licenses'] ?? [];
        } catch (ApiError $e) {
            return [];
        }
        $installation->keep('licences', $list);
        return self::licenceMap((array)$list);
    }

    /** @return array<int,array{until:string,renew:bool}> */
    public static function licenceMap(array $list): array
    {
        $out = [];
        foreach ($list as $licence) {
            $set = (int)($licence['set'] ?? 0);
            $status = (string)($licence['status'] ?? 'active');
            if ($set <= 0 || $status === 'ended') {
                continue;
            }
            $until = !empty($licence['valid_until']) ? gmdate('Y-m-d', (int)strtotime((string)$licence['valid_until'])) : '';
            // the latest end wins (a renewal runs after the licence it extends)
            if (!isset($out[$set]) || $until > $out[$set]['until']) {
                $out[$set] = ['until' => $until, 'renew' => !empty($licence['can_renew'])];
            }
        }
        return $out;
    }
}
