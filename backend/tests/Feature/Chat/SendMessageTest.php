<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Jobs\GenerateReply;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Message;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

it('persists a fan message with a pending generation and queues the job after commit', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('Hi Nova'))
        ->assertCreated()
        ->assertJsonPath('data.author_type', 'fan');

    expect(Message::query()->count())->toBe(1)
        ->and(Generation::query()->where('status', 'pending')->count())->toBe(1);

    Queue::assertPushed(GenerateReply::class, fn (GenerateReply $job) => $job->afterCommit === true);
});

it('creates one row for a duplicate client request id', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $payload = sendPayload('Hi Nova');

    $first = actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", $payload)->assertCreated();
    $second = actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", $payload)->assertOk();

    expect(Message::query()->count())->toBe(1)
        ->and(Generation::query()->count())->toBe(1)
        ->and($second->json('data.id'))->toBe($first->json('data.id'));
    Queue::assertPushed(GenerateReply::class, 1);
});

it('saves a second message while a generation is pending without a second generation', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('first'))->assertCreated();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('second'))->assertCreated();

    expect(Message::query()->count())->toBe(2)
        ->and(Generation::query()->count())->toBe(1);
});

it('validates the body and the client request id', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", ['body' => '', 'client_request_id' => 'nope'])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['body', 'client_request_id']]);

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", ['body' => str_repeat('a', 2001), 'client_request_id' => (string) Str::uuid()])
        ->assertStatus(422);

    expect(Message::query()->count())->toBe(0);
});

it('derives human attribution from the session and ignores a spoofed author', function () {
    Queue::fake();
    ['creator' => $creator, 'team' => $team, 'fan' => $fan, 'conversation' => $conversation] = chatWorld();
    takeOver($conversation, $team);

    $spoof = ['body' => 'Hello from me', 'author_type' => 'creator', 'author_id' => $creator->id];

    $response = actingAs($team)->postJson("/api/threads/{$conversation->id}/messages", $spoof)->assertCreated();

    $message = Message::query()->findOrFail((int) $response->json('data.id'));
    expect($message->author_type)->toBe(AuthorType::Team)
        ->and($message->author_id)->toBe($team->id)
        ->and($response->json('data.author_label'))->toBe("Nova's team");

    takeOver($conversation, $creator);
    actingAs($creator)->postJson("/api/threads/{$conversation->id}/messages", ['body' => 'Hi!'])->assertCreated();
    expect(Message::query()->latest('id')->firstOrFail()->author_type)->toBe(AuthorType::Creator);

    expect(Generation::query()->count())->toBe(0);
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", ['body' => 'x'])->assertStatus(422);
});

it('does not queue a generation when AI replies are paused', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $conversation->update(['reply_mode' => 'human_only']);

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello?'))->assertCreated();

    expect(Message::query()->count())->toBe(1)->and(Generation::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('records one fan_message event per message, and none for a duplicate request', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $payload = sendPayload('Hi Nova');

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", $payload)->assertCreated();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", $payload)->assertOk();
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('and another'))->assertCreated();

    $events = Event::query()->where('type', EventType::FanMessage)->get();

    expect($events)->toHaveCount(2)
        ->and($events->every(fn (Event $event): bool => $event->conversation_id === $conversation->id))->toBeTrue();
});
