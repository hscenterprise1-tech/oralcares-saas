<?php

namespace App\Support\Dashboards\Sources;

use App\Services\Inventory\ClinicInventory;
use App\Support\Dashboards\Block;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Stock: what is in stock at the branch being worked, what runs out and what moved. */
class StockSources extends Source
{
    private const OPEN_ORDERS = ['draft', 'requested', 'approved', 'ordered', 'partially_received'];

    /** @var list<array<string, mixed>>|null */
    private ?array $items = null;

    /** @return list<array<string, mixed>> */
    private function items(): array
    {
        $branch = $this->context->branch();

        return $this->items ??= $branch ? app(ClinicInventory::class)->items($this->clinic(), $branch) : [];
    }

    private function movedToday(string $sign): int
    {
        return DB::table('inventory_transactions')->where('clinic_id', $this->clinic()->id)->where('branch_id', $this->context->branch()?->id)
            ->where('created_at', '>=', $this->dayStart($this->today()))->where('quantity', $sign, 0)->count();
    }

    /** @return array<string, mixed>|null */
    public function stockStats(): ?array
    {
        if (! $this->context->branch()) {
            return null;
        }
        $items = collect($this->items());
        $stock = fn (array $query = []) => $this->link('clinic.inventory.index', $query);

        return Block::stats('Stock at a glance', 'package', 'teal', [
            Block::kpi('items', 'Inventory items', $items->count(), 'package', 'blue', $stock()),
            Block::kpi('low', 'Low stock', $items->where('status', 'low')->count(), 'alert', 'amber', $stock(['status' => 'low'])),
            Block::kpi('out', 'Out of stock', $items->where('status', 'out')->count(), 'alert', 'rose', $stock(['status' => 'out'])),
            Block::kpi('stock_in', "Today's stock in", $this->movedToday('>'), 'arrow-down', 'green', $stock(['tab' => 'history']), 'Entries'),
            Block::kpi('stock_out', "Today's stock out", $this->movedToday('<'), 'arrow-up', 'violet', $stock(['tab' => 'history']), 'Entries'),
            Block::kpi('orders', 'Pending purchase orders', DB::table('inventory_purchase_orders')->where('clinic_id', $this->clinic()->id)->where('branch_id', $this->context->branch()->id)->whereIn('status', self::OPEN_ORDERS)->count(), 'clipboard', 'teal', $stock(['tab' => 'orders'])),
        ], $stock());
    }

    /** @return array<string, mixed> */
    public function stockShort(): array
    {
        $rows = collect($this->items())->whereIn('status', ['out', 'low'])->sortBy(fn (array $row) => $row['status'] === 'out' ? 0 : 1);

        return Block::list('short', 'Low and out of stock', 'alert', 'rose', $rows->take(10)->map(fn (array $row) => [
            'id' => $row['id'],
            'primary' => $row['name'],
            'secondary' => "{$row['on_hand']} {$row['unit']} left · minimum {$row['minimum_stock']}",
            'badge' => $row['status'] === 'out' ? 'Out' : 'Low',
            'tone' => $row['status'] === 'out' ? 'rose' : 'amber',
            'href' => $this->link('clinic.inventory.index'),
        ])->values()->all(), 'Everything is above its minimum.', $this->link('clinic.inventory.index'), $rows->count());
    }

    /** @return array<string, mixed> */
    public function stockExpiring(): array
    {
        $rows = collect($this->items())->filter(fn (array $row) => $row['expiring_soon'] > 0 || $row['expired_quantity'] > 0)->sortBy('next_expiry');

        return Block::list('expiring', 'Expiring products', 'clock', 'amber', $rows->take(10)->map(fn (array $row) => [
            'id' => $row['id'],
            'primary' => $row['name'],
            'secondary' => $row['expired_quantity'] > 0 ? "{$row['expired_quantity']} {$row['unit']} already expired" : "{$row['expiring_soon']} {$row['unit']} · by {$row['next_expiry']}",
            'badge' => $row['expired_quantity'] > 0 ? 'Expired' : 'Soon',
            'tone' => $row['expired_quantity'] > 0 ? 'rose' : 'amber',
            'href' => $this->link('clinic.inventory.index'),
        ])->values()->all(), 'Nothing is close to expiry.', $this->link('clinic.inventory.index'), $rows->count());
    }

    /** @return array<string, mixed> */
    public function stockOrders(): array
    {
        $rows = DB::table('inventory_purchase_orders')->leftJoin('inventory_vendors', 'inventory_vendors.id', '=', 'inventory_purchase_orders.vendor_id')
            ->where('inventory_purchase_orders.clinic_id', $this->clinic()->id)->where('inventory_purchase_orders.branch_id', $this->context->branch()?->id)
            ->whereIn('inventory_purchase_orders.status', self::OPEN_ORDERS)->orderByDesc('inventory_purchase_orders.id')->limit(8)
            ->get(['inventory_purchase_orders.id', 'po_number', 'status', 'inventory_vendors.name as vendor']);

        return Block::list('orders', 'Pending purchase orders', 'clipboard', 'teal', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $row->vendor ?? 'Supplier',
            'secondary' => $row->po_number,
            'badge' => Str::headline($row->status),
            'tone' => 'amber',
            'href' => $this->link('clinic.inventory.index', ['tab' => 'orders']),
        ])->all(), 'No purchase order is open.', $this->link('clinic.inventory.index', ['tab' => 'orders']));
    }

    /** @return array<string, mixed> */
    public function suppliers(): array
    {
        $query = DB::table('inventory_vendors')->where('clinic_id', $this->clinic()->id)->where('is_active', true);
        $total = (clone $query)->count();

        return Block::list('suppliers', 'Suppliers', 'building', 'blue', $query->orderBy('name')->limit(8)->get(['id', 'name', 'contact_name', 'phone'])->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $row->name,
            'secondary' => implode(' · ', array_filter([$row->contact_name, $row->phone])),
            'href' => $this->link('clinic.inventory.index', ['tab' => 'suppliers']),
        ])->all(), 'No suppliers added yet.', $this->link('clinic.inventory.index', ['tab' => 'suppliers']), $total);
    }

    /** @return array<string, mixed> */
    public function stockMovements(): array
    {
        $rows = DB::table('inventory_transactions')->leftJoin('inventory_items', 'inventory_items.id', '=', 'inventory_transactions.inventory_item_id')
            ->where('inventory_transactions.clinic_id', $this->clinic()->id)->where('inventory_transactions.branch_id', $this->context->branch()?->id)
            ->orderByDesc('inventory_transactions.id')->limit(10)
            ->get(['inventory_transactions.id', 'inventory_transactions.transaction_type', 'inventory_transactions.quantity', 'inventory_items.name', 'inventory_items.unit']);

        return Block::list('movements', 'Recent stock movements', 'repeat', 'violet', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $row->name ?? 'Item',
            'secondary' => Str::headline($row->transaction_type),
            'badge' => ((float) $row->quantity > 0 ? '+' : '').rtrim(rtrim(number_format((float) $row->quantity, 2, '.', ''), '0'), '.').' '.$row->unit,
            'tone' => (float) $row->quantity > 0 ? 'green' : 'violet',
            'href' => $this->link('clinic.inventory.index', ['tab' => 'history']),
        ])->all(), 'No stock has moved yet.', $this->link('clinic.inventory.index', ['tab' => 'history']));
    }
}
