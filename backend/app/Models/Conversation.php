<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HandoffStatus;
use App\Enums\PauseSource;
use App\Enums\ReplyMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['fan_id', 'creator_id', 'reply_mode', 'active_human_id', 'pause_source', 'locale', 'origin_country', 'origin_country_source'])]
class Conversation extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = [
        'reply_mode' => 'ai',
        'locale' => 'en',
    ];

    protected function casts(): array
    {
        return [
            'reply_mode' => ReplyMode::class,
            'pause_source' => PauseSource::class,
        ];
    }

    /**
     * AI may answer only when the thread is in AI mode and the creator has not paused AI everywhere.
     */
    public function aiRepliesEnabled(): bool
    {
        return $this->reply_mode === ReplyMode::Ai && ! (bool) $this->creator()->value('ai_paused');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function fan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fan_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function activeHuman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'active_human_id');
    }

    /**
     * @return HasMany<Handoff, $this>
     */
    public function handoffs(): HasMany
    {
        return $this->hasMany(Handoff::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return HasOne<Message, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /**
     * @return HasOne<Handoff, $this>
     */
    public function openHandoff(): HasOne
    {
        return $this->hasOne(Handoff::class)->ofMany(['id' => 'max'], fn (Builder $handoffs) => $handoffs->whereIn('status', [HandoffStatus::Queued, HandoffStatus::Claimed]));
    }

    /**
     * @return HasMany<Generation, $this>
     */
    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class);
    }

    /**
     * @return HasOne<Offer, $this>
     */
    public function offer(): HasOne
    {
        return $this->hasOne(Offer::class);
    }
}
