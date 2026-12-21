<?php

use App\Models\Clinic;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\User;
use App\Services\CommercialInvoiceService;
use App\SubscriptionStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

/**
 * The package form tells the person typing a price whether GST is inside it.
 * That sentence has to be true of the invoice that price produces, under either
 * `commercial.prices_include_gst` setting.
 */
it('tells the package form which way billing treats the price, and billing does exactly that', function (bool $includesGst, float $invoiceTotal, float $gstOnInvoice) {
    Event::fake();
    config(['commercial.prices_include_gst' => $includesGst, 'commercial.default_gst_rate' => 18.00]);

    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    $this->actingAs($admin)->get(route('company.admin.packages.index'))
        ->assertInertia(fn ($page) => $page->where('pricesIncludeGst', $includesGst)->where('gstRate', 18));

    $plan = CompanyPlan::create(['name' => 'Dental Standard', 'key' => 'dental-standard-gst', 'price' => 11800, 'billing_period' => 'monthly', 'version' => '1.0']);
    $subscription = CompanySubscription::create([
        'clinic_id' => Clinic::factory()->create()->id, 'company_plan_id' => $plan->id, 'status' => SubscriptionStatus::Active,
        'starts_at' => now(), 'ends_at' => now()->addMonth(), 'max_users' => 5, 'max_doctors' => 2, 'max_branches' => 1, 'storage_limit_gb' => 10,
    ]);

    $invoice = app(CommercialInvoiceService::class)->generateInvoice($subscription);

    expect((float) $invoice->final_amount)->toBe($invoiceTotal)
        ->and((float) $invoice->tax_amount)->toBe($gstOnInvoice);
})->with([
    'GST inside the price (the default)' => [true, 11800.0, 1800.0],
    'GST added on top' => [false, 13924.0, 2124.0],
]);

it('uses the inclusive wording by default, matching the setting shipped in config', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    expect(config('commercial.prices_include_gst'))->toBeTrue();

    $this->actingAs($admin)->get(route('company.admin.packages.index'))
        ->assertInertia(fn ($page) => $page->where('pricesIncludeGst', true));
});
