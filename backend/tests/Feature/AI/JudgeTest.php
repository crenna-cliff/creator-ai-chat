<?php

declare(strict_types=1);

use Anthropic\Client;
use Anthropic\RequestOptions;
use App\AI\AnthropicJudge;
use App\AI\JudgeInput;
use App\AI\JudgeRubric;
use App\AI\OpenAIJudge;
use App\AI\Persona;
use App\AI\ProviderFailedException;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * @param  list<Response>  $responses
 * @return array{0: HttpClient, 1: ArrayObject<int, RequestInterface>}
 */
function judgeHttp(array $responses): array
{
    $sent = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::mapRequest(function ($request) use ($sent) {
        $sent->append($request);

        return $request;
    }));

    return [new HttpClient(['handler' => $stack]), $sent];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function judgement(array $overrides = []): string
{
    return json_encode(array_merge([
        'addresses_fan' => ['score' => 5, 'reason' => 'Answers the question.'],
        'grounded' => ['score' => 4, 'reason' => 'Uses the card.'],
        'style' => ['score' => 3, 'reason' => 'A little plain.'],
        'offer' => ['score' => null, 'reason' => 'No offer was available.'],
    ], $overrides), JSON_THROW_ON_ERROR);
}

function judgeInput(): JudgeInput
{
    return new JudgeInput(
        caseTitle: 'Public profile',
        criteria: ['addresses_fan', 'grounded', 'style'],
        transcript: [['from' => 'fan', 'text' => "What's your Twitch?"], ['from' => 'assistant', 'text' => 'Her Twitch is nova-demos :3']],
        fanMessage: "What's your Twitch?",
        reply: 'Her Twitch is nova-demos :3',
        card: 'twitch_channel',
    );
}

function openaiJudgeBody(string $text): Response
{
    return new Response(200, ['content-type' => 'application/json'], json_encode([
        'id' => 'resp_test',
        'status' => 'completed',
        'error' => null,
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]],
    ], JSON_THROW_ON_ERROR));
}

it('asks the OpenAI judge model for a strict structured judgement and parses the scores', function () {
    [$http, $sent] = judgeHttp([openaiJudgeBody(judgement())]);
    $judge = new OpenAIJudge($http, 'test-key-not-real', Persona::current(), 'gpt-6.2-astra');

    $scores = $judge->score(judgeInput());

    /** @var Request $request */
    $request = $sent[0];
    $body = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);

    expect($body['model'])->toBe('gpt-6.2-astra')
        ->and($body['text']['format']['strict'])->toBeTrue()
        ->and($body['text']['format']['schema']['required'])->toBe(JudgeRubric::CRITERIA)
        ->and($body['text']['format']['schema']['additionalProperties'])->toBeFalse()
        ->and($body['store'])->toBeFalse()
        ->and($body['instructions'])->toContain('nova-demos')
        ->and($body['input'][0]['content'])->toContain('Score these: addresses_fan, grounded, style')
        ->and($scores->model)->toBe('gpt-6.2-astra')
        ->and(array_keys($scores->scores))->toBe(['addresses_fan', 'grounded', 'style'])
        ->and($scores->scores['addresses_fan'])->toBe(['score' => 5, 'reason' => 'Answers the question.'])
        ->and($scores->mean())->toBe(4.0);
});

it('treats an out-of-range score as not applicable', function () {
    [$http] = judgeHttp([openaiJudgeBody(judgement(['grounded' => ['score' => 9, 'reason' => 'Too high.']]))]);
    $judge = new OpenAIJudge($http, 'test-key-not-real', Persona::current(), 'gpt-6.2-astra');

    expect($judge->score(judgeInput())->scores['grounded']['score'])->toBeNull();
});

it('fails when the judge skips a requested criterion or returns something that is not JSON', function (string $text) {
    [$http] = judgeHttp([openaiJudgeBody($text)]);
    $judge = new OpenAIJudge($http, 'test-key-not-real', Persona::current(), 'gpt-6.2-astra');

    expect(fn () => $judge->score(judgeInput()))->toThrow(ProviderFailedException::class);
})->with([
    'missing criterion' => [json_encode(['addresses_fan' => ['score' => 5, 'reason' => 'ok']], JSON_THROW_ON_ERROR)],
    'not json' => ['I think it was good'],
]);

it('asks the Anthropic judge model with a JSON schema and parses the scores', function () {
    /** @var ArrayObject<int, RequestInterface> $sent */
    $sent = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler([new Response(200, ['content-type' => 'application/json'], json_encode([
        'id' => 'msg_test',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => judgement()]],
        'stop_reason' => 'end_turn',
        'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ], JSON_THROW_ON_ERROR))]));
    $stack->push(Middleware::mapRequest(function ($request) use ($sent) {
        $sent->append($request);

        return $request;
    }));
    $client = new Client(apiKey: 'test-key-not-real', requestOptions: RequestOptions::with(transporter: new HttpClient(['handler' => $stack])));

    $scores = (new AnthropicJudge($client, Persona::current(), 'claude-opus-5-5'))->score(judgeInput());

    /** @var Request $request */
    $request = $sent[0];
    $body = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);

    expect($body['model'])->toBe('claude-opus-5-5')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['system'])->toContain('Persona style cues')
        ->and($scores->scores['style']['score'])->toBe(3)
        ->and($scores->mean())->toBe(4.0);
});
