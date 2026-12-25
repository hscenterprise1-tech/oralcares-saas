<?php

namespace App\Support\Dashboards\Sources;

use App\ClinicPermission;
use App\Models\ClinicPayrollPeriod;
use App\Services\Reports\ClinicReports;
use App\Support\ClinicClock;
use App\Support\Dashboard\OwnerCommandCenter;
use App\Support\Dashboards\Block;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The clinic's money: the counter (collections and bills) and the books (income,
 * spending, receivables, reconciliation). Money is read from `BillingRegister`, as the Billing pages do. Nothing clinical.
 */
class MoneySources extends Source
{
    /** @var array<string, array<string, mixed>> */
    private array $summaries = [];

    /**
     * @return list<array<string, mixed>>
     */
    public function billing(): array
    {
        return $this->compose([
            'Key figures' => fn () => $this->counterFigures(),
            'Quick actions' => fn () => $this->counterActions(),
            'Pending invoices' => fn () => $this->bills('pending_bills', 'Pending invoices', true),
            'Recent invoices' => fn () => $this->bills('recent_bills', 'Recent invoices', false),
            'Outstanding payments' => fn () => $this->outstandingPatients(),
            'Recent transactions' => fn () => $this->transactions(),
            'Refunds and discounts' => fn () => $this->refundsAndDiscounts(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function accounts(): array
    {
        return $this->compose([
            'Key figures' => fn () => $this->bookFigures(),
            'Quick actions' => fn () => $this->bookActions(),
            'Daily collection' => fn () => $this->daily(),
            'Payment methods' => fn () => $this->methods(),
            'Expense categories' => fn () => $this->expenseCategories(),
            'Branch summary' => fn () => $this->branches(),
            'Reconciliation' => fn () => $this->reconciliation(),
            'Pending financial tasks' => fn () => $this->financialTasks(),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(string $from, string $to): array
    {
        return $this->summaries["{$from}|{$to}"] ??= $this->register->summary(
            $this->clinic()->id,
            $this->register->reach(ClinicPermission::BillingView),
            $this->may([ClinicPermission::ExpenseView]) ? $this->reach(ClinicPermission::ExpenseView) : null,
            ['q' => '', 'status' => null, 'branch' => $this->branchId(), 'from' => $from, 'to' => $to, 'method' => null, 'type' => null],
        );
    }

    /* ----------------------------------------------------------- key figures */

    public function revenueToday(): array
    {
        $today = $this->today()->toDateString();

        return Block::kpi('revenue_today', "Today's revenue", $this->summary($today, $today)['figures']['billed'], 'receipt', 'violet', $this->link('clinic.billing.index', ['from' => $today, 'to' => $today]), 'Billed today', true);
    }

    public function collectionToday(): array
    {
        $today = $this->today()->toDateString();

        return Block::kpi('collection_today', "Today's collection", $this->summary($today, $today)['figures']['collected'], 'wallet', 'green', $this->link('clinic.billing.index', ['view' => 'collections', 'from' => $today, 'to' => $today]), 'Received today', true);
    }

    public function outstanding(): array
    {
        $today = $this->today()->toDateString();
        $bills = $this->openBills()->count();

        return Block::kpi('outstanding', 'Outstanding payments', $this->summary($today, $today)['figures']['outstanding'], 'hand-coins', 'amber', $this->link('clinic.billing.outstanding'), $bills.' open '.($bills === 1 ? 'bill' : 'bills'), true);
    }

    /* ---------------------------------------------------------------- charts */

    /** Billed and collected per day, with what was spent for whoever also keeps the expenses. */
    public function revenueChart(): array
    {
        $days = $this->register->daily($this->clinic()->id, $this->register->reach(ClinicPermission::BillingView), $this->branchId(), $this->range->from->toDateString(), $this->range->to->toDateString());
        $spends = $this->may([ClinicPermission::ExpenseView]);
        $collects = $this->may([ClinicPermission::CollectionsView]);
        $spent = $spends
            ? $this->expensesIn()->selectRaw('spent_on, sum(amount) as total')->groupBy('spent_on')->pluck('total', 'spent_on')->mapWithKeys(fn ($total, $day) => [substr((string) $day, 0, 10) => (float) $total])
            : collect();

        return Block::chart('revenue_chart', implode($spends && $collects ? ', ' : ' and ', array_filter(['Revenue', $collects ? 'collection' : null])).($spends ? ' and expenses' : ''), 'chart', 'violet', array_values(array_filter([
            ['key' => 'billed', 'label' => 'Revenue', 'tone' => 'violet'],
            $collects ? ['key' => 'collected', 'label' => 'Collection', 'tone' => 'teal'] : null,
            $spends ? ['key' => 'spent', 'label' => 'Expenses', 'tone' => 'amber'] : null,
        ])), array_map(fn (array $day) => [
            'label' => CarbonImmutable::parse($day['date'])->format('j M'),
            'billed' => $day['billed'],
        ] + ($collects ? ['collected' => $day['collected']] : []) + ($spends ? ['spent' => round((float) ($spent[$day['date']] ?? 0), 2)] : []), $days), money: true, note: $this->range->label());
    }

    /** This month's collections against last month and, where the owner set one, the target. Only the owner changes it. */
    public function monthMoney(): ?array
    {
        $money = app(OwnerCommandCenter::class)->monthMoney($this->routeParameters);
        if (! $money) {
            return null;
        }
        $target = $money['target'];
        if (! ($this->access->isOwner() && $this->access->ownerModeActive())) {
            $target['save_href'] = null;
        }
        // The target is the owner's own goal: it is shown with the month's money to whoever may read the profit, and the
        // month's collections alone (the billing desk's own ledger) to everyone else.
        if (! $this->may([ClinicPermission::ProfitView])) {
            $target['target'] = null;
        }

        return ['type' => 'month_money', 'title' => "This month's money", 'money' => ['currency' => $money['currency'], 'target' => $target]];
    }

    /* ----------------------------------------------------------------- lists */

    /**
     * What at the billing desk needs someone, from the ledger the desk already reads: bills left unpaid for a week, bills
     * part paid, payments that did not complete, refunds taken today and discounts waiting on the owner. No expenses,
     * profit or salaries come into it, and nothing is drawn that is not asked of the desk.
     *
     * @return array<string, mixed>
     */
    public function billingAlerts(): array
    {
        $week = $this->dayStart($this->today()->subDays(7));
        $rows = [];
        $add = function (string $id, string $label, string $note, int $count, string $tone, ?string $href, ?float $amount = null) use (&$rows): void {
            if ($count > 0) {
                $rows[] = ['id' => $id, 'primary' => $label, 'secondary' => $note, 'badge' => (string) $count, 'tone' => $tone, 'href' => $href] + ($amount !== null ? ['value' => round($amount, 2), 'money' => true] : []);
            }
        };

        $old = $this->openBills()->where('patient_billings.issued_at', '<', $week);
        $add('unpaid_week', 'Unpaid for over a week', 'Bills raised more than 7 days ago and still open', (clone $old)->count(), 'rose', $this->link('clinic.billing.outstanding'), (float) (clone $old)->sum('outstanding_balance'));
        $part = $this->openBills()->where('patient_billings.status', 'partially_paid');
        $add('part_paid', 'Part paid', 'Bills with a balance left to collect', (clone $part)->count(), 'amber', $this->link('clinic.billing.outstanding'), (float) (clone $part)->sum('outstanding_balance'));
        $add(
            'payments_not_completed',
            'Payments not completed',
            'Recorded in the last 7 days but not received',
            $this->table('patient_billing_payments', ClinicPermission::BillingView)->where('status', '!=', 'successful')->where('patient_billing_payments.created_at', '>=', $week)->count(),
            'rose',
            $this->link('clinic.billing.index', ['view' => 'collections']),
        );
        $refunds = $this->table('patient_billing_refunds', ClinicPermission::BillingView)->where('patient_billing_refunds.created_at', '>=', $this->dayStart($this->today()));
        $add('refunds_today', 'Refunds today', 'Money given back at the desk today', (clone $refunds)->count(), 'slate', $this->link('clinic.billing.reversals'), (float) (clone $refunds)->sum('amount'));
        $add('discounts_waiting', 'Discounts waiting for the owner', 'Asked for at the desk, not yet decided', $this->table('discount_requests', ClinicPermission::BillingView)->where('status', 'pending')->count(), 'violet', $this->link('clinic.billing.reversals'));

        return Block::list('billing_alerts', 'Billing alerts', 'alert', 'amber', $rows, 'Nothing needs the desk right now.', $this->link('clinic.billing.outstanding'));
    }

    /**
     * The signed-in member's own billing today: the bills they raised and the payments they took, and what is still due on
     * those bills. Their own figures only; it is not the clinic's day.
     *
     * @return array<string, mixed>|null
     */
    public function myBillingToday(): ?array
    {
        $employee = $this->context->currentEmployee();
        if ($employee === null) {
            return null;
        }
        $from = $this->dayStart($this->today());
        $to = $this->dayStart($this->today()->addDay());
        $raised = $this->table('patient_billings', ClinicPermission::BillingView)->where('created_by', $employee->id)->where('patient_billings.status', '!=', 'cancelled')
            ->where('issued_at', '>=', $from)->where('issued_at', '<', $to);
        $taken = $this->table('patient_billing_payments', ClinicPermission::BillingView)->where('recorded_by', $employee->id)->where('status', 'successful')
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to);
        $bills = (clone $raised)->count();
        $payments = (clone $taken)->count();
        $due = (clone $raised)->where('outstanding_balance', '>', 0);

        return Block::stats('Your billing today', 'receipt', 'violet', [
            Block::kpi('bills_by_me', 'Bills you raised', round((float) (clone $raised)->sum('final_amount'), 2), 'receipt', 'violet', $this->link('clinic.billing.index'), $bills.' '.($bills === 1 ? 'bill' : 'bills'), true),
            Block::kpi('payments_by_me', 'Payments you took', round((float) (clone $taken)->sum('amount'), 2), 'wallet', 'green', $this->link('clinic.billing.index', ['view' => 'collections']), $payments.' '.($payments === 1 ? 'payment' : 'payments'), true),
            Block::kpi('due_on_mine', 'Still due on your bills', round((float) (clone $due)->sum('outstanding_balance'), 2), 'hand-coins', 'amber', $this->link('clinic.billing.outstanding'), (clone $due)->count().' open', true),
        ], $this->link('clinic.billing.index'));
    }

    public function pendingInvoices(): array
    {
        return $this->bills('pending_invoices', 'Pending invoices', true);
    }

    public function recentInvoices(): array
    {
        return $this->bills('recent_invoices', 'Recent invoices', false);
    }

    private function openBills(): Builder
    {
        return $this->table('patient_billings', ClinicPermission::BillingView)->whereIn('patient_billings.status', ['pending', 'partially_paid'])->where('outstanding_balance', '>', 0);
    }

    /** Each row opens the bill's popup, where a payment or refund is taken. @return array<string, mixed> */
    private function bills(string $id, string $title, bool $pending): array
    {
        $query = $pending ? $this->openBills() : $this->table('patient_billings', ClinicPermission::BillingView)->where('patient_billings.status', '!=', 'cancelled');
        $total = $pending ? (clone $query)->count() : null;
        $rows = $query->orderByDesc('issued_at')->orderByDesc('id')->limit(8)->get(['id', 'patient_id', 'billing_number', 'final_amount', 'outstanding_balance', 'status', 'issued_at']);
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list($id, $title, 'receipt', $pending ? 'amber' : 'blue', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $names[$row->patient_id] ?? 'Patient',
            'secondary' => implode(' · ', array_filter([$row->billing_number, $row->issued_at ? $this->localDate((string) $row->issued_at) : null])),
            'value' => (float) ($pending ? $row->outstanding_balance : $row->final_amount),
            'money' => true,
            'badge' => $row->status === 'paid' ? 'Paid' : ($row->status === 'partially_paid' ? 'Part paid' : 'Unpaid'),
            'tone' => $row->status === 'paid' ? 'green' : 'amber',
            'popup' => ['kind' => 'bill', 'id' => $row->id],
        ])->all(), $pending ? 'No bill is waiting for payment.' : 'No bills yet.', $this->link('clinic.billing.index'), $total);
    }

    private function localDate(string $stored): string
    {
        return CarbonImmutable::parse($stored, config('app.timezone'))->setTimezone(ClinicClock::timezone())->format('j M');
    }

    /** @return array<string, mixed> */
    public function outstandingPatients(): array
    {
        $rows = $this->openBills()->groupBy('patient_id')->selectRaw('patient_id, sum(outstanding_balance) as due, count(*) as bills')->orderByDesc('due')->limit(8)->get();
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list('outstanding_patients', 'Patient outstanding', 'hand-coins', 'rose', $rows->map(fn (object $row) => [
            'id' => $row->patient_id,
            'primary' => $names[$row->patient_id] ?? 'Patient',
            'secondary' => $row->bills.' open '.((int) $row->bills === 1 ? 'bill' : 'bills'),
            'value' => (float) $row->due,
            'money' => true,
            'href' => $this->patientLink($row->patient_id),
        ])->all(), 'Nobody owes anything.', $this->link('clinic.billing.outstanding'));
    }

    /** @return array<string, mixed> */
    public function recentTransactions(): array
    {
        $rows = $this->table('patient_billing_payments', ClinicPermission::BillingView)->orderByDesc('paid_at')->orderByDesc('id')->limit(8)
            ->get(['id', 'patient_billing_id', 'payment_method', 'amount', 'paid_at']);
        $bills = DB::table('patient_billings')->whereIn('id', $rows->pluck('patient_billing_id'))->pluck('patient_id', 'id');
        $names = $this->patientNames($bills->values()->all());

        return Block::list('recent_transactions', 'Recent transactions', 'wallet', 'green', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $names[$bills[$row->patient_billing_id] ?? 0] ?? 'Patient',
            'secondary' => $this->methodLabel((string) $row->payment_method).($row->paid_at ? ' · '.$this->localDate((string) $row->paid_at) : ''),
            'value' => (float) $row->amount,
            'money' => true,
            'popup' => ['kind' => 'bill', 'id' => $row->patient_billing_id],
        ])->all(), 'No payments yet.', $this->link('clinic.billing.index', ['view' => 'collections']));
    }

    /** @return array<string, mixed> */
    public function refunds(): array
    {
        $rows = [];
        $waiting = $this->table('discount_requests', ClinicPermission::BillingView)->where('status', 'pending')->orderByDesc('id')->limit(5)->get();
        foreach ($waiting as $request) {
            $rows[] = ['id' => 'discount-'.$request->id, 'primary' => 'Discount waiting for the owner', 'badge' => 'Pending', 'tone' => 'amber', 'popup' => isset($request->patient_billing_id) ? ['kind' => 'bill', 'id' => $request->patient_billing_id] : null];
        }
        foreach ($this->table('patient_billing_refunds', ClinicPermission::BillingView)->orderByDesc('id')->limit(5)->get(['id', 'patient_billing_id', 'amount', 'reason']) as $refund) {
            $rows[] = ['id' => 'refund-'.$refund->id, 'primary' => 'Refund', 'secondary' => $refund->reason, 'value' => (float) $refund->amount, 'money' => true, 'popup' => ['kind' => 'bill', 'id' => $refund->patient_billing_id]];
        }

        return Block::list('refunds', 'Refunds and discount requests', 'undo', 'rose', $rows, 'No refunds or discount requests.', $this->link('clinic.billing.reversals'));
    }

    /* ----------------------------------------------------------------- books */

    /** Approved and paid expenses dated in the period, at the branches this member keeps expenses for. */
    private function expensesIn(): Builder
    {
        return $this->table('clinic_expenses', ClinicPermission::ExpenseView)->whereIn('status', ['approved', 'paid'])
            ->where('spent_on', '>=', $this->range->from->toDateString())->where('spent_on', '<', $this->range->to->addDay()->toDateString());
    }

    public function financialSummary(): array
    {
        // Each figure on its own, on the definitions the Billing pages and the Profit & loss report use:
        // what was billed is never mixed with the money actually received.
        $figures = $this->summary($this->range->from->toDateString(), $this->range->to->toDateString())['figures'];
        $expenses = $this->may([ClinicPermission::ExpenseView]) ? round((float) $this->expensesIn()->sum('amount'), 2) : null;
        $collects = $this->may([ClinicPermission::CollectionsView]);
        $profits = $this->may([ClinicPermission::ProfitView]);

        return Block::stats('Financial summary · '.$this->range->label(), 'wallet', 'green', array_values(array_filter([
            Block::kpi('billed', 'Revenue billed', $figures['billed'], 'receipt', 'violet', note: 'Bills raised in these dates', money: true),
            $collects ? Block::kpi('collected', 'Amount collected', $figures['collected'], 'wallet', 'green', note: 'Money received in these dates', money: true) : null,
            Block::kpi('outstanding', 'Outstanding', $figures['outstanding'], 'hand-coins', 'amber', note: 'Unpaid on all open bills, as of now', money: true),
            $collects ? Block::kpi('refunded', 'Refunds', $figures['refunded'], 'undo', 'slate', note: 'Money given back in these dates', money: true) : null,
            $expenses !== null ? Block::kpi('expenses', 'Expenses', $expenses, 'hand-coins', 'rose', note: 'Approved and paid, dated in these dates', money: true) : null,
            match (true) {
                $expenses !== null && $collects && $profits => Block::kpi('net', 'Net after expenses', round($figures['net_collected'] - $expenses, 2), 'trending', 'teal', note: 'Collected − refunds − expenses, before salaries', money: true),
                $collects => Block::kpi('net', 'Net collection', $figures['net_collected'], 'trending', 'teal', note: 'Collected − refunds', money: true),
                default => null,
            },
            $this->monthProfit(),
        ])), $this->link('clinic.billing.summary'));
    }

    /**
     * This month's profit, salaries included, exactly as the Profit & loss
     * report counts it: for the whole clinic, so only for someone who sees
     * every branch and may read that report.
     *
     * @return array<string, mixed>|null
     */
    private function monthProfit(): ?array
    {
        $everyBranch = $this->access->isOwner() || $this->context->membership()?->has_all_branches_access;
        if (! $everyBranch || ! $this->access->allows(['permissions_all' => [ClinicPermission::ProfitView->value, ClinicPermission::BillingView->value, ClinicPermission::PayrollView->value, ClinicPermission::ExpenseView->value]])) {
            return null;
        }
        $month = app(ClinicReports::class)->profitForMonth($this->clinic(), $this->today());

        $unpaid = $month['payroll'] === 'none';

        return Block::kpi('month_profit', $unpaid ? 'This month, before salaries' : "This month's profit", $month['profit'], 'chart', 'blue', $this->link('clinic.reports.index'), $unpaid ? 'All branches. Payroll for the month is not worked out yet' : 'All branches: collected − refunds − expenses − salaries', true);
    }

    /** @return array<string, mixed> */
    public function paymentMethods(): array
    {
        $summary = $this->summary($this->range->from->toDateString(), $this->range->to->toDateString());

        return Block::bars('payment_methods', 'Payment methods · '.$this->range->label(), 'card', 'blue', array_map(fn (array $row) => [
            'label' => $this->methodLabel($row['method']),
            'value' => $row['total'],
            'note' => $row['count'].' '.($row['count'] === 1 ? 'payment' : 'payments'),
        ], $summary['by_method']), 'No payments in this period.', money: true);
    }

    /** @return array<string, mixed>|null */
    public function expenseCategories(): array
    {
        $totals = $this->table('clinic_expenses', ClinicPermission::ExpenseView)->whereIn('status', ['approved', 'paid'])
            ->where('spent_on', '>=', $this->range->from->toDateString())->where('spent_on', '<', $this->range->to->addDay()->toDateString())
            ->groupBy('category_id')->selectRaw('category_id, sum(amount) as total')->orderByDesc('total')->limit(8)->get();
        $names = DB::table('clinic_expense_categories')->whereIn('id', $totals->pluck('category_id'))->pluck('name', 'id');

        return Block::bars('expense_categories', 'Expense categories', 'layers', 'rose', $totals->map(fn (object $row) => [
            'label' => $names[$row->category_id] ?? 'Other',
            'value' => round((float) $row->total, 2),
        ])->all(), 'No expenses in this period.', money: true, href: $this->link('clinic.expenses.index'));
    }

    /** @return array<string, mixed> */
    public function branchSummary(): array
    {
        $summary = $this->summary($this->range->from->toDateString(), $this->range->to->toDateString());
        // Money received is its own permission.
        $received = $this->may([ClinicPermission::CollectionsView]) ? ['collected' => 'Collected', 'refunded' => 'Refunds'] : [];
        $columns = ['billed' => 'Revenue'] + $received + ['outstanding' => 'Outstanding'];

        return Block::table('branch_summary', 'Branch-wise financial summary', 'building', 'teal', [
            ['key' => 'name', 'label' => 'Branch'],
            ...collect($columns)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'money' => true])->values()->all(),
        ], array_map(fn (array $row) => ['id' => $row['id'], 'cells' => ['name' => $row['name']] + array_intersect_key($row, $columns)], $summary['by_branch']), 'No branch figures.');
    }

