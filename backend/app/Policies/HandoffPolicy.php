<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Handoff;
use App\Models\User;

class HandoffPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    /**
     * Nova claims creator requests, the team claims support requests.
     */
    public function claim(User $user, Handoff $handoff): bool
    {
        return $user->isStaff() && $user->role === $handoff->target_role;
    }

    public function respond(User $user, Handoff $handoff): bool
    {
        return $user->isStaff() && $handoff->assignee_id === $user->id;
    }
}
