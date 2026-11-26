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
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

it('lists only the fan\'s own conversations', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->getJson('/api/me/creators')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $conversation->id);
});

it('forbids staff', function () {
    ['creator' => $creator, 'team' => $team] = chatWorld();

    actingAs($creator)->getJson('/api/me/creators')->assertForbidden();
    actingAs($team)->getJson('/api/me/creators')->assertForbidden();
});

it('rejects guests', function () {
    getJson('/api/me/creators')->assertUnauthorized();
});

it('shapes each item with the creator, the last message and the open request status', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    $creator->forceFill(['avatar_url' => 'https://cdn.example.test/nova.jpg'])->save();
    $message = Message::query()->create(['conversation_id' => $conversation->id, 'author_type' => AuthorType::Fan, 'author_id' => $fan->id, 'body' => 'hello there']);
    Handoff::query()->create([
        'conversation_id' => $conversation->id,
        'trigger_message_id' => $message->id,
        'context_message_ids' => [$message->id],
        'reason' => HandoffReason::SupportRequired,
        'target_role' => UserRole::Team,
        'status' => HandoffStatus::Queued,
        'queued_at' => now(),
    ]);

    actingAs($fan)->getJson('/api/me/creators')
        ->assertOk()
        ->assertJsonPath('data.0.creator_name', $creator->name)
        ->assertJsonPath('data.0.creator_handle', $creator->handle)
        ->assertJsonPath('data.0.creator_avatar_url', 'https://cdn.example.test/nova.jpg')
        ->assertJsonPath('data.0.last_message.preview', 'hello there')
        ->assertJsonPath('data.0.last_message.author_type', 'fan')
        ->assertJsonPath('data.0.open_request_status', 'queued')
        ->assertJsonStructure(['data' => [['id', 'updated_at', 'last_message' => ['created_at']]]]);
});

it('has a null last message and request status for a chat with no messages', function () {
    ['fan' => $fan] = chatWorld();

    actingAs($fan)->getJson('/api/me/creators')
        ->assertOk()
        ->assertJsonPath('data.0.last_message', null)
        ->assertJsonPath('data.0.open_request_status', null);
});

it('orders chats by last activity, newest first', function () {
    ['fan' => $fan, 'conversation' => $older] = chatWorld();
    $second = User::factory()->creator()->create();
    $newer = Conversation::query()->create(['fan_id' => $fan->id, 'creator_id' => $second->id]);
    DB::table('conversations')->where('id', $older->id)->update(['updated_at' => now()->subDay()]);
    DB::table('conversations')->where('id', $newer->id)->update(['updated_at' => now()]);

    actingAs($fan)->getJson('/api/me/creators')
        ->assertOk()
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id);
});
