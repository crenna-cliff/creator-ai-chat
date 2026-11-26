<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Fan = 'fan';
    case Creator = 'creator';
    case Team = 'team';

    /**
     * How a fan-facing message names the person a request waits for.
     */
    public function requestLabel(): string
    {
        return $this === self::Team ? "Nova's team" : 'Nova';
    }
}
