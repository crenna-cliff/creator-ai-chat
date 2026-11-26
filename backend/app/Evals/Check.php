<?php

declare(strict_types=1);

namespace App\Evals;

final readonly class Check
{
    public function __construct(
        public string $expected,
        public bool $passed,
        public string $observed,
    ) {}
}
