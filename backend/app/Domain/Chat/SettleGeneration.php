<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Message;
use Illuminate\Support\Facades\Log;

final class SettleGeneration
{
    /**
     * Must run inside the caller's transaction, with the conversation row locked.
     */
    public function handle(Generation $generation, GenerationStatus $status, GenerationOutcome $outcome): void
    {
        $fanMessage = Message::query()->findOrFail($generation->fan_message_id);
        $latencyMs = (int) $fanMessage->created_at?->diffInMilliseconds(now(), true);

        $generation->update([
            'status' => $status,
            'outcome' => $outcome,
            'latency_ms' => $latencyMs,
            'completed_at' => now(),
        ]);

        Event::record(
            EventType::GenerationOutcome,
            "generation:{$generation->id}:outcome",
            $generation->conversation_id,
            [
                'generation_id' => $generation->id,
                'outcome' => $outcome->value,
                'latency_ms' => $latencyMs,
                'provider_mode' => $generation->provider_mode,
                'model' => $generation->model,
            ],
        );

        Log::info('generation.settled', [
            'conversation_id' => $generation->conversation_id,
            'generation_id' => $generation->id,
            'fan_message_id' => $generation->fan_message_id,
            'attempt' => $generation->attempt,
            'outcome' => $outcome->value,
            'elapsed_ms' => $latencyMs,
        ]);
    }

    /**
     * Discards the pending generation of a conversation, so its output can never publish.
     * Must run inside the caller's transaction, with the conversation row locked.
     */
    public function cancelPending(int $conversationId, GenerationOutcome $outcome): void
    {
        $pending = Generation::query()
            ->where('conversation_id', $conversationId)
            ->where('status', GenerationStatus::Pending)
            ->lockForUpdate()
            ->first();

        if ($pending !== null) {
            $this->handle($pending, GenerationStatus::Cancelled, $outcome);
        }
    }
}
