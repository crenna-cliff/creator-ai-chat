<?php

declare(strict_types=1);

namespace App\Domain\Handoff;

use App\Domain\Chat\SettleGeneration;
use App\Domain\ConflictException;
use App\Enums\GenerationOutcome;
use App\Enums\PauseSource;
use App\Enums\ReplyMode;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Thread-level AI pause, separate from the state of any request. Claiming a request never calls this.
 */
final class ReplyModeService
{
    public function __construct(private readonly SettleGeneration $settleGeneration) {}

    /**
     * The fan asked for human-only replies. Must run inside the caller's transaction, with the conversation row locked.
     */
    public function pauseForFan(Conversation $conversation): void
    {
        if ($conversation->reply_mode === ReplyMode::Ai) {
            $conversation->update(['reply_mode' => ReplyMode::HumanOnly, 'pause_source' => PauseSource::FanRequest]);
        }

        $this->settleGeneration->cancelPending($conversation->id, GenerationOutcome::CancelledPause);

        Log::info('reply_mode.paused', ['conversation_id' => $conversation->id, 'source' => PauseSource::FanRequest->value]);
    }

    public function takeOver(Conversation $conversation, User $human): void
    {
        DB::transaction(function () use ($conversation, $human): void {
            $locked = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if ($locked->reply_mode === ReplyMode::HumanOnly && $locked->active_human_id !== null && $locked->active_human_id !== $human->id) {
                throw new ConflictException('Someone else has already taken over this chat.');
            }

            $locked->update([
                'reply_mode' => ReplyMode::HumanOnly,
                'active_human_id' => $human->id,
                'pause_source' => $locked->pause_source ?? PauseSource::Takeover,
            ]);

            $this->settleGeneration->cancelPending($locked->id, GenerationOutcome::CancelledPause);

            Log::info('reply_mode.taken_over', ['conversation_id' => $locked->id, 'user_id' => $human->id]);
        });
    }

    public function release(Conversation $conversation): void
    {
        DB::transaction(function () use ($conversation): void {
            $locked = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if ($locked->reply_mode === ReplyMode::Ai) {
                return;
            }

            if ($locked->pause_source === PauseSource::FanRequest) {
                throw new ConflictException('The fan asked for human-only replies, so AI replies stay off.');
            }

            $this->resume($locked);
        });
    }

    /**
     * The fan withdraws their own human-only request. A takeover by a person is not theirs to undo.
     */
    public function resumeForFan(Conversation $conversation): void
    {
        DB::transaction(function () use ($conversation): void {
            $locked = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if ($locked->reply_mode === ReplyMode::Ai) {
                return;
            }

            if ($locked->pause_source !== PauseSource::FanRequest) {
                throw new ConflictException('A person has taken over this chat, so only they can hand it back.');
            }

            $this->resume($locked);
        });
    }

    /**
     * The creator's switch: AI stops answering in every thread, and what was in flight is discarded.
     */
    public function setCreatorPause(User $creator, bool $paused): void
    {
        DB::transaction(function () use ($creator, $paused): void {
            User::query()->whereKey($creator->id)->update(['ai_paused' => $paused]);

            if (! $paused) {
                return;
            }

            $conversationIds = Conversation::query()->where('creator_id', $creator->id)->pluck('id');

            foreach ($conversationIds as $conversationId) {
                Conversation::query()->whereKey($conversationId)->lockForUpdate()->firstOrFail();
                $this->settleGeneration->cancelPending($conversationId, GenerationOutcome::CancelledPause);
            }

            Log::info('creator.ai_paused', ['user_id' => $creator->id]);
        });
    }

    private function resume(Conversation $conversation): void
    {
        $conversation->update(['reply_mode' => ReplyMode::Ai, 'active_human_id' => null, 'pause_source' => null]);

        Log::info('reply_mode.released', ['conversation_id' => $conversation->id]);
    }
}
