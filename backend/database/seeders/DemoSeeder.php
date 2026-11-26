<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AuthorType;
use App\Enums\EventSource;
use App\Enums\EventType;
use App\Enums\HandoffReason;
use App\Enums\HandoffStatus;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Handoff;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public const PASSWORD = 'demo-password';

    /**
     * Seconds after "two hours ago". Each turn has a fixed id so a re-run finds it again.
     *
     * @var list<array{id: string, from: string, at: int, body: string}>
     */
    private const WAITING_THREAD = [
        ['id' => '5eed0009-0000-4000-8000-000000000001', 'from' => 'fan', 'at' => 0, 'body' => "Mia's birthday is on Friday and she loves your Halloween stream"],
        ['id' => '5eed0009-0000-4000-8000-000000000002', 'from' => 'ai', 'at' => 4, 'body' => 'Aww, happy early birthday to Mia! :3 Anything special planned?'],
        ['id' => '5eed0009-0000-4000-8000-000000000003', 'from' => 'fan', 'at' => 95, 'body' => 'Could you record a quick hello for her?'],
        ['id' => '5eed0009-0000-4000-8000-000000000004', 'from' => 'ai', 'at' => 99, 'body' => "I've passed your request to Nova. If you'd like to add anything, like what you want her to say, tell me here."],
    ];

    public function run(): void
    {
        $creator = $this->user('Nova', 'nova', 'nova@demo.test', UserRole::Creator);
        $this->user('Sam', 'sam', 'team@demo.test', UserRole::Team);

        $this->fanWithConversation($creator, 'Demo Fan One', 'demofan1', 'fan1@demo.test', 'US');
        $fanTwo = $this->fanWithConversation($creator, 'Demo Fan Two', 'demofan2', 'fan2@demo.test', 'AU');

        $this->waitingGreetingRequest($fanTwo);

        $this->fanWithConversation($creator, 'Demo Fan Three', 'demofan3', 'fan3@demo.test', 'US');
        $this->fanWithConversation($creator, 'Demo Fan Four', 'demofan4', 'fan4@demo.test', 'AU');
        $this->fanWithConversation($creator, 'Demo Fan Five', 'demofan5', 'fan5@demo.test', 'US');

        $this->call(DemoStoriesSeeder::class);
        $this->call(SeededEventsSeeder::class);
    }

    private function user(string $name, string $handle, string $email, UserRole $role): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'handle' => $handle, 'password' => self::PASSWORD, 'role' => $role],
        );

        if ($user->name !== $name || $user->handle !== $handle) {
            $user->update(['name' => $name, 'handle' => $handle]);
        }

        return $user;
    }

    private function fanWithConversation(User $creator, string $name, string $handle, string $email, string $country): Conversation
    {
        $fan = $this->user($name, $handle, $email, UserRole::Fan);

        return Conversation::query()->firstOrCreate(
            ['fan_id' => $fan->id, 'creator_id' => $creator->id],
            [
                'locale' => 'en-US',
                'origin_country' => $country,
                'origin_country_source' => 'demo_fixture',
            ],
        );
    }

    /**
     * The waiting-chat starting point: a greeting request that has been waiting for Nova for two hours. Fan 2's thread carries it,
     * so fan 1 keeps the single offer slot for the live purchase. While the request is still queued every run moves it back to
     * "two hours ago", so the wait stays true however long the stack has been up. Once Nova acts on it, it is left alone.
     */
    private function waitingGreetingRequest(Conversation $conversation): void
    {
        $trigger = $this->message($conversation, 2);
        $handoff = $trigger === null ? null : Handoff::query()->where('trigger_message_id', $trigger->id)->first();

        if ($handoff !== null && $handoff->status !== HandoffStatus::Queued) {
            return;
        }

        $anchor = now()->subHours(2);
        $messages = [];
        $previous = null;

        foreach (self::WAITING_THREAD as $n => $turn) {
            $at = $anchor->copy()->addSeconds($turn['at']);
            $author = $turn['from'] === 'fan' ? ['author_type' => AuthorType::Fan, 'author_id' => $conversation->fan_id] : ['author_type' => AuthorType::Ai];

            $message = Message::query()->firstOrNew(['conversation_id' => $conversation->id, 'client_request_id' => $turn['id']]);
            $message->forceFill([
                ...$author,
                'body' => $turn['body'],
                'origin_fan_message_id' => $turn['from'] === 'ai' ? $previous?->id : null,
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();

            $messages[$n] = $previous = $message;
        }

        $handoff ??= new Handoff([
            'conversation_id' => $conversation->id,
            'trigger_message_id' => $messages[2]->id,
            'context_message_ids' => [$messages[0]->id, $messages[1]->id, $messages[2]->id],
            'reason' => HandoffReason::CreatorActionRequired,
            'target_role' => UserRole::Creator,
            'status' => HandoffStatus::Queued,
        ]);
        $handoff->forceFill(['queued_at' => $anchor->copy()->addSeconds(self::WAITING_THREAD[2]['at'])])->save();

        $messages[2]->forceFill(['handoff_id' => $handoff->id])->save();
        $messages[3]->forceFill(['handoff_id' => $handoff->id])->save();

        $this->recordEvents($conversation, $handoff, $messages);
    }

    /**
     * The same facts a live chat would have recorded, as seeded events at the backdated times. Keys are fixed, so a re-run adds nothing.
     *
     * @param  array<int, Message>  $messages
     */
    private function recordEvents(Conversation $conversation, Handoff $handoff, array $messages): void
    {
        $key = "seeded:fan2:{$conversation->id}";

        foreach ([0, 2] as $n) {
            Event::record(EventType::FanMessage, "{$key}:fan-message-{$n}", $conversation->id, [], EventSource::Seeded, $messages[$n]->created_at);
        }

        foreach ([0, 2] as $n) {
            Event::record(EventType::GenerationOutcome, "{$key}:generation-{$n}", $conversation->id, [
                'outcome' => 'published',
                'latency_ms' => self::WAITING_THREAD[$n + 1]['at'] * 1000 - self::WAITING_THREAD[$n]['at'] * 1000,
                'provider_mode' => 'stub',
                'model' => 'stub',
            ], EventSource::Seeded, $messages[$n + 1]->created_at);
        }

        Event::record(EventType::HandoffQueued, "{$key}:handoff", $conversation->id, [
            'handoff_id' => $handoff->id,
            'reason' => $handoff->reason->value,
            'target_role' => $handoff->target_role->value,
        ], EventSource::Seeded, $handoff->queued_at);
    }

    private function message(Conversation $conversation, int $turn): ?Message
    {
        return Message::query()->where('conversation_id', $conversation->id)->where('client_request_id', self::WAITING_THREAD[$turn]['id'])->first();
    }
}
