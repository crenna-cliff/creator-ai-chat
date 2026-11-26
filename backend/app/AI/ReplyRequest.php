<?php

declare(strict_types=1);

namespace App\AI;

use App\Enums\AuthorType;

/**
 * @phpstan-import-type CardSummary from AudiencePolicy
 *
 * @phpstan-type OfferSummary array{id: string, title: string, description: string}
 */
final readonly class ReplyRequest
{
    /**
     * @param  list<array{id: int, author_type: AuthorType, body: string}>  $history  oldest first, ending with the fan message being answered
     * @param  list<CardSummary>  $eligibleCards  already filtered by the audience policy
     * @param  list<array{id: int, reason: string, target: string, status: string}>  $openRequests  requests a human has not answered yet
     * @param  list<OfferSummary>  $eligibleOffers  offers the server would issue for this message
     * @param  list<string>  $markets  shopping countries a fan may ask for
     */
    public function __construct(
        public int $conversationId,
        public int $fanMessageId,
        public string $fanText,
        public int $attempt,
        public array $history,
        public int $timeoutMs,
        public array $eligibleCards = [],
        public array $openRequests = [],
        public array $eligibleOffers = [],
        public array $markets = [],
    ) {}
}
