# Demo Mode: Specification

User guide: [Try the Live Demo](/user-guides/try-the-demo). Related: [Public Pages & Metadata](/developer/public-pages).

A non-branded install is the public CoreHealth demo. It offers one-tap logins for every sidebar role, shows every patient and staff identity masked, and returns to a fixed baseline every midnight. A branded install (every facility) has none of this.

## 1. Activation

`App\Services\Demo\DemoMode::active()` is true only when the install's own Hospital Config has `show_branded_homepage = 0` (read with `appsettings()`). Null counts as branded, and a `?branded=0` preview never counts. Every demo feature checks it on each request:

| Feature | Branded install | Demo install |
|---|---|---|
| Demo panel on `/login`, `POST /demo/login/{key}`, `GET /demo-accounts.json` | Absent / 404 | On |
| Typed demo credentials (web and staff app) | Rejected like any unknown login, nothing created | Account created or restored, then signed in |
| `MaskDemoPii` middleware | Passes through untouched | Masks identities |
| `demo:refresh` (scheduled 00:00) | Does nothing | Restores the baseline, if one exists |
| `demo:snapshot` | Refused | Anonymises and saves the baseline |

## 2. Demo accounts (`config/demo-accounts.json`)

```json
{
  "password": "…",
  "keep_emails": ["sysadmin@mail.com"],
  "accounts": [
    { "key": "doctor", "role": "DOCTOR", "label": "Doctor", "email": "doctor@demo.corestream.ng",
      "surname": "Demo", "firstname": "Doctor", "category": 21, "workspace": "Consultations, …" }
  ]
}
```

- One account per role guarded in `resources/views/admin/partials/sidebar/` (17 roles; the aliases `super-admin` and `Receptionist` are covered by `SUPERADMIN` and `RECEPTIONIST`). A test fails if an account's role is not a sidebar role.
- `category` is the `users.is_admin` user category (20 Receptionist, 21 Doctor, 22 Nurse, 23 Pharmacist, 24 Lab, 25 Others); the `User` observer creates the staff profile.
- `keep_emails`: accounts whose email (sign-in) is never masked or anonymised, such as the install's own administrator.
- **`DemoMode::ensure($account)`** runs on every demo sign-in. It creates the role if missing (`Role::findOrCreate`), then creates or restores the user: names, category, `status = 1`, the published password, that one role only (`syncRoles`), and an active staff profile. Whatever a visitor changed on a demo account is undone at the next sign-in.

## 3. Sign-in paths

| Path | Code |
|---|---|
| One-tap button | `DemoLoginController@login` (`POST /demo/login/{key}`, `guest`, `throttle:30,1`): `ensure()` → `StaffLoginPolicy::refusal()` → `Auth::login` |
| Typed on the web form | `LoginController::attemptLogin()` calls `DemoMode::prepareLogin()` first |
| Staff app | `API\MobileAuthController@staffLogin` calls `DemoMode::prepareLogin()` first; demo accounts skip the "revoke other app tokens" step, since many visitors share them |
| Machine-readable list | `DemoLoginController@accounts` (`GET /demo-accounts.json`), also summarised in `/llms.txt` |

`prepareLogin()` only acts when the password matches the published one, so a wrong password behaves exactly like any failed login.

The panel is `resources/views/auth/partials/_demo_logins.blade.php` with `public/css/demo-logins.css`: two buttons per row on a phone (three from 900px), 56px targets, and the credentials in a `<details>` block. On demo installs the email field loses `autofocus`, so the page opens at the panel. "Try a live demo" on the non-branded welcome page links to `/login#demo-logins`.

## 4. Identity masking

`App\Http\Middleware\MaskDemoPii` (global middleware, after `AddRobotsTag`) calls `DemoPiiMasker::register()`, which hooks Eloquent `retrieved` on three models:

| Model | Masked fields | Left as is |
|---|---|---|
| `User` (except demo accounts) | `surname`, `firstname`, `othername`, `email` (`person{id}@example.com`; not for `keep_emails`) | role, category, status |
| `Patient` | `phone_no`, `address`, `next_of_kin_name`, `next_of_kin_phone`, `next_of_kin_address`, `hmo_no` | sex, date of birth, blood group, genotype, file number, clinical data |
| `Staff` | phone, home and permanent addresses, emergency contact, national ID, bank account, tax and pension IDs, licence number | job, department, dates |

- **Deterministic:** values come from the record id (`crc32`), so a patient has the same fictional name on every screen, print and API response.
- **Never written back:** masked values are set with `setRawAttributes(…, true)` and become the model's original state. A save writes only the fields the user really changed (tested).
- **Phones:** fictional numbers are in the `0700` range, which is never a Nigerian mobile number.
- **Backstop:** HTML, JSON, text and CSV responses (not `/docs`, not file downloads) pass through `scrubText()`, which replaces any remaining Nigerian mobile number (`0[789][01]…`, `+234…`), except the numbers the install publishes (vendor phone, Hospital Config `contact_phones`).
- Values read with the query builder (joins in some reports) are not masked by the hooks; the baseline itself is anonymised (§5), so those values are fictional too once `demo:snapshot` has run.

**Settings lock.** When a demo account saves Hospital Config, `show_branded_homepage` and the listing fields (`seo_*`) are ignored, so a visitor cannot turn demo mode, and with it the masking, off.

## 5. Baseline and nightly reset

| Command | Does |
|---|---|
| `php artisan demo:snapshot` | Demo installs only, asks for confirmation (`--force` skips it). Anonymises the database with `PiiAnonymiser` (§5a; `--skip-anonymise` if the data is already fictional), ensures the demo accounts, then dumps the database to `storage/app/demo/baseline-<database>.sql.gz` with a `.json` stamp naming the database. |
| `php artisan demo:refresh` | Scheduled `dailyAt('00:00')`, `withoutOverlapping`. On a demo install with a baseline for this same database: restores it (`gunzip \| mysql`), clears the cache and settings, and ensures the demo accounts. Otherwise prints why and does nothing. |

