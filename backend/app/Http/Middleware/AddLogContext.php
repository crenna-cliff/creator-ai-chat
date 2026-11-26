<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AddLogContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();
        $startedAt = hrtime(true);

        Log::shareContext(['request_id' => $requestId]);

        $response = $next($request);

        Log::info('http.request', [
            'method' => $request->method(),
            'route' => $request->route()?->uri(),
            'status' => $response->getStatusCode(),
            'user_id' => $request->user()?->id,
            'elapsed_ms' => (int) ((hrtime(true) - $startedAt) / 1_000_000),
        ]);

        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
