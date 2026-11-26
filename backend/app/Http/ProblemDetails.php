<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\ConflictException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ProblemDetails
{
    private const SESSION_EXPIRED = 419;

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! ($request->is('api/*') || $request->expectsJson())) {
            return null;
        }

        [$status, $title, $detail, $extra] = match (true) {
            $e instanceof ValidationException => [
                Response::HTTP_UNPROCESSABLE_ENTITY, 'Validation failed', 'The request did not pass validation.', ['errors' => $e->errors()],
            ],
            $e instanceof AuthenticationException => [
                Response::HTTP_UNAUTHORIZED, 'Unauthenticated', $e->getMessage(), [],
            ],
            $e instanceof ConflictException => [
                Response::HTTP_CONFLICT, 'Conflict', $e->getMessage(), [],
            ],
            $e instanceof HttpExceptionInterface => [
                $e->getStatusCode(), $this->titleFor($e->getStatusCode()), $this->detailFor($e->getStatusCode()), [],
            ],
            default => [
                Response::HTTP_INTERNAL_SERVER_ERROR, 'Server error', 'Something went wrong. Please try again.', [],
            ],
        };

        return self::response($status, $title, $detail, $extra, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, string>  $headers
     */
    public static function response(int $status, string $title, string $detail, array $extra = [], array $headers = []): JsonResponse
    {
        return response()->json(
            ['type' => 'about:blank', 'title' => $title, 'status' => $status, 'detail' => $detail] + $extra,
            $status,
            [...$headers, 'Content-Type' => 'application/problem+json'],
        );
    }

    private function titleFor(int $status): string
    {
        return match ($status) {
            self::SESSION_EXPIRED => 'Session expired',
            default => Response::$statusTexts[$status] ?? 'Error',
        };
    }

    private function detailFor(int $status): string
    {
        return match ($status) {
            self::SESSION_EXPIRED => 'The CSRF token is missing or has expired.',
            Response::HTTP_NOT_FOUND => 'The resource does not exist.',
            Response::HTTP_TOO_MANY_REQUESTS => 'Too many attempts. Please wait and try again.',
            Response::HTTP_FORBIDDEN => 'You are not allowed to do that.',
            default => 'The request could not be completed.',
        };
    }
}
