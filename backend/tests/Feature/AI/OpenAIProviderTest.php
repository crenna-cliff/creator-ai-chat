<?php

declare(strict_types=1);

use App\AI\OpenAIProvider;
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
 * @return array{0: OpenAIProvider, 1: ArrayObject<int, RequestInterface>}
 */
function openaiProvider(array $responses): array
{
    $sent = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::mapRequest(function ($request) use ($sent) {
        $sent->append($request);

        return $request;
    }));

    return [
        new OpenAIProvider(new HttpClient(['handler' => $stack]), new PromptBuilder(Persona::current()), 'test-key-not-real', 'gpt-6.2-sol'),
        $sent,
    ];
}

/**
 * @param  list<array<string, mixed>>  $output
 * @param  array<string, mixed>  $overrides
 */
function openaiBody(array $output, array $overrides = []): Response
{
    return new Response(200, ['content-type' => 'application/json'], json_encode(array_merge([
        'id' => 'resp_test',
        'object' => 'response',
        'status' => 'completed',
        'error' => null,
        'incomplete_details' => null,
        'model' => 'gpt-6.2-sol',
        'output' => $output,
    ], $overrides), JSON_THROW_ON_ERROR));
}

/**
 * @param  list<array<string, mixed>>  $parts
 * @return list<array<string, mixed>>
 */
