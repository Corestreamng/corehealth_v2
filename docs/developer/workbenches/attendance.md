# Attendance Clocking — Developer API & Architecture Reference

## Architecture & Key Services

| Layer | Implementation | Notes |
|---|---|---|
| Core Business Logic | `App\Services\AttendanceService` | Facility timezone normalization, shift state (`clockIn`, `clockOut`, `punch`), daily/monthly rollups, payroll feed, immutable adjustments & corrections |
| Fingerprint Matcher | `App\Services\Attendance\FingerprintMatcher` | Facade choosing `ZktecoFfiMatcher` when native SDK `.so`/`.dll` exists, otherwise `SimpleFingerprintMatcher` (including `WEBUSB_FP_V2:` centroid-aligned `16x20` Pearson matching) |
| Native SDK FFI | `App\Services\Attendance\ZktecoFfiMatcher` | `ZKFPM_DBInit/DBAdd/DBMatch/DBIdentify/DBMerge` (`libzkfp.so`, enforcing `$outLen <= 2048`) + `BIOKEY_EXTRACT_GRAYSCALEDATA` (`libzkfinger10.so`) |
| Web Workbench Controller | `App\Http\Controllers\HR\AttendanceWorkbenchController` | HR views, Fingerprint Enrollment Hub (`/hr/attendance/biometrics`), `biometricsStaffDirectory`, exceptions, monthly CSV export, policies, terminals, corrections, biometric extract/merge/enroll |
| ESS Controller | `App\Http\Controllers\HR\EssAttendanceController` | Own-staff summary, today snapshot (`has_fingerprint`), biometric-enforced clock-in/out (`422` `fingerprint_required` / `fingerprint_mismatch` when enrolled), correction requests |
| Terminal & Mobile API Controller | `App\Http\Controllers\API\AttendanceApiController` | Public `instance-info`, bearer-token terminals (`/api/attendance/*`), Sanctum kiosk (`/api/mobile/attendance/*`) & web kiosk JSON endpoints |
| WebUSB Scanner Driver | `public/js/webusb-zkteco.js` | Browser WebUSB (`0x1b55` ZKTeco devices): reads EEPROM calibration/exposure/LED parameters, checks GPIO `0x55` for ZK9500 MCU mode (`0xc0/0xea` `300x375` capture), and supports full-platen `0x40/0xe5` fallback |

---

## Web Routes (`routes/hr.php` under `/hr/attendance`)

| Method | URI | Name | Middleware / Guard |
|---|---|---|---|
| `GET` | `/hr/attendance/terminal` | `hr.attendance.terminal` | `role:ATTENDANCE\|HR MANAGER\|ADMIN\|SUPERADMIN` |
| `GET` | `/hr/attendance/terminal/info` | `hr.attendance.terminal.info` | `role:ATTENDANCE\|HR MANAGER\|ADMIN\|SUPERADMIN` |
| `GET` | `/hr/attendance/terminal/staff-lookup` | `hr.attendance.terminal.staff-lookup` | `role:ATTENDANCE\|HR MANAGER\|ADMIN\|SUPERADMIN` |
| `POST` | `/hr/attendance/terminal/fingerprint/verify` | `hr.attendance.terminal.verify` | `role:ATTENDANCE\|HR MANAGER\|ADMIN\|SUPERADMIN` |
| `POST` | `/hr/attendance/terminal/fingerprint/identify` | `hr.attendance.terminal.identify` | `role:ATTENDANCE\|HR MANAGER\|ADMIN\|SUPERADMIN` |
| `POST` | `/hr/attendance/terminal/clock-in` | `hr.attendance.terminal.clock-in` | `role:ATTENDANCE\|HR MANAGER\|ADMIN\|SUPERADMIN` |
| `POST` | `/hr/attendance/terminal/clock-out` | `hr.attendance.terminal.clock-out` | `role:ATTENDANCE\|HR MANAGER\|ADMIN\|SUPERADMIN` |
| `GET` | `/hr/attendance/` | `hr.attendance.index` | `permission:attendance.workbench.access\|attendance.view-all` |
| `GET` | `/hr/attendance/overview` | `hr.attendance.overview` | `permission:attendance.workbench.access\|attendance.view-all` |
| `GET` | `/hr/attendance/exceptions` | `hr.attendance.exceptions` | `permission:attendance.workbench.access\|attendance.view-all` |
| `GET` | `/hr/attendance/staff/{staff}/events` | `hr.attendance.staff-events` | `permission:attendance.view-all\|attendance.adjust\|attendance.workbench.access` |
| `GET` | `/hr/attendance/staff-monthly` | `hr.attendance.staff-monthly` | `permission:attendance.view-all` |
| `GET` | `/hr/attendance/staff-monthly/data` | `hr.attendance.staff-monthly.data` | `permission:attendance.view-all` |
| `GET` | `/hr/attendance/staff-monthly/export` | `hr.attendance.staff-monthly.export` | `permission:attendance.view-all` |
| `GET` | `/hr/attendance/policies` | `hr.attendance.policies` | `permission:attendance.policy.manage\|attendance.workbench.access` |
| `PUT` | `/hr/attendance/policies` | `hr.attendance.policies.update` | `permission:attendance.policy.manage` |
| `GET` | `/hr/attendance/terminals` | `hr.attendance.terminals` | `permission:attendance.terminal.manage` |
| `POST` | `/hr/attendance/terminals` | `hr.attendance.terminals.store` | `permission:attendance.terminal.manage` |
| `POST` | `/hr/attendance/terminals/{terminal}/reissue` | `hr.attendance.terminals.reissue` | `permission:attendance.terminal.manage` |
| `POST` | `/hr/attendance/terminals/{terminal}/revoke` | `hr.attendance.terminals.revoke` | `permission:attendance.terminal.manage` |
| `POST` | `/hr/attendance/adjustments` | `hr.attendance.adjust` | `permission:attendance.adjust` |
| `GET` | `/hr/attendance/corrections` | `hr.attendance.corrections` | `permission:attendance.adjust` |
| `POST` | `/hr/attendance/corrections/{correction}/review` | `hr.attendance.corrections.review` | `permission:attendance.adjust` |
| `GET` | `/hr/attendance/biometrics` | `hr.attendance.biometrics` | `permission:attendance.fingerprint.enroll` |
| `GET` | `/hr/attendance/biometrics/staff-data` | `hr.attendance.biometrics.staff-data` | `permission:attendance.fingerprint.enroll` |
| `POST` | `/hr/attendance/biometrics/extract` | `hr.attendance.biometrics.extract` | `permission:attendance.fingerprint.enroll` |
| `POST` | `/hr/attendance/biometrics/merge` | `hr.attendance.biometrics.merge` | `permission:attendance.fingerprint.enroll` |
| `GET` | `/hr/attendance/biometrics/{staff}/status` | `hr.attendance.biometrics.status` | `permission:attendance.fingerprint.enroll` |
| `POST` | `/hr/attendance/biometrics/{staff}/enroll` | `hr.attendance.biometrics.enroll` | `permission:attendance.fingerprint.enroll` |
| `DELETE` | `/hr/attendance/biometrics/{staff}` | `hr.attendance.biometrics.remove` | `permission:attendance.fingerprint.enroll` |

