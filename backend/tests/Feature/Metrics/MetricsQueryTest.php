<?php

declare(strict_types=1);

use App\Domain\Metrics\MetricsQuery;
use App\Enums\EventSource;
use App\Enums\EventType;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\User;
use Database\Seeders\SeededEventsSeeder;

use function Pest\Laravel\seed;

/**
 * @return list<int>
 */
function metricConversations(int $count): array
{
    $creator = User::factory()->creator()->create();

    return array_map(
        fn (): int => Conversation::query()->create(['fan_id' => User::factory()->create()->id, 'creator_id' => $creator->id])->id,
        range(1, $count),
    );
}

function outcome(int $generation, int $conversation, string $outcome, ?int $latency = null, EventSource $source = EventSource::Live): void
{
    Event::record(EventType::GenerationOutcome, "generation:{$generation}:outcome", $conversation, [
        'generation_id' => $generation,
        'outcome' => $outcome,
        'latency_ms' => $latency ?? 0,
    ], $source);
}

function fanMessage(int $message, int $conversation, EventSource $source = EventSource::Live): void
{
    Event::record(EventType::FanMessage, "fan_message:{$message}", $conversation, ['message_id' => $message], $source);
}

/**
 * @return array{events: int, engaged_conversations: int, handoff: array<string, mixed>, offers: array<string, mixed>, shares: array<string, mixed>, latency: array<string, mixed>, generation: array<string, mixed>}
 */
function live(): array
{
    return app(MetricsQuery::class)->forSource(EventSource::Live);
}

it('shows no rate and zero counts when there is no activity', function () {
    $metrics = live();

    expect($metrics['engaged_conversations'])->toBe(0)
        ->and($metrics['handoff'])->toMatchArray(['count' => 0, 'denominator' => 0, 'rate' => null, 'requests' => 0])
        ->and($metrics['offers'])->toMatchArray(['count' => 0, 'denominator' => 0, 'rate' => null, 'issued' => 0])
        ->and($metrics['generation'])->toMatchArray(['count' => 0, 'denominator' => 0, 'rate' => null])
        ->and($metrics['latency'])->toBe(['median_ms' => null, 'samples' => 0])
        ->and($metrics['shares'])->toBe(['total' => 0, 'by_market' => [], 'by_origin' => []]);
});

it('counts a conversation once as engaged however many events it has', function () {
    [$a, $b, $c] = metricConversations(3);
    fanMessage(1, $a);
    fanMessage(2, $a);
    fanMessage(3, $b);
    outcome(1, $a, 'published', 900);
    outcome(2, $a, 'published', 1100);
    outcome(3, $b, 'timeout');
    Event::record(EventType::HandoffQueued, 'handoff:1:queued', $c, ['handoff_id' => 1]);
    Event::record(EventType::OfferIssued, 'offer:1:issued', $c, ['offer_id' => 1]);

    expect(live()['engaged_conversations'])->toBe(3);
});

it('counts a conversation as engaged when the fan wrote but no generation settled', function () {
    [$a, $b] = metricConversations(2);
    fanMessage(1, $a);
    outcome(1, $b, 'published', 900);

    expect(live()['engaged_conversations'])->toBe(1);
});

it('counts each handoff once and divides the conversations that entered the queue by engaged conversations', function () {
    [$a, $b, $c, $d] = metricConversations(4);
    foreach ([$a, $b, $c, $d] as $n => $conversation) {
        fanMessage($n + 1, $conversation);
        outcome($n + 1, $conversation, 'published', 1000);
    }
    Event::record(EventType::HandoffQueued, 'handoff:1:queued', $a, ['handoff_id' => 1]);
    Event::record(EventType::HandoffQueued, 'handoff:1:queued', $a, ['handoff_id' => 1]);
    Event::record(EventType::HandoffQueued, 'handoff:2:queued', $a, ['handoff_id' => 2]);
    Event::record(EventType::HandoffQueued, 'handoff:3:queued', $b, ['handoff_id' => 3]);

    expect(live()['handoff'])->toMatchArray(['count' => 2, 'denominator' => 4, 'rate' => 0.5, 'requests' => 3]);
});

