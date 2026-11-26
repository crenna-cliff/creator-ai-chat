<?php

declare(strict_types=1);

use App\AI\ValidatedReply;
use App\Domain\Chat\PublishReply;
use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Message;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

it('publishes exactly one AI reply linked to the fan message and records the outcome event', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    $fanMessageId = actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello there'))->json('data.id');
    drainGenerations();

    $replies = Message::query()->where('author_type', AuthorType::Ai)->get();
    expect($replies)->toHaveCount(1)
        ->and($replies->first()?->origin_fan_message_id)->toBe($fanMessageId);

    $event = Event::query()->where('type', EventType::GenerationOutcome)->firstOrFail();
    expect($event->payload['outcome'])->toBe('published')
        ->and($event->payload['latency_ms'])->toBeInt()
        ->and($event->source->value)->toBe('live');

    actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.reply_status', 'idle');
});

it('runs the whole path on the sync queue with the dispatch after commit', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello there'))->assertCreated();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(1);
});

it('creates one reply when the same generation is published twice', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello'));
    $generation = Generation::query()->firstOrFail();

    $publish = app(PublishReply::class);
    $first = $publish->publish($generation->id, new ValidatedReply('one'));
    $second = $publish->publish($generation->id, new ValidatedReply('two'));

    expect($first)->not->toBeNull()
        ->and($second)->toBeNull()
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(1)
        ->and(Event::query()->where('type', EventType::GenerationOutcome)->count())->toBe(1);
});

it('backs the one-reply rule with a unique index on the originating fan message', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $fanMessageId = actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello'))->json('data.id');

    $make = fn () => Message::query()->create([
        'conversation_id' => $conversation->id,
        'author_type' => AuthorType::Ai,
        'body' => 'reply',
        'origin_fan_message_id' => $fanMessageId,
    ]);
    $make();

    expect($make)->toThrow(UniqueConstraintViolationException::class);
});

it('allows only one pending generation per conversation at the database level', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('one'));
    $second = Message::query()->create(['conversation_id' => $conversation->id, 'author_type' => AuthorType::Fan, 'author_id' => $fan->id, 'body' => 'two']);

    $insert = fn () => Generation::query()->create([
        'conversation_id' => $conversation->id,
        'fan_message_id' => $second->id,
        'status' => GenerationStatus::Pending,
        'provider_mode' => 'stub',
    ]);

    expect($insert)->toThrow(UniqueConstraintViolationException::class);
});

it('keeps the fan message when the stub times out and one retry gives one reply', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $fanMessageId = actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('stub:timeout hello'))->json('data.id');

    drainGenerations();

    expect(Message::query()->find($fanMessageId))->not->toBeNull()
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0)
        ->and(Generation::query()->firstOrFail()->outcome)->toBe(GenerationOutcome::Timeout);
    actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.reply_status', 'failed');

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")->assertStatus(202);
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")->assertStatus(202);
    drainGenerations();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(1)
        ->and(Generation::query()->count())->toBe(2);
    actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.reply_status', 'idle');

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")->assertStatus(202);
    expect(Generation::query()->count())->toBe(2);
});

it('keeps failing in stub:fail mode and still leaves the thread usable', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('stub:fail please'));
    drainGenerations();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry");
    drainGenerations();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0);
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello again'))->assertCreated();
    drainGenerations();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(1);
});

it('queues one generation for the latest unanswered message once the pending one settles', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('first'));
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('second'));
    $third = actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('third'))->json('data.id');

    drainGenerations();

    $generations = Generation::query()->orderBy('id')->get();
    expect($generations)->toHaveCount(2)
        ->and($generations->last()?->fan_message_id)->toBe($third)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(2);
});

it('discards a pending reply after a full pause and records a cancellation', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello'));

    $conversation->update(['reply_mode' => 'human_only']);
    drainGenerations();

    $generation = Generation::query()->firstOrFail();
    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0)
        ->and($generation->status)->toBe(GenerationStatus::Cancelled)
        ->and($generation->outcome)->toBe(GenerationOutcome::CancelledPause)
        ->and(Event::query()->where('type', EventType::GenerationOutcome)->firstOrFail()->payload['outcome'])->toBe('cancelled_pause');
});

it('refuses a retry while AI replies are paused', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('stub:fail'));
    drainGenerations();
    $conversation->update(['reply_mode' => 'human_only']);

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")->assertStatus(409)->assertJsonPath('status', 409);
});

it('refuses a retry when there is nothing to retry', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")->assertStatus(409);
});

it('forbids retrying someone else\'s reply', function () {
    ['other' => $other, 'conversation' => $conversation] = chatWorld();

    actingAs($other)->postJson("/api/threads/{$conversation->id}/retry")->assertForbidden();
});
