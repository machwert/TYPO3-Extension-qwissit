<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

use Makewert\Qwissit\Service\Env;
use Makewert\Qwissit\Service\T;

/** Rounds of own sets on this site (stage 2). STAGE-2 PLACEHOLDER: only the token check. */
final class Engine
{
    public const PREFIX = 'l1.';

    public static function isLocal(string $token): bool
    {
        return str_starts_with($token, self::PREFIX);
    }

    public static function launch(Env $env, array $settings, array $body): array
    {
        throw new LocalError('own sets are not available yet');
    }

    public static function confirm(Env $env, string $activity, string $learner, string $token): array
    {
        return ['saved' => false, 'grade' => 0, 'message' => T::__('The result could not be read.'), 'mode' => ''];
    }

    public static function forgetLearner(int $installation, string $learner): int
    {
        return 0;
    }
}
