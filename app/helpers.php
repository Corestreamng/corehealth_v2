<?php

use App\Models\ApplicationStatu;
use App\Models\LabService;
use App\Models\Patient;
use App\Models\StoreStock;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

if (!function_exists('generateForm')) {
    function generateForm($formData)
    {
        $html = '';

        foreach ($formData as $data) {
            $html .= '<div class="form-group">';
            $html .= '<label class="form-label">' . $data->name;
            if ($data->is_required == 'required') {
                $html .= "<span class = 'text-danger'> *</span>";
            }
            $html .= '</label>';

            if ($data->type == 'text') {
                $html .= '<input type="text" class="form-control form-control-sm" name="' . $data->label . '" value="' . old($data->label) . '" ' . ($data->is_required == 'required' ? 'required' : '') . '>';
            } elseif ($data->type == 'textarea') {
                $html .= '<textarea class="form-control form-control-sm" name="' . $data->label . '" ' . ($data->is_required == 'required' ? 'required' : '') . '>' . old($data->label) . '</textarea>';
            } elseif ($data->type == 'select') {
                $html .= '<select class="form-control form-control-sm" name="' . $data->label . '" ' . ($data->is_required == 'required' ? 'required' : '') . '>';
                $html .= '<option value="">Select One</option>';
                foreach ($data->options as $item) {
                    $html .= '<option value="' . $item . '" ' . (($item == old($data->label)) ? 'selected' : '') . '>' . $item . '</option>';
                }
                $html .= '</select>';
            } elseif ($data->type == 'checkbox') {
                foreach ($data->options as $option) {
                    $html .= '<div class="form-check">';
                    $html .= '<input class="form-check-input" name="' . $data->label . '[]" type="checkbox" value="' . $option . '" id="' . $data->label . '_' . titleToKey($option) . '">';
                    $html .= '<label class="form-check-label" for="' . $data->label . '_' . titleToKey($option) . '">' . $option;
                    $html .= '</label>';
                    $html .= '</div>';
                }
            } elseif ($data->type == 'radio') {
                foreach ($data->options as $option) {
                    $html .= '<div class="form-check">';
                    $html .= '<input class="form-check-input" name="' . $data->label . '" type="radio" value="' . $option . '" id="' . $data->label . '_' . titleToKey($option) . '" ' . (($option == old($data->label) ? 'checked' : '')) . '>';
                    $html .= '<label class="form-check-label" for="' . $data->label . '_' . titleToKey($option) . '">' . $option;
                    $html .= '</label>';
                    $html .= '</div>';
                }
            } elseif ($data->type == 'file') {
                $html .= '<input type="file" class="form-control form-control-sm custom-input-field" name="' . $data->label . '" ' . ($data->is_required == 'required' ? 'required' : '') . ' accept="' . implode(',', array_map(function ($ext) {
                    return '.' . $ext;
                }, explode(',', $data->extensions))) . '">';
                $html .= '<pre class="text--base mt-1">Supported mimes: ' . $data->extensions . '</pre>';
            }

            $html .= '</div>';
        }

        return $html;
    }
}

if (!function_exists('keyToTitle')) {

    function keyToTitle($text)
    {
        return ucfirst(preg_replace("/[^A-Za-z0-9 ]/", ' ', $text));
    }
}

if (!function_exists('titleToKey')) {

    function titleToKey($text)
    {
        return strtolower(str_replace(' ', '_', $text));
    }
}

if (!function_exists('generate_invoice_no')) {

    function generate_invoice_no($REFERENCE_RANDOM_NUMBER_LENGTH = 4)
    {
        $dt = Carbon::now();
        $timestamp = $dt->hour . $dt->minute . $dt->second;
        $referenceNumber = randomDigits($REFERENCE_RANDOM_NUMBER_LENGTH);

        return $referenceNumber . $timestamp;
    }
}

