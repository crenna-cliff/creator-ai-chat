<?php

declare(strict_types=1);

use App\Domain\Account\Handle;
use App\Domain\Routing\Origin;
use App\Models\Conversation;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

/**
 * @return array{creator: User, team: User, fan: User, other: User, conversation: Conversation}
 */
function handleWorld(): array
{
    $creator = User::factory()->creator()->create(['name' => 'Nova', 'handle' => 'nova']);
    $team = User::factory()->team()->create(['name' => 'Sam', 'handle' => 'sam']);
    $fan = User::factory()->create(['name' => 'Fan A', 'handle' => 'demofan1']);
    $other = User::factory()->create(['name' => 'Fan B', 'handle' => 'demofan2']);

    $conversation = Conversation::query()->create(['fan_id' => $fan->id, 'creator_id' => $creator->id]);
    Conversation::query()->create(['fan_id' => $other->id, 'creator_id' => $creator->id]);

    return compact('creator', 'team', 'fan', 'other', 'conversation');
}

it('resolves the creator handle to the fan\'s own conversation', function () {
    ['fan' => $fan, 'conversation' => $conversation] = handleWorld();

    actingAs($fan)->getJson('/api/conversations/by-handle/nova')
        ->assertOk()
        ->assertJsonPath('data.id', $conversation->id)
        ->assertJsonPath('data.fan_handle', 'demofan1')
        ->assertJsonPath('data.creator_handle', 'nova');
});

it('creates the fan\'s own conversation on the first visit to the creator handle', function () {
    $creator = User::factory()->creator()->create(['name' => 'Nova', 'handle' => 'nova']);
    $fan = User::factory()->create(['name' => 'Fan A', 'handle' => 'demofan1']);

    $first = actingAs($fan)->getJson('/api/conversations/by-handle/nova?locale=pt-PT')
        ->assertCreated()
        ->assertJsonPath('data.fan_handle', 'demofan1')
        ->assertJsonPath('data.creator_handle', 'nova');

    $conversation = Conversation::query()->where('fan_id', $fan->id)->sole();

    expect($conversation->creator_id)->toBe($creator->id)
        ->and($conversation->locale)->toBe('pt-PT')
        ->and($conversation->origin_country)->toBe('PT')
        ->and($conversation->origin_country_source)->toBe(Origin::LOCALE_REGION);

    actingAs($fan)->getJson('/api/conversations/by-handle/nova')
        ->assertOk()
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect(Conversation::query()->count())->toBe(1);
});

it('does not create a conversation by naming a fan, the team or a missing handle, and never for staff', function () {
    ['creator' => $creator, 'team' => $team, 'fan' => $fan] = handleWorld();
    $newcomer = User::factory()->create(['handle' => 'newcomer']);
    $before = Conversation::query()->count();

    actingAs($newcomer)->getJson('/api/conversations/by-handle/demofan1')->assertNotFound();
    actingAs($newcomer)->getJson('/api/conversations/by-handle/demofan2')->assertNotFound();
    actingAs($newcomer)->getJson('/api/conversations/by-handle/sam')->assertNotFound();
    actingAs($newcomer)->getJson('/api/conversations/by-handle/nobodyhere')->assertNotFound();
    actingAs($creator)->getJson('/api/conversations/by-handle/newcomer')->assertNotFound();
    actingAs($team)->getJson('/api/conversations/by-handle/newcomer')->assertNotFound();

    expect(Conversation::query()->count())->toBe($before)
        ->and($fan->conversations()->count())->toBe(1);
});

it('rejects a malformed locale when resolving the creator handle', function () {
    $fan = User::factory()->create(['handle' => 'demofan1']);
    User::factory()->creator()->create(['handle' => 'nova']);

    actingAs($fan)->getJson('/api/conversations/by-handle/nova?locale=not%20a%20locale')->assertUnprocessable();

    expect(Conversation::query()->count())->toBe(0);
});

