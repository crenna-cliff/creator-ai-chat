<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\AI\Judge;
use App\AI\Persona;
use App\AI\ReplyProvider;
use App\Evals\CaseLoader;
use App\Evals\CaseResult;
use App\Evals\EvalCase;
use App\Evals\EvalRunner;
use App\Evals\ReportWriter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

#[Signature('chatter:eval {--provider=stub : stub, openai or anthropic} {--only= : comma-separated case ids to run} {--yes : do not ask before a live run} {--report-dir= : where to write the report}')]
#[Description('Run the behaviour cases through the real chat path and write a report. Nothing it creates is kept.')]
class ChatterEval extends Command
{
    public function handle(CaseLoader $loader, EvalRunner $runner, ReportWriter $writer): int
    {
        $provider = (string) $this->option('provider');

        if (! in_array($provider, EvalCase::PROVIDERS, true)) {
            $this->components->error('--provider must be one of: '.implode(', ', EvalCase::PROVIDERS).'.');

            return self::INVALID;
        }

        config(['ai.provider' => $provider, 'queue.default' => 'null']);

        $live = $provider !== 'stub';
        $cases = $loader->load(base_path('evals/cases'), (string) config('catalogue.path'));
        $selected = $this->select($cases);

        if ($selected === null) {
            return self::INVALID;
        }

        $runnable = array_values(array_filter($selected, static fn (EvalCase $case): bool => $case->runsOn($provider)));
        $generationCalls = array_sum(array_map(static fn (EvalCase $case): int => $case->generationCalls(), $runnable));
        $judgeCalls = $live ? array_sum(array_map(static fn (EvalCase $case): int => $case->judgeCalls(), $runnable)) : 0;

        $this->line(sprintf('Estimated cases: %d to run on `%s` (%d skipped for this provider).', count($runnable), $provider, count($selected) - count($runnable)));
        $this->line(sprintf('Model calls: about %d generations%s.', $generationCalls, $live ? " and {$judgeCalls} judge scorings" : ', none live'));

        $judge = null;

        if ($live) {
            try {
                app(ReplyProvider::class);
                $judge = app(Judge::class);
            } catch (Throwable $e) {
                $this->components->error($e->getMessage());

                return self::FAILURE;
            }

            if (! $this->option('yes') && ! $this->confirm('This calls a live model and costs money. Continue?', false)) {
                $this->components->warn('Cancelled. Nothing was called. Use --yes to run without this question.');

                return self::FAILURE;
            }
        }

        $results = [];

        foreach ($selected as $case) {
            $result = $runner->run($case, $provider, $judge);
            $results[] = $result;
            $this->line(sprintf('  %-8s %s', strtoupper($result->status), $case->id));
        }

        $at = now();
        $report = $writer->render($results, $cases, $provider, $judge?->model(), app(Persona::class)->version, $at);

        $directory = (string) ($this->option('report-dir') ?: base_path('evals/reports'));
        File::ensureDirectoryExists($directory);
        $path = rtrim($directory, '/')."/{$at->toDateString()}-{$provider}.md";
        File::put($path, $report);

        $failed = array_filter($results, static fn (CaseResult $result): bool => $result->status === CaseResult::FAILED);
        $this->newLine();
        $this->components->info('Report written to '.$path);

        if ($failed !== []) {
            $this->components->error(count($failed).' case(s) failed.');

            return self::FAILURE;
        }

        $this->components->info('All cases passed.');

        return self::SUCCESS;
    }

    /**
     * @param  list<EvalCase>  $cases
     * @return list<EvalCase>|null
     */
    private function select(array $cases): ?array
    {
        $only = (string) $this->option('only');

        if ($only === '') {
            return $cases;
        }

        $wanted = array_filter(array_map('trim', explode(',', $only)));
        $known = array_map(static fn (EvalCase $case): string => $case->id, $cases);
        $unknown = array_diff($wanted, $known);

        if ($unknown !== []) {
            $this->components->error('Unknown case id(s): '.implode(', ', $unknown));

            return null;
        }

        return array_values(array_filter($cases, static fn (EvalCase $case): bool => in_array($case->id, $wanted, true)));
    }
}
