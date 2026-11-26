<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('keeps the Allow header on a 405 problem document', function () {
    $response = postJson('/api/me')->assertStatus(405);

    expect($response->headers->get('Content-Type'))->toBe('application/problem+json')
        ->and($response->headers->get('Allow'))->toContain('GET')
        ->and($response->json('title'))->toBe('Method Not Allowed');
});

it('keeps the Retry-After header on a 429 problem document', function () {
    $response = null;

    foreach (range(1, 11) as $attempt) {
        $response = postJson('/api/login', ['email' => 'nobody@example.test', 'password' => 'wrong']);
    }

    expect($response->status())->toBe(429)
        ->and($response->headers->get('Content-Type'))->toBe('application/problem+json')
        ->and((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)
        ->and($response->json('detail'))->toBe('Too many attempts. Please wait and try again.');
});

it('answers a missing or expired CSRF token with a 419 session-expired problem', function () {
    Route::get('/api/test-csrf', fn () => throw new TokenMismatchException);

    getJson('/api/test-csrf')
        ->assertStatus(419)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertExactJson([
            'type' => 'about:blank',
            'title' => 'Session expired',
            'status' => 419,
            'detail' => 'The CSRF token is missing or has expired.',
        ]);
});

it('answers an unknown record with a 404 and a forbidden action with a 403 problem', function () {
    actingAs(User::factory()->create());

    getJson('/api/threads/999999')->assertNotFound()->assertJsonPath('title', 'Not Found')->assertJsonPath('detail', 'The resource does not exist.');
    getJson('/api/inbox')->assertForbidden()->assertJsonPath('title', 'Forbidden')->assertJsonPath('detail', 'You are not allowed to do that.');
});