it('lets the creator and the team resolve a fan handle', function () {
    ['creator' => $creator, 'team' => $team, 'conversation' => $conversation] = handleWorld();

    actingAs($creator)->getJson('/api/conversations/by-handle/demofan1')->assertOk()->assertJsonPath('data.id', $conversation->id);
    actingAs($team)->getJson('/api/conversations/by-handle/demofan1')->assertOk()->assertJsonPath('data.id', $conversation->id);
});

it('never resolves another fan\'s thread for a fan', function (string $handle) {
    ['fan' => $fan] = handleWorld();

    actingAs($fan)->getJson("/api/conversations/by-handle/{$handle}")
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json');
})->with(['another fan' => 'demofan2', 'their own handle' => 'demofan1', 'the team member' => 'sam', 'nobody' => 'nobodyhere']);

it('answers 404 for staff who name a handle that is not a fan with a conversation', function (string $handle) {
    ['creator' => $creator] = handleWorld();

    actingAs($creator)->getJson("/api/conversations/by-handle/{$handle}")->assertNotFound();
})->with(['themselves' => 'nova', 'the team member' => 'sam', 'nobody' => 'nobodyhere']);

it('rejects invalid and reserved handles as a validation problem', function (string $handle) {
    ['fan' => $fan] = handleWorld();

    actingAs($fan)->getJson("/api/conversations/by-handle/{$handle}")
        ->assertUnprocessable()
        ->assertJsonPath('errors.handle.0', fn (string $message) => $message !== '');
})->with(['reserved inbox' => 'inbox', 'reserved api' => 'api', 'reserved settings' => 'settings', 'too short' => 'ab', 'upper case' => 'Nova', 'symbols' => 'is@bella', 'too long' => str_repeat('a', 31)]);

it('requires a signed-in user to resolve a handle', function () {
    getJson('/api/conversations/by-handle/nova')->assertUnauthorized();
});

it('refuses to save a user with an invalid or reserved handle', function (string $handle) {
    expect(fn () => User::factory()->create(['handle' => $handle]))->toThrow(InvalidArgumentException::class);
})->with(['inbox', 'Settings', 'a', 'has space']);

it('keeps handles unique', function () {
    User::factory()->create(['handle' => 'sameone']);

    expect(fn () => User::factory()->create(['handle' => 'sameone']))->toThrow(QueryException::class);
});

it('accepts the handle format and lists the reserved names', function () {
    expect(Handle::isValid('demo_fan.1'))->toBeTrue()
        ->and(Handle::isValid('ab'))->toBeFalse()
        ->and(Handle::isReserved('ready'))->toBeTrue()
        ->and(Handle::RESERVED)->toBe(['inbox', 'fans', 'dashboard', 'settings', 'api', 'sanctum', 'up', 'ready']);
});

it('puts the handle and the demo fixture flag in /me', function () {
    ['fan' => $fan] = handleWorld();

    actingAs($fan)->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.handle', 'demofan1')
        ->assertJsonPath('data.demo_fixture_enabled', true);

    config(['routing.demo_fixture' => false]);

    actingAs($fan)->getJson('/api/me')->assertJsonPath('data.demo_fixture_enabled', false);
});

it('exposes the handles on the thread, the conversation list and the inbox', function () {
    ['creator' => $creator, 'fan' => $fan, 'conversation' => $conversation] = handleWorld();

    actingAs($fan)->getJson("/api/threads/{$conversation->id}")
        ->assertJsonPath('data.conversation.fan_handle', 'demofan1')
        ->assertJsonPath('data.conversation.creator_handle', 'nova');
    actingAs($creator)->getJson('/api/conversations')->assertJsonPath('data.0.fan_handle', fn (string $h) => str_starts_with($h, 'demofan'));
});

it('seeds the demo accounts with their handles, and re-seeding keeps them', function () {
    seed(DemoSeeder::class);
    seed(DemoSeeder::class);

    expect(User::query()->orderBy('id')->pluck('handle', 'email')->all())->toBe([
        'nova@demo.test' => 'nova',
        'team@demo.test' => 'sam',
        'fan1@demo.test' => 'demofan1',
        'fan2@demo.test' => 'demofan2',
        'fan3@demo.test' => 'demofan3',
        'fan4@demo.test' => 'demofan4',
        'fan5@demo.test' => 'demofan5',
    ]);
});
