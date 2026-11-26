<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Enums\PauseSource;
use App\Enums\ReplyMode;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

/**
 * A greeting request that Nova has claimed. Leaves the queue faked.
 *
 * @return array{creator: User, team: User, fan: User, other: User, conversation: Conversation, handoff: Handoff}
 */
function claimedGreeting(): array
{
    Queue::fake();
    $world = chatWorld();
    fanSays($world['fan'], $world['conversation'], 'Could you record a quick hello for Mia?');
    drainGenerations();
    $handoff = Handoff::query()->sole();
    actingAs($world['creator'])->postJson("/api/handoffs/{$handoff->id}/claim")->assertOk();

    return [...$world, 'handoff' => $handoff->refresh()];
}

it('discards pending AI output when a person takes over and saves the fan messages for them', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation, 'handoff' => $handoff] = claimedGreeting();

    fanSays($fan, $conversation, 'tell me about the halloween stream');
    $generation = Generation::query()->latest('id')->firstOrFail();
    expect($generation->status)->toBe(GenerationStatus::Pending);

    actingAs($creator)->postJson("/api/threads/{$conversation->id}/takeover")
        ->assertOk()
        ->assertJsonPath('data.conversation.reply_mode', 'human_only')
        ->assertJsonPath('data.responder.type', 'creator');

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Cancelled)
        ->and($generation->outcome)->toBe(GenerationOutcome::CancelledPause)
        ->and(Event::query()->where('unique_key', "generation:{$generation->id}:outcome")->sole()->payload['outcome'])->toBe('cancelled_pause');

    $aiBefore = Message::query()->where('author_type', AuthorType::Ai)->count();
    drainGenerations();
    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe($aiBefore);

    $generations = Generation::query()->count();
    $saved = fanSays($fan, $conversation, 'are you still there?')->assertCreated()->json('data.id');
    drainGenerations();
    expect(Generation::query()->count())->toBe($generations)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe($aiBefore)
        ->and(Message::query()->findOrFail((int) $saved)->handoff_id)->toBe($handoff->id);

    $reply = actingAs($creator)->postJson("/api/threads/{$conversation->id}/messages", ['body' => 'Hi, it is me'])->assertCreated();
    expect($reply->json('data.author_type'))->toBe('creator')
        ->and($reply->json('data.request_id'))->toBe($handoff->id);
});

it('lets the assignee release a takeover, after which the AI answers new messages only', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = claimedGreeting();
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/takeover")->assertOk();
    $silent = fanSays($fan, $conversation, 'anyone here?')->json('data.id');

    actingAs($creator)->postJson("/api/threads/{$conversation->id}/release")
        ->assertOk()
        ->assertJsonPath('data.conversation.reply_mode', 'ai')
        ->assertJsonPath('data.responder.type', 'ai');
    drainGenerations();
    expect(Message::query()->where('origin_fan_message_id', $silent)->exists())->toBeFalse();

    $next = fanSays($fan, $conversation, 'hello again')->json('data.id');
    drainGenerations();
    expect(Message::query()->where('origin_fan_message_id', $next)->exists())->toBeTrue();
});

it('keeps claiming a request separate from taking over the chat', function () {
    ['creator' => $creator, 'conversation' => $conversation] = claimedGreeting();

    expect($conversation->refresh()->reply_mode)->toBe(ReplyMode::Ai)
        ->and($conversation->active_human_id)->toBeNull();

    actingAs($creator)->getJson("/api/threads/{$conversation->id}")
        ->assertJsonPath('data.viewer.can_reply', true)
        ->assertJsonPath('data.viewer.can_take_over', true)
        ->assertJsonPath('data.viewer.can_release', false);
});

