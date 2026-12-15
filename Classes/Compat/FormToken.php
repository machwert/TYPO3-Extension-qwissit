<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\FormProtection\AbstractFormProtection;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/** CSRF tokens of the forms of the module: FormProtectionFactory::get() in v11, createFromRequest() from v12. */
final class FormToken
{
    private static function protection(ServerRequestInterface $request): AbstractFormProtection
    {
        // In v11 the factory is static with a private constructor: no instance there.
        if (!method_exists(FormProtectionFactory::class, 'createFromRequest')) {
            // v11 only (guarded above).
            // @extensionScannerIgnoreLine
            return FormProtectionFactory::get();
        }
        return GeneralUtility::makeInstance(FormProtectionFactory::class)->createFromRequest($request);
    }

    public static function generate(ServerRequestInterface $request, string $action): string
    {
        $protection = self::protection($request);
        $token = $protection->generateToken('qwissit', $action);
        $protection->persistSessionToken();
        return $token;
    }

    public static function valid(ServerRequestInterface $request, string $action, string $token): bool
    {
        return $token !== '' && self::protection($request)->validateToken($token, 'qwissit', $action);
    }
}
