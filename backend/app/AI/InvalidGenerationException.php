<?php

declare(strict_types=1);

namespace App\AI;

use RuntimeException;

final class InvalidGenerationException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Generated reply rejected: {$reason}");
    }
}
