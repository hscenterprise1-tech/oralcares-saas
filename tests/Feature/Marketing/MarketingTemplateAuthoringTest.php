<?php

use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Services\Marketing\CrmTemplateRequirements;
use App\Services\Marketing\TemplateDefinition;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function templateAccount(string $token = 'test_token_sandbox', ?int $organizationId = null): MarketingWhatsAppAccount
{
    return MarketingWhatsAppAccount::create([
        'organization_id' => $organizationId,
        'provider' => 'meta',
        'business_account_id' => '1029384756',
        'phone_number_id' => '9876543210123',
        'display_phone_number' => '+91 9876543210',
        'access_token_encrypted' => Crypt::encryptString($token),
        'webhook_verify_token_encrypted' => Crypt::encryptString('verify'),
        'status' => 'connected',
    ]);
}

function newTemplate(array $overrides = []): array
{
    return array_merge([
        'name' => 'festival_offer',
        'category' => 'MARKETING',
        'body' => 'Hello {{1}}, enjoy {{2}} off this week at OralCares.',
        'examples' => ['Dr. Sharma', '20%'],
        'buttons' => ['Interested', 'Not interested'],
    ], $overrides);
}

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->user, ['view-marketing', 'manage-marketing-templates']);
    $this->account = templateAccount(organizationId: $this->org->id);
});

function submitTemplate(array $overrides = [], ?User $as = null, ?MarketingWhatsAppAccount $account = null)
{
    return test()->actingAs($as ?? test()->user)->post(route('company.marketing.templates.store'), [
        'whatsapp_account_id' => ($account ?? test()->account)->id,
    ] + newTemplate($overrides));
}

/* ═════════════════════════ Meta's rules ══════════════════════════════ */

it('checks every rule Meta enforces before anything is sent', function (array $override, string $field) {
    expect(TemplateDefinition::errors(newTemplate(['language' => 'en'] + $override)))->toHaveKey($field);
})->with([
    'upper case name' => [['name' => 'Festival Offer'], 'name'],
    'unknown category' => [['category' => 'AUTHENTICATION'], 'category'],
    'empty message' => [['body' => '  '], 'body'],
    'gap in the blanks' => [['body' => 'Hi {{1}} and {{3}} welcome', 'examples' => ['a', 'b']], 'body'],
    'starts with a blank' => [['body' => '{{1}} welcome to us', 'examples' => ['a']], 'body'],
    'ends with a blank' => [['body' => 'Welcome to us {{1}}', 'examples' => ['a']], 'body'],
    'missing a sample value' => [['examples' => ['only one']], 'examples'],
    'samples with no blanks' => [['body' => 'No blanks here at all', 'examples' => ['x']], 'examples'],
    'four buttons' => [['buttons' => ['a', 'b', 'c', 'd']], 'buttons'],
    'duplicate buttons' => [['buttons' => ['Yes', 'yes']], 'buttons'],
    'long button' => [['buttons' => [str_repeat('x', 26)]], 'buttons'],
    'blank in the heading' => [['header' => 'Hi {{1}}'], 'header'],
    'long footer' => [['footer' => str_repeat('x', 61)], 'footer'],
]);

it('accepts a well formed template', function () {
    expect(TemplateDefinition::errors(newTemplate(['language' => 'en'])))->toBe([]);
});

/* ═════════════════════════ sending to Meta ═══════════════════════════ */

it('keeps a sandbox template as approved straight away, with its buttons and blanks', function () {
    submitTemplate()->assertSessionHas('success');

    $template = MarketingWhatsAppTemplate::sole();

    expect($template->status)->toBe('approved')
        ->and($template->name)->toBe('festival_offer')
        ->and($template->variables)->toBe(['1', '2'])
        ->and($template->quick_reply_labels)->toBe(['Interested', 'Not interested'])
        ->and($template->organization_id)->toBe($this->org->id)
        ->and($template->created_by_user_id)->toBe($this->user->id);
});

it('sends the template to Meta in its own format and keeps it pending until Meta decides', function () {
    $account = templateAccount('real_looking_token_value', $this->org->id);
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '555', 'status' => 'PENDING', 'category' => 'MARKETING'], 200)]);

    submitTemplate(account: $account)->assertSessionHas('success');

    Http::assertSent(function ($request) {
        $components = collect($request['components'])->keyBy('type');

        return str_ends_with($request->url(), '/1029384756/message_templates')
            && $request['name'] === 'festival_offer'
            && $request['category'] === 'MARKETING'
            && $components['BODY']['example']['body_text'] === [['Dr. Sharma', '20%']]
            && $components['BUTTONS']['buttons'][0] === ['type' => 'QUICK_REPLY', 'text' => 'Interested'];
    });

    $template = MarketingWhatsAppTemplate::sole();
    expect($template->status)->toBe('pending')->and($template->provider_template_id)->toBe('555');
});

it('shows Meta refusal on the form and keeps nothing', function () {
    $account = templateAccount('real_looking_token_value', $this->org->id);
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['error_user_msg' => 'This content already exists in this language.']], 400)]);

    submitTemplate(account: $account)->assertSessionHasErrors('body');

    expect(session('errors')->first('body'))->toContain('already exists')
        ->and(MarketingWhatsAppTemplate::count())->toBe(0);
});

it('refuses a second template with the same name and language on one number', function () {
    submitTemplate()->assertSessionHas('success');
    submitTemplate()->assertSessionHasErrors('name');

    expect(MarketingWhatsAppTemplate::count())->toBe(1);
});