---

## Native Client API Routes (`routes/api.php`)

### Dedicated Kiosk Workspace (`/api/mobile/attendance`, middleware `['auth:sanctum', 'native.workspace:attendance', 'mobile.json']`)
- `GET /terminal-info` → `AttendanceApiController@terminalOverview`
- `GET /staff/lookup` → `AttendanceApiController@staffLookup`
- `POST /fingerprint/verify` → `AttendanceApiController@verifyFingerprint` (`FingerprintMatcher::matchWithOptionalGrayscale`: matches `sample` or extracts matching format from `image_base64` + `width`/`height` for WebUSB V2 ↔ native SDK cross-compatibility; returns **HTTP `422`** with `passed: false` on mismatch, reserving `401` strictly for token auth)
- `POST /fingerprint/identify` → `AttendanceApiController@identifyFingerprint` (`FingerprintMatcher::identifyWithOptionalGrayscale`: 1:N match across mixed WebUSB V2 and native SDK templates; returns `passed`, `matched`, `confidence`, `staff_id`, `current_status`, and **HTTP `422`** when unmatched so kiosk bearer sessions are preserved)
- `POST /clock-in` / `POST /clock-out` → `AttendanceApiController@clockIn` / `clockOut`

### ESS Self-Service (`/api/mobile/hr/ess/my-attendance*`, middleware `native.workspace:staff_workspace`)
- `GET /my-attendance` → `EssAttendanceController@index`
- `GET /my-attendance/data` → `EssAttendanceController@data`
- `GET /my-attendance/today` → `EssAttendanceController@today`
- `POST /my-attendance/clock-in` / `/clock-out` → `EssAttendanceController@clockIn` / `clockOut`
- `POST /my-attendance/correction` → `EssAttendanceController@requestCorrection`

### HR Attendance (`/api/mobile/hr/attendance/*`, middleware `native.workspace:hr`)
- `GET /overview`, `/exceptions`, `/staff/{staff}/events`, `/payroll-summary`, `/staff-monthly/data`
- `GET /staff-list` → `AttendanceWorkbenchController@biometricsStaffDirectory` (returns `{ success, data: [{ id, name, employee_id, unit, enrolled, sdk_version, enrolled_at }] }`)
- `GET|PUT /policy`, `GET|POST /terminals`, `POST /terminals/{terminal}/{reissue,revoke}`
- `GET /corrections`, `POST /corrections/{correction}/review`, `POST /adjustments`
- `GET /biometrics/{staff}`, `POST /biometrics/extract`, `POST /biometrics/merge`, `POST /biometrics/{staff}/enroll`, `DELETE /biometrics/{staff}`

---

