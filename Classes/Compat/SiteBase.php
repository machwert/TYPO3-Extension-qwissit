<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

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
            // CLI without a request: getIndpEnv is deprecated in v14, so only below.
            $host = (new Typo3Version())->getMajorVersion() < 14 ? (string)GeneralUtility::getIndpEnv('TYPO3_REQUEST_HOST') : '';
        }
        // Without a server name both give "http://" (command line of v11): that is no host, the base stays relative.
        return (string)parse_url($host, PHP_URL_HOST) !== '' ? $host : '';
    }
}
