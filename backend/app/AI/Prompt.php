<?php

declare(strict_types=1);

namespace App\AI;

final readonly class Prompt
{
    public function __construct(public string $system, public string $user) {}
}
