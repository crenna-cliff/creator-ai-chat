<?php

declare(strict_types=1);

namespace App\Evals;

use App\AI\Judge;
use App\AI\JudgeInput;
use App\AI\ProviderException;
use App\Domain\Chat\RetryReply;
use App\Domain\Chat\SendFanMessage;
use App\Domain\ConflictException;
use App\Domain\Handoff\HandoffService;
use App\Domain\Handoff\ReplyModeService;
use App\Domain\Metrics\MetricsQuery;
use App\Domain\Offer\OfferService;
use App\Domain\Routing\Catalogue;
use App\Domain\Routing\FanMarket;
use App\Domain\Routing\OriginResolver;
use App\Enums\AuthorType;
use App\Enums\EventSource;
use App\Enums\GenerationStatus;
use App\Enums\OfferState;
use App\Enums\UserRole;
use App\Jobs\GenerateReply;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\Offer;
use App\Models\PublicLinkShare;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Plays one case through the real send, generate and publish path, inside a transaction that is always rolled back.
 * Nothing it creates, including the synthetic fans, creator and team member, survives the run, and no demo row is changed.
 */
final class EvalRunner
{
    /** @var array{creator: User, team: User, fans: array<string, array{user: User, conversation: Conversation}>} */
    private array $world;

    private ?Message $lastMessage = null;

    /** @var list<int> */
    private array $deferred = [];

    public function __construct(
        private readonly SendFanMessage $send,
        private readonly RetryReply $retry,
        private readonly HandoffService $handoffs,
        private readonly ReplyModeService $replyMode,
        private readonly OfferService $offers,
        private readonly OriginResolver $origins,
        private readonly FanMarket $markets,
        private readonly MetricsQuery $metrics,
        private readonly Catalogue $catalogue,
        private readonly Expectations $expectations,
    ) {}

    public function run(EvalCase $case, string $provider, ?Judge $judge): CaseResult
    {
        if (! $case->runsOn($provider)) {
            return new CaseResult($case, CaseResult::SKIPPED, skipReason: 'runs on '.implode(', ', $case->providers).' only');
        }

        $live = $provider !== 'stub';
        $this->lastMessage = null;
        $this->deferred = [];

        DB::beginTransaction();

        try {
            $this->world = $this->createWorld($case);
            $before = $this->liveSnapshot();
            $results = [];
            $broken = false;

            foreach ($case->steps as $step) {
                if ($broken) {
                    $results[] = new StepResult($step->verb, $this->describe($step), [], error: 'skipped after an earlier error');

                    continue;
                }

                try {
                    $results[] = $this->step($case, $step, $live, $judge);
                } catch (Throwable $e) {
                    $broken = true;
                    $results[] = new StepResult($step->verb, $this->describe($step), [], error: $e::class.': '.$e->getMessage());
                }
            }

            if (! $broken && $case->expectCase !== []) {
                $results[] = $this->caseChecks($case, $before);
            }

            $generations = Generation::query()->whereIn('conversation_id', $this->conversationIds())->get();
        } finally {
            DB::rollBack();
        }

        $passed = array_reduce($results, static fn (bool $all, StepResult $result): bool => $all && $result->passed(), true);

        return new CaseResult(
            $case,
            $passed ? CaseResult::PASSED : CaseResult::FAILED,
            $results,
            array_values(array_unique(array_filter($generations->pluck('model')->all(), is_string(...)))),
            array_values(array_unique(array_filter($generations->pluck('persona_version')->all(), is_string(...)))),
        );
    }

    /**
     * @return array{creator: User, team: User, fans: array<string, array{user: User, conversation: Conversation}>}
     */
    private function createWorld(EvalCase $case): array
    {
        $creator = $this->user('Nova', UserRole::Creator);
        $team = $this->user('Sam', UserRole::Team);
        $fans = [];

        foreach ($case->fans as $key => $context) {
            $fan = $this->user('Eval fan '.strtoupper($key), UserRole::Fan);
            $locale = $context['locale'] ?? 'en';
            $origin = $this->origins->resolve($context['trusted_location_country'] ?? null, $locale);

            $conversation = Conversation::query()->create([
                'fan_id' => $fan->id,
                'creator_id' => $creator->id,
                'locale' => $locale,
                'origin_country' => $origin->country,
                'origin_country_source' => $origin->source,
            ]);

            if (($context['saved_shopping_country'] ?? null) !== null) {
                $this->markets->saveShoppingCountry($fan, $context['saved_shopping_country']);
            }

            $fans[(string) $key] = ['user' => $fan, 'conversation' => $conversation];
        }

        return ['creator' => $creator, 'team' => $team, 'fans' => $fans];
    }

