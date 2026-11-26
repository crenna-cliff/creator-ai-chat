<?php

declare(strict_types=1);

namespace App\Domain\Routing;

/**
 * Pure: a trusted country signal first, then the explicit region of the app locale, otherwise unknown.
 */
final class OriginResolver
{
    public function resolve(?string $trustedCountry, ?string $locale): Origin
    {
        $trusted = CountryCode::normalize($trustedCountry);

        if ($trusted !== null) {
            return new Origin($trusted, Origin::TRUSTED_LOCATION);
        }

        $region = CountryCode::fromLocale($locale);

        return $region !== null ? new Origin($region, Origin::LOCALE_REGION) : new Origin(null, null);
    }
}
