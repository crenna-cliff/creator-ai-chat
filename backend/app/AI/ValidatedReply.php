<?php

declare(strict_types=1);

namespace App\AI;

use App\Enums\HandoffReason;

/**
 * A reply that passed the GenerationValidator. This is the only shape the publish step accepts.
 */
final readonly class ValidatedReply
{
    /**
     * @param  list<int>  $refs  message ids the model pointed at, not yet checked against the thread
     * @param  string|null  $offerId  an offer the model proposed, which the server may still refuse
     * @param  string|null  $market  the shopping country the fan asked for with this link
     */
    public function __construct(
        public string $text,
        public ?string $cardId = null,
        public ?HandoffReason $handoffReason = null,
        public array $refs = [],
        public ?string $offerId = null,
        public ?string $market = null,
    ) {}
}
