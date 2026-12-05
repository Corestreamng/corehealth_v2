# Print and Export Plan

Status: **foundation built (5 Dec 2026)** on `feat/print-export`; see §7. Billing documents beyond the receipt, clinical documents and reports remain. Goal: every receipt, report and table export looks like the web with full hospital branding, can be printed, and behaves the same on the web and in the staff app.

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

### 2.2 cPanel installs
The live instances run on cPanel, so nothing may assume Docker, root or a particular web server.

| Needs only PHP (works everywhere) | Needs Chromium on the server |
|---|---|
| Excel and CSV exports | Receipt, invoice and statement PDFs |
| Printing from the web browser | Printing those documents from the staff app |
| Table PDFs (written by dompdf when there is no Chromium, to 1,000 rows) | Larger or exactly-styled table PDFs |

- **cPanel on a VPS with root:** install Chromium (`dnf install chromium`), enable the `sockets` PHP extension (EasyApache), make sure `proc_open` is not in `disable_functions`, set `CHROMIUM_PATH` (and `CHROMIUM_NO_SANDBOX=true` if it will not start).
- **Shared cPanel without root:** Chromium usually cannot run. Everything in the left column still works.
- `php artisan print:check` says which case a server is in.
- Deploying: `composer install` needs `ext-sockets`; enable it before updating, or composer stops.
- Large exports run in one request. PHP's limit is lifted by the exporter; Apache or LiteSpeed time limits still apply (a year of 72,000 encounters takes about two minutes locally).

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
A `showPrintableDocument(path)` helper: fetch the PDF, preview it, then print (`Printing.layoutPdf`: Android, iOS, desktop and web), share or save. Thermal receipts use the 80 mm layout. It replaces `showReceiptHtml`, the print `openOnWeb` links and the Dart PDF in `DataTableView`.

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
| Renderer (A4, thermal at the configured roll), `php artisan print:check` | `app/Services/Print/PdfRenderer.php` |
| PDF of any print route: `format=pdf`, `paper=a4\|thermal` (receipt, invoice, statement, deposit receipt, admission bill) | middleware `printable` |
| Export of every server-side table: `_export=xlsx\|csv\|pdf\|print`, `_columns[]`, `_headings[]`, `_title`, `_wrap=1` | middleware `ExportsDataTable` (web and API groups), `config/print.php` |
| Web export buttons of server-side tables | `public/js/table-export.js` (no page changes) |
| Letterhead and table page | `resources/views/print/` |
| Staff app: server-built table exports; receipt **Print A4** and **Print slip** | `DataTableView`, `payment_widgets.dart` |
| Tests | `tests/Feature/Print/`, `client_app/test/server_export_test.dart` |

Measured locally: a receipt PDF in about 1.5 s; 71,810 encounters to Excel in about 2 minutes.

Not covered yet: **Copy** on server tables still takes the page on screen; browser-filled tables keep the built-in, unbranded buttons; app tables with computed columns are still written by the app; invoices, statements and bills have the PDF route but no app print button; JavaScript-built documents and hand-written CSVs are unchanged.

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