if (!function_exists('randomDigits')) {

    function randomDigits($numDigits)
    {
        if ($numDigits <= 0) {
            return '';
        }

        return mt_rand(1, 9) . randomDigits($numDigits - 1);
    }
}
if (!function_exists('toMoney')) {

    // Currency Symbol fallback
    function toMoney($val, $symbol = null, $r = 2)
    {
        $symbol = $symbol ?? appsettings('currency_symbol') ?? '₦';
        $n = $val;
        $c = is_float($n) ? 1 : number_format($n, $r);
        $d = '.';
        $t = ',';
        $sign = ($n < 0) ? '-' : '';
        $i = $n = number_format(abs($n), $r);
        $j = (($j = strlen($i)) > 3) ? $j % 3 : 0;

        return  $symbol . $sign . ($j ? substr($i, 0, $j) + $t : '') . preg_replace('/(\d{3})(?=\d)/', "$1" + $t, substr($i, $j));
    }
}

if (!function_exists('formatMoney')) {

    // Number Format used by the System by Ghaji
    function formatMoney($money)
    {
        $symbol = appsettings('currency_symbol') ?? '₦';
        $formatted = $symbol . number_format(sprintf('%0.2f', preg_replace("/[^0-9.]/", "", $money)), 2);

        return $money < 0 ? "({$formatted})" : "{$formatted}";
    }
}
if (!function_exists('convert_number_to_words')) {

    function convert_number_to_words($number)
    {
        $hyphen = '-';
        $conjunction = ' and ';
        $separator = ', ';
        $negative = 'negative ';
        $decimal = ' point ';
        $dictionary = [
            0 => 'zero',
            1 => 'one',
            2 => 'two',
            3 => 'three',
            4 => 'four',
            5 => 'five',
            6 => 'six',
            7 => 'seven',
            8 => 'eight',
            9 => 'nine',
            10 => 'ten',
            11 => 'eleven',
            12 => 'twelve',
            13 => 'thirteen',
            14 => 'fourteen',
            15 => 'fifteen',
            16 => 'sixteen',
            17 => 'seventeen',
            18 => 'eighteen',
            19 => 'nineteen',
            20 => 'twenty',
            30 => 'thirty',
            40 => 'fourty',
            50 => 'fifty',
            60 => 'sixty',
            70 => 'seventy',
            80 => 'eighty',
            90 => 'ninety',
            100 => 'hundred',
            1000 => 'thousand',
            1000000 => 'million',
            1000000000 => 'billion',
            1000000000000 => 'trillion',
            1000000000000000 => 'quadrillion',
            1000000000000000000 => 'quintillion',
        ];

        if (!is_numeric($number)) {
            return false;
        }

        if (($number >= 0 && (int) $number < 0) || (int) $number < 0 - PHP_INT_MAX) {
            // overflow
            trigger_error(
                'convert_number_to_words only accepts numbers between -' . PHP_INT_MAX . ' and ' . PHP_INT_MAX,
                E_USER_WARNING
            );

            return false;
        }

        if ($number < 0) {
            return $negative . convert_number_to_words(abs($number));
        }

        $string = $fraction = null;

        if (strpos($number, '.') !== false) {
            list($number, $fraction) = explode('.', $number);
        }

        switch (true) {
            case $number < 21:
                $string = $dictionary[$number];

                break;
            case $number < 100:
                $tens = ((int) ($number / 10)) * 10;
                $units = $number % 10;
                $string = $dictionary[$tens];
                if ($units) {
                    $string .= $hyphen . $dictionary[$units];
                }

                break;
            case $number < 1000:
                $hundreds = $number / 100;
                $remainder = $number % 100;
                $string = $dictionary[$hundreds] . ' ' . $dictionary[100];
                if ($remainder) {
                    $string .= $conjunction . convert_number_to_words($remainder);
                }

                break;
            default:
                $baseUnit = pow(1000, floor(log($number, 1000)));
                $numBaseUnits = (int) ($number / $baseUnit);
                $remainder = $number % $baseUnit;
                $string = convert_number_to_words($numBaseUnits) . ' ' . $dictionary[$baseUnit];
                if ($remainder) {
                    $string .= $remainder < 100 ? $conjunction : $separator;
                    $string .= convert_number_to_words($remainder);
                }

                break;
        }

        if (null !== $fraction && is_numeric($fraction)) {
            $string .= $decimal;
            $words = [];
            foreach (str_split((string) $fraction) as $number) {
                $words[] = $dictionary[$number];
            }
            $string .= implode(' ', $words);
        }

        return ucwords($string);
    }
}

