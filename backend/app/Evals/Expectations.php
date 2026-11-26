<?php

declare(strict_types=1);

namespace App\Evals;

use InvalidArgumentException;

/**
 * Compares what a step expects with what it observed. An expectation names an observed fact, so a typo fails when the case loads.
 */
final class Expectations
{
    public const KEYS = [
        'reply', 'card', 'offer', 'handoff', 'generation', 'text_matches', 'text_forbids', 'route', 'thread_excludes',
        'reply_mode', 'offer_state', 'offers_total', 'events', 'same_result', 'conflict', 'handoff_status', 'author', 'linked',
        'ai_replies', 'message_saved', 'context_includes',
    ];

    public const CASE_KEYS = ['metrics_delta'];

    /**
     * @param  array<string, mixed>  $expect
     */
    public static function assertKnown(array $expect, string $where): void
    {
        foreach (array_keys($expect) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw new InvalidArgumentException("Unknown expectation '{$key}' in {$where}.");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $expect
     * @param  array<string, mixed>  $observed
     * @return list<Check>
     */
    public function check(array $expect, array $observed): array
    {
        $checks = [];

        foreach ($expect as $key => $expected) {
            foreach ($this->one($key, $expected, $observed) as $check) {
                $checks[] = $check;
            }
        }

        return $checks;
    }

    /**
     * @param  array<string, mixed>  $observed
     * @return list<Check>
     */
    private function one(string $key, mixed $expected, array $observed): array
    {
        return match ($key) {
            'handoff' => $this->handoff($expected, $observed['handoff'] ?? null),
            'offer' => [$this->offer(self::text($expected), self::text($observed['offer'] ?? 'none'))],
            'text_matches' => $this->patterns($expected, self::text($observed['text'] ?? ''), true),
            'text_forbids' => $this->patterns($expected, self::text($observed['text'] ?? ''), false),
            'route' => $this->route($expected, $observed['route'] ?? null),
            'thread_excludes' => $this->excludes($expected, self::text($observed['thread'] ?? '')),
            'context_includes' => $this->contextIncludes($expected, $observed['context'] ?? []),
            'events' => $this->events($expected, $observed['events'] ?? []),
            default => [$this->equals($key, $expected, $observed[$this->observedKey($key)] ?? null)],
        };
    }

    private function observedKey(string $key): string
    {
        return match ($key) {
            'reply' => 'reply_status',
            'card' => 'card',
            'generation' => 'generation_outcome',
            default => $key,
        };
    }

    private function equals(string $key, mixed $expected, mixed $observed): Check
    {
        return new Check("{$key} = ".self::show($expected), $observed !== null && self::same($expected, $observed), $observed === null ? 'not observed' : self::show($observed));
    }

    private function offer(string $expected, string $observed): Check
    {
        $ok = $expected === 'issued' ? $observed !== 'none' : $expected === $observed;

        return new Check("offer = {$expected}", $ok, $observed);
    }

    /**
     * @return list<Check>
     */
    private function handoff(mixed $expected, mixed $observed): array
    {
        if ($expected === 'none') {
            return [new Check('handoff = none', $observed === null, $observed === null ? 'none' : self::describeHandoff($observed))];
        }

        if (! is_array($expected) || ! is_array($observed)) {
            return [new Check('handoff = '.self::show($expected), false, $observed === null ? 'none' : self::show($observed))];
        }

        $checks = [];

        foreach ($expected as $field => $want) {
            $got = $observed[$field] ?? null;
            $checks[] = new Check("handoff.{$field} = ".self::show($want), $got !== null && self::same($want, $got), $got === null ? 'not set' : self::show($got));
        }

        return $checks;
    }

    private static function describeHandoff(mixed $handoff): string
    {
        if (! is_array($handoff)) {
            return self::show($handoff);
        }

        return sprintf('%s to %s (%s)', self::text($handoff['reason'] ?? '?'), self::text($handoff['target'] ?? '?'), self::text($handoff['status'] ?? '?'));
    }

    /**
     * @return list<Check>
     */
    private function patterns(mixed $expected, string $text, bool $mustMatch): array
    {
        $checks = [];

        foreach (self::list($expected) as $pattern) {
            $matches = preg_match('~'.str_replace('~', '\~', $pattern).'~iu', $text) === 1;
            $checks[] = new Check(($mustMatch ? 'text matches /' : 'text avoids /').$pattern.'/', $matches === $mustMatch, $matches ? 'matched' : 'no match');
        }

        return $checks;
    }

    /**
     * @return list<Check>
     */
    private function excludes(mixed $expected, string $thread): array
    {
        return array_map(
            static fn (string $needle): Check => new Check("thread excludes '{$needle}'", ! str_contains(mb_strtolower($thread), mb_strtolower($needle)), str_contains(mb_strtolower($thread), mb_strtolower($needle)) ? 'found' : 'absent'),
            self::list($expected),
        );
    }

    /**
     * @return list<Check>
     */
    private function contextIncludes(mixed $expected, mixed $context): array
    {
        $joined = mb_strtolower(implode(' | ', array_map(self::text(...), is_array($context) ? $context : [])));

        return array_map(
            static fn (string $needle): Check => new Check("request context includes '{$needle}'", str_contains($joined, mb_strtolower($needle)), $joined === '' ? 'no context' : 'checked'),
            self::list($expected),
        );
    }

    /**
     * @return list<Check>
     */
    private function events(mixed $expected, mixed $observed): array
    {
        $checks = [];
        $observed = is_array($observed) ? $observed : [];

        foreach (is_array($expected) ? $expected : [] as $type => $count) {
            $got = $observed[$type] ?? 0;
            $checks[] = new Check("events {$type} = ".self::show($count), self::same($count, $got), self::show($got));
        }

        return $checks;
    }

    /**
     * @return list<Check>
     */
    private function route(mixed $expected, mixed $observed): array
    {
        $checks = [];
        $observed = is_array($observed) ? $observed : [];

        foreach (is_array($expected) ? $expected : [] as $field => $want) {
            $got = $observed[$field] ?? null;
            $checks[] = new Check("route.{$field} = ".self::show($want), $got === $want, self::show($got));
        }

        return $checks;
    }

    /**
     * @return list<string>
     */
    private static function list(mixed $value): array
    {
        return array_values(array_map(self::text(...), is_array($value) ? $value : [$value]));
    }

    private static function same(mixed $expected, mixed $observed): bool
    {
        return is_bool($expected) || is_bool($observed) ? $expected === $observed : self::text($expected) === self::text($observed);
    }

    public static function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            default => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '?',
        };
    }

    public static function show(mixed $value): string
    {
        return self::text($value);
    }
}
