<?php

use App\Helpers\HmoHelper;
use App\Models\Patient;
use App\Models\ProductOrServiceRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Private (self-pay) patients never have a tariff.
 *
 * A private patient is one with no HMO, or whose HMO belongs to the Self/Private
 * scheme (hmo_schemes.code = 'SELF'). This migration:
 *
 *  1. Backs up every hmo_tariffs / tariff_overrides row of SELF HMOs (and SELF-scheme
 *     overrides) to storage/app/backups/self_pay_tariffs.json, then deletes them.
 *  2. Re-prices private patients' open bills (unpaid, not remitted, not submitted to
 *     an HMO, not yet HMO-approved) to the standard price, with no claim, coverage
 *     mode or validation status. Approved items keep their figures: their HMO revenue
 *     journal already exists, so finance settles them as history.
 *
 * Only rows are changed; no table structure is altered. down() restores the backed-up
 * tariff rows (bill re-pricing is not reverted: the old figures are kept in the
 * backup file under "repriced_bills" for reference).
 */
return new class () extends Migration {
    private const BACKUP_FILE = 'backups/self_pay_tariffs.json';

    public function up(): void
    {
        $selfHmoIds = HmoHelper::selfPayHmoIds();
        $selfSchemeIds = DB::table('hmo_schemes')->where('code', HmoHelper::SELF_PAY_SCHEME_CODE)->pluck('id')->all();

        $tariffQuery = DB::table('hmo_tariffs')->whereIn('hmo_id', $selfHmoIds ?: [0]);
        $overrideQuery = DB::table('tariff_overrides')->where(function ($q) use ($selfHmoIds, $selfSchemeIds) {
            $q->whereIn('hmo_id', $selfHmoIds ?: [0])->orWhereIn('hmo_scheme_id', $selfSchemeIds ?: [0]);
        });

        $backup = [
            'created_at' => now()->toIso8601String(),
            'self_hmo_ids' => $selfHmoIds,
            'self_scheme_ids' => $selfSchemeIds,
            'hmo_tariffs' => $tariffQuery->clone()->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'tariff_overrides' => $overrideQuery->clone()->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'repriced_bills' => [],
        ];

        // 2. Re-price open bills of private patients (Eloquent, so observers run).
        $privateUserIds = Patient::where(function ($q) use ($selfHmoIds) {
            $q->whereNull('hmo_id')->orWhereIn('hmo_id', $selfHmoIds ?: [0]);
        })->select('user_id');

        ProductOrServiceRequest::with(['product.price', 'service.price'])
            ->whereNull('payment_id')
            ->whereNull('hmo_remittance_id')
            ->whereNull('submitted_to_hmo_at')
            ->where(function ($q) {
                $q->whereNull('validation_status')->orWhere('validation_status', '!=', 'approved');
            })
            ->where(function ($q) {
                $q->where('claims_amount', '>', 0)
                    ->orWhereNotNull('validation_status')
                    ->orWhereIn('coverage_mode', ['express', 'primary', 'secondary']);
            })
            ->whereIn('user_id', $privateUserIds)
            ->chunkById(500, function ($bills) use (&$backup) {
                foreach ($bills as $bill) {
                    $old = $bill->only(['id', 'payable_amount', 'claims_amount', 'coverage_mode', 'validation_status']);
                    $updates = [
                        'coverage_mode' => null,
                        'validation_status' => null,
                        'claims_amount' => 0,
                    ];

                    if ((float) $bill->claims_amount > 0) {
                        $qty = max(1, (int) ($bill->qty ?? 1));
                        $standard = null;
                        if ($bill->product_id && $bill->product) {
                            $standard = optional($bill->product->price)->current_sale_price;
                        } elseif ($bill->service_id && $bill->service) {
                            $standard = optional($bill->service->price)->sale_price;
                        }
                        $updates['payable_amount'] = $standard !== null
                            ? round((float) $standard * $qty, 2)
                            : round((float) $bill->payable_amount + (float) $bill->claims_amount, 2);
                    }

                    $bill->update($updates);
                    $backup['repriced_bills'][] = $old;
                }
            });

        Storage::disk('local')->put(self::BACKUP_FILE, json_encode($backup));

        // 1. Delete the SELF tariffs and overrides (plain rows, no observers involved).
        foreach (array_chunk(array_column($backup['hmo_tariffs'], 'id'), 1000) as $ids) {
            DB::table('hmo_tariffs')->whereIn('id', $ids)->delete();
        }
        $overrideIds = array_column($backup['tariff_overrides'], 'id');
        if ($overrideIds) {
            DB::table('tariff_overrides')->whereIn('id', $overrideIds)->delete();
        }

        HmoHelper::flushPrivateHmoCache();

        Log::info('Purged self-pay HMO tariffs', [
            'tariffs' => count($backup['hmo_tariffs']),
            'overrides' => count($overrideIds),
            'repriced_bills' => count($backup['repriced_bills']),
            'backup' => self::BACKUP_FILE,
        ]);
    }

    public function down(): void
    {
        if (!Storage::disk('local')->exists(self::BACKUP_FILE)) {
            return;
        }
        $backup = json_decode(Storage::disk('local')->get(self::BACKUP_FILE), true) ?: [];

        // Insert directly: HmoTariff's saving guard refuses SELF rows by design.
        foreach (array_chunk($backup['hmo_tariffs'] ?? [], 1000) as $rows) {
            DB::table('hmo_tariffs')->insertOrIgnore($rows);
        }
        foreach (array_chunk($backup['tariff_overrides'] ?? [], 1000) as $rows) {
            DB::table('tariff_overrides')->insertOrIgnore($rows);
        }
    }
};
