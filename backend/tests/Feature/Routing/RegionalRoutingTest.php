<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Message;
use App\Models\Offer;
use App\Models\PublicLinkShare;
use App\Models\User;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

/**
 * Starts a fan's conversation through the API, with the hints a browser and an edge would send.
 *
 * @return array{fan: User, conversation: Conversation}
 */
function fanStarts(?string $locale = null, ?string $edgeCountry = null): array
{
    User::factory()->creator()->create(['name' => 'Nova']);
    $fan = User::factory()->create(['name' => 'Fan '.Str::random(6)]);

    $request = actingAs($fan);

    if ($edgeCountry !== null) {
        $request = $request->withHeaders(['CF-IPCountry' => $edgeCountry]);
    }

    $id = $request->postJson('/api/conversations', $locale === null ? [] : ['locale' => $locale])->json('data.id');

    return ['fan' => $fan, 'conversation' => Conversation::query()->findOrFail((int) $id)];
}

function lastShare(Conversation $conversation): ?PublicLinkShare
{
    return PublicLinkShare::query()->where('conversation_id', $conversation->id)->latest('id')->first();
}

describe('the catalogue conversation examples', function () {
    /** @var array<string, mixed> $catalogue */
    $catalogue = json_decode((string) file_get_contents(CATALOGUE_FILE), true, flags: JSON_THROW_ON_ERROR);
    $examples = [];

    foreach ($catalogue['conversation_examples'] as $example) {
        $examples[$example['id']] = [$example];
    }

    it('lists all twenty', function () use ($examples) {
        expect($examples)->toHaveCount(20);
    });

    it('is answered with the expected card, offer and route', function (array $example) {
        $context = $example['context'] ?? [];
        config(['trustedproxy.proxies' => '*']);
        ['fan' => $fan, 'conversation' => $conversation] = fanStarts($context['app_locale'] ?? null, $context['trusted_location_country'] ?? null);

        if (isset($context['saved_shopping_country'])) {
            actingAs($fan)->putJson("/api/threads/{$conversation->id}/shopping-country", ['shopping_country' => $context['saved_shopping_country']])->assertOk();
        }

        fanSays($fan, $conversation, $example['fan_message'])->assertCreated();

        $reply = Message::query()->where('conversation_id', $conversation->id)->where('author_type', AuthorType::Ai)->firstOrFail();
        $share = PublicLinkShare::query()->where('conversation_id', $conversation->id)->first();
        $offer = Offer::query()->where('conversation_id', $conversation->id)->first();

        expect($reply->body)->not->toBe('')
            ->and($share?->card_id)->toBe($example['card_id'])
            ->and($offer?->catalogue_item_id)->toBe($example['expected_offer_id']);

        if (! isset($example['expected_route'])) {
            return;
        }

        $route = $example['expected_route'];
        expect($share)->not->toBeNull()
            ->and([
                'origin_country' => $share?->origin_country,
                'origin_source' => $share?->origin_country_source,
                'shopping_country' => $share?->resolved_country,
                'shopping_country_source' => $share?->resolved_country_source,
                'marketplace_country' => $share?->marketplace_country,
                'url' => $share?->destination_url,
                'original_creator_url' => $share?->original_creator_url,
            ])->toBe($route);
    })->with($examples);
});

it('ignores a spoofed country header when no proxy is trusted, and falls back to the locale', function () {
    ['conversation' => $conversation] = fanStarts('en-US', 'AU');

    expect([$conversation->origin_country, $conversation->origin_country_source])->toBe(['US', 'app_locale_region']);
});

it('reads the country hint only from a trusted proxy', function () {
    config(['trustedproxy.proxies' => '*']);

    ['conversation' => $conversation] = fanStarts('en-US', 'au');

    expect([$conversation->origin_country, $conversation->origin_country_source])->toBe(['AU', 'trusted_location_country']);
});

it('ignores an unavailable or invalid country hint from a trusted proxy', function (string $hint) {
    config(['trustedproxy.proxies' => '*']);

    ['conversation' => $conversation] = fanStarts('en', $hint);

    expect([$conversation->origin_country, $conversation->origin_country_source])->toBe([null, null]);
})->with(['unknown' => 'XX', 'tor' => 'T1', 'too long' => 'AUS', 'junk' => '<script>']);

