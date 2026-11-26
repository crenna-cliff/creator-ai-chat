<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\MyCreatorResource;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class MyCreatorsController extends Controller
{
    /**
     * The fan's own creator chats, most recently active first. The cap keeps the page bounded until creators are many.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewOwn', Conversation::class);

        return MyCreatorResource::collection(
            Conversation::query()
                ->where('fan_id', $request->user()?->id)
                ->with(['fan', 'creator', 'latestMessage', 'openHandoff'])
                ->latest('updated_at')
                ->limit(50)
                ->get(),
        );
    }
}
