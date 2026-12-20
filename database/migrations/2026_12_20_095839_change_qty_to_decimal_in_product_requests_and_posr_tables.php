<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    /**
     * Run the migrations.
     *
     * Changes product_requests.qty and product_or_service_requests.qty from
     * INT to DECIMAL(12,4) so fractional quantities (e.g. 0.5 mL) survive
     * for products with allow_decimal_qty = 1. Raw ALTER TABLE is used
     * instead of the schema builder's ->change() (DBAL) because the
     * project's doctrine/dbal 4.x is incompatible with Laravel 8's schema
     * modifier. Pattern: 2026_01_15_080000_change_audits_values_to_longtext.
     *
     * @return void
     */
    public function up()
    {
        DB::statement('ALTER TABLE `product_requests` MODIFY `qty` DECIMAL(12,4) NOT NULL DEFAULT 1');
        DB::statement('ALTER TABLE `product_or_service_requests` MODIFY `qty` DECIMAL(12,4) NOT NULL DEFAULT 1');
    }

    /**
     * Reverse the migrations.
     *
     * Note: reverting to INT truncates any fractional values already stored.
     *
     * @return void
     */
    public function down()
    {
        DB::statement('ALTER TABLE `product_requests` MODIFY `qty` INT NOT NULL DEFAULT 1');
        DB::statement('ALTER TABLE `product_or_service_requests` MODIFY `qty` INT NOT NULL DEFAULT 1');
    }
};
