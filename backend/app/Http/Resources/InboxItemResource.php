<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\PauseSource;
use App\Enums\ReplyMode;
use App\Models\Handoff;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use LogicException;

/**
 * @mixin Handoff
 */
class InboxItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $conversation = $this->conversation ?? throw new LogicException('A request always belongs to a conversation.');
        $assignee = $this->assignee;

        /** @var Collection<int, Message> $context */
        $context = $this->resource->relationLoaded('contextMessages')
            ? $this->resource->getRelation('contextMessages')
            : Message::query()->with('author')->whereIn('id', $this->context_message_ids)->oldest('id')->get();

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'reason' => $this->reason->value,
            'reason_label' => $this->reason->label(),
            'target_role' => $this->target_role->value,
            'question' => $this->triggerMessage?->body,
            'context' => $context->map(fn (Message $message): array => [
                'id' => $message->id,
                'author_type' => $message->author_type->value,
                'author_label' => $message->author_type->label(),
                'author_name' => $message->author?->name,
                'body' => $message->body,
            ])->values()->all(),
            'conversation' => [
                'id' => $conversation->id,
                'fan_name' => $conversation->fan?->name,
                'fan_handle' => $conversation->fan?->handle,
                'reply_mode' => $conversation->reply_mode->value,
                'fan_requested_human_only' => $conversation->reply_mode === ReplyMode::HumanOnly && $conversation->pause_source === PauseSource::FanRequest,
            ],
            'assignee' => $assignee === null ? null : ['id' => $assignee->id, 'name' => $assignee->name],
            'mine' => $user !== null && $this->assignee_id === $user->id,
            'can_claim' => $user !== null && $this->status->value === 'queued' && $user->can('claim', $this->resource),
            'queued_at' => $this->queued_at->toIso8601String(),
            'claimed_at' => $this->claimed_at?->toIso8601String(),
            'answered_at' => $this->answered_at?->toIso8601String(),
        ];
    }
}
