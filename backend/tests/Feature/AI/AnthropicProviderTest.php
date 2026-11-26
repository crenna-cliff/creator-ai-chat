<?php

declare(strict_types=1);

use Anthropic\Client;
use Anthropic\RequestOptions;
use App\AI\AnthropicProvider;
use App\AI\Persona;
use App\AI\PromptBuilder;
use App\AI\ProviderFailedException;
use App\AI\ProviderTimeoutException;
use App\AI\ReplyProvider;
use App\AI\ReplyRequest;
use App\Enums\AuthorType;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * @param  list<Response|Throwable>  $responses
 * @return array{0: AnthropicProvider, 1: ArrayObject<int, RequestInterface>}
 */
function anthropicProvider(array $responses): array
{
    $sent = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::mapRequest(function ($request) use ($sent) {
        $sent->append($request);

        return $request;
    }));

    $client = new Client(
        apiKey: 'test-key-not-real',
        requestOptions: RequestOptions::with(transporter: new HttpClient(['handler' => $stack])),
    );

    return [new AnthropicProvider($client, new PromptBuilder(Persona::current()), 'claude-opus-5-5'), $sent];
}

/**
 * @param  list<array<string, mixed>>  $content
 */
function anthropicBody(string $stopReason, array $content): Response
{
    return new Response(200, ['content-type' => 'application/json'], json_encode([
        'id' => 'msg_test',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-opus-5-5',
        'content' => $content,
        'stop_reason' => $stopReason,
        'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ], JSON_THROW_ON_ERROR));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return list<array<string, mixed>>
 */
function structured(array $overrides = []): array
{
    return [['type' => 'text', 'text' => json_encode(array_merge([
        'reply' => "here's a little Halloween highlight :3",
        'action' => ['type' => 'share_card', 'card_id' => 'halloween_party'],
        'handoff' => null,
        'refs' => [3],
    ], $overrides), JSON_THROW_ON_ERROR)]];
}

function anthropicRequest(): ReplyRequest
{
    return new ReplyRequest(1, 3, 'I missed the Halloween stream. Got a highlight?', 1, [
        ['id' => 3, 'author_type' => AuthorType::Fan, 'body' => 'I missed the Halloween stream. Got a highlight?'],
    ], 5000, [
        ['id' => 'halloween_party', 'type' => 'public_video', 'title' => 'my halloween party', 'description' => 'A highlight.', 'tags' => ['halloween']],
    ]);
}

it('parses the structured reply into a proposal', function () {
    [$provider] = anthropicProvider([anthropicBody('end_turn', structured())]);

    $result = $provider->generate(anthropicRequest());

    expect($result->text)->toBe("here's a little Halloween highlight :3")
        ->and($result->action)->toBe(['type' => 'share_card', 'card_id' => 'halloween_party'])
        ->and($result->handoff)->toBeNull()
        ->and($result->refs)->toBe([3])
        ->and($provider)->toBeInstanceOf(AnthropicProvider::class);
});

it('sends the configured model with low effort, a JSON schema, the fallback beta and nothing the model rejects', function () {
    [$provider, $sent] = anthropicProvider([anthropicBody('end_turn', structured())]);

    $provider->generate(anthropicRequest());

    /** @var Request $request */
    $request = $sent[0];
    $body = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);

    expect($request->getHeaderLine('Authorization'))->toBe('Bearer test-key-not-real')
        ->and($request->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01')
        ->and($body['model'])->toBe('claude-opus-5-5')
        ->and($body['fallbacks'])->toBe('default')
        ->and($body['output_config']['effort'])->toBe('low')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['output_config']['format']['schema']['properties']['action']['anyOf'][1]['properties']['card_id']['enum'])->toBe(['halloween_party'])
        ->and($body)->not->toHaveKeys(['temperature', 'top_p', 'top_k', 'thinking'])
        ->and($body['messages'])->toHaveCount(1)
        ->and($body['messages'][0]['role'])->toBe('user')
        ->and($body['system'])->toContain('nova.v1');
});

it('uses the answer of the model that finished the turn after a server-side fallback', function () {
    [$provider] = anthropicProvider([anthropicBody('end_turn', [
        ['type' => 'text', 'text' => 'partial from the model that declined'],
        ...structured(['reply' => 'final answer', 'action' => null]),
    ])]);

    expect($provider->generate(anthropicRequest())->text)->toBe('final answer');
});

it('treats a refusal as a failed generation', function () {
    [$provider] = anthropicProvider([anthropicBody('refusal', [])]);

    expect(fn () => $provider->generate(anthropicRequest()))->toThrow(ProviderFailedException::class, 'refused');
});

it('treats a truncated answer as a failed generation', function () {
    [$provider] = anthropicProvider([anthropicBody('max_tokens', [['type' => 'text', 'text' => '{"reply": "cut o']])]);

    expect(fn () => $provider->generate(anthropicRequest()))->toThrow(ProviderFailedException::class);
});

it('treats text that is not the promised JSON as a failed generation', function (string $text) {
    [$provider] = anthropicProvider([anthropicBody('end_turn', [['type' => 'text', 'text' => $text]])]);

    expect(fn () => $provider->generate(anthropicRequest()))->toThrow(ProviderFailedException::class);
})->with(['prose' => 'Sure, here you go!', 'wrong shape' => '{"message": "hi"}', 'number reply' => '{"reply": 5}']);

it('maps an API error status to a failed generation without retrying', function () {
    [$provider, $sent] = anthropicProvider([new Response(500, [], '{"type":"error","error":{"type":"api_error","message":"boom"}}')]);

    expect(fn () => $provider->generate(anthropicRequest()))->toThrow(ProviderFailedException::class)
        ->and($sent)->toHaveCount(1);
});

it('maps a transport timeout to a timeout', function () {
    [$provider] = anthropicProvider([new ConnectException('cURL error 28: Operation timed out after 5000 milliseconds', new Request('POST', 'https://api.anthropic.com/v1/messages'))]);

    expect(fn () => $provider->generate(anthropicRequest()))->toThrow(ProviderTimeoutException::class);
});

it('maps a refused connection to a failure, not a timeout', function () {
    [$provider] = anthropicProvider([new ConnectException('cURL error 7: Failed to connect', new Request('POST', 'https://api.anthropic.com/v1/messages'))]);

    expect(fn () => $provider->generate(anthropicRequest()))->toThrow(ProviderFailedException::class);
});

it('refuses to start the live provider without a key', function () {
    config(['ai.provider' => 'anthropic', 'ai.anthropic_api_key' => '']);

    expect(fn () => app(ReplyProvider::class))->toThrow(InvalidArgumentException::class, 'ANTHROPIC_API_KEY');
});

it('builds the live provider from config when a key is set', function () {
    config(['ai.provider' => 'anthropic', 'ai.anthropic_api_key' => 'test-key-not-real']);

    expect(app(ReplyProvider::class))->toBeInstanceOf(AnthropicProvider::class);
});
