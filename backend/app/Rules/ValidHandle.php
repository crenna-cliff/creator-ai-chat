<?php

declare(strict_types=1);

namespace App\Rules;

use App\Domain\Account\Handle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidHandle implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Handle::isValid($value)) {
            $fail('The :attribute must be 3 to 30 lowercase letters, digits, underscores or dots.');

            return;
        }

        if (Handle::isReserved($value)) {
            $fail('The :attribute is reserved.');
        }
    }
}
