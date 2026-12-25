<?php

use App\Jobs\NudgeStalledOwnerSetupJob;
use App\Models\Clinic;
use App\Models\ClinicOwnerInvitation;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\OwnerInvitationStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function inviteSentDaysAgo(int $days, OwnerInvitationStatus $status = OwnerInvitationStatus::Sent, bool $withOwner = true): Organization
{
    $manager = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $organization = Organization::factory()->customer()->create(['assigned_user_id' => $withOwner ? $manager->id : null]);
    $clinic = Clinic::factory()->create(['organization_id' => $organization->id]);

    ClinicOwnerInvitation::withoutGlobalScopes()->create([
        'clinic_id' => $clinic->id,
        'user_id' => User::factory()->create()->id,
        'email' => 'owner@example.test',
        'token_hash' => hash('sha256', (string) $organization->id),
        'status' => $status,
        'sent_at' => now()->subDays($days),
        'expires_at' => now()->addDays(10),
        'accepted_at' => $status === OwnerInvitationStatus::Accepted ? now() : null,
    ]);

    return $organization;
}

it('raises one follow-up for the account manager when the owner has not set up after three days', function () {
    $stalled = inviteSentDaysAgo(4);

    (new NudgeStalledOwnerSetupJob)->handle();
    (new NudgeStalledOwnerSetupJob)->handle();

    $tasks = Task::where('taskable_id', $stalled->id)->get();

    expect($tasks)->toHaveCount(1)
        ->and($tasks->first()->title)->toBe(NudgeStalledOwnerSetupJob::TITLE)
        ->and($tasks->first()->assigned_user_id)->toBe($stalled->assigned_user_id);
});

it('leaves alone a link that is fresh, one that was accepted, and an account nobody looks after', function () {
    inviteSentDaysAgo(1);
    inviteSentDaysAgo(9, OwnerInvitationStatus::Accepted);
    inviteSentDaysAgo(9, withOwner: false);

    (new NudgeStalledOwnerSetupJob)->handle();

    expect(Task::count())->toBe(0);
});
