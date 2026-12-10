<?php

use App\BillingCycle;
use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Trial;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CRM\CommercialPageService;
use App\Services\CRM\TrialLifecycleService;
use App\Services\Finance\MrrService;
use App\Services\QuotationApprovalService;
use App\TrialStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Four defects found walking a deal from demo to Won with real figures.
 */
function auditAdmin(int $organizationId): User
{
    return grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $organizationId,
    ]), [
        'view-crm', 'view-quotations', 'view-leads', 'create leads', 'edit own leads', 'manage-quotations', 'view-all-leads', 'approve-discounts',
    ]);
}

it('records the person who asked for a discount, so their own ceiling applies', function () {
    $org = Organization::factory()->create();
    $admin = auditAdmin($org->id);
    $lead = Lead::factory()->create(['organization_id' => $org->id]);
    $plan = CompanyPlan::factory()->create(['price' => 120000, 'billing_period' => 'yearly']);

    $this->actingAs($admin)->post(route('company.crm.quotations.store'), [
        'lead_id' => $lead->id,
        'company_plan_id' => $plan->id,
    ])->assertSessionHasNoErrors();

    $quotation = CompanyQuotation::where('lead_id', $lead->id)->firstOrFail();

    $this->actingAs($admin)->put(route('company.crm.quotations.discount', $quotation), [
        'discount_type' => 'percentage',
        'discount_value' => 10,
    ])->assertSessionHasNoErrors();

    // 10% is inside an admin's own 20%: it is not held for anyone's approval.
    expect($quotation->fresh()->discount_requested_by_id)->toBe($admin->id)
        ->and(app(QuotationApprovalService::class)->effectiveRequiresApproval($quotation->fresh()))->toBeFalse();
});

it('still holds a rep’s own discount at the flat threshold', function () {
    $org = Organization::factory()->create();
    $rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $org->id,
    ]), ['view-crm', 'view-quotations', 'view-leads', 'create leads', 'edit own leads', 'manage-quotations', 'view-all-leads']);
    $lead = Lead::factory()->create(['organization_id' => $org->id]);
    $plan = CompanyPlan::factory()->create(['price' => 120000, 'billing_period' => 'yearly']);

    $this->actingAs($rep)->post(route('company.crm.quotations.store'), [
        'lead_id' => $lead->id,
        'company_plan_id' => $plan->id,
    ])->assertSessionHasNoErrors();

    $quotation = CompanyQuotation::where('lead_id', $lead->id)->firstOrFail();

    $this->actingAs($rep)->put(route('company.crm.quotations.discount', $quotation), [
        'discount_type' => 'percentage',
        'discount_value' => 10,
    ])->assertSessionHasNoErrors();

    expect(app(QuotationApprovalService::class)->effectiveRequiresApproval($quotation->fresh()))->toBeTrue();
});

it('stamps recurring revenue from what was sold, not the plan list price', function () {
    $plan = CompanyPlan::factory()->create(['price' => 1500, 'billing_period' => 'monthly']);
    $sold = CompanyQuotation::factory()->create([
        'status' => QuotationStatus::Approved,
        'billing_cycle' => BillingCycle::Annual,
        'taxable_amount' => 108000,
        'grand_total' => 127440,
    ]);
    $unapproved = CompanyQuotation::factory()->create([
        'status' => QuotationStatus::Draft,
        'billing_cycle' => BillingCycle::Annual,
        'taxable_amount' => 108000,
    ]);

    $mrr = app(MrrService::class);

    expect($mrr->snapshotValueFor($plan, $sold))->toBe(9000.0)
        ->and($mrr->snapshotValueFor($plan, $unapproved))->toBe($mrr->snapshotValueFor($plan))
        /* The ₹1,500 list price less the GST inside it. */
        ->and($mrr->snapshotValueFor($plan))->toBe(1271.19);
});

