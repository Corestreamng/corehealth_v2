<?php

namespace App\Services\Demo;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

/**
 * Demo mode of a non-branded install (the public CoreHealth demo).
 *
 * An install is in demo mode when its own Hospital Config shows the non-branded welcome page
 * (`show_branded_homepage = 0`); a `?branded=0` preview never counts. Branded installs (every
 * facility) are never in demo mode: no demo logins, no PII masking, no nightly reset.
 *
 * In demo mode:
 *  - the accounts in config/demo-accounts.json sign in (one per sidebar role), created on first use;
 *  - patient and staff identities are masked in every response (DemoPiiMasker);
 *  - `demo:refresh` restores the demo database to its baseline every midnight.
 */
class DemoMode
{
    protected static ?array $file = null;

    public static function active(): bool
    {
        try {
            $value = appsettings()->show_branded_homepage ?? null;
        } catch (\Throwable $e) {
            return false;
        }

        // Unset means branded (the default for every facility)
        return $value !== null && !(bool) $value;
    }

    /** @return array{password: string, accounts: array<int, array<string, mixed>>} */
    public static function file(): array
    {
        if (static::$file === null) {
            $raw = @file_get_contents(config_path('demo-accounts.json'));
            $data = $raw ? json_decode($raw, true) : null;
            static::$file = is_array($data) ? $data : ['password' => '', 'accounts' => []];
        }

        return static::$file;
    }

    /** @return array<int, array<string, mixed>> */
    public static function accounts(): array
    {
        return static::file()['accounts'] ?? [];
    }

    public static function password(): string
    {
        return (string) (static::file()['password'] ?? '');
    }

    /** Accounts whose email (sign-in) is never changed by masking or anonymising, e.g. the install's own admin. */
    public static function keptEmails(): array
    {
        return array_map('strtolower', static::file()['keep_emails'] ?? []);
    }

    public static function account(string $key): ?array
    {
        return collect(static::accounts())->firstWhere('key', $key);
    }

    public static function accountForEmail(?string $email): ?array
    {
        $email = strtolower(trim((string) $email));

        return $email === '' ? null : collect(static::accounts())->first(fn ($a) => strtolower($a['email']) === $email);
    }

    public static function isDemoEmail(?string $email): bool
    {
        return static::accountForEmail($email) !== null;
    }

    public static function isDemoUser($user): bool
    {
        return $user && static::isDemoEmail($user->email ?? null);
    }

    /**
     * Before a typed sign-in (web form or staff app): when the email and password are a demo login and the
     * install is in demo mode, make sure the account exists with its role and the published password.
     */
    public static function prepareLogin(?string $email, ?string $password): ?User
    {
        if (!static::active() || static::password() === '' || !hash_equals(static::password(), (string) $password)) {
            return null;
        }
        $account = static::accountForEmail($email);

        return $account ? static::ensure($account) : null;
    }

    /** Create or restore a demo account: active, its role only, the published password. */
    public static function ensure(array $account): ?User
    {
        if (!static::active()) {
            return null;
        }

        try {
            $role = Role::findOrCreate($account['role'], 'web');

            $user = User::where('email', $account['email'])->first() ?? new User(['email' => $account['email']]);
            $user->forceFill([
                'surname' => $account['surname'],
                'firstname' => $account['firstname'],
                'othername' => null,
                'is_admin' => (int) ($account['category'] ?? 25),
                'status' => 1,
                'is_locum' => 0,
            ]);
            if (!$user->exists || !Hash::check(static::password(), (string) $user->password)) {
                $user->password = Hash::make(static::password());
            }
            $user->save();

            $user->syncRoles([$role->name]);

            $staff = $user->staff_profile()->first();
            if ($staff) {
                $staff->status = 1;
                foreach (['employment_status' => 'active', 'suspended_at' => null, 'suspension_end_date' => null] as $column => $value) {
                    if (array_key_exists($column, $staff->getAttributes())) {
                        $staff->{$column} = $value;
                    }
                }
                if ($staff->isDirty()) {
                    $staff->save();
                }
            }

            return $user->fresh();
        } catch (\Throwable $e) {
            Log::warning('Demo account could not be prepared: ' . $e->getMessage(), ['email' => $account['email']]);

            return null;
        }
    }
}
