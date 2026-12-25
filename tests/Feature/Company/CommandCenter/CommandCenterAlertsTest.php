<?php

declare(strict_types=1);

use App\Models\Clinic;
use App\Models\ClinicProvisioningRun;
use App\Models\CompanyEmployee;
use App\Models\Organization;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\CommandCenter\ActivityFeedService;
use App\Services\CommandCenter\AlertsService;
use App\Services\CommandCenter\CommandCenterAccess;
use App\Services\Security\SecurityAudit;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/*
 * Alerts are derived from the blocks the viewer can see; what people do with them is written to the append-only
 * security trail and is the only state there is. These tests cover both: the conditions that raise an alert (from
 * crafted blocks, so each is deterministic), and the whole acknowledge / assign / resolve / reopen life of a real one
 * through the routes, including the audit rows, the hash chain and the refusals.
 */
beforeEach(function () {
    $this->provider = Organization::factory()->provider()->create();
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id, 'name' => 'Asha Verma']);
    $this->alerts = app(AlertsService::class);
});

function ccFailedRun(array $extra = []): ClinicProvisioningRun
{
    return ClinicProvisioningRun::create(array_merge([
        'idempotency_key' => 'run-'.fake()->unique()->numerify('####'), 'source' => 'deal_won', 'status' => 'failed',
        'current_stage' => 'owner_invitation', 'attempts' => 3, 'last_error' => "Mail server refused the invitation\nstack trace follows", 'finished_at' => now()->subHour(),
    ], $extra));
}

function ccRefs(array $blocks): array
{
    return array_column(app(AlertsService::class)->derive($blocks), 'ref');
}

function ccCenterAlerts(User $user): array
{
    $response = test()->actingAs($user)->get(route('company.command-center.index'));

    return $response->viewData('page')['props']['commandCenter']['alerts'];
}

it('raises the alerts the blocks describe and nothing for a block that was withheld', function () {
    $blocks = [
        'overview' => [
            'receivables' => ['late' => 2, 'late_amount' => 18000.0, 'ageing' => [['value' => 0], ['value' => 0], ['value' => 7000.0]]],
            'subscriptions' => ['renewals_due' => ['d30' => 3, 'd60' => 4, 'd90' => 5], 'past_end_date' => 1, 'may_leave' => 2],
        ],
        'operations' => ['trials' => ['ending_soon' => 2], 'entitlements' => ['seats_over' => 1, 'branches_over' => 0], 'customer_health' => ['accounts' => 4, 'snapshot_is_stale' => true]],
        'health' => ['checks' => [], 'incidents' => ['refused_actions' => 12]],
        'approvals' => ['total' => 2, 'items' => []],
    ];

    expect(ccRefs($blocks))->toEqualCanonicalizing([
        'payments.late_bills', 'payments.over_60_days', 'renewals.due_30', 'business.past_end_date', 'business.may_leave', 'renewals.trials_ending',
        'operations.over_entitlement', 'operations.snapshot_stale', 'security.refused_actions', 'approvals.pending',
    ]);

    expect(ccRefs(['overview' => ['receivables' => null, 'subscriptions' => null], 'operations' => ['trials' => null], 'health' => ['checks' => []], 'approvals' => ['total' => 0]]))->toBe([]);
});

it('raises one alert per failed provisioning run, with the first line of the error only', function () {
    $run = ccFailedRun();
    $worklist = [['id' => $run->id, 'organization' => 'Alpha Dental', 'stage' => 'owner_invitation', 'attempts' => 3, 'error' => 'Mail server refused the invitation', 'failed_at' => $run->finished_at->toIso8601String(), 'href' => '/x']];

    $alert = $this->alerts->derive(['operations' => ['provisioning' => ['worklist' => $worklist]]])[0];

    expect($alert['ref'])->toBe('provisioning.run:'.$run->id)->and($alert['severity'])->toBe('critical')
        ->and($alert['title'])->toBe('Provisioning failed for Alpha Dental')->and($alert['detail'])->not->toContain('stack trace');
});

