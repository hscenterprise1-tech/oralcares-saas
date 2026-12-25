<?php

namespace App\Services\Inventory;

use App\InventoryTransactionType;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\InventoryVendor;
use App\Models\User;
use App\Services\InventoryTransactionService;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The clinic's stock, for one branch at a time: items are the clinic's own
 * catalogue, stock sits in batches per branch, and every change is one
 * `InventoryTransaction` row (who, when, how much, why), written by
 * `InventoryTransactionService` — the only thing that changes a batch.
 *
 * - Receiving adds a batch (or tops one up) and records the supplier, cost
 *   and invoice. Expired stock cannot be received.
 * - Using stock takes the batch that expires first and never a batch that
 *   has expired; it refuses to take more than the branch holds.
 * - A correction is a count (the batch now holds N), damaged stock or expired
 *   stock written off; each needs a reason.
 *
 * Nothing here trusts an id from the request: every item, batch and vendor is
 * looked up inside this clinic (and batches inside this branch).
 */
class ClinicInventory
{
    /** Days ahead a batch counts as "expiring soon". */
    public const EXPIRING_SOON_DAYS = 60;

    /** The reasons a stock count can be corrected for. */
    public const ADJUSTMENT_REASONS = ['count' => 'Recount', 'damaged' => 'Damaged', 'expired' => 'Expired', 'lost' => 'Lost or missing', 'other' => 'Other'];

    public function __construct(
        protected InventoryTransactionService $transactions,
        protected SecurityAudit $audit,
    ) {}

