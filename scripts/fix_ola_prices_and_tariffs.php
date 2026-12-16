<?php

/**
 * CoreHealth v2 - OLA Price & Tariff Correction Utility
 *
 * Fixes pricing anomalies identified from the 14/12/2026 ward/pharmacy tally-card
 * audit sheets (L/W, SHW, GOPD, Pharmacy, NHIS) plus the follow-up EMR-vs-actual
 * price sheet, and identical pack-as-unit siblings across `prices`,
 * `store_product_prices`, and `hmo_tariffs`.
 *
 * Usage:
 *   php scripts/fix_ola_prices_and_tariffs.php [--dry-run] [--db=_corehealth_db_v2_ola] [--sheets-only] [--export=storage/app/ola_price_corrections.csv]
 *   php scripts/fix_ola_prices_and_tariffs.php --apply [--db=_corehealth_db_v2_ola] [--sheets-only] [--export=storage/app/ola_price_corrections.csv]
 */

require_once __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\HmoTariff;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\StoreProductPrice;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

$options = getopt('', ['dry-run', 'apply', 'sheets-only', 'db::', 'database::', 'export::', 'help']);

if (isset($options['help'])) {
    echo "Usage: php scripts/fix_ola_prices_and_tariffs.php [options]\n";
    echo "  --dry-run        Simulate and print summary without modifying DB (default)\n";
    echo "  --apply          Execute all price, store override, and tariff updates in a DB transaction\n";
    echo "  --sheets-only    Apply only the items explicitly listed on the uploaded audit sheets\n";
    echo "  --db=NAME        Target database name (default: _corehealth_db_v2_ola)\n";
    echo "  --export=PATH    Write CSV audit report (optional)\n";
    exit(0);
}

$isApply = isset($options['apply']) && !isset($options['dry-run']);
$sheetsOnly = isset($options['sheets-only']);
$targetDb = $options['db'] ?? ($options['database'] ?? (env('DB_DATABASE') ?: '_corehealth_db_v2_ola'));
$exportPath = $options['export'] ?? null;

Config::set('database.connections.mysql.database', $targetDb);
DB::purge('mysql');
DB::reconnect('mysql');

echo "========================================================================\n";
echo '  CoreHealth OLA Price & Tariff Fixer | Mode: ' . ($isApply ? 'APPLY (LIVE)' : 'DRY-RUN') . "\n";
echo "  Target DB: {$targetDb} | Scope: " . ($sheetsOnly ? 'SHEETS ONLY' : 'SHEETS + CATALOG SIBLINGS') . "\n";
echo "========================================================================\n\n";

/**
 * Curated corrections directly identified from the 14/12/2026 audit sheets.
 *
 * Each entry:
 *   product_id => [
 *       'buy'    => int|null,   // null = keep existing pr_buy_price
 *       'sale'   => float,      // target unit current_sale_price (per base_unit_name)
 *       'reason' => string,
 *   ]
 */
