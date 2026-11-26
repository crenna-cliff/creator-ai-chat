<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuthorType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['conversation_id', 'author_type', 'author_id', 'body', 'client_request_id', 'origin_fan_message_id', 'handoff_id'])]
class Message extends Model
{
    protected function casts(): array
    {
        return [
            'author_type' => AuthorType::class,
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<Handoff, $this>
     */
    public function handoff(): BelongsTo
    {
        return $this->belongsTo(Handoff::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return HasOne<PublicLinkShare, $this>
     */
    public function linkShare(): HasOne
    {
        return $this->hasOne(PublicLinkShare::class);
    }

    /**
     * @return HasOne<Offer, $this>
     */
    public function offer(): HasOne
    {
        return $this->hasOne(Offer::class);
    }
}
