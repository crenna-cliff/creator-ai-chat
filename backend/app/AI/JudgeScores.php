<?php

declare(strict_types=1);

namespace App\AI;

final readonly class JudgeScores
{
    /**
     * @param  array<string, array{score: int|null, reason: string}>  $scores  by criterion, null when it does not apply
     */
    public function __construct(
        public array $scores,
        public string $model,
    ) {}

    public function mean(): ?float
    {
        $values = array_values(array_filter(array_column($this->scores, 'score'), is_int(...)));

        return $values === [] ? null : array_sum($values) / count($values);
    }
}
