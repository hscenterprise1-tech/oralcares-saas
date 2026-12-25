<?php

namespace App\Jobs;

use App\Models\CompanyRecurringExpense;
use App\Models\User;
use App\Services\Finance\ExpenseService;
use App\Services\People\WorkplaceNotifier;
use App\Shared\Notification\Enums\NotificationCategory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Raise each recurring bill on its due date, as a submitted expense: somebody
 * still approves it before it is paid.
 */
class RaiseRecurringExpensesJob implements ShouldQueue
{
    use Queueable;

    public function handle(ExpenseService $expenses, WorkplaceNotifier $notifier): void
    {
        $today = now('Asia/Kolkata')->toDateString();
        $raised = 0;

        $ids = CompanyRecurringExpense::where('is_active', true)->whereDate('next_due_on', '<=', $today)->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $today, $expenses, &$raised): void {
                $bill = CompanyRecurringExpense::whereKey($id)->lockForUpdate()->first();

                /* Re-read under the lock, so a second run raises nothing. */
                if (! $bill || ! $bill->is_active || $bill->next_due_on->toDateString() > $today) {
                    return;
                }

                $expenses->submit([
                    'description' => $bill->description,
                    'category' => $bill->category,
                    'amount' => $bill->amount,
                    'tax_amount' => $bill->tax_amount,
                    'vendor_id' => $bill->vendor_id,
                    'expense_date' => $bill->next_due_on->toDateString(),
                    'notes' => 'Raised from a recurring bill.',
                ], User::find($bill->created_by), mayAutoApprove: false);

                $bill->update(['next_due_on' => $bill->dateAfter($bill->next_due_on)]);
                $raised++;
            });
        }

        if ($raised > 0) {
            $notifier->send(
                $notifier->holders('approve-expenses'),
                'Recurring bills to approve',
                $raised === 1 ? 'One recurring bill fell due.' : "{$raised} recurring bills fell due.",
                route('company.finance.expenses.index'),
                NotificationCategory::APPROVAL,
            );
        }
    }
}
