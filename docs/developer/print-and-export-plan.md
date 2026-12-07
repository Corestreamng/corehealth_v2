# Print and Export Plan

Status: **table exports and app printing of server documents built** on `feat/print-export`; see §7 and §8. Goal: every receipt, report and table export looks like the web with full hospital branding, can be printed, and behaves the same on the web and in the staff app.

## 1. What exists today (inventory, 5 Dec 2026)

| Surface | Count | State |
|---|---|---|
| Blade print/PDF templates | 46 | 26 read the hospital settings; the rest are partly or not branded; no shared letterhead |
| Documents assembled in JavaScript (`document.write`, print windows) | 16 files (163 calls) | Billing, pharmacy returns, results viewer, admissions, queues and others; each styles itself |
| Pages with DataTables export buttons | 53 files, 49 server-side | **A server-side table exports only the page on screen** |
| Controllers that build PDF (dompdf) | 18 | dompdf does not support much of the CSS the web templates use |
| Controllers that write CSV by hand / Excel | 19 / 3 | Different headings, no branding |
| Staff app receipts, invoices, statements | server HTML shown as text | No printing; styling is lost |
| Staff app table export (`DataTableView`) | every list | Fetches all rows, but plain unbranded PDF/Excel built in Dart |
| Staff app print views | `openOnWeb` hand-off | Leaves the app |

Not yet verified: each template rendered and printed side by side. Phase 0 does that.

## 2. Decisions

| Question | Decided |
|---|---|
| What turns HTML into PDF? | **A local Chromium on each server**, driven from Laravel; no separate container. Docker installs add Chromium to the application image. |
| Paper | **A4** for most documents. Documents with a thermal form follow **Hospital Config → Thermal Printer Paper Width** (`application_status.thermal_printer_width`). |
| Large exports | **Excel and CSV take every filtered row** (streamed); **PDF and print are limited**, with a message asking to narrow the filters or use Excel. |
| Order | **Foundation first** (renderer, branded layout, table export), then billing, clinical documents and reports, released module by module. |

### 2.1 Renderer
- PHP drives Chromium directly (proposed: `chrome-php/chrome`, so no Node at run time; confirm on PHP 8.3 and the oldest supported server in phase 0).
- The binary path comes from `.env` (`CHROMIUM_PATH`) with common locations tried; `php artisan print:check` reports whether a PDF can be made, and installers run it.
- Without a working Chromium, the web still prints through the browser; PDF download and app printing say clearly that the server cannot make PDFs. Nothing else breaks.
- Pages load only local assets, run with no network access, and have a time limit and a limit on simultaneous renders.

### 2.2 Shared cPanel hosting (the live instances)
No Chromium, root or Docker may be assumed. **The staff app draws documents with the device's own browser engine**; the server only needs PHP.

| Server (PHP only) | The user's device |
|---|---|
| Renders the web's own view and packs it with its local styles, scripts and images (`_document=1`) | Draws, prints and saves the PDF |
| Excel and CSV exports; dompdf for documents that were always server PDFs | Web printing from the browser, as before |

A server with Chromium (VPS) can additionally return PDFs (`format=pdf`). `chrome-php/chrome` is a suggested package, not a requirement; `php artisan print:check` reports what a server can do. Apache or LiteSpeed time limits still apply to large exports.

### 2.3 Paper sizes
| Setting | Roll | Print width |
|---|---|---|
| `xp58` | 57.5 mm | 48 mm |
| `w58` | 57.5 mm | 54 mm |
| `w76` | 76 mm | 72 mm |
| `w80` (default) | 80 mm | 78 mm |
| `w112` | 112 mm | 104 mm |

`getThermalPrinterWidth()` already gives the print width; the thermal layout adds the roll width and sizes the page height to its content. Six account templates and the services-rendered page use it today. To bring in line: `locum/print_slip` (fixed 80 mm), `pharmacy/prescription_slip`, the fixed 80 mm rules inside `deposit_receipt_thermal` and `account_statement_thermal`, and slips built in JavaScript. Every thermal document is checked at 48 mm and 104 mm, the two extremes.

## 3. Design: three shared pieces, no per-screen copies

### 3.1 One print layout
`resources/views/print/layouts/{a4,thermal}.blade.php` with a letterhead and footer component fed only from Hospital Config: `logo`, `site_name`, `contact_address`, `contact_phones`, `contact_emails`, `header_text`, `footer_text`, `hos_color`. Empty settings are left out. Page numbers, "printed by" and time on every sheet. Fonts and logo embedded, so the page renders offline.

