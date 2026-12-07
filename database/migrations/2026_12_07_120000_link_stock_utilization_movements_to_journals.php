<?php

use App\Models\Accounting\JournalEntry;
use App\Models\StockBatchTransaction;
use App\Models\StockUtilization;
use Illuminate\Database\Migrations\Migration;

/**
 * Departmental use is now costed per stock movement (InventoryCostService::costedSources()). Movements
 * recorded before that were costed by the old StockUtilizationObserver, which posted against the
 * utilisation rather than the movement. Point those movements at that entry so the cost backfill treats
 * them as already costed. Data only; nothing is posted, reversed or reshaped.
 */
return new class () extends Migration {
    public function up(): void
    {
        $entries = JournalEntry::where('reference_type', StockUtilization::class)->pluck('id', 'reference_id');
        if ($entries->isEmpty()) {
            return;
        }

        StockBatchTransaction::where('reference_type', StockUtilization::class)
            ->where('type', StockBatchTransaction::TYPE_OUT)
            ->whereNull('journal_entry_id')
            ->whereIn('reference_id', $entries->keys())
            ->chunkById(500, function ($rows) use ($entries) {
                foreach ($rows as $tx) {
                    $tx->forceFill(['journal_entry_id' => $entries[$tx->reference_id]])->saveQuietly();
                }
            });
    }

    public function down(): void
    {
        // Leaves the links: removing them would make the backfill cost these movements a second time.
    }
};
