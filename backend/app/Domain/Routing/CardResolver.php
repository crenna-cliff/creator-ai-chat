<?php

declare(strict_types=1);

namespace App\Domain\Routing;

use InvalidArgumentException;

/**
 * Picks the destination for a card. Pure over the catalogue: a market variant applies only to a card that defines it,
 * every other country keeps the original link, and an unavailable card falls back along its chain.
 */
final class CardResolver
{
    public function __construct(private readonly Catalogue $catalogue) {}

    /**
     * @param  list<string>  $unavailable  card ids that cannot be shared right now
     */
    public function resolve(string $cardId, ?ShoppingCountry $shopping = null, array $unavailable = []): ResolvedCard
    {
        $card = $this->available($cardId, $unavailable);
        $variant = $shopping?->country === null ? null : ($card->regionalDestinations[$shopping->country] ?? null);

        if ($variant !== null) {
            return new ResolvedCard(
                cardId: $card->id,
                title: $variant->title,
                description: $variant->description,
                url: $variant->url,
                linkLabel: $variant->linkLabel,
                destinationLabel: self::destinationLabel($variant->url),
                marketplaceCountry: $variant->marketplaceCountry,
                originalCreatorUrl: $variant->includeOriginalCreatorLink ? $card->url : null,
            );
        }

        return new ResolvedCard(
            cardId: $card->id,
            title: $card->title,
            description: $card->description,
            url: $card->url,
            linkLabel: $card->linkLabel,
            destinationLabel: self::destinationLabel($card->url),
            marketplaceCountry: $card->marketplaceCountry,
        );
    }

    public static function destinationLabel(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? (preg_replace('/^www\./', '', $host) ?? $host) : $url;
    }

    /**
     * @param  list<string>  $unavailable
     */
    private function available(string $cardId, array $unavailable): Card
    {
        $card = $this->catalogue->find($cardId) ?? throw new InvalidArgumentException("Unknown card: {$cardId}");
        $seen = [];

        while (in_array($card->id, $unavailable, true)) {
            $seen[] = $card->id;
            $next = $card->fallbackCardId === null || in_array($card->fallbackCardId, $seen, true)
                ? null
                : $this->catalogue->find($card->fallbackCardId);

            $card = $next ?? throw new InvalidArgumentException("No available card for: {$cardId}");
        }

        return $card;
    }
}
