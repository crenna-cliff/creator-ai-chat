<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Offer\OfferService;
use App\Enums\OfferState;
use App\Http\Resources\OfferResource;
use App\Models\Offer;
use Illuminate\Support\Facades\Gate;

class OfferController extends Controller
{
    public function accept(Offer $offer, OfferService $offers): OfferResource
    {
        Gate::authorize('decide', $offer);

        return new OfferResource($offers->decide($offer, OfferState::Accepted));
    }

    public function decline(Offer $offer, OfferService $offers): OfferResource
    {
        Gate::authorize('decide', $offer);

        return new OfferResource($offers->decide($offer, OfferState::Declined));
    }
}
