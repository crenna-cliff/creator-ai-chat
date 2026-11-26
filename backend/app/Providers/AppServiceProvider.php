<?php

declare(strict_types=1);

namespace App\Providers;

use Anthropic\Client;
use Anthropic\RequestOptions;
use App\AI\AnthropicJudge;
use App\AI\AnthropicProvider;
use App\AI\Judge;
use App\AI\OpenAIJudge;
use App\AI\OpenAIProvider;
use App\AI\Persona;
use App\AI\PromptBuilder;
use App\AI\ReplyProvider;
use App\AI\StubProvider;
use App\Domain\Metrics\MetricsQuery;
use App\Domain\Routing\Catalogue;
use App\Policies\MetricsPolicy;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Catalogue::class, fn (): Catalogue => Catalogue::fromFile((string) config('catalogue.path')));
        $this->app->bind(Persona::class, fn (): Persona => Persona::current());

        $this->app->bind(ReplyProvider::class, fn ($app): ReplyProvider => match (config('ai.provider')) {
            'stub' => new StubProvider,
            'anthropic' => new AnthropicProvider(
                $this->anthropicClient(),
                $app->make(PromptBuilder::class),
                $this->chatModel('anthropic'),
            ),
            'openai' => new OpenAIProvider(
                $this->httpClient(),
                $app->make(PromptBuilder::class),
                $this->openaiKey(),
                $this->chatModel('openai'),
            ),
            default => throw new InvalidArgumentException('Unsupported AI provider: '.(string) config('ai.provider')),
        });

        $this->app->bind(Judge::class, fn ($app): Judge => match (config('ai.provider')) {
            'anthropic' => new AnthropicJudge($this->anthropicClient(), $app->make(Persona::class), $this->judgeModel('anthropic')),
            'openai' => new OpenAIJudge($this->httpClient(), $this->openaiKey(), $app->make(Persona::class), $this->judgeModel('openai')),
            default => throw new InvalidArgumentException('The eval judge needs AI_PROVIDER=openai or anthropic.'),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(MetricsQuery::class, MetricsPolicy::class);
    }

    private function chatModel(string $provider): string
    {
        $override = config('ai.model');

        return is_string($override) && $override !== '' ? $override : (string) config("ai.models.{$provider}.chat");
    }

    private function judgeModel(string $provider): string
    {
        $override = config('ai.judge_model');

        return is_string($override) && $override !== '' ? $override : (string) config("ai.models.{$provider}.judge");
    }

    private function openaiKey(): string
    {
        $key = config('ai.openai_api_key');

        if (! is_string($key) || $key === '') {
            throw new InvalidArgumentException('OPENAI_API_KEY is required when AI_PROVIDER=openai.');
        }

        return $key;
    }

    private function httpClient(): HttpClient
    {
        $seconds = max(1, (int) config('ai.timeout_ms')) / 1000;

        return $this->app->make(HttpClient::class, [
            'config' => ['timeout' => $seconds, 'connect_timeout' => min(5.0, $seconds)],
        ]);
    }

    private function anthropicClient(): Client
    {
        $key = config('ai.anthropic_api_key');

        if (! is_string($key) || $key === '') {
            throw new InvalidArgumentException('ANTHROPIC_API_KEY is required when AI_PROVIDER=anthropic.');
        }

        return new Client(
            apiKey: $key,
            requestOptions: RequestOptions::with(transporter: $this->httpClient()),
        );
    }
}
