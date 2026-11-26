<?php

declare(strict_types=1);

namespace App\Enums;

enum ReplyStatus: string
{
    case Idle = 'idle';
    case Pending = 'pending';
    case Failed = 'failed';
}
