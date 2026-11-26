<?php

declare(strict_types=1);

use App\Enums\HandoffReason;
use App\Enums\HandoffStatus;
use App\Enums\UserRole;

it('maps every reason code to its target role', function (HandoffReason $reason, UserRole $role) {
    expect($reason->targetRole())->toBe($role);
})->with([
    [HandoffReason::CreatorActionRequired, UserRole::Creator],
    [HandoffReason::CreatorInputRequired, UserRole::Creator],
    [HandoffReason::ExplicitCreatorRequest, UserRole::Creator],
    [HandoffReason::SupportRequired, UserRole::Team],
]);

it('allows exactly four reason codes', function () {
    expect(array_column(HandoffReason::cases(), 'value'))->toBe([
        'creator_action_required',
        'creator_input_required',
        'explicit_creator_request',
        'support_required',
    ]);
});

it('words the status for the fan from the recorded state only', function () {
    expect(HandoffStatus::Queued->fanLabel(UserRole::Creator, null))->toBe('Waiting for Nova')
        ->and(HandoffStatus::Claimed->fanLabel(UserRole::Team, 'Sam'))->toBe("Sam from Nova's team is on it")
        ->and(HandoffStatus::Answered->fanLabel(UserRole::Creator, null))->toBe('Answered by Nova')
        ->and(HandoffStatus::Answered->isOpen())->toBeFalse()
        ->and(HandoffStatus::Claimed->isOpen())->toBeTrue();
});
