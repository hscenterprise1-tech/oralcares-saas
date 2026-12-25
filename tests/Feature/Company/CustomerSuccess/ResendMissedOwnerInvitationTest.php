<?php

use App\Jobs\ResendMissedOwnerInvitationJob;
use App\Models\Clinic;
use App\Models\ClinicOwnerInvitation;
use App\Models\User;
use App\OwnerInvitationStatus;
use App\Services\Onboarding\OwnerInvitationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function invitationSent(int $daysAgo, array $over = []): ClinicOwnerInvitation
{
    $clinic = Clinic::factory()->create();
    $owner = User::factory()->create(['email' => 'owner'.$clinic->id.'@example.test']);

    return ClinicOwnerInvitation::withoutGlobalScopes()->create($over + [
        'clinic_id' => $clinic->id,
        'user_id' => $owner->id,
        'email' => $owner->email,
        'token_hash' => hash('sha256', 'first'.$clinic->id),
        'status' => OwnerInvitationStatus::Sent,
        'send_count' => 1,
        'sent_at' => now()->subDays($daysAgo),
        'expires_at' => now()->addDays(5),
    ]);
}

it('sends the setup link once more when the owner has not opened it in two days', function () {
    Mail::fake();
    $missed = invitationSent(3);

    (new ResendMissedOwnerInvitationJob)->handle(app(OwnerInvitationService::class));
    (new ResendMissedOwnerInvitationJob)->handle(app(OwnerInvitationService::class));

    expect($missed->fresh()->send_count)->toBe(2);
});

it('leaves alone a fresh link, one that was opened, one already sent twice, and one that has expired', function () {
    Mail::fake();
    $fresh = invitationSent(1);
    $opened = invitationSent(3, ['status' => OwnerInvitationStatus::Opened, 'opened_at' => now()->subDay()]);
    $twice = invitationSent(3, ['send_count' => 2]);
    $expired = invitationSent(9, ['expires_at' => now()->subDay()]);

    (new ResendMissedOwnerInvitationJob)->handle(app(OwnerInvitationService::class));

    expect($fresh->fresh()->send_count)->toBe(1)
        ->and($opened->fresh()->send_count)->toBe(1)
        ->and($twice->fresh()->send_count)->toBe(2)
        ->and($expired->fresh()->send_count)->toBe(1);
});
