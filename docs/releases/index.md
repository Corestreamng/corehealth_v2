# Semantic Releases & Milestone Changelogs

CoreHealth v2 follows strict semantic versioning governed by dynamic tag discovery:
```bash
git tag -l "v*" --sort=-v:refname | head -n 1
```

Every release tag is bound directly to documentation updates, PHPUnit verification, and UI screenshot captures.

---

## Recent Milestones

- **[v2.6.0.85 — Linux 3rd-Pass Fingerprint Merge Fix, Kiosk 422 Session Stability & Sharded CI](/releases/v2.6.0.85)**  
  Replaces the unbounded `BIOKEY_MERGE_TEMPLATE` fallback in `corehealth_zk_linux.c` with thread-safe, `2048`-byte bounded `BIOKEY_GENTEMPLATE_SP` merging to eliminate the 3rd-pass HR enrollment crash on Linux, changes biometric mismatch responses in `AttendanceApiController` from `401` to `422` (with `ApiResult.fromResponse()` guard) so unrecognized terminal scans do not log out kiosk sessions, and includes the 4-shard MySQL CI pipeline fixes.

- **[v2.6.0.84 — Linux .deb/.rpm/.AppImage Packages, Android x86_64 & Windows MSI Fixes](/releases/v2.6.0.84)**  
  Adds `.deb`, `.rpm`, and `.AppImage` builds alongside `.tar.gz` for both `amd64` and `arm64` Linux targets across Staff and Patient apps, enables `x86_64` Android ABI in `client_app`, defines `_SILENCE_EXPERIMENTAL_COROUTINE_DEPRECATION_WARNINGS` for VS 2026 MSVC (`permission_handler_windows`), and fixes WiX `ICE57` validation + PowerShell error propagation on Windows `.msi` builds.

- **[v2.6.0.83 — Windows MSI Installers & macOS DMG Packaging](/releases/v2.6.0.83)**  
  Adds WiX v5 `.msi` Windows installers (`amd64` for both Staff & Patient apps with ZKTeco DLL verification on Staff App, plus native `windows-11-arm` `arm64` `.msi` for Patient App) and switches macOS (`arm64` and `intel-x64`) bundles from `.zip` to `.dmg` disk images with `/Applications` drag-install links in `.github/workflows/release.yml`.

- **[v2.6.0.82 — Fix Git Extraheader Interference for Private Submodule Release Builds](/releases/v2.6.0.82)**  
  Adds `persist-credentials: false` and clears `http.https://github.com/.extraheader` in `.github/workflows/release.yml` so `SUBMODULE_TOKEN` authenticates `native_clients/client_app` and `native_clients/patient_app` cleanly without being overridden by `GITHUB_TOKEN`.

- **[v2.6.0.81 — Unified Core, Staff App & Patient App Release Builds](/releases/v2.6.0.81)**  
  Extends `Corestreamng/corehealth_v2` `.github/workflows/release.yml` to check out both private native submodules (`native_clients/client_app` and `native_clients/patient_app`) via `SUBMODULE_TOKEN`, build all Web Docker images and Android/Linux/macOS binaries on the public core repo, and publish them together in the core GitHub Release.

- **[v2.6.0.80 — Patient App Parity & Multi-Platform Release CI](/releases/v2.6.0.80)**  
  Aligns `MobilePatientController` and `patient_app` lab/imaging approval gating (`status === 4`), canonical `status_label` statuses, dismissed prescription filtering (`status > 0`), and `HtmlContent` rendering; drops conflicting `--split-per-abi` from `corehealth_v2` and `client_app` Android release builds; and adds the full multi-platform GitHub Release workflow (`Web Docker`, `Android`, `Linux amd64/arm64`, `macOS arm64/intel-x64`) for `patient_app`.

- **[v2.6.0.79 — Release CI Fixes & Attendance CI Permission Seeding](/releases/v2.6.0.79)**  
  Fixes `release.yml` workflow expression parsing (removes `secrets.*` from step `if:`), decouples Laravel Web Docker (`web-docker`) from private client submodule checkout unless `SUBMODULE_TOKEN` is configured, switches Linux desktop C++ tooling to `build-essential`, adds `client_app/.dockerignore`, and seeds `AttendancePermissionsSeeder` in `AttendanceModuleTest` & `AttendanceMobileTest`.

- **[v2.6.0.78 — ZKTeco Biometric Hardware Protocol, ESS Fingerprint Enforcement & Multi-Arch Release CI](/releases/v2.6.0.78)**  
  Completes live Chrome WebUSB & native Windows/Linux/Android ZK9500 fingerprint scanning, disables click-only ESS clock-in/out for enrolled staff, aligns `ATTENDANCE` and `HR` terminal/biometric navigation, cross-matches WebUSB V2 and native SDK captures via grayscale extraction, and adds automated GitHub Release workflows for Laravel Web Docker, Flutter Web Docker, Android, Linux (`amd64`/`arm64`), and macOS (`arm64`/`intel-x64`).

- **[v2.6.0.77 — Staff Attendance Clocking Module](/releases/v2.6.0.77)**  
  Introduces immutable raw attendance events, daily summaries, terminal bearer authentication, ESS personal logs, HR exceptions/adjustments workbench, and policy/terminal administration across web and native staff apps.