$sheetCorrections = [
    // L/W #1, SHW #1, GOPD #1, 5th sheet #1: Cotton wool (Roll, Pack=20) — EMR 250 vs tally 2,200–2,300; 5th sheet actual 2,200/roll
    130 => [
        'buy' => 2200,
        'sale' => 2200.00,
        'reason' => 'Sheet (L/W, SHW, GOPD, 5th #1): Cotton wool Roll EMR 250 -> actual 2,200/roll (matches cost 2,200)',
    ],
    // L/W #4: Canular green 18G (Piece, Pack=50) — EMR 310,000 (6,200*50) vs Tally Cd 5,700 (114*50)
    509 => [
        'buy' => 114,
        'sale' => 124.00,
        'reason' => 'Sheet (L/W #4): Pack-of-50 price 6,200 stored as unit Piece price (6,200 / 50 = 124)',
    ],
    // L/W #5, SHW #2, GOPD #4, 5th sheet #8: Disposable Gloves (Pair, Pack=100) — 5th sheet EMR 35,000 -> actual 330/pack = 3.30/pair
    530 => [
        'buy' => 3,
        'sale' => 3.30,
        'reason' => 'Sheet (L/W #5, SHW #2, GOPD #4, 5th #8): EMR 35,000 for 100 pairs -> actual 330/pack = 3.30/pair (350 was stored)',
    ],
    // L/W #6, SHW #3, GOPD #6, 5th sheet #7: Latex Gloves (Pair, Pack=100) — EMR 420,000 -> actual 4,200/pack = 42/pair
    544 => [
        'buy' => 42,
        'sale' => 42.00,
        'reason' => 'Sheet (L/W #6, SHW #3, GOPD #6, 5th #7): EMR 420,000 for 100 pairs -> actual 4,200/pack = 42/pair',
    ],
    // L/W #7, 5th sheet #3: Plaster 6" Agary (Roll, Pack=10) — EMR 50 -> actual 2,300/roll (batches 2,300)
    567 => [
        'buy' => 2300,
        'sale' => 2300.00,
        'reason' => 'Sheet (L/W #7, 5th #3): Plaster Roll EMR 50 -> actual 2,300/roll (matches cost 2,300)',
    ],
    // L/W #8: Surgical Glove 7.5 (Pair, Pack=50) — EMR 625,000 (12,500*50) vs Tally Cd 11,300 (226*50)
    592 => [
        'buy' => 226,
        'sale' => 250.00,
        'reason' => 'Sheet (L/W #8): Pack-of-50 price 12,500 stored as unit Pair price (12,500 / 50 = 250)',
    ],
    // L/W #9: Umbilical Cord Clamp (Piece, Pack=100) — EMR 650,000 (6,500*100) vs Tally Cd 5,500 (55*100)
    597 => [
        'buy' => 55,
        'sale' => 65.00,
        'reason' => 'Sheet (L/W #9): Pack-of-100 price 6,500 stored as unit Piece price (6,500 / 100 = 65)',
    ],
    // L/W #10: Vicryl 2/0 (Piece, Pack=12) — EMR 342,000 (28,500*12), older batches 2,375
    602 => [
        'buy' => 2375,
        'sale' => 2375.00,
        'reason' => 'Sheet (L/W #10): Box-of-12 price 28,500 stored as unit Piece buy & sale price (28,500 / 12 = 2,375)',
    ],
    // L/W #11, SHW #4, GOPD #7: Izal (Litre) — EMR 7,750 (4L gallon = 1,938*4) vs GOPD Tally Cd 4,000 for 2L (2,000/L)
    608 => [
        'buy' => 1938,
        'sale' => 2000.00,
        'reason' => 'Sheet (L/W #11, SHW #4, GOPD #7): 4L gallon price 7,750 stored as 1L price (Tally Cd 4,000 / 2L = 2,000/L)',
    ],
    // L/W #12, 5th sheet #10: Purit / Savlon (Litre) — EMR 16,700 (4L gallon) -> actual 4,175/L
    609 => [
        'buy' => 4175,
        'sale' => 4175.00,
        'reason' => 'Sheet (L/W #12, 5th #10): EMR 16,700 (4L gallon) stored as 1L -> actual 4,175/L (recent batches 4,175)',
    ],
    // GOPD #2, Img4 #3, 5th sheet #2: Methylated Spirit (Litre) — EMR 540 -> actual 2,000/L; buy was 415,000 (200L drum)
    292 => [
        'buy' => 2000,
        'sale' => 2000.00,
        'reason' => 'Sheet (GOPD #2, Img4 #3, 5th #2): Buy 415,000 (200L drum) -> 2,000/L; EMR 540 -> actual 2,000/L',
    ],
    // GOPD #5: Face Mask (Piece, Pack=50) — EMR 6,000 (120*50) vs Tally Cd 1,400 (28*50)
    536 => [
        'buy' => 28,
        'sale' => 40.00,
        'reason' => 'Sheet (GOPD #5): Sale 120/pc made 1 pack = 6,000 vs Tally Cd 1,400 (28/pc); corrected to 28 buy / 40 sale (2,000/pack)',
    ],
    // GOPD #8, 5th sheet #6: Jik (Litre) — EMR missing price; 5th sheet actual 600/L (293 batches at 600)
    923 => [
        'buy' => 600,
        'sale' => 600.00,
        'reason' => 'Sheet (GOPD #8, 5th #6): Missing price row; 5th sheet actual 600/L (batches 600)',
    ],
    // 5th sheet #4: Inj Hexopack (Bottle) — EMR missing price; 5th sheet actual 25,000/bottle
    944 => [
        'buy' => 25000,
        'sale' => 25000.00,
        'reason' => 'Sheet (5th #4): Inj Hexopack missing price row; 5th sheet actual 25,000/bottle',
    ],
    // 5th sheet #5: On Point strips x50 (Strip, Tin=50) — EMR missing price; 8,200 per 50 strips = 164/Strip
    831 => [
        'buy' => 164,
        'sale' => 164.00,
        'reason' => 'Sheet (5th #5): On Point strips x50 missing price; actual 8,200/50 strips = 164/Strip (recent batches 164)',
    ],
    // 5th sheet #9: Detergent (Piece, Box=10) — EMR 1,430 -> actual 1,572/pack
    527 => [
        'buy' => 1572,
        'sale' => 1572.00,
        'reason' => 'Sheet (5th #9): Detergent EMR 1,430 -> actual 1,572/pack (matches cost 1,572)',
    ],
    // Pharmacy #18: Coartem Adult (Tablet, Pack=120) — EMR 84,000 (700*120) vs Tally Cd 9,900 (82.50*120); 700 was 6-tab dose pack
    749 => [
        'buy' => 83,
        'sale' => 116.67,
        'reason' => 'Sheet (Pharmacy #18): 6-tablet dose-pack price 700 stored as 1-tablet price (700 / 6 = 116.67/tab)',
    ],
    // Pharmacy #20: Ulsakit (Tablet, Pack=42) — EMR 436,800 (10,400*42) vs Tally Cd 7,500 (178.57*42)
    791 => [
        'buy' => 179,
        'sale' => 247.62,
        'reason' => 'Sheet (Pharmacy #20): Pack-of-42 price 10,400 stored as 1-tablet price (10,400 / 42 = 247.62/tab)',
    ],
    // Image 4 #1 ("4 items"): Ibuprofen 400mg (Tablet, Pack=10) — buy=150 (pack of 10) while sale=20/tab
    807 => [
        'buy' => 15,
        'sale' => 20.00,
        'reason' => 'Sheet (Img4 #1): Pack-of-10 buy price 150 stored as 1-tablet buy price (150 / 10 = 15); sale 20/tab kept',
    ],
    // Image 4 #4 ("4 items"): Spirit Container (Piece, Box=10) — sale 80 below buy 100
    585 => [
        'buy' => 100,
        'sale' => 130.00,
        'reason' => 'Sheet (Img4 #4): Sale 80 was below buy 100; corrected to 130 (+30%)',
    ],
];

