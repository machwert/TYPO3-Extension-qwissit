<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/** FlexForm XML as array: FlexFormTools from v14, before that FlexFormService (an alias of FlexFormTools in v14). */
final class FlexForm
{
    public static function toArray(string $xml): array
    {
        if (method_exists(FlexFormTools::class, 'convertFlexFormContentToArray')) {
            return GeneralUtility::makeInstance(FlexFormTools::class)->convertFlexFormContentToArray($xml);
        }
        // v11–v13 only (guarded above).
        // @extensionScannerIgnoreLine
        return GeneralUtility::makeInstance(\TYPO3\CMS\Core\Service\FlexFormService::class)->convertFlexFormContentToArray($xml);
    }
}
