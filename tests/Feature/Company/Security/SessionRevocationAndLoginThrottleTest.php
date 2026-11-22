<?php

use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\Security\SecurityReviewService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function insertSession(string $id, User $user): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.7',
        'user_agent' => 'test',
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);
}

beforeEach(function () {
    setPermissionsTeamId(0);

    foreach (['view-audit-logs', 'roles.manage'] as $name) {
        Permission::findOrCreate($name, 'web');
    }

    $this->manager = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $this->manager->givePermissionTo(['view-audit-logs', 'roles.manage']);

    $this->reviewer = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $this->reviewer->givePermissionTo('view-audit-logs');
});

it('ends another company user session and records who did it', function () {
    $colleague = User::factory()->create(['user_type' => UserType::CompanyUser]);
    insertSession('colleague-session-id', $colleague);
    $reference = SecurityReviewService::sessionReference('colleague-session-id');

    $this->actingAs($this->manager)
        ->post(route('company.security.sessions.revoke', $reference))
        ->assertRedirect();

    expect(DB::table('sessions')->where('id', 'colleague-session-id')->exists())->toBeFalse();

    $entry = SecurityAuditLog::where('event', 'session.revoked')->sole();
    expect($entry->actor_user_id)->toBe($this->manager->id)
        ->and($entry->subject_id)->toBe($colleague->id);
});

it('refuses a user who can read the audit but not manage roles', function () {
    insertSession('colleague-session-id', $this->manager);

    $this->actingAs($this->reviewer)
        ->post(route('company.security.sessions.revoke', SecurityReviewService::sessionReference('colleague-session-id')))
        ->assertForbidden();

    expect(DB::table('sessions')->where('id', 'colleague-session-id')->exists())->toBeTrue();
});

it('neither lists nor ends a clinic user session', function () {
    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);
    insertSession('clinic-session-id', $clinicUser);

    $rows = app(SecurityReviewService::class)->sessions();

    expect($rows['rows'])->toHaveCount(0)->and($rows['total'])->toBe(0);

    $this->actingAs($this->manager)
        ->post(route('company.security.sessions.revoke', SecurityReviewService::sessionReference('clinic-session-id')))
        ->assertRedirect();

    expect(DB::table('sessions')->where('id', 'clinic-session-id')->exists())->toBeTrue()
        ->and(SecurityAuditLog::where('event', 'session.revoked')->count())->toBe(0);
});

it('will not end the session of the person asking', function () {
    insertSession('my-session-id', $this->manager);

    $result = app(SecurityReviewService::class)->revokeSession(
        SecurityReviewService::sessionReference('my-session-id'),
        'my-session-id',
    );

    expect($result)->toBe('current')
        ->and(DB::table('sessions')->where('id', 'my-session-id')->exists())->toBeTrue();
});

it('says missing for a reference that matches nothing', function () {
    expect(app(SecurityReviewService::class)->revokeSession('abcdef123456', 'whatever'))->toBe('missing');
});

it('throttles repeated wrong passwords for one company account', function () {
    RateLimiter::clear('company-login:'.'nobody@example.com|127.0.0.1');

    foreach (range(1, 5) as $attempt) {
        $this->post(route('company.login'), ['email' => 'nobody@example.com', 'password' => 'wrong'])
            ->assertStatus(302);
    }

    $this->post(route('company.login'), ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertStatus(429);
});
