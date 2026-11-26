<?php

declare(strict_types=1);

use App\Enums\HandoffStatus;
use App\Enums\OfferState;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\Offer;
use App\Models\PublicLinkShare;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

function fan2ConversationId(): int
{
    return User::query()->where('email', 'fan2@demo.test')->firstOrFail()->conversations()->firstOrFail()->id;
}

/**
 * @param  array<int, array{status: string, conversation: array{fan_name: string}}>  $items
 * @return array<string, string>
 */
function inboxStatuses(array $items): array
{
    return array_column(array_map(fn (array $item) => [$item['conversation']['fan_name'], $item['status']], $items), 1, 0);
}

/**
 * @return list<Message>
 */
function storyThread(string $email): array
{
    $fan = User::query()->where('email', $email)->firstOrFail();

    $rows = Message::query()->with(['handoff.assignee', 'linkShare', 'offer'])->where('conversation_id', $fan->conversations()->firstOrFail()->id)->oldest('id')->get()->all();

    return array_values($rows);
}

it('seeds Nova, five fans, one team member and labelled country fixtures', function () {
    seed(DatabaseSeeder::class);

    expect(User::query()->where('role', UserRole::Creator)->count())->toBe(1)
        ->and(User::query()->where('role', UserRole::Fan)->count())->toBe(5)
        ->and(User::query()->where('role', UserRole::Team)->count())->toBe(1)
        ->and(Conversation::query()->pluck('origin_country_source')->unique()->all())->toBe(['demo_fixture'])
        ->and(Conversation::query()->orderBy('id')->pluck('origin_country')->all())->toBe(['US', 'AU', 'US', 'AU', 'US']);
});

it('can be seeded repeatedly without duplicating anything or changing passwords', function () {
    $counts = fn () => [User::query()->count(), Conversation::query()->count(), Message::query()->count(), Generation::query()->count(), Handoff::query()->count(), Offer::query()->count(), Event::query()->count(), PublicLinkShare::query()->count()];

    seed(DatabaseSeeder::class);
    $first = $counts();
    seed(DatabaseSeeder::class);

    expect($first)->toMatchArray([7, 5, 20, 7, 3, 1])->and($counts())->toBe($first);
    expect(Auth::validate(['email' => 'fan1@demo.test', 'password' => DemoSeeder::PASSWORD]))->toBeTrue()
        ->and(Auth::validate(['email' => 'fan5@demo.test', 'password' => DemoSeeder::PASSWORD]))->toBeTrue();
});

it("seeds a greeting request that has waited two hours in fan 2's thread, shown in Nova's inbox", function () {
    seed(DatabaseSeeder::class);

    $fanTwo = User::query()->where('email', 'fan2@demo.test')->firstOrFail();
    $thread = Message::query()->whereIn('conversation_id', $fanTwo->conversations()->pluck('id'))->oldest('id')->get();
    $handoff = Handoff::query()->where('conversation_id', fan2ConversationId())->sole();

    expect($thread->pluck('author_type.value')->all())->toBe(['fan', 'ai', 'fan', 'ai'])
        ->and($thread->firstOrFail()->created_at?->diffInMinutes(now()))->toBeGreaterThan(119)->toBeLessThan(121)
        ->and($handoff->status)->toBe(HandoffStatus::Queued)
        ->and($handoff->reason->value)->toBe('creator_action_required')
        ->and($handoff->conversation_id)->toBe($thread->firstOrFail()->conversation_id)
        ->and($handoff->queued_at->diffInMinutes(now()))->toBeGreaterThan(116)->toBeLessThan(120)
        ->and($handoff->context_message_ids)->toBe($thread->take(3)->pluck('id')->all());

    $creator = User::query()->where('email', 'nova@demo.test')->firstOrFail();
    $inbox = actingAs($creator)->getJson('/api/inbox')->assertOk();

    $queued = $inbox->json('data.0');

    expect($queued['conversation']['fan_name'])->toBe('Demo Fan Two')
        ->and($queued['question'])->toBe('Could you record a quick hello for her?')
        ->and($queued['status'])->toBe('queued');
});

it('leaves fan 1 with an empty thread and its single offer slot', function () {
    Queue::fake();
    seed(DatabaseSeeder::class);

    $fanOne = User::query()->where('email', 'fan1@demo.test')->firstOrFail();
    $conversation = $fanOne->conversations()->firstOrFail();

    expect(Message::query()->where('conversation_id', $conversation->id)->count())->toBe(0);

    fanSays($fanOne, $conversation, 'That clip was fun. Can I try the paid highlights pack?')->assertCreated();
    drainGenerations();

    expect(Offer::query()->where('conversation_id', $conversation->id)->count())->toBe(1);
});

it('re-anchors a request nobody has touched to two hours ago and leaves a claimed one alone', function () {
    seed(DatabaseSeeder::class);
    Handoff::query()->where('conversation_id', fan2ConversationId())->sole()->update(['queued_at' => now()->subDays(2)]);
    Message::query()->where('conversation_id', fan2ConversationId())->update(['created_at' => now()->subDays(2)]);

    seed(DatabaseSeeder::class);

    expect(Message::query()->count())->toBe(20)
        ->and(Handoff::query()->count())->toBe(3)
        ->and(Handoff::query()->where('conversation_id', fan2ConversationId())->sole()->queued_at->diffInMinutes(now()))->toBeLessThan(120);

    $claimedAt = now()->subDay();
    Handoff::query()->where('conversation_id', fan2ConversationId())->sole()->update(['status' => HandoffStatus::Claimed, 'claimed_at' => $claimedAt, 'queued_at' => $claimedAt]);

    seed(DatabaseSeeder::class);

    expect(Message::query()->count())->toBe(20)
        ->and(Handoff::query()->count())->toBe(3)
        ->and(Handoff::query()->where('conversation_id', fan2ConversationId())->sole()->queued_at->diffInHours(now()))->toBeGreaterThanOrEqual(23);
});

