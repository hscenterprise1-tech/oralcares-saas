<?php

use App\LeadStatus;
use App\Mail\PasswordSetupMailable;
use App\Models\CompanyPlan;
use App\Models\Lead;
use App\Models\LoginHistory;
use App\Models\Organization;
use App\Models\Trial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();

    $this->organization = Organization::factory()->create();
    $this->rep = User::factory()->masterAdmin()->create(['organization_id' => $this->organization->id]);
    $this->plan = CompanyPlan::factory()->create(['key' => 'growth', 'name' => 'Growth', 'trial_duration_days' => 14]);
    $this->lead = Lead::factory()->create([
        'organization_id' => $this->organization->id,
        'email' => 'owner@clinic.test',
        'phone' => '919600000000',
        'status' => LeadStatus::DemoCompleted->value,
        'selected_plan_id' => null,
    ]);

    $this->startTrial = function (): Trial {
        $this->actingAs($this->rep)
            ->post(route('company.crm.leads.create-trial', $this->lead), ['company_plan_id' => $this->plan->id])
            ->assertSessionHasNoErrors();

        return Trial::where('lead_id', $this->lead->id)->firstOrFail();
    };
});

it('emails the owner the setup link, even with no WhatsApp number connected', function () {
    $trial = ($this->startTrial)();

    Mail::assertQueued(PasswordSetupMailable::class, fn (PasswordSetupMailable $mail) => $mail->hasTo('owner@clinic.test')
        && str_contains($mail->setupUrl, '/clinic/password/setup/'));

    expect($trial->onboarding_checklist['handover'])->toMatchArray(['delivered' => true, 'channel' => 'email']);
});

it('puts the trialled package on a deal that had none', function () {
    ($this->startTrial)();

    expect($this->lead->fresh()->selected_plan_id)->toBe($this->plan->id);
});

it('keeps a package already chosen on the deal', function () {
    $chosen = CompanyPlan::factory()->create();
    $this->lead->update(['selected_plan_id' => $chosen->id]);

    ($this->startTrial)();

    expect($this->lead->fresh()->selected_plan_id)->toBe($chosen->id);
});

it('gives a rep a working setup link to copy, and records it on the deal', function () {
    $trial = ($this->startTrial)();

    $link = $this->actingAs($this->rep)
        ->postJson(route('company.crm.trials.setup-link', $trial))
        ->assertOk()
        ->json('link');

    expect($this->lead->activities()->where('description', 'like', 'Setup link for owner@clinic.test copied%')->exists())->toBeTrue();

    auth()->logout();
    $this->get($link)->assertOk()->assertInertia(fn ($page) => $page->where('status', 'valid')->where('email', 'owner@clinic.test'));
});

it('hands out no link once the owner has signed in', function () {
    $trial = ($this->startTrial)();
    $owner = User::where('email', 'owner@clinic.test')->firstOrFail();
    LoginHistory::create(['user_id' => $owner->id, 'login_time' => now(), 'status' => 'success']);

    $this->actingAs($this->rep)
        ->postJson(route('company.crm.trials.setup-link', $trial))
        ->assertStatus(422)
        ->assertJson(['link' => null]);

    $this->actingAs($this->rep)
        ->post(route('company.crm.trials.resend-handover', $trial))
        ->assertSessionHasErrors('handover');
});

it('refuses a copied link to someone who may not provision trials', function () {
    $trial = ($this->startTrial)();
    $outsider = User::factory()->companyUser()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($outsider)
        ->postJson(route('company.crm.trials.setup-link', $trial))
        ->assertForbidden();
});

it('counts the days left the same on the deal and on the trial', function () {
    $this->travelTo(now()->setTime(18, 30));
    $trial = ($this->startTrial)();

    $onDeal = $this->actingAs($this->rep)->get(route('company.crm.leads.show', $this->lead))
        ->viewData('page')['props']['evaluation']['trials'][0]['days_remaining'];
    $onTrial = $this->actingAs($this->rep)->get(route('company.crm.trials.show', $trial))
        ->viewData('page')['props']['window']['daysRemaining'];

    expect($onDeal)->toBe($onTrial);
});
