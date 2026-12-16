<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/** Addresses of the backend module "Qwissit" (also from the frontend, for the notes of administrators). */
final class Links
{
    public const ROUTE = 'web_qwissit';

    public static function module(array $params = [], bool $absolute = false): string
    {
        try {
            return (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute(self::ROUTE, $params, $absolute ? UriBuilder::ABSOLUTE_URL : UriBuilder::ABSOLUTE_PATH);
        } catch (\Throwable $e) {
            // In the frontend the routes of the backend may not be known: the path of the module (TYPO3 12+).
            return '/typo3/module/web/qwissit' . ($params ? '?' . http_build_query($params) : '');
        }
    }

    /**
     * A link to the module for a page outside the backend (frontend, the purchase page of Qwissit after PayPal):
     * without the token of the route. The token belongs to the
     * session of the backend, one made in the frontend would not match and the backend would drop the target (login
     * page). Without a token TYPO3 opens the module with these parameters after the login, or at once when the
     * administrator is logged in already.
     */
    public static function fromFrontend(array $params = [], bool $absolute = false): string
    {
        $url = self::module($params, $absolute);
        $parts = explode('?', $url, 2);
        if (count($parts) < 2) {
            return $url;
        }
        parse_str($parts[1], $query);
        unset($query['token']);
        return $parts[0] . ($query ? '?' . http_build_query($query) : '');
    }
}