if (!function_exists('generateTransactionId')) {

    function generateTransactionId($REFERENCE_RANDOM_NUMBER_LENGTH = 6)
    {
        $dt = Carbon::now();
        // $year = $dt->year;
        $timestamp = $dt->minute . $dt->second . $dt->year;
        $transactionNumber = randomDigits($REFERENCE_RANDOM_NUMBER_LENGTH);

        return  $transactionNumber . $timestamp;
    }
}

if (!function_exists('appsettings')) {

    function appsettings($key = null, $default = null, $forceRefresh = false)
    {
        // Internal reset sentinel used by forgetAppSettingsCache() to drop static cache without querying DB.
        static $app = null;

        if ($default === '__FORGET_ONLY__') {
            $app = null;
            if (function_exists('app') && app()->bound('cache')) {
                Cache::forget('app_settings');
            }

            return null;
        }

        // Backward compatibility: if 2nd parameter is boolean, treat as $forceRefresh
        if (is_bool($default)) {
            $forceRefresh = $default;
            $default = null;
        }

        if ($forceRefresh) {
            $app = null;
            Cache::forget('app_settings');
        }

        if ($app === null) {
            $app = Cache::remember('app_settings', 3600, function () {
                return ApplicationStatu::first();
            });

            // Prevent caching null if DB fails or table is empty
            if (!$app) {
                Cache::forget('app_settings');
                $app = new ApplicationStatu();
            }
        }

        // If specific key is requested, return it with fallback to env
        if ($key !== null) {
            // Support transparent key aliases
            $aliases = [
                'note_edit_duration' => 'note_edit_window',
                'hospital_name' => 'site_name',
                'hospitalname' => 'site_name',
                'investigation_service_cat_id' => 'investigation_category_id',
                'walkin_allow_lab' => 'walkin_lab_enabled',
                'walkin_allow_imaging' => 'walkin_imaging_enabled',
                'walkin_allow_pharmacy' => 'walkin_products_enabled',
                'walkin_allow_procedure' => 'walkin_procedures_enabled',
                'walkin_allow_free_form' => 'walkin_free_form_enabled',
            ];

            $lookupKey = $aliases[$key] ?? $key;
            $value = $app->{$lookupKey} ?? ($app->{$key} ?? null);

            // If value is null or empty, fallback to env
            if ($value === null || $value === '') {
                // Map common keys to env names
                $envMap = [
                    'bed_service_category_id' => 'BED_SERVICE_CATGORY_ID',
                    'investigation_category_id' => 'INVESTGATION_CATEGORY_ID',
                    'consultation_category_id' => 'CONSULTATION_CATEGORY_ID',
                    'nursing_service_category' => 'NUSRING_SERVICE_CATEGORY',
                    'misc_service_category_id' => 'MISC_SERVICE_CATEGORY_ID',
                    'morgue_category_id' => 'MORGUE_CATEGORY_ID',
                    'imaging_category_id' => 'IMAGING_CATEGORY_ID',
                    'registration_category_id' => 'REGISTRATION_CATEGORY_ID',
                    'procedure_category_id' => 'PROCEDURE_CATEGORY_ID',
                    'consultation_cycle_duration' => 'CONSULTATION_CYCLE_DURATION',
                    'note_edit_window' => 'NOTE_EDIT_WINDOW',
                    'result_edit_duration' => 'RESULT_EDIT_DURATION',
                ];

                $envKey = $envMap[$lookupKey] ?? strtoupper($lookupKey);
                $defaults = [
                    'morgue_category_id' => 9,
                    'imaging_category_id' => 6,
                    'registration_category_id' => 7,
                    'procedure_category_id' => 8,
                    'bed_service_category_id' => 3,
                    'investigation_category_id' => 2,
                    'consultation_category_id' => 1,
                    'nursing_service_category' => 4,
                    'misc_service_category_id' => 5,
                    'note_edit_window' => 30,
                    'result_edit_duration' => 60,
                    'consultation_cycle_duration' => 24,
                    'show_branded_homepage' => 1,
                ];

                $envValue = env($envKey, $defaults[$lookupKey] ?? null);

                return $envValue ?? $default;
            }

            return $value;
        }

        return $app;
    }
}

