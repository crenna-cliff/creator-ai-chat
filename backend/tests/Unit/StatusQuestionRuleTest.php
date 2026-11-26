<?php

declare(strict_types=1);

use App\Domain\Handoff\StatusQuestionRule;

it('recognises a question about the outcome or timing of a request', function (string $text) {
    expect((new StatusQuestionRule)->matches($text))->toBeTrue();
})->with([
    'ready tonight' => 'Will the video be ready tonight?',
    'update' => 'Any update?',
    'when will she' => 'When will she reply?',
    'did she see' => 'Did Nova see my message?',
    'how long' => 'How long will it take',
]);

it('does not treat a topic change or a detail as a status question', function (string $text) {
    expect((new StatusQuestionRule)->matches($text))->toBeFalse();
})->with([
    'clip' => "Where's the Halloween clip?",
    'detail' => 'Her nickname is Mimi',
    'stream time' => 'when is her next stream?',
    'greeting' => 'hey there',
]);
