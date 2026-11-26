<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Chat\LoadThread;
use App\Domain\Chat\RetryReply;
use App\Http\Resources\ThreadResource;
use App\Models\Conversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ReplyRetryController extends Controller
{
    public function store(Conversation $conversation, RetryReply $retryReply, LoadThread $loadThread): JsonResponse
    {
        Gate::authorize('send', $conversation);

        $retryReply->handle($conversation);

        return (new ThreadResource($loadThread->handle($conversation, null)))
            ->response()
            ->setStatusCode(202);
    }
}
