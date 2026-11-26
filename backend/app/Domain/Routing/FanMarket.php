<?php

declare(strict_types=1);

namespace App\Domain\Routing;

use App\Models\Conversation;
use App\Models\FanPreference;
use App\Models\User;

/**
 * What a fan chooses about markets. A saved shopping country never touches the conversation's estimated origin.
 */
final class FanMarket
{
    public function __construct(private readonly OriginResolver $origins) {}

    /**
     * Applies to future shares only. A card already in the thread keeps its destination.
     */
    public function saveShoppingCountry(User $fan, ?string $country): void
    {
        FanPreference::query()->updateOrCreate(['user_id' => $fan->id], ['shopping_country' => $country]);
    }

    /**
     * The labelled demo fixture stands in for a trusted location signal. Clearing it returns to the locale's region.
     * A demo locale replaces the app locale that region is read from.
     */
    public function setDemoLocation(Conversation $conversation, ?string $country, ?string $locale = null): void
    {
        $locale ??= $conversation->locale;
        $origin = $country === null
            ? $this->origins->resolve(null, $locale)
            : new Origin($country, Origin::DEMO_FIXTURE);

        $conversation->update(['locale' => $locale, 'origin_country' => $origin->country, 'origin_country_source' => $origin->source]);
    }
}
