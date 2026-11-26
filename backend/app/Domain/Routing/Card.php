<?php

declare(strict_types=1);

namespace App\Domain\Routing;

final readonly class Card
{
    /**
     * @param  list<string>  $tags
     * @param  array<string, RegionalDestination>  $regionalDestinations  keyed by shopping country
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $title,
        public string $description,
        public string $url,
        public string $linkLabel,
        public array $tags,
        public ?string $fallbackCardId,
        public ?string $marketplaceCountry = null,
        public array $regionalDestinations = [],
    ) {}
}
