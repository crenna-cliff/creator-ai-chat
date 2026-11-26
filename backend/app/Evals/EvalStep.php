<?php

declare(strict_types=1);

namespace App\Evals;

final readonly class EvalStep
{
    /**
     * @param  array<string, mixed>  $expect  checked in every provider mode
     * @param  array<string, mixed>  $expectStub  checked on the stub only, where the wording is deterministic
     * @param  array<string, mixed>  $expectLive  checked on a live model only
     * @param  list<string>  $judge  rubric criteria to score on a live run
     */
    public function __construct(
        public string $verb,
        public mixed $value,
        public string $fan = 'a',
        public bool $defer = false,
        public array $expect = [],
        public array $expectStub = [],
        public array $expectLive = [],
        public array $judge = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function expectations(bool $live): array
    {
        return [...$this->expect, ...($live ? $this->expectLive : $this->expectStub)];
    }
}