it('seeds fan 3 with a birthday request that Nova answered, then a clip card from the AI', function () {
    seed(DatabaseSeeder::class);

    $thread = storyThread('fan3@demo.test');
    $handoff = $thread[3]->handoff()->with('assignee')->firstOrFail();

    expect(array_map(fn (Message $m) => $m->author_type->value, $thread))->toBe(['fan', 'ai', 'fan', 'ai', 'creator', 'fan', 'ai'])
        ->and($thread[2]->body)->toBe('Could you record a quick hello for her?')
        ->and($handoff->reason->value)->toBe('creator_action_required')
        ->and($handoff->status)->toBe(HandoffStatus::Answered)
        ->and($handoff->assignee?->email)->toBe('nova@demo.test')
        ->and($thread[2]->handoff_id)->toBe($handoff->id)
        ->and($thread[4]->handoff_id)->toBe($handoff->id)
        ->and($thread[4]->author_id)->toBe($handoff->assignee_id)
        ->and($thread[6]->linkShare?->card_id)->toBe('balloon_baby')
        ->and($thread[0]->created_at?->diffInHours(now()))->toBeGreaterThan(20)
        ->and($thread[count($thread) - 1]->created_at?->diffInHours(now()))->toBeLessThan(7);
});

it('seeds fan 4 with a billing dispute answered by Sam, then an AU storefront card that keeps the US link', function () {
    seed(DatabaseSeeder::class);

    $thread = storyThread('fan4@demo.test');
    $handoff = $thread[1]->handoff()->with('assignee')->firstOrFail();
    $share = $thread[4]->linkShare;

    expect(array_map(fn (Message $m) => $m->author_type->value, $thread))->toBe(['fan', 'ai', 'team', 'fan', 'ai'])
        ->and($handoff->reason->value)->toBe('support_required')
        ->and($handoff->target_role)->toBe(UserRole::Team)
        ->and($handoff->status)->toBe(HandoffStatus::Answered)
        ->and($handoff->assignee?->name)->toBe('Sam')
        ->and($thread[2]->handoff_id)->toBe($handoff->id)
        ->and($share?->card_id)->toBe('amazon_storefront')
        ->and($share?->marketplace_country)->toBe('AU')
        ->and($share?->original_creator_url)->toBe('https://www.amazon.com/shop/nova-demo');

    $fan = User::query()->where('email', 'fan4@demo.test')->firstOrFail();
    actingAs($fan)->getJson('/api/threads/'.$thread[0]->conversation_id)->assertOk()
        ->assertJsonPath('data.messages.2.author_label', "Nova's team")
        ->assertJsonPath('data.messages.2.author_name', 'Sam');
});

it('seeds fan 5 with an accepted paid-pack offer and the unlock', function () {
    seed(DatabaseSeeder::class);

    $thread = storyThread('fan5@demo.test');
    $offer = $thread[1]->offer;

    expect(array_map(fn (Message $message) => $message->author_type->value, $thread))->toBe(['fan', 'ai', 'fan', 'ai'])
        ->and($offer?->state)->toBe(OfferState::Accepted)
        ->and($offer?->decided_at)->not->toBeNull();

    $fan = User::query()->where('email', 'fan5@demo.test')->firstOrFail();
    actingAs($fan)->getJson('/api/threads/'.$thread[0]->conversation_id)->assertOk()
        ->assertJsonPath('data.offer.state', 'accepted')
        ->assertJsonPath('data.offer.unlock.title', 'Stream night bingo');
});

it('stores the stories with stub generations and shows the waiting and the answered requests in the inboxes', function () {
    seed(DatabaseSeeder::class);

    expect(Generation::query()->pluck('provider_mode')->unique()->all())->toBe(['stub'])
        ->and(Generation::query()->where('status', '!=', 'published')->count())->toBe(0);

    $creator = User::query()->where('email', 'nova@demo.test')->firstOrFail();
    $inbox = actingAs($creator)->getJson('/api/inbox')->assertOk()->json('data');

    expect(inboxStatuses($inbox))->toBe(['Demo Fan Two' => 'queued', 'Demo Fan Three' => 'answered']);

    $team = User::query()->where('email', 'team@demo.test')->firstOrFail();
    $teamInbox = actingAs($team)->getJson('/api/inbox')->assertOk()->json('data');

    expect(inboxStatuses($teamInbox))->toBe(['Demo Fan Four' => 'answered']);
});

it('records every story event as seeded, so the live panel starts at zero and the seeded panel covers the stories', function () {
    seed(DatabaseSeeder::class);

    expect(Event::query()->where('source', 'live')->count())->toBe(0)
        ->and(Event::query()->where('source', 'seeded')->whereNotNull('conversation_id')->distinct()->count('conversation_id'))->toBe(4);

    $creator = User::query()->where('email', 'nova@demo.test')->firstOrFail();
    $metrics = actingAs($creator)->getJson('/api/metrics')->assertOk();

    expect($metrics->json('data.sources.0.metrics.events'))->toBe(0)
        ->and($metrics->json('data.sources.1.metrics.offers.accepted'))->toBe(3)
        ->and($metrics->json('data.sources.1.metrics.engaged_conversations'))->toBe(14);
});
