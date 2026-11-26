<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\HandoffReason;
use App\Enums\HandoffStatus;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

it('lets a fan read their own thread', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    Message::query()->create(['conversation_id' => $conversation->id, 'author_type' => AuthorType::Fan, 'author_id' => $fan->id, 'body' => 'hi']);

    actingAs($fan)->getJson("/api/threads/{$conversation->id}")
        ->assertOk()
        ->assertJsonPath('data.messages.0.body', 'hi')
        ->assertJsonPath('data.responder.label', "Nova's AI assistant");
});

it('forbids fan B from reading fan A\'s thread', function () {
    ['other' => $other, 'conversation' => $conversation] = chatWorld();

    actingAs($other)->getJson("/api/threads/{$conversation->id}")->assertForbidden();
});

it('forbids fan B from posting into fan A\'s thread', function () {
    ['other' => $other, 'conversation' => $conversation] = chatWorld();

    actingAs($other)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello'))->assertForbidden();

    expect(Message::query()->count())->toBe(0);
});

it('lets Nova and the team open the same thread as the fan', function () {
    ['creator' => $creator, 'team' => $team, 'conversation' => $conversation] = chatWorld();

    actingAs($creator)->getJson("/api/threads/{$conversation->id}")->assertOk()->assertJsonPath('data.conversation.id', $conversation->id);
    actingAs($team)->getJson("/api/threads/{$conversation->id}")->assertOk();
});

it('lists conversations for staff only', function () {
    ['creator' => $creator, 'fan' => $fan] = chatWorld();

    actingAs($creator)->getJson('/api/conversations')->assertOk()->assertJsonCount(2, 'data');
    actingAs($fan)->getJson('/api/conversations')->assertForbidden();
});

it('shows staff the last message and any open request on each conversation', function () {
    ['creator' => $creator, 'fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $first = Message::query()->create(['conversation_id' => $conversation->id, 'author_type' => AuthorType::Fan, 'author_id' => $fan->id, 'body' => 'hi']);
    Message::query()->create(['conversation_id' => $conversation->id, 'author_type' => AuthorType::Ai, 'body' => str_repeat('long ', 40)]);
    Handoff::query()->create([
        'conversation_id' => $conversation->id,
        'trigger_message_id' => $first->id,
        'context_message_ids' => [$first->id],
        'reason' => HandoffReason::SupportRequired,
        'target_role' => UserRole::Team,
        'status' => HandoffStatus::Queued,
        'queued_at' => now(),
    ]);

    $rows = actingAs($creator)->getJson('/api/conversations')->assertOk()->json('data');
    $row = $rows[array_search($conversation->id, array_column($rows, 'id'), true)];
    $quiet = $rows[array_search($conversation->id, array_column($rows, 'id'), true) === 0 ? 1 : 0];

    expect($row['last_message']['author_type'])->toBe('ai')
        ->and(mb_strlen($row['last_message']['preview']))->toBeLessThanOrEqual(93)
        ->and($row['open_request_status'])->toBe('queued')
        ->and($quiet['last_message'])->toBeNull()
        ->and($quiet['open_request_status'])->toBeNull();
});

it('creates one conversation per fan and returns it again on repeat', function () {
    $creator = User::factory()->creator()->create();
    $fan = User::factory()->create();

    actingAs($fan)->postJson('/api/conversations', ['locale' => 'pt-PT'])->assertCreated();
    actingAs($fan)->postJson('/api/conversations')->assertOk();

    expect(Conversation::query()->where('fan_id', $fan->id)->where('creator_id', $creator->id)->count())->toBe(1);
});

it('returns only messages after the cursor', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $first = Message::query()->create(['conversation_id' => $conversation->id, 'author_type' => AuthorType::Fan, 'author_id' => $fan->id, 'body' => 'one']);
    Message::query()->create(['conversation_id' => $conversation->id, 'author_type' => AuthorType::Fan, 'author_id' => $fan->id, 'body' => 'two']);

    actingAs($fan)->getJson("/api/threads/{$conversation->id}?after={$first->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.messages')
        ->assertJsonPath('data.messages.0.body', 'two');
});

it('returns 404 for a thread that does not exist', function () {
    ['fan' => $fan] = chatWorld();

    getJson('/api/threads/9999')->assertUnauthorized();
    actingAs($fan)->getJson('/api/threads/9999')->assertNotFound();
});
