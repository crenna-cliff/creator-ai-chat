<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\AllowedAvatarUrl;
use Illuminate\Foundation\Http\FormRequest;

class CreatorAvatarRequest extends FormRequest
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
        return ['avatar_url' => ['present', 'nullable', 'string', new AllowedAvatarUrl]];
    }
}