function openaiMessage(array $parts): array
{
    return [['id' => 'rs_test', 'type' => 'reasoning', 'summary' => []], ['id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'status' => 'completed', 'content' => $parts]];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return list<array<string, mixed>>
 */
function openaiAnswer(array $overrides = []): array
{
    return openaiMessage([['type' => 'output_text', 'text' => json_encode(array_merge([
        'reply' => "here's a little Halloween highlight :3",
        'action' => ['type' => 'share_card', 'card_id' => 'halloween_party'],
        'handoff' => null,
        'refs' => [3],
    ], $overrides), JSON_THROW_ON_ERROR), 'annotations' => []]]);
}

function openaiRequest(): ReplyRequest
{
    return new ReplyRequest(1, 3, 'I missed the Halloween stream. Got a highlight?', 1, [
        ['id' => 3, 'author_type' => AuthorType::Fan, 'body' => 'I missed the Halloween stream. Got a highlight?'],
    ], 5000, [
        ['id' => 'halloween_party', 'type' => 'public_video', 'title' => 'my halloween party', 'description' => 'A highlight.', 'tags' => ['halloween']],
    ]);
}

it('parses the structured reply into a proposal', function () {
    [$provider] = openaiProvider([openaiBody(openaiAnswer())]);

    $result = $provider->generate(openaiRequest());

    expect($result->text)->toBe("here's a little Halloween highlight :3")
        ->and($result->action)->toBe(['type' => 'share_card', 'card_id' => 'halloween_party'])
        ->and($result->handoff)->toBeNull()
        ->and($result->refs)->toBe([3])
        ->and($provider)->toBeInstanceOf(OpenAIProvider::class);
});

it('calls the Responses API with the model, instructions, a strict JSON schema and no sampling params', function () {
    [$provider, $sent] = openaiProvider([openaiBody(openaiAnswer())]);

    $provider->generate(openaiRequest());

    /** @var Request $request */
    $request = $sent[0];
    $body = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
    $format = $body['text']['format'];

    expect($request->getMethod())->toBe('POST')
        ->and((string) $request->getUri())->toBe('https://api.openai.com/v1/responses')
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer test-key-not-real')
        ->and($body['model'])->toBe('gpt-6.2-sol')
        ->and($body['instructions'])->toContain('nova.v1')
        ->and($body['input'])->toHaveCount(1)
        ->and($body['input'][0]['role'])->toBe('user')
        ->and($body['store'])->toBeFalse()
        ->and($format['type'])->toBe('json_schema')
        ->and($format['strict'])->toBeTrue()
        ->and($format['name'])->toBe('creatorchat_reply')
        ->and($format['schema']['additionalProperties'])->toBeFalse()
        ->and($format['schema']['required'])->toBe(['reply', 'action', 'handoff', 'offer', 'refs'])
        ->and($format['schema']['properties']['action']['anyOf'][1]['properties']['card_id']['enum'])->toBe(['halloween_party'])
        ->and($body)->not->toHaveKeys(['temperature', 'top_p', 'tools']);
});

it('keeps every schema object strict-compatible', function () {
    [$provider, $sent] = openaiProvider([openaiBody(openaiAnswer())]);
    $provider->generate(openaiRequest());

    /** @var Request $request */
    $request = $sent[0];
    $schema = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR)['text']['format']['schema'];

    $check = function (array $node) use (&$check): void {
        if (($node['type'] ?? null) === 'object') {
            expect($node['additionalProperties'])->toBeFalse()
                ->and($node['required'])->toBe(array_keys($node['properties']));
        }

        foreach ($node as $child) {
            if (is_array($child)) {
                $check($child);
            }
        }
    };
    $check($schema);
});

it('treats a refusal on a completed response as a failed generation', function () {
    [$provider] = openaiProvider([openaiBody(openaiMessage([['type' => 'refusal', 'refusal' => "I can't help with that."]]))]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(ProviderFailedException::class, 'refused');
});

it('treats an incomplete response as a failed generation, naming the reason', function (string $reason) {
    [$provider] = openaiProvider([openaiBody(
        openaiMessage([['type' => 'output_text', 'text' => '{"reply": "cut o']]),
        ['status' => 'incomplete', 'incomplete_details' => ['reason' => $reason]],
    )]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(ProviderFailedException::class, $reason);
})->with(['max_output_tokens', 'content_filter']);

it('treats a response that did not complete as a failed generation', function () {
    [$provider] = openaiProvider([openaiBody([], ['status' => 'failed', 'error' => ['code' => 'server_error', 'message' => 'boom']])]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(ProviderFailedException::class);
});

it('treats an answer that is not the promised JSON as a failed generation', function (string $text) {
    [$provider] = openaiProvider([openaiBody(openaiMessage([['type' => 'output_text', 'text' => $text]]))]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(ProviderFailedException::class);
})->with(['prose' => 'Sure, here you go!', 'wrong shape' => '{"message": "hi"}', 'number reply' => '{"reply": 5}']);

it('treats a response with no text at all as a failed generation', function () {
    [$provider] = openaiProvider([openaiBody([['id' => 'rs_test', 'type' => 'reasoning', 'summary' => []]])]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(ProviderFailedException::class);
});

it('treats a body that is not JSON as a failed generation', function () {
    [$provider] = openaiProvider([new Response(200, [], '<html>gateway</html>')]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(ProviderFailedException::class);
});

it('maps an API error status to a failed generation without retrying or leaking the key', function (int $status) {
    [$provider, $sent] = openaiProvider([new Response($status, [], '{"error":{"message":"boom","type":"server_error"}}')]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(
        fn (ProviderFailedException $e) => expect($e->getMessage())->not->toContain('test-key-not-real'),
    )->and($sent)->toHaveCount(1);
})->with([401, 429, 500]);

it('maps a transport timeout to a timeout', function () {
    [$provider] = openaiProvider([new ConnectException('cURL error 28: Operation timed out after 5000 milliseconds', new Request('POST', 'https://api.openai.com/v1/responses'))]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(ProviderTimeoutException::class);
});

it('maps a refused connection to a failure, not a timeout', function () {
    [$provider] = openaiProvider([new ConnectException('cURL error 7: Failed to connect', new Request('POST', 'https://api.openai.com/v1/responses'))]);

    expect(fn () => $provider->generate(openaiRequest()))->toThrow(ProviderFailedException::class);
});

it('refuses to start the live provider without a key', function () {
    config(['ai.provider' => 'openai', 'ai.openai_api_key' => '']);

    expect(fn () => app(ReplyProvider::class))->toThrow(InvalidArgumentException::class, 'OPENAI_API_KEY');
});

it('builds the live provider from config with the default chat model of its provider', function () {
    config(['ai.provider' => 'openai', 'ai.openai_api_key' => 'test-key-not-real', 'ai.model' => null]);

    expect(app(ReplyProvider::class))->toBeInstanceOf(OpenAIProvider::class)
        ->and(config('ai.models.openai.chat'))->toBe('gpt-6.2-sol')
        ->and(config('ai.models.openai.judge'))->toBe('gpt-6.2-astra');
});

it('sends the model of the selected provider, or the AI_MODEL override', function (?string $override, string $expected) {
    config(['ai.provider' => 'openai', 'ai.openai_api_key' => 'test-key-not-real', 'ai.model' => $override]);

    $stack = HandlerStack::create(new MockHandler([openaiBody(openaiAnswer())]));
    $stack->push(Middleware::mapRequest(function ($request) use (&$sentModel) {
        $sentModel = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR)['model'];

        return $request;
    }));
    app()->bind(HttpClient::class, fn () => new HttpClient(['handler' => $stack]));

    app(ReplyProvider::class)->generate(openaiRequest());

    expect($sentModel)->toBe($expected);
})->with([
    'provider default' => [null, 'gpt-6.2-sol'],
    'empty override' => ['', 'gpt-6.2-sol'],
    'override' => ['gpt-6.2-custom', 'gpt-6.2-custom'],
]);
