<?php

declare(strict_types=1);

namespace App\AI;

use InvalidArgumentException;

final readonly class Persona
{
    /**
     * @param  array<string, string>  $handles
     * @param  list<string>  $facts
     * @param  list<string>  $style
     * @param  list<string>  $boundaries
     */
    public function __construct(
        public string $version,
        public string $displayName,
        public array $handles,
        public array $facts,
        public array $style,
        public array $boundaries,
        public AudiencePolicy $audience,
    ) {}

    public static function current(): self
    {
        $key = 'persona.'.(string) config('ai.persona');
        $data = config($key);

        if (! is_array($data)) {
            throw new InvalidArgumentException("Unknown persona: {$key}");
        }

        $policy = self::map($data['audience_policy'] ?? []);

        return new self(
            version: self::string($data['version'] ?? null),
            displayName: self::string($data['display_name'] ?? null),
            handles: array_map(self::string(...), self::map($data['handles'] ?? [])),
            facts: self::strings($data['facts'] ?? []),
            style: self::strings($data['style'] ?? []),
            boundaries: self::strings($data['boundaries'] ?? []),
            audience: new AudiencePolicy(
                self::string($policy['mode'] ?? null),
                self::strings($policy['card_types'] ?? []),
                self::strings($policy['handoff_reasons'] ?? []),
            ),
        );
    }

    private static function string(mixed $value): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException('Persona config is missing a required text value.');
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('Persona config is missing a required section.');
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return array_values(array_map(self::string(...), self::map($value)));
    }
}
