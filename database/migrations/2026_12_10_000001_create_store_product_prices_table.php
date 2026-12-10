<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('store_product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->decimal('sale_price', 15, 2);
            $table->decimal('max_discount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'store_id'], 'uq_store_product_price');
            $table->index(['store_id', 'is_active'], 'idx_store_product_prices_store_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_product_prices');
    }
};
