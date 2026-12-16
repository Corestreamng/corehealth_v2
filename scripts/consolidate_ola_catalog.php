<?php

/**
 * CoreHealth v2 - Product Catalog Deduplication, Consumable Classification & Packaging Standardization
 *
 * Usage:
 *   php scripts/consolidate_ola_catalog.php [--dry-run] [--db=_corehealth_db_v2_ola] [--export=storage/app/ola_catalog_consolidation.csv]
 *   php scripts/consolidate_ola_catalog.php --apply [--db=_corehealth_db_v2_ola] [--export=storage/app/ola_catalog_consolidation.csv]
 */

require_once __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

$options = getopt('', ['dry-run', 'apply', 'db::', 'database::', 'export::', 'help']);

if (isset($options['help'])) {
    echo "Usage: php scripts/consolidate_ola_catalog.php [options]\n";
    echo "  --dry-run        Simulate and print summary without modifying DB (default)\n";
    echo "  --apply          Execute all merges, reclassifications, and packaging updates in a DB transaction\n";
    echo "  --db=NAME        Target database name (default: _corehealth_db_v2_ola)\n";
    echo "  --export=PATH    Write CSV audit report (optional)\n";
    exit(0);
}

$isApply = isset($options['apply']) && !isset($options['dry-run']);
$targetDb = $options['db'] ?? ($options['database'] ?? (env('DB_DATABASE') ?: '_corehealth_db_v2_ola'));
$exportPath = $options['export'] ?? null;

Config::set('database.connections.mysql.database', $targetDb);
DB::purge('mysql');
DB::reconnect('mysql');

echo "========================================================================\n";
echo '  CoreHealth Catalog Consolidation | Mode: ' . ($isApply ? 'APPLY (LIVE)' : 'DRY-RUN') . "\n";
echo "  Target DB: {$targetDb}\n";
echo "========================================================================\n\n";

/**
 * Curated duplicate clusters: canonical winner_id => [duplicate_id, ...]
 */
$duplicateClusters = [
    // Syringes & Needles
    314 => [939, 689, 501],
    315 => [690, 502],
    316 => [500, 938],
    313 => [499, 654],
    643 => [686],

    // NG Tubes
    547 => [1052],
    548 => [1057],
    549 => [876],
    1053 => [1096, 1054, 1055],
    552 => [1049],

    // Cannulas
    508 => [932],
    511 => [929],
    509 => [931],
    512 => [928],
    510 => [930],

    // Catheters
    513 => [933],
    514 => [934],

    // Gloves
    593 => [1111],
    592 => [937],
    594 => [936],
    530 => [676, 1113],
    544 => [675, 1100, 1163, 1099, 655],

    // Dressings, Bags, Tubes, Surgical & Lab Supplies
    130 => [663, 907],
    221 => [985, 687, 1083, 767],
    596 => [679, 935],
    1174 => [1029],
    586 => [665],
    674 => [507, 925],
    984 => [669],
    595 => [716, 452],
    597 => [692],
    714 => [1110],
    1157 => [1173],
    612 => [678],
    867 => [868, 869, 870, 871, 872],
    858 => [859, 860, 861],
    863 => [864],
    1043 => [1042],
    653 => [658],
    827 => [828],
    918 => [919, 920],
    947 => [948],
    1156 => [1159],
    821 => [822, 823, 824],
    816 => [817],

    // Fluids & Injections
    489 => [795],
    718 => [8],
    895 => [896],
    730 => [30],
    731 => [36],
    853 => [34],
    739 => [83],
    101 => [745],
    747 => [107],
    808 => [114, 491],
    753 => [156],
    756 => [164],
    759 => [177],
    761 => [181],
    493 => [796],
    915 => [916, 917, 211],
    878 => [879, 880, 881, 882, 922],
    1036 => [203, 763, 986, 989],
    230 => [769],
    890 => [891],
    905 => [906],
    783 => [344],
    780 => [335],
    703 => [1102, 340],
    361 => [884, 885, 886, 887],
    898 => [899],
    902 => [903, 904],
    790 => [443],
    793 => [454],
    794 => [455],
    908 => [909, 910, 911, 874],

    // Tablets, Capsules, Syrups, Creams & Drops
    719 => [10],
    720 => [13],
    1082 => [1077],
    736 => [57],
    723 => [20],
    721 => [18],
    722 => [19],
    724 => [21],
    725 => [22],
    726 => [25],
    27 => [727],
    729 => [29],
    728 => [28],
    734 => [46],
    732 => [39],
    733 => [40],
    738 => [71],
    744 => [91],
    79 => [1161],
    740 => [84],
    741 => [88],
    742 => [89],
    743 => [90, 405],
    746 => [851, 106],
    701 => [140, 924],
    139 => [1114],
    748 => [118],
    749 => [124, 1097],
    750 => [125, 1149],
    751 => [129],
    171 => [377],
    174 => [376],
    758 => [172],
    170 => [147],
    752 => [148],
    754 => [160],
    162 => [755],
    168 => [67, 802],
    167 => [757, 1112, 210],
    760 => [179, 1081, 1152, 1129],
    182 => [1178],
    187 => [605],
    189 => [1150],
    969 => [970],
    762 => [197],
    1115 => [813],
    765 => [209],
    764 => [1146, 204, 205, 987, 990],
    766 => [215, 606],
    604 => [234],
    807 => [806],
    770 => [254],
    278 => [1059],
    263 => [771, 414],
    1056 => [805],
    772 => [273],
    773 => [274],
    774 => [275],
    775 => [287],
    309 => [1179],
    1070 => [1182],
    291 => [1127],
    293 => [958, 1065, 1104, 704],
    1105 => [705],
    776 => [297],
    778 => [326],
    325 => [777],
    657 => [332, 852, 978],
    781 => [336],
    782 => [337],
    347 => [1075, 659, 995],
    375 => [1073],
    785 => [373],
    371 => [1166],
    786 => [374],
    784 => [370],
    1122 => [1078],
    787 => [417],
    329 => [779],
    442 => [789, 1126],
    788 => [441],
    791 => [451],
    1162 => [1080, 1160],
    792 => [453],
    468 => [1091],
    471 => [914],
    476 => [1087],
    478 => [1137],
];

