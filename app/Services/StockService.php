<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockBatchReturn;
use App\Models\StockBatchTransaction;
use App\Models\Store;
use App\Models\StoreDamage;
use App\Models\StoreStock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Service: StockService
 *
 * Plan Reference: Phase 3 - Services
 * Purpose: Centralized stock management operations using batch-based inventory
 *
 * Key Features:
 * - FIFO dispensing from batches
 * - Batch creation and management
 * - Stock level calculations
 * - Store stock synchronization
 *
 * Related Models: StockBatch, StockBatchTransaction, StoreStock, Product, Store
 * Related Files:
 * - app/Http/Controllers/PharmacyWorkbenchController.php
 * - app/Http/Controllers/StoreWorkbenchController.php
 */
class StockService
{
    /**
     * Get available stock for a product in a store
     *
     * @param int $productId
     * @param int $storeId
     * @return int
     */
    public function getAvailableStock(int $productId, int $storeId): int
    {
        return StockBatch::where('product_id', $productId)
            ->where('store_id', $storeId)
            ->active()
            ->sum('current_qty');
    }

    /**
     * Get available batches for a product in a store (FIFO order)
     *
     * @param int $productId
     * @param int $storeId
     * @return Collection
     */
    public function getAvailableBatches(int $productId, int $storeId): Collection
    {
        return StockBatch::where('product_id', $productId)
            ->where('store_id', $storeId)
            ->active()
            ->hasStock()
            ->fifoOrder()
            ->get();
    }

    /**
     * Dispense stock using FIFO method
     *
     * @param int $productId
     * @param int $storeId
     * @param int $qty Quantity to dispense
     * @param string|null $referenceType Polymorphic reference type
     * @param int|null $referenceId Polymorphic reference ID
     * @param string|null $notes
     * @return array Array of [batch_id => qty_deducted]
     * @throws \Exception
     */
    public function dispenseStock(
        int $productId,
        int $storeId,
        int $qty,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null
    ): array {
        $availableStock = $this->getAvailableStock($productId, $storeId);

        if ($availableStock < $qty) {
            throw new \Exception("Insufficient stock. Available: {$availableStock}, Required: {$qty}");
        }

        $batches = $this->getAvailableBatches($productId, $storeId);
        $dispensed = [];
        $remainingQty = $qty;

        return DB::transaction(function () use ($batches, $remainingQty, $referenceType, $referenceId, $notes, &$dispensed) {
            foreach ($batches as $batch) {
                if ($remainingQty <= 0) {
                    break;
                }

                $deductQty = min($batch->current_qty, $remainingQty);

                $batch->deductStock(
                    $deductQty,
                    StockBatchTransaction::TYPE_OUT,
                    $referenceType,
                    $referenceId,
                    $notes
                );

                $dispensed[$batch->id] = $deductQty;
                $remainingQty -= $deductQty;
            }

            // Update store_stocks aggregate
            $this->syncStoreStock($batches->first()->product_id, $batches->first()->store_id);

            return $dispensed;
        });
    }

    /**
     * Dispense from a specific batch
     *
     * @param int $batchId
     * @param int $qty
     * @param string|null $referenceType
     * @param int|null $referenceId
     * @param string|null $notes
     * @return StockBatchTransaction
     */
    public function dispenseFromBatch(
        int $batchId,
        int $qty,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null
    ): StockBatchTransaction {
        $batch = StockBatch::findOrFail($batchId);

        if ($batch->current_qty < $qty) {
            throw new \Exception("Insufficient stock in batch. Available: {$batch->current_qty}, Required: {$qty}");
        }

        return DB::transaction(function () use ($batch, $qty, $referenceType, $referenceId, $notes) {
            $transaction = $batch->deductStock(
                $qty,
                StockBatchTransaction::TYPE_OUT,
                $referenceType,
                $referenceId,
                $notes
            );

            $this->syncStoreStock($batch->product_id, $batch->store_id);

            return $transaction;
        });
    }

    /**
     * Get available batches for a product in FEFO order (closest expiry first, nulls last)
     *
     * @param int $productId
     * @param int $storeId
     * @return Collection
     */
    public function getAvailableBatchesFefo(int $productId, int $storeId): Collection
    {
        return StockBatch::where('product_id', $productId)
            ->where('store_id', $storeId)
            ->active()
            ->hasStock()
            ->fefoOrder()
            ->get();
    }

