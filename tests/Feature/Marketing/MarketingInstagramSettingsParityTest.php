<?php

use App\Models\MarketingInstagramAccount;
use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    grantMarketingPermissions($this->user);
});

it('says auto top-up is off on the Overview and has no account for Settings to tick when none exists', function () {
    $this->actingAs($this->user)->get(route('company.marketing.instagram.index'))
        ->assertInertia(fn ($page) => $page->where('autoFillEnabled', false)->where('account', null));

    $this->actingAs($this->user)->get(route('company.marketing.instagram.settings'))
        ->assertInertia(fn ($page) => $page->where('account', null));
});

it('gives the Overview and Settings the same auto top-up value once an account exists', function (bool $enabled) {
    MarketingInstagramAccount::create([
        'organization_id' => $this->org->id,
        'buffer_target' => 7,
        'auto_fill_enabled' => $enabled,
    ]);

    $this->actingAs($this->user)->get(route('company.marketing.instagram.index'))
        ->assertInertia(fn ($page) => $page->where('autoFillEnabled', $enabled)->where('bufferStatus.target', 7));

    $this->actingAs($this->user)->get(route('company.marketing.instagram.settings'))
        ->assertInertia(fn ($page) => $page->where('account.auto_fill_enabled', $enabled)->where('account.buffer_target', 7));
})->with([true, false]);

it('keeps the token on file when the connection is saved again with the token left blank', function () {
    $account = MarketingInstagramAccount::create([
        'organization_id' => $this->org->id,
        'instagram_business_account_id' => '17841400000000000',
        'facebook_page_id' => '109283746592817',
        'access_token_encrypted' => Crypt::encryptString('token-on-file'),
        'status' => 'connected',
    ]);

    $this->actingAs($this->user)->post(route('company.marketing.instagram.settings.store'), [
        'instagram_business_account_id' => '17841400000000000',
        'facebook_page_id' => '109283746592817',
        'username' => 'renamed_handle',
        'access_token' => '',
    ])->assertRedirect();

    $account->refresh();

    expect($account->username)->toBe('renamed_handle')
        ->and(Crypt::decryptString($account->access_token_encrypted))->toBe('token-on-file');
});
