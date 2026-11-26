<?php

declare(strict_types=1);

namespace App\Enums;

enum AuthorType: string
{
    case Fan = 'fan';
    case Ai = 'ai';
    case Creator = 'creator';
    case Team = 'team';

    public function label(): string
    {
        return match ($this) {
            self::Fan => 'Fan',
            self::Ai => "Nova's AI assistant",
            self::Creator => 'Nova',
            self::Team => "Nova's team",
        };
    }
}