$winnerRenameFixes = [
    27 => 'ANATE BELOW 1 YEAR',
    827 => 'COMBI 2',
    101 => 'CEFTRIAXONE SULBACTAM 1.5G',
    263 => 'LEVETIRACETAM 500MG (SUVITRA)',
    597 => 'UMBILICAL CORD CLAMP',
];

function classifyProductType(string $name, string $category, string $currentType): string
{
    $n = strtoupper($name);
    $c = strtoupper($category);

    // Utility items (containers, janitorial, stationery)
    if (preg_match('/\b(SPIRIT CONTAINER|BIN LINER|BAR SOAP|DETERGENT|SANITIZER DISPENSER|CHART FORM|COMPOUNDING LABEL|SPIRIT LABEL|HYPO |HYPO$|JIK|IZAL)\b/', $n)) {
        return 'utility';
    }

    // Explicit drugs that may sit in Surgicals/Anticeptics/Infusion categories
    if (preg_match('/\b(INJECTION|INJ\b|EYEDROP|EYE DROP|GUTT|OINT|CREAM|GEL|TABLET|TAB\b|CAPSULE|CAP\b|SYRUP|SUSP|INFUSION|DEXTROSE|SALINE|MANITOL|RINGERS|DARROWS|WATER FOR INJECTION|HALOTHANE|HALOTHEN|ISOFLURANE|ISOFLORANE|PROPOFOL|KETAMINE|THIOPENTONE|STP |MARCAIN|MARCANE|ZYLOCAIN|XYLOCAIN|LINDOCANE|ADRENALINE|ATROPINE|EPHEDRINE|NEOSTIGMINE|SUXAMETHONIUM|SCOLIN|PANCRONIUM|GLYCOPYRROLATE|MITOMYCIN|OXYTOCIN|PITOCIN|ERGOT|ERGOTMETRINE|MISOPROSTOL|HYDROGEN PEROXIDE|IODINE|POVIDONE|EUSOL|G\.V PAINT|CHLOHEXIDINE|CHLORHEXIDINE|HAND SANITIZER|HANDSANITIZER|HAND WASH|VACCINE|IMMUNOGLOBIN|IMMUNOGLOBULIN|ANTI SNAKE|ANTI- RABIES|SOLUBLE INSULIN|LANTUS)\b/', $n)) {
        // Keep genuine surgical/lab tubes/syringes/gloves/needles/drapes/blades/sutures/strips as consumable
        if (!preg_match('/\b(SYRINGE|NEEDLE|CANULAR|CATHETER|NG TUBE|N\.G TUBE|GLOVE|GAUZE|COTTON|BANDAGE|PLASTER|SUTURE|VICRYL|NYLON|CHROMIC|PROLENE|BLADE|LANCET|VACUTAINER|STRIPS?|RGT|SCANING GEL|SCANNING GEL|K- Y JELLY)\b/', $n)) {
            return 'drug';
        }
    }

    if (in_array($c, ['SURGICALS', 'SURGICALS-CONSUMABLES', 'SURGICALS-SURGICAL', 'SURGICAL-SURGICAL', 'LABORATORY', 'TABLET-CONSUMABLE'], true)) {
        return 'consumable';
    }

    if (preg_match('/\b(SYRINGE|NEEDLE|CANULAR|CATHETER|N\.G TUBE|NG TUBE|FEEDING TUBE|FLATUS TUBE|CHEST TUBE|SUCTION TUBE|GLOVE|GAUZE|COTTON WOOL|BANDAGE|PLASTER|SOFRATULLE|SUTURE|VICRYL|NYLON|CHROMIC|PROLENE|BLADE|LANCET|VACUTAINER|SPECULUM|CORD CLAMP|CORD LIGATURE|CORD THREAD|URINE BAG|URINE BOTTLE|SOLUSET|GIVING SET|BLOOD BAG|SWAB|SLIDE|STRIP|RGT\b|REAGENT|COBAS|ERBA|MINDRAY|BIOTIME|UNDERPAD|UNDER PAD|DRAPE|FACE MASK|NASAL .*PRONG|AIRWAY|E\.T\.T|E\.T,T|ELECTRODE|ECG PAP|X- RAY FILM|SCANNING PAPER|SCANING GEL|THERMOMETER|PULSE OXIMETER|BULB|SPIGOT|SPATULAR|BIJOU|BOJOU|UNIVERSAL CONTAINER|CUVETTE|MICROCUVETT|PETRI DISH|PIPETTE|FILTER PAPER|FILTER SET|CAPILLARY TUBE|ESR TUBE|CRYOVIAL|CONDOM|CERVICAL BRUSH|KLIVE LOOP|NURSES CAP|BOOTS|SHOE COVER|PLASTIBELL|POLYTHENE|DISPENSING ENVELOPE|AUTOCLAVE TAPE|AUTOCLAVED PAD|GAMGEE|GYPSONA|SKIN TRACTION|ABDO PACK|ABDOMINAL PACK|PILL CUTTER|HUMIDIFIER|VAYU CPAP|KARMA SYRINGE|TEST TUBE|AGAR|BUFFER SALT|IMMERSION OIL|CALIBRATION|PRECICONTROL|DILUENT|LYSE|DEPROTEINIZER|PROTHROMBIN|APTT|WIDAL|VDRL|MANTOUX|HALOGEN LAMP|MICROSCOPE BULB|ROTOR|PROBE|SENSITIVITY|ACETATE PAPER|METHANOL|EVALUATION|EVA WATER|LUBRICANT|K- Y JELLY)\b/', $n)) {
        return 'consumable';
    }

    return $currentType === 'consumable' ? 'consumable' : 'drug';
}

