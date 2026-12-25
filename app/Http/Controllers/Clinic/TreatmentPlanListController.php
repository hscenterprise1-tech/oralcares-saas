<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\TreatmentPlan;
use App\Services\Clinical\ClinicalPrivacy;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Support\ClinicAccess\ClinicAccess;
use App\TreatmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every dental treatment plan in the clinic, by where it stands: waiting for
 * the patient's yes, under way, paused, finished or not going ahead. A plan is
 * worked on from the patient's record; this page only finds it. A member sees
 * the patients of their own branches, and amounts only with billing access.
 */
class TreatmentPlanListController extends Controller
{
    private const VIEWS = [
        'waiting' => [TreatmentPlan::PROPOSED, TreatmentPlan::PRESENTED, TreatmentPlan::DRAFT],
        'running' => [TreatmentPlan::ACCEPTED, TreatmentPlan::ACTIVE],
        'paused' => [TreatmentPlan::PAUSED],
        'completed' => [TreatmentPlan::COMPLETED],
        'dropped' => [TreatmentPlan::DECLINED, TreatmentPlan::CANCELLED, TreatmentPlan::REFERRED],
    ];

    public function __construct(
        protected ClinicContext $clinicContext,
        protected PatientBranchAccess $branchAccess,
    ) {}

    public function index(Request $request): Response
    {
        // As before (clinical or billing), and not for someone whose work is the accounts alone.
        abort_unless(app(ClinicAccess::class)->allows(['extensions' => ['odontogram'], 'permissions' => [ClinicPermission::ClinicalView->value, ClinicPermission::BillingView->value]])
            && app(ClinicalPrivacy::class)->canViewTreatments($request->user()), 403);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $money = $request->user()->hasClinicPermission(ClinicPermission::BillingView);

        $view = array_key_exists((string) $request->query('view'), self::VIEWS) ? (string) $request->query('view') : 'waiting';
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 80);

        $plans = fn (): Builder => TreatmentPlan::query()->where('clinic_id', $clinic->id)
            ->whereIn('patient_id', $this->branchAccess->restrict(Patient::query()->where('patients.clinic_id', $clinic->id))
                ->when($search !== '', fn (Builder $q) => $q->matchingSearch($search))
                ->select('patients.id'));

        $byStatus = $plans()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $counts = collect(self::VIEWS)->map(fn (array $statuses) => (int) $byStatus->only($statuses)->sum());

        $live = fn (Builder $q) => $q->where('status', '!=', TreatmentStatus::Aborted->value);
        $done = fn (Builder $q) => $q->where('status', TreatmentStatus::Completed->value);

        $page = $plans()->whereIn('status', self::VIEWS[$view])
            ->with(['patient', 'author'])
            ->withCount(['records as items_total' => $live, 'records as items_done' => $done])
            ->withSum(['records as estimate' => $live], 'price')
            ->withSum(['records as done_value' => $done], 'price')
            ->latest('id')->paginate(20)->withQueryString()
            ->through(fn (TreatmentPlan $plan) => [
                'id' => $plan->id,
                'title' => $plan->title ?: 'Treatment plan',
                'status' => $plan->status,
                'patient' => ['name' => $plan->patient?->name ?? 'Patient', 'url' => route('clinic.patients.show', $plan->patient_id)],
                'doctor' => $plan->author?->name,
                'made_on' => $plan->created_at?->toIso8601String(),
                'items_total' => (int) $plan->items_total,
                'items_done' => (int) $plan->items_done,
                'estimate' => $money ? (float) $plan->estimate : null,
                'pending' => $money ? max(0, (float) $plan->estimate - (float) $plan->done_value) : null,
                'reason' => $plan->status_reason,
                'estimate_url' => route('clinic.patients.dental.plans.estimate', [$plan->patient_id, $plan->id]),
            ]);

        // Of the patients who have answered, how many said yes.
        $yes = $counts['running'] + $counts['paused'] + $counts['completed'];
        $answered = $yes + (int) $byStatus->get(TreatmentPlan::DECLINED, 0);

        return Inertia::render('ClinicPortal/TreatmentPlans/Index', [
            'plans' => $page,
            'counts' => $counts,
            'acceptance' => $answered > 0 ? ['yes' => $yes, 'answered' => $answered] : null,
            'filters' => ['view' => $view, 'q' => $search],
        ]);
    }
}
