<?php

declare(strict_types=1);

namespace App\Enums;

enum EventType: string
{
    case FanMessage = 'fan_message';
    case GenerationOutcome = 'generation_outcome';
    case PublicLinkShare = 'public_link_share';
    case HandoffQueued = 'handoff_queued';
    case HandoffClaimed = 'handoff_claimed';
    case HandoffAnswered = 'handoff_answered';
    case OfferIssued = 'offer_issued';
    case OfferAccepted = 'offer_accepted';
    case OfferDeclined = 'offer_declined';
}
