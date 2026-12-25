<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\ClinicFeeVersion;
use App\Services\Billing\ClinicFees;
use App\Services\ClinicContext;
use App\Services\Security\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Fees page: what a visit costs. Anyone who reaches Settings can read it;
 * only the owner or an all-branch administrator (`ClinicFees::mayChange`)
 * changes a fee, the switch or the free follow-up window. The checks are
 * here and in `ClinicFees`, not in what the screen hides.
 */
class FeeController extends Controller
{
    use LinksSettingsPages;

    private const LABELS = [
        ClinicFeeVersion::REGISTRATION => 'Registration (once per patient)',
        ClinicFeeVersion::CONSULTATION_NEW => 'New patient consultation',
        ClinicFeeVersion::CONSULTATION_REPEAT => 'Repeat consultation (new problem)',
        ClinicFeeVersion::CONSULTATION_FOLLOW_UP => 'Follow-up (same open case)',
        ClinicFeeVersion::CONSULTATION_EMERGENCY => 'Emergency consultation',
    ];

    public function __construct(protected ClinicContext $context, protected ClinicFees $fees) {}

    public function index(): Response
    {
        $clinic = $this->context->clinic();
        $user = request()->user();
        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->orderBy('name')->get(['id', 'name']);
        $doctors = ClinicEmployee::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereHas('practitionerProfile')->orderBy('name')->limit(300)->get(['id', 'name']);
        $open = ClinicFeeVersion::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereNull('effective_to')->orderBy('fee_key')->limit(1000)->get();

        $row = fn (ClinicFeeVersion $fee) => [
            'id' => $fee->id,
            'fee_key' => $fee->fee_key,
            'label' => self::LABELS[$fee->fee_key] ?? $fee->fee_key,
            'branch_id' => $fee->branch_id,
            'branch' => $branches->firstWhere('id', $fee->branch_id)?->name,
            'doctor_id' => $fee->doctor_id,
            'doctor' => $doctors->firstWhere('id', $fee->doctor_id)?->name,
            'amount' => (float) $fee->amount,
            'enabled' => $fee->is_enabled,
            'starts' => $fee->effective_from->toDateString(),
        ];

        return Inertia::render('ClinicPortal/Settings/Fees', [
            'settings_links' => $this->settingsLinks($clinic),
            'can_change' => $this->fees->mayChange($user, $clinic),
            'runs_dental' => $this->fees->runsDental($clinic),
            'rules_enabled' => $this->fees->rulesEnabled($clinic),
            'follow_up_free_days' => $this->fees->followUpFreeDays($clinic),
            'keys' => collect(self::LABELS)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'clinic_fees' => $open->filter(fn ($fee) => $fee->branch_id === null && $fee->doctor_id === null)->map($row)->values()->all(),
            'overrides' => $open->filter(fn ($fee) => $fee->branch_id !== null || $fee->doctor_id !== null)->map($row)->values()->all(),
            'branches' => $branches->map(fn ($branch) => ['id' => $branch->id, 'name' => $branch->name])->all(),
            'doctors' => $doctors->map(fn ($doctor) => ['id' => $doctor->id, 'name' => $doctor->name])->all(),
            'links' => ['store' => route('admin.settings.fees.store'), 'rules' => route('admin.settings.fees.rules')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $clinic = $this->context->clinic();
        $data = $request->validate([
            'fee_key' => ['required', Rule::in(ClinicFeeVersion::KEYS)],
            'branch_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'enabled' => ['required', 'boolean'],
            'starts_on' => ['nullable', 'date'],
        ]);
        $branch = isset($data['branch_id']) ? Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->findOrFail($data['branch_id']) : null;
        $doctor = isset($data['doctor_id']) ? ClinicEmployee::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->findOrFail($data['doctor_id']) : null;
        $from = isset($data['starts_on']) ? CarbonImmutable::parse($data['starts_on'])->startOfDay() : null;

        try {
            $this->fees->change($clinic, $request->user(), $data['fee_key'], $branch, $doctor, (float) $data['amount'], (bool) $data['enabled'], $from);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Fee saved.');
    }

    public function updateRules(Request $request): RedirectResponse
    {
        $clinic = $this->context->clinic();
        abort_unless($this->fees->mayChange($request->user(), $clinic), 403, 'Only the owner or an all-branch administrator can change fees.');
        $data = $request->validate([
            'rules_enabled' => ['required', 'boolean'],
            'follow_up_free_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        if ($data['rules_enabled'] && ! $this->fees->runsDental($clinic)) {
            return back()->withErrors(['rules_enabled' => 'The fee rules are available to clinics that run Dental.']);
        }
        $config = $clinic->billing_config ?? [];
        $before = ['rules_enabled' => $this->fees->rulesEnabled($clinic), 'follow_up_free_days' => $this->fees->followUpFreeDays($clinic)];
        $config[ClinicFees::SWITCH] = (bool) $data['rules_enabled'];
        $config[ClinicFees::FOLLOW_UP_FREE_DAYS] = $data['follow_up_free_days'] ?? null;
        $clinic->update(['billing_config' => $config]);
        app(SecurityAudit::class)->record('fee.rules_changed', $clinic, ['from' => $before, 'to' => ['rules_enabled' => (bool) $data['rules_enabled'], 'follow_up_free_days' => $data['follow_up_free_days'] ?? null]], ['clinic_id' => $clinic->id]);

        return back()->with('success', 'Fee rules saved.');
    }
}