it('pauses the thread when the fan asks for human-only replies, and only the fan can undo it', function () {
    Queue::fake();
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'hello');
    $pending = Generation::query()->sole();

    fanSays($fan, $conversation, 'I only want replies from Nova')->assertCreated();

    $conversation->refresh();
    expect($conversation->reply_mode)->toBe(ReplyMode::HumanOnly)
        ->and($conversation->pause_source)->toBe(PauseSource::FanRequest)
        ->and($pending->refresh()->outcome)->toBe(GenerationOutcome::CancelledPause)
        ->and(Handoff::query()->sole()->reason->value)->toBe('explicit_creator_request');

    drainGenerations();
    fanSays($fan, $conversation, 'hello?');
    drainGenerations();
    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0)
        ->and(Generation::query()->count())->toBe(1);

    $handoff = Handoff::query()->sole();
    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/claim")->assertOk();
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/takeover")->assertOk();
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/release")->assertStatus(409)->assertJsonPath('status', 409);

    actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.viewer.can_resume_ai', true);
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/resume-ai")->assertOk()->assertJsonPath('data.conversation.reply_mode', 'ai');
    expect($conversation->refresh()->active_human_id)->toBeNull();
});

it('does not let the fan undo a takeover by a person', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = claimedGreeting();
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/takeover")->assertOk();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/resume-ai")->assertStatus(409);
});

it('forbids taking over or releasing for anyone but the chat creator or a claimed assignee', function () {
    ['fan' => $fan, 'team' => $team, 'other' => $other, 'conversation' => $conversation] = chatWorld();
    $strangerCreator = User::factory()->creator()->create();

    foreach ([$fan, $team, $other, $strangerCreator] as $user) {
        actingAs($user)->postJson("/api/threads/{$conversation->id}/takeover")->assertForbidden();
    }
    actingAs($team)->postJson("/api/threads/{$conversation->id}/release")->assertForbidden();
    actingAs($other)->postJson("/api/threads/{$conversation->id}/resume-ai")->assertForbidden();
    expect($conversation->refresh()->reply_mode)->toBe(ReplyMode::Ai);
});

it('lets the creator join a chat that has no request, discarding pending AI output', function () {
    Queue::fake();
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'tell me about the halloween stream');
    $generation = Generation::query()->sole();
    expect(Handoff::query()->count())->toBe(0);

    actingAs($creator)->getJson("/api/threads/{$conversation->id}")
        ->assertJsonPath('data.viewer.can_reply', false)
        ->assertJsonPath('data.viewer.can_take_over', true)
        ->assertJsonPath('data.viewer.join_hint', 'creator_can_join');

    actingAs($creator)->postJson("/api/threads/{$conversation->id}/takeover")
        ->assertOk()
        ->assertJsonPath('data.conversation.reply_mode', 'human_only')
        ->assertJsonPath('data.responder.type', 'creator')
        ->assertJsonPath('data.viewer.can_reply', true)
        ->assertJsonPath('data.viewer.can_release', true)
        ->assertJsonPath('data.viewer.join_hint', null);

    expect($generation->refresh()->outcome)->toBe(GenerationOutcome::CancelledPause)
        ->and(Event::query()->where('unique_key', "generation:{$generation->id}:outcome")->sole()->payload['outcome'])->toBe('cancelled_pause');
    drainGenerations();
    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0);

    $reply = actingAs($creator)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('Hi, it is me'))->assertCreated();
    expect($reply->json('data.author_type'))->toBe('creator')
        ->and($reply->json('data.request_id'))->toBeNull();
    actingAs($fan)->getJson("/api/threads/{$conversation->id}")
        ->assertJsonPath('data.messages.1.author_type', 'creator')
        ->assertJsonPath('data.messages.1.author_label', 'Nova');
});

it('hands a joined chat back to the AI, which answers the next fan message', function () {
    Queue::fake();
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/takeover")->assertOk();
    $silent = fanSays($fan, $conversation, 'anyone here?')->json('data.id');
    drainGenerations();
    expect(Message::query()->where('origin_fan_message_id', $silent)->exists())->toBeFalse();

    actingAs($creator)->postJson("/api/threads/{$conversation->id}/release")
        ->assertOk()
        ->assertJsonPath('data.conversation.reply_mode', 'ai')
        ->assertJsonPath('data.viewer.join_hint', 'creator_can_join');

    $next = fanSays($fan, $conversation, 'hello again')->json('data.id');
    drainGenerations();
    expect(Message::query()->where('origin_fan_message_id', $next)->exists())->toBeTrue();
});

