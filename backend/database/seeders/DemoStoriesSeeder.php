<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Chat\SettleGeneration;
use App\Domain\Handoff\HandoffService;
use App\Domain\Offer\OfferService;
use App\Domain\Routing\Catalogue;
use App\Domain\Routing\ShareCard;
use App\Enums\AuthorType;
use App\Enums\EventSource;
use App\Enums\EventType;
use App\Enums\GenerationOutcome;
use App\Enums\GenerationStatus;
use App\Enums\HandoffReason;
use App\Enums\OfferState;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Readable request and response stories for fans 3, 4 and 5, run through the real domain services with the clock set back,
 * so statuses, links and events match what a live chat would have produced. Their events are then relabelled source=seeded,
 * which keeps the live dashboard panel at zero. A story that already exists is left alone, so a claimed request never resets.
 */
class DemoStoriesSeeder extends Seeder
{
    private const ID_PREFIX = '5eed0011-0000-4000-8000-00000000';

    private ?Conversation $conversation = null;

    private ?Message $lastFanMessage = null;

    private int $sequence = 0;

    private int $storyNumber = 0;

    public function __construct(
        private readonly HandoffService $handoffs,
        private readonly OfferService $offers,
        private readonly ShareCard $shares,
        private readonly SettleGeneration $settle,
        private readonly Catalogue $catalogue,
    ) {}

    public function run(): void
    {
        $creator = User::query()->where('email', 'nova@demo.test')->firstOrFail();
        $team = User::query()->where('email', 'team@demo.test')->firstOrFail();

        $this->birthdayHello(3, $creator);
        $this->billingDispute(4, $team);
        $this->paidPack(5);
    }

    /**
     * Fan 3: a birthday greeting request the AI hands to Nova, her reply, and later a clip the AI answers with a card.
     */
    private function birthdayHello(int $n, User $creator): void
    {
        if (! $this->begin($n)) {
            return;
        }

        $start = now()->subHours(22);

        $this->fan($start, "My sister Lena's birthday is on Saturday and she's obsessed with your Halloween stream");
        $this->ai($start->copy()->addSeconds(4), 'Aww, happy early birthday to Lena! :3 Is she a big stream-night person?');
        $this->fan($start->copy()->addMinutes(3), 'Could you record a quick hello for her?');
        $handoff = $this->aiHandsOff($start->copy()->addMinutes(3)->addSeconds(5), "I've passed your request to Nova. If you'd like to add anything, like what you want her to say, tell me here.", HandoffReason::CreatorActionRequired);

        $this->claimAndAnswer($handoff, $creator, $start->copy()->addHours(2), 'Hi Lena!! Happy birthday from me, I hope Saturday is full of cake and chaos. Thanks for watching, sending love to you both :3');

        $later = now()->subHours(6);
        $this->fan($later, 'Is there a clip of the balloon moment? She wants to see it again');
        $this->ai($later->copy()->addSeconds(5), "Here's the balloon one, it's a one-minute clip on my Twitch channel!", 'balloon_baby');

        $this->finish();
    }

    /**
     * Fan 4: a billing dispute for the team, answered by Sam, then an AU-routed storefront share that keeps the original US link.
     */
    private function billingDispute(int $n, User $team): void
    {
        if (! $this->begin($n)) {
            return;
        }

        $start = now()->subHours(14);

        $this->fan($start, 'I was charged twice for my membership this month, can someone sort that out?');
        $handoff = $this->aiHandsOff($start->copy()->addSeconds(5), "I'm sorry about the double charge! I can't see billing details, so I've passed this to Nova's team to look into.", HandoffReason::SupportRequired);

        $this->claimAndAnswer($handoff, $team, $start->copy()->addMinutes(45), "Hi, it's Sam from Nova's team. I found the duplicate charge and refunded it. It should show on your statement within 3 to 5 days.");

        $later = now()->subHours(3);
        $this->fan($later, 'Thanks Sam! Where can I shop Nova\'s Amazon storefront from Australia?');
        $this->ai($later->copy()->addSeconds(6), "Here's the Amazon Australia link! Nova's original storefront is on Amazon US, so I've added that one too.", 'amazon_storefront');

        $this->finish();
    }

