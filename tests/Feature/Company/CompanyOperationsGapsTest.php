<?php

declare(strict_types=1);

use App\ExpenseStatus;
use App\Jobs\RaiseRecurringExpensesJob;
use App\Mail\SupportReplyMail;
use App\Models\CommercialInvoice;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyGoal;
use App\Models\CompanyRecurringExpense;
use App\Models\CompanyReview;
use App\Models\CompanySupportReply;
use App\Models\CompanyVendor;
use App\Models\CompanyWorkItem;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Services\Support\SupportTicketService;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();

    $this->person = function (?string $role = null): CompanyEmployee {
        $user = User::factory()->companyUser()->create(['organization_id' => $this->provider->id]);
        $employee = CompanyEmployee::factory()->create(['user_id' => $user->id]);

        if ($role !== null) {
            app(CompanyRoleService::class)->assign($user, Role::findByName($role, 'web'));
        }

        return $employee;
    };
});

it('raises a repeating bill once on its date and keeps the month end', function () {
    $this->travelTo('2026-01-31 06:00:00');
    $finance = ($this->person)('Finance Manager')->user->fresh();

    $this->actingAs($finance)->post(route('company.finance.vendors.store'), ['name' => 'Host Co'])->assertSessionHasNoErrors();

    $this->actingAs($finance)->post(route('company.finance.recurring.store'), [
        'vendor_id' => CompanyVendor::sole()->id,
        'description' => 'Hosting',
        'category' => 'infrastructure',
        'amount' => 1180,
        'tax_amount' => 180,
        'frequency' => 'monthly',
        'next_due_on' => '2026-01-31',
    ])->assertSessionHasNoErrors();

    app()->call([new RaiseRecurringExpensesJob, 'handle']);
    app()->call([new RaiseRecurringExpensesJob, 'handle']);

    $expense = CompanyExpense::sole();
    $bill = CompanyRecurringExpense::sole();

    expect($expense->status)->toBe(ExpenseStatus::Submitted)
        ->and($expense->vendor_id)->toBe($bill->vendor_id)
        ->and((float) $expense->tax_amount)->toBe(180.0)
        ->and($bill->next_due_on->toDateString())->toBe('2026-02-28');

    $this->travelTo('2026-02-28 06:00:00');
    app()->call([new RaiseRecurringExpensesJob, 'handle']);

    expect($bill->fresh()->next_due_on->toDateString())->toBe('2026-03-31');
});

it('does not raise the missed months when a stopped bill is resumed', function () {
    $this->travelTo('2026-05-10 06:00:00');
    $finance = ($this->person)('Finance Manager')->user->fresh();
    $bill = CompanyRecurringExpense::create([
        'description' => 'Rent', 'category' => 'office', 'amount' => 100, 'frequency' => 'monthly',
        'next_due_on' => '2026-01-01', 'anchor_day' => 1, 'is_active' => false, 'created_by' => $finance->id,
    ]);

    $this->actingAs($finance)->post(route('company.finance.recurring.toggle', $bill));
    app()->call([new RaiseRecurringExpensesJob, 'handle']);

    expect($bill->fresh()->next_due_on->toDateString())->toBe('2026-06-01')
        ->and(CompanyExpense::count())->toBe(0);
});

