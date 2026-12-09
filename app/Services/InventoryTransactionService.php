<?php

namespace App\Services;

use App\Events\BatchExpired;
use App\Events\LowStockDetected;
use App\Events\StockAdjusted;
use App\Events\StockConsumed;
use App\Events\StockReceived;
use App\InventoryTransactionType;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InventoryTransactionService
{
    /**
     * Record an inventory transaction and update stock balances.
     *
     * The batch row is locked while its balance changes, so two requests
     * cannot both spend the same stock, and a movement that would take a
     * batch below zero is refused rather than quietly floored at zero. The
     * batch must belong to this branch and item.
     *
     * @param  array{created_by_user_id?: int|null, vendor_id?: int|null, unit_cost?: float|string|null, invoice_reference?: string|null, reason?: string|null}  $extra
     *
     * @throws DomainException
     */
    public function recordTransaction(
        Branch $branch,
        InventoryItem $item,
        ?InventoryBatch $batch,
        InventoryTransactionType $type,
        float $quantity,
        ?string $notes = null,
        $reference = null,
        ?ClinicEmployee $creator = null,
        array $extra = []
    ): InventoryTransaction {
        return DB::transaction(function () use ($branch, $item, $batch, $type, $quantity, $notes, $reference, $creator, $extra) {
            if ($batch) {
                $batch = InventoryBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
                if ((int) $batch->branch_id !== (int) $branch->id || (int) $batch->inventory_item_id !== (int) $item->id) {
                    throw new DomainException('That batch does not belong to this branch and item.');
                }
            }

            $signedQuantity = $quantity;

            if ($type !== InventoryTransactionType::Adjustment) {
                $subtractionTypes = [
                    InventoryTransactionType::Consumption,
                    InventoryTransactionType::Damage,
                    InventoryTransactionType::Expiry,
                ];

                if (in_array($type, $subtractionTypes) || ($type === InventoryTransactionType::Transfer && $quantity < 0)) {
                    $signedQuantity = -abs($quantity);
                } else {
                    $signedQuantity = abs($quantity);
                }
            }

            if ($batch && (float) $batch->current_quantity + $signedQuantity < -0.004) {
                throw new DomainException('There is not enough stock in that batch: '.rtrim(rtrim(number_format((float) $batch->current_quantity, 2, '.', ''), '0'), '.').' left.');
            }

            $tx = InventoryTransaction::create([
                ...Arr::only($extra, ['created_by_user_id', 'vendor_id', 'unit_cost', 'invoice_reference', 'reason']),
                'clinic_id' => $branch->clinic_id,
                'branch_id' => $branch->id,
                'inventory_item_id' => $item->id,
                'inventory_batch_id' => $batch?->id,
                'transaction_type' => $type,
                'quantity' => $signedQuantity,
                'notes' => $notes,
                'reference_id' => $reference?->id,
                'reference_type' => $reference ? get_class($reference) : null,
                'created_by' => $creator?->id,
            ]);

            if ($batch) {
                $batch->current_quantity = round((float) $batch->current_quantity + $signedQuantity, 2);

                if ($type === InventoryTransactionType::Damage) {
                    $batch->damaged_quantity += abs($quantity);
                } elseif ($type === InventoryTransactionType::Expiry) {
                    $batch->expired_quantity += abs($quantity);
                }

                $batch->save();

                if ($batch->expiry_date && Carbon::parse($batch->expiry_date)->isPast()) {
                    event(new BatchExpired($batch));
                }
            }

            if ($type === InventoryTransactionType::Purchase || $type === InventoryTransactionType::OpeningStock) {
                event(new StockReceived($tx));
            } elseif ($type === InventoryTransactionType::Consumption) {
                event(new StockConsumed($tx));
            } else {
                event(new StockAdjusted($tx));
            }

            $totalStock = InventoryBatch::where('branch_id', $branch->id)
                ->where('inventory_item_id', $item->id)
                ->sum('current_quantity');

            if ($totalStock < $item->minimum_stock) {
                event(new LowStockDetected($item, $branch, $totalStock));
            }

            return $tx;
        });
    }
}
