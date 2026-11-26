<?php

declare(strict_types=1);

use App\AI\ReplyProvider;
use App\Enums\EventType;
use App\Models\Event;
use App\Models\Generation;

use function Pest\Laravel\actingAs;

it('records the provider mode and model id on the generation and its outcome event', function () {
    ['fan' => $fan, 'conversation' => $conversation] = chatWorld();

    actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload('hello there'))->assertCreated();

    $generation = Generation::query()->firstOrFail();
    $event = Event::query()->where('type', EventType::GenerationOutcome)->firstOrFail();

    expect($generation->provider_mode)->toBe('stub')
        ->and($generation->model)->toBe('stub')
        ->and($event->payload['model'])->toBe('stub');
});

it('records the model the live adapters were built with', function () {
    config(['ai.provider' => 'openai', 'ai.openai_api_key' => 'test-key-not-real', 'ai.model' => null]);

    expect(app(ReplyProvider::class)->model())->toBe('gpt-6.2-sol');

    config(['ai.provider' => 'anthropic', 'ai.anthropic_api_key' => 'test-key-not-real']);

    expect(app(ReplyProvider::class)->model())->toBe('claude-opus-5-5');

    config(['ai.model' => 'custom-override']);

    expect(app(ReplyProvider::class)->model())->toBe('custom-override');
});
