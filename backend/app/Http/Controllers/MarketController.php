<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Chat\LoadThread;
use App\Domain\Routing\FanMarket;
use App\Http\Requests\DemoLocationRequest;
use App\Http\Requests\ShoppingCountryRequest;
use App\Http\Resources\ThreadResource;
use App\Models\Conversation;
use Illuminate\Support\Facades\Gate;

class MarketController extends Controller
{
    public function saveShoppingCountry(ShoppingCountryRequest $request, Conversation $conversation, FanMarket $market, LoadThread $loadThread): ThreadResource
    {
        Gate::authorize('send', $conversation);

        $country = $request->input('shopping_country');
        $market->saveShoppingCountry($conversation->fan()->firstOrFail(), is_string($country) ? $country : null);

        return new ThreadResource($loadThread->handle($conversation->refresh(), null));
    }

    public function setDemoLocation(DemoLocationRequest $request, Conversation $conversation, FanMarket $market, LoadThread $loadThread): ThreadResource
    {
        Gate::authorize('send', $conversation);

        $country = $request->input('country');
        $locale = $request->input('locale');
        $market->setDemoLocation($conversation, is_string($country) ? $country : null, is_string($locale) ? $locale : null);

        return new ThreadResource($loadThread->handle($conversation->refresh(), null));
    }
}
