<?php

declare(strict_types=1);

namespace App\Domain\Offer;

use App\Domain\ConflictException;
use App\Domain\Handoff\HandoffService;
use App\Domain\Routing\Catalogue;
use App\Domain\Routing\CatalogueOffer;
use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Enums\OfferState;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Message;
use App\Models\Offer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The server decides about offers. The model can only propose one by id, and the gate below runs again when the reply is published.
 */
final class OfferService
{
    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly HandoffService $handoffs,
        private readonly FreeContentRule $freeContent,
        private readonly OfferInterestRule $interest,
    ) {}

    /**
     * The offers the server would issue as the answer to this fan message right now.
     *
     * @return list<CatalogueOffer>
     */
    public function eligible(Conversation $conversation, Message $fanMessage): array
    {
        return $this->refusal($conversation, $fanMessage) === null ? $this->catalogue->offers() : [];
    }

    /**
     * Issues the offer attached to $reply, or returns null when the gate refuses. At most one offer per conversation, ever.
     * Must run inside the publish transaction, with the conversation row locked.
     */
    public function issue(Conversation $conversation, Message $fanMessage, Message $reply, string $offerId): ?Offer
    {
        $item = $this->catalogue->offer($offerId);
        $refusal = $item === null ? 'unknown_offer' : $this->refusal($conversation, $fanMessage);

        if ($item === null || $refusal !== null) {
            Log::info('offer.refused', ['conversation_id' => $conversation->id, 'message_id' => $reply->id, 'reason' => $refusal]);

            return null;
        }

        $offer = Offer::query()->create([
            'conversation_id' => $conversation->id,
            'message_id' => $reply->id,
            'catalogue_item_id' => $item->id,
            'amount_cents' => $item->priceMinor,
            'currency' => $item->currency,
            'issued_at' => now(),
            'state' => OfferState::Issued,
        ]);

        Event::record(EventType::OfferIssued, "offer:{$offer->id}:issued", $conversation->id, [
            'offer_id' => $offer->id,
            'catalogue_item_id' => $item->id,
        ]);

        Log::info('offer.issued', ['conversation_id' => $conversation->id, 'offer_id' => $offer->id]);

        return $offer;
    }

    /**
     * Records the fan's decision once. Repeating the same decision returns the existing result, the opposite one is a conflict.
     */
    public function decide(Offer $offer, OfferState $decision): Offer
    {
        return DB::transaction(function () use ($offer, $decision): Offer {
            Conversation::query()->whereKey($offer->conversation_id)->lockForUpdate()->firstOrFail();
            $locked = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            if ($locked->state === $decision) {
                return $locked;
            }

            if ($locked->state !== OfferState::Issued) {
                throw new ConflictException("This offer was already {$locked->state->value}.");
            }

            $locked->update(['state' => $decision, 'decided_at' => now()]);

            Event::record(
                $decision === OfferState::Accepted ? EventType::OfferAccepted : EventType::OfferDeclined,
                "offer:{$locked->id}:decided",
                $locked->conversation_id,
                ['offer_id' => $locked->id, 'catalogue_item_id' => $locked->catalogue_item_id],
            );

            Log::info('offer.decided', ['conversation_id' => $locked->conversation_id, 'offer_id' => $locked->id, 'state' => $decision->value]);

            return $locked;
        });
    }

    /**
     * Why no offer may be issued for this fan message, or null when one may.
     */
    private function refusal(Conversation $conversation, Message $fanMessage): ?string
    {
        return match (true) {
            $this->catalogue->offers() === [] => 'no_offer_in_catalogue',
            Offer::query()->where('conversation_id', $conversation->id)->exists() => 'already_offered',
            $this->handoffs->latestOpen($conversation->id) !== null => 'open_request',
            $this->prefersFree($conversation, $fanMessage) => 'free_content_preference',
            ! $this->interest->matches($fanMessage->body) => 'no_interest',
            default => null,
        };
    }

    private function prefersFree(Conversation $conversation, Message $fanMessage): bool
    {
        return Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('author_type', AuthorType::Fan)
            ->where('id', '<=', $fanMessage->id)
            ->pluck('body')
            ->contains(fn (string $body): bool => $this->freeContent->matches($body));
    }
}