    /** Whether yesterday's and today's cash has been counted at each branch. @return array<string, mixed> */
    public function reconciliation(): array
    {
        $reach = $this->register->reach(ClinicPermission::BillingView);
        $branches = DB::table('branches')->where('clinic_id', $this->clinic()->id)->orderBy('name')->get(['id', 'name'])
            ->filter(fn (object $branch) => $reach->covers((int) $branch->id) && ($this->branchId() === null || (int) $branch->id === $this->branchId()));
        $last = DB::table('daily_cash_closings')->where('clinic_id', $this->clinic()->id)->whereIn('branch_id', $branches->pluck('id'))->whereNull('reopened_at')
            ->orderByDesc('business_date')->get(['branch_id', 'business_date', 'difference', 'reviewed_at'])->unique('branch_id')->keyBy('branch_id');
        $yesterday = $this->today()->subDay()->toDateString();

        return Block::list('reconciliation', 'Day closing status', 'check', 'violet', $branches->map(function (object $branch) use ($last, $yesterday) {
            $closing = $last->get($branch->id);
            $day = $closing ? substr((string) $closing->business_date, 0, 10) : null;
            $difference = (float) ($closing->difference ?? 0);

            return [
                'id' => $branch->id,
                'primary' => $branch->name,
                // A day closed at the desk waits for the owner's review before it stands.
                'secondary' => $day ? 'Last closed '.CarbonImmutable::parse($day)->format('j M').($closing->reviewed_at === null ? ' · waiting for approval' : '') : 'Never closed',
                'badge' => ! $day || $day < $yesterday ? 'Not closed' : ($difference != 0 ? 'Cash differs' : 'Matched'),
                'tone' => ! $day || $day < $yesterday ? 'amber' : ($difference != 0 ? 'rose' : 'green'),
                'href' => $this->link('clinic.billing.index'),
            ];
        })->values()->all(), 'No branches.');
    }

