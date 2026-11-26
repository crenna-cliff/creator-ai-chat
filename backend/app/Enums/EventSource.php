<?php

declare(strict_types=1);

namespace App\Enums;

enum EventSource: string
{
    case Live = 'live';
    case Seeded = 'seeded';
}
