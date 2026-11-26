<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Routing\CardResolver;
use App\Domain\Routing\Catalogue;
use App\Models\PublicLinkShare;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PublicLinkShare
 */
class LinkCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $card = app(Catalogue::class)->find($this->card_id);

        return [
            'card_id' => $this->card_id,
            'title' => $this->title ?? $card->title ?? $this->card_id,
            'description' => $this->description ?? $card->description ?? '',
            'link_label' => $this->link_label ?? $card->linkLabel ?? 'Open link',
            'url' => $this->destination_url,
            'destination_label' => CardResolver::destinationLabel($this->destination_url),
            'secondary' => $this->original_creator_url === null ? null : [
                'link_label' => $card->linkLabel ?? 'Open link',
                'url' => $this->original_creator_url,
                'destination_label' => CardResolver::destinationLabel($this->original_creator_url),
            ],
        ];
    }
}