function normalizeUnitName(?string $raw): ?string
{
    $s = trim((string) $raw);
    if ($s === '' || $s === '1') {
        return null;
    }
    $u = strtoupper($s);
    $map = [
        'PIECE' => 'Piece',
        'PIECES' => 'Piece',
        'PC' => 'Piece',
        'PCS' => 'Piece',
        'SURGICAL' => 'Piece',
        'LABORATORY' => 'Piece',
        'ANTICEPTICS' => 'Bottle',
        'TABLET' => 'Tablet',
        'TABLETS' => 'Tablet',
        'TAB' => 'Tablet',
        'CAPSULE' => 'Capsule',
        'CAPSULES' => 'Capsule',
        'CAP' => 'Capsule',
        'VIAL' => 'Vial',
        'VIALS' => 'Vial',
        'VAIL' => 'Vial',
        'AMPOULE' => 'Ampoule',
        'AMPOULES' => 'Ampoule',
        'BOTTLE' => 'Bottle',
        'BOTTLES' => 'Bottle',
        'BOT' => 'Bottle',
        'SYRUP' => 'Bottle',
        'EYE DROP' => 'Bottle',
        'INFUSION' => 'Bag',
        'INFUSIONS' => 'Bag',
        'TUBE' => 'Tube',
        'TUBES' => 'Tube',
        'SACHET' => 'Sachet',
        'SACHETS' => 'Sachet',
        'ROLL' => 'Roll',
        'ROLLS' => 'Roll',
        'PAIR' => 'Pair',
        'PAIRS' => 'Pair',
        'STRIP' => 'Strip',
        'STRIPS' => 'Strip',
        'LITER' => 'Litre',
        'LITRE' => 'Litre',
        'LITRES' => 'Litre',
        'PACK' => 'Pack',
        'PACKS' => 'Pack',
        'PA' => 'Pack',
        'BOX' => 'Box',
        'BOXES' => 'Box',
        'CARTON' => 'Carton',
        'TIN' => 'Tin',
        'GALLON' => 'Gallon',
        'CREAM' => 'Tube',
        'INJECTIBLES' => 'Vial',
        'PEN' => 'Pen',
        'PER MIN' => 'Minute',
        'ML' => 'Ml',
    ];
    return $map[$u] ?? ucfirst(strtolower($s));
}

