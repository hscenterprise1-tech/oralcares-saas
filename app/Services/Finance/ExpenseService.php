<?php

namespace App\Services\Finance;

use App\ExpenseStatus;
use App\Models\CompanyExpense;
use App\Models\User;
use App\Services\People\WorkplaceNotifier;
use App\Services\Security\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Moving an expense through its life.
 *
 * The order lives in `ExpenseStatus` and nowhere else, so there is no path that
 * reaches Paid without passing an approval. Submitting no longer approves: the
 * old `expensesStore` wrote `approved` in the same request that created the
 * row, behind a read permission.
 *
 * What this deliberately does not do: post to any ledger, compute tax, or
 * reconcile against a bank. None of that exists in this system and inventing it
 * here would be inventing accounting.
 */
class ExpenseService
{
    public function __construct(private readonly WorkplaceNotifier $notifier) {}

    /**
     * The company's administrator may sign off their own claim only while
     * nobody else can approve one; otherwise it would wait for ever. The row
     * shows it: submitter and approver are the same person.
     */
    public function maySelfApprove(User $actor): bool
    {
        return $actor->isMasterAdmin() && ! $this->notifier->hasHolder('approve-expenses', $actor->id);
    }

    /**
     * Record a claim. It is submitted, not approved.
     *
     * @param  array{description: string, category: string, amount: numeric, expense_date: string, notes?: ?string, vendor_id?: ?int, tax_amount?: ?numeric}  $data
     */
    public function submit(array $data, ?User $actor = null, bool $mayAutoApprove = true): CompanyExpense
    {
        $expense = CompanyExpense::create([
            'expense_number' => 'EXP-'.Str::upper(Str::random(6)),
            'description' => $data['description'],
            'category' => $data['category'],
            'amount' => $data['amount'],
            'expense_date' => $data['expense_date'],
            'notes' => $data['notes'] ?? null,
            'submitted_by' => $actor?->id,
            'submitted_at' => now(),
            'vendor_id' => $data['vendor_id'] ?? null,
            'tax_amount' => $data['tax_amount'] ?? 0,
            'status' => ExpenseStatus::Submitted,
        ]);

        return $mayAutoApprove ? $this->approveIfSmall($expense, $actor) : $expense;
    }

    /**
     * A claim from a person, up to the company's limit, is approved as it is made.
     *
     * Off until the owner sets COMPANY_AUTO_APPROVE_EXPENSE_UP_TO. Nobody signs it, and the row says so: approved_by is
     * left empty, and an audit entry records the limit that applied. A recurring charge the system raised is never auto-approved: it still waits for a person.
     */
    protected function approveIfSmall(CompanyExpense $expense, ?User $actor): CompanyExpense
    {
        $limit = (float) config('company.auto_approve_expense_up_to', 0);

        if ($limit <= 0 || $actor === null || (float) $expense->amount > $limit) {
            return $expense;
        }

        $expense->update(['status' => ExpenseStatus::Approved, 'approved_at' => now(), 'approved_by' => null]);

        app(SecurityAudit::class)->record('company.expense_auto_approved', $expense, ['amount' => (float) $expense->amount, 'limit' => $limit]);

        return $expense->fresh();
    }

    /**
     * Move an expense along, recording who did it.
     *
     * @param  array{payment_reference?: ?string}  $context
     */
    public function transition(CompanyExpense $expense, ExpenseStatus $target, ?User $actor = null, array $context = []): CompanyExpense
    {
        if (! $expense->status->canTransitionTo($target)) {
            throw new InvalidArgumentException(
                "A {$expense->status->label()} expense cannot become {$target->label()}."
            );
        }

        /*
         * Separation of duties, enforced on the data rather than only in the
         * gate: the person who claimed an expense may not approve their own.
         */
        if ($target === ExpenseStatus::Approved
            && $actor !== null
            && $expense->submitted_by !== null
            && (int) $expense->submitted_by === (int) $actor->id
            && ! $this->maySelfApprove($actor)) {
            throw new InvalidArgumentException('An expense cannot be approved by the person who submitted it.');
        }

        $reason = trim((string) ($context['reason'] ?? ''));

        if ($target === ExpenseStatus::Rejected && $reason === '') {
            throw new InvalidArgumentException('Say why the expense is being rejected.');
        }

        $stamp = match ($target) {
            ExpenseStatus::Approved => ['approved_at' => now(), 'approved_by' => $actor?->id],
            ExpenseStatus::Paid => [
                'paid_at' => now(),
                'paid_by' => $actor?->id,
                'payment_reference' => $context['payment_reference'] ?? null,
            ],
            ExpenseStatus::Rejected => ['rejected_at' => now(), 'rejected_by' => $actor?->id, 'rejection_reason' => $reason],
            default => [],
        };

        return DB::transaction(function () use ($expense, $target, $stamp) {
            $expense->update(['status' => $target] + $stamp);

            return $expense->fresh();
        });
    }
}
