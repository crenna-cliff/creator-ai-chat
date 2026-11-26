<?php

declare(strict_types=1);

namespace App\Jobs;

use App\AI\GenerationValidator;
use App\AI\InvalidGenerationException;
use App\AI\Persona;
use App\AI\ProviderFailedException;
use App\AI\ProviderTimeoutException;
use App\AI\ReplyProvider;
use App\AI\ReplyRequest;
use App\Domain\Chat\PublishReply;
use App\Domain\Handoff\HandoffService;
use App\Domain\Offer\OfferService;
use App\Domain\Routing\Card;
use App\Domain\Routing\Catalogue;
use App\Domain\Routing\CatalogueOffer;
use App\Enums\AuthorType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Models\Conversation;
use App\Models\Generation;
use App\Models\Handoff;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GenerateReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public readonly int $generationId)
    {
        $this->timeout = intdiv((int) config('ai.timeout_ms'), 1000) + 10;
    }

    public function handle(
        ReplyProvider $provider,
        PublishReply $publishReply,
        GenerationValidator $validator,
        Catalogue $catalogue,
        Persona $persona,
        OfferService $offers,
        HandoffService $handoffs,
    ): void {
        $generation = Generation::query()->find($this->generationId);

        if ($generation === null || $generation->status !== GenerationStatus::Pending) {
            return;
        }

        $generation->update(['model' => $provider->model()]);

        $fanMessage = Message::query()->findOrFail($generation->fan_message_id);
        $conversation = Conversation::query()->findOrFail($generation->conversation_id);

        $request = new ReplyRequest(
            conversationId: $generation->conversation_id,
            fanMessageId: $generation->fan_message_id,
            fanText: $fanMessage->body,
            attempt: $generation->attempt,
            history: $this->history($generation),
            timeoutMs: (int) config('ai.timeout_ms'),
            eligibleCards: $persona->audience->eligibleCards(array_map(static fn (Card $card): array => [
                'id' => $card->id,
                'type' => $card->type,
                'title' => $card->title,
                'description' => $card->description,
                'tags' => $card->tags,
            ], $catalogue->cards())),
            openRequests: $this->openRequests($handoffs, $generation),
            eligibleOffers: array_map(static fn (CatalogueOffer $offer): array => [
                'id' => $offer->id,
                'title' => $offer->title,
                'description' => $offer->description,
            ], $offers->eligible($conversation, $fanMessage)),
            markets: array_keys($catalogue->shoppingCountries()),
        );

        try {
            $reply = $provider->generate($request);
        } catch (ProviderTimeoutException) {
            $publishReply->fail($generation->id, GenerationOutcome::Timeout);

            return;
        } catch (ProviderFailedException) {
            $publishReply->fail($generation->id, GenerationOutcome::ProviderError);

            return;
        }

        try {
            $validated = $validator->validate(
                $reply,
                array_column($request->eligibleCards, 'id'),
                $persona->audience->handoffReasons,
                array_column($request->eligibleOffers, 'id'),
                $request->markets,
            );
        } catch (InvalidGenerationException $e) {
            Log::warning('generation.rejected', [
                'conversation_id' => $generation->conversation_id,
                'generation_id' => $generation->id,
                'reason' => $e->reason,
            ]);
            $publishReply->fail($generation->id, GenerationOutcome::Rejected);

            return;
        }

        $publishReply->publish($generation->id, $validated);
    }

    public function failed(Throwable $exception): void
    {
        app(PublishReply::class)->fail($this->generationId, GenerationOutcome::ProviderError);
    }

    /**
     * @return list<array{id: int, reason: string, target: string, status: string}>
     */
    private function openRequests(HandoffService $handoffs, Generation $generation): array
    {
        return array_values($handoffs->open($generation->conversation_id)
            ->map(static fn (Handoff $handoff): array => [
                'id' => $handoff->id,
                'reason' => $handoff->reason->value,
                'target' => $handoff->target_role->requestLabel(),
                'status' => $handoff->status->value,
            ])
            ->all());
    }

    /**
     * @return list<array{id: int, author_type: AuthorType, body: string}>
     */
    private function history(Generation $generation): array
    {
        $messages = Message::query()
            ->where('conversation_id', $generation->conversation_id)
            ->where('id', '<=', $generation->fan_message_id)
            ->latest('id')
            ->limit((int) config('ai.context_messages'))
            ->get()
            ->reverse();

        return array_values($messages->map(fn (Message $message): array => [
            'id' => $message->id,
            'author_type' => $message->author_type,
            'body' => $message->body,
        ])->all());
    }
}
