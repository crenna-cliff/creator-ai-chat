<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Chat\LoadThread;
use App\Http\Resources\ThreadResource;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ThreadController extends Controller
{
    public function show(Request $request, Conversation $conversation, LoadThread $loadThread): ThreadResource
    {
        Gate::authorize('view', $conversation);

        $request->validate(['after' => ['nullable', 'integer', 'min:0']]);

        return new ThreadResource(
            $loadThread->handle($conversation, $request->integer('after') ?: null),
        );
    }
}
