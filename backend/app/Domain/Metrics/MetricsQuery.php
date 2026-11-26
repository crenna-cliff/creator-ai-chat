<?php

declare(strict_types=1);

namespace App\Domain\Metrics;

use App\Enums\EventSource;
use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard numbers. Reads only the events table, once per source so live and seeded data are never mixed.
 *
 * @phpstan-type Ratio array{count: int, denominator: int, rate: float|null}
 * @phpstan-type Snapshot array{
 *     events: int,
 *     engaged_conversations: int,
 *     handoff: array{count: int, denominator: int, rate: float|null, requests: int},
 *     offers: array{count: int, denominator: int, rate: float|null, issued: int, accepted: int, declined: int, silent: int},
 *     shares: array{total: int, by_market: list<array{key: string, count: int}>, by_origin: list<array{key: string, count: int}>},
 *     latency: array{median_ms: int|null, samples: int},
 *     generation: array{count: int, denominator: int, rate: float|null, successful: int, failed: int, routed_to_human: int, cancelled_by_pause: int}
 * }
 */
final class MetricsQuery
{
    private const FAILED = [GenerationOutcome::Timeout, GenerationOutcome::ProviderError, GenerationOutcome::Rejected];

    /**
     * A seeded event has no conversation row, so it names its conversation in the payload instead.
     */
    private const CONVERSATION = "coalesce(conversation_id::text, payload->>'conversation_ref')";

    private const OFFER = "payload->>'offer_id'";

    private const HANDOFF = "payload->>'handoff_id'";

    /**
     * @return Snapshot
     */
    public function forSource(EventSource $source): array
    {
        $engaged = $this->engaged($source);
        $handoffConversations = $this->distinct($source, [EventType::HandoffQueued], self::CONVERSATION);
        $issued = $this->distinct($source, [EventType::OfferIssued], self::OFFER);
        $accepted = $this->distinct($source, [EventType::OfferAccepted], self::OFFER);
        $declined = $this->distinct($source, [EventType::OfferDeclined], self::OFFER);
        $outcomes = $this->outcomes($source);

        $successful = $outcomes[GenerationOutcome::Published->value] ?? 0;
        $failed = array_sum(array_map(static fn (GenerationOutcome $outcome): int => $outcomes[$outcome->value] ?? 0, self::FAILED));
        $latency = $this->latency($source);

        return [
            'events' => $this->base($source)->count(),
            'engaged_conversations' => $engaged,
            'handoff' => [
                ...$this->ratio($handoffConversations, $engaged),
                'requests' => $this->distinct($source, [EventType::HandoffQueued], self::HANDOFF),
            ],
            'offers' => [
                ...$this->ratio($accepted, $issued),
                'issued' => $issued,
                'accepted' => $accepted,
                'declined' => $declined,
                'silent' => max(0, $issued - $accepted - $declined),
            ],
            'shares' => [
                'total' => $this->base($source)->where('type', EventType::PublicLinkShare->value)->count(),
                'by_market' => $this->sharesBy($source, 'marketplace_country', 'none'),
                'by_origin' => $this->sharesBy($source, 'origin_country', 'unknown'),
            ],
            'latency' => $latency,
            'generation' => [
                ...$this->ratio($failed, $failed + $successful),
                'successful' => $successful,
                'failed' => $failed,
                'routed_to_human' => $outcomes[GenerationOutcome::CancelledHandoff->value] ?? 0,
                'cancelled_by_pause' => $outcomes[GenerationOutcome::CancelledPause->value] ?? 0,
            ],
        ];
    }

    private function base(EventSource $source): Builder
    {
        return DB::table('events')->where('source', $source->value);
    }

    /**
     * Distinct conversations where a fan sent a message or a handoff request was queued.
     */
    private function engaged(EventSource $source): int
    {
        return $this->distinct($source, [EventType::FanMessage, EventType::HandoffQueued], self::CONVERSATION);
    }

    /**
     * @param  list<EventType>  $types
     * @param  literal-string  $expression
     */
    private function distinct(EventSource $source, array $types, string $expression): int
    {
        return (int) $this->base($source)
            ->whereIn('type', array_map(static fn (EventType $type): string => $type->value, $types))
            ->whereRaw("{$expression} is not null")
            ->selectRaw("count(distinct {$expression}) as total")
            ->value('total');
    }

    /**
     * @return array<string, int>
     */
    private function outcomes(EventSource $source): array
    {
        $rows = $this->base($source)
            ->where('type', EventType::GenerationOutcome->value)
            ->selectRaw("payload->>'outcome' as outcome, count(*) as total")
            ->groupByRaw("payload->>'outcome'")
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row->outcome] = (int) $row->total;
        }

        return $counts;
    }

    /**
     * @return array{median_ms: int|null, samples: int}
     */
    private function latency(EventSource $source): array
    {
        $row = $this->base($source)
            ->where('type', EventType::GenerationOutcome->value)
            ->whereRaw("payload->>'outcome' = ?", [GenerationOutcome::Published->value])
            ->selectRaw("percentile_cont(0.5) within group (order by (payload->>'latency_ms')::numeric) as median, count(*) as samples")
            ->first();

        return [
            'median_ms' => $row === null || $row->median === null ? null : (int) round((float) $row->median),
            'samples' => $row === null ? 0 : (int) $row->samples,
        ];
    }

    /**
     * @param  literal-string  $field
     * @param  literal-string  $missing
     * @return list<array{key: string, count: int}>
     */
    private function sharesBy(EventSource $source, string $field, string $missing): array
    {
        $bucket = "coalesce(payload->>'{$field}', '{$missing}')";

        $rows = $this->base($source)
            ->where('type', EventType::PublicLinkShare->value)
            ->selectRaw("{$bucket} as bucket, count(*) as total")
            ->groupByRaw($bucket)
            ->orderByDesc('total')
            ->orderByRaw("{$bucket} collate \"C\"")
            ->get();

        return array_values($rows->map(static fn (object $row): array => ['key' => (string) $row->bucket, 'count' => (int) $row->total])->all());
    }

    /**
     * @return Ratio
     */
    private function ratio(int $count, int $denominator): array
    {
        return ['count' => $count, 'denominator' => $denominator, 'rate' => $denominator === 0 ? null : $count / $denominator];
    }
}
