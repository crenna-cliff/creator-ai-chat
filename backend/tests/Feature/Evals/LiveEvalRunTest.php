<?php

declare(strict_types=1);

use App\AI\Judge;
use App\AI\JudgeInput;
use App\AI\JudgeScores;
use App\AI\ReplyRequest;
use App\AI\ReplyResult;
use Illuminate\Support\Facades\File;

it('prints the estimate first and does not call a live model when the run is not confirmed', function () {
    config(['ai.openai_api_key' => 'test-key-not-real']);

    evalCommand(['--provider' => 'openai', '--only' => 'public-profile'])
        ->expectsOutputToContain('Estimated cases: 1 to run on `openai`')
        ->expectsOutputToContain('Model calls: about 1 generations and 1 judge scorings')
        ->expectsConfirmation('This calls a live model and costs money. Continue?', 'no')
        ->expectsOutputToContain('Nothing was called')
        ->assertFailed();
});

it('refuses a live run with no key before anything is called', function () {
    config(['ai.openai_api_key' => '']);

    evalCommand(['--provider' => 'openai', '--yes' => true])
        ->expectsOutputToContain('OPENAI_API_KEY is required')
        ->assertFailed();
});

it('records the provider mode, model and the judge scores of a live run', function () {
    config(['ai.openai_api_key' => 'test-key-not-real']);
    fakeProvider(fn (ReplyRequest $request): ReplyResult => new ReplyResult(
        'Her Twitch is nova-demos :3',
        ['type' => 'share_card', 'card_id' => 'twitch_channel', 'market' => null],
    ));
    app()->bind(Judge::class, fn () => new class implements Judge
    {
        public function score(JudgeInput $input): JudgeScores
        {
            return new JudgeScores(
                array_map(static fn (): array => ['score' => 4, 'reason' => 'Direct and in voice.'], array_flip($input->criteria)),
                'gpt-6.2-astra',
            );
        }

        public function model(): string
        {
            return 'gpt-6.2-astra';
        }
    });
    $directory = sys_get_temp_dir().'/chatter-eval-live-'.bin2hex(random_bytes(4));

    evalCommand(['--provider' => 'openai', '--only' => 'public-profile', '--yes' => true, '--report-dir' => $directory])
        ->assertSuccessful();

    $report = (string) file_get_contents($directory.'/'.now()->toDateString().'-openai.md');

    expect($report)->toContain('| Provider mode | `openai` |')
        ->and($report)->toContain('| Judge model | `gpt-6.2-astra` |')
        ->and($report)->toContain('| Persona version | `nova.v1` |')
        ->and($report)->toContain('- addresses_fan: 4. Direct and in voice.')
        ->and($report)->toContain('- grounded: 4.')
        ->and($report)->toContain('- style: 4.')
        ->and($report)->toContain('Judge (`gpt-6.2-astra`)');

    File::deleteDirectory($directory);
});

it('resolves the judge model of the selected provider, with the override winning', function () {
    config(['ai.provider' => 'openai', 'ai.openai_api_key' => 'test-key-not-real', 'ai.judge_model' => null]);

    expect(app(Judge::class)->model())->toBe('gpt-6.2-astra');

    config(['ai.judge_model' => 'judge-override']);

    expect(app(Judge::class)->model())->toBe('judge-override');

    config(['ai.provider' => 'anthropic', 'ai.anthropic_api_key' => 'test-key-not-real', 'ai.judge_model' => null]);

    expect(app(Judge::class)->model())->toBe('claude-opus-5-5');
});
