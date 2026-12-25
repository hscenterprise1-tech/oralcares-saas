<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicExpense;
use App\Models\LabOrder;
use App\Services\Business\ClinicExpenses;
use App\Services\ClinicContext;
use App\Services\LaboratoryWorkflowService;
use App\Services\Patient\PatientReach;
use App\Services\Staff\StaffDirectory;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lab work: every case the clinic has with a dental lab, by where it is — to
 * send, at the lab, arrived and waiting to be fitted, done — and what the labs
 * are still to be paid. A step goes through the same route as Patient 360's
 * (`DentalSpecialtyController::labStep`), which decides who may take it.
 * Paying a lab records an expense, which the clinic approves like any other.
 */
class LabController extends Controller
{
    /** Where a case is, in the order the work moves. A cancelled case is in none. */
    private const STAGES = [
        'to_send' => ['draft'],
        'at_lab' => ['requested', 'accepted', 'design', 'in_production', 'quality_check', 'ready_for_delivery', 'dispatched'],
        'to_fit' => ['delivered', 'trial', 'trial_accepted'],
        'done' => ['fitted', 'completed'],
    ];

    /** The next steps offered from each status; the rest are taken from the patient's record. */
    private const NEXT = [
        'draft' => ['send' => 'Mark sent'],
        'requested' => ['receive' => 'Mark arrived'],
        'accepted' => ['receive' => 'Mark arrived'],
        'design' => ['receive' => 'Mark arrived'],
        'dispatched' => ['receive' => 'Mark arrived'],
        'in_production' => ['receive' => 'Mark arrived'],
        'quality_check' => ['receive' => 'Mark arrived'],
        'ready_for_delivery' => ['receive' => 'Mark arrived'],
        'delivered' => ['fit' => 'Mark fitted', 'trial' => 'Tried in', 'remake' => 'Send back'],
        'trial' => ['accept' => 'Trial accepted', 'remake' => 'Send back'],
        'trial_accepted' => ['fit' => 'Mark fitted', 'remake' => 'Send back'],
        'fitted' => ['complete' => 'Close case'],
    ];

    /** How long a finished case stays on the page. */
    private const DONE_DAYS = 60;

    public function __construct(
        protected ClinicContext $clinicContext,
        protected StaffDirectory $directory,
    ) {}

    public function index(Request $request): Response
    {
        $clinic = $this->authorizeLab();
        $user = $request->user();
        $today = ClinicClock::today();
        $edit = $user->hasClinicPermission(ClinicPermission::QueueManage) || $user->hasClinicPermission(ClinicPermission::ClinicalEdit);
        $clinical = $user->hasClinicPermission(ClinicPermission::ClinicalEdit);
        $pay = $user->hasClinicPermission(ClinicPermission::ExpenseManage);
        $money = $pay || $user->hasClinicPermission(ClinicPermission::BillingView);
        // What is owed: charged, sent, and not yet in Expenses.
        $owed = $money ? $this->cases($clinic, true)->whereNotIn('status', ['draft', 'cancelled'])->where('lab_charge', '>', 0)
            ->where(fn (Builder $q) => $q->whereNull('charge_expense_id')->orWhereHas('chargeExpense', fn (Builder $e) => $e->where('status', ClinicExpense::REJECTED)))
            ->get(['id', 'lab_charge']) : null;

        $orders = $this->cases($clinic, true)
            ->where(fn (Builder $q) => $q
                ->whereIn('status', [...self::STAGES['to_send'], ...self::STAGES['at_lab'], ...self::STAGES['to_fit']])
                ->orWhere(fn (Builder $done) => $done->whereIn('status', self::STAGES['done'])->where('updated_at', '>=', now()->subDays(self::DONE_DAYS)))
                // An unpaid bill is listed however old, so the total can be checked line by line.
                ->orWhereIn('id', $owed?->pluck('id') ?? []))
            ->with(['patient', 'requestingDoctor', 'chargeExpense'])
            ->orderByRaw('delivery_due_date is null')->orderBy('delivery_due_date')->orderByDesc('id')
            ->limit(300)->get();

        $rows = $orders->map(function (LabOrder $order) use ($today, $edit, $clinical, $pay, $money) {
            $status = $order->status->value;
            $stage = collect(self::STAGES)->search(fn (array $statuses) => in_array($status, $statuses, true));
            $due = $order->delivery_due_date ? CarbonImmutable::parse($order->delivery_due_date->toDateString()) : null;
            $waiting = in_array($stage, ['to_send', 'at_lab'], true);
            $recorded = $order->chargeExpense !== null && $order->chargeExpense->status !== ClinicExpense::REJECTED;

            return [
                'id' => $order->id,
                'number' => $order->lab_order_number,
                'stage' => $stage,
                'trial' => ['trial' => 'Tried in', 'trial_accepted' => 'Trial accepted'][$status] ?? null,
                'patient' => ['name' => trim($order->patient?->first_name.' '.$order->patient?->last_name), 'url' => route('clinic.patients.show', $order->patient_id)],
                'work' => $order->restoration ?: 'Lab work',
                'teeth' => array_values($order->requested_teeth ?? []),
                'material' => $order->material,
                'shade' => $order->shade,
                'lab' => $order->laboratory_name,
                'doctor' => $order->requestingDoctor?->name,
                'due' => $due?->toDateString(),
                'late_days' => $waiting && $due && $due->lessThan($today->startOfDay()) ? (int) $due->diffInDays($today->startOfDay()) : 0,
                'charge' => $money ? $order->lab_charge : null,
                'payment' => ! $money || ! $recorded ? null : ($order->chargeExpense->status === ClinicExpense::PENDING ? 'waiting_approval' : 'paid'),
                'steps' => collect(self::NEXT[$status] ?? [])
                    ->filter(fn (string $label, string $step) => in_array($step, LaboratoryWorkflowService::DESK_STEPS, true) ? $edit : $clinical)
                    ->map(fn (string $label, string $step) => ['key' => $step, 'label' => $label, 'url' => route('clinic.patients.dental.lab.step', [$order->patient_id, $order->id, $step])])
                    ->values(),
                'update_url' => $edit || $pay ? route('clinic.lab.update', $order->id) : null,
                'pay_url' => $pay && ! $recorded && $order->lab_charge > 0 && $stage !== 'to_send' ? route('clinic.lab.pay', $order->id) : null,
            ];
        })->values();

        return Inertia::render('ClinicPortal/Lab/Index', [
            'cases' => $rows,
            'owed' => $owed === null ? null : ['amount' => round((float) $owed->sum('lab_charge'), 2), 'ids' => $owed->pluck('id')],
            'labs' => $this->cases($clinic, false)->whereNotNull('laboratory_name')->distinct()->orderBy('laboratory_name')->limit(50)->pluck('laboratory_name'),
            'methods' => ClinicExpenses::METHODS,
            'can' => ['money' => $money],
            'links' => ['tests' => $user->hasClinicPermission(ClinicPermission::ClinicalView) ? route('clinic.orders.index') : null],
        ]);
    }

