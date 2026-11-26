<?php

declare(strict_types=1);

namespace App\AI;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APITimeoutException;

final class AnthropicJudge implements Judge
{
    private const MAX_TOKENS = 1024;

    public function __construct(
        private readonly Client $client,
        private readonly Persona $persona,
        private readonly string $model,
    ) {}

    public function score(JudgeInput $input): JudgeScores
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => JudgeRubric::user($input)]],
                model: $this->model,
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => JudgeRubric::schema()]],
                system: JudgeRubric::system(['facts' => $this->persona->facts, 'style' => $this->persona->style, 'boundaries' => $this->persona->boundaries]),
                requestOptions: ['maxRetries' => 0],
            );
        } catch (APITimeoutException $e) {
            throw new ProviderTimeoutException('Anthropic judge timed out.', previous: $e);
        } catch (APIConnectionException|AnthropicException $e) {
            throw new ProviderFailedException('Anthropic judge request failed.', previous: $e);
        }

        if ($message->stopReason !== 'end_turn') {
            throw new ProviderFailedException("Unexpected stop reason: {$message->stopReason}");
        }

        $json = null;

        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $json = $block->text;
            }
        }

        return JudgeRubric::parse($json, $input->criteria, $this->model);
    }

    public function model(): string
    {
        return $this->model;
    }
}
