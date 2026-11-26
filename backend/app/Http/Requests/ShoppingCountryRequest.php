<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Routing\Catalogue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShoppingCountryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isFan() === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['shopping_country' => ['present', 'nullable', 'string', Rule::in(array_keys(app(Catalogue::class)->shoppingCountries()))]];
    }
}
