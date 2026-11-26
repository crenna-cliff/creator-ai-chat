<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Handoff;
use Illuminate\Notifications\Notification;

final class HandoffQueued extends Notification
{
    public function __construct(private readonly Handoff $handoff, private readonly string $question) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'handoff.queued';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'handoff_id' => $this->handoff->id,
            'conversation_id' => $this->handoff->conversation_id,
            'reason' => $this->handoff->reason->value,
            'target_role' => $this->handoff->target_role->value,
            'question' => $this->question,
            'context_message_ids' => $this->handoff->context_message_ids,
        ];
    }
}
