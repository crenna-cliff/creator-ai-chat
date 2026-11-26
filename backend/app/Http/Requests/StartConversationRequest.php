<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartConversationRequest extends FormRequest
{
    public const LOCALE_PATTERN = '/^[A-Za-z]{2,3}([-_][A-Za-z0-9]{2,8})*$/';

    public function authorize(): bool
    {
        return $this->user()?->isFan() === true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'locale' => ['nullable', 'string', 'regex:'.self::LOCALE_PATTERN, 'max:16'],
        ];
    }
}
