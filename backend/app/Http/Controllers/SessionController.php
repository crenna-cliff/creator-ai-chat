<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\TokenLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class SessionController extends Controller
{
    public function store(LoginRequest $request): UserResource
    {
        if (! Auth::guard('web')->attempt($request->only('email', 'password'))) {
            throw new AuthenticationException('Invalid email or password.');
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return new UserResource($request->user('web'));
    }

    /**
     * Native clients: no cookie session and no CSRF. The token's ability names the role.
     */
    public function storeToken(TokenLoginRequest $request): JsonResponse
    {
        $provider = Auth::createUserProvider('users');
        $credentials = $request->only('email', 'password');
        $user = $provider?->retrieveByCredentials(['email' => $credentials['email']]);

        if (! $provider || ! $user instanceof User || ! $provider->validateCredentials($user, $credentials)) {
            throw new AuthenticationException('Invalid email or password.');
        }

        $token = $user->createToken($request->string('device_name')->toString(), ["role:{$user->role->value}"]);

        return (new UserResource($user))
            ->additional(['token' => $token->plainTextToken])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function destroy(Request $request): Response|JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();

            return response()->noContent();
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}