if (!function_exists('clearAppSettingsCache')) {
    function clearAppSettingsCache()
    {
        appsettings(null, true);
    }
}

if (!function_exists('forgetAppSettingsCache')) {
    function forgetAppSettingsCache()
    {
        appsettings(null, '__FORGET_ONLY__');
    }
}

if (!function_exists('getThermalPrinterWidth')) {
    /**
     * Return the effective CSS print width for the configured thermal printer paper roll.
     *
     * Key → Paper Roll → Effective Print Width → Common Printers
     * ─────────────────────────────────────────────────────────────────
     * xp58  → 57.5 mm → 48 mm  → Xprinter XP-58IIL/IIN, Rongta RPP02N, HPRT TP805
     * w58   → 57.5 mm → 54 mm  → Generic 58 mm: ZJ-5890K, Sewoo LK-T210
     * w76   → 76 mm   → 72 mm  → Epson TM-U220, Star SP200, Bixolon SRP-270
     * w80   → 80 mm   → 78 mm  → Epson TM-T20III/T88VI, Bixolon SRP-350, Star TSP143 (DEFAULT)
     * w112  → 112 mm  → 104 mm → Epson TM-T70, Rongta RP850 (wide-format)
     */
    function getThermalPrinterWidth(): string
    {
        $map = [
            'xp58' => '48mm',
            'w58' => '54mm',
            'w76' => '72mm',
            'w80' => '78mm',   // default — 80 mm roll
            'w112' => '104mm',
        ];
        $key = appsettings('thermal_printer_width') ?: 'w80';

        return $map[$key] ?? '78mm';
    }
}

if (!function_exists('userfullname')) {

    function userfullname($id)
    {
        if (!$id) {
            return 'Unknown';
        }

        static $userNames = [];
        if (!isset($userNames[$id])) {
            $user = User::find($id);
            if ($user) {
                $othername = ($user->othername) ? $user->othername : ' ';
                $fullname = $user->surname . ' ' . $user->firstname . ' ' . $othername;
                $userNames[$id] = ucwords($fullname);
            } else {
                $userNames[$id] = 'Unknown';
            }
        }

        return $userNames[$id];
    }
}

if (!function_exists('dateSplit')) {

    function dateSplit($date)
    {
        $getDate = explode(' ', $date);
        $mainDate = $getDate[0];
        $mainTime = $getDate[1];

        return $mainDate;
    }
}
if (!function_exists('reOrderAlertFlag')) {

    function reOrderAlertFlag($productId, $reOrderAlert)
    {
        $storeStocks = StoreStock::where('product_id', '=', $productId)->get();
        $val = "";

        foreach ($storeStocks as $storeStock) {

            $getStockCurrentQ = $storeStock->current_quantity;

            if ($getStockCurrentQ > $reOrderAlert) {
                $val = '<span class="badge badge-success"> In Stock </span>';
            } elseif ($getStockCurrentQ == $reOrderAlert) {
                $val .= '<span class="badge badge-secondary"> Low in Stock </span>';
            } elseif ($getStockCurrentQ == 0) {
                $val .= '<span class="badge badge-danger"> Out of Stock </span>';
            } elseif ($getStockCurrentQ < $reOrderAlert) {
                $val .= '<span class="badge badge-dark"> Very Low </span>';
            } else {
                $val .= '<span class="badge badge-info"> Review Product </span>';
            }
        }

        return $val;
    }
}

