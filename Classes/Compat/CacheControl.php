<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Keep a page out of the page cache for this one call (an editor or administrator sees hints other visitors do
 * not): from v13 the cache instruction of the request, before that set_no_cache() of the TypoScriptFrontendController
 * in the request attribute frontend.controller (v11, v12).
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
        $tsfe = $request ? $request->getAttribute('frontend.controller') : null;
        if (is_object($tsfe) && method_exists($tsfe, 'set_no_cache')) {
            // internal: with FE disableNoCacheParameter (often set) an external request would be ignored
            $tsfe->set_no_cache($reason, true);
        }
    }
}
