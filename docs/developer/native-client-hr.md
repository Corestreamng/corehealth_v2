# Staff App: HR and Staff Self Service (API reference)

Native screens for the **Human Resources** section and the `ess.*` items of **Staff Workspace**. User guide: [Staff App: Human Resources](/user-guides/native-client-hr).

## Routes and guards

| Group | Middleware | Controllers |
|---|---|---|
| `mobile/hr/*` | `auth:sanctum`, `native.workspace:hr`, `mobile.json`, plus the web route's `permission:` | `App\Http\Controllers\HR\*` |
| `mobile/hr/ess/*` | `auth:sanctum`, `native.workspace:staff_workspace`, `mobile.json`, `permission:ess.access` | `HR\EssController` |

Team approvals and the team calendar also need `permission:leave-request.supervisor-approve`, and the controller requires a unit or department head. The routes mirror `routes/hr.php`; the methods are the web's own.

Where a web method only returned a view, it now answers JSON first when the request expects it:

```php
if (request()->expectsJson()) {
    return response()->json(compact('staffList', 'stats'));
}
```

`mobile.json` turns a redirect with a flash message into JSON.

## Endpoints the app uses

| Screen | Endpoints |
|---|---|
| Workbench, reports | `workbench`, `workbench/stats`, `staff-registry/alerts` |
| Leave | `leave-requests[/{id}[/supervisor-approve\|hr-approve\|reject\|cancel\|recall]]`, `leave-balances`, `leave-balances/adjust`, `leave-types` |
| Calendars | `leave-calendar/events\|stats\|on-leave-today`, `tracking/calendar/events` |
| Discipline | `disciplinary[/{id}[/decide]]`, `suspensions[/{id}/lift]`, `terminations[/{id}/complete]` |
| Payroll | `payroll`, `payroll/create`, `payroll/banks`, `payroll/{id}[/payslips\|generate\|submit\|approve\|reject\|mark-paid\|revert-draft]`, `salary-profiles[/create\|/{id}[/edit]]`, `pay-heads` |
| Staff | `staff-registry/data`, `staff-registry/staff/{id}/detail`, `promotions`, `qualifications[/{id}/verify]`, `trainings`, `medical-exams`, `follow-ups[/{id}/start\|resolve]` |
| Structure | `units`, `cadres`, `grade-levels` |
| Import | `master-import`, `master-import/template`, `master-import/import` (multipart `file`, `mode`) |
| Self service | `ess`, `ess/my-leave[/request\|/{id}/cancel]`, `ess/my-payslips[/{item}/download]`, `ess/my-disciplinary[/{id}/respond]`, `ess/my-profile[/password]`, `ess/team-approvals[/{id}/approve\|reject]`, `ess/team-calendar/events\|on-leave` |

## Response notes

- Leave request and balance rows include `id` (and `status`, or `staff_id`, `leave_type_id`, `year`).
- `pay-heads` also returns `all` (additions and deductions as one list).
- `staff-registry/staff/{id}/detail` returns `name`.
- Leave calendar events carry `start_date_raw` and `end_date_raw`; `end` is exclusive, as FullCalendar expects.

## App structure

- `core/api/hr_api_service.dart`: `HrApi`, prefix `/api/mobile/hr`.
- `features/hr/hr_modules.dart`: `ModuleSpec` per register, on the module engine in `features/accounting/finance_modules.dart` (any `AuthedApi`). `searchOn` lists the web table's searchable columns (for example `staff.user.surname`), because the server only searches the columns it is given.
- `features/hr/hr_screens.dart`: `HrModulesScreen`, `HrWorkbenchScreen`, `EssScreen`.
- `features/hr/hr_extras.dart`: `HrCalendarView`, `HrReportsView`, `HrImportView`, `TeamApprovalsView`.
- `features/hr/hr_forms.dart`: `SalaryProfileSheet`, `PayrollBatchSheet`, sending the web's own store payloads.
- Registry keys are mapped in `core/workspaces/native_screens.dart`.

## Models and side effects

`App\Models\HR\*` and `PayrollItem`. Rules stay on the server: leave notice and balance checks, payroll workflow and its accounting observer, and suspension (creating one deactivates the staff account; lifting restores it).

## Related behaviour

- `Request::searchText()` reads both `search=term` and the DataTables `search[value]`.
- `throttle:api` allows 1200 requests a minute for signed-in staff and 60 for anonymous callers.

## Attachments

Files are sent as multipart with the web's field names: `document` (qualifications, medical exams, own leave request), `certificate` (trainings), `attachments[]` (HR leave requests, disciplinary queries). A saved file opens through the web hand-off from public storage.

## Demo data

`python3 tools/seed_hr_demo.py` creates HR and self-service records through the app API on a **local** server. It signs in as the demo administrator, uses dates relative to today and stops if the records already exist. It writes real records (including a suspension, which switches that account off): never run it against a live hospital.

## Tests

`tests/Feature/NativeClient/HrMobileTest.php`, `tests/Feature/HR/HrLifecycleGuardsTest.php`, `DataTablesRequestShapeTest.php`, `RateLimitTest.php`; in the app `test/workbenches_mobile_test.dart`, `test/payroll_staff_bills_test.dart` and `test/facts_test.dart`.

## Form fields and known gaps (compared with the web)

The staff app's forms send the same keys as the web modals. Added after the HR end-to-end walk: leave request **Relief staff**; leave type **requests a year, months of service, carry forward allowed, gender, colour**; **Paid suspension**; pay head **Taxable**; promotion **effective date** and **next promotion due**; qualification **date obtained** and **notes**; training **notes**; **Mark paid** now asks for the **bank** when paying by transfer (`payroll/banks`), which the server requires.

Also in the app, added after the walk (each calls the web's own endpoint):

| Feature | In the app |
|---|---|
| Initialise leave balances | Leave balances → **Initialise balances** (`leave-balances/initialize`, year) |
| CSV exports | Payroll batch → **Batch (CSV)** (`payroll/{id}/export`); Staff registry → **Staff register (CSV)** (`staff-registry/export`) |
| Qualification and training imports | **Import** button (`qualifications/import`, `trainings/import`, `.csv`/`.xlsx`/`.xls`) and **Import template (CSV)** in the **Download** menu. `ModuleSpec.importPath` and `ModuleSpec.toolbarActions` are the generic hooks |
| Leave calendar | Clashes (`leave-calendar/conflicts`), busiest days (`heatmap`) and by-department totals (`department-summary`) under the month's figures |
| Duplicate staff in a payroll month | **Create batch** first calls `payroll/check-duplicates`; a dialog lists staff who already have payroll, only Draft ones can be ticked for replacement (`duplicate_action=selective`, `replace_staff_ids`) |
| Suspension, termination | **Related disciplinary query** (open queries) |

Still web only (the staff app opens the web page, nothing is hidden):

| Area | Gap |
|---|---|
| Payroll | The estimate by department or staff (`staff-summary`, `staff-by-criteria`) |
| Forms | Promotion **new grade level**; unit **head**; **active** switches of cadre, grade level and unit; pay head **liability account** |

Note: the web's Initialise balances dialog also shows *carry forward* and *reset existing* switches, but `LeaveBalanceController@initializeYear` only reads `year` (and optional `staff_ids`), so the app sends just the year.
