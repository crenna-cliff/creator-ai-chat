<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class MetricsPolicy
{
    /**
     * The dashboard is for Nova and her team. Fans never see aggregate numbers.
     */
    public function view(User $user): bool
    {
        return $user->isStaff();
    }
}
