<?php

declare(strict_types=1);

namespace App\Enums;

enum HandoffStatus: string
{
    case Queued = 'queued';
    case Claimed = 'claimed';
    case Answered = 'answered';

    public function isOpen(): bool
    {
        return $this !== self::Answered;
    }

    /**
     * What the fan sees on the request, from the recorded status only.
     */
    public function fanLabel(UserRole $target, ?string $assigneeName): string
    {
        $who = $target->requestLabel();
        $named = $target === UserRole::Team && $assigneeName !== null ? "{$assigneeName} from {$who}" : $who;

        return match ($this) {
            self::Queued => "Waiting for {$who}",
            self::Claimed => "{$named} is on it",
            self::Answered => "Answered by {$named}",
        };
    }
}
