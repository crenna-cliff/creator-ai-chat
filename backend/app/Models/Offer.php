<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OfferState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['conversation_id', 'message_id', 'catalogue_item_id', 'amount_cents', 'currency', 'issued_at', 'state', 'decided_at'])]
class Offer extends Model
{
    protected function casts(): array
    {
        return [
            'state' => OfferState::class,
            'issued_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
