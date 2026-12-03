<?php

declare(strict_types=1);

use App\Models\CommercialInvoice;
use App\Models\CompanyEmployee;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CompanyRoleService;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/*
 * One list of money owed, and one way to record that it came in.
 */
beforeEach(function () {
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();

    $this->staff = function (string $role): User {
        $user = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
        CompanyEmployee::factory()->create(['user_id' => $user->id]);
        app(CompanyRoleService::class)->assign($user, Role::findByName($role, 'web'));

        return $user;
    };

    $this->collector = ($this->staff)('Finance Executive');
    $this->lead = Lead::factory()->create(['organization_id' => $this->provider->id, 'company_name' => 'Northgate Dental']);
});

function agreedBill(array $overrides = []): CompanyQuotation
{
    return CompanyQuotation::factory()->create(array_merge([
        'organization_id' => test()->provider->id,
        'lead_id' => test()->lead->id,
        'status' => QuotationStatus::Approved,
        'subtotal' => 1000,
        'discount' => 0,
        'tax' => 180,
        'grand_total' => 1180,
        'valid_until' => now()->addDays(10),
    ], $overrides));
}

it('lists every agreed bill still owed, late ones first', function () {
    agreedBill(['valid_until' => now()->addDays(10)]);
    $late = agreedBill(['valid_until' => now()->subDays(3)]);
    agreedBill(['status' => QuotationStatus::Draft]);

    $this->actingAs($this->collector)
        ->get(route('company.finance.payments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('view', 'due')
            ->has('due.rows', 2)
            ->where('due.rows.0.id', $late->id)
            ->where('due.rows.0.is_late', true)
            ->where('due.rows.0.can_pay', true)
            ->where('due.totals.amount', 2360)
            ->where('due.totals.late', 1));
});

it('records a part payment and keeps the rest owed', function () {
    $bill = agreedBill();

    $this->actingAs($this->collector)
        ->post(route('company.finance.payments.store', $bill), ['amount' => 500, 'gateway' => 'upi'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->collector)
        ->get(route('company.finance.payments.index'))
        ->assertInertia(fn ($page) => $page->where('due.rows.0.balance', 680));

    expect(CommercialInvoice::count())->toBe(0);
});

it('raises the invoice and drops the bill once it is paid in full', function () {
    $bill = agreedBill();

    $this->actingAs($this->collector)
        ->post(route('company.finance.payments.store', $bill), ['amount' => 1180, 'gateway' => 'bank_transfer', 'transaction_id' => 'UTR-9'])
        ->assertSessionHasNoErrors();

    expect(CommercialInvoice::count())->toBe(1);

    $this->actingAs($this->collector)
        ->get(route('company.finance.payments.index'))
        ->assertInertia(fn ($page) => $page->where('due.totals.count', 0)->where('view', 'received'));
});

it('takes no money against a bill nobody agreed to', function () {
    $draft = agreedBill(['status' => QuotationStatus::Draft]);

    $this->actingAs($this->collector)
        ->post(route('company.finance.payments.store', $draft), ['amount' => 100, 'gateway' => 'cash'])
        ->assertSessionHasErrors('amount');
});

it('keeps recording money to people who may', function () {
    $bill = agreedBill();

    $this->actingAs(($this->staff)('Sales Executive'))
        ->post(route('company.finance.payments.store', $bill), ['amount' => 100, 'gateway' => 'cash'])
        ->assertForbidden();
});
