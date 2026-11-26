<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Metrics\MetricsQuery;
use App\Enums\EventSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property MetricsQuery $resource
 */
class MetricsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'sources' => [
                [
                    'source' => EventSource::Live->value,
                    'label' => 'Live demo activity',
                    'simulated' => false,
                    'metrics' => $this->resource->forSource(EventSource::Live),
                ],
                [
                    'source' => EventSource::Seeded->value,
                    'label' => 'Seeded sample data (simulated, not real fan activity)',
                    'simulated' => true,
                    'metrics' => $this->resource->forSource(EventSource::Seeded),
                ],
            ],
        ];
    }
}
