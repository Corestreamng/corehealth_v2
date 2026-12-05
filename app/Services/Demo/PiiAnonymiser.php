<?php

namespace App\Services\Demo;

use App\Models\Patient;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permanently replaces every identity in the current database with its fictional one
 * (the same values DemoPiiMasker shows on screen), for demo baselines, development and test copies.
 *
 *  1. Side tables: staff next of kin, payroll bank details, consent guardians.
 *  2. Every other text column: real full names become their fictional names, Nigerian mobile numbers
 *     and email addresses are replaced, and identity keys inside JSON values (audit trails) are rewritten.
 *  3. Password-reset tokens and failed-job payloads are deleted. Upload names (record files, photos,
 *     attachments) often carry the person's name, so they become neutral names (file-12.pdf).
 *  4. Identity columns last: users, patients, staff (DemoPiiMasker values), so a repeated run
 *     still finds the real names in free text.
 *
 * Writes are quiet (no observers, no audits): only identity text changes, never amounts or stock.
 */
class PiiAnonymiser
{
    /** Tables never swept: identity tables done in step 1, framework tables, serialized payloads, settings. */
    protected const SKIP_TABLES = [
        'users', 'patients', 'staff', 'staff_next_of_kin', 'migrations', 'jobs', 'job_batches', 'failed_jobs',
        'password_resets', 'sessions', 'cache', 'cache_locks', 'application_status', 'permissions', 'roles',
        'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'personal_access_tokens',
        'oauth_access_tokens', 'oauth_refresh_tokens', 'oauth_clients', 'oauth_auth_codes', 'oauth_personal_access_clients',
    ];

    /** JSON keys whose values are identities (audit trails and logs). */
    protected const NAME_KEYS = ['surname', 'firstname', 'othername', 'first_name', 'last_name', 'middle_name'];
    protected const FULLNAME_KEYS = ['name', 'full_name', 'patient_name', 'next_of_kin_name', 'emergency_contact_name', 'staff_name', 'parent_guardian_name'];
    protected const PHONE_KEYS = ['phone', 'phone_no', 'phone_number', 'next_of_kin_phone', 'emergency_contact_phone', 'alt_phone'];
    protected const ADDRESS_KEYS = ['address', 'home_address', 'permanent_home_address', 'next_of_kin_address'];
    protected const ID_KEYS = ['national_id_number', 'bank_account_number', 'nin', 'parent_guardian_nin', 'hmo_no', 'tax_id', 'pension_id', 'license_number'];

    /** Upload name columns (the original file name, often "<patient name>.pdf" or a phone photo name). */
    protected const UPLOAD_NAME_COLUMNS = [
        'hr_attachments' => ['filename', 'original_filename'],
        'chat_attachments' => ['file_name'],
        'procedure_attachments' => ['original_name'],
        'bank_statement_imports' => ['file_name'],
    ];

    /** JSON keys that hold an upload's original name (lab and imaging attachments). */
    protected const FILE_KEYS = ['name', 'original_name', 'original_filename', 'file_name', 'filename'];

    /** Default avatar values that are not uploads. */
    protected const DEFAULT_AVATARS = ['', 'avatar.png', 'default.png', 'avatar.jpg'];

    /** @var array<string,string> lower-case real full name => fictional full name */
    protected array $names = [];

    /** @var array<string,string> lower-case real email => fictional email */
    protected array $emails = [];

    /** Phone numbers the install publishes (kept). */
    protected array $keepPhones = [];

    protected array $keepEmails = [];

    /** @var callable(string):void */
    protected $log;

    public function __construct(?callable $log = null)
    {
        $this->log = $log ?? fn () => null;
    }

    public function run(bool $sweepText = true): void
    {
        $settings = DB::table('application_status')->first();
        $this->keepPhones = array_merge([(string) config('seo.vendor.phone')], $this->split($settings->contact_phones ?? ''));
        $this->keepEmails = array_map('strtolower', array_merge([(string) config('seo.vendor.email')], $this->split($settings->contact_emails ?? ''), DemoMode::keptEmails()));

        // Read the real names before they are replaced.
        $this->buildMaps();

        // Free text first, while the real names can still be read, then the identity columns:
        // an interrupted run can simply be repeated.
        $this->sideTables();
        if ($sweepText) {
            $this->sweep();
        }
        $this->identities(User::query(), fn (User $u) => DemoPiiMasker::userValues($u), 'users');
        $this->identities(Patient::query(), fn (Patient $p) => DemoPiiMasker::patientValues($p), 'patients');
        $this->identities(Staff::query(), fn (Staff $s) => DemoPiiMasker::staffValues($s), 'staff');
    }

