<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Routing\CountryCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the country hint only when the request comes from a configured trusted proxy. The header is always removed,
 * so no later code can read a copy the client supplied.
 */
class ReadTrustedCountry
{
    public const ATTRIBUTE = 'trusted_country';

    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) config('routing.country_header');
        $hint = $header === '' ? null : $request->headers->get($header);

        if ($header !== '') {
            $request->headers->remove($header);
        }

        $request->attributes->set(self::ATTRIBUTE, $request->isFromTrustedProxy() ? CountryCode::normalize($hint) : null);

        return $next($request);
    }
}