if (!function_exists('generateFileNo')) {

    function generateFileNo()
    {
        // $dt = Carbon::now();
        // // $year = $dt->year;
        // $timestamp =  $dt->year . $dt->month;
        // $fileNumber = randomDigits(REFERENCE_FILE_NUMBER_LENGTH);
        // return  $fileNumber . $timestamp;
        $p = \App\Models\Patient::orderBy('file_no', 'DESC')->first()->file_no;

        return $p + 1;
    }
}

if (!function_exists('generateCashPaymentTransaction')) {

    function generateCashPaymentTransaction($CASH_TRANSACTION_NUMBER_LENGTH = 6)
    {
        $dt = Carbon::now();
        // $year = $dt->year;
        $tstamp = $dt->year . $dt->minute . $dt->second;
        $transNumber = randomDigits($CASH_TRANSACTION_NUMBER_LENGTH);

        return  $transNumber . $tstamp;
    }
}

// function getLabId($id)
// {
//     $getLab = Labservice::find($id);
//     $getLab_id = $getLab->lab_id;
//     return $getLab_id;
// }
if (!function_exists('showFileNumber')) {

    function showFileNumber($id)
    {
        $pfile = Patient::where('user_id', '=', $id)->first();
        $getItem = $pfile->file_no;

        return $getItem;
    }
}

$NAIRA_CODE = '₦';

