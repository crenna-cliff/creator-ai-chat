<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\HandoffStatus;
use App\Enums\ReplyMode;
use App\Models\Conversation;
use App\Models\Handoff;
use App\Models\User;

class ConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function viewOwn(User $user): bool
    {
        return $user->isFan();
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return match (true) {
            $user->isFan() => $conversation->fan_id === $user->id,
            $user->isCreator() => $conversation->creator_id === $user->id,
            default => $user->isTeam(),
        };
    }

    public function send(User $user, Conversation $conversation): bool
    {
        return $user->isFan() && $conversation->fan_id === $user->id;
    }

    /**
     * A person writes in the thread only as the assignee of a claimed request, or as the one who took the chat over.
     */
    public function reply(User $user, Conversation $conversation): bool
    {
        return $this->canActAsHuman($user, $conversation)
            && ($this->isActiveHuman($user, $conversation) || $this->hasClaimed($user, $conversation));
    }

    /**
     * Taking over is separate from claiming. The chat's own creator may join without a request; the team only as the
     * assignee of a claimed request.
     */
    public function takeOver(User $user, Conversation $conversation): bool
    {
        return $this->canActAsHuman($user, $conversation)
            && ($this->isOwnCreator($user, $conversation) || $this->hasClaimed($user, $conversation));
    }

    public function release(User $user, Conversation $conversation): bool
    {
        return $this->canActAsHuman($user, $conversation)
            && ($this->isActiveHuman($user, $conversation) || $this->hasClaimed($user, $conversation));
    }

    private function canActAsHuman(User $user, Conversation $conversation): bool
    {
        return $user->isStaff() && $this->view($user, $conversation);
    }

    private function isOwnCreator(User $user, Conversation $conversation): bool
    {
        return $user->isCreator() && $conversation->creator_id === $user->id;
    }

    private function isActiveHuman(User $user, Conversation $conversation): bool
    {
        return $conversation->reply_mode === ReplyMode::HumanOnly && $conversation->active_human_id === $user->id;
    }

    private function hasClaimed(User $user, Conversation $conversation): bool
    {
        return Handoff::query()
            ->where('conversation_id', $conversation->id)
            ->where('assignee_id', $user->id)
            ->where('status', HandoffStatus::Claimed)
            ->exists();
    }
}
