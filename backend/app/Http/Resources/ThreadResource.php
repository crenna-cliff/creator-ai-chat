<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Chat\Thread;
use App\Domain\Routing\Catalogue;
use App\Domain\Routing\DemoLocales;
use App\Enums\AuthorType;
use App\Enums\PauseSource;
use App\Enums\ReplyMode;
use App\Models\Handoff;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Thread
 */
class ThreadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $conversation = $this->conversation;
        $viewer = $request->user() ?? throw new AuthenticationException;
        $human = $conversation->reply_mode === ReplyMode::HumanOnly ? $conversation->activeHuman : null;
        $aiOn = $conversation->aiRepliesEnabled();

        $responder = match (true) {
            $human !== null => [
                'type' => $human->isCreator() ? AuthorType::Creator->value : AuthorType::Team->value,
                'label' => ($human->isCreator() ? AuthorType::Creator : AuthorType::Team)->label(),
                'name' => $human->name,
            ],
            $aiOn => ['type' => AuthorType::Ai->value, 'label' => AuthorType::Ai->label(), 'name' => null],
            default => ['type' => 'paused', 'label' => 'AI replies are paused. Nova or her team will reply here.', 'name' => null],
        };

        $canReply = $viewer->can('reply', $conversation);
        $canTakeOver = $viewer->can('takeOver', $conversation) && $human?->id !== $viewer->id;
        $joinHint = match (true) {
            $viewer->isFan(), $canReply => null,
            $viewer->isCreator() => $canTakeOver && $human === null ? 'creator_can_join' : null,
            default => 'claim_required',
        };

        $fanPaused = $conversation->reply_mode === ReplyMode::HumanOnly && $conversation->pause_source === PauseSource::FanRequest;

        return [
            'conversation' => [
                'id' => $conversation->id,
                'fan_name' => $conversation->fan?->name,
                'fan_handle' => $conversation->fan?->handle,
                'creator_handle' => $conversation->creator?->handle,
                'creator_avatar_url' => $conversation->creator?->avatar_url,
                'reply_mode' => $conversation->reply_mode->value,
                'ai_paused' => $conversation->creator?->ai_paused === true,
            ],
            'responder' => $responder,
            'reply_status' => $this->replyStatus->value,
            'requests' => $this->requests->map(fn (Handoff $handoff): array => [
                'id' => $handoff->id,
                'status' => $handoff->status->value,
                'status_label' => $handoff->status->fanLabel($handoff->target_role, $handoff->assignee?->name),
                'target_role' => $handoff->target_role->value,
                'trigger_message_id' => $handoff->trigger_message_id,
            ])->values()->all(),
            'offer' => $this->offer === null ? null : OfferResource::make($this->offer)->resolve($request),
            'routing' => [
                'origin_country' => $conversation->origin_country,
                'origin_source' => $conversation->origin_country_source,
                'saved_shopping_country' => $this->savedShoppingCountry,
                'shopping_countries' => collect(app(Catalogue::class)->shoppingCountries())
                    ->map(fn (string $name, string $code): array => ['code' => $code, 'name' => $name])
                    ->values()
                    ->all(),
                'demo_fixture' => $viewer->isFan() && config('routing.demo_fixture') === true,
                'locale' => $conversation->locale,
                'demo_locales' => collect(DemoLocales::all())
                    ->map(fn (string $name, string $code): array => ['code' => $code, 'name' => $name])
                    ->values()
                    ->all(),
            ],
            'viewer' => [
                'can_reply' => $canReply,
                'can_take_over' => $canTakeOver,
                'join_hint' => $joinHint,
                'can_release' => $viewer->can('release', $conversation)
                    && $conversation->reply_mode === ReplyMode::HumanOnly
                    && ! $fanPaused,
                'can_resume_ai' => $viewer->isFan() && $fanPaused,
            ],
            'messages' => MessageResource::collection($this->messages)->resolve($request),
        ];
    }
}
