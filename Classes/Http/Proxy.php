<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Http;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Frontend\Renderer;
use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Local\Player;
use Makewert\Qwissit\Service\Env;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Passes fixed addresses of the Qwissit server through this site: the player, the learning page, their files and
 * the calls of a round (<site language>/_qwissit/p/<path>). The visitor's browser never connects to qwissit.com.
 * Same rules as the proxy of the WordPress plugin.
 */
final class Proxy
{
    public const GET = [
        '#^/widget/v1/qwissit-(widget|finale)\.js$#D',
        '#^/widget/v1/font/[A-Za-z-]+\.ttf$#D',
        '#^/pages-assets/[A-Za-z0-9_-]+\.(css|js)$#D',
        '#^/pages-assets/fonts/[A-Za-z0-9_-]+\.(ttf|woff2)$#D',
        '#^/question-images/[A-Za-z0-9_./-]+\.(svg|png|jpe?g|webp|gif)$#D',
        '#^/audio/[A-Za-z0-9_.-]+\.(mp3|json)$#D',
    ];
    public const POST_JSON = ['/lms/v1/question', '/lms/v1/answer', '/lms/v1/pause', '/lms/v1/report'];
    public const POST_LEARNING = '/lms/v1/learning';
    public const POST_PLAY = '/lms/v1/play';
    public const HEADERS = ['content-type', 'cache-control', 'content-security-policy', 'content-range', 'accept-ranges', 'last-modified', 'etag'];
    public const IMAGE_CSP = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
    /** Files and JSON answers opened on their own run nothing and have no origin (no effect on a file a page loads). */
    public const FILE_CSP = "default-src 'none'; sandbox";
    /** The type of a file comes from its ending, never from the answer of Qwissit. */
    public const TYPES = [
        'js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'json' => 'application/json; charset=utf-8',
        'ttf' => 'font/ttf', 'woff2' => 'font/woff2', 'mp3' => 'audio/mpeg',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif',
    ];
    public const KEPT = '#^/(widget/v1|pages-assets|question-images)/#';
    public const FONTS = '#^/(widget/v1/font|pages-assets/fonts)/#';
    public const FONT_TTL = 86400;
    public const KEPT_MAX = 1048576;
    public const MAX_BODY = 65536;
    public const CALL_TIMEOUT = 8;
    public const FILE_TIMEOUT = 20;
    public const AUDIO_TIMEOUT = 120;
    public const AUDIO_FIXED = '#^/audio/lernseite-[0-9]+-[a-z]{2}-[0-9a-f]{12}-[A-Za-z0-9]+\.(mp3|json)$#D';
    public const AUDIO_TTL = 86400;
    /** Audio files this site fetches from Qwissit per address and hour (kept files are always sent). */
    public const AUDIO_PER_HOUR = 40;
    /** Bytes of kept audio; beyond them the files fetched longest ago go. */
    public const AUDIO_MAX_BYTES = 314572800;
    /** Largest audio file that is fetched. */
    public const AUDIO_MAX_FILE = 33554432;

    private Env $env;

    public function __construct(Env $env)
    {
        $this->env = $env;
    }

    public static function allowed(string $method, string $path): bool
    {
        if ($path === '' || str_contains($path, '..') || str_contains($path, '//')) {
            return false;
        }
        // The player of own sets that comes with the extension: only its own files.
        if (str_starts_with($path, '/local/')) {
            return ($method === 'GET' || $method === 'HEAD') && Player::file($path) !== '';
        }
        if ($method === 'POST') {
            return in_array($path, self::POST_JSON, true) || $path === self::POST_LEARNING || $path === self::POST_PLAY;
        }
        if ($method === 'OPTIONS') {
            return in_array($path, self::POST_JSON, true);
        }
        if ($method === 'GET' || $method === 'HEAD') {
            foreach (self::GET as $pattern) {
                if (preg_match($pattern, $path)) {
                    return true;
                }
            }
        }
        return false;
    }

