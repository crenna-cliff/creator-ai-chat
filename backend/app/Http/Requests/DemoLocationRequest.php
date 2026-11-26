<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Routing\Catalogue;
use App\Domain\Routing\DemoLocales;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DemoLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isFan() === true && config('routing.demo_fixture') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'country' => ['present', 'nullable', 'string', Rule::in(array_keys(app(Catalogue::class)->shoppingCountries()))],
            'locale' => ['sometimes', 'string', Rule::in(array_keys(DemoLocales::all()))],
        ];
    }
}
