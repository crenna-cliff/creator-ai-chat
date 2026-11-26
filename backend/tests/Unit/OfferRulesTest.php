<?php

declare(strict_types=1);

use App\Domain\Offer\FreeContentRule;
use App\Domain\Offer\OfferInterestRule;

it('hears a preference for free content', function (string $text) {
    expect((new FreeContentRule)->matches($text))->toBeTrue();
})->with([
    'No thanks, just send me the free clips.',
    'only free stuff please',
    "I don't want to pay for anything",
    'not buying today',
    'Keep it free',
    'No thanks, just send me the free clips’',
]);

it('does not mistake a request for a paid extra for a preference for free content', function (string $text) {
    expect((new FreeContentRule)->matches($text))->toBeFalse();
})->with([
    'That clip was fun. Can I try the paid highlights pack?',
    'hey, how’s it going?',
    'I missed the Halloween stream. Got a highlight?',
]);

it('sees interest in a paid extra and not in a greeting or a free clip', function (string $text, bool $interested) {
    expect((new OfferInterestRule)->matches($text))->toBe($interested);
})->with([
    ['That clip was fun. Can I try the paid highlights pack?', true],
    ['Is there a bonus pack?', true],
    ['can I buy something?', true],
    ['hey, how’s it going?', false],
    ['I missed the Halloween stream. Got a highlight?', false],
    ['Is there a tiramisu clip?', false],
]);
