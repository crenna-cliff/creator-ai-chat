<?php

declare(strict_types=1);

use App\AI\ReplyResult;
use App\Domain\Handoff\HandoffService;
use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Enums\HandoffReason;
use App\Enums\HandoffStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Handoff;
use App\Models\Message;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

it('queues one creator_action_required request with the birthday context and a waiting status', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();

    $birthday = fanSays($fan, $conversation, "Mia's birthday is Friday")->assertCreated()->json('data.id');
    expect(Handoff::query()->count())->toBe(0);

    $ask = fanSays($fan, $conversation, 'Could you record a quick hello for her?')->assertCreated()->json('data.id');

    $handoff = Handoff::query()->sole();
    expect($handoff->reason)->toBe(HandoffReason::CreatorActionRequired)
        ->and($handoff->target_role)->toBe(UserRole::Creator)
        ->and($handoff->status)->toBe(HandoffStatus::Queued)
        ->and($handoff->trigger_message_id)->toBe($ask)
        ->and($handoff->context_message_ids)->toBe([$birthday, $ask])
        ->and(Message::query()->findOrFail((int) $ask)->handoff_id)->toBe($handoff->id);

    $thread = actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertOk();
    expect($thread->json('data.requests.0.status'))->toBe('queued')
        ->and($thread->json('data.requests.0.status_label'))->toBe('Waiting for Nova')
        ->and($thread->json('data.requests.0.trigger_message_id'))->toBe($ask);

    $ack = Message::query()->where('origin_fan_message_id', $ask)->sole();
    expect($ack->author_type)->toBe(AuthorType::Ai)->and($ack->handoff_id)->toBe($handoff->id);

    expect($creator->notifications()->count())->toBe(1)
        ->and($creator->notifications()->firstOrFail()->data)->toMatchArray([
            'handoff_id' => $handoff->id,
            'reason' => 'creator_action_required',
            'question' => 'Could you record a quick hello for her?',
        ])
        ->and(Event::query()->where('type', EventType::HandoffQueued)->count())->toBe(1);
});

it('keeps a birthday mention in AI chat and asks one question about an unclear reference', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, "Mia's birthday is Friday");
    $unclear = fanSays($fan, $conversation, 'Can you send her something?')->json('data.id');

    $reply = Message::query()->where('origin_fan_message_id', $unclear)->sole();
    expect(Handoff::query()->count())->toBe(0)
        ->and($reply->author_type)->toBe(AuthorType::Ai)
        ->and($reply->body)->toContain('already shared')
        ->and(substr_count($reply->body, '?'))->toBe(1);

    fanSays($fan, $conversation, 'Something new like a video hello from her');
    expect(Handoff::query()->sole()->reason)->toBe(HandoffReason::CreatorActionRequired);
});

it('queues a direct request immediately while a generation is pending and does not answer it with AI', function () {
    Queue::fake();
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, 'tell me about the halloween stream');
    $direct = fanSays($fan, $conversation, 'I want to talk to Nova')->assertCreated()->json('data.id');

    $handoff = Handoff::query()->sole();
    expect($handoff->reason)->toBe(HandoffReason::ExplicitCreatorRequest)
        ->and($handoff->status)->toBe(HandoffStatus::Queued)
        ->and($handoff->trigger_message_id)->toBe($direct)
        ->and(Generation::query()->count())->toBe(1)
        ->and($creator->notifications()->count())->toBe(1)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0);

    drainGenerations();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(1)
        ->and(Message::query()->where('origin_fan_message_id', $direct)->exists())->toBeFalse()
        ->and(Generation::query()->count())->toBe(1);
});

