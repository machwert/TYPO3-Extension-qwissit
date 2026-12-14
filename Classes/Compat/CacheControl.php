<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Keep a page out of the page cache for this one call (an editor or administrator sees hints other visitors do
 * not): from v13 the cache instruction of the request, before that TypoScriptFrontendController::set_no_cache().
 */
final class CacheControl
{
    public static function disable(?ServerRequestInterface $request, string $reason): void
    {
        $instruction = $request ? $request->getAttribute('frontend.cache.instruction') : null;
        if (is_object($instruction) && method_exists($instruction, 'disableCache')) {
            $instruction->disableCache($reason);
            return;
        }
        $tsfe = $GLOBALS['TSFE'] ?? null;
        if (is_object($tsfe) && method_exists($tsfe, 'set_no_cache')) {
            $tsfe->set_no_cache($reason);
        }
    }
}
