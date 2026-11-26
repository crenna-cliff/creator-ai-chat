<?php

declare(strict_types=1);

namespace App\Domain\Routing;

use App\Enums\EventType;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\FanPreference;
use App\Models\Message;
use App\Models\PublicLinkShare;

final class ShareCard
{
    public function __construct(
        private readonly CardResolver $resolver,
        private readonly ShoppingCountryResolver $shopping,
    ) {}

    /**
     * Must run inside the transaction that saves the message. The destination chosen here is stored with the share,
     * so a later change of market or location never rewrites a card already in the thread.
     */
    public function handle(Conversation $conversation, Message $message, string $cardId, ?string $requestedCountry = null): PublicLinkShare
    {
        $origin = new Origin($conversation->origin_country, $conversation->origin_country_source);
        $saved = FanPreference::query()->where('user_id', $conversation->fan_id)->value('shopping_country');

        $country = $this->shopping->resolve($requestedCountry, is_string($saved) ? $saved : null, $origin, $conversation->locale);
        $card = $this->resolver->resolve($cardId, $country, $this->unavailable());

        $share = PublicLinkShare::query()->create([
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
            'card_id' => $card->cardId,
            'origin_country' => $origin->country,
            'origin_country_source' => $origin->source,
            'resolved_country' => $country->country,
            'resolved_country_source' => $country->source,
            'marketplace_country' => $card->marketplaceCountry,
            'title' => $card->title,
            'description' => $card->description,
            'link_label' => $card->linkLabel,
            'destination_url' => $card->url,
            'original_creator_url' => $card->originalCreatorUrl,
            'shared_at' => now(),
        ]);

        Event::record(
            EventType::PublicLinkShare,
            "share:{$share->id}",
            $conversation->id,
            [
                'share_id' => $share->id,
                'message_id' => $message->id,
                'card_id' => $card->cardId,
                'marketplace_country' => $card->marketplaceCountry,
                'origin_country' => $origin->country,
                'shopping_country' => $country->country,
            ],
        );

        return $share;
    }

    /**
     * @return list<string>
     */
    private function unavailable(): array
    {
        $ids = config('catalogue.unavailable', []);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }
}
