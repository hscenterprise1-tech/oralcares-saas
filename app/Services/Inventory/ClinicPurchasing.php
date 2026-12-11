<?php

namespace App\Services\Inventory;

use App\InventoryTransactionType;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\InventoryItem;
use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryPurchaseOrderItem;
use App\Models\InventoryTransaction;
use App\Models\InventoryVendor;
use App\Models\InventoryVendorPayment;
use App\Models\User;
use App\PurchaseOrderStatus;
use App\Services\Governance\OwnerSignOff;
use App\Services\Security\SecurityAudit;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The clinic's suppliers and what it has ordered from them. An order is for
 * one branch. Goods that arrive against it go into stock through
 * `ClinicInventory::receive`, the same way any delivery does.
 */
class ClinicPurchasing
{
    /** How many orders the list shows, newest first. */
    private const RECENT = 100;

    public function __construct(
        protected ClinicInventory $inventory,
        protected SecurityAudit $audit,
        protected OwnerSignOff $signOff,
    ) {}

    /** Whether this person's order waits for the owner's yes (a clinic setting, off unless turned on). */
    public function needsOwner(Clinic $clinic, User $user): bool
    {
        return (bool) ($clinic->billing_config['purchase_approval'] ?? false) && ! $this->signOff->isOwner($clinic, $user);
    }

    /**
     * The owner's yes to an order a staff member wrote.
     *
     * @throws DomainException
     */
    public function approve(Clinic $clinic, User $user, InventoryPurchaseOrder $order): void
    {
        if (! $this->signOff->isOwner($clinic, $user)) {
            throw new DomainException('Only the clinic owner can say yes to an order.');
        }
        if ($order->status !== PurchaseOrderStatus::Requested) {
            throw new DomainException('This order is not waiting for approval.');
        }

        $order->update(['status' => PurchaseOrderStatus::Ordered]);
        $this->audit->record('inventory.order_approved', $order, ['clinic_id' => $clinic->id, 'order' => $order->po_number], ['actor_user_id' => $user->id, 'clinic_id' => $clinic->id]);
    }

    /**
     * Write down money paid to a supplier; never more than is still owed.
     *
     * @throws DomainException
     */
    public function pay(Clinic $clinic, User $user, InventoryVendor $vendor, float $amount, string $paidOn, string $method, ?string $note = null): void
    {
        if (! $this->signOff->isOwner($clinic, $user)) {
            throw new DomainException('Only the clinic owner records payments to suppliers.');
        }

        DB::transaction(function () use ($clinic, $user, $vendor, $amount, $paidOn, $method, $note) {
            InventoryVendor::query()->whereKey($vendor->id)->lockForUpdate()->firstOrFail();
            $due = collect($this->suppliers($clinic))->firstWhere('id', $vendor->id)['due'] ?? 0;
            if ((int) round($amount * 100) > (int) round($due * 100)) {
                throw new DomainException('You owe this supplier only ₹'.number_format($due, 2).'.');
            }

            $payment = InventoryVendorPayment::create([
                'clinic_id' => $clinic->id, 'vendor_id' => $vendor->id, 'amount' => $amount, 'paid_on' => $paidOn,
                'payment_method' => $method, 'note' => $note ?: null, 'recorded_by' => $user->id,
            ]);
            $this->audit->record('inventory.supplier_paid', $payment, ['clinic_id' => $clinic->id, 'supplier' => $vendor->name, 'amount' => $amount], ['actor_user_id' => $user->id, 'clinic_id' => $clinic->id]);
        });
    }

