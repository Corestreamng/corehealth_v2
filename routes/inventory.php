<?php

use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InventoryReportController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseOrderReturnController;
use App\Http\Controllers\StockUtilizationController;
use App\Http\Controllers\StoreDamagesController;
use App\Http\Controllers\StoreGovernanceController;
use App\Http\Controllers\StoreProductPriceController;
use App\Http\Controllers\StoreRequisitionController;
use App\Http\Controllers\StoreRequisitionReturnController;
use App\Http\Controllers\StoreWorkbenchController;
use Illuminate\Support\Facades\Route;

/**
 * Inventory Management Routes
 *
 * Plan Reference: Phase 5 - Routes
 * Purpose: Routes for the new inventory management system
 *
 * Features:
 * - Purchase Order management
 * - Store Requisitions
 * - Store Workbench
 * - Expense tracking
 *
 * Include this file in web.php:
 * require __DIR__.'/inventory.php';
 */

Route::middleware(['auth'])->prefix('inventory')->name('inventory.')->group(function () {

    // ===== PURCHASE ORDERS =====
    Route::prefix('purchase-orders')->name('purchase-orders.')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseOrderController::class, 'create'])->name('create');
        Route::post('/', [PurchaseOrderController::class, 'store'])->name('store');
        Route::post('/store', [PurchaseOrderController::class, 'store']);

        // Accounts Payable (must be before {purchaseOrder} routes)
        Route::get('/accounts-payable', [PurchaseOrderController::class, 'accountsPayable'])->name('accounts-payable');

        // AJAX (must be before {purchaseOrder} routes)
        Route::get('/ajax/search-products', [PurchaseOrderController::class, 'searchProducts'])->name('search-products');

        Route::get('/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('show');
        Route::get('/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->name('edit');
        Route::put('/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('update');

        // Workflow actions
        Route::post('/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit'])->name('submit');
        Route::post('/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('approve');
        Route::post('/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('cancel');

        // Receiving
        Route::get('/{purchaseOrder}/receive', [PurchaseOrderController::class, 'showReceiveForm'])->name('receive');
        Route::post('/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->name('receive.process');

        // Payments
        Route::get('/{purchaseOrder}/payment', [PurchaseOrderController::class, 'showPaymentForm'])->name('payment');
        Route::post('/{purchaseOrder}/payment', [PurchaseOrderController::class, 'recordPayment'])->name('payment.process');
    });

    // ===== STORE REQUISITIONS =====
    Route::prefix('requisitions')->name('requisitions.')->group(function () {
        Route::get('/', [StoreRequisitionController::class, 'index'])->name('index');
        Route::get('/create', [StoreRequisitionController::class, 'create'])->name('create');
        Route::post('/', [StoreRequisitionController::class, 'store'])->name('store');
        Route::post('/store', [StoreRequisitionController::class, 'store']);
        // Queue views
        Route::get('/queue/pending-approval', [StoreRequisitionController::class, 'pendingApproval'])->name('pending-approval');
        Route::get('/queue/pending-fulfillment', [StoreRequisitionController::class, 'pendingFulfillment'])->name('pending-fulfillment');

        // Requisition wizard AJAX lookups (must stay accessible to all authenticated staff)
        Route::get('/ajax/search-products', [StoreRequisitionController::class, 'searchProducts'])->name('search-products');
        Route::get('/ajax/lane-matrix', [StoreRequisitionController::class, 'laneMatrix'])->name('lane-matrix');

        // My Stock & Utilization
        Route::get('/my-stock', [StockUtilizationController::class, 'index'])->name('my-stock');
        Route::get('/my-stock/products', [StockUtilizationController::class, 'getProducts'])->name('my-stock.products');
        Route::get('/my-stock/export-csv', [StockUtilizationController::class, 'exportCsv'])->name('my-stock.export-csv');
        Route::get('/my-stock/print', [StockUtilizationController::class, 'printStock'])->name('my-stock.print');
        Route::get('/my-stock/batches', [StockUtilizationController::class, 'getBatches'])->name('my-stock.batches');
        Route::get('/my-stock/patients', [StockUtilizationController::class, 'searchPatients'])->name('my-stock.patients');
        Route::get('/my-stock/performers', [StockUtilizationController::class, 'searchPerformers'])->name('my-stock.performers');
        Route::get('/my-stock/tariff-preview', [StockUtilizationController::class, 'getTariffPreview'])->name('my-stock.tariff-preview');
        Route::post('/my-stock/utilize', [StockUtilizationController::class, 'utilize'])->name('my-stock.utilize');
        Route::get('/my-stock/history', [StockUtilizationController::class, 'history'])->name('my-stock.history');

        // Requisition Details & Actions (must be after hardcoded routes)
        Route::get('/{requisition}', [StoreRequisitionController::class, 'show'])->name('show');
        Route::post('/{requisition}/approve', [StoreRequisitionController::class, 'approve'])->name('approve');
        Route::post('/{requisition}/reject', [StoreRequisitionController::class, 'reject'])->name('reject');
        Route::post('/{requisition}/cancel', [StoreRequisitionController::class, 'cancel'])->name('cancel');
        Route::post('/{requisition}/fulfill', [StoreRequisitionController::class, 'fulfill'])->name('fulfill');
        Route::get('/{requisition}/edit', [StoreRequisitionController::class, 'edit'])->name('edit');
        Route::put('/{requisition}', [StoreRequisitionController::class, 'update'])->name('update');
        Route::patch('/{requisition}/items/{item}/mark-returned', [StoreRequisitionController::class, 'markItemReturned'])->name('items.mark-returned');
        Route::patch('/{requisition}/items/{item}/approve', [StoreRequisitionController::class, 'approveItem'])->name('items.approve');
        Route::patch('/{requisition}/items/{item}/reject', [StoreRequisitionController::class, 'rejectItem'])->name('items.reject');
        Route::patch('/{requisition}/items/{item}/reverse', [StoreRequisitionController::class, 'reverseItem'])->name('items.reverse');
        Route::get('/{requisition}/available-batches', [StoreRequisitionController::class, 'getAvailableBatches'])->name('available-batches');
    });

    // ===== STORE WORKBENCH =====
    Route::prefix('inventory-reports')->name('inventory-reports.')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->group(function () {
        Route::get('/summary', [InventoryReportController::class, 'getSummary'])->name('summary');
        Route::get('/summary/print', [InventoryReportController::class, 'printSummary'])->name('summary.print');
        Route::get('/drill-down', [InventoryReportController::class, 'getDrillDown'])->name('drill-down');
    });
    Route::prefix('store-workbench')->name('store-workbench.')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE')->group(function () {
        Route::get('/', [StoreWorkbenchController::class, 'index'])->name('index');
        Route::get('/stock-overview', [StoreWorkbenchController::class, 'stockOverview'])->name('stock-overview');
        Route::get('/product/{product}/batches', [StoreWorkbenchController::class, 'productBatches'])->name('product-batches');

        // Stock adjustments
        Route::get('/batch/{batch}/adjust', [StoreWorkbenchController::class, 'adjustmentForm'])->name('adjustment-form');
        Route::post('/batch/{batch}/adjust', [StoreWorkbenchController::class, 'processAdjustment'])->name('process-adjustment');
        Route::post('/batch/{batch}/write-off-expired', [StoreWorkbenchController::class, 'writeOffExpired'])->name('write-off-expired');
        Route::post('/batch/{batch}/write-off-damaged', [StoreWorkbenchController::class, 'writeOffDamaged'])->name('write-off-damaged');

        // Batch modification, voiding, and returns
        Route::post('/batch/{batch}/update', [StoreWorkbenchController::class, 'updateBatch'])->name('batch.update');
        Route::post('/batch/{batch}/void', [StoreWorkbenchController::class, 'voidBatch'])->name('batch.void');
        Route::post('/batch/{batch}/return', [StoreWorkbenchController::class, 'returnBatch'])->name('batch.return');
        Route::post('/adjustment/{transaction}/void', [StoreWorkbenchController::class, 'voidAdjustment'])->name('adjustment.void');
        Route::post('/journal-preview', [StoreWorkbenchController::class, 'previewJournalImpact'])->name('journal-preview');

        // Manual batch entry
        Route::get('/manual-batch', [StoreWorkbenchController::class, 'manualBatchForm'])->name('manual-batch-form');
        Route::post('/manual-batch', [StoreWorkbenchController::class, 'createManualBatch'])->name('create-manual-batch');
        Route::post('/create-manual-batch', [StoreWorkbenchController::class, 'createManualBatch']);

        // Tally Card
        Route::get('/tally-card', [StoreWorkbenchController::class, 'tallyCard'])->name('tally-card');
        Route::get('/tally-card/data', [StoreWorkbenchController::class, 'tallyCardData'])->name('tally-card.data');
        Route::get('/tally-card/page', [StoreWorkbenchController::class, 'tallyCardPage'])->name('tally-card.page');
        Route::get('/tally-card/pending-actions', [StoreWorkbenchController::class, 'pendingActions'])->name('tally-card.pending-actions');
        Route::get('/tally-card/transaction/{transaction}', [StoreWorkbenchController::class, 'tallyTransaction'])->whereNumber('transaction')->name('tally-card.transaction');

        // Reports
        Route::get('/reports/expiry', [StoreWorkbenchController::class, 'expiryReport'])->name('expiry-report');
        Route::get('/reports/stock-value', [StoreWorkbenchController::class, 'stockValueReport'])->name('stock-value-report');

        // AJAX
        Route::get('/ajax/batch-availability', [StoreWorkbenchController::class, 'getBatchAvailability'])->name('batch-availability');
        Route::get('/batch-availability', [StoreWorkbenchController::class, 'getBatchAvailability']);
        Route::get('/ajax/store-batches', [StoreWorkbenchController::class, 'getStoreBatches'])->name('store-batches');
        Route::get('/store-batches', [StoreWorkbenchController::class, 'getStoreBatches']);
    });

    // ===== STORE GOVERNANCE CONFIG (Plan §9.1, §9.3) =====
    Route::prefix('config/store-governance')->name('config.store-governance.')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE')->group(function () {
        // Store role catalog + ownership mapping (Plan §9.1 Section A/C)
        Route::get('/', [StoreGovernanceController::class, 'index'])->name('index');
        Route::post('/stores/{store}', [StoreGovernanceController::class, 'updateStore'])->name('stores.update');

        // Lane policy matrix (Plan §9.1 Section B)
        Route::get('/lane-matrix', [StoreGovernanceController::class, 'laneMatrix'])->name('lane-matrix');
        Route::post('/lane-matrix', [StoreGovernanceController::class, 'updateLane'])->name('lane-matrix.update');

        // Context resolution rules (Plan §9.3)
        Route::get('/context-rules', [StoreGovernanceController::class, 'contextRules'])->name('context-rules');
        Route::post('/context-rules', [StoreGovernanceController::class, 'saveContextRule'])->name('context-rules.save');
        Route::delete('/context-rules/{rule}', [StoreGovernanceController::class, 'deleteContextRule'])->name('context-rules.delete');

        // Test panel (Plan §9.3 Section F)
        Route::post('/context-rules/test', [StoreGovernanceController::class, 'testContextResolution'])->name('context-rules.test');

        // KPI endpoints (Plan §13)
        Route::get('/kpi/pharmacy', [StoreGovernanceController::class, 'kpiPharmacy'])->name('kpi.pharmacy');
        Route::get('/kpi/ward', [StoreGovernanceController::class, 'kpiWard'])->name('kpi.ward');
        Route::get('/kpi/store', [StoreGovernanceController::class, 'kpiStore'])->name('kpi.store');
    });

    // ===== STORE DAMAGES =====
    Route::prefix('store-damages')->name('store-damages.')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE')->group(function () {
        Route::get('/', [StoreDamagesController::class, 'index'])->name('index');
        Route::get('/datatables/list', [StoreDamagesController::class, 'datatables'])->name('datatables');
        Route::get('/ajax/search-products', [StoreDamagesController::class, 'searchProducts'])->name('search-products');
        Route::get('/search-products', [StoreDamagesController::class, 'searchProducts']);
        Route::get('/ajax/get-batches', [StoreDamagesController::class, 'getBatches'])->name('get-batches');
        Route::get('/get-batches', [StoreDamagesController::class, 'getBatches']);
        Route::get('/ajax/get-recent-batches', [StoreDamagesController::class, 'getRecentBatches'])->name('get-recent-batches');
        Route::get('/get-recent-batches', [StoreDamagesController::class, 'getRecentBatches']);
        Route::post('/', [StoreDamagesController::class, 'store'])->name('store');
        Route::post('/store', [StoreDamagesController::class, 'store']);
        Route::get('/{id}', [StoreDamagesController::class, 'show'])->name('show');
        Route::post('/{id}/approve', [StoreDamagesController::class, 'approve'])->name('approve');
        Route::post('/{id}/reject', [StoreDamagesController::class, 'reject'])->name('reject');
    });

    // ===== REQUISITION RETURNS =====
    Route::prefix('requisition-returns')->name('requisition-returns.')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE')->group(function () {
        Route::get('/', [StoreRequisitionReturnController::class, 'index'])->name('index');
        Route::get('/datatables/list', [StoreRequisitionReturnController::class, 'datatables'])->name('datatables');
        Route::get('/ajax/requisition-items', [StoreRequisitionReturnController::class, 'getRequisitionItems'])->name('req-items');
        Route::get('/requisition-items', [StoreRequisitionReturnController::class, 'getRequisitionItems']);
        Route::get('/req-items', [StoreRequisitionReturnController::class, 'getRequisitionItems']);
        Route::get('/ajax/search-requisitions', [StoreRequisitionReturnController::class, 'searchRequisitions'])->name('search-requisitions');
        Route::get('/search-requisitions', [StoreRequisitionReturnController::class, 'searchRequisitions']);
        Route::get('/ajax/batches-for-product', [StoreRequisitionReturnController::class, 'getBatchesForProduct'])->name('batches-for-product');
        Route::get('/batches-for-product', [StoreRequisitionReturnController::class, 'getBatchesForProduct']);
        Route::post('/', [StoreRequisitionReturnController::class, 'store'])->name('store');
        Route::post('/store', [StoreRequisitionReturnController::class, 'store']);
        Route::get('/{id}', [StoreRequisitionReturnController::class, 'show'])->name('show');
        Route::post('/{id}/approve', [StoreRequisitionReturnController::class, 'approve'])->name('approve');
        Route::post('/{id}/reject', [StoreRequisitionReturnController::class, 'reject'])->name('reject');
    });

    // ===== PURCHASE ORDER RETURNS =====
    Route::prefix('purchase-order-returns')->name('po-returns.')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->group(function () {
        Route::get('/', [PurchaseOrderReturnController::class, 'index'])->name('index');
        Route::get('/datatables/list', [PurchaseOrderReturnController::class, 'datatables'])->name('datatables');
        Route::get('/ajax/search-pos', [PurchaseOrderReturnController::class, 'searchPOs'])->name('search-pos');
        Route::get('/search-pos', [PurchaseOrderReturnController::class, 'searchPOs']);
        Route::get('/ajax/po-items', [PurchaseOrderReturnController::class, 'getPOItems'])->name('po-items');
        Route::get('/po-items', [PurchaseOrderReturnController::class, 'getPOItems']);
        Route::get('/ajax/batches-for-item', [PurchaseOrderReturnController::class, 'getBatchesForItem'])->name('batches-for-item');
        Route::get('/batches-for-item', [PurchaseOrderReturnController::class, 'getBatchesForItem']);
        Route::post('/', [PurchaseOrderReturnController::class, 'store'])->name('store');
        Route::post('/store', [PurchaseOrderReturnController::class, 'store']);
        Route::get('/{id}', [PurchaseOrderReturnController::class, 'show'])->name('show');
        Route::post('/{id}/approve', [PurchaseOrderReturnController::class, 'approve'])->name('approve');
        Route::post('/{id}/reject', [PurchaseOrderReturnController::class, 'reject'])->name('reject');
    });

    // Alias group for po-returns URL prefix
    Route::prefix('po-returns')->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->group(function () {
        Route::get('/ajax/search-pos', [PurchaseOrderReturnController::class, 'searchPOs']);
        Route::get('/search-pos', [PurchaseOrderReturnController::class, 'searchPOs']);
        Route::get('/ajax/po-items', [PurchaseOrderReturnController::class, 'getPOItems']);
        Route::get('/po-items', [PurchaseOrderReturnController::class, 'getPOItems']);
        Route::get('/ajax/batches-for-item', [PurchaseOrderReturnController::class, 'getBatchesForItem']);
        Route::get('/batches-for-item', [PurchaseOrderReturnController::class, 'getBatchesForItem']);
        Route::post('/', [PurchaseOrderReturnController::class, 'store']);
        Route::post('/store', [PurchaseOrderReturnController::class, 'store']);
    });

    // ===== EXPENSES =====
    Route::prefix('expenses')->name('expenses.')->group(function () {
        Route::get('/', [ExpenseController::class, 'index'])->name('index');
        Route::get('/create', [ExpenseController::class, 'create'])->name('create');
        Route::post('/', [ExpenseController::class, 'store'])->name('store');
        Route::get('/{expense}', [ExpenseController::class, 'show'])->name('show');
        Route::get('/{expense}/edit', [ExpenseController::class, 'edit'])->name('edit');
        Route::put('/{expense}', [ExpenseController::class, 'update'])->name('update');

        // Workflow actions
        Route::post('/{expense}/approve', [ExpenseController::class, 'approve'])->name('approve');
        Route::post('/{expense}/reject', [ExpenseController::class, 'reject'])->name('reject');
        Route::post('/{expense}/void', [ExpenseController::class, 'void'])->name('void');

        // Reports
        Route::get('/reports/summary', [ExpenseController::class, 'summaryReport'])->name('summary-report');
    });

    // ===== PER-STORE PRODUCT SELLING PRICES =====
    Route::get('/store-product-prices/product/{product}', [StoreProductPriceController::class, 'indexForProduct'])
        ->whereNumber('product')
        ->name('store-prices.product');
    Route::post('/store-product-prices/upsert', [StoreProductPriceController::class, 'upsert'])
        ->name('store-prices.upsert');
});