    /**
     * Fan 5: a paid-pack request, the offer issued and accepted, and the unlock.
     */
    private function paidPack(int $n): void
    {
        if (! $this->begin($n)) {
            return;
        }

        $start = now()->subHours(9);
        $offer = $this->catalogue->offers()[0] ?? null;

        $this->fan($start, 'That clip was fun. Can I try the paid highlights pack?');
        $reply = $this->ai($start->copy()->addSeconds(5), "Yes! The {$offer?->title} is a simulated purchase for this demo, tap the card to take it.", offerId: $offer?->id);

        $issued = $reply->offer;

        if ($issued !== null) {
            $this->at($start->copy()->addMinutes(2), fn () => $this->offers->decide($issued, OfferState::Accepted));
        }

        $this->fan($start->copy()->addMinutes(4), 'Unlocked it, the bingo card is great!');
        $this->ai($start->copy()->addMinutes(4)->addSeconds(5), 'So glad you like it! Three in a row wins, so keep an eye out during the next stream :3');

        $this->finish();
    }

    /**
     * Sets up the fan's conversation. False when the story was already seeded.
     */
    private function begin(int $n): bool
    {
        $this->conversation = Conversation::query()
            ->whereHas('fan', fn ($fans) => $fans->where('email', "fan{$n}@demo.test"))
            ->firstOrFail();

        $this->sequence = 0;
        $this->lastFanMessage = null;
        $this->storyNumber = $n;

        return ! Message::query()->where('conversation_id', $this->conversation->id)->exists();
    }

    private function fan(CarbonInterface $time, string $body): Message
    {
        $conversation = $this->conversation();
        $id = self::ID_PREFIX.sprintf('%02d%02d', $this->storyNumber, ++$this->sequence);

        return $this->lastFanMessage = $this->at($time, function () use ($conversation, $body, $id): Message {
            $message = Message::query()->create([
                'conversation_id' => $conversation->id,
                'author_type' => AuthorType::Fan,
                'author_id' => $conversation->fan_id,
                'body' => $body,
                'client_request_id' => $id,
            ]);

            Event::record(EventType::FanMessage, "fan_message:{$message->id}", $conversation->id, ['message_id' => $message->id]);

            Generation::query()->create([
                'conversation_id' => $conversation->id,
                'fan_message_id' => $message->id,
                'attempt' => 1,
                'status' => GenerationStatus::Pending,
                'provider_mode' => 'stub',
                'model' => 'stub',
                'persona_version' => (string) config('persona.'.(string) config('ai.persona').'.version'),
                'started_at' => now(),
            ]);

            return $message;
        });
    }

    /**
     * The AI's answer to the last fan message, with an optional link card or offer, as the publish step would save it.
     */
    private function ai(CarbonInterface $time, string $body, ?string $cardId = null, ?string $offerId = null, ?HandoffReason $handoff = null): Message
    {
        $conversation = $this->conversation();
        $fanMessage = $this->lastFanMessage ?? throw new \LogicException('An AI reply needs a fan message first.');

        return $this->at($time, function () use ($conversation, $fanMessage, $body, $cardId, $offerId, $handoff): Message {
            return DB::transaction(function () use ($conversation, $fanMessage, $body, $cardId, $offerId, $handoff): Message {
                Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

                $message = Message::query()->create([
                    'conversation_id' => $conversation->id,
                    'author_type' => AuthorType::Ai,
                    'body' => $body,
                    'origin_fan_message_id' => $fanMessage->id,
                ]);

                if ($cardId !== null) {
                    $this->shares->handle($conversation, $message, $cardId);
                }

                if ($handoff !== null) {
                    $request = $this->handoffs->queue($conversation, $fanMessage, $handoff);
                    $message->update(['handoff_id' => $request->id]);
                }

                if ($offerId !== null) {
                    $this->offers->issue($conversation, $fanMessage, $message, $offerId);
                }

                $generation = Generation::query()->where('fan_message_id', $fanMessage->id)->firstOrFail();
                $this->settle->handle($generation, GenerationStatus::Published, GenerationOutcome::Published);

                return $message;
            });
        });
    }

    private function aiHandsOff(CarbonInterface $time, string $body, HandoffReason $reason): Handoff
    {
        $message = $this->ai($time, $body, handoff: $reason);

        return Handoff::query()->findOrFail($message->handoff_id);
    }

    private function claimAndAnswer(Handoff $handoff, User $assignee, CarbonInterface $claimedAt, string $reply): void
    {
        $this->at($claimedAt, fn () => $this->handoffs->claim($handoff, $assignee));
        $this->at($claimedAt->copy()->addMinutes(4), fn () => $this->handoffs->reply($handoff, $assignee, $reply, true));
    }

    private function finish(): void
    {
        Event::query()->where('conversation_id', $this->conversation()->id)->where('source', EventSource::Live->value)->update(['source' => EventSource::Seeded->value]);
    }

    private function conversation(): Conversation
    {
        return $this->conversation ?? throw new \LogicException('No story is in progress.');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function at(CarbonInterface $time, callable $callback): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow($time);

        try {
            return $callback();
        } finally {
            Carbon::setTestNow($previous);
        }
    }
}