    /** The lab, the date it is due back and what it charges. */
    public function update(Request $request, int $labOrder): RedirectResponse
    {
        $clinic = $this->authorizeLab();
        $user = $request->user();
        $pay = $user->hasClinicPermission(ClinicPermission::ExpenseManage);
        abort_unless($pay || $user->hasClinicPermission(ClinicPermission::QueueManage) || $user->hasClinicPermission(ClinicPermission::ClinicalEdit), 403);
        $order = $this->cases($clinic, false)->findOrFail($labOrder);
        $data = $request->validate([
            'laboratory_name' => ['nullable', 'string', 'max:150'],
            'delivery_due_date' => ['nullable', 'date_format:Y-m-d'],
            'lab_charge' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);

        if (array_key_exists('lab_charge', $data)) {
            abort_unless($pay || $user->hasClinicPermission(ClinicPermission::BillingView), 403);
            $recorded = $order->chargeExpense !== null && $order->chargeExpense->status !== ClinicExpense::REJECTED;
            if ($recorded && (float) $data['lab_charge'] !== (float) $order->lab_charge) {
                throw ValidationException::withMessages(['lab_charge' => 'This bill is already in Expenses. Change it there.']);
            }
        }
        $order->update($data);

        return back()->with('success', 'Lab case saved.');
    }

    /** Record what the lab was paid, as an expense. */
    public function pay(Request $request, int $labOrder, ClinicExpenses $expenses): RedirectResponse
    {
        $clinic = $this->authorizeLab();
        $user = $request->user();
        abort_unless($user->hasClinicPermission(ClinicPermission::ExpenseManage), 403);
        $data = $request->validate(['payment_method' => ['required', Rule::in(ClinicExpenses::METHODS)]]);
        $id = $this->cases($clinic, false)->findOrFail($labOrder)->id;

        DB::transaction(function () use ($clinic, $user, $data, $id, $expenses) {
            // Locked, so two clicks cannot pay the lab twice.
            $order = LabOrder::query()->lockForUpdate()->findOrFail($id);
            if ($order->chargeExpense !== null && $order->chargeExpense->status !== ClinicExpense::REJECTED) {
                throw ValidationException::withMessages(['payment_method' => 'This lab bill is already in Expenses.']);
            }
            if (! $order->lab_charge) {
                throw ValidationException::withMessages(['payment_method' => 'Enter what the lab charges first.']);
            }
            $category = $expenses->categories($clinic)->firstWhere('name', 'Dental lab') ?? $expenses->addCategory($clinic, 'Dental lab', $user);
            $expense = $expenses->record($clinic, [
                'title' => 'Lab: '.($order->restoration ?: 'lab work')." ({$order->lab_order_number})",
                'amount' => $order->lab_charge,
                'spent_on' => ClinicClock::today()->toDateString(),
                'category_id' => $category->id,
                'branch_id' => $order->branch_id,
                'payment_method' => $data['payment_method'],
                'notes' => $order->laboratory_name ? "Paid to {$order->laboratory_name}" : null,
            ], $user);
            $order->update(['charge_expense_id' => $expense->id]);
        });

        return back()->with('success', 'Added to Expenses. It counts once it is approved.');
    }

    /** Dental clinics only, and only for those who run the desk or treat patients. */
    private function authorizeLab(): Clinic
    {
        abort_unless(app(ClinicAccess::class)->allows(['extensions' => ['odontogram'], 'permissions' => [ClinicPermission::ClinicalView->value, ClinicPermission::QueueManage->value]]), 403);

        return $this->clinicContext->clinic() ?? abort(403);
    }

    /**
     * This clinic's cases at the branches the member works at; `$here` narrows
     * them to the branch being looked at.
     *
     * @return Builder<LabOrder>
     */
    private function cases(Clinic $clinic, bool $here): Builder
    {
        $membership = $this->clinicContext->membership();
        $branch = $here ? $this->clinicContext->branch() : null;

        $reach = app(PatientReach::class);

        return LabOrder::query()->where('clinic_id', $clinic->id)
            ->when($reach->isNarrowed(), fn (Builder $q) => $q->whereIn('patient_id', $reach->patientIds()))
            ->when(! $this->directory->clinicWide($membership), fn (Builder $q) => $q->whereIn('branch_id', $this->directory->branches($clinic, $membership)->pluck('id')))
            ->when($branch, fn (Builder $q) => $q->where('branch_id', $branch->id));
    }
}
