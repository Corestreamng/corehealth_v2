<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('nurse_billing_sheet_items')) {
            Schema::create('nurse_billing_sheet_items', function (Blueprint $table) {
                $table->id();
                $table->string('item_type', 20); // 'service' | 'product'
                $table->foreignId('service_id')->nullable()->constrained('services')->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
                $table->string('scope', 20)->default('all'); // 'all' | 'nursing' | 'maternity'
                $table->string('group_label', 80)->nullable();
                $table->unsignedInteger('default_qty')->default(1);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['scope', 'is_active', 'sort_order'], 'nbsi_scope_active_sort_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nurse_billing_sheet_items');
    }
};
