<?php

declare(strict_types=1);

namespace App\Evals;

final readonly class EvalCase
{
    public const PROVIDERS = ['stub', 'openai', 'anthropic'];

    /**
     * @param  list<string>  $covers  behaviour tags this case is evidence for
     * @param  array<string, array<string, string|null>>  $fans  fan key => context (locale, trusted_location_country, saved_shopping_country)
     * @param  list<EvalStep>  $steps
     * @param  array<string, mixed>  $expectCase  checked after the last step, such as the dashboard delta
     * @param  list<string>  $providers  the provider modes this case runs on
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $covers,
        public array $fans,
        public array $steps,
        public array $expectCase = [],
        public array $providers = self::PROVIDERS,
        public ?string $note = null,
        public ?string $referenceReply = null,
    ) {}

    public function runsOn(string $provider): bool
    {
        return in_array($provider, $this->providers, true);
    }

    public function judgeCalls(): int
    {
        return count(array_filter($this->steps, static fn (EvalStep $step): bool => $step->judge !== []));
    }

    public function generationCalls(): int
    {
        return count(array_filter($this->steps, static fn (EvalStep $step): bool => in_array($step->verb, ['say', 'retry'], true)));
    }
}
