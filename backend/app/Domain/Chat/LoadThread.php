<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Enums\GenerationStatus;
use App\Enums\ReplyStatus;
use App\Models\Conversation;
use App\Models\FanPreference;
use App\Models\Generation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\Offer;

final class LoadThread
{
    private const PAGE = 100;

    public function handle(Conversation $conversation, ?int $after): Thread
    {
        $query = Message::query()->with(['author', 'linkShare', 'offer'])->where('conversation_id', $conversation->id);

        $messages = $after === null
            ? $query->latest('id')->limit(self::PAGE)->get()->reverse()->values()
            : $query->where('id', '>', $after)->oldest('id')->limit(self::PAGE)->get();

        $latest = Generation::query()->where('conversation_id', $conversation->id)->latest('id')->first();

        $replyStatus = match ($latest?->status) {
            GenerationStatus::Pending => ReplyStatus::Pending,
            GenerationStatus::Failed => ReplyStatus::Failed,
            default => ReplyStatus::Idle,
        };

        $requests = Handoff::query()->with('assignee')->where('conversation_id', $conversation->id)->oldest('id')->get();

        $offer = Offer::query()->where('conversation_id', $conversation->id)->first();
        $saved = FanPreference::query()->where('user_id', $conversation->fan_id)->value('shopping_country');

        return new Thread(
            $conversation->loadMissing(['fan', 'activeHuman', 'creator']),
            $messages,
            $replyStatus,
            $requests,
            $offer,
            is_string($saved) ? $saved : null,
        );
    }
}
