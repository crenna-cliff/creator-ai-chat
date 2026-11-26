<?php

declare(strict_types=1);

namespace App\Enums;

enum ReplyMode: string
{
    case Ai = 'ai';
    case HumanOnly = 'human_only';
}
