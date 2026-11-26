<?php

declare(strict_types=1);

namespace App\Domain\Offer;

use Illuminate\Support\Str;

/**
 * Pure: does a fan message say they want free content only? Once said, the conversation never gets an offer.
 */
final class FreeContentRule
{
    private const PATTERN = '/\b(free (clips?|content|videos?|stuff|only|ones?|links?)|only free|just free|(no|not) (paid|pay|paying|buy|buying|purchases?|purchasing)|don\'?t (want|need) to (pay|buy)|without (paying|buying)|nothing paid|keep it free)\b/';

    public function matches(string $text): bool
    {
        return preg_match(self::PATTERN, Str::lower(str_replace('’', "'", $text))) === 1;
    }
}
