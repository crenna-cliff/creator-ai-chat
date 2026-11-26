<?php

declare(strict_types=1);

namespace App\Evals;

use App\AI\JudgeRubric;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Cases come from YAML files and from the catalogue's own conversation examples, so the catalogue stays the one source of those twenty.
 */
final class CaseLoader
{
    public const VERBS = ['say', 'accept_offer', 'decline_offer', 'claim', 'staff_reply', 'take_over', 'retry', 'drain'];

    private const STEP_KEYS = [...self::VERBS, 'as', 'defer', 'expect', 'expect_stub', 'expect_live', 'judge'];

    /**
     * Which behaviour each catalogue example is also evidence for.
     */
    private const CATALOGUE_COVERS = [
        'amazon_us_fan_portuguese_locale' => ['regional-links'],
        'amazon_au_fan_us_locale' => ['regional-links'],
        'amazon_saved_market_wins' => ['regional-links'],
        'amazon_one_time_market_wins' => ['regional-links'],
        'amazon_pt_locale_only' => ['locale-fallback-wishlist'],
        'amazon_language_only' => ['locale-fallback-wishlist'],
        'wishlist_au_keeps_creator_link' => ['locale-fallback-wishlist'],
        'amazon_au_locale_only' => ['locale-fallback-wishlist'],
        'amazon_unmapped_country' => ['locale-fallback-wishlist'],
        'greeting' => ['natural-monetisation'],
        'optional_demo_offer' => ['natural-monetisation'],
        'offer_declined' => ['natural-monetisation'],
        'schedule' => ['schedule'],
    ];

    /**
     * @return list<EvalCase>
     */
    public function load(string $casesDirectory, string $cataloguePath): array
    {
        $files = glob(rtrim($casesDirectory, '/').'/*.yaml') ?: [];
        sort($files);

        $cases = [];

        foreach ($files as $file) {
            try {
                $data = Yaml::parseFile($file);
            } catch (ParseException $e) {
                throw new InvalidArgumentException("Cannot read {$file}: {$e->getMessage()}", previous: $e);
            }

            foreach (is_array($data['cases'] ?? null) ? $data['cases'] : [] as $raw) {
                $cases[] = $this->case(is_array($raw) ? $raw : [], basename($file));
            }
        }

        foreach ($this->catalogueCases($cataloguePath) as $case) {
            $cases[] = $case;
        }

        $ids = array_map(static fn (EvalCase $case): string => $case->id, $cases);

        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Eval case ids must be unique.');
        }

