# Modular Workbench & Core Application Architecture

CoreHealth v2 is engineered as a monolithic Laravel 8 fullstack web application following a modular workbench design pattern.

---

## 1. Modular Workbench Architecture Pattern

To prevent unmaintainable monolithic Blade files (which historically exceeded 15,000 lines), all hospital workbenches strictly enforce a 4-part modular structure:

```mermaid
flowchart TD
    A["Main Blade View: workbench.blade.php<br/>(Extends admin.layouts.app - Structural HTML only)"]
    A --> B["Partials: partials/_modals.blade.php<br/>(Dialogs & Intake Forms)"]
    A --> C["Partials: partials/_scripts.blade.php<br/>(Injects window.WORKBENCH_CONFIG)"]
    C --> D["Standalone JS Module: public/js/{module}-workbench.js<br/>(Consumes config, verified with node --check)"]
    A --> E["Standalone CSS Module: public/css/{module}-workbench.css<br/>(Custom properties & layout)"]
```

### Constraints:
1. **No Inline Scripts or Styles exceeding 10 lines**: Any `<style>` or `<script>` block in a Blade file must not exceed 10 lines. Front-end logic belongs in standalone modules under `public/js/` and styles in `public/css/`.
2. **Dynamic Hospital Theme Variables**: Colors are defined in the master layout (`resources/views/admin/layouts/app.blade.php`) and referenced via CSS variables:
   - `var(--hospital-primary, #011b33)`
   - `rgba(var(--hospital-primary-rgb, 1, 27, 51), 0.1)`
   - Never place unparsed Blade syntax (e.g. <span v-pre><code>{{ $hosColor }}</code></span>) inside static `.css` files.
3. **Zero-Scroll Viewport Locking**: Workbenches declare `@section('is_workbench', true)` and `@section('body_class', 'is-workbench has-workbench')` to lock the outer desktop viewport to `100vh` and suppress standard headers and marketing footers.

---

## 2. Directory Layout & Key Namespaces

```
app/
├── Console/Commands/     # Domain CLI commands (sync-prices, corehms:backfill)
├── Contracts/            # Typed event & sync interfaces (CoreHms, WeCare)
├── Events/               # Clinical and financial domain events
├── Helpers/              # Utilities (ClinicalSearchHelper, BatchHelper)
├── Http/Controllers/     # Domain controllers partitioned by role/module
├── Jobs/                 # Queued jobs (DispatchCoreHmsSyncJob)
├── Models/               # 199 Eloquent models
├── Observers/            # 46+ observers executing double-entry side effects
└── Services/             # Business logic & payment services
```

---

## 3. Base Controllers & Inheritance

- Workbenches share repetitive datatable, stamping, and filter logic via Base Controllers (such as `OpsAuditBaseController`).
- Child controllers define module mappings (`$modelMap`) and invoke shared parent pipeline methods.

---

## 4. Frontend Asset Build & Dependency Policy

- **Vite 6 Asset Pipeline (`vite.config.mjs`)**: Compiles `resources/js/app.js` and `resources/sass/app.scss` directly into unhashed `public/js/app.js` (classic IIFE bundle) and `public/css/app.css` via `npm run production` / `npm run development` (Node 22 in CI). Legacy `laravel-mix` / `webpack-dev-server` tooling was removed so `npm audit` stays clean, and `vitepress` `^1.6.4` pins patched `vite` (`^6.4.6`) and `esbuild` (`^0.25.0`) via npm `overrides`.
- **Standard Blade Forms**: Views use native HTML `<form>`, `@csrf`, `@method`, and `old()` directly without `laravelcollective/html`, and DataTables server pipelines depend directly on `yajra/laravel-datatables-oracle`.
- **Laravel 8 Runtime Baseline**: `laravel/framework` remains on `^8.75` (`8.83.29`) with compatible runtime/dev dependencies (`chrome-php/chrome >= 1.17.1`, `guzzlehttp/guzzle >= 7.19.1`, `vlucas/phpdotenv >= 5.8.1`, Symfony `5.4.59` / `6.4.53` / `7.4.27`) kept up to date via `composer update -W`. Note that authentication uses `session` + `sanctum` (`config/auth.php`), not `TokenGuard`.
