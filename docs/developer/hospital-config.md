# Hospital Configuration Developer Reference

<span class="badge-role">AUTHORITATIVE ROLE GUARD: SUPERADMIN | ADMIN</span>

## 1. Architecture & Per-Category Saving

Hospital Configuration is backed by `App\Models\ApplicationStatu` (`application_status` singleton row) and `App\Services\HospitalConfigService`.

* **Web Routes (`routes/web.php`, middleware `auth`, `role:SUPERADMIN|ADMIN`):**
  * `GET /hospital-config` → `HospitalConfigController@index` (`hospital-config.index`)
  * `PUT /hospital-config/category/{category}` → `HospitalConfigController@updateCategory` (`hospital-config.update-category`)
  * `PUT /hospital-config` → `HospitalConfigController@update` (`hospital-config.update`, delegates to `updateCategory()` when `config_category` is present, or `updateAll()` for legacy full-form callers)
  * `POST /hospital-config/test-wecare` → `HospitalConfigController@testWeCare`
  * SDK client & token routes: `storeSdkClient`, `toggleSdkClient`, `rotateSdkClientSecret`, `deleteSdkClient`, `revokeSdkToken`.

* **Category Isolation (`HospitalConfigService`):**
  * Defines 9 canonical categories in `HospitalConfigService::CATEGORIES`: `branding`, `clinical`, `billing`, `diagnostics_pharmacy`, `printing_locale`, `comms`, `ai`, `integrations`, `system`.
  * `updateCategory($category, $request, $actor)` validates and evaluates boolean checkboxes **only** for `$category`, preventing partial saves from resetting checkboxes in other categories.
  * Handles both HTML form checkboxes (`$request->has($key)`) and JSON API booleans (`$request->boolean($key)`).
  * Calls `clearAppSettingsCache()` after every save.
  * `system` category includes automated backup controls (`auto_backup_enabled`, `auto_backup_compression`, `auto_backup_prune_enabled`, `auto_backup_retention_days`, `auto_backup_replicate_external`) respected by `AppServiceProvider` pseudo-cron and `App\Console\Commands\DatabaseBackup` (`db:backup`).

## 2. Web UI Structure

* **Main View:** `resources/views/admin/hospital-config/index.blade.php`
* **Category Partials (`resources/views/admin/hospital-config/partials/`):** `_cat_branding`, `_cat_clinical`, `_cat_billing`, `_cat_diagnostics_pharmacy`, `_cat_printing_locale`, `_cat_comms`, `_cat_ai`, `_cat_integrations`, `_cat_system`, `_modals`.
* **Assets:**
  * `public/css/hospital-config.css` (uses `--hospital-primary` / `--hospital-primary-rgb` CSS variables with fallbacks)
  * `public/js/hospital-config.js` (category rail, live cross-category search `#config-search`, legacy hash aliases `#general-settings`, `#consent-template`, `#llm-settings`, `#wecare-settings`, `#sdk-settings`, dirty tracking, CKEditor 5, `syncDoseModeRow()`)
  * `public/js/wecare-config.js`, `public/js/hospital-config-sdk.js`

## 3. Mobile API (`native_clients/client_app`)

* **Route Group (`routes/api.php`):** `prefix('mobile/admin/hospital-config')`, middleware `['auth:sanctum', 'native.workspace:admin.hospital_config', 'mobile.json']`.
* **Controller:** `App\Http\Controllers\API\MobileHospitalConfigController`
  * `GET /api/mobile/admin/hospital-config` → `HospitalConfigService::getStructuredPayload()` (masks encrypted LLM API keys)
  * `PUT /api/mobile/admin/hospital-config/category/{category}` → `HospitalConfigService::updateCategory()`
  * `POST /api/mobile/admin/hospital-config/test-wecare`
  * `POST /api/mobile/admin/hospital-config/sdk-clients`, `toggle`, `rotate`, `DELETE`, `sdk-tokens/{jti}/revoke`
* **Flutter Screen:** `native_clients/client_app/lib/features/admin/hospital_config_screen.dart` + `lib/core/api/hospital_config_api.dart`, registered in `native_screens.dart` under `'admin.hospital_config'`.

## 4. Testing Verification

```bash
node --check public/js/hospital-config.js
node --check public/js/hospital-config-sdk.js
node --check public/js/wecare-config.js
make lint
vendor/bin/phpunit tests/Feature/Config/HospitalConfigTest.php
vendor/bin/phpunit tests/Feature/Config/HospitalConfigCategoryTest.php
```
