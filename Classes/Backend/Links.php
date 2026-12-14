<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/** Addresses of the backend module "Qwissit" (also from the frontend, for the notes of administrators). */
final class Links
{
    public const ROUTE = 'web_qwissit';

    public static function module(array $params = []): string
    {
        try {
            return (string)GeneralUtility::makeInstance(UriBuilder::class)->buildUriFromRoute(self::ROUTE, $params);
        } catch (\Throwable $e) {
            // In the frontend the routes of the backend may not be known: the path of the module (TYPO3 12+).
            return '/typo3/module/web/qwissit' . ($params ? '?' . http_build_query($params) : '');
        }
    }
}
