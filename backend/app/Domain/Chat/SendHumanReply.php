<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Enums\AuthorType;
use App\Enums\HandoffStatus;
use App\Models\Conversation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;

/**
 * Authorisation (claimed request or takeover) is checked by the ConversationPolicy before this runs.
 */
final class SendHumanReply
{
    public function handle(Conversation $conversation, User $human, string $body, ?Handoff $handoff = null): Message
    {
        $handoff ??= Handoff::query()
            ->where('conversation_id', $conversation->id)
            ->where('assignee_id', $human->id)
            ->where('status', HandoffStatus::Claimed)
            ->latest('id')
            ->first();

        return Message::query()->create([
            'conversation_id' => $conversation->id,
            'author_type' => $human->isCreator() ? AuthorType::Creator : AuthorType::Team,
            'author_id' => $human->id,
            'body' => $body,
            'handoff_id' => $handoff?->id,
        ]);
    }
}