    protected function identities($query, callable $values, string $label): void
    {
        $count = 0;
        $query->withoutGlobalScopes()->chunkById(500, function ($models) use ($values, &$count) {
            foreach ($models as $model) {
                $fake = $values($model);
                if ($fake) {
                    $model->forceFill($fake)->saveQuietly();
                    $count++;
                }
            }
        });
        ($this->log)("Anonymised {$count} {$label}.");
    }

    protected function sideTables(): void
    {
        $this->rewrite('staff_next_of_kin', fn ($r) => [
            'full_name' => DemoPiiMasker::pick(DemoPiiMasker::FIRSTNAMES, 'nk-f', $r->id) . ' ' . DemoPiiMasker::pick(DemoPiiMasker::SURNAMES, 'nk-s', $r->id),
            'phone' => DemoPiiMasker::phone('nk', $r->id),
            'email' => 'kin' . $r->id . '@example.com',
            'address' => DemoPiiMasker::address('nk', $r->id),
        ]);
        $this->rewrite('payroll_items', fn ($r) => ['bank_account_number' => '00' . str_pad((string) (crc32('pb' . $r->id) % 100000000), 8, '0', STR_PAD_LEFT)]);
        $this->rewrite('patient_consents', fn ($r) => [
            'parent_guardian_name' => DemoPiiMasker::pick(DemoPiiMasker::FIRSTNAMES, 'g-f', $r->id) . ' ' . DemoPiiMasker::pick(DemoPiiMasker::SURNAMES, 'g-s', $r->id),
            'parent_guardian_nin' => 'DEMO' . str_pad((string) $r->id, 7, '0', STR_PAD_LEFT),
        ]);

        $this->uploads();

        foreach (['password_resets', 'failed_jobs'] as $table) {
            if (Schema::hasTable($table)) {
                $n = DB::table($table)->delete();
                ($this->log)("Deleted {$n} {$table} rows.");
            }
        }
    }

    /** Upload names become neutral: the stored record file and photo names, and attachments' original names. */
    public function uploads(): void
    {
        $this->rewrite('users', fn ($r) => array_filter([
            'old_records' => !empty($r->old_records) ? self::neutralFile('old-record', $r->id, $r->old_records) : null,
            'filename' => !in_array(strtolower((string) ($r->filename ?? '')), self::DEFAULT_AVATARS, true) ? 'avatar.png' : null,
        ]));
        foreach (self::UPLOAD_NAME_COLUMNS as $table => $columns) {
            $this->rewrite($table, function ($r) use ($columns) {
                $out = [];
                foreach ($columns as $c) {
                    if (!empty($r->{$c} ?? null)) {
                        $out[$c] = self::neutralFile('file', $r->id, $r->{$c});
                    }
                }

                return $out;
            });
        }
    }

