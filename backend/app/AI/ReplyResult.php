<?php

declare(strict_types=1);

namespace App\AI;

/**
 * What a provider proposed. Nothing here is trusted until the GenerationValidator accepts it.
 */
final readonly class ReplyResult
{
    /**
     * @param  array<string, mixed>|null  $action
     * @param  array<string, mixed>|null  $handoff  the model's proposal, which the server validates and decides on
     * @param  array<string, mixed>|null  $offer  the model's proposal to issue an offer, by id
     * @param  list<int>  $refs
     */
    public function __construct(
        public string $text,
        public ?array $action = null,
        public ?array $handoff = null,
        public array $refs = [],
        public ?array $offer = null,
    ) {}
}
