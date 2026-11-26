<?php

declare(strict_types=1);

use App\AI\ReplyProvider;
use App\AI\ReplyRequest;
use App\AI\ReplyResult;
use App\Enums\PauseSource;
use App\Enums\ReplyMode;
use App\Jobs\GenerateReply;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

const CATALOGUE_FILE = __DIR__.'/../database/data/Nova_public_content_catalog.json';

pest()->extend(TestCase::class)->in('Feature');
pest()->use(RefreshDatabase::class)->in('Feature/Chat', 'Feature/Evals', 'Feature/Handoff', 'Feature/Http', 'Feature/Metrics', 'Feature/Offer', 'Feature/Routing');

/**
 * @return array{creator: User, team: User, fan: User, other: User, conversation: Conversation}
 */
function chatWorld(): array
{
    $creator = User::factory()->creator()->create(['name' => 'Nova']);
    $team = User::factory()->team()->create(['name' => 'Sam']);
    $fan = User::factory()->create(['name' => 'Fan A']);
    $other = User::factory()->create(['name' => 'Fan B']);

    $conversation = Conversation::query()->create(['fan_id' => $fan->id, 'creator_id' => $creator->id]);
    Conversation::query()->create(['fan_id' => $other->id, 'creator_id' => $creator->id]);

    return compact('creator', 'team', 'fan', 'other', 'conversation');
}

/**
 * @return array<string, string>
 */
function sendPayload(string $body, ?string $requestId = null): array
{
    return ['body' => $body, 'client_request_id' => $requestId ?? (string) Str::uuid()];
}

/**
 * Runs every GenerateReply job captured by Queue::fake(), including ones queued while draining.
 */
function drainGenerations(): void
{
    $done = [];

    do {
        $pending = Queue::pushed(GenerateReply::class)->filter(fn (GenerateReply $job) => ! in_array($job->generationId, $done, true));

        foreach ($pending as $job) {
            $done[] = $job->generationId;
            app()->call($job->handle(...));
        }
    } while ($pending->isNotEmpty());
}

/**
 * Replaces the provider with one that answers through $generate and records every request it receives.
 *
 * @param  Closure(ReplyRequest): ReplyResult  $generate
 * @return ArrayObject<int, ReplyRequest>
 */
function fakeProvider(Closure $generate): ArrayObject
{
    /** @var ArrayObject<int, ReplyRequest> $seen */
    $seen = new ArrayObject;

    app()->bind(ReplyProvider::class, fn () => new class($generate, $seen) implements ReplyProvider
    {
        /**
         * @param  Closure(ReplyRequest): ReplyResult  $generate
         * @param  ArrayObject<int, ReplyRequest>  $seen
         */
        public function __construct(private readonly Closure $generate, private readonly ArrayObject $seen) {}

        public function generate(ReplyRequest $request): ReplyResult
        {
            $this->seen->append($request);

            return ($this->generate)($request);
        }

        public function model(): string
        {
            return 'stub';
        }
    });

    return $seen;
}

/**
 * Puts the thread in human-only mode as if $human had taken it over.
 */
function takeOver(Conversation $conversation, User $human): void
{
    $conversation->update([
        'reply_mode' => ReplyMode::HumanOnly,
        'active_human_id' => $human->id,
        'pause_source' => PauseSource::Takeover,
    ]);
}

/**
 * Sends a fan message and returns the response.
 *
 * @return TestResponse<Response>
 */
function fanSays(User $fan, Conversation $conversation, string $text): TestResponse
{
    return Pest\Laravel\actingAs($fan)->postJson("/api/threads/{$conversation->id}/messages", sendPayload($text));
}

/**
 * @param  array<string, mixed>  $options
 */
function evalCommand(array $options = []): PendingCommand
{
    $command = Pest\Laravel\artisan('chatter:eval', $options);
    assert($command instanceof PendingCommand);

    return $command;
}
