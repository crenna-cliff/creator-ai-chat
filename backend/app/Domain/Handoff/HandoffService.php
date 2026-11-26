<?php

declare(strict_types=1);

namespace App\Domain\Handoff;

use App\Domain\Chat\SendHumanReply;
use App\Domain\ConflictException;
use App\Enums\EventType;
use App\Enums\HandoffReason;
use App\Enums\HandoffStatus;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;
use App\Notifications\HandoffQueued;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Owns the request state machine: queued, claimed, answered. The server decides the target role from the reason.
 */
final class HandoffService
{
    private const FALLBACK_CONTEXT = 4;

    public function __construct(private readonly SendHumanReply $sendHumanReply) {}

    /**
     * Creates the request for the reason's target role, or adds the message to the one already open for that role.
     * Must run inside the caller's transaction, with the conversation row locked.
     *
     * @param  list<int>  $refs  message ids the proposer pointed at, checked against the thread
     */
    public function queue(Conversation $conversation, Message $trigger, HandoffReason $reason, array $refs = []): Handoff
    {
        $contextIds = $this->contextIds($conversation, $trigger, $refs);
        $open = $this->latestOpen($conversation->id, $reason->targetRole());

        if ($open !== null) {
            $this->attach($open, $trigger, $contextIds);

            return $open;
        }

        $handoff = Handoff::query()->create([
            'conversation_id' => $conversation->id,
            'trigger_message_id' => $trigger->id,
            'context_message_ids' => $contextIds,
            'reason' => $reason,
            'target_role' => $reason->targetRole(),
            'status' => HandoffStatus::Queued,
            'queued_at' => now(),
        ]);

        $trigger->update(['handoff_id' => $handoff->id]);

        $this->notify($conversation, $handoff, $trigger->body);

        Event::record(EventType::HandoffQueued, "handoff:{$handoff->id}:queued", $conversation->id, [
            'handoff_id' => $handoff->id,
            'reason' => $reason->value,
            'target_role' => $reason->targetRole()->value,
        ]);

        Log::info('handoff.queued', [
            'conversation_id' => $conversation->id,
            'handoff_id' => $handoff->id,
            'message_id' => $trigger->id,
            'reason' => $reason->value,
        ]);

        return $handoff;
    }

    /**
     * Links a follow-up message to a request that is already open.
     * Must run inside the caller's transaction, with the conversation row locked.
     *
     * @param  list<int>  $contextIds
     */
    public function attach(Handoff $handoff, Message $message, array $contextIds = []): void
    {
        $message->update(['handoff_id' => $handoff->id]);

        $merged = array_values(array_unique([...$handoff->context_message_ids, ...$contextIds, $message->id]));
        sort($merged);

        $handoff->update(['context_message_ids' => $merged]);
    }

    public function latestOpen(int $conversationId, ?UserRole $target = null): ?Handoff
    {
        return Handoff::query()
            ->where('conversation_id', $conversationId)
            ->whereIn('status', [HandoffStatus::Queued, HandoffStatus::Claimed])
            ->when($target !== null, fn ($query) => $query->where('target_role', $target))
            ->latest('id')
            ->first();
    }

    /**
     * @return Collection<int, Handoff>
     */
    public function open(int $conversationId): Collection
    {
        return Handoff::query()
            ->with('assignee')
            ->where('conversation_id', $conversationId)
            ->whereIn('status', [HandoffStatus::Queued, HandoffStatus::Claimed])
            ->oldest('id')
            ->get();
    }

    public function claim(Handoff $handoff, User $user): Handoff
    {
        return DB::transaction(function () use ($handoff, $user): Handoff {
            $locked = $this->lock($handoff);

            if ($locked->status !== HandoffStatus::Queued) {
                throw new ConflictException('This request has already been claimed.');
            }

            $locked->update(['status' => HandoffStatus::Claimed, 'assignee_id' => $user->id, 'claimed_at' => now()]);

            Event::record(EventType::HandoffClaimed, "handoff:{$locked->id}:claimed", $locked->conversation_id, [
                'handoff_id' => $locked->id,
            ]);

            Log::info('handoff.claimed', ['conversation_id' => $locked->conversation_id, 'handoff_id' => $locked->id, 'user_id' => $user->id]);

            return $locked;
        });
    }

    /**
     * The assignee's message in the thread, linked to the request. An answer also closes the request.
     */
    public function reply(Handoff $handoff, User $user, string $body, bool $answered): Message
    {
        return DB::transaction(function () use ($handoff, $user, $body, $answered): Message {
            $locked = $this->lock($handoff);
            $this->assertClaimed($locked);

            $message = $this->sendHumanReply->handle($locked->conversation()->firstOrFail(), $user, $body, $locked);

            if ($answered) {
                $this->close($locked);
            }

            return $message;
        });
    }

    public function markAnswered(Handoff $handoff): Handoff
    {
        return DB::transaction(function () use ($handoff): Handoff {
            $locked = $this->lock($handoff);
            $this->assertClaimed($locked);
            $this->close($locked);

            return $locked;
        });
    }

    private function lock(Handoff $handoff): Handoff
    {
        Conversation::query()->whereKey($handoff->conversation_id)->lockForUpdate()->firstOrFail();

        return Handoff::query()->whereKey($handoff->id)->lockForUpdate()->firstOrFail();
    }

    private function assertClaimed(Handoff $handoff): void
    {
        if ($handoff->status === HandoffStatus::Answered) {
            throw new ConflictException('This request has already been answered.');
        }

        if ($handoff->status !== HandoffStatus::Claimed) {
            throw new ConflictException('Claim the request first.');
        }
    }

    private function close(Handoff $handoff): void
    {
        $handoff->update(['status' => HandoffStatus::Answered, 'answered_at' => now()]);

        Event::record(EventType::HandoffAnswered, "handoff:{$handoff->id}:answered", $handoff->conversation_id, [
            'handoff_id' => $handoff->id,
        ]);

        Log::info('handoff.answered', ['conversation_id' => $handoff->conversation_id, 'handoff_id' => $handoff->id]);
    }

    /**
     * The trigger, the proposed references that really belong to this thread, and a few preceding turns when nothing else points at context.
     *
     * @param  list<int>  $refs
     * @return list<int>
     */
    private function contextIds(Conversation $conversation, Message $trigger, array $refs): array
    {
        $valid = $refs === [] ? [] : Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '<=', $trigger->id)
            ->whereIn('id', $refs)
            ->pluck('id')
            ->all();

        $ids = array_values(array_unique([...$valid, $trigger->id]));

        if (count($ids) === 1) {
            $previous = Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('id', '<', $trigger->id)
                ->latest('id')
                ->limit(self::FALLBACK_CONTEXT)
                ->pluck('id')
                ->all();

            $ids = array_values(array_unique([...$previous, $trigger->id]));
        }

        sort($ids);

        return array_map(intval(...), $ids);
    }

    private function notify(Conversation $conversation, Handoff $handoff, string $question): void
    {
        $recipients = $handoff->target_role === UserRole::Creator
            ? User::query()->whereKey($conversation->creator_id)->get()
            : User::query()->where('role', UserRole::Team)->get();

        Notification::send($recipients, new HandoffQueued($handoff, $question));
    }
}
