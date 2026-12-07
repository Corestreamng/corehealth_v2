<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments to a supplier for a stock batch bought on credit without a purchase order
 * (tally card → Add Batch → On Credit). The intake posted DR Inventory / CR 2100 + supplier
 * sub-account; each payment posts DR 2100 + sub-account / CR cash or bank (StockBatchPaymentObserver).
 */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('stock_batch_payments')) {
            return;
        }
        Schema::create('stock_batch_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_batch_id')->index();
            $table->unsignedBigInteger('supplier_id')->nullable()->index();
            $table->decimal('amount', 15, 2);
            $table->string('payment_method', 30); // cash, bank_transfer, cheque
            $table->unsignedBigInteger('bank_id')->nullable();
            $table->date('payment_date');
            $table->string('reference_number', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable()->index();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_batch_payments');
    }
};
