<?php

declare(strict_types=1);

namespace App\Enums;

enum PauseSource: string
{
    case FanRequest = 'fan_request';
    case Takeover = 'takeover';
}
