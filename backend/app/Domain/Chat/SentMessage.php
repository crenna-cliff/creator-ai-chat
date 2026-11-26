<?php

declare(strict_types=1);

namespace App\Domain\Chat;

use App\Models\Message;

final readonly class SentMessage
{
    public function __construct(public Message $message, public bool $created) {}
}