### 3.2 One document endpoint
Every printable document gets a server route that returns the same view as `?format=html` (web preview and print) or `?format=pdf` (download, app). The 16 JavaScript-built documents become Blade views behind these routes; the scripts only open them and call print. Existing controller methods keep their data and rules.

### 3.3 One table export
A `table.export` middleware on DataTables routes: with `_export=xlsx|csv|pdf|print` it runs the **same controller, filters, search, order and permissions**, walking all pages server-side, strips HTML, and writes:
- Excel: every filtered row, written as a stream (a streaming writer such as `openspout`; PhpSpreadsheet keeps the whole sheet in memory), with letterhead rows, filter summary, typed numbers and dates, totals where the table has them;
- CSV (UTF-8 with BOM): every filtered row, streamed;
- PDF / print: the A4 layout above, landscape when wide, up to a row limit (proposed 5,000, tuned in phase 2).

A global DataTables default replaces the built-in Excel, CSV, PDF and Print buttons with calls to it, so the 49 server-side tables are fixed in one place. Tables filled in the browser keep their rows but are sent to the same writer. `DataTableView` in the app calls the same endpoint and stops building files itself.

### 3.4 Printing in the staff app
`openDocument(context, api, path: …)` asks the web's print route for its page and shows it with **Print**, **Save PDF**, **Share** and, where a thermal form exists, **A4 / Slip**.

| Platform | Engine (`lib/core/print/`) |
|---|---|
| Web | A frame as wide as the paper; the browser's own print |
| Android | The page is previewed in a web view; **Print** and **Save PDF** use Android's print dialog (`PagePrinter.kt`), a slip getting a page of the roll's width and its content's length. **Share** asks the web view for a file and says so if the device cannot make one |
| iOS, macOS | The system web view makes the PDF; a slip is cut at its last printed row |
| Windows, Linux | The installed Edge, Chrome or Chromium; without one the page opens in the default browser |

## 4. Rules that must hold
- Same route middleware and role checks for an export as for the screen; every export and bulk print is logged (NDPA).
- Demo installs: `MaskDemoPii` applies to files too, with a test.
- No document logic in Dart. No export held whole in memory.

## 5. Phases

| Phase | Contents | Done when |
|---|---|---|
| 0 | Register every document and export (route, owner, paper size); render each as it is today and keep the images as the baseline | The register is complete and checked against the sidebar |
| 1 | Local Chromium renderer and `print:check`, print layouts (A4 and thermal), letterhead, `format=pdf` helper; prove on receipt A4 and thermal | Web print and app PDF look identical at A4, 48 mm and 104 mm |
| 2 | Table export middleware (streamed Excel and CSV, limited PDF), global buttons, app `DataTableView` switched over | A filtered 5,000-row table exports every row, branded |
| 3 | Billing and money: receipts, invoices, statements, deposits, credit notes, my transactions; app printing | Each prints from web and app |
| 4 | Clinical: results, prescription slip, consent, procedure, medical report, admission and discharge, maternity cards, queue and routing slips | As above |
| 5 | Reports: accounting PDFs and Excel, HMO, pharmacy, store, ops audit, NHMIS form, HR payslips, hand-written CSVs | No unbranded export remains |
| 6 | Remove the old paths; docs and screenshots; guard tests (no `document.write` documents, no raw DataTables export button) | Guards pass in CI |

Rough size: phases 1 and 2 give most of the visible gain and are about a week of focused work together; 3 to 6 are larger and can ship module by module.

## 6. Testing
Per document: the route renders for an allowed role and refuses others; the PDF contains the hospital name and the figures. Per table: exported row count equals `recordsFiltered`. Visual check of web against app PDF for each template; thermal checked on a real printer.

## 7. What is built

| Piece | Where |
|---|---|
| Self-contained documents for the app (`_document=1`) | middleware `native.document`, `SelfContainedHtml`, routes `mobile/print/*` |
| Device print engines and document screen | `client_app/lib/core/print/`, `features/shared/document_screen.dart` |
| Server PDF where Chromium exists (`format=pdf`, `paper=a4\|thermal`) | middleware `printable`, `PdfRenderer` |
| Export of server-side tables (`_export=xlsx\|csv\|pdf\|print`) | middleware `ExportsDataTable`, `public/js/table-export.js` |
| Letterhead and table page | `resources/views/print/` |
| Tests | `tests/Feature/Print/`, `client_app/test/{print,print_web,server_export}_test.dart` |

