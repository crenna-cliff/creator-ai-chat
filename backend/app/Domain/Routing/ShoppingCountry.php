<?php

declare(strict_types=1);

namespace App\Domain\Routing;

final readonly class ShoppingCountry
{
    public const REQUESTED = 'requested_shopping_country';

    public const SAVED = 'saved_shopping_country';

    public function __construct(public ?string $country, public ?string $source) {}
}