it('does not trust a proxy that is not on the list', function () {
    config(['trustedproxy.proxies' => '10.9.9.9']);

    ['conversation' => $conversation] = fanStarts('en', 'AU');

    expect($conversation->origin_country)->toBeNull();
});

it('estimates the origin only when the conversation is created', function () {
    config(['trustedproxy.proxies' => '*']);
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en', 'AU');

    actingAs($fan)->withHeaders(['CF-IPCountry' => 'US'])->postJson('/api/conversations', ['locale' => 'pt-PT'])->assertOk();

    expect($conversation->refresh()->origin_country)->toBe('AU');
});

it('keeps the saved shopping country apart from the estimated origin, and applies it to future shares only', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en-US');

    fanSays($fan, $conversation, 'Can you send me an Amazon link?');
    $before = lastShare($conversation);
    actingAs($fan)->putJson("/api/threads/{$conversation->id}/shopping-country", ['shopping_country' => 'AU'])->assertOk()
        ->assertJsonPath('data.routing.saved_shopping_country', 'AU');
    fanSays($fan, $conversation, 'Can you send me an Amazon link again?');
    $after = lastShare($conversation);

    expect($before?->destination_url)->toBe('https://www.amazon.com/shop/nova-demo')
        ->and($after?->destination_url)->toBe('https://www.amazon.com.au/')
        ->and([$after?->resolved_country, $after?->resolved_country_source])->toBe(['AU', 'saved_shopping_country'])
        ->and([$after?->origin_country, $after?->origin_country_source])->toBe(['US', 'app_locale_region'])
        ->and($conversation->refresh()->origin_country)->toBe('US');

    $cards = actingAs($fan)->getJson("/api/threads/{$conversation->id}")->json('data.messages.*.card');
    $amazon = array_values(array_filter($cards));
    expect($amazon[0]['url'])->toBe('https://www.amazon.com/shop/nova-demo')
        ->and($amazon[0]['secondary'])->toBeNull()
        ->and($amazon[1]['link_label'])->toBe('Browse Amazon Australia')
        ->and($amazon[1]['secondary'])->toBe([
            'link_label' => 'Open Nova’s Amazon US storefront',
            'url' => 'https://www.amazon.com/shop/nova-demo',
            'destination_label' => 'amazon.com',
        ]);
});

it('lets a saved market be cleared to go back to automatic selection', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('pt-PT');
    actingAs($fan)->putJson("/api/threads/{$conversation->id}/shopping-country", ['shopping_country' => 'AU'])->assertOk();
    actingAs($fan)->putJson("/api/threads/{$conversation->id}/shopping-country", ['shopping_country' => null])->assertOk()
        ->assertJsonPath('data.routing.saved_shopping_country', null);

    fanSays($fan, $conversation, 'Which Amazon link should I use?');

    expect(lastShare($conversation)?->destination_url)->toBe('https://www.amazon.es/');
});

it('validates the market choices at the boundary', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en');

    actingAs($fan)->putJson("/api/threads/{$conversation->id}/shopping-country", ['shopping_country' => 'CA'])->assertUnprocessable();
    actingAs($fan)->putJson("/api/threads/{$conversation->id}/shopping-country", ['shopping_country' => '<b>'])->assertUnprocessable();
    actingAs($fan)->putJson("/api/threads/{$conversation->id}/shopping-country", [])->assertUnprocessable();
    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => 'DE'])->assertUnprocessable();
});

it('lets only the owning fan change the market or the demo location', function () {
    ['other' => $other, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();

    actingAs($other)->putJson("/api/threads/{$conversation->id}/shopping-country", ['shopping_country' => 'AU'])->assertForbidden();
    actingAs($other)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => 'AU'])->assertForbidden();
    actingAs($creator)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => 'AU'])->assertForbidden();
});

