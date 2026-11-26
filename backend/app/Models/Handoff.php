<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HandoffReason;
use App\Enums\HandoffStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['conversation_id', 'trigger_message_id', 'context_message_ids', 'reason', 'target_role', 'status', 'assignee_id', 'queued_at', 'claimed_at', 'answered_at'])]
class Handoff extends Model
{
    protected function casts(): array
    {
        return [
            'context_message_ids' => 'array',
            'reason' => HandoffReason::class,
            'target_role' => UserRole::class,
            'status' => HandoffStatus::class,
            'queued_at' => 'datetime',
            'claimed_at' => 'datetime',
            'answered_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function triggerMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'trigger_message_id');
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
