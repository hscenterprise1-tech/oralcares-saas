<?php

declare(strict_types=1);

use App\ClinicPasswordTokenPurpose;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\ClinicPasswordTokenService;
use App\Services\CustomerSuccess\CustomerJourneyService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * A clinic built when its trial started has no owner invitation: its owner was sent a
 * one-time password-setup link. The customer page has to say so.
 */
beforeEach(function () {
    $this->account = Organization::factory()->customer()->create();
    $this->clinic = Clinic::factory()->create(['organization_id' => $this->account->id]);
    Branch::factory()->main()->create(['clinic_id' => $this->clinic->id]);
    $this->owner = User::factory()->create([
        'organization_id' => $this->account->id,
        'user_type' => UserType::ClinicUser,
        'email' => 'owner@neurolife.test',
    ]);
});

function linkStep(): array
{
    return collect(app(CustomerJourneyService::class)->for(test()->account))->firstWhere('key', 'link');
}

it('says the link has not been sent while the owner has been issued none', function () {
    expect(linkStep())
        ->toMatchArray(['state' => 'waiting', 'detail' => 'Not sent yet']);
});

it('says the link was sent once a setup link has been issued to the owner', function () {
    app(ClinicPasswordTokenService::class)->issue($this->owner, ClinicPasswordTokenPurpose::Setup);

    expect(linkStep())
        ->toMatchArray(['state' => 'done', 'detail' => 'Sent '.now()->format('d M Y').' to owner@neurolife.test']);
});
