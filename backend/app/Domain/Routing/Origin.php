<?php

declare(strict_types=1);

namespace App\Domain\Routing;

/**
 * The conversation's estimated country and the signal it came from. It is never changed by a shopping choice.
 */
final readonly class Origin
{
    public const TRUSTED_LOCATION = 'trusted_location_country';

    public const DEMO_FIXTURE = 'demo_fixture';

    public const LOCALE_REGION = 'app_locale_region';

    public function __construct(public ?string $country, public ?string $source) {}

    /**
     * A trusted edge or a labelled demo fixture may stand in for the fan's location when choosing a market.
     */
    public function isLocationSignal(): bool
    {
        return $this->country !== null && in_array($this->source, [self::TRUSTED_LOCATION, self::DEMO_FIXTURE], true);
    }
}
