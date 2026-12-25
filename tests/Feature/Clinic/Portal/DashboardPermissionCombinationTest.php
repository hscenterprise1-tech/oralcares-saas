<?php

use App\ClinicMembershipStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ClinicContext;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use App\UserType;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * Custom combinations of permissions: what the Dashboard offers and what the
 * pages behind it allow change together, on the very next request after the
 * owner grants or takes back a permission.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('permission-combinations');
    $patient = $this->f->patient('Ravi', 'Kumar');
    app(BillingService::class)->createBill($this->f->clinic, $patient, $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 1200]]);

    $this->as = function (array $member) {
        app()->forgetScopedInstances();
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }

        return $this->actingAs($member[0]->fresh())->withSession($member[1]);
    };
    $this->owner = [$this->f->owner, $this->f->session];

    /** A login holding one custom role with exactly these permissions, and the role. */
    $this->staff = function (array $permissions): array {
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create([
            'clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => false,
            'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active,
        ]);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => 'Combination', 'email' => $user->email, 'status' => 'active']);
        $access = app(ClinicCustomAccess::class);
        $role = $access->create($this->f->clinic, 'Combination '.$user->id, null, $this->f->owner);
        foreach ($permissions as $permission) {
            $access->setPermission($role, ClinicPermission::from($permission), true, $this->f->owner);
        }
        $access->assign($membership, [$role->id], $this->f->owner);

        return [[$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id]], $role];
    };
    /** The owner ticks or unticks on the Roles screen. */
    $this->set = function ($role, array $permissions, bool $granted): void {
        foreach ($permissions as $permission) {
            ($this->as)([$this->f->owner, withOwnerMode($this->f->session)])
                ->put("/clinic/admin/roles/custom/{$role->id}/permissions", ['permission' => $permission, 'granted' => $granted])
                ->assertSessionHasNoErrors();
        }
    };
    $this->dashboard = function (array $member): array {
        $result = [];
        ($this->as)($member)->get('/clinic/dashboard')->assertOk()->assertInertia(function (Assert $page) use (&$result) {
            $props = $page->toArray()['props'];
            $result = array_keys($props['actions']);
            $page->loadDeferredProps(function (Assert $reload) use (&$result) {
                $result = [...$result, ...array_keys($reload->toArray()['props']['widgets'])];
            });
        });

        return $result;
    };
    $this->opens = fn (array $member, string $url): int => ($this->as)($member)->get($url)->getStatusCode();
});

const MONEY_IDS = ['receive_payment', 'create_invoice', 'patient_outstanding', 'process_refund', 'financial_summary_page', 'revenue_today', 'collection_today', 'outstanding', 'pending_invoices'];

test('reception: patients and queue, then billing added, then billing swapped for appointments', function () {
    [$desk, $role] = ($this->staff)(['patient.view', 'patient.search', 'patient.create', 'queue.manage', 'front_office.operate']);

    expect(($this->dashboard)($desk))->toContain('find_patient', 'front_desk', 'patient_queue')
        ->not->toContain('book_appointment', 'todays_appointments', ...MONEY_IDS)
        ->and(($this->opens)($desk, '/clinic/billing'))->toBe(403)
        ->and(($this->opens)($desk, '/clinic/appointments'))->toBe(403);

    ($this->set)($role, ['billing.view', 'payment.collect'], true);
    expect(($this->dashboard)($desk))->not->toContain('collection_today');
    ($this->set)($role, ['collections.view'], true);
    expect(($this->dashboard)($desk))->toContain('patient_queue', 'receive_payment', 'patient_outstanding', 'collection_today', 'pending_invoices')
        ->not->toContain('create_invoice', 'process_refund', 'financial_summary_page', 'book_appointment')
        ->and(($this->opens)($desk, '/clinic/billing'))->toBe(200);

    ($this->set)($role, ['billing.view', 'payment.collect', 'collections.view'], false);
    ($this->set)($role, ['appointment.view', 'appointment.create'], true);
    expect(($this->dashboard)($desk))->toContain('patient_queue', 'book_appointment', 'todays_appointments')
        ->not->toContain(...MONEY_IDS)
        ->and(($this->opens)($desk, '/clinic/billing'))->toBe(403)
        ->and(($this->opens)($desk, '/clinic/appointments'))->toBe(200);
});

test('billing: viewing alone gives neither the Billing page nor any money on the Dashboard', function () {
    [$member, $role] = ($this->staff)(['billing.view', 'patient.view', 'patient.search']);

    expect(($this->dashboard)($member))->not->toContain(...MONEY_IDS)
        ->and(($this->opens)($member, '/clinic/billing'))->toBe(403);

    ($this->set)($role, ['payment.collect', 'collections.view'], true);
    expect(($this->dashboard)($member))->toContain('collection_today')
        ->and(($this->opens)($member, '/clinic/billing'))->toBe(200);
});

test('billing: each money permission adds only its own button, and taking it back removes it', function () {
    [$member, $role] = ($this->staff)(['billing.view', 'payment.collect', 'patient.view', 'patient.search']);
    // The financial summary needs money received and money reports too, so it is checked on its own below.
    $buttons = ['create_invoice' => 'billing.create', 'process_refund' => 'refund.process'];

    expect(($this->dashboard)($member))->toContain('receive_payment', 'patient_outstanding', 'outstanding')->not->toContain(...array_keys($buttons));

    foreach ($buttons as $widget => $permission) {
        ($this->set)($role, [$permission], true);
        expect(($this->dashboard)($member))->toContain($widget)
            ->not->toContain(...array_values(array_diff(array_keys($buttons), [$widget])));
        ($this->set)($role, [$permission], false);
        expect(($this->dashboard)($member))->not->toContain($widget);
    }

    ($this->set)($role, ['payment.collect'], false);
    expect(($this->dashboard)($member))->not->toContain(...MONEY_IDS);

    // The summary is for whoever runs the clinic or keeps its books: every part of it must be held.
    ($this->set)($role, ['payment.collect', 'reports.view', 'reports.financial', 'collections.view'], true);
    expect(($this->dashboard)($member))->not->toContain('financial_summary_page');
    ($this->set)($role, ['expense.view'], true);
    expect(($this->dashboard)($member))->toContain('financial_summary_page');
    ($this->set)($role, ['reports.financial'], false);
    expect(($this->dashboard)($member))->not->toContain('financial_summary_page');
});

test('doctor: appointments and clinical access leave the dashboard and the pages together', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->f->doctor('Dr. Combination', $user);
    $doctor = [$user, $session];
    $override = fn (ClinicPermission $permission, bool $granted) => app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::Doctor, $permission, $granted, $this->f->owner);

    expect(($this->dashboard)($doctor))->toContain('my_patients', 'my_upcoming')
        ->and(($this->opens)($doctor, '/clinic/appointments'))->toBe(200)
        ->and(($this->opens)($doctor, '/clinic/consultations'))->toBe(200);

    $override(ClinicPermission::AppointmentView, false);
    expect(($this->dashboard)($doctor))->not->toContain('my_upcoming')
        ->and(($this->opens)($doctor, '/clinic/appointments'))->toBe(403);

    $override(ClinicPermission::ClinicalView, false);
    expect(($this->dashboard)($doctor))->not->toContain('start_consultation', 'dental_chart', 'my_patients')
        ->and(($this->opens)($doctor, '/clinic/consultations'))->not->toBe(200);
});