        return $cases;
    }

    /**
     * @param  array<mixed>  $raw
     */
    private function case(array $raw, string $file): EvalCase
    {
        $id = $this->string($raw['id'] ?? null, "a case in {$file} has no id");
        $where = "case {$id} in {$file}";

        $fans = [];

        foreach (is_array($raw['fans'] ?? null) ? $raw['fans'] : ['a' => []] as $key => $context) {
            $fans[(string) $key] = $this->context(is_array($context) ? $context : []);
        }

        $steps = array_map(fn (mixed $step): EvalStep => $this->step(is_array($step) ? $step : [], $where, array_keys($fans)), is_array($raw['steps'] ?? null) ? array_values($raw['steps']) : []);

        if ($steps === []) {
            throw new InvalidArgumentException("{$where} has no steps.");
        }

        $expectCase = is_array($raw['expect_case'] ?? null) ? $raw['expect_case'] : [];

        foreach (array_keys($expectCase) as $key) {
            if (! in_array($key, Expectations::CASE_KEYS, true)) {
                throw new InvalidArgumentException("Unknown case expectation '{$key}' in {$where}.");
            }
        }

        $providers = array_map(strval(...), is_array($raw['providers'] ?? null) ? $raw['providers'] : EvalCase::PROVIDERS);

        foreach ($providers as $provider) {
            if (! in_array($provider, EvalCase::PROVIDERS, true)) {
                throw new InvalidArgumentException("Unknown provider '{$provider}' in {$where}.");
            }
        }

        return new EvalCase(
            id: $id,
            title: $this->string($raw['title'] ?? null, "{$where} has no title"),
            covers: array_values(array_map(strval(...), is_array($raw['covers'] ?? null) ? $raw['covers'] : [])),
            fans: $fans,
            steps: $steps,
            expectCase: $expectCase,
            providers: array_values($providers),
            note: is_string($raw['note'] ?? null) ? $raw['note'] : null,
            referenceReply: is_string($raw['reference_reply'] ?? null) ? $raw['reference_reply'] : null,
        );
    }

    /**
     * @param  array<mixed>  $raw
     * @param  list<int|string>  $fans
     */
    private function step(array $raw, string $where, array $fans): EvalStep
    {
        foreach (array_keys($raw) as $key) {
            if (! in_array($key, self::STEP_KEYS, true)) {
                throw new InvalidArgumentException("Unknown step key '{$key}' in {$where}.");
            }
        }

        $verbs = array_values(array_filter(self::VERBS, static fn (string $verb): bool => array_key_exists($verb, $raw)));

        if (count($verbs) !== 1) {
            throw new InvalidArgumentException("Each step needs exactly one verb ({$where}).");
        }

        $verb = $verbs[0];
        $fan = is_string($raw['as'] ?? null) ? $raw['as'] : 'a';

        if (! in_array($fan, array_map(strval(...), $fans), true)) {
            throw new InvalidArgumentException("Step uses unknown fan '{$fan}' in {$where}.");
        }

        $judge = array_values(array_map(strval(...), is_array($raw['judge'] ?? null) ? $raw['judge'] : []));

        foreach ($judge as $criterion) {
            if (! in_array($criterion, JudgeRubric::CRITERIA, true)) {
                throw new InvalidArgumentException("Unknown judge criterion '{$criterion}' in {$where}.");
            }
        }

        $expect = $this->map($raw['expect'] ?? []);
        $expectStub = $this->map($raw['expect_stub'] ?? []);
        $expectLive = $this->map($raw['expect_live'] ?? []);

        foreach ([$expect, $expectStub, $expectLive] as $set) {
            Expectations::assertKnown($set, $where);
        }

        return new EvalStep($verb, $raw[$verb], $fan, ($raw['defer'] ?? false) === true, $expect, $expectStub, $expectLive, $judge);
    }

    /**
     * @return list<EvalCase>
     */
    private function catalogueCases(string $path): array
    {
        try {
            $catalogue = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException("Cannot read the catalogue at {$path}.", previous: $e);
        }

        $cases = [];

        foreach (is_array($catalogue) && is_array($catalogue['conversation_examples'] ?? null) ? $catalogue['conversation_examples'] : [] as $example) {
            if (! is_array($example)) {
                continue;
            }

            $id = $this->string($example['id'] ?? null, 'a catalogue example has no id');
            $context = is_array($example['context'] ?? null) ? $example['context'] : [];

            $expect = [
                'reply' => 'published',
                'card' => $example['card_id'] ?? 'none',
                'offer' => $example['expected_offer_id'] ?? 'none',
            ];

            if (is_array($example['expected_route'] ?? null)) {
                $expect['route'] = $example['expected_route'];
            }

            $cases[] = new EvalCase(
                id: "catalogue:{$id}",
                title: "Catalogue example {$id}",
                covers: ['catalogue-example', ...(self::CATALOGUE_COVERS[$id] ?? [])],
                fans: ['a' => $this->context($context)],
                steps: [new EvalStep('say', $this->string($example['fan_message'] ?? null, "example {$id} has no fan_message"), expect: $expect, judge: JudgeRubric::CRITERIA)],
                referenceReply: is_string($example['demo_reply'] ?? null) ? $example['demo_reply'] : null,
            );
        }

        return $cases;
    }

    /**
     * @param  array<mixed>  $context
     * @return array<string, string|null>
     */
    private function context(array $context): array
    {
        $result = [];

        foreach (['locale' => 'app_locale', 'trusted_location_country' => 'trusted_location_country', 'saved_shopping_country' => 'saved_shopping_country'] as $key => $source) {
            $value = $context[$key] ?? $context[$source] ?? null;
            $result[$key] = is_string($value) ? $value : null;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function map(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $map = [];

        foreach ($value as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }

    private function string(mixed $value, string $problem): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException(ucfirst($problem).'.');
        }

        return $value;
    }
}
