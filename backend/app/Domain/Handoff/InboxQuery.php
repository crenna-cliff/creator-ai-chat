<?php

declare(strict_types=1);

namespace App\Domain\Handoff;

use App\Enums\HandoffStatus;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Collection;

final class InboxQuery
{
    private const RECENTLY_ANSWERED = 10;

    /**
     * Open requests for the user's role, then the latest answered ones. Each carries its context messages as a relation.
     *
     * @return Collection<int, Handoff>
     */
    public function forUser(User $user): Collection
    {
        $base = fn () => Handoff::query()->with(['conversation.fan', 'triggerMessage', 'assignee'])->where('target_role', $user->role);

        $open = $base()->whereIn('status', [HandoffStatus::Queued, HandoffStatus::Claimed])->oldest('id')->get();
        $answered = $base()->where('status', HandoffStatus::Answered)->latest('answered_at')->limit(self::RECENTLY_ANSWERED)->get();

        $handoffs = $open->concat($answered)->values();

        $messages = Message::query()
            ->with('author')
            ->whereIn('id', $handoffs->flatMap(fn (Handoff $handoff): array => $handoff->context_message_ids)->unique()->all())
            ->get()
            ->keyBy('id');

        foreach ($handoffs as $handoff) {
            $handoff->setRelation('contextMessages', $messages->only($handoff->context_message_ids)->sortKeys()->values());
        }

        return $handoffs;
    }
}