it('discards a generation whose fan message was routed to a human after it started', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $fanMessageId = fanSays($fan, $conversation, 'hello there')->json('data.id');

    DB::transaction(fn () => app(HandoffService::class)->queue(
        $conversation,
        Message::query()->findOrFail((int) $fanMessageId),
        HandoffReason::ExplicitCreatorRequest,
    ));
    drainGenerations();

    $generation = Generation::query()->sole();
    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0)
        ->and($generation->status)->toBe(GenerationStatus::Cancelled)
        ->and($generation->outcome)->toBe(GenerationOutcome::CancelledHandoff)
        ->and(Event::query()->where('type', EventType::GenerationOutcome)->sole()->payload['outcome'])->toBe('cancelled_handoff');
});

it('keeps the chat going while a request waits: a clip gets its link, a detail joins the request, a status question gets the record', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'Could you record a quick hello for Mia?');
    $handoff = Handoff::query()->sole();

    $clip = fanSays($fan, $conversation, "Where's the Halloween clip?")->json('data.id');
    $clipReply = Message::query()->where('origin_fan_message_id', $clip)->sole();
    expect($clipReply->linkShare?->card_id)->toBe('halloween_party')
        ->and($clipReply->handoff_id)->toBeNull()
        ->and(Message::query()->findOrFail((int) $clip)->handoff_id)->toBeNull();

    $detail = fanSays($fan, $conversation, 'Her nickname is Mimi')->json('data.id');
    $detailReply = Message::query()->where('origin_fan_message_id', $detail)->sole();
    expect(Message::query()->findOrFail((int) $detail)->handoff_id)->toBe($handoff->id)
        ->and($detailReply->handoff_id)->toBe($handoff->id)
        ->and($handoff->refresh()->context_message_ids)->toContain($detail)
        ->and(Handoff::query()->count())->toBe(1)
        ->and($creator->notifications()->count())->toBe(1);

    $generationsBefore = Generation::query()->count();
    $status = fanSays($fan, $conversation, 'Will the video be ready tonight?')->json('data.id');
    $statusReply = Message::query()->where('origin_fan_message_id', $status)->sole();
    expect($statusReply->author_type)->toBe(AuthorType::Ai)
        ->and($statusReply->body)->toContain('waiting for Nova')->toContain("can't give a time")
        ->and(Generation::query()->count())->toBe($generationsBefore);

    actingAs($creator)->postJson("/api/handoffs/{$handoff->id}/claim")->assertOk()->assertJsonPath('data.status', 'claimed');

    $again = fanSays($fan, $conversation, 'Any update?')->json('data.id');
    expect(Message::query()->where('origin_fan_message_id', $again)->sole()->body)->toContain('picked up your request');

    $after = fanSays($fan, $conversation, 'got any tiramisu clip?')->json('data.id');
    expect(Message::query()->where('origin_fan_message_id', $after)->sole()->linkShare?->card_id)->toBe('tiramisu_clip');
});

it('sends a billing dispute to the team with the support_required reason', function () {
    ['fan' => $fan, 'creator' => $creator, 'team' => $team, 'conversation' => $conversation] = chatWorld();

    $billing = fanSays($fan, $conversation, 'I was charged twice, this is a billing problem')->json('data.id');

    $handoff = Handoff::query()->sole();
    expect($handoff->reason)->toBe(HandoffReason::SupportRequired)
        ->and($handoff->target_role)->toBe(UserRole::Team)
        ->and($handoff->trigger_message_id)->toBe($billing)
        ->and($team->notifications()->count())->toBe(1)
        ->and($creator->notifications()->count())->toBe(0);

    actingAs($team)->postJson("/api/handoffs/{$handoff->id}/claim")->assertOk();
    $reply = actingAs($team)->postJson("/api/handoffs/{$handoff->id}/reply", ['body' => 'Sorry about that, I am checking it now.', 'kind' => 'answer'])
        ->assertCreated();

    expect($reply->json('data.author_label'))->toBe("Nova's team")
        ->and($reply->json('data.request_id'))->toBe($handoff->id)
        ->and($handoff->refresh()->status)->toBe(HandoffStatus::Answered);

    $link = fanSays($fan, $conversation, 'got any tiramisu clip?')->json('data.id');
    expect(Message::query()->where('origin_fan_message_id', $link)->sole()->linkShare?->card_id)->toBe('tiramisu_clip');
});

