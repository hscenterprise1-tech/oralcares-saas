<?php

declare(strict_types=1);

use App\Models\CommercialPayment;
use App\Models\CompanyAnnouncement;
use App\Models\CompanyPackageAddon;
use App\Models\CompanyQuotation;
use App\Models\CompanySubscription;
use App\Models\CompanySupportReply;
use App\Models\CompanyVendor;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\QuotationStatus;
use App\SubscriptionOrderStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Write routes that no earlier test sent a real payload to. Each one is exercised by an allowed
 * user (the change persists) and by a signed-in user with no permission (403, nothing changes).
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->provider = Organization::factory()->provider()->create();
    $this->admin = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);
    $this->nobody = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
});

it('edits a package add-on only for someone who manages packages', function () {
    $addon = CompanyPackageAddon::factory()->create(['name' => 'Extra seats', 'price' => 100, 'sort_order' => 3]);
    $payload = ['name' => 'Extra seats Plus', 'price' => 250, 'pricing_basis' => 'per_user', 'is_active' => true];

    $this->actingAs($this->nobody)->put(route('company.admin.addons.update', $addon), $payload)->assertForbidden();
    expect($addon->fresh()->name)->toBe('Extra seats');

    $this->actingAs($this->admin)->put(route('company.admin.addons.update', $addon), $payload)->assertSessionHasNoErrors();
    expect($addon->fresh()->name)->toBe('Extra seats Plus')
        ->and((float) $addon->fresh()->price)->toBe(250.0)
        /* The popup sends no order, so the saved one stays. */
        ->and($addon->fresh()->sort_order)->toBe(3);
});

it('rejects an add-on price that is negative', function () {
    $addon = CompanyPackageAddon::factory()->create(['price' => 100]);

    $this->actingAs($this->admin)->put(route('company.admin.addons.update', $addon), ['name' => 'x', 'price' => -1, 'pricing_basis' => 'flat'])->assertSessionHasErrors('price');
    expect((float) $addon->fresh()->price)->toBe(100.0);
});

it('edits and removes a support library entry only for support managers', function () {
    $reply = CompanySupportReply::create(['kind' => 'reply', 'title' => 'Greeting', 'body' => 'Hello']);
    $payload = ['kind' => 'article', 'title' => 'Greeting v2', 'category' => 'General', 'body' => 'Hello again'];

    $this->actingAs($this->nobody)->put(route('company.support.library.update', $reply), $payload)->assertForbidden();
    $this->actingAs($this->nobody)->delete(route('company.support.library.destroy', $reply))->assertForbidden();
    expect($reply->fresh()->title)->toBe('Greeting');

    $this->actingAs($this->admin)->put(route('company.support.library.update', $reply), $payload)->assertSessionHasNoErrors();
    expect($reply->fresh())->title->toBe('Greeting v2')->kind->toBe('article');

    $this->actingAs($this->admin)->delete(route('company.support.library.destroy', $reply))->assertSessionHasNoErrors();
    expect(CompanySupportReply::find($reply->id))->toBeNull();
});

it('refuses an invalid library kind', function () {
    $reply = CompanySupportReply::create(['kind' => 'reply', 'title' => 'Greeting', 'body' => 'Hello']);

    $this->actingAs($this->admin)->put(route('company.support.library.update', $reply), ['kind' => 'memo', 'title' => 'x', 'body' => 'y'])->assertSessionHasErrors('kind');
});

it('removes an announcement only for someone who manages employees', function () {
    $notice = CompanyAnnouncement::create(['title' => 'Holiday', 'body' => 'Office closed', 'published_by' => $this->admin->id]);

    $this->actingAs($this->nobody)->delete(route('company.people.announcements.destroy', $notice))->assertForbidden();
    expect(CompanyAnnouncement::find($notice->id))->not->toBeNull();

    $this->actingAs($this->admin)->delete(route('company.people.announcements.destroy', $notice))->assertSessionHasNoErrors();
    expect(CompanyAnnouncement::find($notice->id))->toBeNull();
});

it('edits a vendor, and refuses a malformed GSTIN', function () {
    $vendor = CompanyVendor::create(['name' => 'Acme Print']);

    $this->actingAs($this->nobody)->put(route('company.finance.vendors.update', $vendor), ['name' => 'Hijacked'])->assertForbidden();
    expect($vendor->fresh()->name)->toBe('Acme Print');

    $this->actingAs($this->admin)->put(route('company.finance.vendors.update', $vendor), ['name' => 'Acme Print Ltd', 'gstin' => 'not-a-gstin'])->assertSessionHasErrors('gstin');
    $this->actingAs($this->admin)->put(route('company.finance.vendors.update', $vendor), ['name' => 'Acme Print Ltd', 'gstin' => '24AAAAA0000A1Z5'])->assertSessionHasNoErrors();
    expect($vendor->fresh())->name->toBe('Acme Print Ltd')->gstin->toBe('24AAAAA0000A1Z5');
});

describe('cancelling a subscription bill', function () {
    beforeEach(function () {
        $customer = Organization::factory()->customer()->create(['assigned_user_id' => $this->admin->id]);
        $this->bill = CompanyQuotation::factory()->create([
            'organization_id' => $this->provider->id,
            'lead_id' => Lead::factory()->create(['organization_id' => $this->provider->id])->id,
            'status' => QuotationStatus::Approved,
            'subtotal' => 10000, 'discount' => 0, 'tax' => 1800, 'grand_total' => 11800,
        ]);
        $this->order = SubscriptionOrder::factory()->create([
            'company_subscription_id' => CompanySubscription::factory()->create(['organization_id' => $customer->id])->id,
            'organization_id' => $customer->id,
            'status' => SubscriptionOrderStatus::AwaitingPayment,
            'company_quotation_id' => $this->bill->id,
        ]);
    });

    it('cancels an unpaid bill and supersedes its quotation', function () {
        $this->actingAs($this->admin)->delete(route('company.customer-success.orders.destroy', $this->order))->assertSessionHasNoErrors();

        expect($this->order->fresh()->status)->toBe(SubscriptionOrderStatus::Cancelled)
            ->and($this->bill->fresh()->status)->toBe(QuotationStatus::Superseded);
    });

    it('refuses to cancel once money has been received, and keeps the payment', function () {
        $this->actingAs($this->admin)->post(route('company.customer-success.orders.payments.store', $this->order), ['amount' => 5000, 'gateway' => 'bank_transfer'])->assertSessionHasNoErrors();
        $payments = Payment::count();
        $ledger = CommercialPayment::count();

        $this->actingAs($this->admin)->delete(route('company.customer-success.orders.destroy', $this->order))->assertSessionHasErrors('order');

        expect($this->order->fresh()->status)->toBe(SubscriptionOrderStatus::AwaitingPayment)
            ->and(Payment::count())->toBe($payments)
            ->and(CommercialPayment::count())->toBe($ledger);
    });

    it('is not reachable by someone without account authority', function () {
        $this->actingAs($this->nobody)->delete(route('company.customer-success.orders.destroy', $this->order))->assertForbidden();
        expect($this->order->fresh()->status)->toBe(SubscriptionOrderStatus::AwaitingPayment);
    });
});
