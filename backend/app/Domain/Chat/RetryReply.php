<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Domain\ConflictException;
use App\Enums\GenerationStatus;
use App\Models\Conversation;
use App\Models\Generation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

final class RetryReply
{
    public function __construct(private readonly QueueGeneration $queueGeneration) {}

    public function handle(Conversation $conversation): Generation
    {
        return DB::transaction(function () use ($conversation): Generation {
            $locked = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            $latest = Generation::query()->where('conversation_id', $locked->id)->latest('id')->first();

            if ($latest === null) {
                throw new ConflictException('There is no reply to retry.');
            }

            if ($latest->status === GenerationStatus::Pending || $latest->status === GenerationStatus::Published) {
                return $latest;
            }

            if (! $locked->aiRepliesEnabled()) {
                throw new ConflictException('AI replies are paused in this conversation.');
            }

            if ($latest->status === GenerationStatus::Cancelled) {
                throw new ConflictException('There is no failed reply to retry.');
            }

            $fanMessage = Message::query()->findOrFail($latest->fan_message_id);
            $alreadyAnswered = Message::query()->where('origin_fan_message_id', $fanMessage->id)->exists();

            if ($alreadyAnswered || $fanMessage->handoff_id !== null) {
                return $latest;
            }

            return $this->queueGeneration->handle($fanMessage);
        });
    }
}
