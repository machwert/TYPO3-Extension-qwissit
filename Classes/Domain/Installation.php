<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Domain;

use Makewert\Qwissit\Compat\SiteBase;
use Makewert\Qwissit\Service\Db;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The connection of one site of this TYPO3 instance to Qwissit (tx_qwissit_installation): every site is an
 * installation of its own with its own id, secret and licences. Id, secret and the salt of the pseudonyms never
 * leave the server of this site. The row stays after a disconnect, so the salt – and with it every pseudonym –
 * stays the same after connecting again.
 */
final class Installation
{
    public const TABLE = 'tx_qwissit_installation';

    /** @var array<string,mixed> */
    private array $row;

    private function __construct(array $row)
    {
        $this->row = $row;
    }

    /**
     * The installation of a site (made on first use, not connected). A site without a row may be a site whose
     * identifier was renamed: if exactly one connection is orphaned (its identifier is no site any more) and has the
     * address of this site, it is this site's – the identifier is rewritten, salt, keys and licences stay (OpenSpec
     * site-addresses). With several such connections none is taken: the module offers them (orphans, adopt).
     */
    public static function forSite(string $identifier, string $base = ''): self
    {
        $row = Db::row(self::TABLE, 'SELECT * FROM ' . self::TABLE . ' WHERE site_identifier = ?', [$identifier]);
        if ($row === null && $base !== '') {
            $orphans = self::orphans($base);
            if (count($orphans) === 1) {
                Db::update(self::TABLE, ['site_identifier' => $identifier, 'tstamp' => time()], ['uid' => $orphans[0]->uid()]);
                $row = Db::row(self::TABLE, 'SELECT * FROM ' . self::TABLE . ' WHERE site_identifier = ?', [$identifier]);
            }
        }
        if ($row === null) {
            Db::insert(self::TABLE, [
                'site_identifier' => $identifier,
                'base' => $base,
                'salt' => bin2hex(random_bytes(32)),
                'crdate' => time(),
            ]);
            $row = Db::row(self::TABLE, 'SELECT * FROM ' . self::TABLE . ' WHERE site_identifier = ?', [$identifier]) ?? [];
        }
        return new self($row);
    }

    /**
     * Connections whose site is gone (identifier not among the sites of this instance) and whose address is this one:
     * same main address (origin and path), or the origin of $base is one of their further addresses.
     * @param list<string>|null $sites identifiers of the existing sites (null: from the SiteFinder)
     * @return list<self>
     */
    public static function orphans(string $base, ?array $sites = null): array
    {
        $sites ??= array_keys(GeneralUtility::makeInstance(SiteFinder::class)->getAllSites(false));
        $want = strtolower(rtrim($base, '/'));
        $origin = SiteBase::origin($base);
        $found = [];
        foreach (Db::rows(self::TABLE, 'SELECT * FROM ' . self::TABLE . " WHERE site_key <> '' ORDER BY uid") as $row) {
            if (in_array((string)$row['site_identifier'], array_map('strval', $sites), true)) {
                continue;
            }
            $candidate = new self($row);
            $addresses = $candidate->addresses();
            $more = array_map(static fn($u) => SiteBase::origin((string)$u), $addresses['urls']);
            if (strtolower(rtrim($addresses['url'], '/')) === $want || ($origin !== '' && in_array($origin, $more, true))) {
                $found[] = $candidate;
            }
        }
        return $found;
    }