    /**
     * Utilize stock from a store using a selected strategy (FIFO, FEFO, or specific batch)
     *
     * @param int $productId
     * @param int $storeId
     * @param int $qty
     * @param string $strategy 'fifo', 'fefo', or 'batch'
     * @param int|null $batchId Required if strategy is 'batch'
     * @param string|null $referenceType
     * @param int|null $referenceId
     * @param string|null $notes
     * @return array Array of [batch_id => qty_deducted]
     * @throws \Exception
     */
    public function utilizeStock(
        int $productId,
        int $storeId,
        int $qty,
        string $strategy = 'fifo',
        ?int $batchId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null
    ): array {
        $availableStock = $this->getAvailableStock($productId, $storeId);

        if ($availableStock < $qty) {
            throw new \Exception("Insufficient stock. Available: {$availableStock}, Required: {$qty}");
        }

        return DB::transaction(function () use ($productId, $storeId, $qty, $strategy, $batchId, $referenceType, $referenceId, $notes) {
            $deductions = [];

            if ($strategy === 'batch') {
                if (!$batchId) {
                    throw new \InvalidArgumentException("Batch ID is required for 'batch' strategy.");
                }
                $batch = StockBatch::findOrFail($batchId);
                if ($batch->current_qty < $qty) {
                    throw new \Exception("Insufficient stock in selected batch. Available: {$batch->current_qty}, Required: {$qty}");
                }
                $batch->deductStock(
                    $qty,
                    StockBatchTransaction::TYPE_OUT,
                    $referenceType,
                    $referenceId,
                    $notes
                );
                $deductions[$batch->id] = $qty;
            } else {
                $batches = $strategy === 'fefo'
                    ? $this->getAvailableBatchesFefo($productId, $storeId)
                    : $this->getAvailableBatches($productId, $storeId);

                $remainingQty = $qty;
                foreach ($batches as $batch) {
                    if ($remainingQty <= 0) {
                        break;
                    }

                    $deductQty = min($batch->current_qty, $remainingQty);
                    $batch->deductStock(
                        $deductQty,
                        StockBatchTransaction::TYPE_OUT,
                        $referenceType,
                        $referenceId,
                        $notes
                    );

                    $deductions[$batch->id] = $deductQty;
                    $remainingQty -= $deductQty;
                }
            }

            // Sync aggregate stock
            $this->syncStoreStock($productId, $storeId);

            return $deductions;
        });
    }

