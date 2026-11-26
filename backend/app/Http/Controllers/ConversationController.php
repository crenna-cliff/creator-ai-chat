<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Chat\StartConversation;
use App\Enums\UserRole;
use App\Http\Middleware\ReadTrustedCountry;
use App\Http\Requests\StartConversationRequest;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Models\User;
use App\Rules\ValidHandle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class ConversationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Conversation::class);

        return ConversationResource::collection(
            Conversation::query()->with(['fan', 'creator', 'latestMessage', 'openHandoff'])->latest('updated_at')->limit(100)->get(),
        );
    }

    /**
     * A fan names the creator and gets their own conversation, created on the first visit. Staff name a fan. The thread policy still decides who may see it.
     */
    public function showByHandle(Request $request, string $handle, StartConversation $start): JsonResponse
    {
        Validator::make(
            ['handle' => $handle, 'locale' => $request->query('locale')],
            ['handle' => [new ValidHandle], 'locale' => ['nullable', 'string', 'regex:'.StartConversationRequest::LOCALE_PATTERN, 'max:16']],
        )->validate();

        $user = $request->user();
        abort_if($user === null, 401);

        if ($user->isFan()) {
            $creator = User::query()->where('role', UserRole::Creator)->where('handle', $handle)->first();
            abort_if($creator === null, 404);

            $conversation = $start->handle($user, $creator, $request->string('locale', 'en')->toString(), $this->trustedCountry($request));
        } else {
            $conversation = Conversation::query()->whereHas('fan', fn (Builder $fan) => $fan->where('handle', $handle))->first();
        }

        abort_if($conversation === null, 404);
        Gate::authorize('view', $conversation);

        return ConversationResource::make($conversation->load(['fan', 'creator']))
            ->response()
            ->setStatusCode($conversation->wasRecentlyCreated ? 201 : 200);
    }

    public function store(StartConversationRequest $request, StartConversation $start): JsonResponse
    {
        $fan = $request->user();
        abort_if($fan === null, 401);
        $creator = User::query()->where('role', UserRole::Creator)->orderBy('id')->firstOrFail();

        $conversation = $start->handle($fan, $creator, $request->string('locale', 'en')->toString(), $this->trustedCountry($request));

        return ConversationResource::make($conversation->load(['fan', 'creator']))
            ->response()
            ->setStatusCode($conversation->wasRecentlyCreated ? 201 : 200);
    }

    private function trustedCountry(Request $request): ?string
    {
        $trusted = $request->attributes->get(ReadTrustedCountry::ATTRIBUTE);

        return is_string($trusted) ? $trusted : null;
    }
}
