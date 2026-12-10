<?php

use App\Models\ClinicExpense;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\PaymentMethod;
use App\Services\BillingService;
use App\Services\Business\ClinicExpenses;
use App\Services\Business\ClinicOwnerAlerts;
use App\Services\Inventory\ClinicInventory;
use App\Services\PaymentService;
use App\Shared\Notification\Models\EnterpriseNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReceptionFixture;

/**
 * The owner's evening: the day's money once, and stock that needs attention
 * once a week unless it changes. A clinic can turn either off.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 21:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('owner-alerts');
    $this->alerts = app(ClinicOwnerAlerts::class);
    $this->inbox = fn () => EnterpriseNotification::query()->where('notifiable_id', $this->f->owner->id)->get();
    $this->withPlan = function (array $features) {
        $plan = CompanyPlan::factory()->create();
        $plan->features()->sync(collect($features)->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
        CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);
    };
    $this->item = fn (string $name, float $minimum = 5) => app(ClinicInventory::class)->createItem($this->f->clinic, $this->f->owner, ['name' => $name, 'category' => 'consumables', 'unit' => 'box', 'minimum_stock' => $minimum]);
    $this->receive = fn ($item, float $quantity) => app(ClinicInventory::class)->receive($this->f->clinic, $this->f->branch, $this->f->owner, $item, $quantity);
});

test('the owner is told once what the clinic collected, spent and has left today', function () {
    $bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Crown', 'quantity' => 1, 'unit_price' => 2000]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 1500);
    ClinicExpense::query()->withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id,
        'category_id' => app(ClinicExpenses::class)->categories($this->f->clinic)->first()->id,
        'title' => 'Gloves', 'amount' => 400, 'spent_on' => '2026-10-22', 'status' => 'paid', 'created_by' => $this->f->owner->id,
    ]);
    // SQLite keeps a time on a date column; MySQL does not.
    DB::table('clinic_expenses')->update(['spent_on' => '2026-10-22']);

    expect($this->alerts->daySummary($this->f->clinic))->toBe(1)
        ->and($this->alerts->daySummary($this->f->clinic))->toBe(0);

    $summary = ($this->inbox)()->sole();
    expect($summary->title)->toBe('Today you collected ₹1,500')
        ->and($summary->data['message'])->toContain('Spent ₹400', 'Left ₹1,100', '₹500 still owed', '0 bookings tomorrow');
});

test('no summary on a day nothing happened, or when the clinic turned it off', function () {
    expect($this->alerts->daySummary($this->f->clinic))->toBe(0);

    app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Scaling', 'quantity' => 1, 'unit_price' => 800]]);
    $this->f->clinic->update(['communication_config' => ['day_summary' => false]]);

    expect($this->alerts->daySummary($this->f->clinic->fresh()))->toBe(0)
        ->and(($this->inbox)())->toBeEmpty();
});

test('the owner hears of finished and low stock once, and again only when it changes', function () {
    ($this->withPlan)(['inventory']);
    ($this->receive)(($this->item)('Gloves'), 3);
    $masks = ($this->item)('Masks');
    ($this->receive)(($this->item)('Cotton'), 50);

    expect($this->alerts->stock($this->f->clinic))->toBe(1)
        ->and($this->alerts->stock($this->f->clinic))->toBe(0);

    $alert = ($this->inbox)()->sole();
    expect($alert->title)->toBe('2 stock items need attention')
        ->and($alert->data['message'])->toContain('Finished: Masks', 'Running low: Gloves')
        ->not->toContain('Cotton');

    ($this->receive)($masks, 2);

    expect($this->alerts->stock($this->f->clinic))->toBe(1);
});

test('no stock alert without stock in the plan, or when the clinic turned it off', function () {
    ($this->item)('Masks');

    ($this->withPlan)(['patients']);
    expect($this->alerts->stock($this->f->clinic))->toBe(0);

    CompanySubscription::query()->delete();
    ($this->withPlan)(['inventory']);
    $this->f->clinic->update(['communication_config' => ['stock_alerts' => false]]);
    expect($this->alerts->stock($this->f->clinic->fresh()))->toBe(0);
});

test('the owner turns both off on the automation page', function () {
    $this->actingAs($this->f->owner)->withSession($this->f->session)
        ->put('/clinic/admin/settings/automation', ['auto_no_show' => true, 'no_show_after_minutes' => 30, 'recall_months' => 6, 'day_summary' => false, 'stock_alerts' => false])
        ->assertSessionHasNoErrors();

    $clinic = $this->f->clinic->fresh();
    expect($this->alerts->daySummaryEnabled($clinic))->toBeFalse()
        ->and($this->alerts->stockAlertsEnabled($clinic))->toBeFalse();
});