`App\Services\Demo\DemoDatabase` runs `mysqldump` / `mysql` through `bash -o pipefail`, passing connection details as environment variables (`MYSQL_PWD`), never in the command line. `storage/app/` is git-ignored.

**Safety:** no baseline means no reset. A facility that previews or briefly switches to the non-branded page is never wiped, because nobody ran `demo:snapshot` there, and a baseline is never restored into a database with another name.

## 5a. Permanent anonymisation (`pii:anonymise`)

`php artisan pii:anonymise [--database=NAME] [--force] [--skip-text]` runs `App\Services\Demo\PiiAnonymiser` on any database except in production (`APP_ENV=production` is refused). Use it on development, test and demo copies so they hold no real people. It does not depend on demo mode, so it also works on the branded test database.

| Step | What changes |
|---|---|
| Identity columns | `users`, `patients`, `staff`: the same fictional values the masker shows (§4), saved quietly. `staff_next_of_kin`, `payroll_items.bank_account_number`, `patient_consents` guardian name and NIN. |
| Free-text sweep | Every other text and JSON column of every table with an `id`. Real full names (two or three words, either order, any case) become that person's fictional name. Nigerian mobile numbers and email addresses are replaced, except the vendor's and Hospital Config's published contacts. Identity keys inside JSON (`surname`, `phone_no`, `address`, …, as in audit trails) are rewritten. |
| Upload names | Uploaded files are often named after the patient ("Okafor Amina scan.pdf", phone photo names). `users.old_records` becomes `old-record-<id>.<ext>`, uploaded photos (`users.filename`) fall back to `avatar.png`, and the original names in `hr_attachments`, `chat_attachments`, `procedure_attachments`, `bank_statement_imports` and the lab and imaging attachment lists (also when saved double-encoded) become `file-<n>.<ext>`. Stored paths are kept. |
| Deleted | `password_resets` and `failed_jobs` rows. |

Settings (`application_status`), roles, permissions, queued jobs and framework tables are left alone. Writes bypass observers and audits; only identity text changes, never amounts or stock. A single first name in free text ("seen by Dr. Daniel") cannot be told apart from an ordinary word and is not replaced. Running it again keeps everything fictional. Identity columns, phones, ID numbers, file names and emails stay as they are; names and addresses inside JSON audit trails are drawn again, because a real "Ibrahim Musa" or "12 Zaria Road, Jos" cannot be told apart from a fictional one.

**Seed dumps.** The committed seeds (`database/dumps/_corehealth_db_v2_test.sql.gz` for CI and Docker, and the Super Admin's `core/_corehealth_db_v2_test.sql` for new installs) were produced this way. To refresh one, export it from an anonymised database only, never from a facility copy. Facility backups made by the Super Admin (`storage/backups/`) are git-ignored. Real data was removed from the history of every repository on 2026-12-04; anything committed again would have to be removed the same way.

## 6. Setting up the demo install (runbook)

Rehearsed end to end on a local copy (2026-12-05). Run on the product install only (`corehealth.corestream.ng`); never on a facility.

1. **Deploy and migrate.** Pull the release, `composer install --no-dev`, `php artisan migrate --force`, `php artisan config:cache && php artisan route:cache`, `npm run docs:build`. Check `public/robots.txt` does not exist.
2. **Fictional data.** The database must hold no real people. Load an anonymised copy, or let step 4 anonymise it (it runs `pii:anonymise` first).
3. **Switch the kind.** Hospital Config → **Show Branded Homepage** off. `/` now shows the product page and `/login` the role panel.
4. **Baseline.** `php artisan demo:snapshot --force`. It ends with `Baseline saved: storage/app/demo/baseline-<database>.sql.gz`. Repeat only when the demo content is deliberately changed.
5. **Scheduler.** Cron `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`; `php artisan schedule:list` shows `demo:refresh` at `0 0 * * *`.
6. **Checks** (all must pass):
   - `/`, `/robots.txt`, `/sitemap.xml`, `/llms.txt` answer 200 with no `X-Robots-Tag`; `/login`, `/home`, `/demo-accounts.json` carry `X-Robots-Tag: noindex, nofollow`.
   - `/demo-accounts.json` lists every role; each one-tap button lands on `/home`; a typed demo login works and a wrong password fails; the staff app signs in with a demo account.
   - Change something as a visitor (a password, a role, a deleted record), run `php artisan demo:refresh`, and see it restored.
   - The page's JSON-LD passes Google's Rich Results Test.

**Rollback.** Switch **Show Branded Homepage** back on: demo logins, masking and the nightly reset stop at once (a branded install never restores a baseline). Delete `storage/app/demo/` to remove the baseline.

**Facility installs** need none of this; there `demo:snapshot` and `demo:refresh` refuse and change nothing.

## 7. Tests

`tests/Feature/Demo/DemoModeTest.php`:
- every sidebar role has exactly one account;
- branded installs: 404s, no panel, typed credentials rejected on the web and in the app, nothing masked, `demo:refresh` is a no-op and `demo:snapshot` is refused;
- one-tap sign-in creates the account with its role, and restores the role and password changed by a visitor;
- typed sign-in on the web and in the app, and the JSON list;
- masking is deterministic and never written back, and demo accounts keep their names;
- the phone backstop keeps published numbers and codes;
- a demo Super Admin cannot switch the install to branded.

`tests/Feature/Demo/PiiAnonymiserTest.php`: names in any case and order, phones and emails (published ones kept), JSON identity keys, upload names (also double-encoded lists), untouched text, refusal in production.
