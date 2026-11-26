<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Offer;
use App\Models\User;

class OfferPolicy
{
    /**
     * Only the fan the offer was made to accepts or declines it.
     */
    public function decide(User $user, Offer $offer): bool
    {
        return $user->isFan() && $offer->conversation()->where('fan_id', $user->id)->exists();
    }
}