it('keeps silent and declined offers in the acceptance denominator and counts an accepted offer once', function () {
    [$a, $b, $c, $d] = metricConversations(4);
    foreach ([1 => $a, 2 => $b, 3 => $c, 4 => $d] as $offer => $conversation) {
        Event::record(EventType::OfferIssued, "offer:{$offer}:issued", $conversation, ['offer_id' => $offer]);
    }
    Event::record(EventType::OfferAccepted, 'offer:1:decided', $a, ['offer_id' => 1]);
    Event::record(EventType::OfferAccepted, 'offer:1:decided', $a, ['offer_id' => 1]);
    Event::record(EventType::OfferDeclined, 'offer:2:decided', $b, ['offer_id' => 2]);

    expect(live()['offers'])->toMatchArray([
        'count' => 1, 'denominator' => 4, 'rate' => 0.25, 'issued' => 4, 'accepted' => 1, 'declined' => 1, 'silent' => 2,
    ]);
});

it('counts shares by selected marketplace with the estimated origin reported separately', function () {
    [$a] = metricConversations(1);
    $shares = [
        ['AU', 'US'], ['AU', 'AU'], ['ES', 'PT'], [null, 'AU'], [null, null],
    ];

    foreach ($shares as $n => [$marketplace, $origin]) {
        Event::record(EventType::PublicLinkShare, "share:{$n}", $a, [
            'marketplace_country' => $marketplace, 'origin_country' => $origin,
        ]);
    }

    expect(live()['shares'])->toBe([
        'total' => 5,
        'by_market' => [['key' => 'AU', 'count' => 2], ['key' => 'none', 'count' => 2], ['key' => 'ES', 'count' => 1]],
        'by_origin' => [['key' => 'AU', 'count' => 2], ['key' => 'PT', 'count' => 1], ['key' => 'US', 'count' => 1], ['key' => 'unknown', 'count' => 1]],
    ]);
});

it('reports the median latency and sample count of successful replies only', function () {
    [$a] = metricConversations(1);
    outcome(1, $a, 'published', 1000);
    outcome(2, $a, 'published', 3000);
    outcome(3, $a, 'published', 9000);
    outcome(4, $a, 'timeout', 20000);
    outcome(5, $a, 'cancelled_pause', 50);

    expect(live()['latency'])->toBe(['median_ms' => 3000, 'samples' => 3]);
});

it('divides failed attempts by successful plus failed attempts and reports routed and paused requests separately', function () {
    [$a] = metricConversations(1);
    $outcomes = ['published', 'published', 'published', 'timeout', 'provider_error', 'rejected', 'cancelled_handoff', 'cancelled_handoff', 'cancelled_pause', 'duplicate'];

    foreach ($outcomes as $n => $name) {
        outcome($n + 1, $a, $name, 1000);
    }

    expect(live()['generation'])->toMatchArray([
        'count' => 3, 'denominator' => 6, 'rate' => 0.5, 'successful' => 3, 'failed' => 3, 'routed_to_human' => 2, 'cancelled_by_pause' => 1,
    ]);
});

it('never mixes live and seeded events', function () {
    [$a] = metricConversations(1);
    outcome(1, $a, 'published', 1000);
    outcome(2, $a, 'published', 7000, EventSource::Seeded);

    $query = app(MetricsQuery::class);

    expect($query->forSource(EventSource::Live)['latency'])->toBe(['median_ms' => 1000, 'samples' => 1])
        ->and($query->forSource(EventSource::Seeded)['latency'])->toBe(['median_ms' => 7000, 'samples' => 1]);
});

it('computes the seeded history without real conversations and keeps it out of the live numbers', function () {
    seed(SeededEventsSeeder::class);
    seed(SeededEventsSeeder::class);

    $seeded = app(MetricsQuery::class)->forSource(EventSource::Seeded);

    expect($seeded['engaged_conversations'])->toBe(10)
        ->and($seeded['handoff'])->toMatchArray(['count' => 3, 'denominator' => 10, 'requests' => 3])
        ->and($seeded['offers'])->toMatchArray(['issued' => 4, 'accepted' => 2, 'declined' => 1, 'silent' => 1, 'rate' => 0.5])
        ->and($seeded['generation'])->toMatchArray(['successful' => 10, 'failed' => 2, 'routed_to_human' => 2, 'cancelled_by_pause' => 1])
        ->and($seeded['latency'])->toBe(['median_ms' => 2950, 'samples' => 10])
        ->and($seeded['shares']['total'])->toBe(10)
        ->and(Event::query()->whereNotNull('conversation_id')->count())->toBe(0)
        ->and(live()['events'])->toBe(0);
});