/**
 * Verified catalog-wide sibling corrections (identical pack-as-unit pattern,
 * verified against stock_batches unit costs and product_packagings).
 */
$siblingPackUnitCorrections = [
    // Cannulas (Piece, Pack=50) — siblings of #509
    508 => ['buy' => 140, 'sale' => 140.00, 'reason' => 'Sibling of #509: Pack-of-50 price 7,000 / 50'],
    510 => ['buy' => 114, 'sale' => 136.00, 'reason' => 'Sibling of #509: Pack-of-50 price 6,800 / 50'],
    511 => ['buy' => 114, 'sale' => 130.00, 'reason' => 'Sibling of #509: Pack-of-50 price 6,500 / 50'],
    512 => ['buy' => 114, 'sale' => 130.00, 'reason' => 'Sibling of #509: Pack-of-50 price 6,500 / 50'],

    // Surgical Gloves (Pair, Pack=50) — siblings of #592
    593 => ['buy' => 280, 'sale' => 280.00, 'reason' => 'Sibling of #592: Pack-of-50 price 13,000 / 50 = 260 (floored to buy 280)'],
    594 => ['buy' => 226, 'sale' => 240.00, 'reason' => 'Sibling of #592: Pack-of-50 price 12,000 / 50'],

    // Vicryl Sutures (Piece, Pack=12) — siblings of #602
    599 => ['buy' => 2333, 'sale' => 2333.33, 'reason' => 'Sibling of #602: Box-of-12 price 28,000 / 12'],
    600 => ['buy' => 2208, 'sale' => 2375.00, 'reason' => 'Sibling of #602: Box-of-12 price 28,500 / 12'],
    601 => ['buy' => 2458, 'sale' => 2458.00, 'reason' => 'Sibling of #602: Box-of-12 price 28,500 / 12 = 2,375 (floored to buy 2,458)'],
    603 => ['buy' => 2208, 'sale' => 2208.00, 'reason' => 'Sibling of #602: Box-of-12 price 25,500 / 12 = 2,125 (floored to buy 2,208)'],

    // Nylon Sutures (Piece, Pack/Box=12)
    553 => ['buy' => 1417, 'sale' => 1417.00, 'reason' => 'Suture sibling: Box-of-12 price 16,000 / 12 = 1,333.33 (floored to buy 1,417)'],
    554 => ['buy' => 1542, 'sale' => 1542.00, 'reason' => 'Suture sibling: Box-of-12 price 16,200 / 12 = 1,350 (floored to buy 1,542)'],
    555 => ['buy' => 1417, 'sale' => 1417.00, 'reason' => 'Suture sibling: Box-of-12 price 16,000 / 12 = 1,333.33 (floored to buy 1,417)'],
    556 => ['buy' => 1417, 'sale' => 1417.00, 'reason' => 'Suture sibling: Box-of-12 price 16,400 / 12 = 1,366.67 (floored to buy 1,417)'],
    557 => ['buy' => 1317, 'sale' => 1366.67, 'reason' => 'Suture sibling: Box-of-12 price 16,400 / 12'],
    558 => ['buy' => 335, 'sale' => 590.33, 'reason' => 'Suture sibling: Box-of-12 price 7,084 / 12'],

    // Other verified consumables / drugs with pack price stored as unit price
    258 => ['buy' => 633, 'sale' => 758.33, 'reason' => 'Pack-of-6 price 4,550 / 6 (batches 633-700/tab)'],
    428 => ['buy' => 450, 'sale' => 549.33, 'reason' => 'Tin-of-30 price 16,480 / 30 (batches 450-467/tab)'],
    476 => ['buy' => 483, 'sale' => 520.00, 'reason' => 'Pack-of-30 price 15,600 / 30 (batches 467-483/cap)'],
    513 => ['buy' => 550, 'sale' => 600.00, 'reason' => 'Pack-of-10 price 6,000 / 10 (batches 540-550/pc)'],
    514 => ['buy' => 550, 'sale' => 600.00, 'reason' => 'Pack-of-10 price 6,000 / 10 (batches 545-600/pc)'],
    529 => ['buy' => 2, 'sale' => 2.00, 'reason' => 'Pack-of-100 price 200 / 100 (batches 2/pc)'],
    538 => ['buy' => 16, 'sale' => 24.00, 'reason' => 'Pack-of-100 price 2,400 / 100 (batches 16/pc)'],
    539 => ['buy' => 108, 'sale' => 133.33, 'reason' => 'Pack-of-12 price 1,600 / 12 (batches 108.33/roll)'],
    540 => ['buy' => 142, 'sale' => 158.33, 'reason' => 'Pack-of-12 price 1,900 / 12 (batches 141.67/roll)'],
    561 => ['buy' => 20, 'sale' => 24.00, 'reason' => 'Pack-of-100 price 2,400 / 100 (batches 18-24/pc)'],
    578 => ['buy' => 190, 'sale' => 230.00, 'reason' => 'Pack-of-10 price 2,300 / 10 (batches 190-230/pc)'],
    579 => ['buy' => 18, 'sale' => 20.00, 'reason' => 'Pack-of-100 price 2,000 / 100 (batches 18-20/pc)'],
    588 => ['buy' => 44, 'sale' => 53.00, 'reason' => 'Pack-of-100 price 5,300 / 100 (batches 44/pc)'],
    589 => ['buy' => 52, 'sale' => 52.00, 'reason' => 'Pack-of-100 buy & sale 5,200 / 100'],
    591 => ['buy' => 50, 'sale' => 55.00, 'reason' => 'Pack-of-100 price 5,500 / 100 (batches 50-55/pc)'],
    596 => ['buy' => 285, 'sale' => 430.00, 'reason' => 'Pack-of-10 price 4,300 / 10 (batches 285-400/bag)'],
    612 => ['buy' => 1280, 'sale' => 1400.00, 'reason' => 'Pack-of-5 price 7,000 / 5 (batches 1,280/bag)'],
    615 => ['buy' => 78, 'sale' => 150.00, 'reason' => 'Pack-of-100 price 15,000 / 100 (batches 78-80/strip)'],
    622 => ['buy' => 150, 'sale' => 150.00, 'reason' => 'Pack-of-12 price 1,750 / 12 = 145.83 (floored to buy 150)'],
    638 => ['buy' => 60, 'sale' => 70.00, 'reason' => 'Pack-of-50 price 3,500 / 50 (batches 58-60/pc)'],
    639 => ['buy' => 58, 'sale' => 60.00, 'reason' => 'Pack-of-100 price 6,000 / 100 (batches 57-60/pc)'],
    640 => ['buy' => 60, 'sale' => 63.00, 'reason' => 'Pack-of-100 price 6,300 / 100 (batches 55-60/pc)'],
    641 => ['buy' => 70, 'sale' => 70.00, 'reason' => 'Pack-of-100 price 7,000 / 100 (batches 70/pc)'],
    643 => ['buy' => 13, 'sale' => 13.00, 'reason' => 'Pack-of-100 price 1,000 / 100 = 10 (floored to buy 13)'],
    645 => ['buy' => 70, 'sale' => 75.00, 'reason' => 'Pack-of-100 price 7,500 / 100 (batches 70-75/pc)'],
    741 => ['buy' => 142, 'sale' => 216.67, 'reason' => 'Pack-of-6 price 1,300 / 6 (batches 108-142/pessary)'],
    915 => ['buy' => 500, 'sale' => 1140.00, 'reason' => 'Pack-of-10 price 11,400 / 10 (batches 500-1,000/ampoule)'],
    1056 => ['buy' => 16, 'sale' => 25.00, 'reason' => 'Pack-of-28 price 700 / 28 (batches 16.07/tab)'],
];