## Database Models
- `App\Models\Attendance\AttendancePolicy`: `name`, `expected_in_time`, `expected_out_time`, `grace_period_minutes`, `min_half_day_minutes`, `is_default`.
- `App\Models\Attendance\AttendanceTerminal`: `name`, `terminal_code`, `platform` (`android|windows|web|unknown`), `token_hash`, `location_note`, `is_active`, `registered_by`, `last_seen_at`.
- `App\Models\Attendance\AttendanceEvent`: `staff_id`, `event_type` (`clock_in|clock_out`), `event_at`, `source` (`terminal|ess|adjustment`), `terminal_id`, `verification_method`, `verification_passed`, `is_voided`, `idempotency_key`.
- `App\Models\Attendance\AttendanceDailySummary`: `staff_id`, `work_date`, `first_in_at`, `last_out_at`, `total_minutes`, `late_minutes`, `status`.
- `App\Models\Attendance\AttendanceCorrection`: `staff_id`, `work_date`, `correction_type`, `proposed_value`, `reason`, `status`, `requested_by`, `reviewed_by`, `reviewed_at`, `review_notes`.
- `App\Models\Attendance\StaffFingerprintTemplate`: `staff_id`, `template_data` (encrypted `Crypt`), `sdk_version`, `enrolled_by`, `enrolled_at`.

---

## Cross-Platform Native Scanner Integration (`native_clients/client_app`)

- **Platform Split**: `lib/core/biometrics/zk_scanner_service.dart` exports shared pure-Dart types (`zk_scanner_types.dart`) and conditionally loads `zk_scanner_io.dart` (Windows/Linux/Android native USB/FFI + `MethodChannel`) or `zk_scanner_web.dart` (Web stub with zero `dart:ffi`/`dart:io` imports so Flutter Web builds succeed cleanly). Desktop FFI `Isolate.run(...)` calls extract all primitives into local scalars to avoid capturing `ChangeNotifier` state across isolates.
- **Windows**: `windows/CMakeLists.txt` bundles `windows/zkfinger/*.dll` + `ZKFPSensors/*.dll`. `ZkScannerService` calls `libzkfp.dll` (`ZKFPM_Init`, `ZKFPM_GetDeviceCount`, `ZKFPM_OpenDevice`, `ZKFPM_AcquireFingerprint`, `ZKFPM_DBMerge`, `ZKFPM_DBMatch`) via `dart:ffi`.
- **Linux (`amd64` + `arm64`)**: `linux/CMakeLists.txt` builds `libcorehealth_zk_linux.so` from `linux/zkfinger/corehealth_zk_linux.c` (linked with `dl`, `m`, `pthread`) and bundles x86_64 sibling ZKTeco `.so` libs (`libzkfp.so`, `libzkfinger10.so`, `libidkit.so.2`, `libsilkidcap.so`, `libiomp5.so`, `libcrypto.so.0.9.8`, `libusb-0.1.so.4`). Supports both legacy sensors via `libzkfp.so` and `ZK9500` (`0x1b55:0x0124`) via `libusb-1.0` (`libsilkidcap` GPIO/EEPROM init + `0xc0/0xea` `ZKFPI_DetImage` `300×375` full-platen capture + `0xe5` fast fallback). Mode 2 template merging calls bounded `BIOKEY_GENTEMPLATE_SP` (`<= 2048` bytes, never the unbounded `BIOKEY_MERGE_TEMPLATE` container packer), validates `50..2048` byte bounds into zero-padded stack buffers, and serializes SDK access with `pthread_mutex_t g_zk_mutex` across Dart isolates.
- **Session Guard Resilience**: `ApiResult.fromResponse()` (`lib/core/api/encounter_api_service.dart`) ignores `401` payloads containing biometric keys (`matched` or `passed`), preventing accidental kiosk logout even against unpatched servers.
- **Android**: `ZkFingerprintChannel.kt` integrates `zkandroidfpreader.jar`, `zkandroidfingerservice.jar`, and `jniLibs/{arm64-v8a,armeabi-v7a}/*.so` using USB Host OTG (`MethodChannel` `com.corehealth.client/zkfinger` & `EventChannel` `com.corehealth.client/zkfinger_events`).
- **Release CI Workflows (`.github/workflows/release.yml`)**: Automated release builds on `v*` tags and `workflow_dispatch` for core Web Docker (`linux/amd64`, `linux/arm64`), Flutter Client Web (`tar.gz` + Nginx Docker), Android (`apk`, split-per-abi, `aab`), Linux (`amd64`, `arm64`), and macOS (`arm64`, `intel-x64`).

---

## Testing
- PHPUnit backend & mobile parity:
  - `vendor/bin/phpunit tests/Feature/HR/AttendanceModuleTest.php`
  - `vendor/bin/phpunit tests/Feature/NativeClient/AttendanceMobileTest.php`
  - `vendor/bin/phpunit tests/Feature/NativeClient/WorkspaceRegistryParityTest.php`
- Flutter UI, responsive (`390x844`, `900x1200`, `1440x900`) & multi-platform builds:
  - `flutter analyze --no-fatal-infos`
  - `flutter test`
  - `flutter build web --release` / `flutter build linux --release` / `flutter build apk --debug`
