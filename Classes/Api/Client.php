<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Api;

use Makewert\Qwissit\Compat\Typo3Version;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Frontend\PageCache;
use Makewert\Qwissit\Service\Privacy;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Client of the Qwissit learning platform API (/lms/v1/) for one installation (one site of this instance).
 *
 * Every call is signed with the secret the site got at its registration: HMAC-SHA256 over method, path, timestamp,
 * SHA-256 of the body and a one-time value – the same scheme as the Moodle and WordPress plugins.
 */
final class Client
{
    /** Version of the extension (ext_emconf.php: 2.x for TYPO3 12–14, 1.x for 11), told at the registration and in the User-Agent. */
    public static function version(): string
    {
        try {
            return \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::getExtensionVersion('qwissit') ?: '0.0.0';
        } catch (\Throwable $e) {
            return '0.0.0';
        }
    }

    /** Seconds to reach Qwissit. */
    public const CONNECT_TIMEOUT = 3;
    /** Seconds for a call of the administration (catalogue, licences, results). */
    public const TIMEOUT = 20;
    /** Seconds for a call a visitor's page waits for (launch). */
    public const ROUND_TIMEOUT = 8;
    public const DEFAULT_SERVER = 'https://www.qwissit.com';
    /** Minutes a catalogue is kept. */
    public const CATALOG_MINUTES = 10;

    private Installation $installation;

    public function __construct(Installation $installation)
    {
        $this->installation = $installation;
    }

    public function installation(): Installation
    {
        return $this->installation;
    }

