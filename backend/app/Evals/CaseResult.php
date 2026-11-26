<?php

declare(strict_types=1);

namespace App\Evals;

final readonly class CaseResult
{
    public const PASSED = 'passed';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    /**
     * @param  list<StepResult>  $steps
     * @param  list<string>  $models  the model ids that answered, from the Generation rows
     * @param  list<string>  $personaVersions
     */
    public function __construct(
        public EvalCase $case,
        public string $status,
        public array $steps = [],
        public array $models = [],
        public array $personaVersions = [],
        public ?string $skipReason = null,
    ) {}

    public function judgeMean(): ?float
    {
        $means = [];

        foreach ($this->steps as $step) {
            $mean = $step->judge?->mean();

            if ($mean !== null) {
                $means[] = $mean;
            }
        }

        return $means === [] ? null : array_sum($means) / count($means);
    }
}
