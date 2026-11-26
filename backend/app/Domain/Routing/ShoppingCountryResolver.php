<?php

declare(strict_types=1);

namespace App\Domain\Routing;

/**
 * Pure: signals in, never the request. The first usable signal wins:
 * the market asked for with this link, the fan's saved market, the location signal, then the locale's region.
 */
final class ShoppingCountryResolver
{
    public function resolve(?string $requested, ?string $saved, Origin $origin, ?string $locale): ShoppingCountry
    {
        $requestedCode = CountryCode::normalize($requested);

        if ($requestedCode !== null) {
            return new ShoppingCountry($requestedCode, ShoppingCountry::REQUESTED);
        }

        $savedCode = CountryCode::normalize($saved);

        if ($savedCode !== null) {
            return new ShoppingCountry($savedCode, ShoppingCountry::SAVED);
        }

        if ($origin->isLocationSignal()) {
            return new ShoppingCountry($origin->country, $origin->source);
        }

        $region = CountryCode::fromLocale($locale);

        return $region !== null ? new ShoppingCountry($region, Origin::LOCALE_REGION) : new ShoppingCountry(null, null);
    }
}
