<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Domain\Routing\OriginResolver;
use App\Models\Conversation;
use App\Models\User;

final class StartConversation
{
    public function __construct(private readonly OriginResolver $origins) {}

    /**
     * Gets the fan's own conversation with the creator, or creates it with the origin the request signals.
     */
    public function handle(User $fan, User $creator, string $locale, ?string $trustedCountry): Conversation
    {
        $origin = $this->origins->resolve($trustedCountry, $locale);

        return Conversation::query()->firstOrCreate(
            ['fan_id' => $fan->id, 'creator_id' => $creator->id],
            ['locale' => $locale, 'origin_country' => $origin->country, 'origin_country_source' => $origin->source],
        );
    }
}
