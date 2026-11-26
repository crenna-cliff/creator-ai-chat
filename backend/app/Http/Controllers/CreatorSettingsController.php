<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Handoff\ReplyModeService;
use App\Http\Requests\CreatorAvatarRequest;
use App\Http\Requests\CreatorPauseRequest;
use App\Http\Resources\UserResource;

class CreatorSettingsController extends Controller
{
    public function pause(CreatorPauseRequest $request, ReplyModeService $replyMode): UserResource
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $replyMode->setCreatorPause($user, $request->boolean('paused'));

        return new UserResource($user->refresh());
    }

    public function avatar(CreatorAvatarRequest $request): UserResource
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $url = $request->validated('avatar_url');
        $user->update(['avatar_url' => is_string($url) ? $url : null]);

        return new UserResource($user->refresh());
    }
}
