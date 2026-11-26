<?php

declare(strict_types=1);

namespace App\Enums;

enum GenerationOutcome: string
{
    case Published = 'published';
    case Timeout = 'timeout';
    case ProviderError = 'provider_error';
    case CancelledPause = 'cancelled_pause';
    case CancelledHandoff = 'cancelled_handoff';
    case Duplicate = 'duplicate';
    case Rejected = 'rejected';
}