it('switches the labelled demo location and routes the next Amazon card to it', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en-US');

    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => 'AU'])->assertOk()
        ->assertJsonPath('data.routing.origin_country', 'AU')
        ->assertJsonPath('data.routing.origin_source', 'demo_fixture')
        ->assertJsonPath('data.routing.demo_fixture', true);
    fanSays($fan, $conversation, 'Can you send me an Amazon link?');

    $share = lastShare($conversation);
    expect($share?->link_label)->toBe('Browse Amazon Australia')
        ->and($share?->destination_url)->toBe('https://www.amazon.com.au/')
        ->and($share?->original_creator_url)->toBe('https://www.amazon.com/shop/nova-demo')
        ->and([$share?->resolved_country, $share?->resolved_country_source])->toBe(['AU', 'demo_fixture'])
        ->and([$share?->origin_country, $share?->origin_country_source])->toBe(['AU', 'demo_fixture']);

    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => null])->assertOk()
        ->assertJsonPath('data.routing.origin_country', 'US')
        ->assertJsonPath('data.routing.origin_source', 'app_locale_region');
});

it('overrides the demo app locale and reads the origin region from it', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en-US');

    actingAs($fan)->getJson("/api/threads/{$conversation->id}")
        ->assertJsonPath('data.routing.locale', 'en-US')
        ->assertJsonPath('data.routing.demo_locales.1', ['code' => 'pt-PT', 'name' => 'Português (Portugal)']);

    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => null, 'locale' => 'pt-PT'])->assertOk()
        ->assertJsonPath('data.routing.locale', 'pt-PT')
        ->assertJsonPath('data.routing.origin_country', 'PT')
        ->assertJsonPath('data.routing.origin_source', 'app_locale_region');
    fanSays($fan, $conversation, 'Can you send me an Amazon link?');
    expect(lastShare($conversation)?->destination_url)->toBe('https://www.amazon.es/');

    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => null, 'locale' => 'en'])->assertOk()
        ->assertJsonPath('data.routing.locale', 'en')
        ->assertJsonPath('data.routing.origin_country', null);
});

it('keeps the fixture location when only the demo locale changes in the same request', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en-US');

    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => 'AU', 'locale' => 'pt-PT'])->assertOk()
        ->assertJsonPath('data.routing.locale', 'pt-PT')
        ->assertJsonPath('data.routing.origin_country', 'AU')
        ->assertJsonPath('data.routing.origin_source', 'demo_fixture');
});

it('rejects a demo locale outside the list and refuses it when the fixture is off', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en-US');

    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => null, 'locale' => 'fr-FR'])->assertUnprocessable();

    config(['routing.demo_fixture' => false]);
    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => null, 'locale' => 'pt-PT'])->assertForbidden();
    expect($conversation->refresh()->locale)->toBe('en-US');
});

it('hides the demo location switch when the fixture is turned off', function () {
    config(['routing.demo_fixture' => false]);
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en-US');

    actingAs($fan)->putJson("/api/threads/{$conversation->id}/demo-location", ['country' => 'AU'])->assertForbidden();
    actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.routing.demo_fixture', false);
});

it('lets a one-time market win over a saved one for that link only', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en-US');
    actingAs($fan)->putJson("/api/threads/{$conversation->id}/shopping-country", ['shopping_country' => 'PT'])->assertOk();

    fanSays($fan, $conversation, 'Send me the Australian Amazon link');
    fanSays($fan, $conversation, 'Send me the Amazon link');

    $shares = PublicLinkShare::query()->where('conversation_id', $conversation->id)->orderBy('id')->get();
    expect($shares->pluck('destination_url')->all())->toBe(['https://www.amazon.com.au/', 'https://www.amazon.es/'])
        ->and($shares->pluck('resolved_country_source')->all())->toBe(['requested_shopping_country', 'saved_shopping_country']);
});

it('shares the fallback card when the requested clip is unavailable', function () {
    config(['catalogue.unavailable' => ['balloon_baby']]);
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('en');

    fanSays($fan, $conversation, 'Got a clip around a minute long?');

    expect(lastShare($conversation)?->card_id)->toBe('twitch_clips')
        ->and(lastShare($conversation)?->destination_url)->toBe('https://www.twitch.tv/nova-demos/clips?range=all');
});

it('records the origin and the marketplace as separate fields on the share event', function () {
    ['fan' => $fan, 'conversation' => $conversation] = fanStarts('pt-PT');

    fanSays($fan, $conversation, 'Which Amazon link should I use?');

    $payload = Event::query()->where('conversation_id', $conversation->id)->where('type', 'public_link_share')->firstOrFail()->payload;
    expect($payload)->toMatchArray(['card_id' => 'amazon_storefront', 'origin_country' => 'PT', 'marketplace_country' => 'ES', 'shopping_country' => 'PT']);
});
