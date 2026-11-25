<?php

use App\Models\MarketingContact;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->user);
});

function consentRow(string $name = 'Asha', string $phone = '9876500001'): array
{
    return ['name' => $name, 'phone' => $phone, 'status' => 'VALID'];
}

it('refuses an import until the person confirms consent', function () {
    $this->actingAs($this->user)->postJson(route('company.marketing.contacts.import.process'), [
        'rows' => [consentRow()],
        'batch_name' => 'Camp',
    ])->assertStatus(422)->assertJsonValidationErrors('consent_confirmed');

    expect(MarketingContact::count())->toBe(0);
});

it('records where consent came from on every imported contact', function () {
    $this->actingAs($this->user)->postJson(route('company.marketing.contacts.import.process'), [
        'rows' => [consentRow()],
        'batch_name' => 'Camp',
        'consent_confirmed' => true,
    ])->assertOk();

    $contact = MarketingContact::firstOrFail();
    expect($contact->consent_source)->toBe('Import: Camp')
        ->and($contact->consent_recorded_at)->not->toBeNull()
        ->and($contact->consent_recorded_by)->toBe($this->user->id);
});

it('records consent on a hand-added contact only when it is ticked', function () {
    $this->actingAs($this->user)->post(route('company.marketing.contacts.store'), [
        'name' => 'Ticked', 'phone' => '9876500002', 'consent_confirmed' => true,
    ]);
    $this->actingAs($this->user)->post(route('company.marketing.contacts.store'), [
        'name' => 'Unticked', 'phone' => '9876500003',
    ]);

    expect(MarketingContact::where('name', 'Ticked')->value('consent_source'))->toBe('Added by hand')
        ->and(MarketingContact::where('name', 'Unticked')->value('consent_source'))->toBeNull();
});

it('exports only this organisation and neutralises spreadsheet formulas', function () {
    $other = Organization::factory()->create();
    MarketingContact::create(['organization_id' => $this->org->id, 'name' => '=HYPERLINK("x")', 'phone' => '9876500004', 'normalized_phone' => '9876500004', 'marketing_status' => 'active']);
    MarketingContact::create(['organization_id' => $other->id, 'name' => 'Stranger', 'phone' => '9876500005', 'normalized_phone' => '9876500005', 'marketing_status' => 'active']);

    $csv = $this->actingAs($this->user)->get(route('company.marketing.contacts.export'))
        ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")->not->toContain('Stranger')->toContain('Not recorded');
});

it('respects the filters in the export and writes it to the audit trail', function () {
    MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'Active One', 'phone' => '9876500006', 'normalized_phone' => '9876500006', 'marketing_status' => 'active']);
    MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'Gone One', 'phone' => '9876500007', 'normalized_phone' => '9876500007', 'marketing_status' => 'opted_out']);

    $csv = $this->actingAs($this->user)->get(route('company.marketing.contacts.export', ['status' => 'opted_out']))->streamedContent();

    expect($csv)->toContain('Gone One')->not->toContain('Active One');
    $this->assertDatabaseHas('security_audit_logs', ['event' => 'marketing.contacts_exported']);
});

it('keeps the export from someone who can only read contacts', function () {
    $reader = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($reader, ['view-marketing']);

    $this->actingAs($reader)->get(route('company.marketing.contacts.export'))->assertForbidden();
});

it('leaves an international phone number readable in the export', function () {
    MarketingContact::create(['organization_id' => $this->org->id, 'name' => 'Intl', 'phone' => '+91 98111 00001', 'normalized_phone' => '9811100001', 'marketing_status' => 'active']);

    $csv = $this->actingAs($this->user)->get(route('company.marketing.contacts.export'))->streamedContent();

    expect($csv)->toContain('"+91 98111 00001"')->not->toContain("'+91");
});
