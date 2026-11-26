<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'author_type' => $this->author_type->value,
            'author_label' => $this->author_type->label(),
            'author_name' => $this->author?->name,
            'body' => $this->body,
            'client_request_id' => $this->client_request_id,
            'request_id' => $this->handoff_id,
            'card' => $this->resource->relationLoaded('linkShare') && $this->linkShare !== null
                ? LinkCardResource::make($this->linkShare)->resolve($request)
                : null,
            'offer_id' => $this->resource->relationLoaded('offer') ? $this->offer?->id : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