// ===== PHARMACY WORKBENCH BATCH ROUTES =====
// Add these to existing pharmacy routes
Route::middleware(['auth'])->prefix('pharmacy-workbench')->group(function () {
    Route::get('/product-batches', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getProductBatches'])->name('pharmacy.product-batches');
    Route::get('/batch-suggestion', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getBatchFulfillmentSuggestion'])->name('pharmacy.batch-suggestion');
    Route::post('/dispense-with-batch', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'dispenseMedicationWithBatch'])->name('pharmacy.dispense-with-batch');
    Route::get('/expiring-batches', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getExpiringBatches'])->name('pharmacy.expiring-batches');
    Route::get('/low-stock-items', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'getLowStockItems'])->name('pharmacy.low-stock-items');

    // Product Adaptation Route (now works for pending AND billed items)
    Route::post('/prescription/{id}/adapt', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'adaptPrescription'])->name('pharmacy.adapt-prescription');

    // Quantity Adjustment Route (for billed items only)
    Route::post('/prescription/{id}/adjust-quantity', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'adjustBilledQuantity'])->name('pharmacy.adjust-quantity');

    // Pre-billing Price Override Route (for unbilled items)
    Route::post('/prescription/{id}/adjust-price', [\App\Http\Controllers\PharmacyWorkbenchController::class, 'adjustPrice'])->name('pharmacy.adjust-price');
});

