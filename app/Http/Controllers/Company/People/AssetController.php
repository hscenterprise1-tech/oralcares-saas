<?php

namespace App\Http\Controllers\Company\People;

use App\Http\Controllers\Controller;
use App\Models\CompanyAsset;
use App\Models\CompanyAssetEvent;
use App\Models\CompanyEmployee;
use App\Services\People\WorkplaceNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's equipment and who is holding it.
 */
class AssetController extends Controller
{
    public function index(): Response
    {
        $assets = CompanyAsset::with(['employee.user:id,name', 'events.employee.user:id,name'])->orderBy('name')->get();

        return Inertia::render('Company/People/Assets', [
            'assets' => $assets->map(fn (CompanyAsset $asset) => [
                'id' => $asset->id,
                'code' => $asset->asset_code,
                'name' => $asset->name,
                'category' => $asset->category,
                'serial_number' => $asset->serial_number,
                'purchased_on' => $asset->purchased_on?->toDateString(),
                'cost' => $asset->cost !== null ? (float) $asset->cost : null,
                'status' => $asset->status,
                'holder' => $asset->employee?->user?->name,
                'assigned_on' => $asset->assigned_on?->toDateString(),
                'notes' => $asset->notes,
                'history' => $asset->events->take(6)->map(fn (CompanyAssetEvent $event) => [
                    'action' => $event->action,
                    'who' => $event->employee?->user?->name,
                    'at' => CompanyEmployee::localDate($event->created_at),
                ])->values()->all(),
            ])->all(),
            'employees' => CompanyEmployee::with('user:id,name')->get()
                ->reject(fn (CompanyEmployee $e) => in_array($e->employment_status->value, ['terminated', 'resigned'], true))
                ->map(fn (CompanyEmployee $e) => ['id' => $e->id, 'name' => $e->user?->name ?? $e->employee_code])
                ->values()->all(),
            'categories' => CompanyAsset::CATEGORIES,
            'can' => ['manage' => Gate::allows('manage-employees')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $validated = $this->validated($request);

        DB::transaction(function () use ($validated, $request): void {
            $asset = CompanyAsset::create($validated + ['asset_code' => 'AST-'.Str::upper(Str::random(6)), 'status' => 'available']);
            $this->log($asset, 'added', null, $request);
        });

        return back()->with('success', 'Asset added.');
    }

    public function update(Request $request, CompanyAsset $asset): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $asset->update($this->validated($request));

        return back()->with('success', 'Asset saved.');
    }

    public function assign(Request $request, CompanyAsset $asset): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $validated = $request->validate(['employee_id' => ['required', 'exists:company_employees,id']]);

        DB::transaction(function () use ($asset, $validated, $request): void {
            $locked = CompanyAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'available') {
                throw ValidationException::withMessages(['employee_id' => 'Only an available asset can be handed out.']);
            }

            $locked->update(['status' => 'assigned', 'employee_id' => $validated['employee_id'], 'assigned_on' => CompanyEmployee::localDate(now())]);
            $this->log($locked, 'assigned', (int) $validated['employee_id'], $request);
        });

        app(WorkplaceNotifier::class)->send(
            CompanyEmployee::find($validated['employee_id'])?->user,
            'Company equipment issued to you',
            "{$asset->name} ({$asset->asset_code}).",
            route('company.me.index'),
        );

        return back()->with('success', 'Asset handed over.');
    }

    /** Take it back, send it for repair, retire it, or make it available again. */
    public function status(Request $request, CompanyAsset $asset): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $validated = $request->validate(['status' => ['required', Rule::in(['available', 'repair', 'retired'])]]);

        DB::transaction(function () use ($asset, $validated, $request): void {
            $holder = $asset->employee_id;
            $action = match (true) {
                $validated['status'] === 'repair' => 'sent to repair',
                $validated['status'] === 'retired' => 'retired',
                $holder !== null => 'returned',
                default => 'made available',
            };

            $asset->update(['status' => $validated['status'], 'employee_id' => null, 'assigned_on' => null]);
            $this->log($asset, $action, $holder, $request);
        });

        return back()->with('success', 'Asset updated.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(CompanyAsset::CATEGORIES)],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'purchased_on' => ['nullable', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function log(CompanyAsset $asset, string $action, ?int $employeeId, Request $request): void
    {
        CompanyAssetEvent::create([
            'asset_id' => $asset->id,
            'employee_id' => $employeeId,
            'action' => $action,
            'actor_id' => $request->user()->id,
            'created_at' => now(),
        ]);
    }
}
