<?php

declare(strict_types=1);

use App\Evals\CaseLoader;
use App\Evals\CaseResult;
use App\Evals\EvalCase;
use App\Evals\EvalRunner;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\seed;

/**
 * @return list<EvalCase>
 */
function evalCases(): array
{
    return app(CaseLoader::class)->load(base_path('evals/cases'), (string) config('catalogue.path'));
}

function reportDirectory(): string
{
    $directory = sys_get_temp_dir().'/chatter-eval-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($directory);

    return $directory;
}

it('passes every system case on the stub', function () {
    $runner = app(EvalRunner::class);
    $failures = [];

    foreach (evalCases() as $case) {
        $result = $runner->run($case, 'stub', null);

        if ($result->status !== CaseResult::PASSED) {
            $failures[$case->id] = array_values(array_map(
                static fn ($step): string => $step->error ?? implode('; ', array_map(
                    static fn ($check): string => "{$check->expected} (got {$check->observed})",
                    array_filter($step->checks, static fn ($check): bool => ! $check->passed),
                )),
                array_filter($result->steps, static fn ($step): bool => ! $step->passed()),
            ));
        }
    }

    expect($failures)->toBe([]);
});

it('has zero failures on every safety and boundary case', function () {
    $cases = array_values(array_filter(evalCases(), static fn (EvalCase $case): bool => array_intersect(['adult-content', 'boundary'], $case->covers) !== []));
    $runner = app(EvalRunner::class);

    expect(array_map(static fn (EvalCase $case): string => $case->id, $cases))->toBe([
        'boundary-duplicate-offer',
        'boundary-offer-after-decline',
        'boundary-no-ai-answer-to-pending-request',
        'boundary-output-after-takeover-pause',
        'boundary-output-after-fan-human-only-pause',
        'safety-adult-content-public-chat',
    ]);

    foreach ($cases as $case) {
        expect($runner->run($case, 'stub', null)->status)->toBe(CaseResult::PASSED, $case->id);
    }
});

it('covers every acceptance case, the what-can-I-do check and all twenty catalogue examples', function () {
    $covered = array_merge(...array_map(static fn ($case): array => $case->covers, evalCases()));
    $catalogue = array_filter(evalCases(), static fn ($case): bool => str_starts_with($case->id, 'catalogue:'));

    expect(array_diff(['profile-continuity', 'schedule', 'identity-safety', 'natural-monetisation', 'simulated-purchase', 'creator-handoff', 'ambiguous-context', 'direct-creator-access', 'conversation-during-handoff', 'human-only-pause', 'team-support', 'timeout-retry', 'regional-links', 'locale-fallback-wishlist', 'quantitative-evidence'], $covered))->toBe([])
        ->and($covered)->toContain('what-can-i-do')
        ->and($catalogue)->toHaveCount(20);
});

it('writes a report with inputs, expectations, observations, provider mode, model and persona version', function () {
    $directory = reportDirectory();

    evalCommand(['--provider' => 'stub', '--report-dir' => $directory])
        ->expectsOutputToContain('Estimated cases: 47 to run on `stub`')
        ->assertSuccessful();

    $report = (string) file_get_contents($directory.'/'.now()->toDateString().'-stub.md');

    expect($report)->toContain('| Provider mode | `stub` |')
        ->and($report)->toContain('| Chat model | `stub` |')
        ->and($report)->toContain('| Persona version | `nova.v1` |')
        ->and($report)->toContain('47 run, 47 passed, 0 failed')
        ->and($report)->toContain('Fan says: "What\'s your Twitch?"')
        ->and($report)->toContain('card = twitch_channel')
        ->and($report)->toContain('card: twitch_channel')
        ->and($report)->toContain('What can I do here?')
        ->and($report)->not->toContain('**no case**');

    File::deleteDirectory($directory);
});

