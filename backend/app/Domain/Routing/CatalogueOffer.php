<?php

declare(strict_types=1);

namespace App\Domain\Routing;

final readonly class CatalogueOffer
{
    /**
     * @param  list<string>  $squares
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $label,
        public string $description,
        public int $priceMinor,
        public string $currency,
        public string $unlockTitle,
        public string $unlockInstructions,
        public array $squares,
    ) {}
}
