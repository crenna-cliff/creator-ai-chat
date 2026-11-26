<?php

declare(strict_types=1);

use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;

use function Pest\Laravel\actingAs;

it('logs ids, outcome and elapsed time but never message text', function () {
    config([
        'logging.default' => 'spy',
        'logging.channels.spy' => ['driver' => 'monolog', 'handler' => TestHandler::class, 'level' => 'debug'],
    ]);
    Log::forgetChannel('spy');

    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();
    $secret = 'my-card-number-4242-and-a-secret-note';

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload($secret))->assertCreated();

    $logger = Log::channel('spy');
    assert($logger instanceof Logger);
    $monolog = $logger->getLogger();
    assert($monolog instanceof MonologLogger);
    $handler = $monolog->getHandlers()[0];
    assert($handler instanceof TestHandler);

    $lines = array_map(fn ($record) => json_encode([$record->message, $record->context, $record->extra], JSON_THROW_ON_ERROR), $handler->getRecords());
    $all = implode("\n", $lines);

    expect($all)->toContain('generation.settled')
        ->toContain('http.request')
        ->toContain('"conversation_id":'.$conversation->id)
        ->toContain('elapsed_ms')
        ->toContain('request_id');
    expect(str_contains($all, 'card-number') || str_contains($all, 'secret-note'))->toBeFalse();
});