    /**
     * The branch's items with what is on hand, in the units the clinic uses.
     *
     * @param  array{q?: string|null, status?: string|null, category?: string|null}  $filters
     * @return list<array<string, mixed>>
     */
    public function items(Clinic $clinic, Branch $branch, array $filters = []): array
    {
        $today = ClinicClock::today();
        $soon = $today->addDays(self::EXPIRING_SOON_DAYS);

        $items = InventoryItem::query()->where('clinic_id', $clinic->id)
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($inner) => $inner->where('name', 'like', '%'.$q.'%')->orWhere('sku', 'like', '%'.$q.'%')->orWhere('brand', 'like', '%'.$q.'%')))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->orderBy('name')->get();

        $batches = InventoryBatch::query()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)
            ->whereIn('inventory_item_id', $items->modelKeys())->get()->groupBy('inventory_item_id');

        $rows = $items->map(function (InventoryItem $item) use ($batches, $today, $soon) {
            $held = $batches->get($item->id, collect());
            $usable = $held->filter(fn (InventoryBatch $b) => ! $b->expiry_date || $b->expiry_date->greaterThanOrEqualTo($today));
            $onHand = round((float) $usable->sum('current_quantity'), 2);
            $expired = round((float) $held->filter(fn (InventoryBatch $b) => $b->expiry_date && $b->expiry_date->lessThan($today))->sum('current_quantity'), 2);
            $expiringSoon = (float) $usable->filter(fn (InventoryBatch $b) => $b->expiry_date && $b->expiry_date->lessThanOrEqualTo($soon) && (float) $b->current_quantity > 0)->sum('current_quantity');
            $nextExpiry = $usable->filter(fn (InventoryBatch $b) => $b->expiry_date && (float) $b->current_quantity > 0)->min('expiry_date');
            $minimum = (float) $item->minimum_stock;

            $status = match (true) {
                ! $item->is_active => 'inactive',
                $onHand <= 0 && ($minimum > 0 || $held->isNotEmpty()) => 'out',
                $minimum > 0 && $onHand <= $minimum => 'low',
                default => 'ok',
            };

            return [
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
                'category' => $item->category,
                'unit' => $item->unit,
                'brand' => $item->brand,
                'minimum_stock' => $minimum,
                'is_active' => (bool) $item->is_active,
                'on_hand' => $onHand,
                'expired_quantity' => $expired,
                'expiring_soon' => round($expiringSoon, 2),
                'next_expiry' => $nextExpiry?->toDateString(),
                'status' => $status,
                'value' => round((float) $usable->sum(fn (InventoryBatch $b) => (float) $b->current_quantity * (float) $b->purchase_cost), 2),
            ];
        });

        $status = $filters['status'] ?? null;
        if ($status === 'attention') {
            $rows = $rows->filter(fn (array $row) => in_array($row['status'], ['out', 'low'], true) || $row['expired_quantity'] > 0 || $row['expiring_soon'] > 0);
        } elseif ($status) {
            $rows = $rows->where('status', $status);
        }

        return $rows->values()->all();
    }

    /**
     * Batches holding stock at this branch, expiring first, for the screens that pick one.
     *
     * @return list<array<string, mixed>>
     */
    public function batches(Clinic $clinic, Branch $branch): array
    {
        $today = ClinicClock::today();

        return InventoryBatch::query()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('current_quantity', '>', 0)
            ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->get()
            ->map(fn (InventoryBatch $b) => [
                'id' => $b->id,
                'item_id' => $b->inventory_item_id,
                'batch_number' => $b->batch_number,
                'expiry_date' => $b->expiry_date?->toDateString(),
                'quantity' => (float) $b->current_quantity,
                'expired' => (bool) ($b->expiry_date && $b->expiry_date->lessThan($today)),
            ])->all();
    }

    /**
     * The figures the report tab shows: stock worth, what needs attention and what was used lately.
     *
     * @param  list<array<string, mixed>>  $items  from `items()`
     * @return array<string, mixed>
     */
    public function report(Clinic $clinic, Branch $branch, array $items): array
    {
        $since = ClinicClock::today()->subDays(30)->startOfDay();
        $used = InventoryTransaction::query()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)
            ->where('transaction_type', InventoryTransactionType::Consumption->value)->where('created_at', '>=', $since)
            ->select('inventory_item_id', DB::raw('sum(-quantity) as used'))->groupBy('inventory_item_id')->pluck('used', 'inventory_item_id');
        $names = collect($items)->keyBy('id');

        return [
            'items' => count($items),
            'stock_value' => round((float) collect($items)->sum('value'), 2),
            'out' => collect($items)->where('status', 'out')->count(),
            'low' => collect($items)->where('status', 'low')->count(),
            'expiring_soon' => collect($items)->filter(fn (array $row) => $row['expiring_soon'] > 0)->count(),
            'expired' => collect($items)->filter(fn (array $row) => $row['expired_quantity'] > 0)->count(),
            'used_30_days' => $used->map(fn ($quantity, $id) => ['item' => $names[$id]['name'] ?? 'Removed item', 'unit' => $names[$id]['unit'] ?? '', 'quantity' => round((float) $quantity, 2)])
                ->sortByDesc('quantity')->take(10)->values()->all(),
        ];
    }

    /**
     * @param  array{q?: string|null, type?: string|null, item_id?: int|null}  $filters
     */
    public function history(Clinic $clinic, Branch $branch, array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return InventoryTransaction::query()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)
            ->with(['item:id,name,unit', 'batch:id,batch_number,expiry_date', 'user:id,name', 'vendor:id,name'])
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('transaction_type', $type))
            ->when($filters['item_id'] ?? null, fn ($query, $id) => $query->where('inventory_item_id', $id))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->whereHas('item', fn ($inner) => $inner->where('name', 'like', '%'.$q.'%')))
            ->latest('id')->paginate($perPage)->withQueryString();
    }

    /**
     * Add an item to the clinic's catalogue. An empty code is made from the item's number.
     *
     * @param  array{name: string, category: string, unit: string, sku?: string|null, brand?: string|null, minimum_stock?: float|int|string|null}  $data
     *
     * @throws DomainException when the code is already used in this clinic
     */
    public function createItem(Clinic $clinic, User $user, array $data): InventoryItem
    {
        $sku = trim((string) ($data['sku'] ?? ''));
        if ($sku !== '' && InventoryItem::query()->where('clinic_id', $clinic->id)->where('sku', $sku)->exists()) {
            throw new DomainException('Another item already uses that code.');
        }

        try {
            $item = DB::transaction(function () use ($clinic, $data, $sku) {
                $item = InventoryItem::create([
                    'clinic_id' => $clinic->id,
                    'sku' => $sku !== '' ? $sku : 'PENDING-'.bin2hex(random_bytes(6)),
                    'name' => trim($data['name']),
                    'category' => $data['category'],
                    'unit' => trim($data['unit']),
                    'brand' => ($data['brand'] ?? null) ?: null,
                    'minimum_stock' => (float) ($data['minimum_stock'] ?? 0),
                    'is_active' => true,
                ]);
                if ($sku === '') {
                    $item->update(['sku' => 'ITM-'.str_pad((string) $item->id, 5, '0', STR_PAD_LEFT)]);
                }

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('Another item already uses that code.');
        }

        $this->audit->record('inventory.item_created', $item, ['clinic_id' => $clinic->id, 'item' => $item->name], ['actor_user_id' => $user->id, 'clinic_id' => $clinic->id]);

        return $item;
    }

    /**
     * Change an item's details; `is_active` false retires it from the lists without losing its history.
     *
     * @param  array{name?: string, category?: string, unit?: string, brand?: string|null, minimum_stock?: float|int|string|null, is_active?: bool}  $data
     */
    public function updateItem(Clinic $clinic, User $user, InventoryItem $item, array $data): InventoryItem
    {
        $this->owns($clinic, $item);
        $item->fill(array_filter($data, fn ($value, $key) => in_array($key, ['name', 'category', 'unit', 'brand', 'minimum_stock', 'is_active'], true), ARRAY_FILTER_USE_BOTH))->save();
        $this->audit->record('inventory.item_updated', $item, ['clinic_id' => $clinic->id, 'item' => $item->name, 'changed' => array_keys($item->getChanges())], ['actor_user_id' => $user->id, 'clinic_id' => $clinic->id]);

        return $item;
    }

    /**
     * Add a supplier by name, or return the clinic's existing one of that name.
     */
    public function vendor(Clinic $clinic, string $name): InventoryVendor
    {
        $name = trim($name);

        $vendor = InventoryVendor::query()->firstOrCreate(['clinic_id' => $clinic->id, 'name' => $name], ['is_active' => true]);
        if ($vendor->wasRecentlyCreated) {
            $this->audit->record('inventory.supplier_saved', $vendor, ['clinic_id' => $clinic->id, 'supplier' => $vendor->name], ['clinic_id' => $clinic->id]);
        }

        return $vendor;
    }

    /**
     * Take delivery of stock into a batch at this branch.
     *
     * @param  array{batch_number?: string|null, expiry_date?: string|null, unit_cost?: float|string|null, vendor_id?: int|null, vendor_name?: string|null, invoice_reference?: string|null, notes?: string|null, opening?: bool}  $details
     *
     * @throws DomainException
     */
    public function receive(Clinic $clinic, Branch $branch, User $user, InventoryItem $item, float $quantity, array $details = []): InventoryTransaction
    {
        $this->owns($clinic, $item);
        $this->ownsBranch($clinic, $branch);
        if (! $item->is_active) {
            throw new DomainException('That item is no longer in use. Switch it back on first.');
        }
        if ($quantity <= 0) {
            throw new DomainException('Enter how many arrived.');
        }

        $expiry = $details['expiry_date'] ?? null;
        if ($expiry && ClinicClock::today()->greaterThan(CarbonImmutable::parse($expiry, ClinicClock::timezone())->startOfDay())) {
            throw new DomainException('That stock has already expired, so it cannot be received.');
        }

        $vendor = null;
        if (! empty($details['vendor_id'])) {
            $vendor = InventoryVendor::query()->where('clinic_id', $clinic->id)->whereKey($details['vendor_id'])->first() ?? throw new DomainException('Choose one of the clinic\'s suppliers.');
        } elseif (! empty($details['vendor_name']) && trim($details['vendor_name']) !== '') {
            $vendor = $this->vendor($clinic, $details['vendor_name']);
        }

        $number = trim((string) ($details['batch_number'] ?? '')) ?: 'GEN-'.ClinicClock::today()->format('Ymd');

        return DB::transaction(function () use ($clinic, $branch, $user, $item, $quantity, $details, $expiry, $vendor, $number) {
            $batch = $this->batchFor($clinic, $branch, $item, $number);
            if ($expiry) {
                // A batch has one expiry date; a delivery of the same batch number with another date is a different batch.
                if ($batch->expiry_date && $batch->expiry_date->toDateString() !== $expiry && (float) $batch->current_quantity > 0) {
                    throw new DomainException('Batch '.$number.' is already held with another expiry date. Use a different batch number.');
                }
                $batch->expiry_date = $expiry;
            }
            if (($details['unit_cost'] ?? null) !== null && $details['unit_cost'] !== '') {
                $batch->purchase_cost = round((float) $details['unit_cost'], 2);
            }
            if ($batch->isDirty()) {
                $batch->save();
            }

            return $this->transactions->recordTransaction(
                $branch, $item, $batch,
                ! empty($details['opening']) ? InventoryTransactionType::OpeningStock : InventoryTransactionType::Purchase,
                $quantity, $details['notes'] ?? null, null, null,
                ['created_by_user_id' => $user->id, 'vendor_id' => $vendor?->id, 'unit_cost' => $details['unit_cost'] ?? null, 'invoice_reference' => $details['invoice_reference'] ?? null],
            );
        });
    }

    /**
     * Record stock used up. Takes from the batch that expires first, never from an expired one, and
     * refuses a quantity the branch does not hold.
     *
     * @return list<InventoryTransaction> one per batch drawn from
     *
     * @throws DomainException
     */
    public function consume(Clinic $clinic, Branch $branch, User $user, InventoryItem $item, float $quantity, ?string $notes = null): array
    {
        $this->owns($clinic, $item);
        $this->ownsBranch($clinic, $branch);
        if ($quantity <= 0) {
            throw new DomainException('Enter how many were used.');
        }

        return DB::transaction(function () use ($clinic, $branch, $user, $item, $quantity, $notes) {
            $today = ClinicClock::today()->toDateString();
            $batches = InventoryBatch::query()->where('clinic_id', $clinic->id)->where('branch_id', $branch->id)->where('inventory_item_id', $item->id)
                ->where('current_quantity', '>', 0)->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today))
                ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->lockForUpdate()->get();

            $available = round((float) $batches->sum('current_quantity'), 2);
            if ($available + 0.004 < $quantity) {
                throw new DomainException('Only '.$this->plain($available).' '.$item->unit.' in date is held here; '.$this->plain($quantity).' cannot be used.');
            }

            $left = $quantity;
            $written = [];
            foreach ($batches as $batch) {
                if ($left <= 0.004) {
                    break;
                }
                $take = round(min((float) $batch->current_quantity, $left), 2);
                $written[] = $this->transactions->recordTransaction($branch, $item, $batch, InventoryTransactionType::Consumption, $take, $notes, null, null, ['created_by_user_id' => $user->id, 'reason' => 'used']);
                $left = round($left - $take, 2);
            }

            return $written;
        });
    }

    /**
     * Move stock to another branch of the clinic, at once. Takes the batch that expires first, never an
     * expired one, and the stock keeps its batch number, expiry date and cost where it arrives.
     *
     * @throws DomainException
     */
    public function transfer(Clinic $clinic, Branch $from, Branch $to, User $user, InventoryItem $item, float $quantity, ?string $notes = null): void
    {
        $this->owns($clinic, $item);
        $this->ownsBranch($clinic, $from);
        $this->ownsBranch($clinic, $to);
        if ($from->id === $to->id) {
            throw new DomainException('Choose a different branch.');
        }
        if ($quantity <= 0) {
            throw new DomainException('Enter how many to send.');
        }

        DB::transaction(function () use ($clinic, $from, $to, $user, $item, $quantity, $notes) {
            $today = ClinicClock::today()->toDateString();
            $batches = InventoryBatch::query()->where('clinic_id', $clinic->id)->where('branch_id', $from->id)->where('inventory_item_id', $item->id)
                ->where('current_quantity', '>', 0)->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today))
                ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->lockForUpdate()->get();

            $available = round((float) $batches->sum('current_quantity'), 2);
            if ($available + 0.004 < $quantity) {
                throw new DomainException('Only '.$this->plain($available).' '.$item->unit.' in date is held here; '.$this->plain($quantity).' cannot be sent.');
            }

            $left = $quantity;
            foreach ($batches as $batch) {
                if ($left <= 0.004) {
                    break;
                }
                $take = round(min((float) $batch->current_quantity, $left), 2);

                $arriving = $this->batchFor($clinic, $to, $item, $batch->batch_number);
                if ((float) $arriving->current_quantity > 0 && $arriving->expiry_date?->toDateString() !== $batch->expiry_date?->toDateString()) {
                    // The other branch holds this batch number with another date, so keep the two apart.
                    $arriving = $this->batchFor($clinic, $to, $item, $batch->batch_number.'-'.($batch->expiry_date?->format('Ymd') ?? 'ND'));
                }
                $arriving->fill(['expiry_date' => $batch->expiry_date, 'purchase_cost' => $batch->purchase_cost])->save();

                $extra = ['created_by_user_id' => $user->id, 'reason' => 'transfer'];
                $this->transactions->recordTransaction($from, $item, $batch, InventoryTransactionType::Transfer, -$take, trim("Sent to {$to->name}. {$notes}"), null, null, $extra);
                $this->transactions->recordTransaction($to, $item, $arriving, InventoryTransactionType::Transfer, $take, trim("Came from {$from->name}. {$notes}"), null, null, $extra);
                InventoryTransfer::create(['clinic_id' => $clinic->id, 'source_branch_id' => $from->id, 'destination_branch_id' => $to->id, 'inventory_item_id' => $item->id, 'inventory_batch_id' => $batch->id, 'quantity' => $take, 'status' => 'received']);

                $left = round($left - $take, 2);
            }
        });
    }

    /**
     * Correct a batch: it now holds `$counted` (a recount), or write off `$counted` as damaged, expired or lost.
     *
     * @throws DomainException
     */
    public function adjust(Clinic $clinic, Branch $branch, User $user, InventoryBatch $batch, string $reason, float $counted, ?string $notes = null): InventoryTransaction
    {
        $this->ownsBranch($clinic, $branch);
        if ((int) $batch->clinic_id !== $clinic->id || (int) $batch->branch_id !== $branch->id) {
            throw new DomainException('That batch is not held at this branch.');
        }
        if (! array_key_exists($reason, self::ADJUSTMENT_REASONS)) {
            throw new DomainException('Choose a reason.');
        }
        if ($counted < 0) {
            throw new DomainException('A quantity cannot be below zero.');
        }
        if ($reason === 'other' && trim((string) $notes) === '') {
            throw new DomainException('Say what happened in the note.');
        }

        return DB::transaction(function () use ($batch, $reason, $counted, $notes, $user, $branch) {
            $locked = InventoryBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $item = InventoryItem::query()->findOrFail($locked->inventory_item_id);

            if ($reason === 'count') {
                $delta = round($counted - (float) $locked->current_quantity, 2);
                if (abs($delta) < 0.005) {
                    throw new DomainException('That is already the count.');
                }

                return $this->transactions->recordTransaction($branch, $item, $locked, InventoryTransactionType::Adjustment, $delta, $notes, null, null, ['created_by_user_id' => $user->id, 'reason' => $reason]);
            }

            if ($counted <= 0) {
                throw new DomainException('Enter how many to write off.');
            }
            $type = match ($reason) {
                'damaged' => InventoryTransactionType::Damage,
                'expired' => InventoryTransactionType::Expiry,
                default => InventoryTransactionType::Adjustment,
            };
            $quantity = $type === InventoryTransactionType::Adjustment ? -abs($counted) : $counted;

            return $this->transactions->recordTransaction($branch, $item, $locked, $type, $quantity, $notes, null, null, ['created_by_user_id' => $user->id, 'reason' => $reason]);
        });
    }

    /** The batch for a delivery: the branch's existing batch of that number, or a new one. */
    private function batchFor(Clinic $clinic, Branch $branch, InventoryItem $item, string $number): InventoryBatch
    {
        $where = ['clinic_id' => $clinic->id, 'branch_id' => $branch->id, 'inventory_item_id' => $item->id, 'batch_number' => $number];

        try {
            return InventoryBatch::query()->where($where)->lockForUpdate()->first()
                ?? InventoryBatch::create($where + ['opening_quantity' => 0, 'current_quantity' => 0]);
        } catch (UniqueConstraintViolationException) {
            return InventoryBatch::query()->where($where)->lockForUpdate()->firstOrFail();
        }
    }

    private function owns(Clinic $clinic, InventoryItem $item): void
    {
        if ((int) $item->clinic_id !== (int) $clinic->id) {
            throw new DomainException('That item is not in this clinic.');
        }
    }

    private function ownsBranch(Clinic $clinic, Branch $branch): void
    {
        if ((int) $branch->clinic_id !== (int) $clinic->id) {
            throw new DomainException('That branch is not part of this clinic.');
        }
    }

    private function plain(float $number): string
    {
        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    /**
     * @return Collection<int, string>
     */
    public static function categories(): Collection
    {
        return collect(['dental_materials' => 'Dental materials', 'medicines' => 'Medicines', 'consumables' => 'Consumables', 'instruments' => 'Instruments', 'xray' => 'X-ray supplies', 'lab' => 'Lab supplies', 'other' => 'Other']);
    }
}
