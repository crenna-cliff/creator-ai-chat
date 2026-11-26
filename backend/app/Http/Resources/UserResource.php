<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'handle' => $this->handle,
            'role' => $this->role->value,
            'avatar_url' => $this->isCreator() ? $this->avatar_url : null,
            'ai_paused' => $this->isCreator() ? $this->ai_paused : null,
            'demo_fixture_enabled' => config('routing.demo_fixture') === true,
        ];
    }
}
