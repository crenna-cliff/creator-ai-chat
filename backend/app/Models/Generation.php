<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['conversation_id', 'fan_message_id', 'attempt', 'status', 'outcome', 'provider_mode', 'model', 'persona_version', 'latency_ms', 'started_at', 'completed_at'])]
class Generation extends Model
{
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'outcome' => GenerationOutcome::class,
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function fanMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'fan_message_id');
    }
}
