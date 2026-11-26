<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Enums\GenerationStatus;
use App\Jobs\GenerateReply;
use App\Models\Generation;
use App\Models\Message;

final class QueueGeneration
{
    /**
     * Must run inside the caller's transaction, with the conversation row locked.
     */
    public function handle(Message $fanMessage): Generation
    {
        $attempt = (int) Generation::query()->where('fan_message_id', $fanMessage->id)->max('attempt') + 1;

        $generation = Generation::query()->create([
            'conversation_id' => $fanMessage->conversation_id,
            'fan_message_id' => $fanMessage->id,
            'attempt' => $attempt,
            'status' => GenerationStatus::Pending,
            'provider_mode' => (string) config('ai.provider'),
            'persona_version' => (string) config('persona.'.(string) config('ai.persona').'.version'),
            'started_at' => now(),
        ]);

        GenerateReply::dispatch($generation->id)->afterCommit();

        return $generation;
    }
}
