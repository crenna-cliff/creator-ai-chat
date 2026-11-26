<?php

declare(strict_types=1);

use App\Domain\Routing\Catalogue;
use App\Domain\Routing\InvalidCatalogueException;

/**
 * @param  array<string, mixed>  $data
 */
function catalogueFile(array $data): string
{
    $path = tempnam(sys_get_temp_dir(), 'catalogue');
    file_put_contents($path, json_encode($data));

    return $path;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function cardData(string $id, array $overrides = []): array
{
    return array_merge([
        'id' => $id,
        'type' => 'public_clip',
        'title' => 'A clip',
        'description' => 'A short clip.',
        'url' => 'https://www.twitch.tv/clip',
        'link_label' => 'Watch clip',
    ], $overrides);
}

it('loads the shipped catalogue with its fallback chains intact', function () {
    $catalogue = Catalogue::fromFile(CATALOGUE_FILE);

    expect($catalogue->cards())->toHaveCount(11)
        ->and($catalogue->find('twitch_channel')?->url)->toBe('https://www.twitch.tv/nova-demos')
        ->and($catalogue->find('halloween_party')?->fallbackCardId)->toBe('twitch_clips')
        ->and($catalogue->find('nope'))->toBeNull();
});

it('rejects a catalogue that is broken', function (array $data, string $message) {
    expect(fn () => Catalogue::fromFile(catalogueFile($data)))->toThrow(InvalidCatalogueException::class, $message);
})->with([
    'no cards' => [['cards' => []], 'non-empty "cards"'],
    'duplicate id' => [['cards' => [cardData('a'), cardData('a')]], 'Duplicate card id'],
    'unknown fallback' => [['cards' => [cardData('a', ['fallback_card_id' => 'b'])]], 'unknown fallback'],
    'insecure url' => [['cards' => [cardData('a', ['url' => 'http://example.test'])]], 'https'],
    'missing title' => [['cards' => [cardData('a', ['title' => ''])]], '"title"'],
    'bad id' => [['cards' => [cardData('Bad Id')]], 'invalid id'],
]);

it('rejects a missing or malformed file', function () {
    $broken = tempnam(sys_get_temp_dir(), 'catalogue');
    file_put_contents($broken, '{not json');

    expect(fn () => Catalogue::fromFile('/does/not/exist.json'))->toThrow(InvalidCatalogueException::class, 'not readable')
        ->and(fn () => Catalogue::fromFile($broken))->toThrow(InvalidCatalogueException::class, 'not valid JSON');
});

it('loads the regional destinations, the demo offer and the shopping country options', function () {
    $catalogue = Catalogue::fromFile(CATALOGUE_FILE);
    $amazon = $catalogue->find('amazon_storefront');
    $offer = $catalogue->offer('stream_highlights_pack_demo');

    expect($amazon?->marketplaceCountry)->toBe('US')
        ->and(array_keys($amazon->regionalDestinations ?? []))->toBe(['AU', 'PT'])
        ->and($amazon?->regionalDestinations['PT']->marketplaceCountry)->toBe('ES')
        ->and($catalogue->find('throne_wishlist')?->regionalDestinations)->toBe([])
        ->and($offer?->priceMinor)->toBe(499)
        ->and($offer?->currency)->toBe('USD')
        ->and($offer?->squares)->toHaveCount(9)
        ->and($catalogue->shoppingCountries())->toBe(['US' => 'United States', 'AU' => 'Australia', 'PT' => 'Portugal']);
});

it('rejects a broken regional destination or demo offer', function (array $extra, string $message) {
    expect(fn () => Catalogue::fromFile(catalogueFile(['cards' => [cardData('a', $extra['card'] ?? [])]] + ($extra['top'] ?? []))))
        ->toThrow(InvalidCatalogueException::class, $message);
})->with([
    'insecure variant' => [['card' => ['regional_destinations' => ['AU' => ['marketplace_country' => 'AU', 'title' => 't', 'description' => 'd', 'url' => 'http://x.test', 'link_label' => 'l']]]], 'must use an https url'],
    'bad country key' => [['card' => ['regional_destinations' => ['Australia' => ['url' => 'https://x.test']]]], 'invalid regional destination'],
    'variant missing title' => [['card' => ['regional_destinations' => ['AU' => ['marketplace_country' => 'AU', 'url' => 'https://x.test']]]], '"title"'],
    'offer without a price' => [['top' => ['demo_offer' => ['id' => 'o', 'title' => 't', 'label' => 'l', 'description' => 'd', 'unlock_content' => ['title' => 't', 'instructions' => 'i', 'squares' => ['a']]]]], 'positive price_minor'],
]);
