<?php

use App\ClinicMembershipStatus;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\ClinicQueueItem;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Staff\ClinicCustomAccess;
use App\UserType;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * Nurses, dental assistants and lab technicians are custom roles with no
 * workspace of their own: the branch's patients today, or the lab work, is
 * their home. Nothing on it can be started or signed by them.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-12 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    /** @return array{0: User, 1: array<string, int>} A member holding the clinic's custom role made from this template. */
    $this->support = function (string $template): array {
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create([
            'clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => false,
            'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active,
        ]);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => 'Meena Support', 'email' => $user->email, 'status' => 'active']);
        $access = app(ClinicCustomAccess::class);
        $access->assign($membership, [$access->create($this->f->clinic, $template, $template, $this->f->owner)->id], $this->f->owner);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id]];
    };
    $this->checkIn = fn (): ClinicQueueItem => app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->f->patient('Rahul', 'Sharma'), doctor: $this->f->doctorA);
});

test('a nurse or dental assistant has the branch\'s patients today beside their dashboard and can start none of them', function (string $template) {
    $item = ($this->checkIn)();
    [$user, $session] = ($this->support)($template);
    $as = fn () => $this->actingAs($user)->withSession($session);

    $as()->get(route('dashboard'))->assertRedirect(route('clinic.dashboard'));
    $as()->get('/clinic/consultations')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ClinicPortal/Today/Index')
        ->where('is_doctor', false)
        ->where('me.name', 'Meena Support')
        ->has('today.waiting', 1)
        ->where('clinic.navigation', fn ($items) => collect($items)->firstWhere('key', 'today') !== null));

    $as()->post("/clinic/consultations/queue/{$item->id}")->assertForbidden();
    $as()->get('/clinic/billing')->assertForbidden();
})->with(['Nurse', 'Dental Assistant']);

test('a lab technician has the lab work beside their dashboard', function () {
    [$user, $session] = ($this->support)('Lab / Technician');
    $as = fn () => $this->actingAs($user)->withSession($session);

    $as()->get(route('dashboard'))->assertRedirect(route('clinic.dashboard'));
    $as()->get('/clinic/lab')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('clinic.navigation', fn ($items) => collect($items)->firstWhere('key', 'lab')['sidebar_group'] === 'main'
            && collect($items)->firstWhere('key', 'dashboard') !== null));
    $as()->get('/clinic/billing')->assertForbidden();
});