    public function handle(string $method, string $path): ResponseInterface
    {
        $request = $this->env->request;
        $version = (string)($request->getQueryParams()['v'] ?? '');
        $version = preg_match('/^[A-Za-z0-9]{1,64}$/D', $version) ? $version : '';
        if (!self::allowed($method, $path)) {
            return self::plain(404, 'Not found');
        }
        if ($method === 'OPTIONS') {
            return (new Response('php://temp', 204))
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withHeader('Access-Control-Allow-Methods', 'POST')
                ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Accept')
                ->withHeader('Access-Control-Max-Age', '86400');
        }
        if (str_starts_with($path, '/local/')) {
            return self::cors(Player::sendFile(Player::file($path), $version));
        }
        $post = (array)($request->getParsedBody() ?? []);
        $local = $path === self::POST_PLAY ? preg_replace('/[^A-Za-z0-9._-]/', '', (string)($post['token'] ?? '')) : '';
        if (Engine::isLocal((string)$local)) {
            [$status, $html] = Player::page($this->env, (string)$local, (string)($post['theme'] ?? 'light'), !empty($post['review']), (string)($post['accent'] ?? ''));
            return $this->send($status, Player::headers($this->env), $html, $path);
        }
        if (!$this->env->client->isConnected() && !in_array($path, self::POST_JSON, true)) {
            return self::plain(404, 'Not found');
        }
        $url = Client::server() . $path . ($method === 'GET' && $version !== '' ? '?v=' . $version : '');
        if ($method === 'GET' && str_starts_with($path, '/audio/')) {
            return $this->audio($path, $url);
        }
        $options = [
            'timeout' => $method === 'GET' ? self::FILE_TIMEOUT : self::CALL_TIMEOUT,
            'connect_timeout' => Client::CONNECT_TIMEOUT,
            'allow_redirects' => false,
            'http_errors' => false,
            'headers' => ['User-Agent' => 'Qwissit-TYPO3/' . Client::version()],
        ];
        $key = '';
        $cache = GeneralUtility::makeInstance(CacheManager::class)->getCache('qwissit');
        if ($method === 'GET' || $method === 'HEAD') {
            $method = 'GET';
            $range = $request->getHeaderLine('Range');
            if (preg_match('/^bytes=\d*-\d*$/D', $range)) {
                $options['headers']['Range'] = $range;
            } elseif (self::keeps($path, $version)) {
                // One copy per file: a request with another version replaces it instead of adding one.
                $key = 'pf_' . sha1($path);
                $kept = $cache->get($key);
                if (is_array($kept) && ($kept['version'] ?? null) === $version) {
                    return $this->send(200, (array)$kept['headers'], (string)base64_decode((string)$kept['body']), $path);
                }
            }
        } elseif ($path === self::POST_LEARNING || $path === self::POST_PLAY) {
            $theme = (string)($post['theme'] ?? 'light');
            $fields = [
                'token' => preg_replace('/[^A-Za-z0-9_-]/', '', (string)($post['token'] ?? '')),
                'theme' => in_array($theme, ['light', 'dark', 'auto'], true) ? $theme : 'light',
                // Background of the site's setting; never taken from the form.
                'bg' => Block::background($this->env),
                // The path of this proxy is part of the signed start; a "base" of the form is never passed on.
                'base' => $this->env->proxyBase(),
            ];
            if ($path === self::POST_LEARNING) {
                // the read-aloud button of the learning page in the accent colour of the site
                $fields['accent'] = Renderer::chosenColor('accentColor') ?: '#e8b04b';
            }
            if ($path === self::POST_PLAY) {
                $fields['review'] = !empty($post['review']) ? '1' : '';
                $fields['report'] = '1';
                // the accent colour of the element (setting of the site or the site's CSS): a plain colour only
                $accent = (string)($post['accent'] ?? '');
                if (preg_match('/^#[0-9a-fA-F]{6}$/D', $accent)) {
                    $fields['accent'] = $accent;
                }
                // the board of the round in the tile colour of the site (none = the colour of the set)
                if (Renderer::chosenColor('tileColor') !== '') {
                    $fields['color'] = Renderer::chosenColor('tileColor');
                }
            }
            $options['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
            $options['body'] = http_build_query($fields, '', '&');
        } else {
            $data = (string)$request->getBody();
            $json = strlen($data) <= self::MAX_BODY ? json_decode($data, true) : null;
            if (!is_array($json)) {
                return self::plain(400, 'Bad request');
            }
            // Only the known fields of the call, each sanitized: nothing else is passed on.
            $call = self::cleanCall($path, $json);
            if ($call['session'] === '') {
                return self::plain(400, 'Bad request');
            }
            if (Engine::isLocal($call['session'])) {
                return self::cors(Player::call($this->env, $path, $call));
            }
            if (!$this->env->client->isConnected()) {
                return self::plain(404, 'Not found');
            }
            $options['headers']['Content-Type'] = 'application/json';
            $options['headers']['Accept'] = 'application/json';
            $options['body'] = (string)json_encode($call, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        try {
            $response = GeneralUtility::makeInstance(RequestFactory::class)->request($url, $method, $options);
        } catch (\Throwable $e) {
            return self::plain(502, 'Qwissit not reachable');
        }
        $status = $response->getStatusCode();
        $body = (string)$response->getBody();
        $passed = [];
        foreach ($response->getHeaders() as $name => $values) {
            if (in_array(strtolower((string)$name), self::HEADERS, true)) {
                $passed[(string)$name] = (string)end($values);
            }
        }
        if ($key !== '' && $status === 200 && strlen($body) <= self::KEPT_MAX) {
            $cache->set($key, ['version' => $version, 'headers' => $passed, 'body' => base64_encode($body)], [], $version !== '' ? 30 * 86400 : self::FONT_TTL);
        }
        return $this->send($status, $passed, $body, $path);
    }

    /**
     * The JSON call of a round, reduced to the fields of its path and sanitized field by field (same rules as the
     * WordPress plugin). Always with "session": a signed token or ''.
     */
    public static function cleanCall(string $path, array $call): array
    {
        $session = is_string($call['session'] ?? null) ? $call['session'] : '';
        $clean = [
            'session' => strlen($session) <= 4000 && preg_match('/^[A-Za-z0-9._-]+$/D', $session) ? $session : '',
        ];
        switch ($path) {
            case '/lms/v1/question':
                if (!empty($call['mosaic'])) {
                    $clean['mosaic'] = 1;
                }
                break;
            case '/lms/v1/answer':
                $clean['question'] = self::positive($call['question'] ?? 0);
                $answers = is_array($call['answers'] ?? null) ? array_slice(array_values($call['answers']), 0, 20) : [];
                $clean['answers'] = [];
                foreach ($answers as $answer) {
                    // Numbers of answers only: positive integers.
                    if (self::positive($answer) > 0) {
                        $clean['answers'][] = self::positive($answer);
                    }
                }
                break;
            case '/lms/v1/pause':
                $clean['paused'] = !empty($call['paused']);
                break;
            case '/lms/v1/report':
                $reason = is_string($call['reason'] ?? null) ? $call['reason'] : '';
                $message = is_string($call['message'] ?? null) ? $call['message'] : '';
                // Plain text: no tags, no control characters except line breaks, at most 1000 characters.
                $message = (string)preg_replace('/[^\P{C}\n]+/u', '', strip_tags(str_replace("\r\n", "\n", $message)));
                $clean['question'] = self::positive($call['question'] ?? 0);
                $clean['reason'] = in_array($reason, ['answer', 'unclear', 'typo', 'other'], true) ? $reason : '';
                $clean['message'] = mb_substr(trim($message), 0, 1000);
                break;
        }
        return $clean;
    }

    /** A positive integer from JSON (number or digits), else 0. */
    private static function positive($value): int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $value = (int)$value;
            return $value > 0 && $value <= 4294967295 ? $value : 0;
        }
        return 0;
    }

    public static function keeps(string $path, string $version): bool
    {
        return ($version !== '' && preg_match(self::KEPT, $path)) || preg_match(self::FONTS, $path);
    }

    /** Folder of the kept audio, outside the public folder. */
    public static function audioDir(): string
    {
        $dir = Environment::getVarPath() . '/qwissit-audio';
        if (!is_dir($dir)) {
            GeneralUtility::mkdir_deep($dir);
        }
        return $dir;
    }

    private function audio(string $path, string $url): ResponseInterface
    {
        $fixed = (bool)preg_match(self::AUDIO_FIXED, $path);
        $file = self::audioDir() . '/' . substr(hash_hmac('sha256', $path, $this->env->client->installation()->salt()), 0, 40);
        $time = @filemtime($file);
        if ($time === false || (!$fixed && $time < time() - self::AUDIO_TTL)) {
            // Fetching costs time and space of this site: only so often per address, and the folder stays bounded.
            if (!$this->audioFetchAllowed()) {
                return self::plain(429, 'Too many requests')->withHeader('Retry-After', '3600');
            }
            self::audioRoom(self::audioMaxBytes());
            $part = $file . '.' . getmypid() . '.part';
            try {
                $response = GeneralUtility::makeInstance(RequestFactory::class)->request($url, 'GET', [
                    'timeout' => self::AUDIO_TIMEOUT,
                    'connect_timeout' => Client::CONNECT_TIMEOUT,
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'sink' => $part,
                    // A file larger than the limit is not taken: the transfer stops.
                    'progress' => static function ($total, $loaded): void {
                        if ((int)$total > self::AUDIO_MAX_FILE || (int)$loaded > self::AUDIO_MAX_FILE) {
                            throw new \RuntimeException('Audio file too large', 1766080001);
                        }
                    },
                ]);
                $status = $response->getStatusCode();
                clearstatcache(true, $part);
                if ($status === 200 && (int)@filesize($part) > self::AUDIO_MAX_FILE) {
                    $status = 0;
                }
            } catch (\Throwable $e) {
                $status = 0;
            }
            if ($status !== 200 || !@rename($part, $file)) {
                @unlink($part);
                return self::plain($status === 404 ? 404 : 502, $status === 404 ? 'Not found' : 'Qwissit not reachable');
            }
        }
        $size = (int)filesize($file);
        $start = 0;
        $end = $size - 1;
        $status = 200;
        $headers = self::ownHeaders($path) + [
            'Content-Type' => str_ends_with($path, '.json') ? 'application/json' : 'audio/mpeg',
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'public, max-age=' . ($fixed ? '31536000, immutable' : self::AUDIO_TTL),
            'Access-Control-Allow-Origin' => '*',
        ];
        if (preg_match('/^bytes=(\d*)-(\d*)$/D', $this->env->request->getHeaderLine('Range'), $m) && $size > 0) {
            $start = $m[1] === '' ? max(0, $size - (int)$m[2]) : (int)$m[1];
            $end = $m[1] === '' || $m[2] === '' ? $end : min($end, (int)$m[2]);
            if ($start > $end) {
                return self::plain(416, 'Range not satisfiable')->withHeader('Content-Range', 'bytes */' . $size);
            }
            $status = 206;
            $headers['Content-Range'] = 'bytes ' . $start . '-' . $end . '/' . $size;
        }
        $stream = new Stream('php://temp', 'rw+');
        $handle = fopen($file, 'rb');
        fseek($handle, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($handle)) {
            $chunk = (string)fread($handle, min(65536, $left));
            $left -= strlen($chunk);
            $stream->write($chunk);
        }
        fclose($handle);
        $stream->rewind();
        $headers['Content-Length'] = (string)($end - $start + 1);
        return new Response($stream, $status, $headers);
    }

    /** Whether this visitor may make the site fetch one more audio file from Qwissit. */
    public function audioFetchAllowed(): bool
    {
        // 0 switches the limit off
        $limit = (int)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioPerHour'] ?? self::AUDIO_PER_HOUR);
        if ($limit <= 0) {
            return true;
        }
        $cache = GeneralUtility::makeInstance(CacheManager::class)->getCache('qwissit');
        $key = 'audio_' . substr(hash_hmac('sha256', $this->env->clientIp() . '|' . gmdate('YmdH'), $this->env->client->installation()->salt()), 0, 20);
        $count = (int)$cache->get($key);
        if ($count >= $limit) {
            return false;
        }
        $cache->set($key, $count + 1, [], 3600);
        return true;
    }

    public static function audioMaxBytes(): int
    {
        return max(0, (int)($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['qwissit']['audioMaxBytes'] ?? self::AUDIO_MAX_BYTES));
    }

    /**
     * Keep the folder of the audio bounded: beyond the limit the files fetched longest ago go (they are fetched again
     * when asked for). Returns the number of files removed.
     */
    public static function audioRoom(int $max, ?string $dir = null): int
    {
        $files = [];
        $sum = 0;
        foreach (glob(($dir ?? self::audioDir()) . '/*') ?: [] as $file) {
            if (str_ends_with($file, '.part') || !is_file($file)) {
                continue;
            }
            $size = (int)filesize($file);
            $sum += $size;
            $files[$file] = [(int)filemtime($file), $size];
        }
        if ($sum <= $max) {
            return 0;
        }
        uasort($files, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $removed = 0;
        foreach ($files as $file => $one) {
            if ($sum <= $max) {
                break;
            }
            @unlink($file);
            $sum -= $one[1];
            ++$removed;
        }
        return $removed;
    }

    /** Remove kept audio older than 30 days. */
    public static function cleanAudio(): int
    {
        $removed = 0;
        foreach (glob(self::audioDir() . '/*') ?: [] as $file) {
            $time = @filemtime($file);
            $keep = str_ends_with($file, '.part') ? 86400 : 30 * 86400;
            if ($time !== false && $time < time() - $keep) {
                @unlink($file);
                ++$removed;
            }
        }
        return $removed;
    }

    public static function ownHeaders(string $path): array
    {
        $headers = ['Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex'];
        if (str_starts_with($path, '/question-images/')) {
            $headers['Content-Security-Policy'] = self::IMAGE_CSP;
        } elseif (self::typeOf($path) !== '') {
            $headers['Content-Security-Policy'] = self::FILE_CSP;
        }
        return $headers;
    }

    /** The content type this site sets itself: of a file by its ending, JSON for the calls of a round; '' for pages. */
    public static function typeOf(string $path): string
    {
        if (in_array($path, self::POST_JSON, true)) {
            return self::TYPES['json'];
        }
        return self::isFramePage($path) ? '' : (self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? '');
    }

    public static function isFramePage(string $path): bool
    {
        return $path === self::POST_PLAY || $path === self::POST_LEARNING;
    }

    /**
     * Headers of an answer: this site's own and those of Qwissit. Player and learning page stay closed off from
     * this site even outside the frame of an element: the policy "sandbox" gives them an origin of their own.
     */
    public static function headersFor(string $path, array $passed): array
    {
        $headers = self::ownHeaders($path);
        $policy = $headers['Content-Security-Policy'] ?? '';
        $type = self::typeOf($path);
        foreach ($passed as $name => $value) {
            if (strcasecmp((string)$name, 'Content-Security-Policy') === 0) {
                $policy = $policy !== '' ? $policy : (string)$value;
                continue;
            }
            if ($type !== '' && strcasecmp((string)$name, 'Content-Type') === 0) {
                continue;
            }
            $headers[(string)$name] = (string)$value;
        }
        if ($type !== '') {
            $headers['Content-Type'] = $type;
        }
        if (self::isFramePage($path) && !preg_match('/(^|;)\s*sandbox(\s|;|$)/i', $policy)) {
            $policy = (trim($policy) !== '' ? rtrim(trim($policy), ';') . '; ' : '') . 'sandbox ' . Block::SANDBOX;
        }
        unset($headers['Content-Security-Policy']);
        if ($policy !== '') {
            $headers['Content-Security-Policy'] = $policy;
        }
        return $headers;
    }

    private function send(int $status, array $passed, string $body, string $path): ResponseInterface
    {
        $stream = new Stream('php://temp', 'rw+');
        $stream->write($body);
        $stream->rewind();
        return self::cors(new Response($stream, $status, self::headersFor($path, $passed)));
    }

    /** The player and the learning page run in sandboxed frames (origin "null"): their calls need this. */
    private static function cors(ResponseInterface $response): ResponseInterface
    {
        return $response->withHeader('Access-Control-Allow-Origin', '*');
    }

    public static function plain(int $status, string $text): ResponseInterface
    {
        $stream = new Stream('php://temp', 'rw+');
        $stream->write($text);
        $stream->rewind();
        return new Response($stream, $status, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
    }
}
