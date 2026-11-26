<?php

declare(strict_types=1);

namespace App\Domain\Routing;

use JsonException;

final class Catalogue
{
    /**
     * @param  array<string, Card>  $cards
     * @param  array<string, CatalogueOffer>  $offers
     * @param  array<string, string>  $shoppingCountries  the markets a fan can choose, code to name
     */
    private function __construct(
        private readonly array $cards,
        private readonly array $offers = [],
        private readonly array $shoppingCountries = [],
    ) {}

    public static function fromFile(string $path): self
    {
        $json = is_readable($path) ? file_get_contents($path) : false;

        if ($json === false) {
            throw new InvalidCatalogueException("Catalogue file is not readable: {$path}");
        }

        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidCatalogueException('Catalogue is not valid JSON.', previous: $e);
        }

        if (! is_array($data) || ! isset($data['cards']) || ! is_array($data['cards']) || $data['cards'] === []) {
            throw new InvalidCatalogueException('Catalogue needs a non-empty "cards" list.');
        }

        $cards = [];

        foreach ($data['cards'] as $index => $raw) {
            $card = self::card($raw, (int) $index);

            if (isset($cards[$card->id])) {
                throw new InvalidCatalogueException("Duplicate card id: {$card->id}");
            }

            $cards[$card->id] = $card;
        }

        foreach ($cards as $card) {
            if ($card->fallbackCardId !== null && ! isset($cards[$card->fallbackCardId])) {
                throw new InvalidCatalogueException("Card {$card->id} has an unknown fallback: {$card->fallbackCardId}");
            }
        }

        $offer = isset($data['demo_offer']) ? self::parseOffer($data['demo_offer']) : null;

