<?php

declare(strict_types=1);

namespace App\Domain\Routing;

final readonly class RegionalDestination
{
    public function __construct(
        public string $marketplaceCountry,
        public string $title,
        public string $description,
        public string $url,
        public string $linkLabel,
        public bool $includeOriginalCreatorLink,
    ) {}
}
