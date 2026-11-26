<?php

declare(strict_types=1);

namespace App\Domain\Offer;

use Illuminate\Support\Str;

/**
 * Pure: does a fan message show interest in a paid extra? A request for a free clip or a greeting does not.
 */
final class OfferInterestRule
{
    private const PATTERN = '/\b(packs?|paid|premium|bonus|exclusive|extras?|buy|purchase|unlock|upgrade)\b/';

    public function matches(string $text): bool
    {
        return preg_match(self::PATTERN, Str::lower(str_replace('’', "'", $text))) === 1;
    }
}
