# All Encounters (API reference)

## Routes

| Web (`routes/web.php`) | Staff app (`routes/api.php`) | Method on `EncounterWorkbenchController` |
|---|---|---|
| `allPrevEncounters`, `encounter-workbench` | `mobile/encounters` (JSON lookups) | `index` |
| `encounter-workbench/list` | `mobile/encounters/list` | `listData` |
| `encounter-workbench/kpi-strip` | `mobile/encounters/kpi-strip` | `kpiStrip` |
| `encounter-workbench/details/{id}` | `mobile/encounters/details/{id}` | `details` |
| `logbook`, `logbook-drilldown`, `kpi`, `clinic`, `doctor`, `revenue`, `patients`, `export` | web only | analytics and print |

Mobile routes need `auth:sanctum`, `native.workspace:reception` and `mobile.json`.

## Code

- `EncounterWorkbenchBaseController`: filters, doctor self-scope, `newPatientIds` / `countNewPatients`, `childCounts`.
- `Tabs/*`: one class per tab. `OpsAuditBaseController::buildDataTableResponse` takes an optional `$hydrate` callback run once on the fetched rows.
- Front end: `public/js/encounter-workbench.js`, `public/css/encounter-workbench.css`, `resources/views/admin/encounters/`.

## Performance rules

- The list does not compute headline figures; `kpi-strip` does. Only the printed report builds both.
- Never count child tables by joining several at once: rows multiply. Use `childCounts`.
- `product_requests` has no index on `encounter_id`: look prescriptions up through `patient_id` for a page of rows.
- List rows carry `summary` (plain values) for the staff app beside the HTML cells.

## Front-end behaviour

Filters apply themselves (250 ms debounce); a tab is fetched when first shown and again only after the filters change; Chart.js 4 loads when the first chart is drawn (the layout ships version 2). Tabs are switched by the page script.

## Tests

`tests/Feature/Encounters/EncounterWorkbenchTest.php`, `tests/Feature/NativeClient/HealthRecordsMobileTest.php`.