    /**
     * Every supplier of the clinic with what has been bought from them.
     *
     * @return list<array<string, mixed>>
     */
    public function suppliers(Clinic $clinic): array
    {
        $bought = InventoryTransaction::query()->where('clinic_id', $clinic->id)->whereNotNull('vendor_id')
            ->where('transaction_type', InventoryTransactionType::Purchase)
            ->groupBy('vendor_id')
            ->selectRaw('vendor_id, sum(quantity * coalesce(unit_cost, 0)) as total, max(created_at) as last_at')
            ->get()->keyBy('vendor_id');
        $paid = InventoryVendorPayment::query()->where('clinic_id', $clinic->id)->groupBy('vendor_id')
            ->selectRaw('vendor_id, sum(amount) as total')->pluck('total', 'vendor_id');

        return InventoryVendor::query()->where('clinic_id', $clinic->id)->orderByDesc('is_active')->orderBy('name')->get()
            ->map(fn (InventoryVendor $vendor) => [
                'id' => $vendor->id,
                'name' => $vendor->name,
                'contact_name' => $vendor->contact_name,
                'phone' => $vendor->phone,
                'email' => $vendor->email,
                'address' => $vendor->address,
                'gst_number' => $vendor->gst_number,
                'notes' => $vendor->notes,
                'is_active' => $vendor->is_active,
                'bought' => round((float) ($bought->get($vendor->id)?->total ?? 0), 2),
                'paid' => round((float) ($paid[$vendor->id] ?? 0), 2),
                'due' => max(0, round((float) ($bought->get($vendor->id)?->total ?? 0) - (float) ($paid[$vendor->id] ?? 0), 2)),
                'last_delivery' => ($last = $bought->get($vendor->id)?->last_at) ? CarbonImmutable::parse($last)->toIso8601String() : null,
            ])->values()->all();
    }

    /**
     * Add a supplier, or change one.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DomainException
     */
    public function saveSupplier(Clinic $clinic, User $user, array $data, ?InventoryVendor $vendor = null): InventoryVendor
    {
        $name = trim((string) $data['name']);
        $taken = InventoryVendor::query()->where('clinic_id', $clinic->id)->where('name', $name)
            ->when($vendor, fn ($query) => $query->whereKeyNot($vendor->id))->exists();
        if ($taken) {
            throw new DomainException('You already have a supplier with that name.');
        }

        $vendor ??= new InventoryVendor(['clinic_id' => $clinic->id, 'is_active' => true]);
        $vendor->fill([...$data, 'name' => $name])->save();
        $this->audit->record('inventory.supplier_saved', $vendor, ['clinic_id' => $clinic->id, 'supplier' => $vendor->name], ['actor_user_id' => $user->id, 'clinic_id' => $clinic->id]);

        return $vendor;
    }