if (!function_exists('adjustBrightness')) {
    function adjustBrightness($hex, $percent)
    {
        $hex = str_replace('#', '', $hex);
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $r = max(0, min(255, $r + ($r * $percent / 100)));
        $g = max(0, min(255, $g + ($g * $percent / 100)));
        $b = max(0, min(255, $b + ($b * $percent / 100)));

        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}

if (!function_exists('hexToRgba')) {
    function hexToRgba($hex, $alpha)
    {
        $hex = str_replace('#', '', $hex);
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        return "rgba($r, $g, $b, $alpha)";
    }
}

if (!function_exists('hexToRgb')) {
    function hexToRgb($hex)
    {
        $hex = str_replace('#', '', $hex);
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        return "$r, $g, $b";
    }
}

if (!function_exists('versioned_asset')) {
    /**
     * Generate an asset URL with safe cache-busting version parameter.
     * Safely checks if file exists before calling filemtime to prevent stat failed errors.
     *
     * @param string $path Relative path to asset within public folder (e.g. 'js/billing-core.js')
     * @param bool|null $secure
     * @return string
     */
    function versioned_asset(string $path, ?bool $secure = null): string
    {
        $relativePath = ltrim($path, '/');
        $fullPath = public_path($relativePath);
        $version = (file_exists($fullPath) && is_file($fullPath))
            ? (@filemtime($fullPath) ?: '1.0')
            : (config('app.version') ?? '1.0');

        return asset($relativePath, $secure) . '?v=' . $version;
    }
}

if (!function_exists('formatPaymentMethod')) {
    /**
     * Format a payment's payment method for display.
     * Handles split payments by showing the breakdown (e.g., "Split: Cash ₦4,000 + POS ₦6,000").
     * Used system-wide across receipts, reports, audit workbenches, and dashboards.
     *
     * @param  \App\Models\Payment|object  $payment  Payment model or stdClass with payment_method, is_split_payment, splits
     * @return string
     */
    function formatPaymentMethod($payment): string
    {
        if (empty($payment)) {
            return 'N/A';
        }

        $methodNames = [
            'CASH' => 'Cash',
            'POS' => 'POS',
            'TRANSFER' => 'Bank Transfer',
            'BANK_TRANSFER' => 'Bank Transfer',
            'MOBILE' => 'Mobile Money',
            'BILL_TO_STAFF' => 'Bill to Staff',
            'BILL_TO_ORGANIZATION' => 'Bill to Organization',
            'ACCOUNT' => 'Patient Account',
            'DEPOSIT' => 'Patient Deposit',
            'ACC_DEPOSIT' => 'Account Deposit',
            'ACC_WITHDRAW' => 'Patient Account',
            'ACC_ADJUSTMENT' => 'Account Adjustment',
            'SPLIT' => 'Split Payment',
            'CHEQUE' => 'Cheque',
            'TELLER' => 'Teller',
        ];

        $formatName = function ($raw) use ($methodNames) {
            if (!$raw) {
                return 'Unknown';
            }
            $upper = strtoupper(trim((string) $raw));
            if (isset($methodNames[$upper])) {
                return $methodNames[$upper];
            }

            return ucwords(str_replace('_', ' ', strtolower((string) $raw)));
        };

        $isSplit = false;
        $splits = null;

        if ($payment instanceof \App\Models\Payment) {
            $isSplit = (bool) $payment->is_split_payment;
            $splits = $isSplit ? $payment->splits : null;
        } elseif (is_array($payment)) {
            $isSplit = !empty($payment['is_split_payment']);
            $splits = $isSplit ? ($payment['splits'] ?? null) : null;
        } elseif (is_object($payment)) {
            $isSplit = !empty($payment->is_split_payment);
            $splits = $isSplit ? ($payment->splits ?? null) : null;
        }

        if ($isSplit && $splits && (is_countable($splits) ? count($splits) : 0) > 0) {
            $parts = [];
            foreach ($splits as $s) {
                $method = is_object($s) ? ($s->payment_method ?? '') : ($s['payment_method'] ?? '');
                $amount = is_object($s) ? ($s->amount ?? 0) : ($s['amount'] ?? 0);
                $bankName = is_object($s) ? ($s->bank?->name ?? ($s->bank_name ?? null)) : ($s['bank_name'] ?? null);
                $display = $formatName($method);
                if ($bankName && !in_array(strtoupper((string) $method), ['CASH', 'DEPOSIT', 'ACCOUNT', 'ACC_DEPOSIT', 'ACC_WITHDRAW'])) {
                    $display .= ' (' . $bankName . ')';
                }
                $parts[] = $display . ' ₦' . number_format((float) $amount, 2);
            }

            return 'Split: ' . implode(' + ', $parts);
        }

        $rawMethod = is_array($payment)
            ? ($payment['payment_method'] ?? $payment['payment_type'] ?? 'Unknown')
            : (is_object($payment) ? ($payment->payment_method ?? $payment->payment_type ?? 'Unknown') : 'Unknown');
        $display = $formatName($rawMethod);
        $bankName = is_array($payment)
            ? ($payment['bank_name'] ?? null)
            : (is_object($payment) ? ($payment->bank?->name ?? ($payment->bank_name ?? null)) : null);
        if ($bankName && !in_array(strtoupper((string) $rawMethod), ['CASH', 'DEPOSIT', 'ACCOUNT', 'ACC_DEPOSIT', 'ACC_WITHDRAW'])) {
            $display .= ' - ' . $bankName;
        }

        return $display;
    }
}

if (!function_exists('getItemDisplayName')) {
    /**
     * Get the display name for a ProductOrServiceRequest item.
     * Handles free-form items, services, and products uniformly.
     * Used system-wide across receipts, reports, billing queues, audit workbenches, etc.
     *
     * @param  \App\Models\ProductOrServiceRequest|object  $item
     * @return string
     */
    function getItemDisplayName($item): string
    {
        // Free-form items
        if (!empty($item->is_free_form) && !empty($item->free_form_name)) {
            return $item->free_form_name;
        }

        // Service-linked items
        if (!empty($item->service_id)) {
            if ($item->service ?? null) {
                return $item->service->service_name ?? 'Unknown Service';
            }

            return 'Service #' . $item->service_id;
        }

        // Product-linked items
        if (!empty($item->product_id)) {
            if ($item->product ?? null) {
                return $item->product->product_name ?? 'Unknown Product';
            }

            return 'Product #' . $item->product_id;
        }

        return 'Unknown Item';
    }
}
