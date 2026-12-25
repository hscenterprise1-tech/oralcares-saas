<?php

namespace App\Http\Controllers\Company\People;

use App\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\LeaveRequestStatus;
use App\Models\CompanyAnnouncement;
use App\Models\CompanyAsset;
use App\Models\CompanyAttendanceRecord;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\PayrollEntry;
use App\PayrollPeriodStatus;
use App\Services\CompanyDocumentService;
use App\Services\Finance\ExpenseService;
use App\Services\People\AttendanceService;
use App\Services\People\EmployeeDocumentService;
use App\Services\People\LeaveBalanceService;
use App\Services\People\LeaveRequestService;
use App\Services\People\WorkplaceNotifier;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Support\PeopleScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One person's own page: today, leave, pay, equipment, papers, claims and
 * notices. Everything here is read through the signed-in person's own employee
 * record, so none of it needs a company-wide permission.
 */
class MySpaceController extends Controller
{
    /** Runs whose figures are settled enough to show the person paid by them. */
    private const PAYSLIP_STATUSES = [PayrollPeriodStatus::Approved, PayrollPeriodStatus::Locked, PayrollPeriodStatus::Paid];

    public function index(Request $request, AttendanceService $attendance): Response
    {
        $user = $request->user();
        $employee = PeopleScope::employeeFor($user);

        return Inertia::render('Company/People/MySpace', [
            'person' => [
                'name' => $user->name,
                'designation' => $employee?->designation,
                'employee_code' => $employee?->employee_code,
                'department' => $employee?->department?->name,
                'manager' => $employee?->manager?->user?->name,
                'joined' => $employee?->joining_date?->toDateString(),
            ],
            'hasRecord' => $employee !== null,
            'today' => $employee ? $this->today($employee, $attendance) : null,
            'leave' => $employee ? $this->leave($employee) : [],
            'leaveRequests' => $employee ? $this->leaveRequests($employee) : [],
            'payslips' => $employee ? $this->payslips($employee) : [],
            'assets' => $employee ? CompanyAsset::where('employee_id', $employee->id)->orderBy('name')->get()
                ->map(fn (CompanyAsset $asset) => [
                    'id' => $asset->id,
                    'code' => $asset->asset_code,
                    'name' => $asset->name,
                    'category' => $asset->category,
                    'assigned_on' => $asset->assigned_on?->toDateString(),
                ])->all() : [],
            'documents' => $employee ? EmployeeDocumentService::rows($employee) : [],
            'claims' => CompanyExpense::where('submitted_by', $user->id)->latest('id')->limit(10)->get()
                ->map(fn (CompanyExpense $claim) => [
                    'id' => $claim->id,
                    'number' => $claim->expense_number,
                    'description' => $claim->description,
                    'amount' => (float) $claim->amount,
                    'date' => $claim->expense_date?->toDateString(),
                    'status' => $claim->status->value,
                    'status_label' => $claim->status->label(),
                    'has_receipt' => $claim->receipt_path !== null,
                ])->all(),
            'unpaidClaimTotal' => (float) CompanyExpense::where('submitted_by', $user->id)
                ->whereNotIn('status', [ExpenseStatus::Paid->value, ExpenseStatus::Rejected->value])->sum('amount'),
            'checklist' => $employee ? ChecklistController::rows($employee) : [],
            'announcements' => CompanyAnnouncement::query()->current()->with('publisher:id,name')->limit(6)->get()
                ->map(fn (CompanyAnnouncement $notice) => AnnouncementController::row($notice))->all(),
        ]);
    }

