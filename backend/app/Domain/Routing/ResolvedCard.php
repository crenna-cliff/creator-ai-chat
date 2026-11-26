<?php

declare(strict_types=1);

namespace App\Domain\Routing;

final readonly class ResolvedCard
{
    public function __construct(
        public string $cardId,
        public string $title,
        public string $description,
        public string $url,
        public string $linkLabel,
        public string $destinationLabel,
        public ?string $marketplaceCountry = null,
        public ?string $originalCreatorUrl = null,
    ) {}
}
