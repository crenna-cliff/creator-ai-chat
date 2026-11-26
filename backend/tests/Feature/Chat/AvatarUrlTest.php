<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

beforeEach(function () {
    config(['avatar.allowed_hosts' => ['cdn.example.test']]);
});

it('stores an https avatar_url on an allowed host and returns it to the creator', function () {
    $creator = User::factory()->creator()->create();

    actingAs($creator)->putJson('/api/creator/avatar', ['avatar_url' => 'https://cdn.example.test/nova.jpg'])
        ->assertOk()
        ->assertJsonPath('data.avatar_url', 'https://cdn.example.test/nova.jpg');

    expect($creator->refresh()->avatar_url)->toBe('https://cdn.example.test/nova.jpg');
});

it('matches the host case-insensitively and clears the avatar with null or an empty string', function () {
    $creator = User::factory()->creator()->create();

    actingAs($creator)->putJson('/api/creator/avatar', ['avatar_url' => 'https://CDN.Example.test/a.png'])->assertOk();
    actingAs($creator)->putJson('/api/creator/avatar', ['avatar_url' => ''])->assertOk()->assertJsonPath('data.avatar_url', null);
    actingAs($creator)->putJson('/api/creator/avatar', ['avatar_url' => 'https://cdn.example.test/a.png'])->assertOk();
    actingAs($creator)->putJson('/api/creator/avatar', ['avatar_url' => null])->assertOk()->assertJsonPath('data.avatar_url', null);
});

it('rejects a URL that is not https, not allowlisted, too long or malformed', function (string $url) {
    $creator = User::factory()->creator()->create();

    actingAs($creator)->putJson('/api/creator/avatar', ['avatar_url' => $url])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['avatar_url']]);

    expect($creator->refresh()->avatar_url)->toBeNull();
})->with([
    'http' => 'http://cdn.example.test/a.png',
    'host not in the allowlist' => 'https://evil.example.test/a.png',
    'allowlisted host as a subdomain prefix' => 'https://cdn.example.test.evil.test/a.png',
    'allowlisted host in the user info' => 'https://cdn.example.test@evil.test/a.png',
    'user info on the allowed host' => 'https://user:pass@cdn.example.test/a.png',
    'relative' => '/a.png',
    'javascript scheme' => 'javascript:alert(1)',
    'data scheme' => 'data:image/png;base64,AAAA',
    'protocol relative' => '//cdn.example.test/a.png',
    'with whitespace' => 'https://cdn.example.test/a b.png',
    'over 2048 characters' => 'https://cdn.example.test/'.str_repeat('a', 2030),
]);

it('refuses every URL while no host is configured', function () {
    config(['avatar.allowed_hosts' => []]);
    $creator = User::factory()->creator()->create();

    actingAs($creator)->putJson('/api/creator/avatar', ['avatar_url' => 'https://cdn.example.test/a.png'])->assertStatus(422);
});

it('accepts a URL of exactly 2048 characters', function () {
    $creator = User::factory()->creator()->create();
    $url = 'https://cdn.example.test/'.str_repeat('a', 2048 - strlen('https://cdn.example.test/'));

    actingAs($creator)->putJson('/api/creator/avatar', ['avatar_url' => $url])->assertOk();
});

it('requires the field to be present', function () {
    actingAs(User::factory()->creator()->create())->putJson('/api/creator/avatar', [])->assertStatus(422);
});

it('lets only the creator set it', function () {
    $payload = ['avatar_url' => 'https://cdn.example.test/a.png'];
    $fan = User::factory()->create();

    actingAs(User::factory()->team()->create())->putJson('/api/creator/avatar', $payload)->assertForbidden();
    actingAs($fan)->putJson('/api/creator/avatar', $payload)->assertForbidden();
    expect($fan->refresh()->avatar_url)->toBeNull();
});

it('never exposes an avatar_url for a fan or a team member', function () {
    $fan = User::factory()->create(['avatar_url' => 'https://cdn.example.test/fan.png']);
    $team = User::factory()->team()->create(['avatar_url' => 'https://cdn.example.test/team.png']);

    actingAs($fan)->getJson('/api/me')->assertOk()->assertJsonPath('data.avatar_url', null);
    actingAs($team)->getJson('/api/me')->assertOk()->assertJsonPath('data.avatar_url', null);
});

it('shows the creator avatar to the creator, and as creator_avatar_url on the thread and the conversation lists', function () {
    ['creator' => $creator, 'team' => $team, 'fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $creator->update(['avatar_url' => 'https://cdn.example.test/nova.jpg']);

    actingAs($creator)->getJson('/api/me')->assertJsonPath('data.avatar_url', 'https://cdn.example.test/nova.jpg');
    actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.conversation.creator_avatar_url', 'https://cdn.example.test/nova.jpg');
    actingAs($team)->getJson('/api/conversations')->assertJsonPath('data.0.creator_avatar_url', 'https://cdn.example.test/nova.jpg');
    actingAs($fan)->getJson('/api/conversations/by-handle/'.$creator->handle)->assertJsonPath('data.creator_avatar_url', 'https://cdn.example.test/nova.jpg');
});

it('leaves the avatar empty in the demo seed', function () {
    seed(DatabaseSeeder::class);

    expect(User::query()->whereNotNull('avatar_url')->count())->toBe(0);

});