    /**
     * The branch's orders, those still waiting for goods first.
     *
     * @return list<array<string, mixed>>
     */
    public function orders(Clinic $clinic, Branch $branch): array
    {
        return InventoryPurchaseOrder::query()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)
            ->with(['vendor', 'items.item'])->latest('id')->limit(self::RECENT)->get()
            ->map(fn (InventoryPurchaseOrder $order) => [
                'id' => $order->id,
                'number' => $order->po_number,
                'supplier' => $order->vendor?->name,
                'supplier_phone' => $order->vendor?->phone,
                'ordered_at' => $order->created_at?->toIso8601String(),
                'status' => $order->status->value,
                'open' => $this->isOpen($order),
                'total' => round((float) $order->items->sum(fn (InventoryPurchaseOrderItem $line) => (float) $line->quantity_ordered * (float) $line->unit_cost), 2),
                'notes' => $order->notes,
                'lines' => $order->items->map(fn (InventoryPurchaseOrderItem $line) => [
                    'id' => $line->id,
                    'item' => $line->item?->name ?? 'Item',
                    'unit' => $line->item?->unit ?? '',
                    'ordered' => (float) $line->quantity_ordered,
                    'received' => (float) $line->quantity_received,
                    'unit_cost' => (float) $line->unit_cost,
                ])->values()->all(),
            ])
            ->sortByDesc('open')->values()->all();
    }

    /**
     * @param  list<array{item_id: int, quantity: float|int|string, unit_cost?: float|int|string|null}>  $lines
     *
     * @throws DomainException
     */
    public function order(Clinic $clinic, Branch $branch, User $user, int $supplierId, array $lines, ?string $notes = null): InventoryPurchaseOrder
    {
        $supplier = InventoryVendor::query()->where('clinic_id', $clinic->id)->where('is_active', true)->find($supplierId)
            ?? throw new DomainException('Choose one of the clinic\'s suppliers.');
        $items = InventoryItem::query()->where('clinic_id', $clinic->id)->where('is_active', true)
            ->whereKey(array_column($lines, 'item_id'))->get()->keyBy('id');
        if ($items->count() !== count($lines)) {
            throw new DomainException('Choose each item once, from the stock list.');
        }

        $waits = $this->needsOwner($clinic, $user);

        $order = DB::transaction(function () use ($clinic, $branch, $user, $supplier, $lines, $notes, $waits) {
            $order = InventoryPurchaseOrder::create([
                'clinic_id' => $clinic->id,
                'branch_id' => $branch->id,
                'vendor_id' => $supplier->id,
                'po_number' => 'PENDING-'.bin2hex(random_bytes(6)),
                'status' => $waits ? PurchaseOrderStatus::Requested : PurchaseOrderStatus::Ordered,
                'notes' => $notes ?: null,
                'created_by' => ClinicEmployee::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('user_id', $user->id)->value('id'),
            ]);
            $order->update(['po_number' => "PO-{$clinic->id}-".str_pad((string) $order->id, 5, '0', STR_PAD_LEFT)]);

            foreach ($lines as $line) {
                $order->items()->create([
                    'inventory_item_id' => $line['item_id'],
                    'quantity_ordered' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'] ?? 0,
                ]);
            }

            return $order;
        });

        $this->audit->record('inventory.order_created', $order, ['clinic_id' => $clinic->id, 'order' => $order->po_number, 'supplier' => $supplier->name], ['actor_user_id' => $user->id, 'clinic_id' => $clinic->id]);
        if ($waits) {
            $this->signOff->ask($clinic, "purchase_approval:{$order->id}", "{$user->name} wants to order from {$supplier->name}", "Order {$order->po_number} is waiting for your yes.");
        }

        return $order;
    }

    /**
     * Take what arrived against an order into stock. Never more than is still
     * awaited on a line.
     *
     * @param  list<array{line_id: int, quantity: float|int|string, batch_number?: string|null, expiry_date?: string|null}>  $arrived
     *
     * @throws DomainException
     */
    public function receive(Clinic $clinic, Branch $branch, User $user, InventoryPurchaseOrder $order, array $arrived, ?string $invoice = null): void
    {
        DB::transaction(function () use ($clinic, $branch, $user, $order, $arrived, $invoice) {
            $order = InventoryPurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (! $this->isOpen($order)) {
                throw new DomainException('This order is already closed.');
            }
            if ($order->status === PurchaseOrderStatus::Requested) {
                throw new DomainException('The owner has not said yes to this order yet.');
            }

            $lines = $order->items()->with('item')->get()->keyBy('id');
            $taken = 0;
            foreach ($arrived as $row) {
                $quantity = round((float) $row['quantity'], 2);
                if ($quantity <= 0) {
                    continue;
                }
                $line = $lines->get($row['line_id']) ?? throw new DomainException('That item is not on this order.');
                $awaited = round((float) $line->quantity_ordered - (float) $line->quantity_received, 2);
                if ($quantity > $awaited) {
                    throw new DomainException("Only {$awaited} of {$line->item->name} is still to come.");
                }

                $this->inventory->receive($clinic, $branch, $user, $line->item, $quantity, [
                    'batch_number' => $row['batch_number'] ?? null,
                    'expiry_date' => $row['expiry_date'] ?? null,
                    'unit_cost' => (float) $line->unit_cost > 0 ? (float) $line->unit_cost : null,
                    'vendor_id' => $order->vendor_id,
                    'invoice_reference' => $invoice,
                    'notes' => "Order {$order->po_number}",
                ]);
                $line->update(['quantity_received' => (float) $line->quantity_received + $quantity]);
                $taken++;
            }

            if ($taken === 0) {
                throw new DomainException('Enter how many arrived.');
            }

            $complete = $lines->every(fn (InventoryPurchaseOrderItem $line) => (float) $line->quantity_received >= (float) $line->quantity_ordered);
            $order->update(['status' => $complete ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived]);
        });
    }

    /**
     * Close an order that is no longer coming. What already arrived stays in
     * stock.
     *
     * @throws DomainException
     */
    public function cancel(Clinic $clinic, User $user, InventoryPurchaseOrder $order): void
    {
        if (! $this->isOpen($order)) {
            throw new DomainException('This order is already closed.');
        }

        $order->update(['status' => PurchaseOrderStatus::Cancelled]);
        $this->audit->record('inventory.order_cancelled', $order, ['clinic_id' => $clinic->id, 'order' => $order->po_number], ['actor_user_id' => $user->id, 'clinic_id' => $clinic->id]);
    }

    private function isOpen(InventoryPurchaseOrder $order): bool
    {
        return ! in_array($order->status, [PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled], true);
    }
}
