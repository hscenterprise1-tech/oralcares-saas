<?php

namespace App\Services\Governance;

use App\ClinicPermission;
use App\Models\Branch;
use App\Models\ClinicExpense;
use App\Models\Leave;
use App\Models\User;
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
    ) {}

    /**
     * Null for a kind this member does not decide.
     *
     * @return array{leaves: array{total: int, rows: list<array<string, mixed>>, href: string}|null, expenses: array{total: int, rows: list<array<string, mixed>>, href: string}|null}
     */
    public function for(User $user): array
    {
        return ['leaves' => $this->leaves($user), 'expenses' => $this->expenses($user)];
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
