<?php

declare(strict_types=1);

use App\Enums\EventSource;
use App\Models\Event;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\SeededEventsSeeder;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

it('shows the dashboard numbers to Nova and to the team, each source labelled', function (string $role) {
    seed(SeededEventsSeeder::class);
    $viewer = User::factory()->{$role}()->create();

    $response = actingAs($viewer)->getJson('/api/metrics')->assertOk();

    $response->assertJsonPath('data.sources.0.source', 'live')
        ->assertJsonPath('data.sources.0.simulated', false)
        ->assertJsonPath('data.sources.0.label', 'Live demo activity')
        ->assertJsonPath('data.sources.0.metrics.handoff.rate', null)
        ->assertJsonPath('data.sources.1.source', 'seeded')
        ->assertJsonPath('data.sources.1.simulated', true)
        ->assertJsonPath('data.sources.1.metrics.engaged_conversations', 10)
        ->assertJsonPath('data.sources.1.metrics.handoff.denominator', 10);
})->with(['creator', 'team']);

it('refuses a fan and an anonymous visitor', function () {
    getJson('/api/metrics')->assertUnauthorized();

    actingAs(User::factory()->create())->getJson('/api/metrics')->assertForbidden();
});

it('changes the live numbers when a fan chats, is offered the pack and accepts it', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    $before = actingAs(User::factory()->team()->create())->getJson('/api/metrics')->json('data.sources.0.metrics');
    expect($before['engaged_conversations'])->toBe(0);

    fanSays($fan, $conversation, 'That clip was fun. Can I try the paid highlights pack?')->assertCreated();
    $offer = Offer::query()->firstOrFail();
    actingAs($fan)->postJson("/api/offers/{$offer->id}/accept")->assertOk();
    actingAs($fan)->postJson("/api/offers/{$offer->id}/accept")->assertOk();
    fanSays($fan, $conversation, 'Could you record a quick hello for her?')->assertCreated();

    $after = actingAs(User::factory()->team()->create())->getJson('/api/metrics')->json('data.sources.0.metrics');

    expect($after['engaged_conversations'])->toBe(1)
        ->and($after['offers'])->toMatchArray(['issued' => 1, 'accepted' => 1, 'declined' => 0, 'silent' => 0, 'rate' => 1])
        ->and($after['handoff'])->toMatchArray(['count' => 1, 'denominator' => 1, 'requests' => 1])
        ->and($after['generation']['successful'])->toBe(2)
        ->and($after['latency']['samples'])->toBe(2)
        ->and(Event::query()->where('source', EventSource::Seeded->value)->count())->toBe(0);
});

it('counts a fan who writes while Nova has paused AI everywhere as engaged', function () {
    ['creator' => $creator, 'fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $creator->update(['ai_paused' => true]);

    fanSays($fan, $conversation, 'Anyone there?')->assertCreated();

    $metrics = actingAs(User::factory()->team()->create())->getJson('/api/metrics')->json('data.sources.0.metrics');

    expect($metrics['engaged_conversations'])->toBe(1)
        ->and($metrics['generation']['successful'])->toBe(0);
});