/**
 * Packaging / base-unit fixes exposed by the sheets (e.g. Aquatears eye drop wrongly classified as Tablet x30).
 */
$unitPackagingFixes = [
    32 => [
        'base_unit_name' => 'Bottle',
        'bulk_name' => 'Pack',
        'bulk_qty' => 10.0,
        'reason' => 'Sheet (Pharmacy #2): Aquatears is an eye drop Bottle (Pack=10), not Tablet (Pack=30)',
    ],
    561 => [
        'base_unit_name' => 'Piece',
        'bulk_name' => 'Pack',
        'bulk_qty' => 100.0,
        'reason' => 'Nurses Cap base unit is Piece (Pack=100), not Capsule',
    ],
];

$corrections = [];
foreach ($sheetCorrections as $pid => $spec) {
    $spec['scope'] = 'SHEET';
    $corrections[$pid] = $spec;
}
if (!$sheetsOnly) {
    foreach ($siblingPackUnitCorrections as $pid => $spec) {
        if (!isset($corrections[$pid])) {
            $spec['scope'] = 'SIBLING';
            $corrections[$pid] = $spec;
        }
    }
}

$reportRows = [];
$updatedPrices = 0;
$createdPrices = 0;
$updatedStorePrices = 0;
$updatedTariffs = 0;
$updatedUnits = 0;
$skippedMissing = 0;

