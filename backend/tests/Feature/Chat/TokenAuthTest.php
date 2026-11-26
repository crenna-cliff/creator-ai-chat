<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Models\Message;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeaders;

/**
 * @return array{0: string, 1: array<string, mixed>}
 */
function tokenLogin(User $user, string $password = 'secret-pass'): array
{
    $response = postJson('/api/login/token', ['email' => $user->email, 'password' => $password, 'device_name' => 'Pixel 9 Pro'])
        ->assertCreated();

    return [(string) $response->json('token'), $response->json('data')];
}

/**
 * @return array<string, string>
 */
function bearer(string $token): array
{
    return ['Authorization' => "Bearer {$token}"];
}

it('issues a token for each role, scoped to that role', function (string $role) {
    $user = match ($role) {
        'creator' => User::factory()->creator(),
        'team' => User::factory()->team(),
        default => User::factory(),
    };
    $user = $user->create(['password' => 'secret-pass']);

    [$token, $data] = tokenLogin($user);

    expect($data['role'])->toBe($role)
        ->and($token)->not->toBeEmpty()
        ->and(PersonalAccessToken::findToken($token)?->abilities)->toBe(["role:{$role}"]);
})->with([
    'fan' => ['fan'],
    'creator' => ['creator'],
    'team' => ['team'],
]);

it('answers a protected route to a bearer request', function () {
    $fan = User::factory()->create(['name' => 'Fan A', 'password' => 'secret-pass']);
    [$token] = tokenLogin($fan);

    withHeaders(bearer($token))->getJson('/api/me')->assertOk()->assertJsonPath('data.name', 'Fan A');
});

it('rejects a wrong password and a missing device name without issuing a token', function () {
    $fan = User::factory()->create(['password' => 'secret-pass']);

    postJson('/api/login/token', ['email' => $fan->email, 'password' => 'wrong', 'device_name' => 'Pixel'])
        ->assertUnauthorized()
        ->assertJsonPath('status', 401);
    postJson('/api/login/token', ['email' => 'nobody@example.test', 'password' => 'secret-pass', 'device_name' => 'Pixel'])
        ->assertUnauthorized();
    postJson('/api/login/token', ['email' => $fan->email, 'password' => 'secret-pass'])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['device_name']]);

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('keeps fan B from reading fan A\'s thread with fan B\'s token', function () {
    ['fan' => $fan, 'other' => $other, 'conversation' => $conversation] = chatWorld();
    $other->update(['password' => 'secret-pass']);
    Message::query()->create(['conversation_id' => $conversation->id, 'author_type' => AuthorType::Fan, 'author_id' => $fan->id, 'body' => 'private']);
    [$token] = tokenLogin($other);

    withHeaders(bearer($token))->getJson("/api/threads/{$conversation->id}")->assertForbidden();
});

it('lets a fan post with a bearer token and no CSRF cookie', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $fan->update(['password' => 'secret-pass']);
    [$token] = tokenLogin($fan);

    withHeaders(bearer($token))->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello'))->assertCreated();

    expect(Message::query()->where('author_id', $fan->id)->count())->toBe(1);
});

it('revokes the token on logout', function () {
    $fan = User::factory()->create(['password' => 'secret-pass']);
    [$token] = tokenLogin($fan);

    withHeaders(bearer($token))->postJson('/api/logout')->assertNoContent();

    expect(PersonalAccessToken::query()->count())->toBe(0);
    app('auth')->forgetGuards();
    withHeaders(bearer($token))->getJson('/api/me')->assertUnauthorized();
});

it('leaves the cookie flow unchanged and issues no token', function () {
    User::factory()->create(['email' => 'fan@example.test', 'password' => 'secret-pass']);

    withHeaders(['Referer' => 'http://localhost', 'Accept' => 'application/json'])
        ->postJson('/api/login', ['email' => 'fan@example.test', 'password' => 'secret-pass'])
        ->assertOk()
        ->assertJsonMissingPath('token');

    expect(PersonalAccessToken::query()->count())->toBe(0);
    getJson('/api/me')->assertOk();
});
