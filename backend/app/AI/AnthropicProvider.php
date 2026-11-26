<?php

declare(strict_types=1);

namespace App\AI;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Throwable;

final class AnthropicProvider implements ReplyProvider
{
    private const MAX_TOKENS = 1024;

    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        private readonly Client $client,
        private readonly PromptBuilder $prompts,
        private readonly string $model,
    ) {}

    public function generate(ReplyRequest $request): ReplyResult
    {
        $prompt = $this->prompts->build($request);

        try {
            $message = $this->client->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => $prompt->user]],
                model: $this->model,
                fallbacks: 'default',
                outputConfig: [
                    'effort' => 'low',
                    'format' => ['type' => 'json_schema', 'schema' => ReplySchema::for(array_column($request->eligibleCards, 'id'), array_column($request->eligibleOffers, 'id'), $request->markets)],
                ],
                system: $prompt->system,
                betas: [self::FALLBACK_BETA],
                requestOptions: ['maxRetries' => 0],
            );
        } catch (APITimeoutException $e) {
            throw new ProviderTimeoutException('Anthropic request timed out.', previous: $e);
        } catch (APIConnectionException $e) {
            throw $this->isTimeout($e)
                ? new ProviderTimeoutException('Anthropic request timed out.', previous: $e)
                : new ProviderFailedException('Anthropic connection failed.', previous: $e);
        } catch (AnthropicException $e) {
            throw new ProviderFailedException('Anthropic request failed.', previous: $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new ProviderFailedException('The model refused to answer.');
        }

        if ($message->stopReason !== 'end_turn') {
            throw new ProviderFailedException("Unexpected stop reason: {$message->stopReason}");
        }

        return $this->parse($message->content);
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * The last text block is the answer of the model that finished the turn, after any server-side fallback.
     *
     * @param  list<object>  $content
     */
    private function parse(array $content): ReplyResult
    {
        $json = null;

        foreach ($content as $block) {
            if ($block instanceof BetaTextBlock) {
                $json = $block->text;
            }
        }

        return ReplyParser::parse($json);
    }

    private function isTimeout(Throwable $e): bool
    {
        for ($previous = $e->getPrevious(); $previous !== null; $previous = $previous->getPrevious()) {
            if (preg_match('/timed? ?out|error 28/i', $previous->getMessage()) === 1) {
                return true;
            }
        }

        return false;
    }
}
