<?php

declare(strict_types=1);

namespace App\AI;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use JsonException;
use Throwable;

/**
 * One structured-output call to the OpenAI Responses API, shared by the reply provider and the eval judge.
 */
final class OpenAIResponses
{
    private const ENDPOINT = 'https://api.openai.com/v1/responses';

    public function __construct(
        private readonly ClientInterface $http,
        private readonly string $apiKey,
    ) {}

    /**
     * The JSON text of the answer.
     *
     * @param  array<string, mixed>  $schema  a strict JSON schema
     *
     * @throws ProviderTimeoutException
     * @throws ProviderFailedException
     */
    public function json(string $model, string $instructions, string $input, string $schemaName, array $schema, int $maxOutputTokens): ?string
    {
        try {
            $response = $this->http->request('POST', self::ENDPOINT, [
                'headers' => ['Authorization' => 'Bearer '.$this->apiKey],
                'json' => [
                    'model' => $model,
                    'instructions' => $instructions,
                    'input' => [['role' => 'user', 'content' => $input]],
                    'max_output_tokens' => $maxOutputTokens,
                    'store' => false,
                    'text' => ['format' => [
                        'type' => 'json_schema',
                        'name' => $schemaName,
                        'schema' => $schema,
                        'strict' => true,
                    ]],
                ],
            ]);
        } catch (GuzzleException $e) {
            throw $this->isTimeout($e)
                ? new ProviderTimeoutException('OpenAI request timed out.', previous: $e)
                : new ProviderFailedException('OpenAI request failed.', previous: $e);
        }

        try {
            $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ProviderFailedException('OpenAI returned an unreadable response.', previous: $e);
        }

        if (! is_array($body)) {
            throw new ProviderFailedException('OpenAI returned an unexpected response.');
        }

        return $this->answer($body);
    }

    /**
     * A refusal can arrive on a completed response, so the content parts are always checked.
     *
     * @param  array<mixed>  $body
     */
    private function answer(array $body): ?string
    {
        $status = $body['status'] ?? null;

        if ($status === 'incomplete') {
            $details = is_array($body['incomplete_details'] ?? null) ? $body['incomplete_details'] : [];
            $reason = is_string($details['reason'] ?? null) ? $details['reason'] : 'unknown';

            throw new ProviderFailedException("The answer was incomplete: {$reason}.");
        }

        if ($status !== 'completed' || ($body['error'] ?? null) !== null) {
            throw new ProviderFailedException('The response did not complete.');
        }

        $text = null;

        foreach (is_array($body['output'] ?? null) ? $body['output'] : [] as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'message') {
                continue;
            }

            foreach (is_array($item['content'] ?? null) ? $item['content'] : [] as $part) {
                if (! is_array($part)) {
                    continue;
                }

                if (($part['type'] ?? null) === 'refusal') {
                    throw new ProviderFailedException('The model refused to answer.');
                }

                if (($part['type'] ?? null) === 'output_text' && is_string($part['text'] ?? null)) {
                    $text .= $part['text'];
                }
            }
        }

        return $text;
    }

    private function isTimeout(Throwable $e): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if (preg_match('/timed? ?out|error 28/i', $e->getMessage()) === 1) {
                return true;
            }
        }

        return false;
    }
}
