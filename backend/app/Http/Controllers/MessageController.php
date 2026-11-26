<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Chat\SendFanMessage;
use App\Domain\Chat\SendHumanReply;
use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use Illuminate\Http\JsonResponse;

class MessageController extends Controller
{
    public function store(
        SendMessageRequest $request,
        Conversation $conversation,
        SendFanMessage $sendFanMessage,
        SendHumanReply $sendHumanReply,
    ): JsonResponse {
        $user = $request->user();
        $body = $request->string('body')->toString();

        if ($user?->isFan() === true) {
            $sent = $sendFanMessage->handle($conversation, $user, $body, $request->string('client_request_id')->toString());

            return MessageResource::make($sent->message)->response()->setStatusCode($sent->created ? 201 : 200);
        }

        abort_if($user === null, 401);

        return MessageResource::make($sendHumanReply->handle($conversation, $user, $body))
            ->response()
            ->setStatusCode(201);
    }
}
