<?php

declare(strict_types=1);

namespace App\Http\Requests;

class TokenLoginRequest extends LoginRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'device_name' => ['required', 'string', 'max:100']];
    }
}
