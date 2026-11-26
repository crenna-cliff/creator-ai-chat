<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EventSource;
use App\Enums\EventType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['type', 'source', 'unique_key', 'conversation_id', 'payload', 'occurred_at'])]
class Event extends Model
{
    protected function casts(): array
    {
        return [
            'type' => EventType::class,
            'source' => EventSource::class,
            'payload' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function record(
        EventType $type,
        string $uniqueKey,
        ?int $conversationId,
        array $payload = [],
        EventSource $source = EventSource::Live,
        ?CarbonInterface $occurredAt = null,
    ): void {
        static::query()->insertOrIgnore([
            'type' => $type->value,
            'source' => $source->value,
            'unique_key' => $uniqueKey,
            'conversation_id' => $conversationId,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'occurred_at' => $occurredAt ?? now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