    /**
     * Create a new stock batch
     *
     * @param array $data Batch data
     * @return StockBatch
     */
    public function createBatch(array $data): StockBatch
    {
        return DB::transaction(function () use ($data) {
            // Generate batch_number if not provided
            $batchNumber = $data['batch_number'] ?? 'BATCH-' . now()->format('YmdHis') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
            $batchName = $data['batch_name'] ?? $batchNumber . '-' . now()->format('YmdHis');

            $isDonation = !empty($data['is_donation']);

            // Resolve cost price: use provided value with 0 as fallback (forced 0 for donations)
            $costPrice = $isDonation ? 0.0 : (isset($data['cost_price']) && is_numeric($data['cost_price'])
                ? (float) $data['cost_price']
                : 0.0);

            $batch = StockBatch::create([
                'product_id' => $data['product_id'],
                'store_id' => $data['store_id'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'batch_name' => $batchName,
                'batch_number' => $batchNumber,
                'initial_qty' => $data['qty'],
                'current_qty' => $data['qty'],
                'sold_qty' => 0,
                'cost_price' => $costPrice,
                'expiry_date' => $data['expiry_date'] ?? null,
                'received_date' => $data['received_date'] ?? now(),
                'source' => $data['source'] ?? StockBatch::SOURCE_MANUAL,
                'acquisition_type' => $data['acquisition_type'] ?? StockBatch::ACQUISITION_CREDIT,
                'payment_account_code' => $data['payment_account_code'] ?? null,
                'purchase_order_item_id' => $data['purchase_order_item_id'] ?? null,
                'source_requisition_id' => $data['source_requisition_id'] ?? null,
                'created_by' => $data['created_by'] ?? auth()->id(),
                'is_active' => true,
                'is_donation' => $isDonation,
            ]);

            // Record the initial stock transaction
            StockBatchTransaction::create([
                'stock_batch_id' => $batch->id,
                'type' => StockBatchTransaction::TYPE_IN,
                'qty' => $data['qty'],
                'balance_after' => $data['qty'],
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'notes' => $data['notes'] ?? 'Initial batch creation',
                'performed_by' => $data['created_by'] ?? auth()->id() ?? 1,
            ]);

            // Sync store_stocks
            $this->syncStoreStock($batch->product_id, $batch->store_id);

            return $batch;
        });
    }

    /**
     * Transfer stock between stores
     *
     * @param int $productId
     * @param int $fromStoreId
     * @param int $toStoreId
     * @param int $qty
     * @param int|null $sourceBatchId Specific batch to transfer from (optional, uses FIFO if null)
     * @param array $options Additional options (expiry_date, cost_price, requisition_id, notes)
     * @return StockBatch The new batch created in destination store
     */
    public function transferStock(
        int $productId,
        int $fromStoreId,
        int $toStoreId,
        int $qty,
        ?int $sourceBatchId = null,
        array $options = []
    ): StockBatch {
        return DB::transaction(function () use ($productId, $fromStoreId, $toStoreId, $qty, $sourceBatchId, $options) {
            $costPrice = 0;
            $expiryDate = $options['expiry_date'] ?? null;

            if ($sourceBatchId) {
                // Transfer from specific batch
                $sourceBatch = StockBatch::findOrFail($sourceBatchId);

                if ($sourceBatch->current_qty < $qty) {
                    throw new \Exception("Insufficient stock in source batch");
                }

                $sourceBatch->deductStock(
                    $qty,
                    StockBatchTransaction::TYPE_TRANSFER_OUT,
                    $options['reference_type'] ?? null,
                    $options['reference_id'] ?? null,
                    $options['notes'] ?? "Transferred to store ID: {$toStoreId}"
                );

                // Use source batch cost_price with 0 fallback
                $costPrice = (float) ($sourceBatch->cost_price ?? 0);
                $expiryDate = $expiryDate ?? $sourceBatch->expiry_date;
            } else {
                // FIFO transfer
                $batches = $this->getAvailableBatches($productId, $fromStoreId);
                $remainingQty = $qty;
                $totalCost = 0;
                $totalQtyProcessed = 0;

                foreach ($batches as $batch) {
                    if ($remainingQty <= 0) {
                        break;
                    }

                    $deductQty = min($batch->current_qty, $remainingQty);

                    $batch->deductStock(
                        $deductQty,
                        StockBatchTransaction::TYPE_TRANSFER_OUT,
                        $options['reference_type'] ?? null,
                        $options['reference_id'] ?? null,
                        $options['notes'] ?? "Transferred to store ID: {$toStoreId}"
                    );

                    // Accumulate total cost for weighted average (use batch cost with 0 fallback)
                    $batchCost = (float) ($batch->cost_price ?? 0);
                    $totalCost += ($batchCost * $deductQty);
                    $totalQtyProcessed += $deductQty;
                    $remainingQty -= $deductQty;

                    // Use earliest expiry date if not set
                    if (!$expiryDate && $batch->expiry_date) {
                        $expiryDate = $batch->expiry_date;
                    }
                }

                // Calculate weighted average cost price
                $costPrice = $totalQtyProcessed > 0 ? ($totalCost / $totalQtyProcessed) : 0;
            }

            // Create new batch in destination store
            $batchNumber = 'TRF-' . now()->format('YmdHis') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
            $newBatch = $this->createBatch([
                'product_id' => $productId,
                'store_id' => $toStoreId,
                'batch_number' => $options['batch_number'] ?? $batchNumber,
                'qty' => $qty,
                'cost_price' => $options['cost_price'] ?? $costPrice,
                'expiry_date' => $expiryDate,
                'source' => StockBatch::SOURCE_TRANSFER_IN,
                'source_requisition_id' => $options['requisition_id'] ?? null,
                'reference_type' => $options['reference_type'] ?? null,
                'reference_id' => $options['reference_id'] ?? null,
                'notes' => $options['notes'] ?? "Transferred from store ID: {$fromStoreId}",
            ]);

            // Sync both stores
            $this->syncStoreStock($productId, $fromStoreId);
            $this->syncStoreStock($productId, $toStoreId);

            return $newBatch;
        });
    }

    /**
     * Adjust stock (positive or negative)
     *
     * @param int $batchId
     * @param int $adjustmentQty (positive to add, negative to subtract)
     * @param string $reason
     * @return StockBatchTransaction
     */
    public function adjustStock(int $batchId, int $adjustmentQty, string $reason): StockBatchTransaction
    {
        $batch = StockBatch::findOrFail($batchId);

        if ($adjustmentQty < 0 && abs($adjustmentQty) > $batch->current_qty) {
            throw new \Exception("Cannot reduce stock below zero");
        }

        return DB::transaction(function () use ($batch, $adjustmentQty, $reason) {
            if ($adjustmentQty > 0) {
                $transaction = $batch->addStock(
                    $adjustmentQty,
                    StockBatchTransaction::TYPE_ADJUSTMENT,
                    null,
                    null,
                    "Positive adjustment: {$reason}"
                );
            } else {
                $transaction = $batch->deductStock(
                    abs($adjustmentQty),
                    StockBatchTransaction::TYPE_ADJUSTMENT,
                    null,
                    null,
                    "Negative adjustment: {$reason}"
                );
            }

            $this->syncStoreStock($batch->product_id, $batch->store_id);

            return $transaction;
        });
    }

    /**
     * Write off expired stock
     *
     * @param int $batchId
     * @param int|null $qty Quantity to write off (entire batch if null)
     * @param string|null $notes
     * @return StockBatchTransaction
     */
    public function writeOffExpired(int $batchId, ?int $qty = null, ?string $notes = null): StockBatchTransaction
    {
        $batch = StockBatch::findOrFail($batchId);
        $writeOffQty = $qty ?? $batch->current_qty;

        return DB::transaction(function () use ($batch, $writeOffQty, $notes) {
            $transaction = $batch->deductStock(
                $writeOffQty,
                StockBatchTransaction::TYPE_EXPIRED,
                null,
                null,
                $notes ?? "Expired stock write-off"
            );

            // Deactivate batch if fully written off
            if ($batch->current_qty <= 0) {
                $batch->is_active = false;
                $batch->save();
            }

            $this->syncStoreStock($batch->product_id, $batch->store_id);

            return $transaction;
        });
    }

    /**
     * Write off damaged stock
     *
     * @param int $batchId
     * @param int $qty
     * @param string $reason
     * @return StockBatchTransaction
     */
    public function writeOffDamaged(int $batchId, int $qty, string $reason): StockBatchTransaction
    {
        $batch = StockBatch::findOrFail($batchId);

        return DB::transaction(function () use ($batch, $qty, $reason) {
            $transaction = $batch->deductStock(
                $qty,
                StockBatchTransaction::TYPE_DAMAGED,
                null,
                null,
                "Damaged: {$reason}"
            );

            $this->syncStoreStock($batch->product_id, $batch->store_id);

            return $transaction;
        });
    }

    /**
     * Update editable metadata on a stock batch (supplier, batch number, name, expiry, cost price).
     * Note: Does NOT modify batch quantities; adjustments must use adjustStock().
     *
     * @param int $batchId
     * @param array $data
     * @return StockBatch
     */
    public function updateBatchMetadata(int $batchId, array $data): StockBatch
    {
        return DB::transaction(function () use ($batchId, $data) {
            $batch = StockBatch::findOrFail($batchId);

            $fillable = array_intersect_key($data, array_flip([
                'supplier_id',
                'batch_number',
                'batch_name',
                'expiry_date',
                'cost_price',
                'notes',
            ]));

            if (isset($fillable['cost_price']) && is_numeric($fillable['cost_price'])) {
                $fillable['cost_price'] = (float) $fillable['cost_price'];
            }

            // Strictly protect current_qty & initial_qty from direct edits!
            $batch->update($fillable);

            $this->syncStoreStock($batch->product_id, $batch->store_id);

            return $batch;
        });
    }

    /**
     * Void a stock batch recorded in error (non-existent stock).
     * Reverses physical stock and triggers GL intake reversal.
     *
     * @param int $batchId
     * @param string $reason
     * @param int $userId
     * @return StockBatch
     * @throws \Exception
     */
    public function voidBatch(int $batchId, string $reason, int $userId): StockBatch
    {
        return DB::transaction(function () use ($batchId, $reason, $userId) {
            $batch = StockBatch::findOrFail($batchId);

            if ($batch->isVoided()) {
                throw new \Exception("This batch has already been voided.");
            }

            if ($batch->sold_qty > 0) {
                throw new \Exception("Cannot void batch {$batch->batch_number}: {$batch->sold_qty} unit(s) have already been dispensed or consumed. Please use Batch Return or Stock Adjustment instead.");
            }

            if (\App\Models\StockBatchPayment::where('stock_batch_id', $batch->id)->exists()) {
                throw new \Exception("Cannot void batch {$batch->batch_number}: the supplier has already been paid for it. Return it to the supplier instead.");
            }

            $voidQty = $batch->current_qty;

            // Record void audit transaction
            StockBatchTransaction::create([
                'stock_batch_id' => $batch->id,
                'type' => StockBatchTransaction::TYPE_VOID,
                'qty' => $voidQty,
                'balance_after' => 0,
                'notes' => "Batch voided (recorded in error): {$reason}",
                'performed_by' => $userId,
            ]);

            $batch->current_qty = 0;
            $batch->is_active = false;
            $batch->voided_at = now();
            $batch->voided_by = $userId;
            $batch->void_reason = $reason;
            $batch->save();

            $this->syncStoreStock($batch->product_id, $batch->store_id);

            return $batch;
        });
    }

    /**
     * Void a stock adjustment recorded in error.
     * Restores batch quantity balance and triggers GL gain/loss reversal.
     *
     * @param int $transactionId
     * @param string $reason
     * @param int $userId
     * @return StockBatchTransaction
     * @throws \Exception
     */
    public function voidAdjustment(int $transactionId, string $reason, int $userId): StockBatchTransaction
    {
        return DB::transaction(function () use ($transactionId, $reason, $userId) {
            $tx = StockBatchTransaction::with('stockBatch')->findOrFail($transactionId);

            if ($tx->type !== StockBatchTransaction::TYPE_ADJUSTMENT) {
                throw new \Exception("Only adjustment transactions can be voided with this action.");
            }

            if ($tx->is_voided) {
                throw new \Exception("This adjustment has already been voided.");
            }

            $batch = $tx->stockBatch;
            if (!$batch) {
                throw new \Exception("Target stock batch not found.");
            }

            $isPositive = str_contains(strtolower($tx->notes ?? ''), 'positive');

            if ($isPositive) {
                // Original added stock: voiding removes that surplus
                if ($batch->current_qty < $tx->qty) {
                    throw new \Exception("Cannot void positive adjustment: Available batch balance ({$batch->current_qty}) is less than adjustment quantity ({$tx->qty}). Some units may have already been consumed.");
                }
                $batch->current_qty -= $tx->qty;
            } else {
                // Original deducted stock: voiding restores that stock
                $batch->current_qty += $tx->qty;
            }

            $batch->save();

            // Record reversing transaction
            StockBatchTransaction::create([
                'stock_batch_id' => $batch->id,
                'type' => StockBatchTransaction::TYPE_VOID_ADJUSTMENT,
                'qty' => $tx->qty,
                'balance_after' => $batch->current_qty,
                'reference_type' => StockBatchTransaction::class,
                'reference_id' => $tx->id,
                'notes' => "Reversal of adjustment #{$tx->id} ({$reason})",
                'performed_by' => $userId,
            ]);

            // Mark original transaction as voided (triggers StockAdjustmentAccountingObserver to reverse JE)
            $tx->is_voided = true;
            $tx->voided_at = now();
            $tx->voided_by = $userId;
            $tx->void_reason = $reason;
            $tx->save();

            $this->syncStoreStock($batch->product_id, $batch->store_id);

            return $tx;
        });
    }

    /**
     * Process a manual batch return to supplier.
     * Deducts stock and creates credit note/refund journal entry via observer.
     *
     * @param int $batchId
     * @param array $data
     * @param int $userId
     * @return StockBatchReturn
     * @throws \Exception
     */
    public function returnBatch(int $batchId, array $data, int $userId): StockBatchReturn
    {
        return DB::transaction(function () use ($batchId, $data, $userId) {
            $batch = StockBatch::findOrFail($batchId);
            $qty = (int) $data['qty_returned'];

            if ($qty <= 0) {
                throw new \Exception("Return quantity must be at least 1.");
            }

            if ($qty > $batch->current_qty) {
                throw new \Exception("Cannot return {$qty} units. Only {$batch->current_qty} units available in batch {$batch->batch_number}.");
            }

            $unitCost = (float) ($data['unit_cost'] ?? $batch->cost_price);
            $totalValue = round($unitCost * $qty, 2);

            $return = StockBatchReturn::create([
                'stock_batch_id' => $batch->id,
                'product_id' => $batch->product_id,
                'store_id' => $batch->store_id,
                'supplier_id' => $data['supplier_id'] ?? $batch->supplier_id,
                'qty_returned' => $qty,
                'unit_cost' => $unitCost,
                'total_value' => $totalValue,
                'return_reason' => $data['return_reason'] ?? StockBatchReturn::REASON_OTHER,
                'settlement_type' => $data['settlement_type'] ?? StockBatchReturn::SETTLEMENT_AP_CREDIT_NOTE,
                'return_notes' => $data['return_notes'] ?? null,
                'status' => StockBatchReturn::STATUS_APPROVED,
                'created_by' => $userId,
                'approved_by' => $userId,
                'approved_at' => now(),
                'approval_notes' => 'Direct batch return processed by storekeeper',
            ]);

            return $return;
        });
    }

    /**
     * Write off store damage
     *
     * @param StoreDamage $damage
     * @return StockBatchTransaction
     */
    public function writeOffStoreDamage(StoreDamage $damage): StockBatchTransaction
    {
        return DB::transaction(function () use ($damage) {
            if ($damage->batch_id) {
                $batch = StockBatch::findOrFail($damage->batch_id);
                $transaction = $batch->deductStock(
                    $damage->qty_damaged,
                    StockBatchTransaction::TYPE_DAMAGED,
                    StoreDamage::class,
                    $damage->id,
                    "Store Damage #{$damage->id} — {$damage->damage_type}"
                );
            } else {
                // FIFO fallback
                $this->dispenseStock(
                    $damage->product_id,
                    $damage->store_id,
                    $damage->qty_damaged,
                    StoreDamage::class,
                    $damage->id,
                    "Store Damage #{$damage->id} — {$damage->damage_type} (FIFO)"
                );

                $transaction = StockBatchTransaction::where('reference_type', StoreDamage::class)
                    ->where('reference_id', $damage->id)
                    ->first();
            }

            $this->syncStoreStock($damage->product_id, $damage->store_id);

            return $transaction;
        });
    }

    /**
     * Sync store_stocks aggregate table with batch totals
     *
     * @param int $productId
     * @param int $storeId
     * @return StoreStock
     */
    public function syncStoreStock(int $productId, int $storeId): StoreStock
    {
        $totalQty = StockBatch::where('product_id', $productId)
            ->where('store_id', $storeId)
            ->active()
            ->sum('current_qty');

        $storeStock = StoreStock::updateOrCreate(
            [
                'product_id' => $productId,
                'store_id' => $storeId,
            ],
            [
                'current_quantity' => $totalQty,
                'last_restocked_at' => $totalQty > 0 ? now() : null,
            ]
        );

        // Also sync the legacy global Stock table
        $this->syncGlobalStock($productId);

        // Sync product buy price from latest batch cost
        $this->syncProductPrice($productId);

        // Ensure legacy stock_assign flag is set so price assignment is unblocked
        if ($totalQty > 0) {
            \App\Models\Product::where('id', $productId)
                ->where('stock_assign', 0)
                ->update(['stock_assign' => 1]);
        }

        return $storeStock;
    }

    /**
     * Sync the legacy global stocks table with total across all stores.
     *
     * @param int $productId
     * @return void
     */
    public function syncGlobalStock(int $productId): void
    {
        $totalQty = StockBatch::where('product_id', $productId)
            ->active()
            ->sum('current_qty');

        \App\Models\Stock::where('product_id', $productId)
            ->update(['current_quantity' => $totalQty]);
    }

    /**
     * Sync product buy price (prices.pr_buy_price) from the latest stock batch cost_price.
     *
     * When new stock is received, the prices table should reflect the most recent
     * purchase cost so that damage write-offs, reports, and COGS calculations
     * use the current cost.
     *
     * @param int $productId
     * @return void
     */
    public function syncProductPrice(int $productId): void
    {
        // Get the latest batch by received_date (FIFO-last = most recent purchase)
        $latestBatch = StockBatch::where('product_id', $productId)
            ->where('cost_price', '>', 0)
            ->orderByDesc('received_date')
            ->orderByDesc('id')
            ->first();

        if (!$latestBatch) {
            return;
        }

        $price = \App\Models\Price::where('product_id', $productId)->first();

        if ($price) {
            // Only update if the cost actually changed
            if ((float) $price->pr_buy_price !== (float) $latestBatch->cost_price) {
                $price->update(['pr_buy_price' => $latestBatch->cost_price]);

                \Illuminate\Support\Facades\Log::info("Price sync: Product #{$productId} buy price updated from {$price->pr_buy_price} to {$latestBatch->cost_price} (batch #{$latestBatch->id})");
            }
        }
    }

    /**
     * Get low stock products for a store
     *
     * @param int|null $storeId
     * @return Collection
     */
    public function getLowStockProducts(?int $storeId): Collection
    {
        $query = StoreStock::where('is_active', true)
            ->whereRaw('current_quantity <= reorder_level')
            ->with('product');

        if ($storeId) {
            $query->where('store_id', $storeId);
        }

        return $query->get();
    }

    /**
     * Get expiring batches for a store
     *
     * @param int|null $storeId
     * @param int $days Days until expiry
     * @return Collection
     */
    public function getExpiringBatches(?int $storeId, int $days = 30): Collection
    {
        $query = StockBatch::active()
            ->hasStock()
            ->expiringSoon($days)
            ->with('product')
            ->orderBy('expiry_date', 'asc');

        if ($storeId) {
            $query->where('store_id', $storeId);
        }

        return $query->get();
    }

    /**
     * Get expired batches for a store
     *
     * @param int $storeId
     * @return Collection
     */
    public function getExpiredBatches(int $storeId): Collection
    {
        return StockBatch::where('store_id', $storeId)
            ->active()
            ->hasStock()
            ->expired()
            ->with('product')
            ->get();
    }

    /**
     * Get stock value report for a store
     *
     * @param int|null $storeId Specific store ID or null for all stores
     * @return array
     */
    public function getStockValueReport(?int $storeId = null): array
    {
        $query = StockBatch::query()
            ->active()
            ->hasStock()
            ->with(['product', 'store']);

        // Filter by store if specified
        if ($storeId !== null) {
            $query->where('store_id', $storeId);
        }

        $batches = $query->get();

        $totalValue = 0;
        $productValues = [];
        $storeValues = [];

        foreach ($batches as $batch) {
            $value = $batch->current_qty * $batch->cost_price;
            $totalValue += $value;

            // Group by product
            $productId = $batch->product_id;
            if (!isset($productValues[$productId])) {
                $productValues[$productId] = [
                    'product' => $batch->product,
                    'total_qty' => 0,
                    'total_value' => 0,
                    'stores' => [],
                ];
            }
            $productValues[$productId]['total_qty'] += $batch->current_qty;
            $productValues[$productId]['total_value'] += $value;

            // Track store breakdown for this product (useful for all-stores view)
            $storeIdKey = $batch->store_id;
            if (!isset($productValues[$productId]['stores'][$storeIdKey])) {
                $productValues[$productId]['stores'][$storeIdKey] = [
                    'store' => $batch->store,
                    'qty' => 0,
                    'value' => 0,
                ];
            }
            $productValues[$productId]['stores'][$storeIdKey]['qty'] += $batch->current_qty;
            $productValues[$productId]['stores'][$storeIdKey]['value'] += $value;

            // Group by store (for all-stores summary)
            if (!isset($storeValues[$storeIdKey])) {
                $storeValues[$storeIdKey] = [
                    'store' => $batch->store,
                    'total_qty' => 0,
                    'total_value' => 0,
                    'product_count' => 0,
                ];
            }
            $storeValues[$storeIdKey]['total_qty'] += $batch->current_qty;
            $storeValues[$storeIdKey]['total_value'] += $value;
        }

        // Count unique products per store
        foreach ($productValues as $product) {
            foreach ($product['stores'] as $storeIdKey => $storeData) {
                $storeValues[$storeIdKey]['product_count']++;
            }
        }

        return [
            'total_value' => $totalValue,
            'products' => array_values($productValues),
            'stores' => array_values($storeValues),
        ];
    }
}
