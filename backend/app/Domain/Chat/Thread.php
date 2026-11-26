<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Enums\ReplyStatus;
use App\Models\Conversation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\Offer;
use Illuminate\Support\Collection;

final readonly class Thread
{
    /**
     * @param  Collection<int, Message>  $messages
     * @param  Collection<int, Handoff>  $requests  every human request of the conversation, oldest first
     * @param  string|null  $savedShoppingCountry  the fan's saved market, if they chose to save one
     */
    public function __construct(
        public Conversation $conversation,
        public Collection $messages,
        public ReplyStatus $replyStatus,
        public Collection $requests,
        public ?Offer $offer = null,
        public ?string $savedShoppingCountry = null,
    ) {}
}