it('turns a health check into an alert only when it is amber or red, never for unavailable', function () {
    $checks = [
        ['key' => 'queue', 'label' => 'Queue backlog', 'status' => 'warning', 'summary' => '120 waiting'],
        ['key' => 'database', 'label' => 'Database', 'status' => 'critical', 'summary' => 'down'],
        ['key' => 'scheduler', 'label' => 'Scheduler', 'status' => 'unavailable', 'summary' => 'no heartbeat'],
        ['key' => 'storage', 'label' => 'Storage', 'status' => 'healthy', 'summary' => 'fine'],
        ['key' => 'whatsapp', 'label' => 'WhatsApp provider', 'status' => 'warning', 'summary' => 'quiet'],
    ];

    $alerts = collect($this->alerts->derive(['health' => ['checks' => $checks, 'incidents' => null]]))->keyBy('ref');

    expect($alerts->keys()->all())->toBe(['system.queue', 'system.database', 'system.whatsapp'])
        ->and($alerts['system.database']['severity'])->toBe('critical')
        ->and($alerts['system.whatsapp']['category'])->toBe('integrations')
        ->and($alerts['system.queue']['category'])->toBe('operations');
});

it('makes the approvals alert a warning once a request has waited too long', function () {
    $item = fn (int $days) => ['requested_at' => now()->subDays($days)->toIso8601String()];

    $fresh = $this->alerts->derive(['approvals' => ['total' => 1, 'items' => [$item(1)]]])[0];
    $aged = $this->alerts->derive(['approvals' => ['total' => 1, 'items' => [$item(AlertsService::APPROVAL_AGED_DAYS + 1)]]])[0];

    expect($fresh['severity'])->toBe('info')->and($aged['severity'])->toBe('warning');
});

it('carries an alert from open through acknowledged, assigned and resolved, and records each step', function () {
    $run = ccFailedRun();
    $ref = 'provisioning.run:'.$run->id;
    $colleague = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id, 'name' => 'Ravi Menon']);
    CompanyEmployee::factory()->create(['user_id' => $colleague->id, 'employment_status' => 'active']);

    $find = fn () => collect(ccCenterAlerts($this->admin)['active'])->firstWhere('ref', $ref);

    expect($find()['state'])->toBe('open');

    $this->actingAs($this->admin)->post(route('company.command-center.alerts.acknowledge'), ['ref' => $ref, 'note' => 'Looking at it'])->assertSessionHasNoErrors();
    expect($find()['state'])->toBe('acknowledged')->and($find()['acknowledged']['by'])->toBe('Asha Verma');

    $this->actingAs($this->admin)->post(route('company.command-center.alerts.assign'), ['ref' => $ref, 'assignee_id' => $colleague->id, 'note' => 'Please retry the invite'])->assertSessionHasNoErrors();
    expect($find()['owner']['name'])->toBe('Ravi Menon');

    $this->actingAs($this->admin)->post(route('company.command-center.alerts.resolve'), ['ref' => $ref, 'note' => 'Mail host was down, retried'])->assertSessionHasNoErrors();
    expect($find())->toBeNull();

    $silenced = collect(ccCenterAlerts($this->admin)['silenced'])->firstWhere('ref', $ref);
    expect($silenced['state'])->toBe('resolved')->and($silenced['resolution']['note'])->toBe('Mail host was down, retried')
        ->and(array_column($silenced['history'], 'action'))->toBe(['resolved', 'assigned', 'acknowledged']);

    $trail = SecurityAuditLog::query()->where('event', 'like', 'command_center.alert.%')->orderBy('id')->get();
    expect($trail->pluck('event')->all())->toBe(['command_center.alert.acknowledged', 'command_center.alert.assigned', 'command_center.alert.resolved'])
        ->and($trail->pluck('actor_user_id')->unique()->all())->toBe([$this->admin->id])
        ->and($trail[1]->context['assignee_name'])->toBe('Ravi Menon')
        ->and($trail[2]->context['alert_ref'])->toBe($ref);

    $this->artisan('security:verify-audit-chain')->assertSuccessful();
});

it('brings a resolved alert back when the same cause happens again', function () {
    $run = ccFailedRun();
    $ref = 'provisioning.run:'.$run->id;

    $this->actingAs($this->admin)->post(route('company.command-center.alerts.resolve'), ['ref' => $ref, 'note' => 'Retried'])->assertSessionHasNoErrors();
    expect(collect(ccCenterAlerts($this->admin)['active'])->firstWhere('ref', $ref))->toBeNull();

    $this->travel(2)->hours();
    $run->update(['finished_at' => now()]);

    $back = collect(ccCenterAlerts($this->admin)['active'])->firstWhere('ref', $ref);
    expect($back['state'])->toBe('open')->and($back['returned'])->toBeTrue();
});

