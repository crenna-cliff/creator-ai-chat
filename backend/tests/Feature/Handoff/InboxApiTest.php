<?php

declare(strict_types=1);

use App\Enums\EventType;
use App\Enums\HandoffReason;
use App\Enums\HandoffStatus;
use App\Models\Event;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;

use function Pest\Laravel\actingAs;

it('lists eligible requests with the reason, the question and the context for the role', function () {
    ['fan' => $fan, 'creator' => $creator, 'team' => $team, 'other' => $other, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, "Mia's birthday is Friday");
    fanSays($fan, $conversation, 'Could you record a quick hello for her?');
    fanSays($other, $other->conversations()->firstOrFail(), 'I was charged twice, billing problem');

    $creatorInbox = actingAs($creator)->getJson('/api/inbox')->assertOk();
    expect($creatorInbox->json('data'))->toHaveCount(1)
        ->and($creatorInbox->json('data.0.reason'))->toBe('creator_action_required')
        ->and($creatorInbox->json('data.0.reason_label'))->toBe('Needs Nova to do something')
        ->and($creatorInbox->json('data.0.question'))->toBe('Could you record a quick hello for her?')
        ->and(array_column($creatorInbox->json('data.0.context'), 'body'))->toBe(["Mia's birthday is Friday", 'Could you record a quick hello for her?'])
        ->and($creatorInbox->json('data.0.conversation.fan_name'))->toBe('Fan A')
        ->and($creatorInbox->json('data.0.can_claim'))->toBeTrue();

    $teamInbox = actingAs($team)->getJson('/api/inbox')->assertOk();
    expect($teamInbox->json('data'))->toHaveCount(1)
        ->and($teamInbox->json('data.0.reason'))->toBe('support_required')
        ->and($teamInbox->json('data.0.conversation.fan_name'))->toBe('Fan B');
});

it('forbids the inbox and every request action to a fan', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'I want to talk to Nova');
    $handoff = Handoff::query()->sole();

    actingAs($fan)->getJson('/api/inbox')->assertForbidden();
    actingAs($fan)->postJson("/api/handoffs/{$handoff->id}/claim")->assertForbidden();
    actingAs($fan)->postJson("/api/handoffs/{$handoff->id}/reply", ['body' => 'hi', 'kind' => 'detail'])->assertForbidden();
    actingAs($fan)->postJson("/api/handoffs/{$handoff->id}/answer")->assertForbidden();
    expect($handoff->refresh()->status)->toBe(HandoffStatus::Queued);
});

it('lets the team claim only support requests and Nova only creator requests', function () {
    ['fan' => $fan, 'creator' => $creator, 'team' => $team, 'other' => $other, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'I want to talk to Nova');
    fanSays($other, $other->conversations()->firstOrFail(), 'I need a human');
    $forCreator = Handoff::query()->where('target_role', 'creator')->sole();
    $forTeam = Handoff::query()->where('target_role', 'team')->sole();

    actingAs($team)->postJson("/api/handoffs/{$forCreator->id}/claim")->assertForbidden();
    actingAs($creator)->postJson("/api/handoffs/{$forTeam->id}/claim")->assertForbidden();
    expect($forCreator->refresh()->status)->toBe(HandoffStatus::Queued)
        ->and($forTeam->refresh()->status)->toBe(HandoffStatus::Queued);

    actingAs($creator)->postJson("/api/handoffs/{$forCreator->id}/claim")->assertOk()
        ->assertJsonPath('data.assignee.name', 'Nova')
        ->assertJsonPath('data.mine', true);
    expect($forCreator->refresh()->assignee_id)->toBe($creator->id)
        ->and($forCreator->claimed_at)->not->toBeNull();
});

it('refuses a second claim of the same request', function () {
    ['fan' => $fan, 'team' => $team, 'conversation' => $conversation] = chatWorld();
    $colleague = User::factory()->team()->create(['name' => 'Alex']);
    fanSays($fan, $conversation, 'I need a human');
    $handoff = Handoff::query()->sole();

    actingAs($team)->postJson("/api/handoffs/{$handoff->id}/claim")->assertOk();
    actingAs($colleague)->postJson("/api/handoffs/{$handoff->id}/claim")->assertStatus(409);
    actingAs($team)->postJson("/api/handoffs/{$handoff->id}/claim")->assertStatus(409);

    expect($handoff->refresh()->assignee_id)->toBe($team->id)
        ->and(Event::query()->where('type', EventType::HandoffClaimed)->count())->toBe(1);
});

it('lets only the assignee reply, ask for detail, and mark answered, in that order', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'Could you record a quick hello for Mia?');
    $handoff = Handoff::query()->sole();
    $body = ['body' => 'What should I say?', 'kind' => 'detail'];

    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/reply", $body)->assertForbidden();
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/messages", ['body' => 'hi'])->assertForbidden();
    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/answer")->assertForbidden();

    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/claim")->assertOk();

    $detail = actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/reply", $body)->assertCreated();
    expect($detail->json('data.author_type'))->toBe('creator')
        ->and($detail->json('data.author_name'))->toBe('Nova')
        ->and($detail->json('data.request_id'))->toBe($handoff->id)
        ->and($handoff->refresh()->status)->toBe(HandoffStatus::Claimed);

    $thread = actingAs($fan)->getJson("/api/threads/{$conversation->id}");
    expect($thread->json('data.requests.0.status_label'))->toBe('Nova is on it')
        ->and(Message::query()->latest('id')->firstOrFail()->handoff_id)->toBe($handoff->id);

    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/reply", ['body' => 'Done, enjoy!', 'kind' => 'answer'])->assertCreated();
    expect($handoff->refresh()->status)->toBe(HandoffStatus::Answered)
        ->and($handoff->answered_at)->not->toBeNull()
        ->and(Event::query()->where('type', EventType::HandoffAnswered)->count())->toBe(1);

    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/reply", $body)->assertStatus(409);
    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/answer")->assertStatus(409);
    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/reply", ['body' => '', 'kind' => 'bogus'])->assertStatus(422);

    $inbox = actingAs($creator)->getJson('/api/inbox')->json('data');
    expect($inbox[0]['status'])->toBe('answered');
});

it('marks a claimed request answered without a message', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'I want to talk to Nova');
    $handoff = Handoff::query()->sole();

    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/answer")->assertForbidden();
    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/claim")->assertOk();
    $before = Message::query()->count();
    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/answer")->assertOk()->assertJsonPath('data.status', 'answered');

    expect(Message::query()->count())->toBe($before);
});

it('links a thread reply by the assignee to the claimed request and attributes it to the session', function () {
    ['fan' => $fan, 'creator' => $creator, 'team' => $team, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'Could you record a quick hello for Mia?');
    $handoff = Handoff::query()->sole();
    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/claim")->assertOk();

    $reply = actingAs($creator)->postJson("/api/threads/{$conversation->id}/messages", ['body' => 'On it!', 'author_type' => 'team'])->assertCreated();

    expect($reply->json('data.author_type'))->toBe('creator')
        ->and($reply->json('data.request_id'))->toBe($handoff->id);
    actingAs($team)->postJson("/api/threads/{$conversation->id}/messages", ['body' => 'not mine'])->assertForbidden();
});

it('uses reason codes from the allowlist only', function () {
    expect(HandoffReason::tryFrom('creator_action_required'))->not->toBeNull()
        ->and(HandoffReason::tryFrom('billing'))->toBeNull();
});
