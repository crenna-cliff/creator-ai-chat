<?php

declare(strict_types=1);

namespace App\AI;

use GuzzleHttp\ClientInterface;

final class OpenAIProvider implements ReplyProvider
{
    private const MAX_OUTPUT_TOKENS = 4096;

    private readonly OpenAIResponses $responses;

    public function __construct(
        ClientInterface $http,
        private readonly PromptBuilder $prompts,
        string $apiKey,
        private readonly string $model,
    ) {
        $this->responses = new OpenAIResponses($http, $apiKey);
    }

    public function generate(ReplyRequest $request): ReplyResult
    {
        $prompt = $this->prompts->build($request);

        $json = $this->responses->json(
            $this->model,
            $prompt->system,
            $prompt->user,
            'creatorchat_reply',
            ReplySchema::for(array_column($request->eligibleCards, 'id'), array_column($request->eligibleOffers, 'id'), $request->markets),
            self::MAX_OUTPUT_TOKENS,
        );

        return ReplyParser::parse($json);
    }

    public function model(): string
    {
        return $this->model;
    }
}
