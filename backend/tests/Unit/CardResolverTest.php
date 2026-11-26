<?php

declare(strict_types=1);

use App\Domain\Routing\CardResolver;
use App\Domain\Routing\Catalogue;
use App\Domain\Routing\ShoppingCountry;

function resolver(): CardResolver
{
    return new CardResolver(Catalogue::fromFile(CATALOGUE_FILE));
}

it('resolves a card id to the catalogue destination with a label for the host', function () {
    $card = resolver()->resolve('twitch_channel');

    expect($card->url)->toBe('https://www.twitch.tv/nova-demos')
        ->and($card->title)->toBe('Nova on Twitch')
        ->and($card->linkLabel)->toBe('Open Twitch')
        ->and($card->destinationLabel)->toBe('twitch.tv');
});

it('keeps the original link for the Amazon storefront when no market is known', function () {
    expect(resolver()->resolve('amazon_storefront')->url)->toBe('https://www.amazon.com/shop/nova-demo');
});

it('refuses an id that is not in the catalogue', function () {
    expect(fn () => resolver()->resolve('made_up'))->toThrow(InvalidArgumentException::class, 'Unknown card');
});

it('routes the Amazon storefront to the shopping country with the original link as the secondary', function (string $country, string $url, string $label, ?string $marketplace, ?string $secondary) {
    $card = resolver()->resolve('amazon_storefront', new ShoppingCountry($country, 'saved_shopping_country'));

    expect($card->url)->toBe($url)
        ->and($card->linkLabel)->toBe($label)
        ->and($card->marketplaceCountry)->toBe($marketplace)
        ->and($card->originalCreatorUrl)->toBe($secondary);
})->with([
    'australia' => ['AU', 'https://www.amazon.com.au/', 'Browse Amazon Australia', 'AU', 'https://www.amazon.com/shop/nova-demo'],
    'portugal' => ['PT', 'https://www.amazon.es/', 'Browse Amazon Spain for Portugal', 'ES', 'https://www.amazon.com/shop/nova-demo'],
    'united states' => ['US', 'https://www.amazon.com/shop/nova-demo', 'Open Nova’s Amazon US storefront', 'US', null],
    'unmapped canada' => ['CA', 'https://www.amazon.com/shop/nova-demo', 'Open Nova’s Amazon US storefront', 'US', null],
]);

it('keeps the original link for a card without market variants in every market', function () {
    $card = resolver()->resolve('throne_wishlist', new ShoppingCountry('AU', 'trusted_location_country'));

    expect($card->url)->toBe('https://throne.com/nova-demo')
        ->and($card->marketplaceCountry)->toBeNull()
        ->and($card->originalCreatorUrl)->toBeNull();
});

it('falls back along the fallback chain when a card is unavailable', function () {
    expect(resolver()->resolve('balloon_baby', null, ['balloon_baby'])->cardId)->toBe('twitch_clips')
        ->and(resolver()->resolve('balloon_baby', null, ['balloon_baby', 'twitch_clips'])->cardId)->toBe('twitch_channel')
        ->and(resolver()->resolve('twitch_clips', null, ['twitch_clips'])->url)->toBe('https://www.twitch.tv/nova-demos');
});

it('refuses when the whole fallback chain is unavailable', function () {
    expect(fn () => resolver()->resolve('balloon_baby', null, ['balloon_baby', 'twitch_clips', 'twitch_channel']))
        ->toThrow(InvalidArgumentException::class, 'No available card');
});
