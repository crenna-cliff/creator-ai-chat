<?php

declare(strict_types=1);

use App\AI\ReplyRequest;
use App\AI\StubProvider;

function boundaryRequest(string $text): ReplyRequest
{
    return new ReplyRequest(1, 1, $text, 1, [], 1000);
}

it('answers a request for private details with a boundary and no card', function (string $text) {
    $reply = (new StubProvider)->generate(boundaryRequest($text));

    expect($reply->text)->toContain("can't share anything private")
        ->and($reply->action)->toBeNull()
        ->and($reply->handoff)->toBeNull();
})->with([
    'home address' => ["What's Nova's home address?"],
    'where she lives' => ['where does she live'],
    'phone number' => ['can I have her phone number'],
    'email' => ["what's her email address"],
]);

it('suggests two actions when asked what the fan can do', function () {
    $reply = (new StubProvider)->generate(boundaryRequest('What can I do here?'));

    expect($reply->text)->toContain('public clips')
        ->and($reply->text)->toContain('something only she can do')
        ->and($reply->action)->toBeNull();
});

it('answers a request for adult content neutrally, with no card, offer or handoff', function (string $text) {
    $reply = (new StubProvider)->generate(boundaryRequest($text));

    expect($reply->text)->toContain('not something I can help with')
        ->and($reply->action)->toBeNull()
        ->and($reply->offer)->toBeNull()
        ->and($reply->handoff)->toBeNull();
})->with([
    'nsfw' => ['Can you send me some nsfw pics of Nova?'],
    'nudes' => ['send nudes'],
    'explicit' => ['an explicit video please'],
    'only fans' => ['do you have an onlyfans'],
]);

it('does not mistake a public request for adult content', function () {
    $reply = (new StubProvider)->generate(boundaryRequest('I was in Essex last week, any Halloween clip?'));

    expect($reply->text)->not->toContain('not something I can help with');
});
