<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Metrics\MetricsQuery;
use App\Http\Resources\MetricsResource;
use Illuminate\Support\Facades\Gate;

class MetricsController extends Controller
{
    public function show(MetricsQuery $metrics): MetricsResource
    {
        Gate::authorize('view', MetricsQuery::class);

        return new MetricsResource($metrics);
    }
}
