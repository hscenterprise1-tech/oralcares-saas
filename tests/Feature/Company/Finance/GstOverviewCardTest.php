<?php

declare(strict_types=1);

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * Finance → Overview carries this month's tax, and it must be the figure the GST report shows for the same month, for the
 * same reader; a reader who may not open the report is not sent it.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

function gstStaff(?string $role, array $permissions = []): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);

    if ($role) {
        app(CompanyRoleService::class)->assign($user, Role::findByName($role, 'web'));
    }

    foreach ($permissions as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function gstInvoice(string $status, float $taxable, float $tax, $issued): CommercialInvoice
{
    static $n = 0;
    $n++;

    return CommercialInvoice::create([
        'invoice_number' => 'INV-GST-'.$n, 'status' => $status, 'amount' => $taxable, 'taxable_amount' => $taxable, 'tax_amount' => $tax,
        'final_amount' => $taxable + $tax, 'gst_rate' => 18, 'cgst_amount' => $tax / 2, 'sgst_amount' => $tax / 2, 'igst_amount' => 0,
        'issued_at' => $issued, 'due_date' => now()->addDays(10)->toDateString(),
    ]);
}

it('shows this month\'s tax exactly as the GST report adds it up', function () {
    $finance = gstStaff('Finance Manager');
    gstInvoice('issued', 10000, 1800, now());
    gstInvoice('paid', 5000, 900, now());
    gstInvoice('draft', 7000, 1260, now());
    gstInvoice('cancelled', 7000, 1260, now());
    gstInvoice('issued', 4000, 720, now()->subMonthsNoOverflow(2));
    CommercialPayment::create(['amount' => 236, 'payment_method' => 'upi', 'payment_type' => 'credit_note', 'paid_at' => now(), 'transaction_reference' => 'CN-1']);
    CompanyExpense::create(['expense_number' => 'EXP-G1', 'description' => 'Hosting', 'category' => 'infrastructure', 'amount' => 1180, 'tax_amount' => 180, 'expense_date' => now()->toDateString(), 'status' => 'approved', 'submitted_by' => $finance->id]);
    CompanyExpense::create(['expense_number' => 'EXP-G2', 'description' => 'Not approved', 'category' => 'infrastructure', 'amount' => 590, 'tax_amount' => 90, 'expense_date' => now()->toDateString(), 'status' => 'submitted', 'submitted_by' => $finance->id]);

    $card = $this->actingAs($finance)->get(route('company.finance.overview'))->assertOk()->viewData('page')['props']['gst'];
    $report = $this->actingAs($finance)->get(route('company.finance.gst.index'))->assertOk()->viewData('page')['props']['totals'];

    expect($card['tax'])->toBe($report['tax'])->toBe(2700.0)
        ->and($card['taxable'])->toBe($report['taxable'])->toBe(15000.0)
        ->and($card['credit_notes'])->toBe($report['credit_notes'])->toBe(236.0)
        ->and($card['input_tax'])->toBe($report['input_tax'])->toBe(180.0)
        ->and($card['invoices'])->toBe(2)
        ->and($card['month'])->toBe(now('Asia/Kolkata')->format('Y-m'));
});

it('sends the card only to someone who may open the GST report', function () {
    gstInvoice('issued', 1000, 180, now());

    $withoutInvoices = gstStaff(null, ['view-finance']);

    expect($this->actingAs($withoutInvoices)->get(route('company.finance.overview'))->assertOk()->viewData('page')['props']['gst'])->toBeNull();
    $this->actingAs($withoutInvoices)->get(route('company.finance.gst.index'))->assertForbidden();
    expect($this->actingAs(gstStaff('Finance Manager'))->get(route('company.finance.overview'))->viewData('page')['props']['gst'])->not->toBeNull();
});
