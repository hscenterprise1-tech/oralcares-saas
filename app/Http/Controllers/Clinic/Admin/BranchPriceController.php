<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CatalogPriceVersion;
use App\Models\Clinic;
use App\Models\ClinicalProcedure;
use App\Services\ClinicContext;
use App\Services\Treatment\CatalogPricing;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Branch prices: what a service costs at one branch when that differs from the
 * clinic price, and "Use clinic price" to go back. The rights are the existing
 * service-price rights (`CatalogPricing`): the catalogue permission, at a
 * branch the member works at, or at any branch with All-Branch Access. This is
 * separate from the visit fees on the Fees page, which a branch admin cannot change.
 */
class BranchPriceController extends Controller
{
    use LinksSettingsPages;

    public function __construct(protected ClinicContext $context, protected CatalogPricing $pricing) {}

    public function index(Request $request): Response
    {
        $clinic = $this->context->clinic();
        $membership = $this->context->membership();
        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->orderBy('name')->get(['id', 'name'])
            ->filter(fn (Branch $branch) => $membership?->is_primary_owner || $membership?->has_all_branches_access || $membership?->hasAccessToBranch($branch))->values();
        $branch = $branches->firstWhere('id', (int) $request->query('branch_id')) ?? $branches->firstWhere('id', $this->context->branch()?->id) ?? $branches->first();
        $q = trim((string) $request->query('q', ''));

        $services = ClinicalProcedure::query()->where('clinic_id', $clinic->id)->where('is_active', true)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('code', 'like', $q.'%')->orWhere('name', 'like', $q.'%')))
            ->orderBy('name')->limit(100)->get(['id', 'code', 'name', 'category']);
        $now = now();
        $open = CatalogPriceVersion::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereIn('clinical_procedure_id', $services->pluck('id'))
            ->where('effective_from', '<=', $now)->where(fn ($w) => $w->whereNull('effective_to')->orWhere('effective_to', '>', $now))
            ->when($branch, fn ($b) => $b->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branch->id)), fn ($b) => $b->whereNull('branch_id'))
            ->get(['clinical_procedure_id', 'branch_id', 'amount']);

        return Inertia::render('ClinicPortal/Admin/BranchPrices', [
            'settings_links' => $this->settingsLinks($clinic),
            'branches' => $branches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->all(),
            'branch' => $branch ? ['id' => $branch->id, 'name' => $branch->name] : null,
            'q' => $q,
            'services' => $services->map(function (ClinicalProcedure $service) use ($open, $branch) {
                $clinicPrice = $open->first(fn ($p) => $p->clinical_procedure_id === $service->id && $p->branch_id === null);
                $branchPrice = $branch ? $open->first(fn ($p) => $p->clinical_procedure_id === $service->id && $p->branch_id === $branch->id) : null;

                return ['id' => $service->id, 'code' => $service->code, 'name' => $service->name, 'category' => $service->category,
                    'clinic_price' => $clinicPrice ? (float) $clinicPrice->amount : null, 'branch_price' => $branchPrice ? (float) $branchPrice->amount : null];
            })->values()->all(),
            'links' => ['self' => route('admin.catalog.branch-prices.index'), 'set' => route('admin.catalog.branch-prices.set'), 'clear' => route('admin.catalog.branch-prices.clear')],
        ]);
    }

    public function set(Request $request): RedirectResponse
    {
        [$clinic, $branch, $service] = $this->target($request);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0', 'max:1000000']]);
        try {
            $this->pricing->change($clinic, 'clinical_procedure_id', $service->id, (float) $data['amount'], $branch, $request->user());
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        return back()->with('success', 'Branch price saved.');
    }

    public function clear(Request $request): RedirectResponse
    {
        [$clinic, $branch, $service] = $this->target($request);
        try {
            $this->pricing->useClinicPrice($clinic, 'clinical_procedure_id', $service->id, $branch, $request->user());
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        return back()->with('success', 'This branch now uses the clinic price.');
    }

    /** @return array{0: Clinic, 1: Branch, 2: ClinicalProcedure} */
    private function target(Request $request): array
    {
        $clinic = $this->context->clinic();
        $ids = $request->validate(['branch_id' => ['required', 'integer'], 'procedure_id' => ['required', 'integer']]);

        return [
            $clinic,
            Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->findOrFail($ids['branch_id']),
            ClinicalProcedure::query()->where('clinic_id', $clinic->id)->findOrFail($ids['procedure_id']),
        ];
    }
}
