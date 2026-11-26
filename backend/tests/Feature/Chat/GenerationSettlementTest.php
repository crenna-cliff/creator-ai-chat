<?php

declare(strict_types=1);

use App\AI\ValidatedReply;
use App\Domain\Chat\PublishReply;
use App\Domain\Handoff\ReplyModeService;
use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Jobs\GenerateReply;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

it('settles the generation as failed when the provider throws something unexpected, and a retry queues a fresh one', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fakeProvider(fn () => throw new RuntimeException('connection reset'));
    fanSays($fan, $conversation, 'hello');
    $job = Queue::pushed(GenerateReply::class)->firstOrFail();

    expect(fn () => app()->call($job->handle(...)))->toThrow(RuntimeException::class);
    $job->failed(new RuntimeException('connection reset'));
    $job->failed(new RuntimeException('connection reset'));

    $generation = Generation::query()->sole();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->outcome)->toBe(GenerationOutcome::ProviderError)
        ->and(Event::query()->where('type', EventType::GenerationOutcome)->count())->toBe(1)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0);

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")->assertStatus(202);

    $retry = Generation::query()->latest('id')->firstOrFail();
    expect(Generation::query()->count())->toBe(2)
        ->and($retry->status)->toBe(GenerationStatus::Pending)
        ->and($retry->attempt)->toBe(2);
});

/**
 * A fan message that already has its reply, plus a second pending generation for it.
 *
 * @return array{fan: User, conversation: Conversation, duplicate: Generation}
 */
function answeredMessageWithSecondGeneration(): array
{
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'hello');
    drainGenerations();

    $first = Generation::query()->sole();
    $duplicate = Generation::query()->create([
        'conversation_id' => $conversation->id,
        'fan_message_id' => $first->fan_message_id,
        'attempt' => 2,
        'status' => GenerationStatus::Pending,
        'provider_mode' => 'stub',
    ]);

    return compact('fan', 'conversation', 'duplicate');
}

it('cancels a second generation for a fan message that already has a reply as a duplicate', function () {
    ['duplicate' => $duplicate] = answeredMessageWithSecondGeneration();

    $published = app(PublishReply::class)->publish($duplicate->id, new ValidatedReply('a second answer'));

    $duplicate->refresh();
    expect($published)->toBeNull()
        ->and($duplicate->status)->toBe(GenerationStatus::Cancelled)
        ->and($duplicate->outcome)->toBe(GenerationOutcome::Duplicate)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(1);
});

it('refuses a retry when the latest generation was cancelled', function () {
    ['fan' => $fan, 'conversation' => $conversation, 'duplicate' => $duplicate] = answeredMessageWithSecondGeneration();
    app(PublishReply::class)->publish($duplicate->id, new ValidatedReply('a second answer'));

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")
        ->assertStatus(409)
        ->assertJsonPath('detail', 'There is no failed reply to retry.');

    expect(Generation::query()->count())->toBe(2);
});

it('ignores a late failure of a generation that a takeover already cancelled', function () {
    Queue::fake();
    ['fan' => $fan, 'creator' => $creator, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, 'hello');
    $generation = Generation::query()->sole();

    app(ReplyModeService::class)->takeOver($conversation, $creator);
    app(PublishReply::class)->fail($generation->id, GenerationOutcome::ProviderError);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Cancelled)
        ->and($generation->outcome)->toBe(GenerationOutcome::CancelledPause)
        ->and(Event::query()->where('type', EventType::GenerationOutcome)->count())->toBe(1);
});