    public function storeClaim(Request $request, ExpenseService $expenses): RedirectResponse
    {
        $employee = PeopleScope::employeeFor($request->user());

        abort_unless($employee !== null, 403, 'Only an employee can claim an expense.');

        /* The claimant's own date: in India the day starts hours before it does on a UTC server. */
        $today = now($employee->timezone ?: 'Asia/Kolkata')->toDateString();

        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(['software', 'infrastructure', 'marketing', 'office', 'travel', 'miscellaneous'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'expense_date' => ['required', 'date', 'before_or_equal:'.$today],
            'notes' => ['nullable', 'string', 'max:1000'],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $receiptPath = $request->hasFile('receipt')
            ? EmployeeDocumentService::admit($request->file('receipt'), 'company/receipts', 'receipt')
            : null;

        $claim = $expenses->submit($validated, $request->user());
        $claim->update(['receipt_path' => $receiptPath]);

        if ($claim->status === ExpenseStatus::Approved) {
            return back()->with('success', "Claim {$claim->expense_number} approved: it is within what the company approves on its own.");
        }

        $notifier = app(WorkplaceNotifier::class);
        $notifier->send(
            $notifier->holders('approve-expenses', $request->user()->id),
            'Expense claim to approve',
            "{$request->user()->name}: {$claim->description} (₹".number_format((float) $claim->amount, 2).').',
            route('company.finance.expenses.index'),
            NotificationCategory::APPROVAL,
        );

        return back()->with('success', "Claim {$claim->expense_number} sent for approval.");
    }

    /**
     * Leave asked for by the person themself. HR raising it for somebody else
     * goes through the leave module, which needs `manage-leave`.
     */
    public function storeLeave(Request $request, LeaveRequestService $requests): RedirectResponse
    {
        $employee = PeopleScope::employeeFor($request->user());

        abort_unless($employee !== null, 403, 'Only an employee can ask for leave.');

        $validated = $request->validate([
            'leave_type_id' => ['required', 'exists:company_leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date', 'before_or_equal:'.now()->addYear()->toDateString()],
            'half_day' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $start = Carbon::parse($validated['start_date']);
        $end = Carbon::parse($validated['end_date']);
        $half = $request->boolean('half_day') && $start->isSameDay($end);

        $overlaps = CompanyLeaveRequest::where('employee_id', $employee->id)
            ->whereIn('status', [LeaveRequestStatus::Pending, LeaveRequestStatus::Approved])
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();

        if ($overlaps) {
            return back()->withErrors(['start_date' => 'You have already asked for leave on these dates.']);
        }

        try {
            $leave = $requests->request(
                $employee,
                CompanyLeaveType::findOrFail($validated['leave_type_id']),
                $start,
                $end,
                $validated['reason'] ?? null,
                $half ? [$start->toDateString() => ['portion' => 'half']] : [],
                $request->user(),
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['start_date' => $e->getMessage()]);
        }

        if ($leave->status !== LeaveRequestStatus::Pending) {
            return back()->with('success', 'Leave approved: it is within what the company approves on its own.');
        }

        app(WorkplaceNotifier::class)->leaveToDecide($leave, $request->user());

        return back()->with('success', 'Leave requested.');
    }

    /** A receipt is read by the person who claimed it, or by whoever reads expenses. */
    public function receipt(Request $request, CompanyExpense $expense): StreamedResponse
    {
        abort_unless(
            (int) $expense->submitted_by === (int) $request->user()->id || $request->user()->can('view-expenses'),
            403,
        );
        abort_unless($expense->receipt_path && Storage::disk('private')->exists($expense->receipt_path), 404);

        return Storage::disk('private')->download(
            $expense->receipt_path,
            $expense->expense_number.'.'.pathinfo($expense->receipt_path, PATHINFO_EXTENSION),
        );
    }

    public function storeDocument(Request $request, EmployeeDocumentService $documents): RedirectResponse
    {
        $employee = PeopleScope::employeeFor($request->user());

        abort_unless($employee !== null, 403, 'Only an employee can add a document.');

        $documents->store($employee, $request);

        return back()->with('success', 'Document added.');
    }

    public function payslipPdf(Request $request, PayrollEntry $entry, CompanyDocumentService $documents)
    {
        abort_unless($this->isOwnPayslip($request, $entry), 404);

        return $documents->payslipPdf($entry);
    }

    /** Only the person it pays, and only once the run has been signed off. */
    private function isOwnPayslip(Request $request, PayrollEntry $entry): bool
    {
        $employee = PeopleScope::employeeFor($request->user());
        $entry->load(['lines', 'period']);

        return $employee !== null
            && (int) $entry->employee_id === (int) $employee->id
            && in_array($entry->period->status, self::PAYSLIP_STATUSES, true);
    }

    public function payslip(Request $request, PayrollEntry $entry): Response
    {
        abort_unless($this->isOwnPayslip($request, $entry), 404);

        $lines = fn (string $type) => $entry->lines
            ->filter(fn ($line) => ($line->type->value ?? (string) $line->type) === $type)
            ->map(fn ($line) => ['code' => $line->component_code, 'name' => $line->component_name, 'amount' => (float) $line->amount])
            ->values()->all();

        return Inertia::render('Company/People/Payslip', [
            'period' => [
                'id' => $entry->period->id,
                'code' => $entry->period->code,
                'label' => $entry->period->label,
                'period_start' => $entry->period->period_start?->toDateString(),
                'period_end' => $entry->period->period_end?->toDateString(),
                'status' => $entry->period->status->value,
                'status_label' => $entry->period->status->label(),
            ],
            'entry' => [
                'id' => $entry->id,
                'employee_code' => $entry->employee_code,
                'employee_name' => $entry->employee_name,
                'base_salary' => (float) $entry->base_salary,
                'gross_amount' => (float) $entry->gross_amount,
                'deduction_amount' => (float) $entry->deduction_amount,
                'net_amount' => (float) $entry->net_amount,
            ],
            'earnings' => $lines('earning'),
            'deductions' => $lines('deduction'),
            'own' => true,
        ]);
    }

    /** @return array{checked_in: ?string, checked_out: ?string} */
    private function today(CompanyEmployee $employee, AttendanceService $attendance): array
    {
        $record = CompanyAttendanceRecord::where('employee_id', $employee->id)
            ->whereDate('work_date', $attendance->localDate($employee)->toDateString())
            ->first();

        $time = fn ($at) => $at?->copy()->setTimezone($employee->resolvedTimezone())->format('g:i A');

        return ['checked_in' => $time($record?->check_in_at), 'checked_out' => $time($record?->check_out_at)];
    }

    /** @return list<array<string, mixed>> every leave type on offer, with what is left of it this year */
    private function leave(CompanyEmployee $employee): array
    {
        $halfDay = CompanyLeaveType::query()->active()->pluck('allows_half_day', 'id');

        return array_map(fn (array $row) => [
            'id' => $row['leave_type_id'],
            'name' => $row['name'],
            'available' => $row['available'],
            'used' => $row['used'],
            'allows_half_day' => (bool) ($halfDay[$row['leave_type_id']] ?? false),
        ], app(LeaveBalanceService::class)->forEmployee($employee, (int) now()->format('Y')));
    }

    /** @return list<array<string, mixed>> */
    private function leaveRequests(CompanyEmployee $employee): array
    {
        return CompanyLeaveRequest::with('leaveType:id,name')
            ->where('employee_id', $employee->id)
            ->latest('start_date')
            ->limit(5)
            ->get()
            ->map(fn (CompanyLeaveRequest $leave) => [
                'id' => $leave->id,
                'type' => $leave->leaveType?->name ?? 'Leave',
                'start_date' => $leave->start_date->toDateString(),
                'end_date' => $leave->end_date->toDateString(),
                'days' => (float) $leave->total_days,
                'status' => $leave->status->value,
                'status_label' => $leave->status->label(),
                'can_cancel' => $leave->status === LeaveRequestStatus::Pending
                    || ($leave->status === LeaveRequestStatus::Approved && $leave->start_date->isFuture()),
            ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function payslips(CompanyEmployee $employee): array
    {
        return PayrollEntry::with('period')
            ->where('employee_id', $employee->id)
            ->whereHas('period', fn ($query) => $query->whereIn('status', array_map(fn ($status) => $status->value, self::PAYSLIP_STATUSES)))
            ->latest('id')
            ->limit(12)
            ->get()
            ->map(fn (PayrollEntry $entry) => [
                'id' => $entry->id,
                'label' => $entry->period->label,
                'net' => (float) $entry->net_amount,
                'status_label' => $entry->period->status->label(),
            ])->all();
    }
}
