<?php

declare(strict_types=1);

namespace App\Enums;

enum GenerationStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
