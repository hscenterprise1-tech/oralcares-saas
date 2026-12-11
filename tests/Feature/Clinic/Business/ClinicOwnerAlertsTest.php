<?php

use App\Models\ClinicExpense;
use App\Models\ClinicPayrollPeriod;
use App\Models\ClinicSalaryStructure;
use App\Models\ClinicWhatsAppMessage;
use App\Models\ClinicWhatsAppSettings;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\WhatsAppConnection;
use App\Models\WhatsAppTemplate;
use App\PaymentMethod;
use App\Services\Billing\DayClosing;
use App\Services\BillingService;
use App\Services\Business\ClinicExpenses;
use App\Services\Business\ClinicOwnerAlerts;
use App\Services\Inventory\ClinicInventory;
use App\Services\PaymentService;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\Shared\Notification\Models\EnterpriseNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
    $this->salaried = fn () => ClinicSalaryStructure::query()->withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $this->f->doctorA->id, 'salary_type' => 'monthly', 'base_amount' => 20000, 'effective_from' => '2026-01-01', 'created_by' => $this->f->owner->id,
    ]);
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

test('on the 1st the owner gets last month\'s payroll as a draft, once', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 07:00', 'Asia/Kolkata'));
    ($this->salaried)();

    $this->artisan('clinic:open-payroll')->assertSuccessful();
    $this->artisan('clinic:open-payroll')->assertSuccessful();

    $notice = ($this->inbox)()->sole();
    expect($notice->title)->toBe('October salaries are ready to check');
    expect($notice->data['message'])->toContain('1 person, ₹20,000 to pay');
    expect(ClinicPayrollPeriod::query()->withoutGlobalScopes()->sole()->status)->toBe('draft');
});

test('no payroll draft when nobody has a salary, or when the owner turned it off', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 07:00', 'Asia/Kolkata'));
    expect($this->alerts->payrollDraft($this->f->clinic))->toBe(0);

    ($this->salaried)();
    $this->actingAs($this->f->owner)->withSession($this->f->session)
        ->put('/clinic/admin/settings/automation', ['auto_no_show' => true, 'no_show_after_minutes' => 30, 'recall_months' => 6, 'payroll_draft' => false])
        ->assertSessionHasNoErrors();

    expect($this->alerts->payrollDraft($this->f->clinic->fresh()))->toBe(0);
    expect(ClinicPayrollPeriod::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('on the 1st the owner is told last month\'s profit, once', function () {
    $bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Implant', 'quantity' => 1, 'unit_price' => 30000]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 30000);
    $this->travelTo(CarbonImmutable::parse('2026-11-01 08:00', 'Asia/Kolkata'));
    ($this->salaried)();
    $this->artisan('clinic:open-payroll')->assertSuccessful();

    $this->artisan('clinic:monthly-report')->assertSuccessful();
    $this->artisan('clinic:monthly-report')->assertSuccessful();

    $report = ($this->inbox)()->firstWhere('title', 'October: a profit of ₹10,000');
    expect($report)->not->toBeNull()
        ->and($report->data['message'])->toContain('Collected ₹30,000', 'Salaries ₹20,000 (not final)')
        ->and(($this->inbox)())->toHaveCount(2);
});

test('no monthly report for a month with no money, or when the owner turned it off', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 08:00', 'Asia/Kolkata'));
    expect($this->alerts->monthlyReport($this->f->clinic))->toBe(0);

    ($this->salaried)();
    $this->alerts->payrollDraft($this->f->clinic);
    $this->actingAs($this->f->owner)->withSession($this->f->session)
        ->put('/clinic/admin/settings/automation', ['auto_no_show' => true, 'no_show_after_minutes' => 30, 'recall_months' => 6, 'monthly_report' => false])
        ->assertSessionHasNoErrors();

    expect($this->alerts->monthlyReport($this->f->clinic->fresh()))->toBe(0);
});

test('next morning the owner hears of money taken yesterday that nobody counted, once', function () {
    $bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 1200]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 1200);
    $this->travelTo(CarbonImmutable::parse('2026-10-23 09:00', 'Asia/Kolkata'));

    $this->artisan('clinic:owner-alerts --morning')->assertSuccessful();
    $this->artisan('clinic:owner-alerts --morning')->assertSuccessful();

    $alert = ($this->inbox)()->sole();
    expect($alert->title)->toBe('Yesterday was not closed')
        ->and($alert->data['message'])->toBe('₹1,200 was collected on Thu 22 Oct, ₹1,200 of it in cash. Close the day to check the cash matches.');
});