$runner = function () use (
    $corrections,
    $unitPackagingFixes,
    $isApply,
    &$reportRows,
    &$updatedPrices,
    &$createdPrices,
    &$updatedStorePrices,
    &$updatedTariffs,
    &$updatedUnits,
    &$skippedMissing
) {
    foreach ($corrections as $productId => $spec) {
        $product = Product::withoutGlobalScope('active')->find($productId);
        if (!$product) {
            $skippedMissing++;
            echo "[SKIP] Product #{$productId} not found.\n";
            continue;
        }

        $price = Price::where('product_id', $productId)->first();
        $oldBuy = $price ? (int) $price->pr_buy_price : null;
        $oldSale = $price ? (float) $price->current_sale_price : null;
        $newBuy = $spec['buy'] !== null ? (int) $spec['buy'] : ($oldBuy ?? 0);
        $newSale = round((float) $spec['sale'], 2);

        $storePrices = StoreProductPrice::where('product_id', $productId)->get();
        $tariffs = HmoTariff::where('product_id', $productId)->whereNull('service_id')->get();

        // Count how many tariffs actually change (active tariffs with total > 0, or missing-price items)
        $tariffChangeCount = 0;
        foreach ($tariffs as $t) {
            $tTotal = (float) $t->claims_amount + (float) $t->payable_amount;
            if ($tTotal > 0 || $price === null) {
                $tariffChangeCount++;
            }
        }

        $storeChangeCount = $storePrices->count();

        $reportRows[] = [
            'scope' => $spec['scope'],
            'product_id' => $productId,
            'product_name' => $product->product_name,
            'base_unit' => $product->base_unit_name,
            'old_buy' => $oldBuy ?? 'NULL',
            'new_buy' => $newBuy,
            'old_sale' => $oldSale ?? 'NULL',
            'new_sale' => $newSale,
            'tariffs_updated' => $tariffChangeCount,
            'store_prices_updated' => $storeChangeCount,
            'reason' => $spec['reason'],
        ];

        echo sprintf(
            "[%-7s] #%-4d %-36s | buy: %-6s -> %-6s | sale: %-8s -> %-8s | tariffs=%d store=%d\n",
            $spec['scope'],
            $productId,
            substr($product->product_name, 0, 36),
            $oldBuy ?? 'NULL',
            $newBuy,
            $oldSale ?? 'NULL',
            number_format($newSale, 2, '.', ''),
            $tariffChangeCount,
            $storeChangeCount
        );

        if (!$isApply) {
            if ($price) {
                $updatedPrices++;
            } else {
                $createdPrices++;
            }
            $updatedStorePrices += $storeChangeCount;
            $updatedTariffs += $tariffChangeCount;
            continue;
        }

        // 1. Update or create Price via Eloquent (fires PriceObserver::created when new)
        $now = now()->toDateString();
        if ($price) {
            $price->pr_buy_price = $newBuy;
            $price->initial_sale_price = (int) round($newSale);
            $price->current_sale_price = $newSale;
            $price->current_sale_date = $now;
            if ((int) $price->half_price > 0) {
                $price->half_price = (int) round($newSale / 2);
            }
            if ((int) $price->pieces_price > 0 && $oldSale && $oldSale > 0) {
                $price->pieces_price = (int) round((int) $price->pieces_price * ($newSale / $oldSale));
            }
            $price->status = 1;
            $price->save();
            $updatedPrices++;
        } else {
            Price::create([
                'product_id' => $productId,
                'pr_buy_price' => $newBuy,
                'initial_sale_price' => (int) round($newSale),
                'initial_sale_date' => $now,
                'current_sale_price' => $newSale,
                'current_sale_date' => $now,
                'half_price' => 0,
                'pieces_price' => 0,
                'pieces_max_discount' => 0,
                'max_discount' => 0,
                'status' => 1,
            ]);
            if ((int) $product->price_assign !== 1) {
                $product->price_assign = 1;
                $product->save();
            }
            $createdPrices++;
        }

        // 2. Update store_product_prices proportionally (if any overrides exist)
        foreach ($storePrices as $spp) {
            if ($oldSale && $oldSale > 0) {
                $spp->sale_price = round((float) $spp->sale_price * ($newSale / $oldSale), 2);
            } else {
                $spp->sale_price = $newSale;
            }
            $spp->save();
            $updatedStorePrices++;
        }

        // 3. Update hmo_tariffs preserving each HMO's claims/payable ratio
        if ($price !== null) {
            foreach ($tariffs as $tariff) {
                $oldClaims = (float) $tariff->claims_amount;
                $oldPayable = (float) $tariff->payable_amount;
                $oldTotal = $oldClaims + $oldPayable;
                if ($oldTotal <= 0) {
                    continue;
                }
                $claimsRatio = $oldClaims / $oldTotal;
                $newClaims = round($newSale * $claimsRatio, 2);
                $newPayable = round($newSale - $newClaims, 2);
                $tariff->claims_amount = $newClaims;
                $tariff->payable_amount = $newPayable;
                $tariff->save();
                $updatedTariffs++;
            }
        } else {
            // For newly priced products (e.g. #923 JIK), PriceObserver::created already populated
            // zero-payable rows; ensure every tariff row reflects the new sale price if still 0/0.
            $freshTariffs = HmoTariff::where('product_id', $productId)->whereNull('service_id')->get();
            foreach ($freshTariffs as $tariff) {
                $tTotal = (float) $tariff->claims_amount + (float) $tariff->payable_amount;
                if ($tTotal <= 0) {
                    $tariff->payable_amount = $newSale;
                    $tariff->save();
                    $updatedTariffs++;
                }
            }
        }
    }

    // 4. Unit & packaging fixes exposed by the sheets
    foreach ($unitPackagingFixes as $productId => $fix) {
        $product = Product::withoutGlobalScope('active')->find($productId);
        if (!$product) {
            continue;
        }
        $updatedUnits++;
        echo sprintf(
            "[UNIT   ] #%-4d %-36s | unit: %s -> %s | bulk: %s=%s\n",
            $productId,
            substr($product->product_name, 0, 36),
            $product->base_unit_name,
            $fix['base_unit_name'],
            $fix['bulk_name'],
            $fix['bulk_qty']
        );
        if (!$isApply) {
            continue;
        }

        $product->base_unit_name = $fix['base_unit_name'];
        $product->save();

        $basePkg = ProductPackaging::where('product_id', $productId)
            ->where('base_unit_qty', 1)
            ->first();
        if ($basePkg) {
            $basePkg->name = $fix['base_unit_name'];
            $basePkg->save();
        }
        $bulkPkg = ProductPackaging::where('product_id', $productId)
            ->where('base_unit_qty', '>', 1)
            ->orderBy('level')
            ->first();
        if ($bulkPkg) {
            $bulkPkg->name = $fix['bulk_name'];
            $bulkPkg->description = "Bulk unit ({$fix['bulk_qty']} {$fix['base_unit_name']}s)";
            $bulkPkg->units_in_parent = $fix['bulk_qty'];
            $bulkPkg->base_unit_qty = $fix['bulk_qty'];
            $bulkPkg->save();
        }
    }
};

if ($isApply) {
    DB::transaction($runner);
} else {
    $runner();
}

echo "\nSummary:\n";
echo "  - Existing prices updated:    {$updatedPrices}\n";
echo "  - Missing prices created:     {$createdPrices}\n";
echo "  - Store overrides updated:    {$updatedStorePrices}\n";
echo "  - HMO tariffs updated:        {$updatedTariffs}\n";
echo "  - Unit/packaging fixes:       {$updatedUnits}\n";
echo "  - Skipped/missing products:   {$skippedMissing}\n";

if ($exportPath) {
    $fullPath = str_starts_with($exportPath, '/') ? $exportPath : base_path($exportPath);
    @mkdir(dirname($fullPath), 0777, true);
    $fp = fopen($fullPath, 'w');
    fputcsv($fp, ['scope', 'product_id', 'product_name', 'base_unit', 'old_buy', 'new_buy', 'old_sale', 'new_sale', 'tariffs_updated', 'store_prices_updated', 'reason']);
    foreach ($reportRows as $row) {
        fputcsv($fp, array_values($row));
    }
    fclose($fp);
    echo "\nExported audit report to: {$fullPath}\n";
}
