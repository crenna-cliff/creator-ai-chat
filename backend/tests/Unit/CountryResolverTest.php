<?php

declare(strict_types=1);

use App\Domain\Routing\CountryCode;
use App\Domain\Routing\Origin;
use App\Domain\Routing\OriginResolver;
use App\Domain\Routing\ShoppingCountryResolver;

it('keeps only plain two-letter country codes', function (mixed $input, ?string $expected) {
    expect(CountryCode::normalize($input))->toBe($expected);
})->with([
    'upper case' => ['AU', 'AU'],
    'lower case with spaces' => [' pt ', 'PT'],
    'three letters' => ['AUS', null],
    'unknown marker' => ['XX', null],
    'tor marker' => ['T1', null],
    'digits' => ['12', null],
    'not a string' => [42, null],
    'null' => [null, null],
]);

it('reads the explicit region of a locale and nothing from a language alone', function (?string $locale, ?string $region) {
    expect(CountryCode::fromLocale($locale))->toBe($region);
})->with([
    ['en-AU', 'AU'],
    ['pt_PT', 'PT'],
    ['zh-Hans-CN', 'CN'],
    ['en', null],
    ['pt', null],
    [null, null],
    ['en-419', null],
]);

it('estimates the origin from a trusted signal first, then the locale region, else leaves it unknown', function () {
    $origins = new OriginResolver;

    expect($origins->resolve('AU', 'en-US'))->toEqual(new Origin('AU', 'trusted_location_country'))
        ->and($origins->resolve(null, 'pt-PT'))->toEqual(new Origin('PT', 'app_locale_region'))
        ->and($origins->resolve('ZZ', 'en'))->toEqual(new Origin(null, null))
        ->and($origins->resolve('bogus', 'en-AU'))->toEqual(new Origin('AU', 'app_locale_region'));
});

it('resolves the shopping country by precedence: requested, saved, location signal, locale region', function () {
    $resolver = new ShoppingCountryResolver;
    $edge = new Origin('US', 'trusted_location_country');

    $all = $resolver->resolve('AU', 'PT', $edge, 'en-CA');
    $saved = $resolver->resolve(null, 'PT', $edge, 'en-CA');
    $location = $resolver->resolve(null, null, $edge, 'en-CA');
    $locale = $resolver->resolve(null, null, new Origin(null, null), 'en-CA');
    $none = $resolver->resolve(null, null, new Origin(null, null), 'en');

    expect([$all->country, $all->source])->toBe(['AU', 'requested_shopping_country'])
        ->and([$saved->country, $saved->source])->toBe(['PT', 'saved_shopping_country'])
        ->and([$location->country, $location->source])->toBe(['US', 'trusted_location_country'])
        ->and([$locale->country, $locale->source])->toBe(['CA', 'app_locale_region'])
        ->and([$none->country, $none->source])->toBe([null, null]);
});

it('treats a labelled demo fixture as a location signal and ignores an origin that only came from the locale', function () {
    $resolver = new ShoppingCountryResolver;

    $fixture = $resolver->resolve(null, null, new Origin('AU', 'demo_fixture'), 'en-US');
    $fromLocale = $resolver->resolve(null, null, new Origin('PT', 'app_locale_region'), 'en-US');

    expect([$fixture->country, $fixture->source])->toBe(['AU', 'demo_fixture'])
        ->and([$fromLocale->country, $fromLocale->source])->toBe(['US', 'app_locale_region']);
});

it('ignores an invalid requested or saved country and moves to the next signal', function () {
    $resolver = new ShoppingCountryResolver;

    $result = $resolver->resolve('Australia', '??', new Origin('PT', 'trusted_location_country'), 'en');

    expect([$result->country, $result->source])->toBe(['PT', 'trusted_location_country']);
});
