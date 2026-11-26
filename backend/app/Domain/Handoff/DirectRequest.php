<?php

declare(strict_types=1);

namespace App\Domain\Handoff;

use App\Enums\HandoffReason;

final readonly class DirectRequest
{
    public function __construct(public HandoffReason $reason, public bool $humanOnly = false) {}
}
