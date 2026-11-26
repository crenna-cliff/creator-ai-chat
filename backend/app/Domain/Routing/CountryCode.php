<?php

declare(strict_types=1);

namespace App\Domain\Routing;

/**
 * Coarse country codes only. Anything that is not a plain two-letter ISO code is ignored.
 */
final class CountryCode
{
    private const UNKNOWN = ['XX', 'T1', 'ZZ'];

    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $code = strtoupper(trim($value));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 && ! in_array($code, self::UNKNOWN, true) ? $code : null;
    }

    /**
     * The explicit region of a locale, such as AU in en-AU. A language-only locale has none.
     */
    public static function fromLocale(?string $locale): ?string
    {
        if ($locale === null) {
            return null;
        }

        foreach (array_slice(preg_split('/[-_]/', $locale) ?: [], 1) as $subtag) {
            if (preg_match('/^[A-Za-z]{2}$/', $subtag) === 1) {
                return self::normalize($subtag);
            }
        }

        return null;
    }
}
