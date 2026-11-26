<?php

declare(strict_types=1);

namespace App\Enums;

enum HandoffReason: string
{
    case CreatorActionRequired = 'creator_action_required';
    case CreatorInputRequired = 'creator_input_required';
    case ExplicitCreatorRequest = 'explicit_creator_request';
    case SupportRequired = 'support_required';

    public function targetRole(): UserRole
    {
        return match ($this) {
            self::SupportRequired => UserRole::Team,
            default => UserRole::Creator,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CreatorActionRequired => 'Needs Nova to do something',
            self::CreatorInputRequired => 'Needs Nova to decide',
            self::ExplicitCreatorRequest => 'Asked to talk to Nova',
            self::SupportRequired => 'Needs team support',
        };
    }
}
