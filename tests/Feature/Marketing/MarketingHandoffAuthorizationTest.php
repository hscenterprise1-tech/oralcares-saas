<?php

use App\Models\Lead;
use App\Models\MarketingContact;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

/**
 * The approved rule: Marketing may create or link a lead only through the conversation handoff,
 * sees only the handoff fields, and every create or link is audited.
 */
beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->marketer = grantMarketingPermissions(User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]), ['view-marketing']);
    $this->nobody = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);

    $account = MarketingWhatsAppAccount::create([
        'organization_id' => $this->org->id, 'phone_number_id' => '100000000000009', 'waba_id' => '200000000000009',
        'display_name' => 'Handoff line', 'display_phone_number' => '+919876500009',
        'access_token_encrypted' => encrypt('fake'), 'webhook_verify_token_encrypted' => encrypt('fake'), 'status' => 'connected',
    ]);
    $contact = MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'Dr Handoff', 'phone' => '+919876500009', 'normalized_phone' => '919876500009', 'marketing_status' => 'active']);
    $this->conversation = MarketingWhatsAppConversation::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $account->id, 'contact_id' => $contact->id,
        'phone' => '+919876500009', 'normalized_phone' => '919876500009', 'status' => 'active', 'unread_count' => 0,
    ]);
    $this->existing = Lead::factory()->create(['organization_id' => $this->org->id, 'company_name' => 'Handoff Existing Dental', 'expected_arr' => 98765]);
});

it('lets a marketing user create a lead from a conversation and audits it', function () {
    $this->actingAs($this->marketer)->post(route('company.marketing.conversations.create-lead', $this->conversation->id), [
        'company_name' => 'Handoff New Dental', 'contact_name' => 'Dr Handoff',
    ])->assertRedirect();

    $lead = Lead::where('company_name', 'Handoff New Dental')->firstOrFail();
    expect($this->conversation->fresh()->crm_lead_id)->toBe($lead->id)
        ->and(DB::table('security_audit_logs')->where('event', 'marketing.handoff_lead_created')->where('subject_id', $lead->id)->where('actor_user_id', $this->marketer->id)->count())->toBe(1);
});

it('lets a marketing user link an existing lead and audits it', function () {
    $this->actingAs($this->marketer)->post(route('company.marketing.conversations.link-lead', $this->conversation->id), ['lead_id' => $this->existing->id])->assertRedirect();

    expect($this->conversation->fresh()->crm_lead_id)->toBe($this->existing->id)
        ->and(DB::table('security_audit_logs')->where('event', 'marketing.handoff_lead_linked')->where('subject_id', $this->existing->id)->count())->toBe(1);
});

it('refuses a user without marketing access on both direct requests and writes nothing', function () {
    $this->actingAs($this->nobody)->post(route('company.marketing.conversations.create-lead', $this->conversation->id), ['company_name' => 'Handoff Sneaky', 'contact_name' => 'X'])->assertForbidden();
    $this->actingAs($this->nobody)->post(route('company.marketing.conversations.link-lead', $this->conversation->id), ['lead_id' => $this->existing->id])->assertForbidden();

    expect(Lead::where('company_name', 'Handoff Sneaky')->exists())->toBeFalse()
        ->and($this->conversation->fresh()->crm_lead_id)->toBeNull()
        ->and(DB::table('security_audit_logs')->where('event', 'like', 'marketing.handoff_%')->count())->toBe(0);
});

it('does not let marketing choose the pipeline stage or link a lead from another organisation', function () {
    $this->actingAs($this->marketer)->post(route('company.marketing.conversations.create-lead', $this->conversation->id), [
        'company_name' => 'Handoff Won Attempt', 'contact_name' => 'X', 'status' => 'won',
    ])->assertSessionHasErrors('status');
    expect(Lead::where('company_name', 'Handoff Won Attempt')->exists())->toBeFalse();

    $foreign = Lead::factory()->create(['organization_id' => Organization::factory()->provider()->create()->id]);
    $this->actingAs($this->marketer)->post(route('company.marketing.conversations.link-lead', $this->conversation->id), ['lead_id' => $foreign->id])->assertNotFound();
    expect($this->conversation->fresh()->crm_lead_id)->toBeNull();
});

it('gives marketing no CRM, pipeline or account-editing access through the handoff', function () {
    $this->actingAs($this->marketer)->get(route('company.crm.deals.index'))->assertForbidden();
    $this->actingAs($this->marketer)->get(route('company.crm.leads.show', $this->existing))->assertForbidden();
    $this->actingAs($this->marketer)->put(route('company.crm.leads.update', $this->existing), ['company_name' => 'Renamed'])->assertForbidden();
});

it('returns only handoff fields to the conversation page and the picker, and needs a real search term', function () {
    $this->existing->update(['assigned_user_id' => $this->marketer->id]);
    $this->conversation->update(['crm_lead_id' => $this->existing->id]);

    $this->actingAs($this->marketer)->get(route('company.marketing.conversations.index', ['conversation_id' => $this->conversation->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('activeLead.id', $this->existing->id)
            ->missing('activeLead.expected_arr')
            ->missing('activeLead.email')
            ->missing('activeLead.followup_notes'));

    $this->actingAs($this->marketer)->getJson(route('company.marketing.conversations.search-leads', ['q' => 'Ha']))->assertOk()->assertJson(['data' => []]);
    $this->actingAs($this->marketer)->getJson(route('company.marketing.conversations.search-leads', ['q' => 'Handoff']))->assertOk()->assertJsonCount(1, 'data');
});
