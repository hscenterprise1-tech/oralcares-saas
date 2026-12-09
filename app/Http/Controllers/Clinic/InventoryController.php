<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureClinicEntitled;
use App\InventoryTransactionType;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryVendor;
use App\Services\ClinicContext;
use App\Services\Inventory\ClinicInventory;
use App\Services\Reception\IntakeSubmissions;
use App\Support\ClinicAccess\ClinicAccess;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock at the branch being worked: what is on hand, what is low or
 * expiring, deliveries received, materials used, corrections, and the
 * history of every movement.
 *
 * `inventory.view` sees it; `inventory.use` records stock used;
 * `inventory.manage` adds items, receives deliveries and corrects counts.
 * Each action checks its own permission here as well as on its route, every
 * item, batch and supplier is looked up inside this clinic, and every stock
 * movement is for the branch being worked, never one named by the request.
 */
class InventoryController extends Controller
{
    public function __construct(
        protected ClinicContext $clinicContext,
        protected ClinicInventory $inventory,
    ) {}

    public function index(Request $request): Response
    {
        $this->assertPlanHasStock();
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branch = $this->clinicContext->requireBranch();
        $user = $request->user();

        $filters = [
            'q' => trim((string) $request->query('q', '')) ?: null,
            'status' => in_array($request->query('status'), ['attention', 'out', 'low', 'ok', 'inactive'], true) ? $request->query('status') : null,
            'category' => ClinicInventory::categories()->has($request->query('category')) ? $request->query('category') : null,
        ];
        $tab = in_array($request->query('tab'), ['stock', 'history', 'report'], true) ? $request->query('tab') : 'stock';
        $all = $this->inventory->items($clinic, $branch);
        $items = $filters['q'] || $filters['status'] || $filters['category'] ? $this->inventory->items($clinic, $branch, $filters) : $all;

        $history = $tab === 'history'
            ? $this->inventory->history($clinic, $branch, ['type' => $this->type($request->query('type')), 'item_id' => $request->integer('item_id') ?: null, 'q' => null])
                ->through(fn ($tx) => [
                    'id' => $tx->id,
                    'when' => $tx->created_at?->toIso8601String(),
                    'type' => $tx->transaction_type->value,
                    'item' => $tx->item?->name,
                    'unit' => $tx->item?->unit,
                    'quantity' => (float) $tx->quantity,
                    'batch' => $tx->batch?->batch_number,
                    'expiry' => $tx->batch?->expiry_date?->toDateString(),
                    'by' => $tx->user?->name,
                    'vendor' => $tx->vendor?->name,
                    'unit_cost' => $tx->unit_cost !== null ? (float) $tx->unit_cost : null,
                    'invoice' => $tx->invoice_reference,
                    'reason' => $tx->reason,
                    'notes' => $tx->notes,
                ])
            : null;

        return Inertia::render('ClinicPortal/Inventory/Index', [
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'tab' => $tab,
            'items' => $items,
            'batches' => $this->inventory->batches($clinic, $branch),
            'report' => $this->inventory->report($clinic, $branch, $all),
            'history' => $history,
            'vendors' => InventoryVendor::query()->where('clinic_id', $clinic->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => ClinicInventory::categories()->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'reasons' => collect(ClinicInventory::ADJUSTMENT_REASONS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'types' => collect(InventoryTransactionType::cases())->map(fn ($case) => ['value' => $case->value, 'label' => ucwords(str_replace('_', ' ', $case->value))])->values(),
            'filters' => $filters + ['type' => $this->type($request->query('type')), 'item_id' => $request->integer('item_id') ?: null],
            'can' => [
                'use' => $user->hasClinicPermission(ClinicPermission::InventoryUse),
                'manage' => $user->hasClinicPermission(ClinicPermission::InventoryManage),
            ],
            'links' => [
                'index' => route('clinic.inventory.index', [], false),
                'items' => route('clinic.inventory.items.store', [], false),
                'item' => route('clinic.inventory.items.update', ['item' => '__ID__'], false),
                'receive' => route('clinic.inventory.receive', ['item' => '__ID__'], false),
                'use' => route('clinic.inventory.use', ['item' => '__ID__'], false),
                'adjust' => route('clinic.inventory.adjust', ['batch' => '__ID__'], false),
            ],
        ]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(ClinicInventory::categories()->keys()->all())],
            'unit' => ['required', 'string', 'max:20'],
            'sku' => ['nullable', 'string', 'max:60'],
            'brand' => ['nullable', 'string', 'max:80'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        return $this->attempt(fn () => $this->inventory->createItem($clinic, $request->user(), $data), 'Item added.');
    }

    public function updateItem(Request $request, int $item): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $record = InventoryItem::query()->where('clinic_id', $clinic->id)->findOrFail($item);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'category' => ['sometimes', 'required', Rule::in(ClinicInventory::categories()->keys()->all())],
            'unit' => ['sometimes', 'required', 'string', 'max:20'],
            'brand' => ['nullable', 'string', 'max:80'],
            'minimum_stock' => ['sometimes', 'numeric', 'min:0', 'max:1000000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return $this->attempt(fn () => $this->inventory->updateItem($clinic, $request->user(), $record, $data), 'Item saved.');
    }

    public function receive(Request $request, int $item, IntakeSubmissions $submissions): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branch = $this->clinicContext->requireBranch();
        $record = InventoryItem::query()->where('clinic_id', $clinic->id)->findOrFail($item);
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'batch_number' => ['nullable', 'string', 'max:60'],
            'expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'vendor_id' => ['nullable', 'integer'],
            'vendor_name' => ['nullable', 'string', 'max:120'],
            'invoice_reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $done = false;
        $take = function () use ($clinic, $branch, $request, $record, $data, &$done): RedirectResponse {
            return $this->attempt(function () use ($clinic, $branch, $request, $record, $data, &$done) {
                $this->inventory->receive($clinic, $branch, $request->user(), $record, (float) $data['quantity'], $data);
                $done = true;
            }, 'Stock received.');
        };

        return $this->once($submissions, $data['idempotency_key'] ?? null, "stockin:{$record->id}", $take, function () use (&$done): bool {
            return $done;
        }, 'This delivery was already recorded; it was not added twice.');
    }

    public function use(Request $request, int $item, IntakeSubmissions $submissions): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryUse);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branch = $this->clinicContext->requireBranch();
        $record = InventoryItem::query()->where('clinic_id', $clinic->id)->findOrFail($item);
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $done = false;
        $take = function () use ($clinic, $branch, $request, $record, $data, &$done): RedirectResponse {
            return $this->attempt(function () use ($clinic, $branch, $request, $record, $data, &$done) {
                $this->inventory->consume($clinic, $branch, $request->user(), $record, (float) $data['quantity'], $data['notes'] ?? null);
                $done = true;
            }, 'Stock use recorded.');
        };

        return $this->once($submissions, $data['idempotency_key'] ?? null, "stockuse:{$record->id}", $take, function () use (&$done): bool {
            return $done;
        }, 'This was already recorded; it was not taken off twice.');
    }

