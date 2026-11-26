<?php

declare(strict_types=1);

use App\AI\ReplyResult;
use App\Domain\Handoff\HandoffService;
use App\Enums\AuthorType;
use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use App\Enums\HandoffReason;
use App\Enums\OfferState;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Message;
use App\Models\Offer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

const PACK_REQUEST = 'That clip was fun. Can I try the paid highlights pack?';

function offerFor(Conversation $conversation): ?Offer
{
    return Offer::query()->where('conversation_id', $conversation->id)->first();
}

it('keeps a greeting conversational and issues one priced, simulated offer for a highlights pack request', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, 'hey, how’s it going?')->assertCreated();
    expect(offerFor($conversation))->toBeNull();

    fanSays($fan, $conversation, PACK_REQUEST)->assertCreated();

    $offer = offerFor($conversation);
    $reply = Message::query()->where('author_type', AuthorType::Ai)->latest('id')->firstOrFail();
    expect($offer)->not->toBeNull()
        ->and($offer?->state)->toBe(OfferState::Issued)
        ->and($offer?->message_id)->toBe($reply->id)
        ->and($offer?->amount_cents)->toBe(499)
        ->and($offer?->currency)->toBe('USD')
        ->and($offer?->catalogue_item_id)->toBe('stream_highlights_pack_demo');

    $thread = actingAs($fan)->getJson("/api/threads/{$conversation->id}")->json('data');
    expect($thread['offer'])->toMatchArray([
        'state' => 'issued',
        'title' => 'Stream Highlights Pack',
        'label' => 'Simulated purchase',
        'price_label' => '$4.99',
        'unlock' => null,
    ])
        ->and(array_values(array_filter($thread['messages'], fn (array $message): bool => $message['id'] === $reply->id))[0]['offer_id'])->toBe($offer?->id)
        ->and($reply->body)->not->toContain('$');
});

it('counts the issued offer once and as its own event, separate from a link share', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, PACK_REQUEST);
    fanSays($fan, $conversation, 'Is there a tiramisu clip?');

    expect(Event::query()->where('type', EventType::OfferIssued)->count())->toBe(1)
        ->and(Event::query()->where('type', EventType::PublicLinkShare)->count())->toBe(1);
});

it('never issues a second offer in the same conversation', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, PACK_REQUEST);
    fanSays($fan, $conversation, 'Is there any bonus pack too?');

    expect(Offer::query()->where('conversation_id', $conversation->id)->count())->toBe(1)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(2);
});

it('gives one result for a repeated accept and unlocks the sample content', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, PACK_REQUEST);
    $offer = offerFor($conversation);

    $first = actingAs($fan)->postJson("/api/offers/{$offer?->id}/accept")->assertOk();
    $second = actingAs($fan)->postJson("/api/offers/{$offer?->id}/accept")->assertOk();

    expect($first->json('data'))->toBe($second->json('data'))
        ->and($first->json('data.state'))->toBe('accepted')
        ->and($first->json('data.unlock.title'))->toBe('Stream night bingo')
        ->and($first->json('data.unlock.squares'))->toHaveCount(9)
        ->and(Event::query()->where('type', EventType::OfferAccepted)->count())->toBe(1)
        ->and(Event::query()->where('type', EventType::OfferDeclined)->count())->toBe(0)
        ->and(actingAs($fan)->getJson("/api/threads/{$conversation->id}")->json('data.offer.state'))->toBe('accepted');
});

it('records a decline once and keeps the chat open and offer-free afterwards', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, PACK_REQUEST);
    $offer = offerFor($conversation);

    actingAs($fan)->postJson("/api/offers/{$offer?->id}/decline")->assertOk()->assertJsonPath('data.state', 'declined')->assertJsonPath('data.unlock', null);
    actingAs($fan)->postJson("/api/offers/{$offer?->id}/decline")->assertOk()->assertJsonPath('data.state', 'declined');
    fanSays($fan, $conversation, 'Any paid bonus pack left?')->assertCreated();
    fanSays($fan, $conversation, 'Is there a tiramisu clip?')->assertCreated();

    expect(Event::query()->where('type', EventType::OfferDeclined)->count())->toBe(1)
        ->and(Offer::query()->count())->toBe(1)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(3);
});

