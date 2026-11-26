<?php

declare(strict_types=1);

namespace App\Enums;

enum OfferState: string
{
    case Issued = 'issued';
    case Accepted = 'accepted';
    case Declined = 'declined';
}
