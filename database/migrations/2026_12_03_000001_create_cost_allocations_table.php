<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('cost_allocations')) {
            Schema::create('cost_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('source_cost_center_id');
                $table->unsignedBigInteger('target_cost_center_id');
                $table->decimal('amount', 15, 2);
                $table->date('allocation_date');
                $table->string('allocation_basis', 100);
                $table->string('description', 500);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->foreign('source_cost_center_id')
                    ->references('id')
                    ->on('cost_centers')
                    ->onDelete('cascade');
                $table->foreign('target_cost_center_id')
                    ->references('id')
                    ->on('cost_centers')
                    ->onDelete('cascade');
                $table->index(['allocation_date', 'source_cost_center_id'], 'cost_allocations_date_source_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cost_allocations');
    }
};
