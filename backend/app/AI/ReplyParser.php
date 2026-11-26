<?php

declare(strict_types=1);

namespace App\AI;

use JsonException;

/**
 * Turns the JSON text a live model returned into a proposal. Nothing is trusted here, that is the GenerationValidator's job.
 */
final class ReplyParser
{
    /**
     * @throws ProviderFailedException
     */
    public static function parse(?string $json): ReplyResult
    {
        try {
            $data = $json === null ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ProviderFailedException('The model returned invalid JSON.', previous: $e);
        }

        if (! is_array($data) || ! is_string($data['reply'] ?? null)) {
            throw new ProviderFailedException('The model returned an unexpected structure.');
        }

        $refs = is_array($data['refs'] ?? null) ? array_values(array_filter($data['refs'], is_int(...))) : [];

        return new ReplyResult(
            text: $data['reply'],
            action: is_array($data['action'] ?? null) ? $data['action'] : null,
            handoff: is_array($data['handoff'] ?? null) ? $data['handoff'] : null,
            refs: $refs,
            offer: is_array($data['offer'] ?? null) ? $data['offer'] : null,
        );
    }
}
