<?php

declare(strict_types=1);

use App\AI\GenerationValidator;
use App\AI\InvalidGenerationException;
use App\AI\ReplyResult;
use App\AI\ValidatedReply;
use App\Enums\HandoffReason;

/**
 * @param  list<string>  $allowed
 */
function validate(ReplyResult $reply, array $allowed = ['halloween_party']): ValidatedReply
{
    return (new GenerationValidator)->validate($reply, $allowed);
}

it('accepts a short friendly reply and a card from the allowlist', function () {
    $validated = validate(new ReplyResult("here's a Halloween highlight :3", ['type' => 'share_card', 'card_id' => 'halloween_party']));

    expect($validated->text)->toBe("here's a Halloween highlight :3")
        ->and($validated->cardId)->toBe('halloween_party');
});

it('accepts handles and a reply without an action', function () {
    $validated = validate(new ReplyResult('Her Twitch is nova-demos and her CreatorChat handle is @nova-demo.'));

    expect($validated->cardId)->toBeNull();
});

it('rejects an unknown card id', function (mixed $cardId) {
    expect(fn () => validate(new ReplyResult('hi', ['type' => 'share_card', 'card_id' => $cardId])))
        ->toThrow(InvalidGenerationException::class, 'unknown_card');
})->with(['not in the catalogue' => 'evil_card', 'a number' => 7, 'missing' => null]);

it('rejects an action type the server does not allow', function () {
    expect(fn () => validate(new ReplyResult('hi', ['type' => 'offer', 'card_id' => 'halloween_party'])))
        ->toThrow(InvalidGenerationException::class, 'unknown_action');
});

it('rejects a link in the text', function (string $text) {
    expect(fn () => validate(new ReplyResult($text)))->toThrow(InvalidGenerationException::class, 'url_in_text');
})->with([
    'https url' => 'Watch https://evil.example/clip now',
    'www url' => 'Go to www.evil.example',
    'bare domain' => 'Try twitch.tv/nova-demos',
]);

it('rejects a price in the text', function (string $text) {
    expect(fn () => validate(new ReplyResult($text)))->toThrow(InvalidGenerationException::class, 'price_in_text');
})->with([
    'dollar sign' => 'The pack is only $4.99 today',
    'euro sign' => 'Just €3 for you',
    'trailing code' => 'It costs 5 dollars',
    'leading code' => 'Pay USD 10 now',
]);

it('rejects private contact details in the text', function (string $text, string $kind) {
    expect(fn () => validate(new ReplyResult($text)))->toThrow(InvalidGenerationException::class, "private_info_{$kind}");
})->with([
    'email' => ['Write to nova.private@mail.example', 'email'],
    'phone' => ['Call +1 415 555 0132 any time', 'phone'],
    'street address' => ['She lives at 221 Baker Street', 'street_address'],
]);

it('does not mistake a date or a boundary sentence for private information', function () {
    $validated = validate(new ReplyResult("I can't share where Nova lives or her home address, sorry! Stream recap from 2026-11-24 though :3"));

    expect($validated->text)->toContain('home address');
});

it('rejects empty and over-long text', function () {
    expect(fn () => validate(new ReplyResult('   ')))->toThrow(InvalidGenerationException::class, 'empty_text')
        ->and(fn () => validate(new ReplyResult(str_repeat('a', GenerationValidator::MAX_LENGTH + 1))))->toThrow(InvalidGenerationException::class, 'too_long');
});

it('accepts a handoff reason the audience policy permits and carries the refs', function () {
    $validated = (new GenerationValidator)->validate(
        new ReplyResult('I will pass that on', handoff: ['reason' => 'creator_action_required'], refs: [4, 9]),
        [],
        ['creator_action_required', 'support_required'],
    );

    expect($validated->handoffReason)->toBe(HandoffReason::CreatorActionRequired)
        ->and($validated->refs)->toBe([4, 9]);
});

it('rejects a handoff reason outside the four codes or outside the policy', function (mixed $reason) {
    expect(fn () => (new GenerationValidator)->validate(
        new ReplyResult('hi', handoff: ['reason' => $reason]),
        [],
        ['creator_action_required'],
    ))->toThrow(InvalidGenerationException::class, 'unknown_handoff_reason');
})->with([
    'invented' => 'refund_everything',
    'real but not permitted' => 'support_required',
    'a number' => 3,
    'missing' => null,
]);

it('accepts an offer id the server listed and a market from the allowlist', function () {
    $validated = (new GenerationValidator)->validate(
        new ReplyResult('Here you go :3', ['type' => 'share_card', 'card_id' => 'halloween_party', 'market' => 'AU'], offer: ['offer_id' => 'stream_highlights_pack_demo']),
        ['halloween_party'],
        [],
        ['stream_highlights_pack_demo'],
        ['US', 'AU', 'PT'],
    );

    expect($validated->offerId)->toBe('stream_highlights_pack_demo')
        ->and($validated->market)->toBe('AU');
});

it('rejects an offer that was not listed for this message', function (mixed $offerId) {
    $reply = new ReplyResult('Try this :3', offer: ['offer_id' => $offerId]);

    expect(fn () => (new GenerationValidator)->validate($reply, [], [], ['stream_highlights_pack_demo']))
        ->toThrow(InvalidGenerationException::class, 'unknown_offer')
        ->and(fn () => (new GenerationValidator)->validate($reply, [], [], []))
        ->toThrow(InvalidGenerationException::class, 'unknown_offer');
})->with(['an invented id' => 'free_everything', 'a number' => 5, 'missing' => null]);

it('rejects a market outside the configured options', function () {
    $reply = new ReplyResult('Here :3', ['type' => 'share_card', 'card_id' => 'amazon_storefront', 'market' => 'CA']);

    expect(fn () => (new GenerationValidator)->validate($reply, ['amazon_storefront'], [], [], ['US', 'AU', 'PT']))
        ->toThrow(InvalidGenerationException::class, 'unknown_market');
});

it('rejects a price in an offer reply', function () {
    expect(fn () => validate(new ReplyResult('The pack is only $4.99!', offer: ['offer_id' => 'x'])))
        ->toThrow(InvalidGenerationException::class, 'price_in_text');
});