## 8. Coverage and verification (5 Dec 2026)

**Fidelity, desktop engine:** the web page and the app's packed page, drawn by the same Chrome, were compared pixel by pixel for receipt, invoice, statement, deposit receipt, admission bill, my transactions, payslip, ANC card, road-to-health card, prescription slip, NHMIS form, DNS report, procedure record and note, stock count sheet, inventory summary, locum pass, medical report, outreach report, pharmacy stock (668 pages) and a table export. Page counts match; every compared page differed by 0.04% of pixels or less (pharmacy stock: first two pages compared). Thermal pages matched on screen at 78 mm; slips were made at 57.5, 80 and 112 mm. Differences seen against a browser that can reach the internet come from fonts and icons loaded from a CDN, which an offline page does not have.

**Web:** the web build was run in Chrome against the dev server: sign in, My Stock, **Count sheet** shows the page live in a frame, **Print** creates a 210 mm print frame holding the page with the browser's print function ready (the dialog itself does not open in a headless browser). A4 and 57.5 mm slip layouts are also unit-tested in Chrome.

**Linux desktop:** the document screen was run on the real desktop with a receipt, the NHMIS form, the stock sheet and the DNS report: the page is drawn by Chrome into a PDF preview, and switching A4 to the 80 mm slip works.

**Android and Windows were reviewed in code only, not run.** Android: the page is previewed in a web view and printed through the system print dialog (`PagePrinter.kt`; the printing package's HTML-to-PDF call never answered on an Android 17 emulator, so it is not used for Print). Windows: the engine starts Edge or Chrome with a private profile in a temporary folder, reads the PDF and stops the browser if it hangs; paths with spaces are passed as separate arguments. A short slip on Android is given a page at least as long as the roll is wide (Android pages must be portrait).

**Not tested:** iOS and macOS, physical printers.

| Document | In the app |
|---|---|
| Receipt, invoice, statement, deposit receipt (A4 and slip), admission bill | Billing, reception checkout |
| Credit note, patient deposit receipt | Accounting records |
| My transactions | Transactions Console |
| Payslip | HR payroll batch, My Payslips |
| Prescription slip; pharmacy summary and stock | Pharmacy |
| Stock count sheet | My Stock |
| ANC card, road-to-health card | Maternity enrolment |
| Procedure record and note | Surgery procedure |
| Medical report | Report builder |
| Outreach report | Nursing outreach |
| Referral letter / slip | Reception referral, doctor's referrals tab |
| Lab and imaging result sheet (records the print as the web does) | History tab of the lab and imaging desks |
| Cost-centre list, KPI list (PDF) | Accounting list menus |
| NHMIS form | Health Records |
| Accounting PDFs saved by the finance screens | Same screens |
| Inventory summary, DNS report, locum pass, bank statement | Route ready (`mobile/print`); the app has no screen for them yet, so they open on the web |

**Query performance (checked against the dev database, results compared before and after)**
- Pharmacy executive summary: a year took 318 s because each chunk re-read all earlier rows (`chunk` uses an offset); `chunkById` takes 42 s and gives byte-identical data for a year, a month and a store-filtered quarter. The web page uses the same method.
- Other documents answer in under 4 s. The pharmacy stock list is 668 pages (24 MB of HTML). The patient deposit PDF takes about two minutes in dompdf; the app prints the deposit list from the table's own Print instead.

**Not covered**
- **Documents built in JavaScript (Appendix B)**, file by file:

| File | Prints | In the app |
|---|---|---|
| `billing-payments.js`, `billing-shared.js`, `payment_scripts`, `admissions-module-js`, `product_or_service_request/index`, `billing-my-transactions.js` | Receipts, invoices, statements, deposit receipts, admission bill, my transactions | The server routes behind them (same data and layout) |
| `pharmacy-returns.js` | Prescription slips | The prescription slip route |
| `doctor-queue.js`, `reception-registration.js` | Referral letter | The server letter page (reception layout; the doctor queue's own simpler layout is not reproduced) |
| `invest_res_view_js` | Lab and imaging result | The web's result sheet route |
| `hmo-reports.js` | HMO claims and patient reports | The server PDF the HMO screen already downloads |
| `pharmacy-reports.js` | Report tabs | Executive summary and stock print pages |
| `services_rendered` | Services rendered report | The A4 page; its slip layout is cloned from the page in the browser, so the app prints the A4 page at the facility's paper width |
| `reception-queue.js` (hospital card), `morgue-workbench.js`, `patients/show1` | Patient card, morgue bill, profile sections | **Web only.** None has a native screen (no patient card designer, no Morgue workspace), and each is built from the browser's page, so each needs a Blade view and a screen together |

- Ops audit and audit workbench prints stay on the web. `leases/export-pdf`, `monthly_encounters_pdf*` have no app route.
- No test record for credit notes, locum passes or payslips in the test database.
- **Copy** on server tables takes the page on screen; browser-filled tables keep the built-in buttons.

## 9. Register: every place that prints (Appendices A to D)

**Appendix A, Blade templates (46)** "App" means the staff app reaches it from a screen; "route" means the server route exists and is tested but the app has no screen for it, so the item opens on the web.

| App | Templates |
|---|---|
| Yes, shown and printed | `Accounts/receipt_a4`, `receipt_thermal`, `invoice_a4`, `invoice_thermal`, `account_statement_a4`, `account_statement_thermal`, `deposit_receipt_a4`, `deposit_receipt_thermal`, `my_transactions_print`, `credit-notes/print`, `hr/payroll/payslip-print`, `hr/ess/my-payslips`, `maternity/print/anc_card`, `road_health_card`, `medical_reports/print`, `nhmis/print`, `nursing/print_outreach_report`, `patient-procedures/print`, `doctors/procedures/print`, `inventory/print/my-stock-print`, `pharmacy/executive_summary_print`, `pharmacy/prescription_slip`, `pharmacy/reports/stock_print`, `cost-centers/export-pdf`, `cost-centers/report-pdf`, `kpi/export-pdf`, `liabilities/export-pdf`, `leases/export-pdf`, `budgets/export-pdf`, `budgets/variance-report-pdf`, `hmo/reports_pdf` |
| Yes (added) | `reports/bank-statement` (Accounting reports menu, with the account chosen under General ledger), `inventory/print/summary-report-print` (Store reports, Print chip), `admin/encounters/services_rendered` (A4 page; consultation menu, Services rendered) |
| Route only | `reports/pdf/bank-statement` (same data as the page above), `clinical_reports/dns_print` (the app has no clinical-reports panel to choose the period), `locum/print_slip` (the app has no Locums screen) |
| File saved, not drawn | `patient-deposits/export-pdf` (Excel and PDF), `capex/export-pdf` and `fixed-assets/export-pdf` (Excel from the app), `patient-procedures/consent_pdf` (made when consent is signed; opens from the procedure's files), `hr/payroll/payslips` (list page) |
| Web only | `audit/reports/print`, `ops_audit/print`, `ops_audit/shift_service_summary_print` (Internal Audit has no native screens), `reports/monthly_encounters_pdf` and `_csv` (console command only) |

**Appendix B, JavaScript documents (16):** see the table above; 11 of the 16 are served by a route, 5 have no app screen.

**Appendix C, table pages (53):** on the web every server-side table exports through one script (`table-export.js`) and the export middleware, so none keeps a page-only export. In the app every list is a `DataTableView`, whose PDF and Print buttons render the same server page on the device and whose Excel and CSV take every row. The pages of the Internal Audit zones, Admin, Store, Suppliers and Services lists have no native screen yet; they keep the web buttons.

**Appendix D, controllers that build files (34):** the app reaches the files of these from a screen (`ModExport`, `saveServerFile` or the prints above): Budget, Capex, CostCenter, FixedAsset, Kpi, Lease, Liability, CashFlowForecast, BankReconciliation and accounting Report (all through the Accounting module and report screens), PatientDeposit (list print), HmoReports, HmoWorkbench, StaffMasterImport (template), Ess (payslip), PayrollBatch (payslips), PatientProcedure, PharmacyReports, ClinicalReports (route) and the medical report, maternity and outreach prints. **Not reached from the app:** PettyCash, Transfer, Tariff management, ImportExport, Supplier reports, Stock utilisation, AuditLog, the HR registers' own exports (promotions, qualifications, trainings, medical exams, follow-ups, staff registry) and the monthly encounters command. Their web exports still work; in the app the tables of the HR registers export through the table's own Excel, CSV and Print.

## Appendix A: Blade print templates
- `accounting/budgets/export-pdf`
- `accounting/budgets/variance-report-pdf`
- `accounting/capex/export-pdf`
- `accounting/cost-centers/export-pdf`
- `accounting/cost-centers/report-pdf`
- `accounting/credit-notes/print`
- `accounting/fixed-assets/export-pdf`
- `accounting/kpi/export-pdf`
- `accounting/leases/export-pdf`
- `accounting/liabilities/export-pdf`
- `accounting/patient-deposits/export-pdf`
- `accounting/reports/bank-statement`
- `accounting/reports/pdf/bank-statement`
- `admin/Accounts/account_statement_a4`
- `admin/Accounts/account_statement_thermal`
- `admin/Accounts/deposit_receipt_a4`
- `admin/Accounts/deposit_receipt_thermal`
- `admin/Accounts/invoice_a4`
- `admin/Accounts/invoice_thermal`
- `admin/Accounts/my_transactions_print`
- `admin/Accounts/receipt_a4`
- `admin/Accounts/receipt_thermal`
- `admin/audit/reports/print`
- `admin/clinical_reports/dns_print`
- `admin/doctors/procedures/print`
- `admin/hmo/reports_pdf`
- `admin/hr/ess/my-payslips`
- `admin/hr/payroll/payslip-print`
- `admin/hr/payroll/payslips`
- `admin/inventory/print/my-stock-print`
- `admin/inventory/print/summary-report-print`
- `admin/locum/print_slip`
- `admin/maternity/print/anc_card`
- `admin/maternity/print/road_health_card`
- `admin/medical_reports/print`
- `admin/nhmis/print`
- `admin/nursing/print_outreach_report`
- `admin/ops_audit/print`
- `admin/ops_audit/shift_service_summary_print`
- `admin/patient-procedures/consent_pdf`
- `admin/patient-procedures/print`
- `admin/pharmacy/executive_summary_print`
- `admin/pharmacy/prescription_slip`
- `admin/pharmacy/reports/stock_print`
- `reports/monthly_encounters_pdf`
- `reports/monthly_encounters_pdf_csv`

## Appendix B: documents built in JavaScript

- `public/js/hmo-reports.js`
- `public/js/morgue-workbench.js`
- `public/js/billing-my-transactions.js`
- `public/js/reception-queue.js`
- `public/js/reception-registration.js`
- `public/js/pharmacy-reports.js`
- `public/js/pharmacy-returns.js`
- `public/js/billing-payments.js`
- `public/js/doctor-queue.js`
- `resources/views/admin/product_or_service_request/index.blade.php`
- `resources/views/admin/encounters/services_rendered.blade.php`
- `public/js/billing-shared.js`
- `resources/views/admin/partials/payment_scripts.blade.php`
- `resources/views/admin/partials/invest_res_view_js.blade.php`
- `resources/views/admin/partials/admissions-module-js.blade.php`
- `resources/views/admin/patients/show1.blade.php`

## Appendix C: pages with DataTables export buttons

- `resources/views/admin/encounters/index.blade.php`
- `resources/views/admin/product/_index.blade.php`
- `resources/views/admin/service/product.blade.php`
- `resources/views/admin/service/_index.blade.php`
- `resources/views/admin/stores/product.blade.php`
- `resources/views/admin/clinic-schedules/index.blade.php`
- `resources/views/admin/stores/_index.blade.php`
- `resources/views/admin/doctors/add_to_queue.blade.php`
- `resources/views/admin/ops_audit/doctor.blade.php`
- `resources/views/admin/ops_audit/maternity.blade.php`
- `resources/views/admin/ops_audit/lab.blade.php`
- `resources/views/admin/ops_audit/reception.blade.php`
- `resources/views/admin/ops_audit/store.blade.php`
- `resources/views/admin/suppliers/reports/batches.blade.php`
- `resources/views/admin/banks/index.blade.php`
- `resources/views/admin/patients/index.blade.php`
- `resources/views/admin/suppliers/reports/performance.blade.php`
- `resources/views/admin/ops_audit/nursing.blade.php`
- `resources/views/admin/ops_audit/imaging.blade.php`
- `resources/views/admin/ops_audit/morgue.blade.php`
- `resources/views/admin/ops_audit/billing.blade.php`
- `resources/views/admin/patients/partials/presc_unified_scripts.blade.php`
- `resources/views/admin/clinic/index.blade.php`
- `resources/views/admin/hr/staff-registry/index.blade.php`
- `resources/views/admin/inventory/store-workbench/stock-value-report.blade.php`
- `resources/views/admin/audit_workbench/zones/store_utilization_income.blade.php`
- `resources/views/admin/audit_workbench/zones/receivables_debtors.blade.php`
- `resources/views/admin/audit_workbench/zones/hmo_nhis.blade.php`
- `resources/views/admin/ops_audit/hmo.blade.php`
- `resources/views/admin/ops_audit/pharmacy.blade.php`
- `resources/views/admin/inventory/expenses/index.blade.php`
- `resources/views/admin/audit_workbench/layout.blade.php`
- `resources/views/admin/inventory/requisitions/my-stock.blade.php`
- `resources/views/admin/ops_audit/surgery.blade.php`
- `resources/views/admin/audit_workbench/zones/pharmacy_mortuary.blade.php`
- `resources/views/admin/inventory/purchase-orders/index.blade.php`
- `resources/views/admin/audit_workbench/zones/service_registers_billing.blade.php`
- `resources/views/admin/audit_workbench/zones/main_store_stock.blade.php`
- `resources/views/admin/audit_workbench/zones/cashbook_accounting.blade.php`
- `resources/views/admin/audit_workbench/zones/consultations_clinics.blade.php`
- `resources/views/admin/audit_workbench/zones/admissions_discharges.blade.php`
- `resources/views/admin/audit_workbench/zones/ward_dept_stores.blade.php`
- `resources/views/accounting/journal-entries/index.blade.php`
- `public/js/encounter-workbench.js`
- `public/js/procedures-index.js`
- `public/js/staff-directory.js`
- `public/js/hmo-reports.js`
- `public/js/add-to-queue.js`
- `public/js/requisitions-index.js`
- `public/js/stores-index.js`
- `public/js/suppliers-index.js`
- `public/js/doctor-queue.js`
- `public/js/nursing-vitals.js`

## Appendix D: controllers building files

- `app/Console/Commands/ExportMonthlyEncountersReport.php`
- `app/Http/Controllers/Accounting/BankReconciliationController.php`
- `app/Http/Controllers/Accounting/BudgetController.php`
- `app/Http/Controllers/Accounting/CapexController.php`
- `app/Http/Controllers/Accounting/CashFlowForecastController.php`
- `app/Http/Controllers/Accounting/CostCenterController.php`
- `app/Http/Controllers/Accounting/FixedAssetController.php`
- `app/Http/Controllers/Accounting/KpiController.php`
- `app/Http/Controllers/Accounting/LeaseController.php`
- `app/Http/Controllers/Accounting/LiabilityController.php`
- `app/Http/Controllers/Accounting/PatientDepositController.php`
- `app/Http/Controllers/Accounting/PettyCashController.php`
- `app/Http/Controllers/Accounting/ReportController.php`
- `app/Http/Controllers/Accounting/TransferController.php`
- `app/Http/Controllers/Admin/TariffManagementController.php`
- `app/Http/Controllers/AuditLogController.php`
- `app/Http/Controllers/ClinicalReportsController.php`
- `app/Http/Controllers/HmoReportsController.php`
- `app/Http/Controllers/HmoWorkbenchController.php`
- `app/Http/Controllers/HR/EssController.php`
- `app/Http/Controllers/HR/PayrollBatchController.php`
- `app/Http/Controllers/HR/StaffFollowUpController.php`
- `app/Http/Controllers/HR/StaffMasterImportController.php`
- `app/Http/Controllers/HR/StaffMedicalExamController.php`
- `app/Http/Controllers/HR/StaffPromotionController.php`
- `app/Http/Controllers/HR/StaffQualificationController.php`
- `app/Http/Controllers/HR/StaffRegistryController.php`
- `app/Http/Controllers/HR/StaffTrainingController.php`
- `app/Http/Controllers/ImportExportController.php`
- `app/Http/Controllers/PatientProcedureController.php`
- `app/Http/Controllers/PharmacyReportsController.php`
- `app/Http/Controllers/StockUtilizationController.php`
- `app/Http/Controllers/SupplierController.php`
- `app/Services/Accounting/ExcelExportService.php`