it('returns the rule that was broken as an error on the right field', function () {
    submitTemplate(['body' => 'Hi {{1}} and {{3}} welcome'])->assertSessionHasErrors('body');
    submitTemplate(['name' => 'Bad Name'])->assertSessionHasErrors('name');

    expect(MarketingWhatsAppTemplate::count())->toBe(0);
});

/* ═════════════════════════ who may ═══════════════════════════════════ */

it('keeps writing and deleting templates from someone who can only read Marketing', function () {
    $reader = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($reader, ['view-marketing']);

    submitTemplate(as: $reader)->assertForbidden();

    $template = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $this->account->id,
        'name' => 'kept', 'language' => 'en', 'category' => 'UTILITY', 'status' => 'approved', 'body' => 'Hi',
    ]);

    $this->actingAs($reader)->delete(route('company.marketing.templates.destroy', $template))->assertForbidden();
    expect(MarketingWhatsAppTemplate::count())->toBe(1);
});

it('will not use another organisation account or touch its templates', function () {
    $other = Organization::factory()->create();
    $theirs = templateAccount(organizationId: $other->id);
    $theirTemplate = MarketingWhatsAppTemplate::create([
        'organization_id' => $other->id, 'whatsapp_account_id' => $theirs->id,
        'name' => 'theirs', 'language' => 'en', 'category' => 'UTILITY', 'status' => 'approved', 'body' => 'Hi',
    ]);

    submitTemplate(account: $theirs)->assertNotFound();
    $this->actingAs($this->user)->delete(route('company.marketing.templates.destroy', $theirTemplate))->assertNotFound();

    expect(MarketingWhatsAppTemplate::count())->toBe(1);
});

/* ═════════════════════════ deleting ══════════════════════════════════ */

it('deletes a template at Meta and every language of it locally', function () {
    $account = templateAccount('real_looking_token_value', $this->org->id);
    Http::fake(['graph.facebook.com/*' => Http::response(['success' => true], 200)]);

    foreach (['en', 'hi'] as $language) {
        MarketingWhatsAppTemplate::create([
            'organization_id' => $this->org->id, 'whatsapp_account_id' => $account->id,
            'name' => 'festival_offer', 'language' => $language, 'category' => 'MARKETING', 'status' => 'approved', 'body' => 'Hi',
        ]);
    }
    $keep = MarketingWhatsAppTemplate::create([
        'organization_id' => $this->org->id, 'whatsapp_account_id' => $account->id,
        'name' => 'other_template', 'language' => 'en', 'category' => 'MARKETING', 'status' => 'approved', 'body' => 'Hi',
    ]);

    $first = MarketingWhatsAppTemplate::where('name', 'festival_offer')->first();
    $this->actingAs($this->user)->delete(route('company.marketing.templates.destroy', $first))->assertSessionHas('success');

    Http::assertSent(fn ($request) => $request->method() === 'DELETE' && $request['name'] === 'festival_offer');
    expect(MarketingWhatsAppTemplate::pluck('name')->all())->toBe([$keep->name]);
});

/* ═════════════════════════ what the CRM needs ════════════════════════ */

it('lists every template the CRM sends by name, and which are missing', function () {
    $requirements = collect(app(CrmTemplateRequirements::class)->forAccount($this->account))->keyBy('key');

    expect($requirements->keys()->all())->toBe(['demo_reminder_client', 'demo_reminder_rep', 'rep_daily_agenda', 'attendance_reminder', 'demo_feedback_request', 'quotation_shared'])
        ->and($requirements->pluck('status')->unique()->all())->toBe(['missing']);
});

it('has a recommended wording for each required template that Meta would accept', function () {
    foreach (array_keys(config('crm_whatsapp_templates')) as $key) {
        $definition = app(CrmTemplateRequirements::class)->definition($key);

        expect(TemplateDefinition::errors($definition))->toBe([], "{$key} would be rejected");
    }
});

it('creates a required template from its recommended wording and then reports it as ready', function () {
    $this->actingAs($this->user)
        ->post(route('company.marketing.templates.requirements.store', 'demo_feedback_request'), ['whatsapp_account_id' => $this->account->id])
        ->assertSessionHas('success');

    $template = MarketingWhatsAppTemplate::where('name', 'demo_feedback_request')->sole();
    $status = collect(app(CrmTemplateRequirements::class)->forAccount($this->account))->firstWhere('key', 'demo_feedback_request')['status'];

    expect($template->quick_reply_labels)->toBe(['Excellent', 'Good', 'Needs improvement'])
        ->and($status)->toBe('approved');

    $this->actingAs($this->user)
        ->post(route('company.marketing.templates.requirements.store', 'not_a_real_one'), ['whatsapp_account_id' => $this->account->id])
        ->assertNotFound();
});

it('gives the page the requirements and whether this user may write templates', function () {
    $this->actingAs($this->user)
        ->get(route('company.marketing.templates.index'))
        ->assertInertia(fn ($page) => $page
            ->has('crmRequirements', 6)
            ->where('can.manage', true)
            ->where('categories', ['MARKETING', 'UTILITY']));

    $reader = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($reader, ['view-marketing']);

    $this->actingAs($reader)
        ->get(route('company.marketing.templates.index'))
        ->assertInertia(fn ($page) => $page->where('can.manage', false));
});
