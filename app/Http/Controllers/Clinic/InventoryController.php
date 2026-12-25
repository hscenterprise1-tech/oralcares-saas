<?php

namespace App\Http\Controllers\Clinic;

use App\BranchStatus;
use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureClinicEntitled;
use App\InventoryTransactionType;
use App\Models\Branch;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryVendor;
use App\Services\Clinic\BranchAccess;
use App\Services\ClinicContext;
use App\Services\Governance\OwnerSignOff;
use App\Services\Inventory\ClinicInventory;
use App\Services\Inventory\ClinicPurchasing;
use App\Services\Reception\IntakeSubmissions;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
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
        protected ClinicPurchasing $purchasing,
    ) {}

    public function index(Request $request): Response
    {
        $this->assertPlanHasStock();
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branch = $this->clinicContext->requireBranch();
        $user = $request->user();

        $tab = in_array($request->query('tab'), ['stock', 'orders', 'suppliers', 'history'], true) ? $request->query('tab') : 'stock';
        // The page searches and filters the list itself, so it is always sent whole.
        $items = $this->inventory->items($clinic, $branch);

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
            'used_30_days' => $tab === 'history' ? $this->inventory->report($clinic, $branch, $items)['used_30_days'] : [],
            'other_branches' => Branch::query()->where('clinic_id', $clinic->id)->where('status', BranchStatus::Active)->whereKeyNot($branch->id)->orderBy('name')->get(['id', 'name']),
            'history' => $history,
            'orders' => $tab === 'orders' ? $this->purchasing->orders($clinic, $branch) : null,
            'suppliers' => $tab === 'suppliers' ? $this->purchasing->suppliers($clinic) : null,
            'vendors' => InventoryVendor::query()->where('clinic_id', $clinic->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => ClinicInventory::categories()->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'reasons' => collect(ClinicInventory::ADJUSTMENT_REASONS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'filters' => [
                'status' => in_array($request->query('status'), ['attention', 'out', 'low'], true) ? $request->query('status') : null,
                'type' => $this->type($request->query('type')),
            ],
            'can' => [
                'owner' => app(OwnerSignOff::class)->isOwner($clinic, $user),
                'use' => $user->hasClinicPermission(ClinicPermission::InventoryUse),
                'manage' => $user->hasClinicPermission(ClinicPermission::InventoryManage),
                // The stock and supplier lists, shared by every branch.
                'manageShared' => $user->hasClinicPermission(ClinicPermission::InventoryManage) && app(BranchAccess::class)->clinicWide(),
            ],
            'links' => [
                'index' => route('clinic.inventory.index', [], false),
                'items' => route('clinic.inventory.items.store', [], false),
                'item' => route('clinic.inventory.items.update', ['item' => '__ID__'], false),
                'receive' => route('clinic.inventory.receive', ['item' => '__ID__'], false),
                'use' => route('clinic.inventory.use', ['item' => '__ID__'], false),
                'send' => route('clinic.inventory.send', ['item' => '__ID__'], false),
                'adjust' => route('clinic.inventory.adjust', ['batch' => '__ID__'], false),
                'suppliers' => route('clinic.inventory.suppliers.store', [], false),
                'supplier' => route('clinic.inventory.suppliers.update', ['supplier' => '__ID__'], false),
                'orders' => route('clinic.inventory.orders.store', [], false),
                'order_receive' => route('clinic.inventory.orders.receive', ['order' => '__ID__'], false),
                'order_cancel' => route('clinic.inventory.orders.cancel', ['order' => '__ID__'], false),
                'order_approve' => route('clinic.inventory.orders.approve', ['order' => '__ID__'], false),
                'supplier_pay' => route('clinic.inventory.suppliers.pay', ['supplier' => '__ID__'], false),
            ],
        ]);
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        return $this->saveSupplier($request, null);
    }

    public function updateSupplier(Request $request, int $supplier): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);

        return $this->saveSupplier($request, InventoryVendor::query()->where('clinic_id', $clinic->id)->findOrFail($supplier));
    }

    private function saveSupplier(Request $request, ?InventoryVendor $supplier): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        // The supplier list is one for every branch.
        app(BranchAccess::class)->authorizeClinicWide();
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:160'],
            'address' => ['nullable', 'string', 'max:255'],
            'gst_number' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return $this->attempt(fn () => $this->purchasing->saveSupplier($clinic, $request->user(), $data, $supplier), 'Supplier saved.');
    }

    public function storeOrder(Request $request, IntakeSubmissions $submissions): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branch = $this->clinicContext->requireBranch();
        $data = $request->validate([
            'vendor_id' => ['required', 'integer'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $done = false;
        $take = function () use ($clinic, $branch, $request, $data, &$done): RedirectResponse {
            return $this->attempt(function () use ($clinic, $branch, $request, $data, &$done) {
                $this->purchasing->order($clinic, $branch, $request->user(), (int) $data['vendor_id'], array_values($data['lines']), $data['notes'] ?? null);
                $done = true;
            }, 'Order saved.');
        };

        return $this->once($submissions, $data['idempotency_key'] ?? null, "stockorder:{$branch->id}", $take, function () use (&$done): bool {
            return $done;
        }, 'This order was already saved; it was not made twice.');
    }

    public function receiveOrder(Request $request, int $order, IntakeSubmissions $submissions): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branch = $this->clinicContext->requireBranch();
        $record = $this->orderHere($order);
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:60'],
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'invoice_reference' => ['nullable', 'string', 'max:80'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $done = false;
        $take = function () use ($clinic, $branch, $request, $record, $data, &$done): RedirectResponse {
            return $this->attempt(function () use ($clinic, $branch, $request, $record, $data, &$done) {
                $this->purchasing->receive($clinic, $branch, $request->user(), $record, array_values($data['lines']), $data['invoice_reference'] ?? null);
                $done = true;
            }, 'Goods added to stock.');
        };

        return $this->once($submissions, $data['idempotency_key'] ?? null, "stockorderin:{$record->id}", $take, function () use (&$done): bool {
            return $done;
        }, 'This delivery was already recorded; it was not added twice.');
    }

    public function cancelOrder(Request $request, int $order): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $record = $this->orderHere($order);

        return $this->attempt(fn () => $this->purchasing->cancel($clinic, $request->user(), $record), 'Order cancelled.');
    }

    public function approveOrder(Request $request, int $order): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $record = InventoryPurchaseOrder::query()->where('clinic_id', $clinic->id)->findOrFail($order);

        return $this->attempt(fn () => $this->purchasing->approve($clinic, $request->user(), $record), 'Order approved. It can be sent to the supplier now.');
    }

    public function paySupplier(Request $request, int $supplier): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $vendor = InventoryVendor::query()->where('clinic_id', $clinic->id)->findOrFail($supplier);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.ClinicClock::today()->toDateString()],
            'payment_method' => ['required', 'in:cash,upi,card,bank_transfer,cheque'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(fn () => $this->purchasing->pay($clinic, $request->user(), $vendor, (float) $data['amount'], $data['paid_on'], $data['payment_method'], $data['note'] ?? null), 'Payment to the supplier saved.');
    }

    /** An order of the branch being worked. */
    private function orderHere(int $order): InventoryPurchaseOrder
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);

        return InventoryPurchaseOrder::query()->where('clinic_id', $clinic->id)->where('branch_id', $this->clinicContext->requireBranch()->id)->findOrFail($order);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        // The stock list is one for every branch; quantities are per branch.
        app(BranchAccess::class)->authorizeClinicWide();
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
        // The item's name, status and low-stock level are one for every branch; counting stock is per branch.
        app(BranchAccess::class)->authorizeClinicWide();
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

        // Typing a supplier the clinic does not have adds one to the shared list.
        $newSupplier = trim((string) ($data['vendor_name'] ?? ''));
        if (empty($data['vendor_id']) && $newSupplier !== '' && ! InventoryVendor::query()->where('clinic_id', $clinic->id)->where('name', $newSupplier)->exists()) {
            app(BranchAccess::class)->authorizeClinicWide();
        }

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

    public function send(Request $request, int $item, IntakeSubmissions $submissions): RedirectResponse
    {
        $this->requires(ClinicPermission::InventoryManage);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $branch = $this->clinicContext->requireBranch();
        $record = InventoryItem::query()->where('clinic_id', $clinic->id)->findOrFail($item);
        $data = $request->validate([
            'to_branch_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:200'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);
        $to = Branch::query()->where('clinic_id', $clinic->id)->where('status', BranchStatus::Active)->findOrFail($data['to_branch_id']);

        $done = false;
        $take = function () use ($clinic, $branch, $to, $request, $record, $data, &$done): RedirectResponse {
            return $this->attempt(function () use ($clinic, $branch, $to, $request, $record, $data, &$done) {
                $this->inventory->transfer($clinic, $branch, $to, $request->user(), $record, (float) $data['quantity'], $data['notes'] ?? null);
                $done = true;
            }, "Sent to {$to->name}.");
        };

        return $this->once($submissions, $data['idempotency_key'] ?? null, "stocksend:{$record->id}", $take, function () use (&$done): bool {
            return $done;
        }, 'This was already sent; it was not sent twice.');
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
