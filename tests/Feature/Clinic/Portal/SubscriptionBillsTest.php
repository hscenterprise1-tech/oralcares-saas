<?php

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

test('the owner sees their own bills with what was paid on each, and not another clinic\'s', function () {
    $f = ReceptionFixture::make('bills');
    $other = ReceptionFixture::make('other-bills');
    $bill = fn ($clinic, string $number, string $status = 'issued') => CommercialInvoice::query()->create([
        'clinic_id' => $clinic->id, 'invoice_number' => $number, 'status' => $status, 'amount' => 1000, 'final_amount' => 1180, 'issued_at' => now(), 'due_date' => now()->addDays(7),
    ]);
    $mine = $bill($f->clinic, 'INV-1');
    $bill($f->clinic, 'INV-DRAFT', 'draft');
    $bill($other->clinic, 'INV-OTHER');
    $pay = fn (string $type, float $amount) => CommercialPayment::create([
        'clinic_id' => $f->clinic->id, 'commercial_invoice_id' => $mine->id, 'payment_type' => $type,
        'amount' => $amount, 'payment_method' => 'upi', 'paid_at' => now(),
    ]);
    $pay('deal', 500);

    $this->actingAs($f->owner)->withSession($f->session)->get(route('clinic.subscription.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('bills', 1)
            ->where('bills.0.number', 'INV-1')
            ->where('bills.0.amount', 1180)
            ->where('bills.0.paid', 500)
            ->where('bills.0.payments.0.method', 'UPI'));
});

test('the plan lists lab work once, though the catalogue has it as two features', function () {
    $f = ReceptionFixture::make('plan-features');
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect([['Lab', 'lab'], ['Laboratory', 'laboratory'], ['Billing', 'billing']])->map(fn (array $row) => CompanyFeature::query()->updateOrCreate(['key' => $row[1]], ['name' => $row[0], 'is_active' => true])->id));
    CompanySubscription::factory()->create(['clinic_id' => $f->clinic->id, 'company_plan_id' => $plan->id]);

    $this->actingAs($f->owner)->withSession($f->session)->get(route('clinic.subscription.index'))
        ->assertInertia(fn (Assert $page) => $page->where('includes', ['Billing', 'Lab work']));
});

test('the plan shows the monthly price with GST put back by the configured rate, not the stored pre-GST figure', function () {
    $f = ReceptionFixture::make('plan-price');
    $plan = CompanyPlan::factory()->create(['price' => 2500, 'billing_period' => 'monthly']);
    CompanySubscription::factory()->create(['clinic_id' => $f->clinic->id, 'company_plan_id' => $plan->id, 'mrr' => 2118.64]);
    $show = fn () => $this->actingAs($f->owner)->withSession($f->session)->get(route('clinic.subscription.index'));

    $show()->assertInertia(fn (Assert $page) => $page->where('plan.monthly', 2500)->where('plan.monthly_includes_gst', true));

    config(['commercial.default_gst_rate' => 12.0]);
    $show()->assertInertia(fn (Assert $page) => $page->where('plan.monthly', 2372.88));

    config(['commercial.prices_include_gst' => false]);
    $show()->assertInertia(fn (Assert $page) => $page->where('plan.monthly', 2118.64)->where('plan.monthly_includes_gst', false));
});

test('a subscription sold at its own price shows that price with GST, not the plan list price', function () {
    $f = ReceptionFixture::make('plan-custom-price');
    $plan = CompanyPlan::factory()->create(['price' => 2500, 'billing_period' => 'monthly']);
    CompanySubscription::factory()->create(['clinic_id' => $f->clinic->id, 'company_plan_id' => $plan->id, 'mrr' => 1000]);

    $this->actingAs($f->owner)->withSession($f->session)->get(route('clinic.subscription.index'))
        ->assertInertia(fn (Assert $page) => $page->where('plan.monthly', 1180));
});
