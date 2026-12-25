<?php

use App\ClinicRole;
use App\Models\ClinicExpense;
use App\Models\ClinicExpenseCategory;
use App\Models\PatientBillingPayment;
use App\Services\BillingService;
use App\Services\Reports\ClinicReports;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * The same money, read on the Dashboard, the Billing page and the reports,
 * by the owner and by whoever collects it: one set of figures.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('money-consistency');
    $this->owner = [$this->f->owner, $this->f->session];
    $this->as = function (array $member) {
        app()->forgetScopedInstances();
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }

        return $this->actingAs($member[0]->fresh())->withSession($member[1]);
    };

    $bill = fn (string $name, float $amount) => app(BillingService::class)->createBill($this->f->clinic, $this->f->patient($name, 'Money'), $this->f->branch, [['description' => 'Work', 'quantity' => 1, 'unit_price' => $amount]]);
    // Yesterday: 500, unpaid. Today: 1000, of which 400 is paid and 100 given back.
    $this->travelTo(CarbonImmutable::parse('2026-10-14 11:00', 'Asia/Kolkata'));
    $bill('Older', 500);
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->bill = $bill('Today', 1000);
    ($this->as)($this->owner)->post("/clinic/billing/bills/{$this->bill->id}/payments", ['amount' => 400, 'method' => 'cash'])->assertSessionHasNoErrors();
    ($this->as)($this->owner)->post("/clinic/billing/bills/{$this->bill->id}/refunds", ['amount' => 100, 'reason' => 'Overcharged', 'method' => 'cash'])->assertSessionHasNoErrors();
    $category = ClinicExpenseCategory::query()->withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Supplies']);
    ClinicExpense::query()->withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'category_id' => $category->id, 'title' => 'Gloves',
        'amount' => 300, 'spent_on' => '2026-10-15', 'status' => ClinicExpense::APPROVED, 'created_by' => $this->f->owner->id,
    ]);

    $this->figures = function (array $member): array {
        $widgets = [];
        ($this->as)($member)->get('/clinic/dashboard')->assertOk()->assertInertia(function (Assert $page) use (&$widgets) {
            $page->loadDeferredProps(function (Assert $reload) use (&$widgets) {
                $widgets = $reload->toArray()['props']['widgets'];
            });
        });

        return collect(['revenue_today', 'collection_today', 'outstanding'])->mapWithKeys(fn (string $id) => [$id => isset($widgets[$id]) ? (float) $widgets[$id]['value'] : null])->all();
    };
});

test('everyone who may see money sees the same figures on the Dashboard', function () {
    $expected = ($this->figures)($this->owner);

    expect(PatientBillingPayment::query()->withoutGlobalScopes()->count())->toBeGreaterThan(0)
        ->and($expected['revenue_today'])->toBe(1000.0)
        ->and($expected['outstanding'])->toBeGreaterThan(0.0);

    foreach ([ClinicRole::Receptionist, ClinicRole::BillingStaff] as $role) {
        // Which of the three a role is shown differs; what is shown never does.
        $shown = array_filter(($this->figures)($this->f->memberWithRole($role)), fn (?float $value) => $value !== null);
        expect($shown)->not->toBeEmpty()->and($shown)->toBe(array_intersect_key($expected, $shown));
    }
});

test('the Dashboard agrees with the Billing page and the reports', function () {
    $dashboard = ($this->figures)($this->owner);

    $billing = [];
    ($this->as)($this->owner)->get('/clinic/billing?view=collections&from=2026-10-15&to=2026-10-15')->assertOk()->assertInertia(function (Assert $page) use (&$billing) {
        $billing = $page->toArray()['props'];
    });
    expect((float) $billing['totals']['collected'])->toBe($dashboard['collection_today']);

    $reports = app(ClinicReports::class);
    $filters = [...$reports->filters($this->f->clinic, ['from' => '2026-10-01', 'to' => '2026-10-31'], null), 'money' => true];
    $open = $reports->build($this->f->clinic, 'finance_outstanding', $filters, 100);
    expect(round(collect($open['rows'])->sum('outstanding'), 2))->toBe($dashboard['outstanding']);

    $expenses = $reports->build($this->f->clinic, 'expenses', $filters, 100);
    expect(round(collect($expenses['rows'])->where('by', 'Category')->sum('amount'), 2))->toBe(300.0);
});
