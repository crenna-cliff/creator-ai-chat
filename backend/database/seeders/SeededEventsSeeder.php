<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EventSource;
use App\Enums\EventType;
use App\Models\Event;
use Illuminate\Database\Seeder;

/**
 * A small synthetic activity history so the dashboard has something to show before anyone chats. Every row is stored with
 * source=seeded and the dashboard labels it as simulated. It names its conversations in the payload because it has no real ones.
 */
class SeededEventsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (range(1, 10) as $conversation) {
            $this->record(EventType::FanMessage, "fan-message-{$conversation}", $conversation, $conversation, ['message_ref' => "seeded-message-{$conversation}"]);
        }

        foreach ($this->generations() as $n => [$conversation, $outcome, $latency]) {
            $this->record(EventType::GenerationOutcome, "generation-{$n}", $conversation, $n, [
                'outcome' => $outcome,
                'latency_ms' => $latency,
                'provider_mode' => 'stub',
                'model' => 'stub',
            ]);
        }

        foreach ($this->handoffs() as $n => [$conversation, $reason, $target]) {
            $this->record(EventType::HandoffQueued, "handoff-{$n}", $conversation, $n, [
                'handoff_id' => "seeded-handoff-{$n}",
                'reason' => $reason,
                'target_role' => $target,
            ]);
        }

        foreach ($this->offers() as $n => [$conversation, $decision]) {
            $this->record(EventType::OfferIssued, "offer-{$n}-issued", $conversation, $n, ['offer_id' => "seeded-offer-{$n}"]);

            if ($decision !== null) {
                $this->record($decision, "offer-{$n}-decided", $conversation, $n, ['offer_id' => "seeded-offer-{$n}"]);
            }
        }

        foreach ($this->shares() as $n => [$conversation, $card, $marketplace, $origin]) {
            $this->record(EventType::PublicLinkShare, "share-{$n}", $conversation, $n, [
                'share_id' => "seeded-share-{$n}",
                'card_id' => $card,
                'marketplace_country' => $marketplace,
                'origin_country' => $origin,
            ]);
        }
    }

    /**
     * @return array<int, array{0: int, 1: string, 2: int|null}>
     */
    private function generations(): array
    {
        return [
            1 => [1, 'published', 1800], 2 => [2, 'published', 2100], 3 => [3, 'cancelled_handoff', null],
            4 => [4, 'timeout', null], 5 => [5, 'published', 2400], 6 => [6, 'published', 2600],
            7 => [7, 'provider_error', null], 8 => [8, 'cancelled_handoff', null], 9 => [9, 'cancelled_pause', null],
            10 => [10, 'published', 3000], 11 => [1, 'published', 3100], 12 => [2, 'published', 3500],
            13 => [5, 'published', 4200], 14 => [10, 'published', 5200], 15 => [4, 'published', 2900],
        ];
    }

    /**
     * @return array<int, array{0: int, 1: string, 2: string}>
     */
    private function handoffs(): array
    {
        return [
            1 => [3, 'creator_action_required', 'creator'],
            2 => [8, 'creator_input_required', 'creator'],
            3 => [6, 'support_required', 'team'],
        ];
    }

    /**
     * @return array<int, array{0: int, 1: EventType|null}>
     */
    private function offers(): array
    {
        return [
            1 => [1, EventType::OfferAccepted],
            2 => [2, EventType::OfferDeclined],
            3 => [5, EventType::OfferAccepted],
            4 => [10, null],
        ];
    }

    /**
     * @return array<int, array{0: int, 1: string, 2: string|null, 3: string|null}>
     */
    private function shares(): array
    {
        return [
            1 => [1, 'amazon_storefront', 'US', 'US'], 2 => [2, 'amazon_storefront', 'AU', 'AU'],
            3 => [5, 'amazon_storefront', 'AU', 'AU'], 4 => [6, 'amazon_storefront', 'ES', 'PT'],
            5 => [10, 'amazon_storefront', 'US', 'US'], 6 => [1, 'twitch_channel', null, 'US'],
            7 => [2, 'twitch_clips', null, 'AU'], 8 => [4, 'halloween_party', null, 'US'],
            9 => [5, 'throne_wishlist', null, 'AU'], 10 => [10, 'tiramisu_clip', null, null],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function record(EventType $type, string $key, int $conversation, int $n, array $payload): void
    {
        Event::record(
            $type,
            "seeded:{$key}",
            null,
            ['conversation_ref' => "seeded-conversation-{$conversation}", ...$payload],
            EventSource::Seeded,
            now()->subHours(30 - $n),
        );
    }
}
