<?php

declare(strict_types=1);

use App\Models\Conversation;
use App\Models\Event;
use App\Models\Generation;
use App\Models\Message;
use App\Models\User;

use function Pest\Laravel\actingAs;

it('forbids staff from starting, retrying or resuming a fan conversation, and creates nothing', function (string $role, string $method, string $path) {
    $world = chatWorld();
    $conversations = Conversation::query()->count();
    $path = str_replace('{id}', (string) $world['conversation']->id, $path);

    $user = $world[$role];
    assert($user instanceof User);

    actingAs($user)->postJson($path)->assertForbidden();

    expect(Conversation::query()->count())->toBe($conversations)
        ->and(Message::query()->count())->toBe(0)
        ->and(Generation::query()->count())->toBe(0)
        ->and(Event::query()->count())->toBe(0);
})->with(['creator', 'team'])->with([
    'start' => ['post', '/api/conversations'],
    'retry' => ['post', '/api/threads/{id}/retry'],
    'resume-ai' => ['post', '/api/threads/{id}/resume-ai'],
]);