- **[v2.6.0.75 — Store, Accounts & Payroll Playbook and the Ledger Fixes It Exposed](/releases/v2.6.0.75)**  
  Tells one month of stock, billing, audit and payroll as a story with the figures, fixes pay-from-account, organisation settlement, PO return and payroll postings, recovers audited staff bills from salary, and corrects old narrations and checkouts on migrate.

- **[v2.6.0.74 — Staff App Reports, Print & Export, Report Performance, Public Pages & Demo Mode](/releases/v2.6.0.74)**  
  Gives the staff app the web's documents and every Clinical Report tab, makes four slow reports fast with opt-in paging, adds the public pages and demo mode, moves prescribing to pack quantities, refreshes the CI seed, and syncs every component.

- **[v2.6.0.73 — Finance Modules, Store Masters, Pharmacy Return Accounting & Synced Components](/releases/v2.6.0.73)**  
  Books the cost of goods when stock is used, corrects pharmacy return accounting, brings the Store masters, Store Governance and the finance modules into the native staff app, and puts every changed component (staff app, patient app, SDKs, WeCare247) on the core tag.

- **[v2.6.0.72 — HMO Tariff Overrides Engine & Coverage Mode Interception](/releases/v2.6.0.72)**  
  Resolves scope-matching omissions for global catalog overrides (`All Products` and `All Services`), establishes a 6-tier mathematical specificity hierarchy (Item > Category > All Items with HMO > Scheme), and introduces direct Coverage Mode Interception (`express`, `primary`, `secondary`, or `inherit`) across the database schema, models, controllers, calculation engine (`HmoHelper`), and administrative UI.

- **[v2.6.0.71 — Express Stock Intake, Tally Card Double-Entry Accounting, Voiding & Batch Returns](/releases/v2.6.0.71)**  
  Implements "Practice A: Express Stock Receipt / Direct Purchase", allowing hospital storekeepers to preserve their 1-step direct receipt flow while the system automatically handles double-entry GL accounting behind the scenes (`DR 1310/1300 Inventory`, `CR 2100 Accounts Payable` + supplier sub-account / `1030 Cash` / `3100 Equity`). Enforces mandatory supplier selection and the Locked Quantity Invariant on batch metadata editing. Features audited physical count variance accounting (`4230 Variance Gain` / `5050 Shrinkage Loss`), a dedicated "Recorded in Error" voiding mechanism for non-existent batches and adjustments (clean intake JE reversal without false shrinkage distortion), manual batch supplier returns with 4 settlement modes, unbilled ward consumption (`5020 Medical Supplies Used`), and real-time double-entry UI preview cards across all storekeeper modals.

- **[v2.6.0.70 — Multi-Standard Health Interoperability (HL7 FHIR R4, openEHR, OpenEMR, C-CDA) & NDPA Statutory Privacy Engine](/releases/v2.6.0.70)**  
  Enterprise multi-standard health data interoperability and statutory privacy framework: HL7 FHIR R4 (Levels 1–4 REST API), openEHR ITS-REST (COMPOSITION & AQL Archetype Query Engine), OpenEMR table-parity REST endpoints, and HL7 C-CDA Continuity of Care Document XML generator. Fully governed by the Controller Proxy Pattern (guaranteeing all 46+ Eloquent observers, double-entry General Ledger balancing, and FIFO inventory sync), Zero Core Schema Mutation Invariant, NDPA 2023 statutory consent gatekeeper (Section 30), pediatric minor guardian validation (Section 31), OWASP BOLA compartment isolation, and high-precision clinical PII sanitization.

- **[v2.6.0.69 — LIS Specimen Auto-Increment, Collision Guards & Lab Number Search Engine](/releases/v2.6.0.69)**  
  Overhaul of the Laboratory Workbench accession numbering engine: collision-free sequential auto-increment with whitespace normalization, server-side cross-patient duplicate rejection (422), patient lookup by lab number, sample collect button lifecycle state restoration, and prominent accession visibility across queues, cards, and datatables.

- **[v2.6.0.68 — Clinical AI Scribe Studio ("Full AI Mode")](/releases/v2.6.0.68)**  
  Ambient clinical documentation cockpit, 60 FPS hospital-themed waveform, multi-dialect matrix (`en-NG`, `pcm`, `ha`, `yo`, `ig`, `fr`, `es`, `ar`, etc.), dynamic clinical taxonomy switcher (Nigerian Clerking default, SOAP, POMR, DAR, SBAR, SOAPIE), catalog-grounded orders deck, and session/local draft persistence.

- **[v2.6.0.67 — Clinical Consumables & Multi-Token Search Engine](/releases/v2.6.0.67)**  
  `ClinicalSearchHelper` multi-token query parsing, medical typo resilience (`wond` $\rightarrow$ `wound`), nursing consumable service discovery with `[Product]` and `[Service]` badges, and clinical kit combo bundle inspection.

- **[v2.6.0.66 — Billing Account Cockpit Scaling & Dual ANC/PANC Enrollment](/releases/v2.6.0.66)**  
  Restructured billing account transactions panel above KPI cards in cockpit mode, and segregated antenatal (`ANC-`) and postnatal (`PANC-`) maternity registration prefixes.

- **[v2.6.0.65 — Branded Homepage & Encounter Memory Lifecycle Optimization](/releases/v2.6.0.65)**  
  Modern hospital welcome landing page with dynamic hospital branding and demo instance isolation, plus doctor encounter workbench memory leak elimination.

