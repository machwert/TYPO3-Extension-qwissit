<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Frontend\Mosaic;
use Makewert\Qwissit\Http\Proxy;
use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * The player page of a round of an own set, built on this site: the same page as the Qwissit server builds
 * (App\Lms\Player::play), with the player that comes with the extension (Resources/Public/Player/, a copy made by
 * Build/sync-player.sh). Its files are served under <site language>/_qwissit/p/local/…, so not one of them comes
 * from qwissit.com; the calls of the round go to the engine of this site.
 */
final class Player
{
    /** Paths of the files under <proxy>/local/ → file in Resources/Public/Player/. */
    public const FILES = [
        '#^/local/widget/v1/(qwissit-(?:widget|finale)\.js)$#D' => '$1',
        '#^/local/widget/v1/font/((?:Figtree-Regular|Figtree-SemiBold|BricolageGrotesque-Bold)\.ttf)$#D' => 'font/$1',
        '#^/local/pages-assets/(lms-player\.css)$#D' => '$1',
        '#^/local/audio/(widget-[a-z0-9-]+\.mp3)$#D' => 'audio/$1',
    ];
    public const TYPES = [
        'js' => 'text/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'ttf' => 'font/ttf',
        'mp3' => 'audio/mpeg',
    ];

    public static function dir(): string
    {
        return ExtensionManagementUtility::extPath('qwissit') . 'Resources/Public/Player/';
    }

    /** Hashes of the files of the player (manifest.json). @return array<string,string> */
    public static function manifest(): array
    {
        static $manifest = null;
        if ($manifest === null) {
            $data = json_decode((string)@file_get_contents(self::dir() . 'manifest.json'), true);
            $manifest = is_array($data) ? $data : [];
        }
        return $manifest;
    }

    /** The file of the player a path of the proxy names, or '' (only files of the manifest). */
    public static function file(string $path): string
    {
        if (str_contains($path, '..')) {
            return '';
        }
        foreach (self::FILES as $pattern => $target) {
            if (preg_match($pattern, $path)) {
                $file = (string)preg_replace($pattern, $target, $path);
                return isset(self::manifest()[$file]) ? $file : '';
            }
        }
        return '';
    }

