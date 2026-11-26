<?php

declare(strict_types=1);

namespace App\Evals;

use App\AI\JudgeRubric;
use Carbon\CarbonInterface;

/**
 * The inspectable result: for every case the inputs, the expected outcomes, what was observed, the provider mode, the model and
 * persona version, and on a live run the judge's scores.
 */
final class ReportWriter
{
    private const REQUIRED_COVERAGE = ['profile-continuity', 'schedule', 'identity-safety', 'natural-monetisation', 'simulated-purchase', 'creator-handoff', 'ambiguous-context', 'direct-creator-access', 'conversation-during-handoff', 'human-only-pause', 'team-support', 'timeout-retry', 'regional-links', 'locale-fallback-wishlist', 'quantitative-evidence', 'adult-content', 'boundary', 'what-can-i-do', 'catalogue-example'];

    /**
     * @param  list<CaseResult>  $results
     * @param  list<EvalCase>  $cases  every loaded case, run or not
     */
    public function render(array $results, array $cases, string $provider, ?string $judgeModel, string $personaVersion, CarbonInterface $at): string
    {
        $live = $provider !== 'stub';
        $ran = array_values(array_filter($results, static fn (CaseResult $result): bool => $result->status !== CaseResult::SKIPPED));
        $passed = count(array_filter($ran, static fn (CaseResult $result): bool => $result->status === CaseResult::PASSED));
        $models = array_values(array_unique(array_merge(...array_map(static fn (CaseResult $result): array => $result->models, $results) ?: [[]])));
        $versions = array_values(array_unique(array_merge(...array_map(static fn (CaseResult $result): array => $result->personaVersions, $results) ?: [[]])));

        $lines = [
            "# Eval report: {$provider} run, {$at->toDateString()}",
            '',
            '| Field | Value |',
            '| --- | --- |',
            "| Provider mode | `{$provider}` |",
            '| Chat model | '.($models === [] ? 'none called' : '`'.implode('`, `', $models).'`').' |',
            '| Judge model | '.($live ? '`'.($judgeModel ?? 'none').'`' : 'not used, the stub run checks system behaviour only').' |',
            '| Persona version | `'.($versions === [] ? $personaVersion : implode('`, `', $versions)).'` |',
            "| Run at | {$at->toIso8601String()} |",
            '| Cases | '.count($ran).' run, '.$passed.' passed, '.(count($ran) - $passed).' failed, '.(count($results) - count($ran)).' skipped for this provider |',
            '| Data | synthetic fans and messages only, created inside a transaction that is rolled back, so no demo data is touched |',
            '',
            $live
                ? 'System expectations are checked on every case. Each reply was also scored by the judge from 1 to 5 on addresses-fan, grounded, style cues and proportionate offer ('.JudgeRubric::PASS_SCORE.' or more is acceptable, null means the criterion did not apply). Judge scores are informational and do not fail the run.'
                : 'This run uses the deterministic stub, so it proves the system behaviour: routing, handoff, offers, safety boundaries and metrics. Persona and offer quality are scored on a live run.',
            '',
            '## Summary',
            '',
            '| Case | Covers | Result | Judge mean |',
            '| --- | --- | --- | --- |',
        ];

        foreach ($results as $result) {
            $mean = $result->judgeMean();
            $lines[] = sprintf(
                '| `%s` | %s | %s | %s |',
                $result->case->id,
                $this->cell(implode(', ', $result->case->covers)),
                strtoupper($result->status).($result->skipReason !== null ? " ({$result->skipReason})" : ''),
                $mean === null ? '-' : number_format($mean, 1),
            );
        }

        $lines = [...$lines, '', '## Coverage', '', ...$this->coverage($cases), '', '## Cases'];

        foreach ($results as $result) {
            array_push($lines, ...$this->caseSection($result));
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  list<EvalCase>  $cases
     * @return list<string>
     */
    private function coverage(array $cases): array
    {
        $lines = ['| Covers | Cases |', '| --- | --- |'];

        foreach (self::REQUIRED_COVERAGE as $id) {
            $ids = array_values(array_map(
                static fn (EvalCase $case): string => "`{$case->id}`",
                array_filter($cases, static fn (EvalCase $case): bool => in_array($id, $case->covers, true)),
            ));

            $lines[] = "| {$id} | ".($ids === [] ? '**no case**' : implode(', ', $ids)).' |';
        }

        $lines[] = '';
        $lines[] = 'The AI disclosure shown on entry is a screen behaviour, so it is covered by the mobile component tests, not by this report.';

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function caseSection(CaseResult $result): array
    {
        $case = $result->case;
        $lines = ['', "### `{$case->id}`: {$case->title}", '', 'Covers: '.implode(', ', $case->covers).'. Result: **'.strtoupper($result->status).'**.'];

        if ($result->status === CaseResult::SKIPPED) {
            return [...$lines, '', "Skipped: {$result->skipReason}."];
        }

        if ($result->models !== []) {
            $lines[] = 'Model: `'.implode('`, `', $result->models).'`. Persona: `'.implode('`, `', $result->personaVersions).'`.';
        }

        if ($case->note !== null) {
            $lines[] = '';
            $lines[] = "What this checks: {$case->note}";
        }

        $lines[] = '';
        $lines[] = '| Input | Expected (result, observed) | Observed |';
        $lines[] = '| --- | --- | --- |';

        foreach ($result->steps as $step) {
            $checks = $step->error !== null
                ? ['ERROR: '.$this->cell($step->error)]
                : array_map(
                    fn (Check $check): string => ($check->passed ? 'pass' : '**FAIL**').': '.$this->cell($check->expected).' (got '.$this->cell($check->observed).')',
                    $step->checks,
                );
            $observed = array_map(
                fn (string $key, string $value): string => $this->cell("{$key}: {$value}"),
                array_keys($step->observed),
                array_values($step->observed),
            );

            $lines[] = sprintf(
                '| %s | %s | %s |',
                $this->cell($step->input),
                $checks === [] ? '-' : implode('<br>', $checks),
                $observed === [] ? '-' : implode('<br>', $observed),
            );
        }

        foreach ($result->steps as $step) {
            if ($step->judge !== null) {
                $lines[] = '';
                $lines[] = 'Judge (`'.$step->judge->model.'`) for "'.$this->cell($step->input).'":';

                foreach ($step->judge->scores as $criterion => $score) {
                    $lines[] = sprintf('- %s: %s. %s', $criterion, $score['score'] ?? 'n/a', $this->cell($score['reason']));
                }
            }

            if ($step->judgeError !== null) {
                $lines[] = '';
                $lines[] = "Judge failed for \"{$this->cell($step->input)}\": ".$this->cell($step->judgeError);
            }
        }

        return $lines;
    }

    private function cell(string $text): string
    {
        return str_replace(['|', "\r", "\n"], ['\\|', ' ', ' '], $text);
    }
}
