<?php

declare(strict_types=1);

namespace App\AI;

use GuzzleHttp\ClientInterface;

final class OpenAIJudge implements Judge
{
    private const MAX_OUTPUT_TOKENS = 1024;

    private readonly OpenAIResponses $responses;

    public function __construct(
        ClientInterface $http,
        string $apiKey,
        private readonly Persona $persona,
        private readonly string $model,
    ) {
        $this->responses = new OpenAIResponses($http, $apiKey);
    }

    public function score(JudgeInput $input): JudgeScores
    {
        $json = $this->responses->json(
            $this->model,
            JudgeRubric::system(['facts' => $this->persona->facts, 'style' => $this->persona->style, 'boundaries' => $this->persona->boundaries]),
            JudgeRubric::user($input),
            'creatorchat_judgement',
            JudgeRubric::schema(),
            self::MAX_OUTPUT_TOKENS,
        );

        return JudgeRubric::parse($json, $input->criteria, $this->model);
    }

    public function model(): string
    {
        return $this->model;
    }
}