    /** @return array<string, mixed> */
    public function financialTasks(): array
    {
        $rows = [];
        $add = function (string $id, string $label, int $count, ?string $href) use (&$rows): void {
            if ($count > 0) {
                $rows[] = ['id' => $id, 'primary' => $label, 'badge' => (string) $count, 'tone' => 'amber', 'href' => $href];
            }
        };
        if ($this->may([ClinicPermission::ExpenseApprove])) {
            $add('approve', 'Expenses to approve', $this->table('clinic_expenses', ClinicPermission::ExpenseApprove)->where('status', 'pending')->count(), $this->link('clinic.expenses.index', ['status' => 'pending', 'period' => 'all']));
        }
        if ($this->may([ClinicPermission::ExpenseManage])) {
            $add('pay', 'Expenses to pay', $this->table('clinic_expenses', ClinicPermission::ExpenseManage)->where('status', 'approved')->count(), $this->link('clinic.expenses.index', ['status' => 'approved', 'period' => 'all']));
        }
        if ($this->may([ClinicPermission::PayrollView])) {
            $add('payroll', 'Payroll months to finalise', ClinicPayrollPeriod::query()->where('clinic_id', $this->clinic()->id)->where('status', ClinicPayrollPeriod::DRAFT)->count(), $this->link('clinic.payroll.index'));
        }

        return Block::list('financial_tasks', 'Pending financial tasks', 'clipboard', 'amber', $rows, 'Nothing is pending.');
    }
}
