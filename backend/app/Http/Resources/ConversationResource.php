<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = [
            'id' => $this->id,
            'fan_name' => $this->fan?->name,
            'fan_handle' => $this->fan?->handle,
            'creator_handle' => $this->creator?->handle,
            'creator_avatar_url' => $this->creator?->avatar_url,
            'reply_mode' => $this->reply_mode->value,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];

        if (! $this->relationLoaded('latestMessage')) {
            return $summary;
        }

        return $summary + [
            'last_message' => $this->latestMessage === null ? null : [
                'preview' => Str::limit($this->latestMessage->body, 90),
                'author_type' => $this->latestMessage->author_type->value,
                'created_at' => $this->latestMessage->created_at?->toIso8601String(),
            ],
            'open_request_status' => $this->openHandoff?->status->value,
        ];
    }
}