        return new self(
            $cards,
            $offer === null ? [] : [$offer->id => $offer],
            self::parseShoppingCountries($data['regional_routing'] ?? null),
        );
    }

    /**
     * @return list<Card>
     */
    public function cards(): array
    {
        return array_values($this->cards);
    }

    public function find(string $id): ?Card
    {
        return $this->cards[$id] ?? null;
    }

    /**
     * @return list<CatalogueOffer>
     */
    public function offers(): array
    {
        return array_values($this->offers);
    }

    public function offer(string $id): ?CatalogueOffer
    {
        return $this->offers[$id] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function shoppingCountries(): array
    {
        return $this->shoppingCountries;
    }

    /**
     * @return array<string, string>
     */
    private static function parseShoppingCountries(mixed $routing): array
    {
        $options = is_array($routing) ? ($routing['shopping_country_options'] ?? []) : [];

        if (! is_array($options)) {
            throw new InvalidCatalogueException('Shopping country options must be an object.');
        }

        $countries = [];

        foreach ($options as $code => $name) {
            if (! is_string($name) || preg_match('/^[A-Z]{2}$/', (string) $code) !== 1) {
                throw new InvalidCatalogueException('Shopping country options need a two-letter code and a name.');
            }

            $countries[(string) $code] = $name;
        }

        return $countries;
    }

    private static function card(mixed $raw, int $index): Card
    {
        if (! is_array($raw)) {
            throw new InvalidCatalogueException("Card #{$index} is not an object.");
        }

        $id = self::text($raw, 'id', $index);

        if (preg_match('/^[a-z0-9_]+$/', $id) !== 1) {
            throw new InvalidCatalogueException("Card #{$index} has an invalid id.");
        }

        $url = self::text($raw, 'url', $index);

        if (! str_starts_with($url, 'https://')) {
            throw new InvalidCatalogueException("Card {$id} must use an https url.");
        }

        $tags = $raw['tags'] ?? [];

        if (! is_array($tags) || array_filter($tags, static fn (mixed $tag): bool => ! is_string($tag)) !== []) {
            throw new InvalidCatalogueException("Card {$id} has invalid tags.");
        }

        $fallback = $raw['fallback_card_id'] ?? null;

        if ($fallback !== null && ! is_string($fallback)) {
            throw new InvalidCatalogueException("Card {$id} has an invalid fallback.");
        }

        return new Card(
            id: $id,
            type: self::text($raw, 'type', $index),
            title: self::text($raw, 'title', $index),
            description: self::text($raw, 'description', $index),
            url: $url,
            linkLabel: self::text($raw, 'link_label', $index),
            tags: array_values($tags),
            fallbackCardId: $fallback,
            marketplaceCountry: self::optionalText($raw, 'marketplace_country', $id),
            regionalDestinations: self::regionalDestinations($raw['regional_destinations'] ?? [], $id),
        );
    }

    /**
     * @return array<string, RegionalDestination>
     */
    private static function regionalDestinations(mixed $raw, string $cardId): array
    {
        if (! is_array($raw)) {
            throw new InvalidCatalogueException("Card {$cardId} has invalid regional destinations.");
        }

        $destinations = [];

        foreach ($raw as $country => $variant) {
            if (preg_match('/^[A-Z]{2}$/', (string) $country) !== 1 || ! is_array($variant)) {
                throw new InvalidCatalogueException("Card {$cardId} has an invalid regional destination.");
            }

            $url = self::variantText($variant, 'url', $cardId, (string) $country);

            if (! str_starts_with($url, 'https://')) {
                throw new InvalidCatalogueException("Card {$cardId} regional destination {$country} must use an https url.");
            }

            $destinations[(string) $country] = new RegionalDestination(
                marketplaceCountry: self::variantText($variant, 'marketplace_country', $cardId, (string) $country),
                title: self::variantText($variant, 'title', $cardId, (string) $country),
                description: self::variantText($variant, 'description', $cardId, (string) $country),
                url: $url,
                linkLabel: self::variantText($variant, 'link_label', $cardId, (string) $country),
                includeOriginalCreatorLink: ($variant['include_original_creator_link'] ?? false) === true,
            );
        }

        return $destinations;
    }

    /**
     * @param  array<mixed>  $variant
     */
    private static function variantText(array $variant, string $key, string $cardId, string $country): string
    {
        $value = $variant[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidCatalogueException("Card {$cardId} regional destination {$country} needs a non-empty \"{$key}\".");
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $raw
     */
    private static function optionalText(array $raw, string $key, string $cardId): ?string
    {
        $value = $raw[$key] ?? null;

        if ($value !== null && (! is_string($value) || preg_match('/^[A-Z]{2}$/', $value) !== 1)) {
            throw new InvalidCatalogueException("Card {$cardId} has an invalid \"{$key}\".");
        }

        return $value;
    }

    private static function parseOffer(mixed $raw): CatalogueOffer
    {
        if (! is_array($raw)) {
            throw new InvalidCatalogueException('The demo offer is not an object.');
        }

        $unlock = $raw['unlock_content'] ?? null;
        $squares = is_array($unlock) ? ($unlock['squares'] ?? null) : null;
        $price = $raw['price_minor'] ?? null;
        $currency = $raw['currency'] ?? null;

        if (! is_array($unlock) || ! is_array($squares) || array_filter($squares, static fn (mixed $square): bool => ! is_string($square)) !== []) {
            throw new InvalidCatalogueException('The demo offer needs unlock content with text squares.');
        }

        if (! is_int($price) || $price <= 0 || ! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidCatalogueException('The demo offer needs a positive price_minor and a three-letter currency.');
        }

        return new CatalogueOffer(
            id: self::offerText($raw, 'id'),
            title: self::offerText($raw, 'title'),
            label: self::offerText($raw, 'label'),
            description: self::offerText($raw, 'description'),
            priceMinor: $price,
            currency: $currency,
            unlockTitle: self::offerText($unlock, 'title'),
            unlockInstructions: self::offerText($unlock, 'instructions'),
            squares: array_values($squares),
        );
    }

    /**
     * @param  array<mixed>  $raw
     */
    private static function offerText(array $raw, string $key): string
    {
        $value = $raw[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidCatalogueException("The demo offer needs a non-empty \"{$key}\".");
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $raw
     */
    private static function text(array $raw, string $key, int $index): string
    {
        $value = $raw[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidCatalogueException("Card #{$index} needs a non-empty \"{$key}\".");
        }

        return $value;
    }
}