function inferBaseUnit(string $name, string $category, string $currentBase, string $productType): string
{
    $n = strtoupper($name);
    $c = strtoupper($category);
    $cur = normalizeUnitName($currentBase);

    if (preg_match('/\b(SYRINGE|NEEDLE|CANULAR|CATHETER|NG TUBE|N\.G TUBE|BLADE|SUTURE|VICRYL|NYLON|CHROMIC|PROLENE|GIVING SET|SOLUSET|SPECULUM|CORD CLAMP|THERMOMETER|OXIMETER|UNDERPAD|UNDER PAD|MASK|DRAPE|PRONG|AIRWAY|E\.T\.T|E\.T,T|SLIDE|TUBE|CONTAINER|BRUSH|LAMP|BULB|CUVETTE|PIPETTE|POLYTHENE|ENVELOPE|PLASTIBELL|SPIGOT|SPATULAR|LABEL|DISPENSER)\b/', $n)) {
        return 'Piece';
    }
        if (preg_match('/\b(GLOVE|BOOT|SHOE COVER)S?\b/', $n)) {
        return 'Pair';
    }
    if (preg_match('/\b(GAUZE|COTTON WOOL|BANDAGE|PLASTER|AUTOCLAVE TAPE|SCANNING PAPER|ECG PAP)\b/', $n) && !str_contains($n, 'PLASTER STRIP') && !str_contains($n, 'PIECE')) {
        return 'Roll';
    }
    if (preg_match('/\b(DEXTROSE|SALINE|MANITOL|RINGERS|DARROWS)\b/', $n) && !str_contains($n, 'EYEDROP') && !str_contains($n, 'EYE DROP') && !str_contains($n, 'GUTT')) {
        return 'Bag';
    }
    if (preg_match('/\b(BLOOD BAG|URINE BAG)\b/', $n)) {
        return 'Bag';
    }
    if (preg_match('/\b(OINTMENT|OINT|CREAM|GEL|JELLY)\b/', $n)) {
        return 'Tube';
    }
    if (preg_match('/\b(EYEDROP|EYE DROP|EAR DROP|GUTT|SYRUP|SYR\.?|SUSP|SUSPENSION|ELIXIR|LOTION|SOLUTION|TONIC|PARAFFIN|DROP|HALOTHANE|HALOTHEN|ISOFLURANE|ISOFLORANE|SPIRIT|PEROXIDE|IODINE|POVIDONE|SAVLON|SANITIZER|HAND WASH|EUSOL|G\.V PAINT|METHANOL|DILUENT|LYSE|URINE BOTTLE|BIJOU|BOJOU|UNIVERSAL CONTAINER)\b/', $n)) {
        if (str_contains($n, 'LITRE') || $cur === 'Litre') {
            return 'Litre';
        }
        return 'Bottle';
    }
    if (preg_match('/\b(SUPP\.?|PESSAR)\b/', $n)) {
        return 'Suppository';
    }
    if (preg_match('/\b(INHALER|INHLAER)\b/', $n)) {
        return 'Inhaler';
    }
    if (preg_match('/\b(AMP|AMPOULE)\b/', $n) || $cur === 'Ampoule') {
        return 'Ampoule';
    }
    if (preg_match('/\b(VIAL|CEFT|CEFOTAXIME|CEFUROXIME INJ|AUGMENTIN 1\.2|MEROPENEM|VACCINE|INSULIN|LANTUS|PROPOFOL|KETAMINE|THIOPENTONE)\b/', $n) || $cur === 'Vial') {
        return 'Vial';
    }
    if (preg_match('/\b(CAP|CAPS|CAPSULE)\b/', $n) || str_starts_with($c, 'CAPSULE') || $cur === 'Capsule') {
        return 'Capsule';
    }
    if (preg_match('/\b(TAB|TABLET|LOZ)\b/', $n) || str_starts_with($c, 'TABLET') || $cur === 'Tablet') {
        if ($productType === 'consumable') {
            return 'Piece';
        }
        return 'Tablet';
    }
    if (preg_match('/\b(STRIP|STRIPS)\b/', $n) || $cur === 'Strip') {
        return 'Strip';
    }
    if (preg_match('/\b(SACHET|ORS)\b/', $n) || $cur === 'Sachet') {
        return 'Sachet';
    }
    if (preg_match('/\b(SYRINGE|NEEDLE|CANULAR|CATHETER|NG TUBE|N\.G TUBE|BLADE|SUTURE|VICRYL|NYLON|CHROMIC|PROLENE|GIVING SET|SOLUSET|SPECULUM|CORD CLAMP|THERMOMETER|OXIMETER|UNDERPAD|UNDER PAD|MASK|DRAPE|PRONG|AIRWAY|E\.T\.T|E\.T,T|SLIDE|TUBE|CONTAINER|BRUSH|LAMP|BULB|CUVETTE|PIPETTE|POLYTHENE|ENVELOPE|PLASTIBELL|SPIGOT|SPATULAR)\b/', $n)) {
        return 'Piece';
    }
    if (preg_match('/\b(RGT|REAGENT|KIT|BIOTIME|ABON|COMBI|CARTRIDGE|CALIBRATION|PRECICONTROL|WIDAL|VDRL|MANTOUX)\b/', $n)) {
        return 'Kit';
    }
    if ($cur && !in_array($cur, ['Pack', 'Box', 'Carton', 'Tin', 'Gallon'], true)) {
        return $cur;
    }
    return $productType === 'drug' ? 'Tablet' : 'Piece';
}

function inferDefaultBulk(string $name, string $baseUnit, string $productType): array
{
    $n = strtoupper($name);
    if ($baseUnit === 'Bag' && preg_match('/\b(DEXTROSE|SALINE|MANITOL|RINGERS|DARROWS)\b/', $n)) {
        return ['Carton', 20.0];
    }
    if ($baseUnit === 'Pair' && str_contains($n, 'SURGICAL GLOVE')) {
        return ['Box', 50.0];
    }
    if ($baseUnit === 'Pair' && str_contains($n, 'GLOVE')) {
        return ['Box', 100.0];
    }
    if (preg_match('/\b(SYRINGE|NEEDLE|LANCET|VACUTAINER|SLIDE|POLYTHENE|ENVELOPE)\b/', $n)) {
        return ['Pack', 100.0];
    }
    if (preg_match('/\b(VICRYL|NYLON|CHROMIC|PROLENE|SUTURE)\b/', $n)) {
        return ['Box', 12.0];
    }
    if (in_array($baseUnit, ['Tablet', 'Capsule'], true)) {
        return ['Pack', 30.0];
    }
    if (in_array($baseUnit, ['Ampoule', 'Vial', 'Suppository', 'Sachet'], true)) {
        return ['Pack', 10.0];
    }
    if (in_array($baseUnit, ['Strip'], true)) {
        return ['Pack', 50.0];
    }
    if (in_array($baseUnit, ['Bottle', 'Tube', 'Roll', 'Litre', 'Kit'], true)) {
        return ['Pack', 10.0];
    }
    return [$productType === 'consumable' ? 'Pack' : 'Box', 10.0];
}

// Validate clusters against live DB
$allProducts = DB::table('products as p')
    ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
    ->select('p.*', 'pc.category_name')
    ->get()
    ->keyBy('id');

$beforeStoreStockSum = (float) DB::table('store_stocks')->sum('current_quantity');
$beforeBatchSum = (float) DB::table('stock_batches')->sum('current_qty');

$reportRows = [];
$mergedCount = 0;
$skippedClusters = 0;
$reclassifiedCount = 0;
$packagingUpdatedCount = 0;

