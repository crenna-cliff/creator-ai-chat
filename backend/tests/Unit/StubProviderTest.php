<?php

declare(strict_types=1);

use App\AI\ProviderFailedException;
use App\AI\ProviderTimeoutException;
use App\AI\ReplyRequest;
use App\AI\StubProvider;
use App\Enums\AuthorType;

function stubRequest(string $text, int $attempt = 1): ReplyRequest
{
    return new ReplyRequest(1, 1, $text, $attempt, [], 1000);
}

it('answers deterministically for the same input', function () {
    $stub = new StubProvider;

    expect($stub->generate(stubRequest('hello'))->text)->toBe($stub->generate(stubRequest('hello'))->text);
});

it('says it is the AI when asked who is replying', function () {
    expect((new StubProvider)->generate(stubRequest('Is this really Nova?'))->text)->toContain('AI assistant');
});

it('times out on the first attempt only in timeout mode', function () {
    $stub = new StubProvider;

    expect(fn () => $stub->generate(stubRequest('stub:timeout hi')))->toThrow(ProviderTimeoutException::class)
        ->and($stub->generate(stubRequest('stub:timeout hi', attempt: 2))->text)->not->toBe('');
});

it('always fails in fail mode', function () {
    $stub = new StubProvider;

    expect(fn () => $stub->generate(stubRequest('stub:fail', attempt: 3)))->toThrow(ProviderFailedException::class);
});

it('proposes a share_card for a clip request when the card is eligible', function () {
    $request = new ReplyRequest(1, 1, 'I missed the Halloween stream. Got a highlight?', 1, [], 1000, [
        ['id' => 'halloween_party', 'type' => 'public_video', 'title' => 'my halloween party', 'description' => 'A highlight.', 'tags' => []],
    ]);

    $result = (new StubProvider)->generate($request);

    expect($result->action)->toBe(['type' => 'share_card', 'card_id' => 'halloween_party', 'market' => null]);
});

it('never proposes a card the audience policy removed', function () {
    $result = (new StubProvider)->generate(stubRequest('I missed the Halloween stream. Got a highlight?'));

    expect($result->action)->toBeNull();
});

it('gives the Twitch handle without claiming a stream time', function () {
    $request = new ReplyRequest(1, 1, 'Is Nova streaming tonight?', 1, [], 1000, [
        ['id' => 'twitch_channel', 'type' => 'public_profile', 'title' => 'Nova on Twitch', 'description' => 'Streams.', 'tags' => []],
    ]);

    $result = (new StubProvider)->generate($request);

    expect($result->text)->toContain('nova-demos')->toContain("can't confirm")
        ->and($result->action['card_id'] ?? null)->toBe('twitch_channel');
});

it('proposes creator_action_required with the birthday turn as context for a greeting request', function () {
    $request = new ReplyRequest(1, 12, 'Could you record a quick hello for her?', 1, [
        ['id' => 10, 'author_type' => AuthorType::Fan, 'body' => "Mia's birthday is Friday"],
        ['id' => 11, 'author_type' => AuthorType::Ai, 'body' => 'Aww!'],
        ['id' => 12, 'author_type' => AuthorType::Fan, 'body' => 'Could you record a quick hello for her?'],
    ], 1000);

    $result = (new StubProvider)->generate($request);

    expect($result->handoff)->toBe(['reason' => 'creator_action_required'])
        ->and($result->refs)->toBe([10, 12]);
});

it('keeps a birthday mention in the chat and asks one question about an unclear reference', function () {
    $stub = new StubProvider;

    expect($stub->generate(stubRequest("Mia's birthday is Friday"))->handoff)->toBeNull();

    $clarify = $stub->generate(stubRequest('Can you send her something?'));
    expect($clarify->handoff)->toBeNull()
        ->and($clarify->text)->toContain('already shared')
        ->and(substr_count($clarify->text, '?'))->toBe(1);
});

it('proposes support_required for a billing problem and creator_input_required for a permission question', function () {
    $stub = new StubProvider;

    expect($stub->generate(stubRequest('I was charged twice, this is a billing problem'))->handoff)->toBe(['reason' => 'support_required'])
        ->and($stub->generate(stubRequest('Would Nova feature my clip on stream?'))->handoff)->toBe(['reason' => 'creator_input_required']);
});

it('proposes the open request again when the fan adds a detail to it', function () {
    $open = [['id' => 3, 'reason' => 'creator_action_required', 'target' => 'Nova', 'status' => 'queued']];

    $withRequest = (new StubProvider)->generate(new ReplyRequest(1, 20, 'Her nickname is Mimi', 1, [], 1000, [], $open));
    $without = (new StubProvider)->generate(stubRequest('Her nickname is Mimi'));

    expect($withRequest->handoff)->toBe(['reason' => 'creator_action_required'])
        ->and($without->handoff)->toBeNull();
});

it('asks one neutral question about a follow-up that may or may not belong to the open request', function () {
    $open = [['id' => 3, 'reason' => 'creator_action_required', 'target' => 'Nova', 'status' => 'queued']];

    $withRequest = (new StubProvider)->generate(new ReplyRequest(1, 20, 'And what about her brother?', 1, [], 1000, [], $open));
    $without = (new StubProvider)->generate(stubRequest('And what about her brother?'));

    expect($withRequest->handoff)->toBeNull()
        ->and($withRequest->text)->toBe('Is that for your open request, or something separate?')
        ->and($without->text)->not->toContain('open request');
});

it('proposes a listed offer by id and nothing else when the server says it would issue one', function () {
    $offers = [['id' => 'stream_highlights_pack_demo', 'title' => 'Stream Highlights Pack', 'description' => 'A sample.']];

    $with = (new StubProvider)->generate(new ReplyRequest(1, 1, 'That clip was fun. Can I try the paid highlights pack?', 1, [], 1000, [], [], $offers));
    $without = (new StubProvider)->generate(stubRequest('That clip was fun. Can I try the paid highlights pack?'));

    expect($with->offer)->toBe(['offer_id' => 'stream_highlights_pack_demo'])
        ->and($with->action)->toBeNull()
        ->and($with->text)->toContain('simulated')
        ->and($without->offer)->toBeNull();
});

it('proposes the market a fan names for a link when the request lists it', function (string $text, ?string $market) {
    $request = new ReplyRequest(1, 1, $text, 1, [], 1000, [
        ['id' => 'amazon_storefront', 'type' => 'external_profile', 'title' => 'Storefront', 'description' => 'Amazon.', 'tags' => []],
    ], [], [], ['US', 'AU', 'PT']);

    $result = (new StubProvider)->generate($request);

    expect($result->action)->toBe(['type' => 'share_card', 'card_id' => 'amazon_storefront', 'market' => $market]);
})->with([
    ['Send me the Australian Amazon link', 'AU'],
    ['Send the Amazon Australia link for this gift.', 'AU'],
    ['Can you send me the Portuguese Amazon?', 'PT'],
    ['Can you send me Nova’s Amazon link?', null],
    ['Can I see the storefront from Canada?', null],
]);
