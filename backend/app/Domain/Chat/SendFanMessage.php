<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Domain\Handoff\DirectRequestRule;
use App\Domain\Handoff\HandoffService;
use App\Domain\Handoff\ReplyModeService;
use App\Domain\Handoff\StatusQuestionRule;
use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Enums\GenerationStatus;
use App\Enums\HandoffStatus;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SendFanMessage
{
    public function __construct(
        private readonly QueueGeneration $queueGeneration,
        private readonly DirectRequestRule $directRequests,
        private readonly StatusQuestionRule $statusQuestions,
        private readonly HandoffService $handoffs,
        private readonly ReplyModeService $replyMode,
    ) {}

    public function handle(Conversation $conversation, User $fan, string $body, string $clientRequestId): SentMessage
    {
        return DB::transaction(function () use ($conversation, $fan, $body, $clientRequestId): SentMessage {
            $locked = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            $existing = Message::query()
                ->where('conversation_id', $locked->id)
                ->where('client_request_id', $clientRequestId)
                ->first();

            if ($existing !== null) {
                return new SentMessage($existing, false);
            }

            $message = Message::query()->create([
                'conversation_id' => $locked->id,
                'author_type' => AuthorType::Fan,
                'author_id' => $fan->id,
                'body' => $body,
                'client_request_id' => $clientRequestId,
            ]);

            Event::record(EventType::FanMessage, "fan_message:{$message->id}", $locked->id, ['message_id' => $message->id]);

            if ($this->route($locked, $message)) {
                return new SentMessage($message, true);
            }

            $generationPending = Generation::query()
                ->where('conversation_id', $locked->id)
                ->where('status', GenerationStatus::Pending)
                ->exists();

            if ($locked->aiRepliesEnabled() && ! $generationPending) {
                $this->queueGeneration->handle($message);
            }

            return new SentMessage($message, true);
        });
    }

    /**
     * Rules that need no model: a direct request for a person, a question about a request's status, and
     * messages saved for the human while AI is paused. Returns true when the message needs no AI turn.
     */
    private function route(Conversation $conversation, Message $message): bool
    {
        $direct = $this->directRequests->classify($message->body);

        if ($direct !== null) {
            $this->handoffs->queue($conversation, $message, $direct->reason);

            if ($direct->humanOnly) {
                $this->replyMode->pauseForFan($conversation);
            }

            return true;
        }

        $open = $this->handoffs->latestOpen($conversation->id);

        if ($open === null) {
            return false;
        }

        if (! $conversation->aiRepliesEnabled()) {
            $this->handoffs->attach($open, $message);

            return true;
        }

        if ($this->statusQuestions->matches($message->body)) {
            $this->answerWithStatus($open, $message);

            return true;
        }

        return false;
    }

    private function answerWithStatus(Handoff $handoff, Message $question): void
    {
        $who = $handoff->target_role->requestLabel();
        $text = $handoff->status === HandoffStatus::Queued
            ? "Your request is waiting for {$who}. I can't give a time or promise an outcome, that comes from them."
            : "{$who} has picked up your request. A time or outcome has to come from them, not from me.";

        $this->handoffs->attach($handoff, $question);

        Message::query()->create([
            'conversation_id' => $question->conversation_id,
            'author_type' => AuthorType::Ai,
            'body' => $text,
            'origin_fan_message_id' => $question->id,
            'handoff_id' => $handoff->id,
        ]);
    }
}