it('lists the deal feed entries for a quotation in its history', function () {
    $org = Organization::factory()->create();
    $admin = auditAdmin($org->id);
    $lead = Lead::factory()->create(['organization_id' => $org->id]);

    $this->actingAs($admin)->post(route('company.crm.quotations.store'), [
        'lead_id' => $lead->id,
        'company_plan_id' => CompanyPlan::factory()->create()->id,
    ])->assertSessionHasNoErrors();

    $quotation = CompanyQuotation::where('lead_id', $lead->id)->firstOrFail();

    $history = (new ReflectionMethod(CommercialPageService::class, 'history'));
    $entries = $history->invoke(app(CommercialPageService::class), $quotation->load('lead'));

    expect(collect($entries)->pluck('description')->implode(' '))->toContain($quotation->quotation_number);
});

it('lets a profile save go through when the deal holds a specialty outside the intake list', function () {
    $org = Organization::factory()->create();
    $admin = auditAdmin($org->id);
    $lead = Lead::factory()->create([
        'organization_id' => $org->id,
        'healthcare_specialties' => ['neurology'],
    ]);

    $this->actingAs($admin)->put(route('company.crm.leads.update', $lead), [
        'healthcare_specialties' => ['neurology'],
        'company_name' => 'Renamed Neuro Centre',
    ])->assertSessionHasNoErrors();

    expect($lead->fresh()->company_name)->toBe('Renamed Neuro Centre');
});

it('refuses to book or move a demo into the past', function () {
    $org = Organization::factory()->provider()->create();
    $rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser,
        'organization_id' => $org->id,
    ]), ['view-crm', 'view-leads', 'view-demos', 'edit own leads', 'create leads']);
    $lead = Lead::factory()->create([
        'organization_id' => $org->id, 'assigned_user_id' => $rep->id,
        'address' => '12 MG Road', 'city' => 'Pune', 'state' => 'Maharashtra',
    ]);

    $this->actingAs($rep)->post(route('company.crm.demos.store'), [
        'lead_id' => $lead->id,
        'scheduled_at' => now()->subDays(2)->toDateTimeString(),
        'meeting_platform' => 'google_meet',
        'meeting_link' => 'https://meet.google.com/abc-defg-hij',
    ])->assertSessionHasErrors('scheduled_at');

    $this->actingAs($rep)->post(route('company.crm.demos.store'), [
        'lead_id' => $lead->id,
        'scheduled_at' => now()->addDays(2)->toDateTimeString(),
        'meeting_platform' => 'google_meet',
        'meeting_link' => 'https://meet.google.com/abc-defg-hij',
    ])->assertSessionHasNoErrors();

    $demo = Demo::where('lead_id', $lead->id)->firstOrFail();

    $this->actingAs($rep)->post(route('company.crm.demos.reschedule', $demo), [
        'scheduled_at' => now()->subDay()->toDateTimeString(),
    ])->assertSessionHasErrors('scheduled_at');

    expect(Demo::where('lead_id', $lead->id)->count())->toBe(1);
});

it('counts extensions against the longest a trial may run', function () {
    $lead = Lead::factory()->create();
    $trial = Trial::factory()->create([
        'lead_id' => $lead->id,
        'status' => TrialStatus::Active,
        'duration_days' => 80,
        'start_date' => now()->subDays(40)->toDateString(),
        'end_date' => now()->addDays(40)->toDateString(),
    ]);
    $lifecycle = app(TrialLifecycleService::class);

    // The default longest is 90 days: ten more fit, eleven do not.
    expect(fn () => $lifecycle->extend($trial, 11, 'Still evaluating.'))
        ->toThrow(InvalidArgumentException::class, 'at most');

    $lifecycle->extend($trial, 10, 'Still evaluating.');

    expect(fn () => $lifecycle->extend($trial->fresh(), 1, 'One more day.'))
        ->toThrow(InvalidArgumentException::class, 'longest it is allowed');
});
