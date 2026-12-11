<?php

namespace App\Services\Governance;

use App\ClinicPermission;
use App\Models\Branch;
use App\Models\ClinicExpense;
use App\Models\DiscountRequest;
use App\Models\InventoryPurchaseOrder;
use App\Models\Leave;
use App\Models\User;
use App\PurchaseOrderStatus;
use App\Services\ClinicContext;
use App\Services\Staff\StaffDirectory;
use App\Support\ClinicAccess\BranchReach;

/**
 * Leave requests and expenses this member may decide, gathered for the
 * Approvals page. Deciding them goes through their own routes, which check
 * again; this only lists.
 */
class WaitingDecisions
{
    /** How many of each are listed; the rest are on their own pages. */
    private const LIMIT = 30;

    public function __construct(
        protected ClinicContext $context,
        protected StaffDirectory $directory,
        protected OwnerSignOff $signOff,
    ) {}

    /**
     * Null for a kind this member does not decide.
     *
     * @return array{leaves: array{total: int, rows: list<array<string, mixed>>, href: string}|null, expenses: array{total: int, rows: list<array<string, mixed>>, href: string}|null}
     */
    public function for(User $user): array
    {
        $owner = $this->signOff->isOwner($this->context->clinic(), $user);

        return [
            'leaves' => $this->leaves($user),
            'expenses' => $this->expenses($user),
            'discounts' => $owner ? $this->discounts() : null,
            'orders' => $owner ? $this->orders() : null,
        ];
    }

    /** @return array{total: int, rows: list<array<string, mixed>>, href: string} */
    private function discounts(): array
    {
        $query = DiscountRequest::query()->where('clinic_id', $this->context->clinic()->id)->where('status', DiscountRequest::PENDING);

        return [
            'total' => (clone $query)->count(),
            'rows' => $query->with(['bill.patient', 'requester:id,name'])->orderBy('id')->limit(self::LIMIT)->get()
                ->map(fn (DiscountRequest $row) => [
                    'id' => $row->id,
                    'title' => trim(($row->bill?->patient?->name ?? 'Patient').' · bill '.$row->bill?->billing_number),
                    'amount' => (float) $row->amount,
                    'of' => (float) $row->bill?->total_amount,
                    'by' => $row->requester?->name,
                    'reason' => $row->reason,
                    'approve' => route('clinic.billing.discounts.approve', $row->id, false),
                    'reject' => route('clinic.billing.discounts.reject', $row->id, false),
                ])->values()->all(),
            'href' => route('clinic.billing.index', [], false),
        ];
    }

    /** @return array{total: int, rows: list<array<string, mixed>>, href: string} */
    private function orders(): array
    {
        $query = InventoryPurchaseOrder::query()->where('clinic_id', $this->context->clinic()->id)->where('status', PurchaseOrderStatus::Requested);

        return [
            'total' => (clone $query)->count(),
            'rows' => $query->with(['vendor', 'items.item', 'creator:id,name'])->orderBy('id')->limit(self::LIMIT)->get()
                ->map(fn (InventoryPurchaseOrder $order) => [
                    'id' => $order->id,
                    'title' => $order->vendor?->name ?? 'Supplier',
                    'amount' => round((float) $order->items->sum(fn ($line) => (float) $line->quantity_ordered * (float) $line->unit_cost), 2),
                    'of' => null,
                    'by' => $order->creator?->name,
                    'reason' => $order->items->map(fn ($line) => (float) $line->quantity_ordered.' '.$line->item?->name)->implode(', '),
                    'approve' => route('clinic.inventory.orders.approve', $order->id, false),
                    'reject' => route('clinic.inventory.orders.cancel', $order->id, false),
                ])->values()->all(),
            'href' => route('clinic.inventory.index', ['tab' => 'orders'], false),
        ];
    }

    /** @return array{total: int, rows: list<array<string, mixed>>, href: string}|null */
    private function leaves(User $user): ?array
    {
        if (! $user->hasClinicPermission(ClinicPermission::LeaveApprove)) {
            return null;
        }

        $clinic = $this->context->clinic();
        $query = Leave::query()->where('clinic_id', $clinic->id)->where('status', Leave::REQUESTED)
            ->whereIn('employee_id', $this->directory->visible($clinic, $this->context->membership())->select('clinic_employees.id'));

        return [
            'total' => (clone $query)->count(),
            'rows' => $query->with('employee:id,name')->orderBy('start_date')->limit(self::LIMIT)->get()
                ->map(fn (Leave $leave) => [
                    'id' => $leave->id,
                    'name' => $leave->employee?->name ?? 'Staff member',
                    'type' => config("clinic_staff.leave_types.{$leave->leave_type}", ucfirst((string) $leave->leave_type)),
                    'from' => $leave->start_date->toDateString(),
                    'to' => $leave->end_date->toDateString(),
                    'days' => (int) $leave->start_date->diffInDays($leave->end_date) + 1,
                    'reason' => $leave->reason,
                    'approve' => route('clinic.leave.approve', $leave->id, false),
                    'reject' => route('clinic.leave.reject', $leave->id, false),
                ])->values()->all(),
            'href' => route('clinic.leave.index', ['status' => Leave::REQUESTED], false),
        ];
    }

    /** @return array{total: int, rows: list<array<string, mixed>>, href: string}|null */
    private function expenses(User $user): ?array
    {
        if (! $user->hasClinicPermission(ClinicPermission::ExpenseApprove) || ! $user->hasClinicPermission(ClinicPermission::ExpenseManage)) {
            return null;
        }

        $clinic = $this->context->clinic();
        $membership = $this->context->membership();
        $query = ClinicExpense::query()->where('clinic_id', $clinic->id)->where('status', ClinicExpense::PENDING);
        BranchReach::for($membership, $user, ClinicPermission::ExpenseManage)->apply($query, 'clinic_expenses.branch_id');
        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->get()->keyBy('id');
        $wholeClinic = $membership->is_primary_owner || $membership->has_all_branches_access;

        return [
            'total' => (clone $query)->count(),
            'rows' => $query->with(['category:id,name', 'creator:id,name'])->orderBy('spent_on')->limit(self::LIMIT)->get()
                ->map(function (ClinicExpense $expense) use ($user, $branches, $wholeClinic) {
                    $own = $expense->created_by !== null && (int) $expense->created_by === (int) $user->id;
                    $branch = $expense->branch_id === null ? null : $branches->get($expense->branch_id);
                    $mayHere = $expense->branch_id === null ? $wholeClinic : ($branch !== null && $user->hasClinicPermissionAt(ClinicPermission::ExpenseApprove, $branch));

                    return [
                        'id' => $expense->id,
                        'title' => $expense->title,
                        'amount' => (float) $expense->amount,
                        'spent_on' => $expense->spent_on->toDateString(),
                        'category' => $expense->category?->name,
                        'by' => $expense->creator?->name,
                        // One's own expense is decided on the Expenses page, which asks the owner to confirm it.
                        'own' => $own,
                        'approve' => ! $own && $mayHere ? route('clinic.expenses.approve', $expense->id, false) : null,
                        'reject' => ! $own && $mayHere ? route('clinic.expenses.reject', $expense->id, false) : null,
                    ];
                })->values()->all(),
            'href' => route('clinic.expenses.index', ['status' => ClinicExpense::PENDING, 'period' => 'all'], false),
        ];
    }
}
