<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;

/**
 * A fan's chat with one creator: the conversation summary plus the creator's display name.
 *
 * @mixin Conversation
 */
class MyCreatorResource extends ConversationResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['creator_name' => $this->creator?->name];
    }
}
