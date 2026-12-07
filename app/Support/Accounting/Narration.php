<?php

namespace App\Support\Accounting;

use App\Models\Hmo;
use App\Models\Patient;
use App\Models\Staff;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;

/**
 * How people and parties are named in journal narrations, so an entry can always be traced:
 *   patient  → "Surname Firstname Othername (File 21-73-37)"
 *   staff    → "Surname Firstname (Staff EMP-001)"
 *   supplier → company name, store → store name, HMO → scheme name.
 * Never returns "Unknown": when the record is missing it names the id it was given.
 */
class Narration
{
    public static function person(?User $user): ?string
    {
        if (!$user) {
            return null;
        }
        $name = trim($user->surname . ' ' . $user->firstname . ($user->othername ? ' ' . $user->othername : ''));

        return $name !== '' ? $name : null;
    }

    public static function patient(?Patient $patient, $fallbackId = null): string
    {
        if (!$patient) {
            return $fallbackId ? "Patient #{$fallbackId}" : 'Patient not recorded';
        }
        $name = self::person($patient->user) ?? "Patient #{$patient->id}";

        return $patient->file_no ? "{$name} (File {$patient->file_no})" : $name;
    }

    /** A patient from the users.id the billing tables store. */
    public static function patientByUserId($userId): string
    {
        return self::patient($userId ? Patient::with('user')->where('user_id', $userId)->first() : null, $userId ? "user {$userId}" : null);
    }

    public static function staff(?User $user, $fallbackId = null): string
    {
        if (!$user) {
            return $fallbackId ? "Staff #{$fallbackId}" : 'Staff not recorded';
        }
        $name = self::person($user) ?? "Staff #{$user->id}";
        $code = Staff::where('user_id', $user->id)->value('employee_id');

        return $code ? "{$name} (Staff {$code})" : $name;
    }

    public static function supplier(?Supplier $supplier, $fallbackId = null): string
    {
        return $supplier?->company_name ?: ($fallbackId ? "Supplier #{$fallbackId}" : 'Supplier not recorded');
    }

    public static function store(?Store $store, $fallbackId = null): string
    {
        return $store?->store_name ?: ($fallbackId ? "Store #{$fallbackId}" : 'Store not recorded');
    }

    public static function hmo(?Hmo $hmo, $fallbackId = null): string
    {
        return $hmo?->name ?: ($fallbackId ? "HMO #{$fallbackId}" : 'HMO not recorded');
    }

    /** Add a party to a payment's journal narration once (e.g. who a credit bill was charged to). */
    public static function appendToPaymentJournal($paymentId, string $part): void
    {
        if (!$paymentId) {
            return;
        }
        $entry = \App\Models\Accounting\JournalEntry::where('reference_type', \App\Models\Payment::class)->where('reference_id', $paymentId)->first();
        if ($entry && !str_contains((string) $entry->description, $part)) {
            $entry->description = trim($entry->description . ' | ' . $part, ' |');
            $entry->save();
        }
    }
}