    /** "Okafor Amina scan.PDF" => "file-12.pdf" (the extension is kept, the name is not). */
    public static function neutralFile(string $prefix, $id, string $original): string
    {
        $ext = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));

        return $prefix . '-' . $id . (preg_match('/^[a-z0-9]{1,5}$/', $ext) ? '.' . $ext : '');
    }

    /** Rewrite only the non-empty columns that exist. */
    protected function rewrite(string $table, callable $values): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        $columns = array_flip(Schema::getColumnListing($table));
        $count = 0;
        DB::table($table)->orderBy('id')->chunkById(500, function ($rows) use ($table, $values, $columns, &$count) {
            foreach ($rows as $row) {
                $update = array_filter($values($row), fn ($v, $k) => isset($columns[$k]) && !empty($row->{$k}), ARRAY_FILTER_USE_BOTH);
                if ($update) {
                    DB::table($table)->where('id', $row->id)->update($update);
                    $count++;
                }
            }
        });
        ($this->log)("Anonymised {$count} {$table} rows.");
    }

    protected function buildMaps(): void
    {
        DB::table('users')->select('id', 'surname', 'firstname', 'othername', 'email')->orderBy('id')
            ->chunkById(2000, function ($rows) {
                foreach ($rows as $r) {
                    $user = (new User())->setRawAttributes((array) $r, true);
                    $fake = DemoPiiMasker::userValues($user);
                    if (!$fake) {
                        continue; // demo account
                    }
                    $s = trim((string) $r->surname);
                    $f = trim((string) $r->firstname);
                    $o = trim((string) $r->othername);
                    $fs = $fake['surname'];
                    $ff = $fake['firstname'];
                    $fo = $fake['othername'] ?? '';
                    if (mb_strlen($s) >= 3 && mb_strlen($f) >= 3) {
                        $this->names[mb_strtolower("$s $f")] = "$fs $ff";
                        $this->names[mb_strtolower("$f $s")] = "$ff $fs";
                        if (mb_strlen($o) >= 3) {
                            $this->names[mb_strtolower("$s $f $o")] = trim("$fs $ff $fo");
                            $this->names[mb_strtolower("$f $o $s")] = trim("$ff $fo $fs");
                        }
                    }
                    if (!empty($r->email) && isset($fake['email'])) {
                        $this->emails[mb_strtolower($r->email)] = $fake['email'];
                    }
                }
            });
        ($this->log)('Name map: ' . count($this->names) . ' variants.');
    }

    /** Sweep every remaining text column of every table that has an `id` key. */
    protected function sweep(): void
    {
        $db = DB::getDatabaseName();
        $columns = DB::select(
            "SELECT c.TABLE_NAME t, c.COLUMN_NAME c FROM information_schema.COLUMNS c
             JOIN information_schema.TABLES tb ON tb.TABLE_SCHEMA = c.TABLE_SCHEMA AND tb.TABLE_NAME = c.TABLE_NAME AND tb.TABLE_TYPE = 'BASE TABLE'
             WHERE c.TABLE_SCHEMA = ? AND c.DATA_TYPE IN ('varchar','char','text','tinytext','mediumtext','longtext','json')
             AND c.CHARACTER_MAXIMUM_LENGTH >= 10",
            [$db]
        );
        $byTable = [];
        foreach ($columns as $col) {
            if (!in_array($col->t, self::SKIP_TABLES, true)) {
                $byTable[$col->t][] = $col->c;
            }
        }
        foreach ($byTable as $table => $cols) {
            if (!Schema::hasColumn($table, 'id')) {
                continue;
            }
            $changed = 0;
            DB::table($table)->select(array_merge(['id'], $cols))->orderBy('id')
                ->chunkById(1000, function ($rows) use ($table, $cols, &$changed) {
                    foreach ($rows as $row) {
                        $update = [];
                        foreach ($cols as $c) {
                            $v = $row->{$c};
                            if (!is_string($v) || $v === '') {
                                continue;
                            }
                            $new = $this->scrub($v);
                            if ($new !== $v) {
                                $update[$c] = $new;
                            }
                        }
                        if ($update) {
                            DB::table($table)->where('id', $row->id)->update($update);
                            $changed++;
                        }
                    }
                });
            if ($changed) {
                ($this->log)("Swept {$table}: {$changed} rows changed.");
            }
        }
    }

    /** Replace identities inside one text value (plain text, HTML or JSON). */
    public function scrub(string $text): string
    {
        $first = $text[0];
        if (($first === '{' || $first === '[') && is_array($json = json_decode($text, true))) {
            $new = json_encode($this->scrubJson($json), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $new === json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ? $text : $new;
        }
        // JSON saved as a JSON string (double-encoded attachment lists): scrub the inner JSON.
        if ($first === '"' && is_string($inner = json_decode($text, true)) && $inner !== '' && in_array($inner[0], ['{', '['], true)) {
            $new = $this->scrub($inner);

            return $new === $inner ? $text : json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $this->scrubPlain($text);
    }

    protected function scrubJson(array $data): array
    {
        foreach ($data as $k => $v) {
            $key = is_string($k) ? strtolower($k) : null;
            if (is_array($v)) {
                $data[$k] = $this->scrubJson($v);
            } elseif (is_string($v) && $v !== '') {
                $data[$k] = $key ? $this->fakeForKey($key, $v) ?? $this->scrubPlain($v) : $this->scrubPlain($v);
            }
        }

        return $data;
    }

    protected function fakeForKey(string $key, string $value): ?string
    {
        if (self::isFictional($key, $value)) {
            return $value; // already one of ours, not drawn again
        }
        $seed = (int) crc32($key . ':' . $value);
        if (in_array($key, ['surname', 'last_name'], true)) {
            return DemoPiiMasker::pick(DemoPiiMasker::SURNAMES, 'j', $seed);
        }
        if (in_array($key, self::NAME_KEYS, true)) {
            return DemoPiiMasker::pick(DemoPiiMasker::FIRSTNAMES, 'j', $seed);
        }
        if (in_array($key, self::FULLNAME_KEYS, true) && $key !== 'name') {
            return DemoPiiMasker::pick(DemoPiiMasker::SURNAMES, 'js', $seed) . ' ' . DemoPiiMasker::pick(DemoPiiMasker::FIRSTNAMES, 'jf', $seed);
        }
        if (in_array($key, self::PHONE_KEYS, true)) {
            return DemoPiiMasker::phone('j', $seed);
        }
        if (in_array($key, self::ADDRESS_KEYS, true)) {
            return DemoPiiMasker::address('j', $seed);
        }
        if (in_array($key, self::ID_KEYS, true)) {
            return 'DEMO-' . strtoupper(substr(md5($key . $value), 0, 8));
        }
        if (in_array($key, self::FILE_KEYS, true) && preg_match('/\.[A-Za-z0-9]{1,5}$/', $value)) {
            return self::neutralFile('file', crc32($value) % 1000000, $value);
        }
        if ($key === 'email' && !in_array(strtolower($value), $this->keepEmails, true)) {
            return $this->emails[strtolower($value)] ?? 'person' . ($seed % 1000000) . '@example.com';
        }

        return null;
    }

    /**
     * True when a JSON identity value can only be one of ours: 0700 phones, DEMO ids, neutral file names,
     * example emails. Names and addresses are never assumed fictional, because real people share them
     * ("Ibrahim Musa", "12 Zaria Road, Jos"); those are drawn again on every run.
     */
    public static function isFictional(string $key, string $value): bool
    {
        if (in_array($key, self::PHONE_KEYS, true)) {
            return (bool) preg_match('/^(\+234|0)700/', $value);
        }
        if (in_array($key, self::ID_KEYS, true)) {
            return str_starts_with($value, 'DEMO');
        }
        if (in_array($key, self::FILE_KEYS, true)) {
            return (bool) preg_match('/^(file|old-record)-\d+(\.[a-z0-9]{1,5})?$/', $value);
        }

        return $key === 'email' && (str_ends_with(strtolower($value), '@example.com') || str_ends_with(strtolower($value), '@demo.corestream.ng'));
    }

    protected function scrubPlain(string $text): string
    {
        $text = DemoPiiMasker::scrubText($text, $this->keepPhones);

        $text = preg_replace_callback('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', function ($m) {
            $e = strtolower($m[0]);
            if (in_array($e, $this->keepEmails, true) || str_ends_with($e, '@example.com') || str_ends_with($e, '@demo.corestream.ng')) {
                return $m[0];
            }

            return $this->emails[$e] ?? 'person' . (crc32($e) % 1000000) . '@example.com';
        }, $text) ?? $text;

        return $this->replaceNames($text);
    }

    /** Replace runs of two or three words that form a real full name (any case). */
    protected function replaceNames(string $text): string
    {
        if (!$this->names || !preg_match_all("/\p{L}[\p{L}'’-]*/u", $text, $m, PREG_OFFSET_CAPTURE)) {
            return $text;
        }
        $words = $m[0];
        $out = '';
        $pos = 0;
        $n = count($words);
        for ($i = 0; $i < $n - 1; $i++) {
            foreach ([3, 2] as $len) {
                if ($i + $len > $n) {
                    continue;
                }
                $parts = [];
                $ok = true;
                for ($j = 0; $j < $len; $j++) {
                    $parts[] = $words[$i + $j][0];
                    if ($j > 0) {
                        $gapStart = $words[$i + $j - 1][1] + strlen($words[$i + $j - 1][0]);
                        $gap = substr($text, $gapStart, $words[$i + $j][1] - $gapStart);
                        if (!preg_match('/^[ \t]{1,3}$/', $gap)) {
                            $ok = false;

                            break;
                        }
                    }
                }
                if (!$ok) {
                    continue;
                }
                $key = mb_strtolower(implode(' ', $parts));
                if (isset($this->names[$key])) {
                    $start = $words[$i][1];
                    $last = $words[$i + $len - 1];
                    $end = $last[1] + strlen($last[0]);
                    $original = substr($text, $start, $end - $start);
                    $fake = $this->names[$key];
                    if ($original === mb_strtoupper($original)) {
                        $fake = mb_strtoupper($fake);
                    }
                    $out .= substr($text, $pos, $start - $pos) . $fake;
                    $pos = $end;
                    $i += $len - 1;

                    break;
                }
            }
        }

        return $out . substr($text, $pos);
    }

    protected function split(string $list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $list))));
    }
}