test('no reminder when yesterday was closed, took no money, or the owner turned it off', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-23 09:00', 'Asia/Kolkata'));
    expect($this->alerts->dayNotClosed($this->f->clinic))->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-10-22 21:00', 'Asia/Kolkata'));
    $bill = app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Filling', 'quantity' => 1, 'unit_price' => 900]]);
    app(PaymentService::class)->recordPayment($bill->fresh(), PaymentMethod::Cash, 900);
    $this->travelTo(CarbonImmutable::parse('2026-10-23 09:00', 'Asia/Kolkata'));

    $this->actingAs($this->f->owner)->withSession($this->f->session)
        ->put('/clinic/admin/settings/automation', ['auto_no_show' => true, 'no_show_after_minutes' => 30, 'recall_months' => 6, 'day_closing_alert' => false])
        ->assertSessionHasNoErrors();
    expect($this->alerts->dayNotClosed($this->f->clinic->fresh()))->toBe(0);

    $this->f->clinic->update(['communication_config' => []]);
    app(DayClosing::class)->close($this->f->clinic->fresh(), $this->f->branch, '2026-10-22', 900, null, null);
    expect($this->alerts->dayNotClosed($this->f->clinic->fresh()))->toBe(0)
        ->and(($this->inbox)())->toBeEmpty();
});

test('the owner turns both off on the automation page', function () {
    $this->actingAs($this->f->owner)->withSession($this->f->session)
        ->put('/clinic/admin/settings/automation', ['auto_no_show' => true, 'no_show_after_minutes' => 30, 'recall_months' => 6, 'day_summary' => false, 'stock_alerts' => false])
        ->assertSessionHasNoErrors();

    $clinic = $this->f->clinic->fresh();
    expect($this->alerts->daySummaryEnabled($clinic))->toBeFalse()
        ->and($this->alerts->stockAlertsEnabled($clinic))->toBeFalse();
});

test('the day\'s money also goes to the owner\'s own WhatsApp, once, only when they asked for it', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OWNER1']]], 200)]);
    $shared = WhatsAppConnection::create(['mode' => WhatsAppConnection::SHARED, 'label' => 'OralCares common', 'display_phone_number' => '919000000001',
        'phone_number_id' => 'PN-SHARED', 'business_account_id' => 'WABA-1', 'access_token' => 'EAA-shared', 'status' => 'active']);
    WhatsAppTemplate::create(['whatsapp_connection_id' => $shared->id, 'automation_key' => 'owner_day_summary', 'name' => 'oc_owner_day_summary',
        'body' => ClinicWhatsApp::catalog()['owner_day_summary']['body'], 'status' => 'approved']);
    ClinicWhatsAppSettings::query()->withoutGlobalScopes()->updateOrCreate(['clinic_id' => $this->f->clinic->id], ['enabled' => true, 'mode' => 'common', 'automations' => [], 'require_opt_in' => true]);
    $this->f->owner->update(['phone' => '98111 00099']);
    app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Scaling', 'quantity' => 1, 'unit_price' => 800]]);

    // Off until the owner asks.
    $this->alerts->daySummary($this->f->clinic);
    expect(ClinicWhatsAppMessage::query()->withoutGlobalScopes()->count())->toBe(0);

    $this->f->clinic->update(['communication_config' => ['owner_whatsapp' => true]]);
    $this->alerts->daySummary($this->f->clinic->fresh());
    $this->alerts->daySummary($this->f->clinic->fresh());

    $message = ClinicWhatsAppMessage::query()->withoutGlobalScopes()->sole();
    expect($message->recipient_phone)->toBe('919811100099')
        ->and($message->patient_id)->toBeNull()
        ->and($message->status)->toBe(ClinicWhatsAppMessage::SENT)
        ->and($message->preview)->toContain('You collected');
});

test('an owner report that cannot go on WhatsApp is kept as skipped, with the reason', function () {
    $this->f->clinic->update(['communication_config' => ['owner_whatsapp' => true]]);
    app(BillingService::class)->createBill($this->f->clinic, $this->f->patient(), $this->f->branch, [['description' => 'Scaling', 'quantity' => 1, 'unit_price' => 800]]);

    $this->alerts->daySummary($this->f->clinic->fresh());

    $message = ClinicWhatsAppMessage::query()->withoutGlobalScopes()->sole();
    expect($message->status)->toBe(ClinicWhatsAppMessage::SKIPPED)->and($message->failure_reason)->toBe('WhatsApp is off for this clinic.')
        ->and(($this->inbox)())->toHaveCount(1);
});