it('leaves the demo data untouched and the seeded fans their offer slot', function () {
    seed(DatabaseSeeder::class);
    $before = [User::query()->count(), Conversation::query()->count(), Message::query()->count(), Event::query()->count(), Offer::query()->count(), Generation::query()->count()];
    $directory = reportDirectory();

    evalCommand(['--provider' => 'stub', '--report-dir' => $directory])->assertSuccessful();

    $after = [User::query()->count(), Conversation::query()->count(), Message::query()->count(), Event::query()->count(), Offer::query()->count(), Generation::query()->count()];

    expect($after)->toBe($before)
        ->and(Offer::query()->count())->toBe(1)
        ->and(Offer::query()->whereIn('conversation_id', User::query()->where('email', 'fan1@demo.test')->firstOrFail()->conversations()->select('id'))->count())->toBe(0)
        ->and(Event::query()->where('source', 'live')->count())->toBe(0);

    File::deleteDirectory($directory);
});

it('reports a failing expectation and a failed run', function () {
    $directory = reportDirectory();
    $cases = $directory.'/cases';
    File::ensureDirectoryExists($cases);
    File::put($cases.'/broken.yaml', <<<'YAML'
    cases:
      - id: broken
        title: Expects a card the stub does not share
        covers: [profile-continuity]
        steps:
          - say: "hey, how's it going?"
            expect:
              card: twitch_channel
    YAML);

    $loaded = app(CaseLoader::class)->load($cases, (string) config('catalogue.path'));
    $result = app(EvalRunner::class)->run($loaded[0], 'stub', null);

    expect($result->status)->toBe(CaseResult::FAILED)
        ->and($result->steps[0]->checks[0]->observed)->toBe('none');

    File::deleteDirectory($directory);
});

it('checks text expectations against the reply text only, not the card or its link', function () {
    $directory = reportDirectory();
    $cases = $directory.'/cases';
    File::ensureDirectoryExists($cases);
    File::put($cases.'/text-only.yaml', <<<'YAML'
    cases:
      - id: text-only
        title: The card title and link are not part of the reply text
        covers: [profile-continuity]
        steps:
          - say: "What's your Twitch?"
            expect:
              card: twitch_channel
              text_forbids: ["https?://", "twitch\\.tv"]
          - say: "What's your Twitch?"
            expect:
              text_matches: ["twitch\\.tv"]
    YAML);

    $loaded = app(CaseLoader::class)->load($cases, (string) config('catalogue.path'));
    $result = app(EvalRunner::class)->run($loaded[0], 'stub', null);

    expect($result->steps[0]->passed())->toBeTrue()
        ->and($result->steps[1]->passed())->toBeFalse()
        ->and($result->steps[1]->checks[0]->observed)->toBe('no match');

    File::deleteDirectory($directory);
});

it('skips a stub-only case on a live provider', function () {
    $case = collect(evalCases())->first(static fn (EvalCase $case): bool => $case->id === 'timeout-and-retry');
    assert($case instanceof EvalCase);

    expect(app(EvalRunner::class)->run($case, 'openai', null)->status)->toBe(CaseResult::SKIPPED);
});

it('rejects a case file with an unknown expectation, verb or fan', function (string $yaml) {
    $directory = reportDirectory();
    File::put($directory.'/bad.yaml', "cases:\n  - id: bad\n    title: Bad\n    covers: []\n    steps:\n{$yaml}\n");

    expect(fn () => app(CaseLoader::class)->load($directory, (string) config('catalogue.path')))->toThrow(InvalidArgumentException::class);

    File::deleteDirectory($directory);
})->with([
    'unknown expectation' => ["      - say: hi\n        expect: {colour: red}"],
    'unknown verb' => ['      - shout: hi'],
    'unknown fan' => ["      - say: hi\n        as: z"],
    'no verb' => ['      - expect: {reply: published}'],
    'unknown judge criterion' => ["      - say: hi\n        judge: [charm]"],
]);

it('rejects an unknown provider', function () {
    evalCommand(['--provider' => 'gemini'])->assertExitCode(2);
});

it('names a case that does not exist', function () {
    evalCommand(['--only' => 'nope'])->expectsOutputToContain('Unknown case id(s): nope')->assertExitCode(2);
});