    public function adjust(Request $request, int $batch, IntakeSubmissions $submissions): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branch = $this->clinicContext->requireBranch();
        $record = InventoryBatch::query()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->findOrFail($batch);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(ClinicInventory::ADJUSTMENT_REASONS))],
            'quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $done = false;
        $take = function () use ($clinic, $branch, $request, $record, $data, &$done): RedirectResponse {
            return $this->attempt(function () use ($clinic, $branch, $request, $record, $data, &$done) {
                $this->inventory->adjust($clinic, $branch, $request->user(), $record, $data['reason'], (float) $data['quantity'], $data['notes'] ?? null);
                $done = true;
            }, 'Stock corrected.');
        };

        return $this->once($submissions, $data['idempotency_key'] ?? null, "stockfix:{$record->id}", $take, function () use (&$done): bool {
            return $done;
        }, 'This correction was already recorded; it was not made twice.');
    }

    /** A request key, when the form sent one, makes a repeated submit do the work once. */
    private function once(IntakeSubmissions $submissions, ?string $key, string $action, Closure $take, Closure $done, string $replayed): RedirectResponse
    {
        if ($key === null || $key === '') {
            return $take();
        }

        return $submissions->onceRedirect($this->clinicContext->clinic(), request()->user(), $key, $action, $take, $done, $replayed, atomic: true);
    }

    /** Run the work; a refusal the service explains is shown on the page, nothing is saved. */
    private function attempt(Closure $work, string $success): RedirectResponse
    {
        try {
            $work();
        } catch (DomainException $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }

        return back()->with('success', $success);
    }

    private function requires(ClinicPermission $permission): void
    {
        $this->assertPlanHasStock();
        abort_unless(request()->user()?->hasClinicPermission($permission), 403, 'You do not have permission to do this.');
    }

    /** Stock is a plan capability: a clinic whose plan does not grant it is refused, whatever its role. */
    private function assertPlanHasStock(): void
    {
        abort_unless(app(ClinicAccess::class)->allows(['capabilities' => ['inventory']]), 403, EnsureClinicEntitled::REFUSAL);
    }

    private function type(mixed $value): ?string
    {
        return InventoryTransactionType::tryFrom((string) $value)?->value;
    }
}