    /**
     * Base address of the Qwissit server without slash at the end. A test system names another one in the
     * environment variable QWISSIT_SERVER or in $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['server'].
     */
    public static function server(): string
    {
        $url = (string)getenv('QWISSIT_SERVER');
        if ($url === '') {
            $url = (string)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['server'] ?? '');
        }
        $url = preg_match('#^https?://[^\s]+$#D', $url) ? $url : self::DEFAULT_SERVER;
        return rtrim($url, '/');
    }

    public function isConnected(): bool
    {
        return $this->installation->isConnected();
    }

    /**
     * Register the site as platform "typo3". After a disconnect, the transfer code of Qwissit goes along: the new
     * installation takes over the running licences of the old one and, within the 30 days Qwissit keeps them,
     * rounds and progress (same pseudonyms: the salt stays). Deletions of persons that waited meanwhile go out right
     * after. Returns how many licences came back.
     */
    public function register(string $url, array $urls = []): int
    {
        $transfer = (string)$this->installation->setting('transfer', '');
        $result = $this->request('POST', '/lms/v1/register', [
            'url' => $url,
            // the languages of the site under hosts of their own (SiteBase::addresses): one licence holds for all
            'urls' => array_values($urls),
            'platform' => 'typo3',
            'platform_version' => Typo3Version::full(),
            'plugin_version' => self::version(),
        ] + ($transfer !== '' ? ['transfer' => $transfer] : []), false);
        if (empty($result['site_id']) || empty($result['secret'])) {
            throw new ApiError('server', 0, 'register: no site id');
        }
        $this->installation->connect((string)$result['site_id'], (string)$result['secret'], $url);
        $this->installation->setAddresses($url, $urls);
        $this->installation->setSettings(['transfer' => '', 'delete_after' => '', 'disconnected_at' => 0]);
        Privacy::retry($this);
        return (int)($result['licenses_moved'] ?? 0);
    }

    /**
     * Report the addresses of the site again (new language domain, domain move), only after an admin confirmed it in
     * the module: a staging copy with a copy of the database must never do it by itself (OpenSpec site-addresses).
     * Qwissit takes the list as it is; the answer is the list it keeps now.
     */
    public function updateAddresses(string $url, array $urls): array
    {
        $result = $this->request('POST', '/lms/v1/site/addresses', ['url' => $url, 'urls' => array_values($urls)]);
        $this->installation->setAddresses($url, $urls);
        return $result;
    }

    /**
     * Disconnect. With $keep Qwissit keeps rounds and progress of all learners of this site for 30 days and names
     * the day it deletes them (delete_after); without it Qwissit deletes them at once. Either way the transfer code
     * for licences (and, within the 30 days, the learning state) comes back. Without that answer nothing changes
     * here. If Qwissit closed this installation already, only this side is left to do.
     *
     * Deletions of persons not sent yet stay in the queue while Qwissit keeps the data: they go out after the next
     * connect (register). After "delete now" there is nothing left at Qwissit to delete.
     *
     * @return array{attempts: int, licenses: int, delete_after: string} delete_after Y-m-d, '' = deleted at once
     * @throws ApiError
     */
    public function disconnect(bool $keep = true): array
    {
        try {
            $answer = $this->request('POST', '/lms/v1/site/disconnect', $keep ? ['keep' => true] : []);
            // an older server ignores keep and deletes at once: then there is no delete_after
            $deleteAfter = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string)($answer['delete_after'] ?? '')) ? (string)$answer['delete_after'] : '';
        } catch (ApiError $e) {
            if ($e->codeName !== 'site_disconnected') {
                throw $e;
            }
            $answer = [];
            $deleteAfter = (string)$this->installation->setting('delete_after', '');
        }
        $settings = [
            'transfer' => (string)($answer['transfer'] ?? $this->installation->setting('transfer', '')),
            'delete_after' => $deleteAfter,
            'disconnected_at' => time(),
        ];
        if ($deleteAfter === '') {
            // everything of every learner is gone at Qwissit: nothing left to send
            $settings['delete_queue'] = [];
        }
        $this->installation->setSettings($settings);
        $this->installation->disconnect();
        return ['attempts' => (int)($answer['attempts'] ?? 0), 'licenses' => (int)($answer['licenses'] ?? 0), 'delete_after' => $deleteAfter];
    }

    /** Qwissit still keeps rounds and progress of this disconnected site: the day they go (Y-m-d), else ''. */
    public function keptUntil(): string
    {
        $until = (string)$this->installation->setting('delete_after', '');
        return !$this->installation->isConnected() && $until !== '' && $until >= date('Y-m-d') ? $until : '';
    }

    /** Pseudonym of a frontend user of this site. */
    public function learnerUser(int $userId): string
    {
        return hash_hmac('sha256', 'u:' . $userId, $this->installation->salt());
    }

    /** Pseudonym of a backend user who plays a preview without a frontend login (nothing of it is saved). */
    public function learnerEditor(int $beUserId): string
    {
        return hash_hmac('sha256', 'e:' . $beUserId, $this->installation->salt());
    }

    /** Pseudonym of a guest, from the random value of the guest cookie. */
    public function learnerGuest(string $random): string
    {
        return hash_hmac('sha256', 'g:' . $random, $this->installation->salt());
    }

    /** The catalogue in a language, kept for 10 minutes. @throws ApiError */
    public function catalog(string $lang, bool $fresh = false): array
    {
        $kept = $this->installation->cached('catalog_' . $lang);
        if (!$fresh && $kept !== null && $kept['t'] > time() - self::CATALOG_MINUTES * 60 && is_array($kept['data'])) {
            return $kept['data'];
        }
        $catalog = $this->request('GET', '/lms/v1/catalog?lang=' . rawurlencode($lang));
        $this->keepCatalog($lang, $catalog, $kept);
        return $catalog;
    }

    /**
     * Keep a new catalogue. If a set runs otherwise than in the kept one (a licence ended or came, a free offer
     * began or ended, without a step in the module), the pages with elements leave the page cache: they show the
     * old state until then.
     */
    private function keepCatalog(string $lang, array $catalog, ?array $kept): void
    {
        $this->installation->keep('catalog_' . $lang, $catalog);
        if ($kept !== null && is_array($kept['data'] ?? null) && PageCache::states($kept['data']) !== PageCache::states($catalog)) {
            PageCache::flushElementPages();
        }
    }

    /**
     * A catalogue for a page a visitor waits for: the kept one, else one call with the short timeout, else the last
     * copy of any age. Never throws.
     */
    public function pageCatalog(string $lang): array
    {
        $kept = $this->installation->cached('catalog_' . $lang);
        $copy = $kept !== null && is_array($kept['data']) ? $kept['data'] : null;
        if ($copy !== null && $kept['t'] > time() - self::CATALOG_MINUTES * 60) {
            return $copy;
        }
        $wait = $this->installation->cached('wait_' . $lang);
        // After a failed call, the copy serves for 5 minutes before Qwissit is asked again.
        if ($copy !== null && $wait !== null && $wait['t'] > time() - 300) {
            return $copy;
        }
        if ($this->isConnected()) {
            try {
                $catalog = $this->request('GET', '/lms/v1/catalog?lang=' . rawurlencode($lang), null, true, self::ROUND_TIMEOUT);
                $this->keepCatalog($lang, $catalog, $kept);
                return $catalog;
            } catch (ApiError $e) {
                $this->installation->keep('wait_' . $lang, 1);
            }
        }
        return $copy ?? [];
    }

    /** One set of a catalogue, with the key of its subject. */
    public static function findSet(array $catalog, int $setId): ?array
    {
        foreach ($catalog['subjects'] ?? [] as $subject) {
            foreach ($subject['sets'] ?? [] as $set) {
                if ((int)$set['id'] === $setId) {
                    return $set + ['subject' => $subject['key'] ?? ''];
                }
            }
        }
        return null;
    }

    public static function findCourse(?array $set, int $courseId): ?array
    {
        foreach ($set['courses'] ?? [] as $course) {
            if ((int)$course['id'] === $courseId) {
                return $course;
            }
        }
        return null;
    }

    /** "Your set is not there?": a suggestion for a new set. '' when sent, else a message. */
    public function suggest(string $wish, string $email, string $lang): string
    {
        $wish = trim(str_replace("\r\n", "\n", $wish));
        $email = trim($email);
        if (mb_strlen($wish) < 3 || mb_strlen($wish) > 1000) {
            return T::__('Please describe the set in 3 to 1000 characters.');
        }
        if ($email !== '' && !GeneralUtility::validEmail($email)) {
            return T::__('The e-mail address is not valid.');
        }
        try {
            $this->request('POST', '/lms/v1/suggest', ['wish' => $wish, 'email' => $email, 'lang' => $lang]);
        } catch (ApiError $e) {
            if ($e->codeName === 'rate_limited') {
                return T::__('Many suggestions came from this site today already. Please try again tomorrow.');
            }
            return T::f('The suggestion could not be sent: %s', $e->getMessage());
        }
        return '';
    }

    /**
     * Call the API.
     *
     * @param string $path with query, e.g. /lms/v1/catalog?lang=de
     * @return array decoded JSON answer
     * @throws ApiError
     */
    public function request(string $method, string $path, ?array $data = null, bool $signed = true, int $timeout = self::TIMEOUT): array
    {
        $method = strtoupper($method);
        $body = $data === null ? '' : (string)json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json', 'User-Agent' => 'Qwissit-TYPO3/' . self::version()];
        if ($signed) {
            if (!$this->isConnected()) {
                throw new ApiError('not_connected');
            }
            $headers += $this->sign($method, $path, $body);
        }
        $options = [
            'headers' => $headers,
            'timeout' => $timeout,
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'allow_redirects' => false,
            'http_errors' => false,
        ];
        if ($method === 'POST') {
            $options['body'] = $body;
        }
        try {
            $response = GeneralUtility::makeInstance(RequestFactory::class)->request(self::server() . $path, $method, $options);
        } catch (\Throwable $e) {
            throw new ApiError('unreachable', 0, substr(strip_tags($e->getMessage()), 0, 300));
        }
        $status = $response->getStatusCode();
        $json = json_decode((string)$response->getBody(), true);
        if (!is_array($json)) {
            throw new ApiError('unreachable', $status);
        }
        if ($status !== 200) {
            $message = is_string($json['message'] ?? null) ? strip_tags(substr($json['message'], 0, 300)) : '';
            $code = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($json['error'] ?? 'server')));
            throw new ApiError($code !== '' ? $code : 'server', $status, $message);
        }
        return $json;
    }

    /** Headers of a signed call. @return array<string,string> */
    public function sign(string $method, string $path, string $body, int $time = 0, string $nonce = ''): array
    {
        $time = (string)($time ?: time());
        $nonce = $nonce !== '' ? $nonce : bin2hex(random_bytes(16));
        $canonical = strtoupper($method) . "\n" . $path . "\n" . $time . "\n" . hash('sha256', $body) . "\n" . $nonce;
        return [
            'X-Qwissit-Site' => $this->installation->siteKey(),
            'X-Qwissit-Timestamp' => $time,
            'X-Qwissit-Nonce' => $nonce,
            'X-Qwissit-Signature' => hash_hmac('sha256', $canonical, $this->installation->secret()),
        ];
    }
}
