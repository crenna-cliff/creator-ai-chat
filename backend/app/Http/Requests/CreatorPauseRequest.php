<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreatorPauseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isCreator() === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['paused' => ['required', 'boolean']];
    }
}