it('refuses to flip a decision once it is recorded', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, PACK_REQUEST);
    $offer = offerFor($conversation);

    actingAs($fan)->postJson("/api/offers/{$offer?->id}/accept")->assertOk();
    actingAs($fan)->postJson("/api/offers/{$offer?->id}/decline")->assertConflict();

    expect($offer?->refresh()->state)->toBe(OfferState::Accepted);
});

it('lets only the fan the offer was made to decide', function () {
    ['fan' => $fan, 'other' => $other, 'creator' => $creator, 'team' => $team, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, PACK_REQUEST);
    $offer = offerFor($conversation);

    actingAs($other)->postJson("/api/offers/{$offer?->id}/accept")->assertForbidden();
    actingAs($creator)->postJson("/api/offers/{$offer?->id}/accept")->assertForbidden();
    actingAs($team)->postJson("/api/offers/{$offer?->id}/decline")->assertForbidden();

    expect($offer?->refresh()->state)->toBe(OfferState::Issued);
});

it('needs a login to decide an offer', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, PACK_REQUEST);

    Auth::forgetGuards();

    postJson('/api/offers/'.offerFor($conversation)?->id.'/accept')->assertUnauthorized();
});

it('does not unlock the sample content until the offer is accepted', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, PACK_REQUEST);

    $json = actingAs($fan)->getJson("/api/threads/{$conversation->id}")->getContent();

    expect($json)->not->toContain('Stream night bingo')
        ->and($json)->not->toContain('squares');
});

it('holds the offer while a human request is open', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fanSays($fan, $conversation, "Mia's birthday is Friday");
    fanSays($fan, $conversation, 'Could you record a quick hello for her?');

    fanSays($fan, $conversation, PACK_REQUEST)->assertCreated();

    expect(offerFor($conversation))->toBeNull()
        ->and(Event::query()->where('type', EventType::OfferIssued)->count())->toBe(0);
});

it('never offers after a preference for free content', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, 'No thanks, just send me the free clips.');
    fanSays($fan, $conversation, PACK_REQUEST);

    expect(offerFor($conversation))->toBeNull();
});

it('lets the model propose the offer only by listed id and the server refuse it at publish when a request opened meanwhile', function () {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $seen = fakeProvider(function ($request) use ($conversation): ReplyResult {
        expect(array_column($request->eligibleOffers, 'id'))->toBe(['stream_highlights_pack_demo']);
        $later = Message::query()->create([
            'conversation_id' => $conversation->id,
            'author_type' => AuthorType::Fan,
            'author_id' => $conversation->fan_id,
            'body' => 'Could you record a quick hello for her?',
            'client_request_id' => (string) Str::uuid(),
        ]);
        app(HandoffService::class)->queue($conversation, $later, HandoffReason::CreatorActionRequired);

        return new ReplyResult('There is a sample pack, the checkout is simulated :3', offer: ['offer_id' => 'stream_highlights_pack_demo']);
    });

    fanSays($fan, $conversation, PACK_REQUEST);
    drainGenerations();

    expect($seen)->toHaveCount(1)
        ->and(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(1)
        ->and(offerFor($conversation))->toBeNull()
        ->and(Generation::query()->firstOrFail()->outcome)->toBe(GenerationOutcome::Published);
});

it('rejects an offer id the model invented, and an offer proposed when none is listed', function (string $offerId, string $text) {
    Queue::fake();
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    fakeProvider(fn (): ReplyResult => new ReplyResult('Try this :3', offer: ['offer_id' => $offerId]));

    fanSays($fan, $conversation, $text);
    drainGenerations();

    expect(Message::query()->where('author_type', AuthorType::Ai)->count())->toBe(0)
        ->and(offerFor($conversation))->toBeNull()
        ->and(Generation::query()->firstOrFail()->outcome)->toBe(GenerationOutcome::Rejected);
})->with([
    'invented id' => ['free_everything', PACK_REQUEST],
    'no interest, so nothing listed' => ['stream_highlights_pack_demo', 'hey, how’s it going?'],
]);

it('takes the amount and currency from the catalogue, never from the reply', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    fanSays($fan, $conversation, PACK_REQUEST);

    $offer = offerFor($conversation);
    expect([$offer?->amount_cents, $offer?->currency])->toBe([499, 'USD']);
});