$runner = function () use (
    $allProducts,
    $duplicateClusters,
    $winnerRenameFixes,
    $isApply,
    &$reportRows,
    &$mergedCount,
    &$skippedClusters,
    &$reclassifiedCount,
    &$packagingUpdatedCount
) {
    // -----------------------------------------------------------------
    // PHASE A: Merge duplicates into credible canonical winners
    // -----------------------------------------------------------------
    $mergedIds = [];

    foreach ($duplicateClusters as $winnerId => $dupIds) {
        if (!$allProducts->has($winnerId)) {
            $skippedClusters++;
            continue;
        }
        $existingDups = array_values(array_filter($dupIds, fn ($id) => $allProducts->has($id) && $id !== $winnerId));
        if (empty($existingDups)) {
            continue;
        }

        $winner = $allProducts->get($winnerId);
        foreach ($existingDups as $dupId) {
            $dup = $allProducts->get($dupId);
            $mergedCount++;
            $mergedIds[$dupId] = $winnerId;
            $reportRows[] = [
                'action' => 'MERGE',
                'product_id' => $dupId,
                'target_id' => $winnerId,
                'name' => $dup->product_name,
                'target_name' => $winnerRenameFixes[$winnerId] ?? $winner->product_name,
                'detail' => 'Merged all requisitions, batches, stocks, requests, bills, and tariffs into #' . $winnerId,
            ];

            if (!$isApply) {
                continue;
            }

            // 1. store_stocks (merge quantities per store_id)
            $dupStoreStocks = DB::table('store_stocks')->where('product_id', $dupId)->get();
            foreach ($dupStoreStocks as $dss) {
                $existingWinnerSs = DB::table('store_stocks')
                    ->where('store_id', $dss->store_id)
                    ->where('product_id', $winnerId)
                    ->first();
                if ($existingWinnerSs) {
                    DB::table('store_stocks')->where('id', $existingWinnerSs->id)->update([
                        'initial_quantity' => (float) $existingWinnerSs->initial_quantity + (float) $dss->initial_quantity,
                        'current_quantity' => (float) $existingWinnerSs->current_quantity + (float) $dss->current_quantity,
                        'quantity_sale' => (float) $existingWinnerSs->quantity_sale + (float) $dss->quantity_sale,
                        'updated_at' => now(),
                    ]);
                    DB::table('store_stocks')->where('id', $dss->id)->delete();
                } else {
                    DB::table('store_stocks')->where('id', $dss->id)->update([
                        'product_id' => $winnerId,
                        'updated_at' => now(),
                    ]);
                }
            }

            // 2. stocks (single row per product)
            $dupStock = DB::table('stocks')->where('product_id', $dupId)->first();
            if ($dupStock) {
                $winStock = DB::table('stocks')->where('product_id', $winnerId)->first();
                if ($winStock) {
                    DB::table('stocks')->where('id', $winStock->id)->update([
                        'initial_quantity' => (float) $winStock->initial_quantity + (float) $dupStock->initial_quantity,
                        'current_quantity' => (float) $winStock->current_quantity + (float) $dupStock->current_quantity,
                        'quantity_sale' => (float) $winStock->quantity_sale + (float) $dupStock->quantity_sale,
                        'updated_at' => now(),
                    ]);
                    DB::table('stocks')->where('id', $dupStock->id)->delete();
                } else {
                    DB::table('stocks')->where('id', $dupStock->id)->update([
                        'product_id' => $winnerId,
                        'updated_at' => now(),
                    ]);
                }
            }

            // 3. Unique-constrained tables
            // store_product_prices (product_id, store_id)
            $dupStorePrices = DB::table('store_product_prices')->where('product_id', $dupId)->get();
            foreach ($dupStorePrices as $dsp) {
                $exists = DB::table('store_product_prices')
                    ->where('product_id', $winnerId)
                    ->where('store_id', $dsp->store_id)
                    ->exists();
                if ($exists) {
                    DB::table('store_product_prices')->where('id', $dsp->id)->delete();
                } else {
                    DB::table('store_product_prices')->where('id', $dsp->id)->update(['product_id' => $winnerId]);
                }
            }

            // hmo_tariffs (hmo_id, product_id, service_id)
            $dupTariffs = DB::table('hmo_tariffs')->where('product_id', $dupId)->get();
            foreach ($dupTariffs as $dt) {
                $exists = DB::table('hmo_tariffs')
                    ->where('hmo_id', $dt->hmo_id)
                    ->where('product_id', $winnerId)
                    ->where('service_id', $dt->service_id)
                    ->exists();
                if ($exists) {
                    DB::table('hmo_tariffs')->where('id', $dt->id)->delete();
                } else {
                    DB::table('hmo_tariffs')->where('id', $dt->id)->update(['product_id' => $winnerId]);
                }
            }

            // nhmis_product_mappings (indicator_code, product_id)
            $dupNhmis = DB::table('nhmis_product_mappings')->where('product_id', $dupId)->get();
            foreach ($dupNhmis as $dn) {
                $exists = DB::table('nhmis_product_mappings')
                    ->where('indicator_code', $dn->indicator_code)
                    ->where('product_id', $winnerId)
                    ->exists();
                if ($exists) {
                    DB::table('nhmis_product_mappings')->where('id', $dn->id)->delete();
                } else {
                    DB::table('nhmis_product_mappings')->where('id', $dn->id)->update(['product_id' => $winnerId]);
                }
            }

            // vaccine_product_mappings (vaccine_name, product_id)
            $dupVax = DB::table('vaccine_product_mappings')->where('product_id', $dupId)->get();
            foreach ($dupVax as $dv) {
                $exists = DB::table('vaccine_product_mappings')
                    ->where('vaccine_name', $dv->vaccine_name)
                    ->where('product_id', $winnerId)
                    ->exists();
                if ($exists) {
                    DB::table('vaccine_product_mappings')->where('id', $dv->id)->delete();
                } else {
                    DB::table('vaccine_product_mappings')->where('id', $dv->id)->update(['product_id' => $winnerId]);
                }
            }

            // account_sub_accounts
            DB::table('account_sub_accounts')->where('product_id', $dupId)->update(['product_id' => $winnerId]);

            // nurse_billing_sheet_items
            DB::table('nurse_billing_sheet_items')->where('product_id', $dupId)->update(['product_id' => $winnerId]);

            // prices (adopt duplicate's price only if winner has no >0 price)
            $winnerPrice = DB::table('prices')->where('product_id', $winnerId)->first();
            $dupPrice = DB::table('prices')->where('product_id', $dupId)->first();
            if ($dupPrice && (!$winnerPrice || (float) $winnerPrice->current_sale_price <= 0) && (float) $dupPrice->current_sale_price > 0) {
                if ($winnerPrice) {
                    DB::table('prices')->where('id', $winnerPrice->id)->update([
                        'pr_buy_price' => $dupPrice->pr_buy_price,
                        'initial_sale_price' => $dupPrice->initial_sale_price,
                        'current_sale_price' => $dupPrice->current_sale_price,
                        'updated_at' => now(),
                    ]);
                    DB::table('prices')->where('id', $dupPrice->id)->delete();
                } else {
                    DB::table('prices')->where('id', $dupPrice->id)->update(['product_id' => $winnerId]);
                }
            } else {
                DB::table('prices')->where('product_id', $dupId)->delete();
            }

            // 4. Transactional & historical product_id tables
            $directTables = [
                'store_requisition_items',
                'store_requisition_returns',
                'stock_batches',
                'stock_batch_returns',
                'stock_orders',
                'stock_utilizations',
                'store_damages',
                'purchase_order_items',
                'purchase_order_returns',
                'product_or_service_requests',
                'sales',
                'pharmacy_returns',
                'pharmacy_damages',
                'medication_schedules',
                'medication_administrations',
                'immunization_records',
                'injection_administrations',
                'journal_entry_lines',
                'audit_reconciliations',
                'promotions',
            ];
            foreach ($directTables as $tbl) {
                DB::table($tbl)->where('product_id', $dupId)->update(['product_id' => $winnerId]);
            }

            DB::table('product_requests')->where('product_id', $dupId)->update(['product_id' => $winnerId]);
            DB::table('product_requests')->where('original_product_id', $dupId)->update(['original_product_id' => $winnerId]);
            DB::table('product_requests')->where('adapted_from_product_id', $dupId)->update(['adapted_from_product_id' => $winnerId]);
            DB::table('products')->where('old_product_id', $dupId)->update(['old_product_id' => $winnerId]);

            // 5. Remap packaging_id references for duplicate's packagings before deleting duplicate's packagings
            $dupPkgIds = DB::table('product_packagings')->where('product_id', $dupId)->pluck('id')->all();
            if (!empty($dupPkgIds)) {
                $pkgTables = [
                    'medication_administrations' => 'packaging_id',
                    'medication_schedules' => 'packaging_id',
                    'product_or_service_requests' => 'packaging_id',
                    'product_requests' => 'packaging_id',
                    'purchase_order_items' => 'packaging_id',
                    'store_requisition_items' => 'packaging_id',
                ];
                foreach ($pkgTables as $tbl => $col) {
                    DB::table($tbl)->whereIn($col, $dupPkgIds)->update([$col => null]);
                }
                DB::table('purchase_order_items')->whereIn('received_packaging_id', $dupPkgIds)->update(['received_packaging_id' => null]);

                // Adopt duplicate's bulk packaging if winner has none
                $winnerHasBulk = DB::table('product_packagings')->where('product_id', $winnerId)->where('base_unit_qty', '>', 1)->exists();
                $dupBulk = DB::table('product_packagings')->where('product_id', $dupId)->where('base_unit_qty', '>', 1)->orderBy('base_unit_qty')->first();
                if (!$winnerHasBulk && $dupBulk) {
                    $maxLvl = (int) (DB::table('product_packagings')->where('product_id', $winnerId)->max('level') ?? 0);
                    $targetName = normalizeUnitName($dupBulk->name) ?? 'Pack';
                    $nameTaken = DB::table('product_packagings')->where('product_id', $winnerId)->where('name', $targetName)->exists();
                    if (!$nameTaken) {
                        DB::table('product_packagings')->where('id', $dupBulk->id)->update([
                            'product_id' => $winnerId,
                            'level' => $maxLvl + 1,
                            'parent_packaging_id' => null,
                            'updated_at' => now(),
                        ]);
                    }
                }
                DB::table('product_packagings')->where('product_id', $dupId)->update(['parent_packaging_id' => null]);
                DB::table('product_packagings')->where('product_id', $dupId)->delete();
            }

            // Delete duplicate product row
            DB::table('products')->where('id', $dupId)->delete();
        }

        if ($isApply) {
            // Recompute total stock for winner from store_stocks
            $sumQty = (float) DB::table('store_stocks')->where('product_id', $winnerId)->sum('current_quantity');
            DB::table('stocks')->where('product_id', $winnerId)->update([
                'current_quantity' => $sumQty,
                'updated_at' => now(),
            ]);
            // Ensure winner is active
            $updates = ['status' => 1, 'updated_at' => now()];
            if (isset($winnerRenameFixes[$winnerId])) {
                $updates['product_name'] = $winnerRenameFixes[$winnerId];
            }
            DB::table('products')->where('id', $winnerId)->update($updates);
        }
    }

    // -----------------------------------------------------------------
    // PHASE B & C: Reclassify consumables + standardize base & bulk packagings
    // -----------------------------------------------------------------
    $survivingProducts = DB::table('products as p')
        ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
        ->select('p.*', 'pc.category_name')
        ->orderBy('p.id')
        ->get();

    foreach ($survivingProducts as $prod) {
        if (!$isApply && isset($mergedIds[$prod->id])) {
            continue;
        }

        $cleanName = $winnerRenameFixes[$prod->id] ?? trim((string) $prod->product_name);
        $catName = (string) ($prod->category_name ?? '');
        $newType = classifyProductType($cleanName, $catName, (string) $prod->product_type);
        $newBaseUnit = inferBaseUnit($cleanName, $catName, (string) $prod->base_unit_name, $newType);

        $typeChanged = $newType !== $prod->product_type;
        $baseChanged = $newBaseUnit !== $prod->base_unit_name;

        if ($typeChanged) {
            $reclassifiedCount++;
        }

        $existingPkgs = DB::table('product_packagings')
            ->where('product_id', $prod->id)
            ->orderBy('base_unit_qty')
            ->orderBy('level')
            ->get();

        $needsPkgWork = false;
        $hasBase = $existingPkgs->contains(fn ($pk) => abs((float) $pk->base_unit_qty - 1.0) < 0.0001);
        $hasBulk = $existingPkgs->contains(fn ($pk) => (float) $pk->base_unit_qty > 1.0);
        if (!$hasBase || !$hasBulk || $baseChanged) {
            $needsPkgWork = true;
        } else {
            foreach ($existingPkgs as $pk) {
                $norm = normalizeUnitName($pk->name);
                if ($norm !== $pk->name || ((float) $pk->base_unit_qty == 1.0 && $pk->name !== $newBaseUnit)) {
                    $needsPkgWork = true;
                    break;
                }
            }
        }

        if ($needsPkgWork) {
            $packagingUpdatedCount++;
        }

        if ($typeChanged || $baseChanged || $needsPkgWork) {
            [$defaultBulkName, $defaultBulkQty] = inferDefaultBulk($cleanName, $newBaseUnit, $newType);
            $reportRows[] = [
                'action' => 'STANDARDIZE',
                'product_id' => $prod->id,
                'target_id' => $prod->id,
                'name' => $cleanName,
                'target_name' => $cleanName,
                'detail' => sprintf(
                    'type: %s->%s | base: %s->%s | bulk: %s',
                    $prod->product_type,
                    $newType,
                    $prod->base_unit_name,
                    $newBaseUnit,
                    $hasBulk ? 'existing(normalized)' : "{$defaultBulkName}={$defaultBulkQty}"
                ),
            ];
        }

        if (!$isApply) {
            continue;
        }

        if ($typeChanged || $baseChanged || $cleanName !== $prod->product_name) {
            DB::table('products')->where('id', $prod->id)->update([
                'product_name' => $cleanName,
                'product_type' => $newType,
                'base_unit_name' => $newBaseUnit,
                'updated_at' => now(),
            ]);
        }

        if ($needsPkgWork) {
            // Temporarily shift levels up by 100 to avoid uq_product_packaging_level collisions during re-indexing
            DB::table('product_packagings')->where('product_id', $prod->id)->update([
                'level' => DB::raw('level + 100'),
                'parent_packaging_id' => null,
            ]);

            $pkgs = DB::table('product_packagings')
                ->where('product_id', $prod->id)
                ->orderBy('base_unit_qty')
                ->orderBy('id')
                ->get();

            // 1. Ensure Level 1 base unit row (base_unit_qty = 1)
            $basePkg = $pkgs->first(fn ($pk) => abs((float) $pk->base_unit_qty - 1.0) < 0.0001);
            if ($basePkg) {
                // Rename if it doesn't collide with another packaging name on this product
                $dupName = $pkgs->first(fn ($pk) => $pk->id !== $basePkg->id && strcasecmp($pk->name, $newBaseUnit) === 0);
                if ($dupName) {
                    $newDupName = normalizeUnitName($dupName->name) . ' (Bulk)';
                    DB::table('product_packagings')->where('id', $dupName->id)->update(['name' => $newDupName]);
                }
                DB::table('product_packagings')->where('id', $basePkg->id)->update([
                    'name' => $newBaseUnit,
                    'level' => 1,
                    'parent_packaging_id' => null,
                    'units_in_parent' => 1.0000,
                    'base_unit_qty' => 1.0000,
                    'is_default_dispense' => 1,
                    'is_default_purchase' => 0,
                    'updated_at' => now(),
                ]);
                $basePkgId = $basePkg->id;
            } else {
                // Avoid name collision with an existing bulk row that happens to share the base unit name
                $clash = $pkgs->first(fn ($pk) => strcasecmp($pk->name, $newBaseUnit) === 0);
                if ($clash) {
                    DB::table('product_packagings')->where('id', $clash->id)->update([
                        'name' => $newBaseUnit . ' Pack',
                    ]);
                }
                $basePkgId = DB::table('product_packagings')->insertGetId([
                    'product_id' => $prod->id,
                    'name' => $newBaseUnit,
                    'description' => 'Base dispensing unit',
                    'level' => 1,
                    'parent_packaging_id' => null,
                    'units_in_parent' => 1.0000,
                    'base_unit_qty' => 1.0000,
                    'is_default_purchase' => 0,
                    'is_default_dispense' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // 2. Re-index existing bulk rows (> 1) as Level 2, 3, ...
            $bulkPkgs = DB::table('product_packagings')
                ->where('product_id', $prod->id)
                ->where('id', '!=', $basePkgId)
                ->where('base_unit_qty', '>', 1)
                ->orderBy('base_unit_qty')
                ->orderBy('id')
                ->get();

            // Remove any invalid <= 0 or duplicate base_unit_qty=1 rows (not $basePkgId)
            $extraZeroOrOne = DB::table('product_packagings')
                ->where('product_id', $prod->id)
                ->where('id', '!=', $basePkgId)
                ->where('base_unit_qty', '<=', 1)
                ->pluck('id')
                ->all();
            if (!empty($extraZeroOrOne)) {
                foreach (['medication_administrations', 'medication_schedules', 'product_or_service_requests', 'product_requests', 'purchase_order_items', 'store_requisition_items'] as $tbl) {
                    DB::table($tbl)->whereIn('packaging_id', $extraZeroOrOne)->update(['packaging_id' => $basePkgId]);
                }
                DB::table('purchase_order_items')->whereIn('received_packaging_id', $extraZeroOrOne)->update(['received_packaging_id' => $basePkgId]);
                DB::table('product_packagings')->whereIn('id', $extraZeroOrOne)->delete();
            }

            if ($bulkPkgs->isEmpty()) {
                [$bulkName, $bulkQty] = inferDefaultBulk($cleanName, $newBaseUnit, $newType);
                if (strcasecmp($bulkName, $newBaseUnit) === 0) {
                    $bulkName = 'Carton';
                }
                DB::table('product_packagings')->insert([
                    'product_id' => $prod->id,
                    'name' => $bulkName,
                    'description' => "Bulk unit ({$bulkQty} {$newBaseUnit}s)",
                    'level' => 2,
                    'parent_packaging_id' => $basePkgId,
                    'units_in_parent' => $bulkQty,
                    'base_unit_qty' => $bulkQty,
                    'is_default_purchase' => 1,
                    'is_default_dispense' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $lvl = 2;
                $parentId = $basePkgId;
                $parentQty = 1.0;
                $usedNames = [strtolower($newBaseUnit)];
                $totalBulk = $bulkPkgs->count();
                foreach ($bulkPkgs as $idx => $bp) {
                    $normName = normalizeUnitName($bp->name) ?? 'Pack';
                    if (in_array(strtolower($normName), $usedNames, true)) {
                        $normName .= ' x' . (int) round((float) $bp->base_unit_qty);
                    }
                    $usedNames[] = strtolower($normName);
                    $qty = (float) $bp->base_unit_qty;
                    $unitsInParent = $parentQty > 0 ? round($qty / $parentQty, 4) : $qty;
                    if ($unitsInParent <= 0) {
                        $unitsInParent = $qty;
                    }
                    DB::table('product_packagings')->where('id', $bp->id)->update([
                        'name' => $normName,
                        'level' => $lvl,
                        'parent_packaging_id' => $parentId,
                        'units_in_parent' => $unitsInParent,
                        'is_default_dispense' => 0,
                        'is_default_purchase' => ($idx === $totalBulk - 1) ? 1 : 0,
                        'updated_at' => now(),
                    ]);
                    $parentId = $bp->id;
                    $parentQty = $qty;
                    $lvl++;
                }
            }
        }
    }
};

if ($isApply) {
    DB::transaction($runner);
} else {
    $runner();
}

echo "Summary:\n";
echo "  - Duplicate rows merged:      {$mergedCount}\n";
echo "  - Skipped/missing clusters:   {$skippedClusters}\n";
echo "  - Products reclassified:      {$reclassifiedCount}\n";
echo "  - Packagings standardized:    {$packagingUpdatedCount}\n";

if ($isApply) {
    $afterProducts = (int) DB::table('products')->count();
    $afterConsumables = (int) DB::table('products')->where('product_type', 'consumable')->count();
    $afterStoreStockSum = (float) DB::table('store_stocks')->sum('current_quantity');
    $afterBatchSum = (float) DB::table('stock_batches')->sum('current_qty');
    $missingBase = (int) DB::table('products as p')
        ->whereNotExists(function ($q) {
            $q->select(DB::raw(1))->from('product_packagings as pp')
                ->whereColumn('pp.product_id', 'p.id')
                ->where('pp.level', 1)
                ->where('pp.base_unit_qty', 1);
        })->count();
    $missingBulk = (int) DB::table('products as p')
        ->whereNotExists(function ($q) {
            $q->select(DB::raw(1))->from('product_packagings as pp')
                ->whereColumn('pp.product_id', 'p.id')
                ->where('pp.base_unit_qty', '>', 1);
        })->count();

    echo "\nPost-Apply Verification:\n";
    echo "  - Surviving products:         {$afterProducts}\n";
    echo "  - Consumables count:          {$afterConsumables}\n";
    echo "  - Store stock sum before/after: {$beforeStoreStockSum} / {$afterStoreStockSum}\n";
    echo "  - Batch stock sum before/after: {$beforeBatchSum} / {$afterBatchSum}\n";
    echo "  - Missing Level-1 base unit:  {$missingBase}\n";
    echo "  - Missing bulk unit:          {$missingBulk}\n";
}

if ($exportPath) {
    $fullPath = str_starts_with($exportPath, '/') ? $exportPath : base_path($exportPath);
    @mkdir(dirname($fullPath), 0777, true);
    $fp = fopen($fullPath, 'w');
    fputcsv($fp, ['action', 'product_id', 'target_id', 'name', 'target_name', 'detail']);
    foreach ($reportRows as $row) {
        fputcsv($fp, [$row['action'], $row['product_id'], $row['target_id'], $row['name'], $row['target_name'], $row['detail']]);
    }
    fclose($fp);
    echo "\nExported audit report to: {$fullPath}\n";
}
