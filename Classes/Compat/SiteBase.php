<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Absolute address of a site: a base like "/" or "/schule/" (allowed in every version, common in v11 setups)
 * gets the scheme and host of the current request, as TYPO3 itself does when it builds links.
 */
final class SiteBase
{
    public static function of(Site $site, ?ServerRequestInterface $request = null): string
    {
        return self::absolute($site->getBase(), $request);
    }

    public static function ofDefaultLanguage(Site $site): string
    {
        return self::absolute($site->getDefaultLanguage()->getBase());
    }

    /**
     * The addresses Qwissit knows the site by (OpenSpec site-addresses): the main address (base of the site) and the
     * origins of its languages under a host of their own. Languages under a path of the same host (/de/) are no
     * address of their own. TYPO3 resolves baseVariants in the current context, so a staging copy sees its own.
     *
     * @return array{url: string, urls: list<string>}
     */
    public static function addresses(Site $site, ?ServerRequestInterface $request = null): array
    {
        $main = self::of($site, $request);
        $seen = [self::origin($main) => true];
        $urls = [];
        foreach ($site->getAllLanguages() as $language) {
            $origin = self::origin(self::absolute($language->getBase(), $request));
            if ($origin !== '' && !isset($seen[$origin])) {
                $seen[$origin] = true;
                $urls[] = $origin;
            }
        }
        return ['url' => $main, 'urls' => $urls];
    }

    /** scheme://host[:port] of an address in lower case, '' without a host */
    public static function origin(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $origin = strtolower(($parts['scheme'] ?? 'https') . '://' . $parts['host']);
        return isset($parts['port']) ? $origin . ':' . $parts['port'] : $origin;
    }

    /** Two address lists name the same addresses (trailing slash and case aside, any order) */
    public static function sameAddresses(array $a, array $b): bool
    {
        $norm = static function (array $list): array {
            $urls = array_map(static fn($u) => strtolower(rtrim((string)$u, '/')), (array)($list['urls'] ?? []));
            sort($urls);
            return [strtolower(rtrim((string)($list['url'] ?? ''), '/')), $urls];
        };
        return $norm($a) === $norm($b);
    }

    public static function absolute(UriInterface $base, ?ServerRequestInterface $request = null): string
    {
        if ($base->getHost() !== '') {
            return (string)($base->getScheme() === '' ? $base->withScheme('https') : $base);
        }
        $host = self::requestHost($request);
        return $host === '' ? '/' . ltrim((string)$base, '/') : rtrim($host, '/') . '/' . ltrim((string)$base, '/');
    }

    private static function requestHost(?ServerRequestInterface $request): string
    {
        $request = $request ?? ($GLOBALS['TYPO3_REQUEST'] ?? null);
        $params = $request instanceof ServerRequestInterface ? $request->getAttribute('normalizedParams') : null;
        if ($params instanceof NormalizedParams) {
            $host = $params->getRequestHost();
        } else {
            // No request (command line): the same values from the server variables, as getIndpEnv() did before v14.
            $host = NormalizedParams::createFromServerParams($_SERVER)->getRequestHost();
        }
        // Without a server name both give "http://" (command line of v11): that is no host, the base stays relative.
        return (string)parse_url($host, PHP_URL_HOST) !== '' ? $host : '';
    }
}
