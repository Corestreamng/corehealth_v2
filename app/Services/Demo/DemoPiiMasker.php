<?php

namespace App\Services\Demo;

use App\Models\Patient;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Replaces patient and staff identities with consistent fictional ones on a demo install.
 *
 * - The same record always gets the same fictional name, phone and address (derived from its id),
 *   so lists, charts and printouts stay coherent while the real values never reach the screen.
 * - Masked values are marked as the model's original state, so a save writes only the fields a
 *   user actually changed: the fictional values are never written to the database.
 * - Demo accounts (config/demo-accounts.json) keep their own names.
 * - Never used on branded installs (see DemoMode::active()).
 *
 * Fields used by the clinic but not identifying (sex, date of birth, blood group, file number,
 * clinical notes) are left as they are.
 */
class DemoPiiMasker
{
    /** Object id of the event dispatcher the hooks were registered on (a new app has a new one). */
    protected static ?int $registeredOn = null;

    public const SURNAMES = [
        'Adeyemi', 'Okafor', 'Bello', 'Danjuma', 'Eze', 'Ibrahim', 'Okon', 'Pam', 'Yakubu', 'Nwosu',
        'Gyang', 'Lawal', 'Olawale', 'Musa', 'Chukwu', 'Dakwo', 'Afolabi', 'Abubakar', 'Etim', 'Bitrus',
        'Ogunleye', 'Haruna', 'Nnamdi', 'Dung', 'Akpan', 'Garba', 'Oyelaran', 'Davou', 'Uche', 'Sani',
        'Babatunde', 'Mohammed', 'Obi', 'Choji', 'Ekanem', 'Usman', 'Adebayo', 'Mafeng', 'Ifeanyi', 'Lar',
    ];

    public const FIRSTNAMES = [
        'Amina', 'Chinedu', 'Ngozi', 'Tunde', 'Halima', 'Emeka', 'Blessing', 'Ibrahim', 'Funmi', 'Daniel',
        'Grace', 'Yusuf', 'Ruth', 'Kelechi', 'Zainab', 'Samuel', 'Aisha', 'Joseph', 'Esther', 'Musa',
        'Chioma', 'David', 'Hauwa', 'Peter', 'Bukola', 'Ahmed', 'Mercy', 'John', 'Fatima', 'Paul',
        'Nkechi', 'Victor', 'Rahila', 'Sunday', 'Comfort', 'Bala', 'Joy', 'Emmanuel', 'Salamatu', 'Godwin',
    ];

    protected const STREETS = [
        'Ahmadu Bello Way', 'Murtala Mohammed Way', 'Rayfield Road', 'Bauchi Road', 'Zaria Road',
        'Tafawa Balewa Street', 'Liberty Boulevard', 'Old Airport Road', 'Yakubu Gowon Way', 'Beach Road',
    ];

    /** Register the Eloquent hooks for this request (idempotent). */
    public static function register(): void
    {
        $dispatcher = Model::getEventDispatcher();
        if (!$dispatcher || static::$registeredOn === spl_object_id($dispatcher)) {
            return;
        }
        static::$registeredOn = spl_object_id($dispatcher);

        User::retrieved(fn (User $user) => static::maskUser($user));
        Patient::retrieved(fn (Patient $patient) => static::maskPatient($patient));
        Staff::retrieved(fn (Staff $staff) => static::maskStaff($staff));
    }

    public static function maskUser(User $user): void
    {
        static::apply($user, static::userValues($user));
    }

    public static function maskPatient(Patient $patient): void
    {
        static::apply($patient, static::patientValues($patient));
    }

    public static function maskStaff(Staff $staff): void
    {
        static::apply($staff, static::staffValues($staff));
    }

    /** Fictional values for a user; demo accounts keep theirs, kept accounts keep their email (sign-in). */
    public static function userValues(User $user): array
    {
        $email = $user->getAttributes()['email'] ?? null;
        if (DemoMode::isDemoEmail($email)) {
            return [];
        }
        $id = (int) $user->getKey();
        $keepEmail = in_array(strtolower((string) $email), DemoMode::keptEmails(), true);

        return array_filter([
            'surname' => static::pick(static::SURNAMES, 'u-s', $id),
            'firstname' => static::pick(static::FIRSTNAMES, 'u-f', $id),
            'othername' => !empty($user->getAttributes()['othername']) ? static::pick(static::FIRSTNAMES, 'u-o', $id) : null,
            'email' => $email && !$keepEmail ? 'person' . $id . '@example.com' : null,
        ], fn ($v, $k) => $v !== null || $k === 'othername', ARRAY_FILTER_USE_BOTH);
    }