    /**
     * This (new, not connected) row hands its site over to an orphaned connection the admin chose: what this row
     * collected meanwhile (results and rounds of own sets) goes along, the row is removed and the orphan gets the
     * identifier of this site. Returns the adopted installation.
     */
    public function adopt(self $orphan): self
    {
        if ($this->isConnected() || !$orphan->isConnected() || $orphan->uid() === $this->uid()) {
            throw new \RuntimeException('Only an orphaned connection can be taken over by a site that is not connected.');
        }
        $identifier = $this->siteIdentifier();
        $connection = Db::connection(self::TABLE);
        $connection->beginTransaction();
        try {
            foreach (['tx_qwissit_result', 'tx_qwissit_learner', 'tx_qwissit_round'] as $table) {
                Db::update($table, ['installation' => $orphan->uid()], ['installation' => $this->uid()]);
            }
            Db::delete(self::TABLE, ['uid' => $this->uid()]);
            Db::update(self::TABLE, ['site_identifier' => $identifier, 'tstamp' => time()], ['uid' => $orphan->uid()]);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
        return self::byUid($orphan->uid()) ?? $orphan;
    }

    /** The installation with this uid, or null. */
    public static function byUid(int $uid): ?self
    {
        $row = Db::row(self::TABLE, 'SELECT * FROM ' . self::TABLE . ' WHERE uid = ?', [$uid]);
        return $row === null ? null : new self($row);
    }

    /** All installations with a row (connected or not). @return list<self> */
    public static function all(): array
    {
        return array_map(static fn(array $row) => new self($row), Db::rows(self::TABLE, 'SELECT * FROM ' . self::TABLE . ' ORDER BY uid'));
    }

    /** @return list<self> connected installations */
    public static function connected(): array
    {
        return array_values(array_filter(self::all(), static fn(self $i) => $i->isConnected()));
    }

    public function siteIdentifier(): string
    {
        return (string)$this->row['site_identifier'];
    }

    public function uid(): int
    {
        return (int)$this->row['uid'];
    }

    public function isConnected(): bool
    {
        return (string)($this->row['site_key'] ?? '') !== '' && (string)($this->row['secret'] ?? '') !== '';
    }

    public function siteKey(): string
    {
        return (string)($this->row['site_key'] ?? '');
    }

    public function secret(): string
    {
        return (string)($this->row['secret'] ?? '');
    }

    public function salt(): string
    {
        $salt = (string)($this->row['salt'] ?? '');
        if ($salt === '') {
            $salt = bin2hex(random_bytes(32));
            $this->save(['salt' => $salt]);
        }
        return $salt;
    }

    public function base(): string
    {
        return (string)($this->row['base'] ?? '');
    }

    /**
     * The addresses reported to Qwissit last (register or site/addresses). Connections from before 2.3.0 reported only
     * their base. @return array{url: string, urls: list<string>}
     */
    public function addresses(): array
    {
        $kept = json_decode((string)($this->row['addresses'] ?? ''), true);
        if (is_array($kept) && isset($kept['url'])) {
            return ['url' => (string)$kept['url'], 'urls' => array_values(array_map('strval', (array)($kept['urls'] ?? [])))];
        }
        return ['url' => $this->base(), 'urls' => []];
    }

    /** Remember what was reported to Qwissit; the main address is the base of the connection. */
    public function setAddresses(string $url, array $urls): void
    {
        $this->save(['base' => $url, 'addresses' => json_encode(['url' => $url, 'urls' => array_values($urls)], JSON_UNESCAPED_SLASHES)]);
    }

    public function connectedAt(): int
    {
        return (int)($this->row['connected_at'] ?? 0);
    }

    public function lastSync(): int
    {
        return (int)($this->row['last_sync'] ?? 0);
    }

    /** A setting of this site (background, show_link, login_page …). */
    public function setting(string $name, $default = null)
    {
        $settings = json_decode((string)($this->row['settings'] ?? ''), true);
        return is_array($settings) && array_key_exists($name, $settings) ? $settings[$name] : $default;
    }

    public function setSettings(array $values): void
    {
        $settings = json_decode((string)($this->row['settings'] ?? ''), true);
        $settings = array_merge(is_array($settings) ? $settings : [], $values);
        $this->save(['settings' => json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
    }

    public function connect(string $siteKey, string $secret, string $base): void
    {
        $this->save(['site_key' => $siteKey, 'secret' => $secret, 'base' => $base, 'connected_at' => time(), 'catalog' => '']);
    }

    public function disconnect(): void
    {
        $this->save(['site_key' => '', 'secret' => '', 'connected_at' => 0, 'catalog' => '']);
    }

    /** Kept data of a kind (catalog per language, …): [time, data] or null. */
    public function cached(string $key): ?array
    {
        $all = json_decode((string)($this->row['catalog'] ?? ''), true);
        return is_array($all) && isset($all[$key]) && is_array($all[$key]) ? $all[$key] : null;
    }

    public function keep(string $key, $data): void
    {
        $all = json_decode((string)($this->row['catalog'] ?? ''), true);
        $all = is_array($all) ? $all : [];
        $all[$key] = ['t' => time(), 'data' => $data];
        $this->save(['catalog' => json_encode($all, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
    }

    public function forget(): void
    {
        $this->save(['catalog' => '']);
    }

    public function markSync(): void
    {
        $this->save(['last_sync' => time()]);
    }

    private function save(array $values): void
    {
        Db::update(self::TABLE, $values + ['tstamp' => time()], ['uid' => (int)$this->row['uid']]);
        $this->row = array_merge($this->row, $values);
    }
}
