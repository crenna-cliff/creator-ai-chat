<?php

declare(strict_types=1);

namespace App\AI;

final readonly class JudgeInput
{
    /**
     * @param  list<string>  $criteria  the rubric criteria to score, a subset of JudgeRubric::CRITERIA
     * @param  list<array{from: string, text: string}>  $transcript  the conversation up to and including the reply
     */
    public function __construct(
        public string $caseTitle,
        public array $criteria,
        public array $transcript,
        public string $fanMessage,
        public string $reply,
        public ?string $card = null,
        public ?string $offer = null,
        public bool $offerWasAvailable = false,
        public ?string $note = null,
        public ?string $referenceReply = null,
    ) {}
}