    public static function patientValues(Patient $patient): array
    {
        $id = (int) $patient->getKey();
        $a = $patient->getAttributes();

        return array_filter([
            'phone_no' => !empty($a['phone_no']) ? static::phone('p', $id) : null,
            'address' => !empty($a['address']) ? static::address('p', $id) : null,
            'next_of_kin_name' => !empty($a['next_of_kin_name']) ? static::pick(static::FIRSTNAMES, 'k-f', $id) . ' ' . static::pick(static::SURNAMES, 'k-s', $id) : null,
            'next_of_kin_phone' => !empty($a['next_of_kin_phone']) ? static::phone('k', $id) : null,
            'next_of_kin_address' => !empty($a['next_of_kin_address']) ? static::address('k', $id) : null,
            'hmo_no' => !empty($a['hmo_no']) ? 'DEMO/' . str_pad((string) $id, 6, '0', STR_PAD_LEFT) : null,
        ], fn ($v) => $v !== null);
    }

    public static function staffValues(Staff $staff): array
    {
        $id = (int) $staff->getKey();
        $a = $staff->getAttributes();
        $fake = [
            'phone_number' => static::phone('s', $id),
            'home_address' => static::address('s', $id),
            'permanent_home_address' => static::address('t', $id),
            'emergency_contact_name' => static::pick(static::FIRSTNAMES, 'e-f', $id) . ' ' . static::pick(static::SURNAMES, 'e-s', $id),
            'emergency_contact_phone' => static::phone('e', $id),
            'national_id_number' => 'DEMO' . str_pad((string) $id, 7, '0', STR_PAD_LEFT),
            'bank_account_number' => '00' . str_pad((string) (crc32('b' . $id) % 100000000), 8, '0', STR_PAD_LEFT),
            'bank_account_name' => 'Demo Account ' . $id,
            'tax_id' => 'DEMO-TIN-' . $id,
            'pension_id' => 'DEMO-PEN-' . $id,
            'license_number' => 'DEMO-LIC-' . $id,
        ];

        return array_filter($fake, fn ($v, $k) => !empty($a[$k]), ARRAY_FILTER_USE_BOTH);
    }

    /** Masked values become the model's original state, so they are never saved. */
    protected static function apply(Model $model, array $values): void
    {
        if (!$values) {
            return;
        }
        $model->setRawAttributes(array_merge($model->getAttributes(), $values), true);
    }

    public static function pick(array $list, string $salt, int $id): string
    {
        return $list[crc32($salt . ':' . $id) % count($list)];
    }

    /** A number in the 0700 range, which is never a Nigerian mobile number. */
    public static function phone(string $salt, int $id): string
    {
        return '0700' . str_pad((string) (crc32('ph' . $salt . $id) % 10000000), 7, '0', STR_PAD_LEFT);
    }

    public static function address(string $salt, int $id): string
    {
        return (crc32('n' . $salt . $id) % 90 + 1) . ' ' . static::pick(static::STREETS, 'st' . $salt, $id) . ', Jos';
    }

    /**
     * Backstop for values that reach the page without a model (joined queries, raw reports):
     * Nigerian mobile numbers are replaced, except the numbers the install publishes itself.
     */
    public static function scrubText(string $body, array $keep = []): string
    {
        $keep = array_map(fn ($n) => preg_replace('/\D/', '', (string) $n), $keep);

        return preg_replace_callback('/(?<![\d\w.\/-])(?:\+?234|0)[789][01]\d{8}(?![\d\w])/', function ($m) use ($keep) {
            $digits = preg_replace('/\D/', '', $m[0]);
            foreach ($keep as $k) {
                if ($k !== '' && (str_ends_with($k, substr($digits, -10)))) {
                    return $m[0];
                }
            }

            return static::phone('r', (int) crc32($digits));
        }, $body) ?? $body;
    }
}