it('lets a person reopen an alert that was resolved', function () {
    $run = ccFailedRun();
    $ref = 'provisioning.run:'.$run->id;

    $this->actingAs($this->admin)->post(route('company.command-center.alerts.resolve'), ['ref' => $ref, 'note' => 'Done'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('company.command-center.alerts.reopen'), ['ref' => $ref, 'note' => 'It is still failing'])->assertSessionHasNoErrors();

    expect(collect(ccCenterAlerts($this->admin)['active'])->firstWhere('ref', $ref)['state'])->toBe('open');
});

it('requires a note to resolve and refuses a made-up reference without writing anything', function () {
    $run = ccFailedRun();
    $before = SecurityAuditLog::count();

    $this->actingAs($this->admin)->post(route('company.command-center.alerts.resolve'), ['ref' => 'provisioning.run:'.$run->id, 'note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($this->admin)->post(route('company.command-center.alerts.acknowledge'), ['ref' => 'payments.invented'])->assertSessionHasErrors('alert');
    $this->actingAs($this->admin)->post(route('company.command-center.alerts.acknowledge'), ['ref' => 'provisioning.run:999999'])->assertSessionHasErrors('alert');

    expect(SecurityAuditLog::count())->toBe($before);
});

it('refuses to assign an alert to somebody who is not active Company staff', function () {
    $run = ccFailedRun();
    $stranger = User::factory()->create(['user_type' => UserType::ClinicUser]);

    $this->actingAs($this->admin)->post(route('company.command-center.alerts.assign'), ['ref' => 'provisioning.run:'.$run->id, 'assignee_id' => $stranger->id])->assertSessionHasErrors('alert');

    expect(SecurityAuditLog::query()->where('event', 'command_center.alert.assigned')->count())->toBe(0);
});

it('will not act on an alert built from a block the viewer may not see', function () {
    $run = ccFailedRun();
    setPermissionsTeamId(0);
    $limited = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id]);

    foreach (CommandCenterAccess::REQUIRED_PERMISSIONS as $permission) {
        $limited->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    expect(collect(ccCenterAlerts($limited)['active'])->pluck('ref')->all())->not->toContain('provisioning.run:'.$run->id);

    $this->actingAs($limited)->post(route('company.command-center.alerts.acknowledge'), ['ref' => 'provisioning.run:'.$run->id])->assertSessionHasErrors('alert');
});

it('keeps an alert acknowledged by one person acknowledged for the next', function () {
    $run = ccFailedRun();
    $ref = 'provisioning.run:'.$run->id;
    $second = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id, 'name' => 'Second Admin']);

    $this->actingAs($this->admin)->post(route('company.command-center.alerts.acknowledge'), ['ref' => $ref])->assertSessionHasNoErrors();

    expect(collect(ccCenterAlerts($second)['active'])->firstWhere('ref', $ref)['acknowledged']['by'])->toBe('Asha Verma');
});

it('feeds the activity strip from Company events only and never from a clinic', function () {
    $clinic = Clinic::factory()->create();
    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);
    $audit = app(SecurityAudit::class);

    $audit->record('company.role_assigned', $this->admin, ['role' => 'Finance Manager'], ['actor_user_id' => $this->admin->id]);
    $audit->record('provisioning.succeeded', null, ['title' => 'Alpha Dental is live'], ['actor_user_id' => null, 'clinic_id' => $clinic->id]);
    $audit->record('whatsapp.settings_changed', null, [], ['actor_user_id' => $clinicUser->id, 'clinic_id' => $clinic->id]);
    $audit->record('auth.refused', null, [], ['actor_user_id' => $clinicUser->id, 'clinic_id' => null]);
    $audit->record('staff.created', null, [], ['actor_user_id' => $this->admin->id, 'clinic_id' => null]);

    $actions = collect(app(ActivityFeedService::class)->build()['entries'])->pluck('action')->all();

    expect($actions)->toContain('Company role assigned', 'Provisioning succeeded')
        ->not->toContain('Whatsapp settings changed')
        ->not->toContain('Auth refused')
        ->not->toContain('Staff created');
});

it('shows the actor, time, entity and action of each entry', function () {
    $organization = Organization::factory()->customer()->create(['name' => 'Alpha Dental Group']);
    app(SecurityAudit::class)->record('company.role_assigned', $organization, ['role' => 'Finance Manager'], ['actor_user_id' => $this->admin->id]);

    $entry = app(ActivityFeedService::class)->build()['entries'][0];

    expect($entry['actor'])->toBe('Asha Verma')
        ->and($entry['action'])->toBe('Company role assigned')
        ->and($entry['entity']['label'])->toBe('Customer')
        ->and($entry['entity']['id'])->toBe($organization->id)
        ->and($entry['entity']['href'])->toContain('/company/customer-success/accounts/'.$organization->id)
        ->and($entry['at'])->not->toBeEmpty();
});
