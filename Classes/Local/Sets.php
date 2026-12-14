<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

/**
 * Own sets of this site (stage 2, tasks 6.x). STAGE-2 PLACEHOLDER: no own sets yet.
 */
final class Sets
{
    /** Whether the own set of an element exists. */
    public static function found(array $settings): bool
    {
        return false;
    }

    /** An own set in the shape of a set of the catalogue, in a language of the site. */
    public static function catalogSet(int $setId, int $languageId): ?array
    {
        return null;
    }

    /** @return list<array> own sets for the content element's choice */
    public static function all(): array
    {
        return [];
    }
}
