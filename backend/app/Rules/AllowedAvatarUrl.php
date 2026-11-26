<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class AllowedAvatarUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > (int) config('avatar.max_length') || preg_match('/[\x00-\x20\x7f]/', $value) === 1) {
            $fail('The :attribute must be an https URL of at most 2048 characters.');

            return;
        }

        $parts = parse_url($value);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            $fail('The :attribute must be an absolute https URL.');

            return;
        }

        $allowed = config('avatar.allowed_hosts');

        if (! is_array($allowed) || ! in_array(strtolower($parts['host']), $allowed, true)) {
            $fail('The :attribute host is not allowed.');
        }
    }
}
