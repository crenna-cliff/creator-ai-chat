<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Chat\LoadThread;
use App\Domain\Handoff\ReplyModeService;
use App\Http\Resources\ThreadResource;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReplyModeController extends Controller
{
    public function takeOver(Request $request, Conversation $conversation, ReplyModeService $replyMode, LoadThread $loadThread): ThreadResource
    {
        Gate::authorize('takeOver', $conversation);

        $user = $request->user();
        abort_if($user === null, 401);

        $replyMode->takeOver($conversation, $user);

        return new ThreadResource($loadThread->handle($conversation->refresh(), null));
    }

    public function release(Conversation $conversation, ReplyModeService $replyMode, LoadThread $loadThread): ThreadResource
    {
        Gate::authorize('release', $conversation);

        $replyMode->release($conversation);

        return new ThreadResource($loadThread->handle($conversation->refresh(), null));
    }

    public function resume(Conversation $conversation, ReplyModeService $replyMode, LoadThread $loadThread): ThreadResource
    {
        Gate::authorize('send', $conversation);

        $replyMode->resumeForFan($conversation);

        return new ThreadResource($loadThread->handle($conversation->refresh(), null));
    }
}