it('totals the month’s billed GST and leaves cancelled invoices out', function () {
    $finance = ($this->person)('Finance Manager')->user->fresh();
    $invoice = fn (string $number, string $status, string $issued) => CommercialInvoice::create([
        'invoice_number' => $number, 'status' => $status, 'amount' => 1000, 'final_amount' => 1180,
        'taxable_amount' => 1000, 'gst_rate' => 18, 'cgst_amount' => 90, 'sgst_amount' => 90, 'igst_amount' => 0, 'tax_amount' => 180,
        'issued_at' => $issued, 'due_date' => '2026-05-15',
    ]);
    $invoice('INV-1', 'paid', '2026-04-30 23:00:00');
    $invoice('INV-2', 'cancelled', '2026-04-10 10:00:00');
    $invoice('INV-3', 'issued', '2026-05-01 00:00:00');

    $this->actingAs($finance)->get(route('company.finance.gst.index', ['month' => '2026-04']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('invoices', 1)->where('totals.cgst', 90)->where('totals.tax', 180)->where('totals.unsplit', 0)->where('totals.total', 1180));

    expect($this->actingAs($finance)->get(route('company.finance.gst.export', ['month' => '2026-04']))->streamedContent())
        ->toContain('INV-1')
        ->not->toContain('INV-2');
});

it('keeps vendors, GST and the support library from staff without the permission', function () {
    $staff = ($this->person)()->user;

    $this->actingAs($staff)->get(route('company.finance.vendors.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('company.finance.gst.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('company.support.library.index'))->assertForbidden();
    $this->actingAs($staff)->post(route('company.support.library.store'), ['kind' => 'reply', 'title' => 'x', 'body' => 'y'])->assertForbidden();

    expect(CompanySupportReply::count())->toBe(0);
});

it('shows a task to its two people only and lets the assignee finish it', function () {
    $giver = ($this->person)();
    $doer = ($this->person)();
    $outsider = ($this->person)();

    $this->actingAs($giver->user)->post(route('company.work.store'), ['title' => 'Send the report', 'assignee_id' => $doer->id, 'priority' => 'high'])
        ->assertSessionHasNoErrors();
    $task = CompanyWorkItem::sole();

    $this->actingAs($doer->user)->get(route('company.work.index'))->assertInertia(fn ($page) => $page->has('tasks', 1)->where('tasks.0.mine', true));
    $this->actingAs($outsider->user)->get(route('company.work.index'))->assertInertia(fn ($page) => $page->has('tasks', 0));
    $this->actingAs($outsider->user)->post(route('company.work.toggle', $task))->assertForbidden();
    $this->actingAs($doer->user)->delete(route('company.work.destroy', $task))->assertForbidden();
    $this->actingAs($doer->user)->post(route('company.work.toggle', $task));

    expect($task->fresh()->done_at)->not->toBeNull();
});

it('hides a review until HR shares it, and from colleagues after', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();
    $employee = ($this->person)();
    $colleague = ($this->person)();

    $this->actingAs($hr)->post(route('company.performance.reviews.store'), ['employee_id' => $employee->id, 'period' => 'H1', 'rating' => 4])
        ->assertSessionHasNoErrors();
    $review = CompanyReview::sole();

    $this->actingAs($employee->user)->get(route('company.performance.index'))->assertInertia(fn ($page) => $page->has('reviews', 0));
    $this->actingAs($hr)->post(route('company.performance.reviews.share', $review));
    $this->actingAs($employee->user)->get(route('company.performance.index'))->assertInertia(fn ($page) => $page->has('reviews', 1));
    $this->actingAs($colleague->user)->get(route('company.performance.index'))->assertInertia(fn ($page) => $page->has('reviews', 0));
});

it('lets a person move their own goal but not set or move another’s', function () {
    $hr = ($this->person)('HR Manager')->user->fresh();
    $employee = ($this->person)();
    $colleague = ($this->person)();

    $this->actingAs($hr)->post(route('company.performance.goals.store'), ['employee_id' => $employee->id, 'title' => 'Close ten demos'])
        ->assertSessionHasNoErrors();
    $goal = CompanyGoal::sole();

    $this->actingAs($employee->user)->post(route('company.performance.goals.store'), ['employee_id' => $employee->id, 'title' => 'x'])->assertForbidden();
    $this->actingAs($colleague->user)->post(route('company.performance.goals.progress', $goal), ['progress' => 100])->assertForbidden();
    $this->actingAs($employee->user)->post(route('company.performance.goals.progress', $goal), ['progress' => 50]);

    expect($goal->fresh()->progress)->toBe(50);
});

it('emails the reporter a reply and never an internal note', function () {
    Mail::fake();
    $agent = ($this->person)('Support Manager')->user->fresh();
    $ticket = app(SupportTicketService::class)->open(['subject' => 'Login', 'priority' => 'normal', 'reporter_email' => 'customer@example.test'], $agent);

    $this->actingAs($agent)->post(route('company.support.comment', $ticket), ['body' => 'Private', 'is_internal' => true]);
    Mail::assertNothingQueued();

    $this->actingAs($agent)->post(route('company.support.comment', $ticket), ['body' => 'Try again now.', 'is_internal' => false])
        ->assertSessionHasNoErrors();

    Mail::assertQueued(SupportReplyMail::class, fn (SupportReplyMail $mail) => $mail->hasTo('customer@example.test') && str_contains($mail->render(), 'Try again now.'));
    Mail::assertQueuedCount(1);
});

it('edits a repeating bill and keeps its month-end anchor while the date is untouched', function () {
    $this->travelTo('2026-02-10 06:00:00');
    $finance = ($this->person)('Finance Manager')->user->fresh();
    $bill = CompanyRecurringExpense::create([
        'description' => 'Rent', 'category' => 'office', 'amount' => 100, 'frequency' => 'monthly',
        'next_due_on' => '2026-02-28', 'anchor_day' => 31, 'created_by' => $finance->id,
    ]);
    $changes = ['description' => 'Office rent', 'category' => 'office', 'amount' => 250, 'frequency' => 'monthly', 'next_due_on' => '2026-02-28'];

    $this->actingAs($finance)->put(route('company.finance.recurring.update', $bill), $changes)->assertSessionHasNoErrors();

    expect((float) $bill->fresh()->amount)->toBe(250.0)
        ->and($bill->fresh()->description)->toBe('Office rent')
        ->and($bill->fresh()->anchor_day)->toBe(31);

    $this->actingAs($finance)->put(route('company.finance.recurring.update', $bill), ['next_due_on' => '2026-03-05'] + $changes)->assertSessionHasNoErrors();

    expect($bill->fresh()->anchor_day)->toBe(5);
});