    /** A file of the player. */
    public static function sendFile(string $file, string $version): ResponseInterface
    {
        $path = self::dir() . $file;
        if ($file === '' || !is_file($path)) {
            return Proxy::plain(404, 'Not found');
        }
        $headers = Proxy::ownHeaders('/local/' . $file) + [
            'Content-Type' => self::TYPES[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            // With the hash of the file in its address it never changes; fonts and sounds come without one.
            'Cache-Control' => 'public, max-age=' . ($version !== '' ? '31536000, immutable' : '86400'),
            'Content-Length' => (string)filesize($path),
        ];
        return new Response(new Stream($path, 'rb'), 200, $headers);
    }

    /** Origin of this site (scheme, host, port), the only one that may frame the player and get its messages. */
    public static function origin(Env $env): string
    {
        $uri = $env->request->getUri();
        $port = $uri->getPort();
        return $uri->getScheme() . '://' . $uri->getHost() . ($port !== null ? ':' . $port : '');
    }

    /**
     * Headers of the page: as App\Lms\Player::headers, with "sandbox" – the player stays closed off from this site,
     * also when its address is opened outside the element. Pictures come from the file list of this site.
     *
     * @return array<string,string>
     */
    public static function headers(?Env $env = null): array
    {
        $env = $env ?? Env::current();
        $origin = $env !== null ? self::origin($env) : '';
        $self = "'self'" . ($origin !== '' ? ' ' . $origin : '');
        return [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
            'Content-Security-Policy' => "default-src 'none'; script-src $self; style-src $self 'unsafe-inline'; img-src $self data:; "
                . "font-src $self; connect-src $self; media-src $self; base-uri 'none'; form-action 'none'; frame-ancestors " . ($origin !== '' ? $origin : "'self'") . '; sandbox ' . Block::SANDBOX,
        ];
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * The player page of a start token (POST <proxy>/lms/v1/play), or a hint.
     *
     * @return array{0:int,1:string} status, HTML
     */
    public static function page(Env $env, string $token, string $theme, bool $review, string $accent = ''): array
    {
        try {
            $play = Engine::play($env, $token);
        } catch (LocalError $e) {
            return [$e->status, self::notice($env, $e->codeName)];
        }
        $round = $play['round'];
        $set = $play['set'] ?: ['name' => 'Qwissit'];
        $lang = Engine::lang($env, $round['language']);
        $theme = in_array($theme, ['light', 'dark', 'auto'], true) ? $theme : 'light';
        $bg = Block::background($env);
        $base = $env->proxyBase();
        $files = self::manifest();
        $title = $play['course'] ? (string)$play['course']['name'] : (string)$set['name'];
        $attrs = [
            'data-qwissit-widget' => '',
            'data-mode' => 'lms',
            'data-font' => 'qwissit',
            'data-lang' => $lang,
            'data-locale' => $lang,
            'data-theme' => $theme,
            'data-session' => $play['session'],
            'data-origin' => self::origin($env),
            // The element shows the name of the course right above: no badge with it.
            'data-badge' => '0',
            // The board in the colour of the set (or the tile colour of the site), as the mosaics of the element.
            'data-color' => Mosaic::color($play['set'] ?: null),
            'data-api' => $base . 'lms/v1/',
            'data-title' => $title,
        ];
        if ($review) {
            $attrs['data-review'] = '1';
        }
        if ($bg !== '') {
            $attrs['data-bg'] = $bg;
        }
        if (preg_match('/^#[0-9a-fA-F]{6}$/D', $accent)) {
            $attrs['data-accent'] = $accent;
        }
        $div = '';
        foreach ($attrs as $name => $value) {
            $div .= ' ' . $name . ($value === '' ? '' : '="' . self::e((string)$value) . '"');
        }
        $html = '<!DOCTYPE html><html lang="' . self::e($lang) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . self::e($title) . '</title><link rel="stylesheet" href="' . self::e($base . 'local/pages-assets/lms-player.css?v=l' . ($files['lms-player.css'] ?? '0')) . '"></head>'
            . '<body class="theme-' . self::e($theme) . '"' . ($bg !== '' ? ' style="background:' . self::e($bg) . '"' : '') . '>'
            . '<div' . $div . '></div>'
            . '<script src="' . self::e($base . 'local/widget/v1/qwissit-widget.js?v=l' . ($files['qwissit-widget.js'] ?? '0')) . '"></script></body></html>';
        return [200, $html];
    }

    /** A hint instead of the player (used, expired or unknown start token). */
    public static function notice(Env $env, string $code): string
    {
        $text = $code === 'token_expired'
            ? T::__('The start has expired. Please reload the page.')
            : T::__('This round was already opened or is not valid. Please reload the page.');
        return '<!DOCTYPE html><html lang="' . self::e($env->langCode) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Qwissit</title>'
            . '<link rel="stylesheet" href="' . self::e($env->proxyBase() . 'local/pages-assets/lms-player.css?v=l' . (self::manifest()['lms-player.css'] ?? '0')) . '"></head>'
            . '<body class="theme-light"><main class="lms-notice" data-error="' . self::e($code) . '"><p>' . self::e($text) . '</p></main></body></html>';
    }

    /** Answer a call of a local round (POST <proxy>/lms/v1/question|answer|pause) as JSON. */
    public static function call(Env $env, string $path, array $data): ResponseInterface
    {
        $session = (string)($data['session'] ?? '');
        try {
            // Exams whose time ran out end at every call as well, not only by the command.
            if ($path === '/lms/v1/question') {
                $answer = Engine::question($env, $session, !empty($data['mosaic']));
            } elseif ($path === '/lms/v1/answer') {
                $answer = Engine::answer($env, $session, (int)($data['question'] ?? 0), is_array($data['answers'] ?? null) ? $data['answers'] : []);
            } elseif ($path === '/lms/v1/pause') {
                $answer = Engine::pause($env, $session, !empty($data['paused']));
            } else {
                throw new LocalError(404, 'not_found', 'Unknown API path');
            }
            $status = 200;
        } catch (LocalError $e) {
            $answer = $e->body();
            $status = $e->status;
        }
        $stream = new Stream('php://temp', 'rw+');
        $stream->write((string)json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $stream->rewind();
        return new Response($stream, $status, Proxy::ownHeaders($path) + ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
