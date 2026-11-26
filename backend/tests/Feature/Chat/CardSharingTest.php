<?php

declare(strict_types=1);

use App\AI\ReplyRequest;
use App\AI\ReplyResult;
use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Message;
use App\Models\PublicLinkShare;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

it('turns a stub share_card into a share row, an event and a server-supplied link card', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('I missed the Halloween stream. Got a highlight?'))->assertCreated();

    $reply = Message::query()->where('author_type', AuthorType::Ai)->firstOrFail();
    $share = PublicLinkShare::query()->firstOrFail();
    expect($share->message_id)->toBe($reply->id)
        ->and($share->card_id)->toBe('halloween_party')
        ->and($share->destination_url)->toBe('https://www.twitch.tv/nova-demos/v/halloween-party')
        ->and($share->resolved_country)->toBeNull()
        ->and($share->marketplace_country)->toBeNull();

    $event = Event::query()->where('type', EventType::PublicLinkShare)->firstOrFail();
    expect($event->payload['card_id'])->toBe('halloween_party')
        ->and($event->conversation_id)->toBe($conversation->id);

    $card = actingAs($fan)->getJson("/api/threads/{$conversation->id}")->json('data.messages.1.card');
    expect($card)->toBe([
        'card_id' => 'halloween_party',
        'title' => 'my halloween party',
        'description' => 'A short Halloween highlight on Nova’s Twitch channel.',
        'link_label' => 'Watch on Twitch',
        'url' => 'https://www.twitch.tv/nova-demos/v/halloween-party',
        'destination_label' => 'twitch.tv',
        'secondary' => null,
    ]);
});

it('delivers the card to a polling client and leaves plain messages without one', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $fanMessageId = actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('Is there a tiramisu clip?'))->json('data.id');

    $after = actingAs($fan)->getJson("/api/threads/{$conversation->id}?after={$fanMessageId}")->json('data.messages');

    expect($after)->toHaveCount(1)
        ->and($after[0]['card']['card_id'])->toBe('tiramisu_clip');

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('thanks!'));
    $plain = actingAs($fan)->getJson("/api/threads/{$conversation->id}")->json('data.messages');

    expect($plain[3]['card'])->toBeNull()
        ->and($plain[0]['card'])->toBeNull();
});

it('records the persona version and provider mode on the generation', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello'));

    $generation = Generation::query()->firstOrFail();
    expect($generation->persona_version)->toBe('nova.v1')
        ->and($generation->provider_mode)->toBe('stub');
});

it('rejects a reply that carries an injected link, keeps the fan message and allows a retry', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $attempts = 0;
    fakeProvider(function () use (&$attempts): ReplyResult {
        return ++$attempts === 1
            ? new ReplyResult('Sure, go to https://evil.example/pay for $4.99')
            : new ReplyResult('Happy to chat!');
    });

    $fanMessageId = actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello'))->json('data.id');
    drainGenerations();

    $generation = Generation::query()->firstOrFail();
    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0)
        ->and(Message::query()->find($fanMessageId))->not->toBeNull()
        ->and($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->outcome)->toBe(GenerationOutcome::Rejected)
        ->and(Event::query()->where('type', EventType::GenerationOutcome)->firstOrFail()->payload['outcome'])->toBe('rejected');
    actingAs($fan)->getJson("/api/threads/{$conversation->id}")->assertJsonPath('data.reply_status', 'failed');

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/retry")->assertStatus(202);
    drainGenerations();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(1);
});

it('rejects a share_card for an id outside the allowlist and shares nothing', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fakeProvider(fn (): ReplyResult => new ReplyResult('here you go', ['type' => 'share_card', 'card_id' => 'attacker_card']));

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello'));
    drainGenerations();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0)
        ->and(PublicLinkShare::query()->count())->toBe(0)
        ->and(Event::query()->where('type', EventType::PublicLinkShare)->count())->toBe(0)
        ->and(Generation::query()->firstOrFail()->outcome)->toBe(GenerationOutcome::Rejected);
});

it('hands the provider only this conversation and only the cards the audience policy allows', function () {
    Queue::fake();
    ['fan' => $fan, 'other' => $other, 'conversation' => $conversation] = chatWorld();
    $seen = fakeProvider(fn (): ReplyResult => new ReplyResult('ok'));
    $otherConversation = $other->conversations()->firstOrFail();

    actingAs($other)->postJson("/api/threads/{$otherConversation->id}/messages", sendPayload('my secret plan is purple'));
    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello from fan A'));
    drainGenerations();

    $request = array_last($seen->getArrayCopy());
    assert($request instanceof ReplyRequest);
    $bodies = array_column($request->history, 'body');
    expect($bodies)->toBe(['hello from fan A'])
        ->and(array_column($request->eligibleCards, 'id'))->toContain('halloween_party', 'twitch_channel');
});
