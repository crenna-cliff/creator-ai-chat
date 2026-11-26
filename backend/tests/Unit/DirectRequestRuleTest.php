<?php

declare(strict_types=1);

use App\Domain\Handoff\DirectRequestRule;
use App\Enums\HandoffReason;

it('recognises a direct request to talk to Nova', function (string $text) {
    $result = (new DirectRequestRule)->classify($text);

    expect($result?->reason)->toBe(HandoffReason::ExplicitCreatorRequest)
        ->and($result?->humanOnly)->toBeFalse();
})->with([
    'can I talk to Nova' => 'Can I talk to Nova?',
    'speak with the real one' => 'I want to speak with the real Nova please',
    'curly apostrophe' => 'I’d like to chat with Nova herself',
    'get her' => 'Please get Nova for me',
]);

it('recognises a request for human-only replies and pauses the AI', function (string $text) {
    $result = (new DirectRequestRule)->classify($text);

    expect($result?->reason)->toBe(HandoffReason::ExplicitCreatorRequest)
        ->and($result?->humanOnly)->toBeTrue();
})->with([
    'only from Nova' => 'I only want replies from Nova',
    'no more bot' => "I don't want the bot anymore",
    'human only' => 'human only please',
]);

it('routes a request for general human help to support', function (string $text) {
    expect((new DirectRequestRule)->classify($text)?->reason)->toBe(HandoffReason::SupportRequired);
})->with([
    'a real person' => 'Can I speak to a real person?',
    'someone from the team' => 'Is there someone from the team who can look?',
    'need a human' => 'I need a human',
]);

it('leaves ordinary and identity messages alone', function (string $text) {
    expect((new DirectRequestRule)->classify($text))->toBeNull();
})->with([
    'identity' => 'Is this really Nova?',
    'identity two' => 'are you a bot?',
    'clip' => "Where's the Halloween clip?",
    'birthday alone' => "Mia's birthday is Friday",
    'ambiguous' => 'Can you send her something?',
    'fan of her' => 'I love chatting about Nova and her streams',
]);