it('tells a team member without a claim to claim first, and gives other viewers no join hint', function () {
    ['fan' => $fan, 'team' => $team, 'conversation' => $conversation] = chatWorld();

    actingAs($team)->getJson("/api/threads/{$conversation->id}")
        ->assertJsonPath('data.viewer.can_reply', false)
        ->assertJsonPath('data.viewer.can_take_over', false)
        ->assertJsonPath('data.viewer.join_hint', 'claim_required');
    actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.viewer.join_hint', null);
});

it('does not offer the creator a join while a team member holds the chat', function () {
    ['creator' => $creator, 'team' => $team, 'conversation' => $conversation] = chatWorld();
    takeOver($conversation, $team);

    actingAs($creator)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.viewer.join_hint', null);
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/takeover")->assertStatus(409);
});

it('refuses a second person taking over a chat already taken over', function () {
    ['fan' => $fan, 'creator' => $creator, 'team' => $team, 'conversation' => $conversation] = claimedGreeting();
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/takeover")->assertOk();

    fanSays($fan, $conversation, 'I need a human');
    $support = Handoff::query()->where('target_role', 'team')->sole();
    actingAs($team)->postJson("/api/handoffs/{$support->id}/claim")->assertOk();

    actingAs($team)->postJson("/api/threads/{$conversation->id}/takeover")->assertStatus(409);
    expect($conversation->refresh()->active_human_id)->toBe($creator->id);
});

it('lets Nova pause AI everywhere, discarding in-flight output, and resume it', function () {
    Queue::fake();
    ['fan' => $fan, 'creator' => $creator, 'team' => $team, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'hello');
    $pending = Generation::query()->sole();

    actingAs($creator)->putJson('/api/creator/ai-pause', ['paused' => true])->assertOk()->assertJsonPath('data.ai_paused', true);

    expect($pending->refresh()->outcome)->toBe(GenerationOutcome::CancelledPause);

    $generations = Generation::query()->count();
    fanSays($fan, $conversation, 'anyone there?')->assertCreated();
    drainGenerations();
    expect(Generation::query()->count())->toBe($generations)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0);
    actingAs($fan)->getJson("/api/threads/{$conversation->id}")
        ->assertJsonPath('data.responder.type', 'paused')
        ->assertJsonPath('data.conversation.ai_paused', true);

    fanSays($fan, $conversation, 'I need a human')->assertCreated();
    expect(Handoff::query()->sole()->target_role->value)->toBe('team');

    actingAs($creator)->putJson('/api/creator/ai-pause', ['paused' => false])->assertOk()->assertJsonPath('data.ai_paused', false);
    $next = fanSays($fan, $conversation, 'hello again')->json('data.id');
    drainGenerations();
    expect(Message::query()->where('origin_fan_message_id', $next)->exists())->toBeTrue();

    actingAs($team)->putJson('/api/creator/ai-pause', ['paused' => true])->assertForbidden();
    actingAs($fan)->putJson('/api/creator/ai-pause', ['paused' => true])->assertForbidden();
    actingAs($creator)->putJson('/api/creator/ai-pause', ['paused' => 'maybe'])->assertStatus(422);
});

it('discards a generation that publishes after the creator paused AI', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation, 'creator' => $creator] = chatWorld();
    fanSays($fan, $conversation, 'hello');

    $creator->update(['ai_paused' => true]);
    drainGenerations();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0)
        ->and(Generation::query()->sole()->outcome)->toBe(GenerationOutcome::CancelledPause);
    expect(Event::query()->where('type', EventType::GenerationOutcome)->count())->toBe(1);
});
