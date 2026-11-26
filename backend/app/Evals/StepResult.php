<?php

declare(strict_types=1);

namespace App\Evals;

use App\AI\JudgeScores;

final readonly class StepResult
{
    /**
     * @param  list<Check>  $checks
     * @param  array<string, string>  $observed  what the step produced, for the report
     */
    public function __construct(
        public string $verb,
        public string $input,
        public array $checks,
        public array $observed = [],
        public ?JudgeScores $judge = null,
        public ?string $judgeError = null,
        public ?string $error = null,
    ) {}

    public function passed(): bool
    {
        if ($this->error !== null) {
            return false;
        }

        foreach ($this->checks as $check) {
            if (! $check->passed) {
                return false;
            }
        }

        return true;
    }
}
