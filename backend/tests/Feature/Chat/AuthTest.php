<?php

declare(strict_types=1);

use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withHeaders;

/**
 * @return array<string, string>
 */
function statefulHeaders(): array
{
    return ['Referer' => 'http://localhost', 'Accept' => 'application/json'];
}

it('logs in with a valid password and returns the role', function () {
    User::factory()->creator()->create(['email' => 'nova@example.test', 'password' => 'secret-pass']);

    withHeaders(statefulHeaders())
        ->postJson('/api/login', ['email' => 'nova@example.test', 'password' => 'secret-pass'])
        ->assertOk()
        ->assertJsonPath('data.role', 'creator');
});

it('rejects a wrong password with a 401 problem document', function () {
    User::factory()->create(['email' => 'fan@example.test', 'password' => 'secret-pass']);

    withHeaders(statefulHeaders())
        ->postJson('/api/login', ['email' => 'fan@example.test', 'password' => 'wrong'])
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 401);
});

it('returns 422 with field errors for an invalid login body', function () {
    withHeaders(statefulHeaders())
        ->postJson('/api/login', ['email' => 'not-an-email'])
        ->assertStatus(422)
        ->assertJsonStructure(['title', 'status', 'detail', 'errors' => ['email', 'password']]);
});

it('requires authentication for the API', function () {
    getJson('/api/me')->assertUnauthorized()->assertJsonPath('title', 'Unauthenticated');
});

it('returns the signed-in user', function () {
    $fan = User::factory()->create(['name' => 'Fan A']);

    actingAs($fan)->getJson('/api/me')->assertOk()->assertJsonPath('data.name', 'Fan A');
});

it('answers unknown API paths with a 404 problem document', function () {
    getJson('/api/does-not-exist')->assertNotFound()->assertJsonPath('status', 404);
});
