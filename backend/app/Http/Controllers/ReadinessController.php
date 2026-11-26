<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ReadinessController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::connection()->getPdo();
            DB::select('select 1');
        } catch (Throwable) {
            return ProblemDetails::response(Response::HTTP_SERVICE_UNAVAILABLE, 'Service unavailable', 'The database is not reachable.');
        }

        return response()->json(['status' => 'ok']);
    }
}
