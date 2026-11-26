<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\AI\ValidatedReply;
use App\Domain\Handoff\HandoffService;
use App\Domain\Offer\OfferService;
use App\Domain\Routing\ShareCard;
use App\Enums\AuthorType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Models\Conversation;
use App\Models\Generation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

final class PublishReply
{
    public function __construct(
        private readonly QueueGeneration $queueGeneration,
        private readonly ShareCard $shareCard,
        private readonly SettleGeneration $settleGeneration,
        private readonly HandoffService $handoffs,
        private readonly OfferService $offers,
    ) {}

    public function publish(int $generationId, ValidatedReply $reply): ?Message
    {
        return DB::transaction(function () use ($generationId, $reply): ?Message {
            $locked = $this->lockPending($generationId);

            if ($locked === null) {
                return null;
            }

            [$generation, $conversation] = $locked;

            if (! $conversation->aiRepliesEnabled()) {
                $this->settle($generation, GenerationStatus::Cancelled, GenerationOutcome::CancelledPause);

                return null;
            }

            $fanMessage = Message::query()->findOrFail($generation->fan_message_id);

            if ($fanMessage->handoff_id !== null) {
                $this->settle($generation, GenerationStatus::Cancelled, GenerationOutcome::CancelledHandoff);

                return null;
            }

            $alreadyAnswered = Message::query()->where('origin_fan_message_id', $generation->fan_message_id)->exists();

            if ($alreadyAnswered) {
                $this->settle($generation, GenerationStatus::Cancelled, GenerationOutcome::Duplicate);

                return null;
            }

            $message = Message::query()->create([
                'conversation_id' => $conversation->id,
                'author_type' => AuthorType::Ai,
                'body' => $reply->text,
                'origin_fan_message_id' => $generation->fan_message_id,
            ]);

            if ($reply->cardId !== null) {
                $this->shareCard->handle($conversation, $message, $reply->cardId, $reply->market);
            }

            $this->applyProposals($conversation, $fanMessage, $message, $reply);

            $this->settle($generation, GenerationStatus::Published, GenerationOutcome::Published);
            $this->queueLatestUnanswered($conversation, $generation);

            return $message;
        });
    }

    public function fail(int $generationId, GenerationOutcome $outcome): void
    {
        DB::transaction(function () use ($generationId, $outcome): void {
            $locked = $this->lockPending($generationId);

            if ($locked === null) {
                return;
            }

            [$generation, $conversation] = $locked;

            $this->settle($generation, GenerationStatus::Failed, $outcome);
            $this->queueLatestUnanswered($conversation, $generation);
        });
    }

    /**
     * @return array{0: Generation, 1: Conversation}|null
     */
    private function lockPending(int $generationId): ?array
    {
        $conversationId = Generation::query()->whereKey($generationId)->value('conversation_id');

        if ($conversationId === null) {
            return null;
        }

        $conversation = Conversation::query()->whereKey($conversationId)->lockForUpdate()->firstOrFail();

        $generation = Generation::query()->whereKey($generationId)->lockForUpdate()->first();

        if ($generation === null || $generation->status !== GenerationStatus::Pending) {
            return null;
        }

        return [$generation, $conversation];
    }

    private function settle(Generation $generation, GenerationStatus $status, GenerationOutcome $outcome): void
    {
        $this->settleGeneration->handle($generation, $status, $outcome);
    }

    /**
     * The server decides what the model's proposals mean. A handoff becomes a new request, or a detail for the request already
     * open for that role. An offer is issued only when the gate still allows it, which an open request now prevents.
     */
    private function applyProposals(Conversation $conversation, Message $fanMessage, Message $reply, ValidatedReply $validated): void
    {
        if ($validated->handoffReason !== null) {
            $handoff = $this->handoffs->queue($conversation, $fanMessage, $validated->handoffReason, $validated->refs);
            $reply->update(['handoff_id' => $handoff->id]);
        }

        if ($validated->offerId !== null) {
            $this->offers->issue($conversation, $fanMessage, $reply, $validated->offerId);
        }
    }

    private function queueLatestUnanswered(Conversation $conversation, Generation $settled): void
    {
        if (! $conversation->aiRepliesEnabled()) {
            return;
        }

        $latest = Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('author_type', AuthorType::Fan)
            ->whereNull('handoff_id')
            ->latest('id')
            ->first();

        if ($latest === null || $latest->id <= $settled->fan_message_id) {
            return;
        }

        $answered = Message::query()->where('origin_fan_message_id', $latest->id)->exists();

        if (! $answered) {
            $this->queueGeneration->handle($latest);
        }
    }
}
