<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Handoff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HandoffReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $handoff = $this->route('handoff');

        return $handoff instanceof Handoff && ($this->user()?->can('respond', $handoff) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:2000'],
            'kind' => ['required', Rule::in(['answer', 'detail'])],
        ];
    }
}
