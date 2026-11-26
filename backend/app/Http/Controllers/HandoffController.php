<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Handoff\HandoffService;
use App\Domain\Handoff\InboxQuery;
use App\Http\Requests\HandoffReplyRequest;
use App\Http\Resources\InboxItemResource;
use App\Http\Resources\MessageResource;
use App\Models\Handoff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class HandoffController extends Controller
{
    public function index(Request $request, InboxQuery $inbox): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Handoff::class);

        $user = $request->user();
        abort_if($user === null, 401);

        return InboxItemResource::collection($inbox->forUser($user));
    }

    public function claim(Request $request, Handoff $handoff, HandoffService $handoffs): InboxItemResource
    {
        Gate::authorize('claim', $handoff);

        $user = $request->user();
        abort_if($user === null, 401);

        return new InboxItemResource($this->fresh($handoffs->claim($handoff, $user)));
    }

    public function reply(HandoffReplyRequest $request, Handoff $handoff, HandoffService $handoffs): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $message = $handoffs->reply($handoff, $user, $request->string('body')->toString(), $request->string('kind')->toString() === 'answer');

        return MessageResource::make($message)->response()->setStatusCode(201);
    }

    public function answer(Request $request, Handoff $handoff, HandoffService $handoffs): InboxItemResource
    {
        Gate::authorize('respond', $handoff);

        return new InboxItemResource($this->fresh($handoffs->markAnswered($handoff)));
    }

    private function fresh(Handoff $handoff): Handoff
    {
        return $handoff->load(['conversation.fan', 'triggerMessage', 'assignee']);
    }
}