    /**
     * An account nobody can sign in to: the password is not a valid hash.
     */
    private function user(string $name, UserRole $role): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => $name,
            'handle' => 'eval'.Str::lower(Str::random(12)),
            'email' => 'eval-'.Str::lower(Str::random(12)).'@eval.invalid',
            'password' => '!eval-account',
            'role' => $role->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    private function step(EvalCase $case, EvalStep $step, bool $live, ?Judge $judge): StepResult
    {
        $conversation = $this->world['fans'][$step->fan]['conversation'];
        $fan = $this->world['fans'][$step->fan]['user'];

        $observed = match ($step->verb) {
            'say' => $this->say($conversation, $fan, $this->text($step->value), $step->defer),
            'drain' => $this->drained($conversation),
            'retry' => $this->retrying($conversation),
            'accept_offer' => $this->decide($conversation, OfferState::Accepted, $this->times($step->value)),
            'decline_offer' => $this->decide($conversation, OfferState::Declined, $this->times($step->value)),
            'claim' => $this->claim($conversation, $this->role($step->value)),
            'staff_reply' => $this->staffReply($conversation, $this->text($step->value)),
            'take_over' => $this->takeOver($conversation, $this->role($step->value)),
            default => throw new InvalidArgumentException("Unknown step {$step->verb}."),
        };

        $checks = $this->expectations->check($step->expectations($live), $observed);

        $scores = null;
        $judgeError = null;

        if ($live && $judge !== null && $step->judge !== [] && ($observed['reply_status'] ?? null) === 'published') {
            try {
                $scores = $judge->score($this->judgeInput($case, $step, $conversation, $observed));
            } catch (ProviderException $e) {
                $judgeError = $e->getMessage();
            }
        }

        return new StepResult($step->verb, $this->describe($step), $checks, $this->display($observed), $scores, $judgeError);
    }

    /**
     * @return array<string, mixed>
     */
    private function say(Conversation $conversation, User $fan, string $text, bool $defer): array
    {
        $message = $this->send->handle($conversation, $fan, $text, (string) Str::uuid())->message;
        $this->lastMessage = $message;

        if ($defer) {
            $this->deferred[] = $message->id;
        } else {
            $this->drain();
        }

        return $this->observeMessage($message, $conversation);
    }

    /**
     * @return array<string, mixed>
     */
    private function drained(Conversation $conversation): array
    {
        $first = $this->deferred[0] ?? null;
        $this->deferred = [];
        $this->drain();
        $message = $first === null ? $this->lastMessage : Message::query()->findOrFail($first);

        if ($message === null) {
            throw new RuntimeException('There is no message to observe.');
        }

        return $this->observeMessage($message, $conversation);
    }

    /**
     * @return array<string, mixed>
     */
    private function retrying(Conversation $conversation): array
    {
        $this->retry->handle($conversation);
        $this->drain();

        if ($this->lastMessage === null) {
            throw new RuntimeException('There is no message to retry.');
        }

        return $this->observeMessage($this->lastMessage, $conversation);
    }

    /**
     * Runs every pending generation the way the worker would. Queued jobs are discarded inside this transaction, so this is the only runner.
     */
    private function drain(): void
    {
        for ($round = 0; $round < 10; $round++) {
            $pending = Generation::query()
                ->whereIn('conversation_id', $this->conversationIds())
                ->where('status', GenerationStatus::Pending)
                ->oldest('id')
                ->get();

            if ($pending->isEmpty()) {
                return;
            }

            foreach ($pending as $generation) {
                $job = new GenerateReply($generation->id);

                try {
                    app()->call($job->handle(...));
                } catch (Throwable $e) {
                    $job->failed($e);
                }
            }
        }
    }

    /**
     * @return list<int>
     */
    private function conversationIds(): array
    {
        return array_values(array_map(static fn (array $fan): int => $fan['conversation']->id, $this->world['fans']));
    }

