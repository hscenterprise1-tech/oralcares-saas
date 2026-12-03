<?php

use App\ActivityType;
use App\LeadStatus;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\QuotationStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A deal moves itself when the evidence arrives: the first logged conversation
 * takes it out of New, and a quotation settled in full makes it Won.
 */
beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->rep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    $this->lead = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::New]);
});

it('moves a new deal to Contacted when the first call is logged', function () {
    $this->lead->activities()->create(['user_id' => $this->rep->id, 'type' => ActivityType::Call, 'description' => 'Spoke to the doctor']);

    expect($this->lead->fresh()->status)->toBe(LeadStatus::Contacted);
});

it('does not treat a system entry as contact', function () {
    $this->lead->activities()->create(['user_id' => $this->rep->id, 'type' => ActivityType::SystemUpdate, 'description' => 'Edited']);

    expect($this->lead->fresh()->status)->toBe(LeadStatus::New);
});

it('leaves a deal that is further along where it is when a note is added', function () {
    $this->lead->update(['status' => LeadStatus::DemoScheduled]);
    $this->lead->activities()->create(['user_id' => $this->rep->id, 'type' => ActivityType::Note, 'description' => 'Reminder']);

    expect($this->lead->fresh()->status)->toBe(LeadStatus::DemoScheduled);
});

it('makes a deal Won when its approved quotation is settled in full', function () {
    $this->lead->update(['status' => LeadStatus::QuotationApproved]);
    $quotation = CompanyQuotation::factory()->create([
        'lead_id' => $this->lead->id, 'status' => QuotationStatus::Approved, 'approved_at' => now(),
        'subtotal' => 10000, 'tax' => 1800, 'discount' => 0, 'grand_total' => 11800,
    ]);

    Payment::factory()->create([
        'lead_id' => $this->lead->id, 'company_quotation_id' => $quotation->id, 'commercial_document_id' => null,
        'amount' => 11800, 'status' => 'successful', 'recorded_by' => $this->rep->id,
    ]);

    expect($this->lead->fresh()->status)->toBe(LeadStatus::Won);
});

it('keeps a deal open while the quotation is only part paid', function () {
    $this->lead->update(['status' => LeadStatus::QuotationApproved]);
    $quotation = CompanyQuotation::factory()->create([
        'lead_id' => $this->lead->id, 'status' => QuotationStatus::Approved, 'approved_at' => now(),
        'subtotal' => 10000, 'tax' => 1800, 'discount' => 0, 'grand_total' => 11800,
    ]);

    Payment::factory()->create([
        'lead_id' => $this->lead->id, 'company_quotation_id' => $quotation->id, 'commercial_document_id' => null,
        'amount' => 5000, 'status' => 'successful', 'recorded_by' => $this->rep->id,
    ]);

    expect($this->lead->fresh()->status)->toBe(LeadStatus::QuotationApproved);
});