// ===== API ROUTES FOR STANDALONE PO/REQUISITION ACCESS =====
// These provide top-level access for common operations
Route::middleware(['auth'])->group(function () {
    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.index');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.create');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.store');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.show');
    Route::get('/purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.edit');
    Route::put('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.update');
    Route::post('/purchase-orders/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.submit');
    Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.approve');
    Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.cancel');
    Route::get('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'showReceiveForm'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.receive');
    Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE|ACCOUNTS')->name('purchase-orders.receive.process');

    Route::get('/requisitions', [StoreRequisitionController::class, 'index'])->name('requisitions.index');
    Route::get('/requisitions/create', [StoreRequisitionController::class, 'create'])->name('requisitions.create');
    Route::post('/requisitions', [StoreRequisitionController::class, 'store'])->name('requisitions.store');
    Route::get('/requisitions/{requisition}', [StoreRequisitionController::class, 'show'])->name('requisitions.show');
    Route::post('/requisitions/{requisition}/approve', [StoreRequisitionController::class, 'approve'])->name('requisitions.approve');
    Route::post('/requisitions/{requisition}/reject', [StoreRequisitionController::class, 'reject'])->name('requisitions.reject');
    Route::post('/requisitions/{requisition}/cancel', [StoreRequisitionController::class, 'cancel'])->name('requisitions.cancel');
    Route::post('/requisitions/{requisition}/fulfill', [StoreRequisitionController::class, 'fulfill'])->name('requisitions.fulfill');
    Route::get('/requisitions/{requisition}/edit', [StoreRequisitionController::class, 'edit'])->name('requisitions.edit');
    Route::put('/requisitions/{requisition}', [StoreRequisitionController::class, 'update'])->name('requisitions.update');

    Route::get('/store-workbench', [StoreWorkbenchController::class, 'index'])->middleware('role:SUPERADMIN|ADMIN|super-admin|STORE')->name('store-workbench.index');
});