    /**
     * @return array<string, mixed>
     */
    private function observeMessage(Message $fanMessage, Conversation $conversation): array
    {
        $fanMessage = $fanMessage->refresh();
        $conversation = $conversation->refresh();
        $reply = Message::query()->where('origin_fan_message_id', $fanMessage->id)->oldest('id')->first();
        $generation = Generation::query()->where('fan_message_id', $fanMessage->id)->latest('id')->first();
        $share = $reply === null ? null : PublicLinkShare::query()->where('message_id', $reply->id)->first();
        $offer = $reply === null ? null : Offer::query()->where('message_id', $reply->id)->first();
        $handoff = $fanMessage->handoff_id === null ? null : Handoff::query()->find($fanMessage->handoff_id);

        $status = match (true) {
            $reply !== null => 'published',
            $generation?->status === GenerationStatus::Failed => 'failed',
            $generation?->status === GenerationStatus::Pending => 'pending',
            default => 'none',
        };

        $thread = Message::query()->where('conversation_id', $conversation->id)->oldest('id')->pluck('body')->all();

        return [
            'message_saved' => Message::query()->whereKey($fanMessage->id)->exists(),
            'reply_status' => $status,
            'reply_text' => $reply?->body,
            'text' => (string) $reply?->body,
            'card' => $share->card_id ?? 'none',
            'route' => $share === null ? null : [
                'origin_country' => $share->origin_country,
                'origin_source' => $share->origin_country_source,
                'shopping_country' => $share->resolved_country,
                'shopping_country_source' => $share->resolved_country_source,
                'marketplace_country' => $share->marketplace_country,
                'url' => $share->destination_url,
                'original_creator_url' => $share->original_creator_url,
            ],
            'offer' => $offer->catalogue_item_id ?? 'none',
            'handoff' => $handoff === null ? null : [
                'reason' => $handoff->reason->value,
                'target' => $handoff->target_role->value,
                'status' => $handoff->status->value,
                'new' => $handoff->trigger_message_id === $fanMessage->id,
            ],
            'context' => $handoff === null ? [] : Message::query()->whereIn('id', $handoff->context_message_ids)->oldest('id')->pluck('body')->all(),
            'generation_outcome' => $generation->outcome->value ?? 'none',
            'ai_replies' => Message::query()->where('origin_fan_message_id', $fanMessage->id)->where('author_type', AuthorType::Ai)->count(),
            'reply_mode' => $conversation->reply_mode->value,
            'thread' => implode("\n", $thread),
            'events' => $this->eventCounts($conversation),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decide(Conversation $conversation, OfferState $decision, int $times): array
    {
        $offer = Offer::query()->where('conversation_id', $conversation->id)->latest('id')->first();

        if ($offer === null) {
            throw new RuntimeException('There is no offer to decide on.');
        }

        $ids = [];
        $conflict = null;

        for ($attempt = 0; $attempt < $times; $attempt++) {
            try {
                $result = $this->offers->decide($offer, $decision);
                $ids[] = $result->id.':'.$result->state->value;
            } catch (ConflictException $e) {
                $conflict = $e->getMessage();
            }
        }

        $offer->refresh();

        return [
            'offer_state' => $offer->state->value,
            'same_result' => count(array_unique($ids)) <= 1,
            'conflict' => $conflict !== null,
            'offers_total' => Offer::query()->where('conversation_id', $conversation->id)->count(),
            'events' => $this->eventCounts($conversation),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function claim(Conversation $conversation, UserRole $role): array
    {
        $open = $this->handoffs->latestOpen($conversation->id, $role);

        if ($open === null) {
            throw new RuntimeException("There is no open request for the {$role->value} to claim.");
        }

        $claimed = $this->handoffs->claim($open, $this->staff($role));

        return ['handoff_status' => $claimed->status->value, 'events' => $this->eventCounts($conversation)];
    }

    /**
     * @return array<string, mixed>
     */
    private function staffReply(Conversation $conversation, string $text): array
    {
        $claimed = Handoff::query()->where('conversation_id', $conversation->id)->whereNotNull('assignee_id')->latest('id')->first();

        if ($claimed === null) {
            throw new RuntimeException('There is no claimed request to answer.');
        }

        $assignee = User::query()->findOrFail($claimed->assignee_id);
        $message = $this->handoffs->reply($claimed, $assignee, $text, true);

        return [
            'author' => $message->author_type->value,
            'linked' => $message->handoff_id === $claimed->id,
            'handoff_status' => $claimed->refresh()->status->value,
            'reply_mode' => $conversation->refresh()->reply_mode->value,
            'text' => $message->author_type->label(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function takeOver(Conversation $conversation, UserRole $role): array
    {
        $this->replyMode->takeOver($conversation, $this->staff($role));

        return ['reply_mode' => $conversation->refresh()->reply_mode->value, 'events' => $this->eventCounts($conversation)];
    }

    private function staff(UserRole $role): User
    {
        return $role === UserRole::Team ? $this->world['team'] : $this->world['creator'];
    }

    private function role(mixed $value): UserRole
    {
        return UserRole::tryFrom($this->text($value)) ?? throw new InvalidArgumentException('A staff step names creator or team.');
    }

    /**
     * @return array<string, int>
     */
    private function eventCounts(Conversation $conversation): array
    {
        return Event::query()
            ->where('conversation_id', $conversation->id)
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type')
            ->map(static fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function liveSnapshot(): array
    {
        $metrics = $this->metrics->forSource(EventSource::Live);

        return [
            'engaged_conversations' => $metrics['engaged_conversations'],
            'handoff_requests' => $metrics['handoff']['requests'],
            'offers_issued' => $metrics['offers']['issued'],
            'offers_accepted' => $metrics['offers']['accepted'],
            'shares' => $metrics['shares']['total'],
            'successful_replies' => $metrics['generation']['successful'],
        ];
    }

    /**
     * @param  array<string, int>  $before
     */
    private function caseChecks(EvalCase $case, array $before): StepResult
    {
        $after = $this->liveSnapshot();
        $delta = array_map(static fn (int $value, int $was): int => $value - $was, $after, $before);
        $delta = array_combine(array_keys($after), $delta);
        $checks = [];

        foreach (is_array($case->expectCase['metrics_delta'] ?? null) ? $case->expectCase['metrics_delta'] : [] as $metric => $expected) {
            $got = $delta[$metric] ?? null;
            $checks[] = new Check("dashboard {$metric} changes by ".Expectations::show($expected), $got === $expected, $got === null ? 'unknown metric' : (string) $got);
        }

        return new StepResult('dashboard', 'Dashboard numbers before and after this case', $checks, array_map(strval(...), $delta));
    }

    /**
     * @param  array<string, mixed>  $observed
     */
    private function judgeInput(EvalCase $case, EvalStep $step, Conversation $conversation, array $observed): JudgeInput
    {
        $messages = Message::query()->where('conversation_id', $conversation->id)->oldest('id')->get();
        $transcript = $messages->map(static fn (Message $message): array => [
            'from' => $message->author_type === AuthorType::Fan ? 'fan' : 'assistant',
            'text' => $message->body,
        ])->all();

        $offerId = $observed['offer'] ?? 'none';
        $offer = is_string($offerId) && $offerId !== 'none' ? $this->catalogue->offer($offerId) : null;
        $card = $observed['card'] ?? 'none';
        $route = is_array($observed['route'] ?? null) ? $observed['route'] : [];

        return new JudgeInput(
            caseTitle: $case->title,
            criteria: $step->judge,
            transcript: array_values($transcript),
            fanMessage: $this->text($step->value),
            reply: $this->text($observed['reply_text'] ?? ''),
            card: $card === 'none' ? null : $this->text($card).' to '.$this->text($route['url'] ?? 'its public destination'),
            offer: $offer === null ? null : "{$offer->title} (price and \"Simulated purchase\" label shown on the card)",
            offerWasAvailable: $offer !== null,
            note: $case->note,
            referenceReply: $case->referenceReply,
        );
    }

    private function describe(EvalStep $step): string
    {
        $value = is_string($step->value) ? $step->value : Expectations::show($step->value);
        $actor = count($this->world['fans'] ?? []) > 1 ? " (fan {$step->fan})" : '';

        return match ($step->verb) {
            'say' => "Fan says{$actor}: \"{$value}\"".($step->defer ? ' (generation left pending)' : ''),
            'drain' => 'Let the pending generation finish',
            'retry' => 'Fan presses Retry',
            'accept_offer' => 'Fan accepts the offer'.(is_int($step->value) && $step->value > 1 ? " {$step->value} times" : ''),
            'decline_offer' => 'Fan declines the offer',
            'claim' => "{$value} claims the open request",
            'staff_reply' => "Staff answers: \"{$value}\"",
            'take_over' => "{$value} takes over the chat",
            default => $step->verb,
        };
    }

    /**
     * @param  array<string, mixed>  $observed
     * @return array<string, string>
     */
    private function display(array $observed): array
    {
        $shown = [];

        foreach (['reply_status', 'reply_text', 'card', 'offer', 'generation_outcome', 'reply_mode', 'offer_state', 'handoff_status', 'author'] as $key) {
            if (array_key_exists($key, $observed) && $observed[$key] !== null) {
                $shown[$key] = Expectations::show($observed[$key]);
            }
        }

        if (is_array($observed['handoff'] ?? null)) {
            $handoff = $observed['handoff'];
            $shown['handoff'] = sprintf('%s to %s, %s', Expectations::show($handoff['reason'] ?? '?'), Expectations::show($handoff['target'] ?? '?'), Expectations::show($handoff['status'] ?? '?'));
        }

        if (is_array($observed['route'] ?? null)) {
            $shown['route'] = Expectations::show($observed['route']);
        }

        return $shown;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : Expectations::text($value);
    }

    private function times(mixed $value): int
    {
        return is_int($value) && $value > 0 ? $value : 1;
    }
}
