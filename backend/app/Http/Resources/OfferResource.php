<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Routing\Catalogue;
use App\Enums\OfferState;
use App\Models\Offer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Offer
 */
class OfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = app(Catalogue::class)->offer($this->catalogue_item_id);

        return [
            'id' => $this->id,
            'message_id' => $this->message_id,
            'state' => $this->state->value,
            'title' => $item->title ?? $this->catalogue_item_id,
            'description' => $item->description ?? '',
            'label' => $item->label ?? 'Simulated purchase',
            'amount_cents' => $this->amount_cents,
            'currency' => $this->currency,
            'price_label' => self::priceLabel($this->amount_cents, $this->currency),
            'unlock' => $this->state === OfferState::Accepted && $item !== null
                ? ['title' => $item->unlockTitle, 'instructions' => $item->unlockInstructions, 'squares' => $item->squares]
                : null,
        ];
    }

    public static function priceLabel(int $amountCents, string $currency): string
    {
        $amount = number_format($amountCents / 100, 2);

        return $currency === 'USD' ? "\${$amount}" : "{$amount} {$currency}";
    }
}
