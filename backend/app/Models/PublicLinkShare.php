<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['conversation_id', 'message_id', 'card_id', 'origin_country', 'origin_country_source', 'resolved_country', 'resolved_country_source', 'marketplace_country', 'title', 'description', 'link_label', 'destination_url', 'original_creator_url', 'shared_at'])]
class PublicLinkShare extends Model
{
    protected function casts(): array
    {
        return [
            'shared_at' => 'datetime',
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