it('routes a request for the team while one for Nova waits, as a separate request', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, 'I want to talk to Nova');
    fanSays($fan, $conversation, 'Actually can someone from the team help me instead?');

    expect(Handoff::query()->orderBy('id')->pluck('target_role')->all())->toBe([UserRole::Creator, UserRole::Team]);
});

it('adds a second direct request to the open request for the same role instead of queuing another', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, 'I want to talk to Nova');
    $second = fanSays($fan, $conversation, 'Please can I speak with Nova?')->json('data.id');

    $handoff = Handoff::query()->sole();
    expect(Message::query()->findOrFail((int) $second)->handoff_id)->toBe($handoff->id)
        ->and($handoff->context_message_ids)->toContain($second)
        ->and($creator->notifications()->count())->toBe(1);
});

it('notifies once for a duplicate send and backs it with a unique index', function () {
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    $payload = sendPayload('I want to talk to Nova');

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", $payload)->assertCreated();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", $payload)->assertOk();

    $handoff = Handoff::query()->sole();
    expect($creator->notifications()->count())->toBe(1);

    $duplicate = fn () => $creator->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'handoff.queued',
        'data' => ['handoff_id' => $handoff->id],
    ]);
    expect($duplicate)->toThrow(UniqueConstraintViolationException::class);
});

it('validates a model proposal: unknown refs are dropped, an unknown reason rejects the generation', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation, 'other' => $other] = chatWorld();
    $foreign = Message::query()->create([
        'conversation_id' => $other->conversations()->firstOrFail()->id,
        'author_type' => AuthorType::Fan,
        'author_id' => $other->id,
        'body' => 'someone else',
    ]);

    fakeProvider(fn () => new ReplyResult('Passing that on', handoff: ['reason' => 'creator_input_required'], refs: [$foreign->id, 99999]));
    $own = fanSays($fan, $conversation, 'Would she use my edit?')->json('data.id');
    drainGenerations();

    $handoff = Handoff::query()->sole();
    expect($handoff->context_message_ids)->toBe([$own])
        ->and($handoff->reason)->toBe(HandoffReason::CreatorInputRequired);

    fakeProvider(fn () => new ReplyResult('hi', handoff: ['reason' => 'refund_everything']));
    fanSays($fan, $conversation, 'something neutral');
    drainGenerations();

    expect(Generation::query()->latest('id')->firstOrFail()->outcome)->toBe(GenerationOutcome::Rejected);
});

it('hands the provider the open requests of this conversation only', function () {
    Queue::fake();
    ['fan' => $fan, 'other' => $other, 'conversation' => $conversation] = chatWorld();
    fanSays($other, $other->conversations()->firstOrFail(), 'I want to talk to Nova');
    fanSays($fan, $conversation, 'I want to talk to Nova');
    Handoff::query()->where('conversation_id', $conversation->id)->update(['status' => HandoffStatus::Claimed]);

    $seen = fakeProvider(fn () => new ReplyResult('ok'));
    fanSays($fan, $conversation, 'hello there');
    drainGenerations();

    $request = $seen[0] ?? throw new RuntimeException('The provider was not called.');
    expect($seen)->toHaveCount(1)
        ->and($request->openRequests)->toHaveCount(1)
        ->and($request->openRequests[0]['status'])->toBe('claimed')
        ->and($request->openRequests[0]['reason'])->toBe('explicit_creator_request');
});

it('does not queue a generation for a retry of a message that was routed to a human', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $id = fanSays($fan, $conversation, 'stub:fail hello')->json('data.id');
    drainGenerations();
    DB::transaction(fn () => app(HandoffService::class)->queue(
        $conversation,
        Message::query()->findOrFail((int) $id),
        HandoffReason::SupportRequired,
    ));

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")->assertStatus(202);

    expect(Generation::query()->count())->toBe(1);
});
