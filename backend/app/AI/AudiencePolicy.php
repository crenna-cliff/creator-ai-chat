<?php

declare(strict_types=1);

namespace App\AI;

/**
 * Decides which public content may reach the model, before any context is built.
 *
 * @phpstan-type CardSummary array{id: string, type: string, title: string, description: string, tags: list<string>}
 */
final readonly class AudiencePolicy
{
    /**
     * @param  list<string>  $cardTypes
     * @param  list<string>  $handoffReasons  the handoff codes the model may propose
     */
    public function __construct(public string $mode, public array $cardTypes, public array $handoffReasons = []) {}

    /**
     * @param  list<CardSummary>  $cards
     * @return list<CardSummary>
     */
    public function eligibleCards(array $cards): array
    {
        return array_values(array_filter(
            $cards,
            fn (array $card): bool => in_array($card['type'], $this->cardTypes, true),
        ));
    }
}
