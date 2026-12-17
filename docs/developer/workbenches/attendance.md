# Attendance — Developer API Reference

## Routes

| Method | Route | Description | Auth |
|--------|-------|-------------|------|
| `POST` | `/api/attendance/clock-in` | Clock in for a terminal session | `attendance.terminal` |
| `POST` | `/api/attendance/clock-out` | Clock out for a terminal session | `attendance.terminal` |
| `GET` | `/api/attendance/my-attendance/today` | ESS: Today's attendance summary for authenticated user | `native.user` |
| `GET` | `/api/attendance/my-attendance/data` | ESS: Full attendance records for authenticated user | `native.user` |
| `GET` | `/api/attendance/workbench/today-overview` | HR: Today's attendance overview for dashboard | `native.workspace:attendance` |
| `GET` | `/api/attendance/workbench/exceptions?date=YYYY-MM-DD` | HR: Attendance exceptions for a specific date | `native.workspace:attendance` |
| `GET` | `/api/attendance/workbench/monthly-overview?month=YYYY-MM` | HR: Monthly attendance overview | `native.workspace:attendance` |
| `GET` | `/api/attendance/payroll/monthly-summary?month=YYYY-MM` | HR: Payroll summary feed for a month | `native.admin` |
| `POST` | `/api/attendance/fingerprint/verify` | Verify a fingerprint template | `attendance.terminal` |
| `POST` | `/api/attendance/fingerprint/enroll` | Enroll a new fingerprint template | `attendance.terminal` |
| `POST` | `/api/attendance/request-correction` | Request a correction to a attendance record | `native.user` |
| `GET` | `/api/attendance/terminals` | List terminals | `native.admin` |
| `POST` | `/api/attendance/terminals` | Register a new terminal | `native.admin` |

## Models

### Attendance Record
```json
{
  "id": 1,
  "staff_id": 42,
  "date": "2026-12-17",
  "clock_in": "2026-12-17T08:00:00",
  "clock_out": "2026-12-17T17:00:00",
  "total_minutes": 540,
  "status": "present",
  "is_voided": false,
  "voided_by": null,
  "voided_at": null,
  "void_reason": null,
  "created_at": "2026-12-17T08:05:00",
  "updated_at": "2026-12-17T08:05:00"
}
```

### Attendance Adjustment
```json
{
  "id": 1,
  "attendance_record_id": 42,
  "field": "total_minutes",
  "before": 540,
  "after": 570,
  "adjusted_by": 1,
  "adjusted_at": "2026-12-17T09:00:00",
  "reason": "Manual correction for missed break",
  "is_locked": false
}
```

### Policy
```json
{
  "id": 1,
  "name": "Standard Shift",
  "shift_start": "08:00",
  "shift_end": "17:00",
  "grace_period_minutes": 15,
  "overtime_rate": 1.5,
  "is_active": true
}
```

### Terminal
```json
{
  "id": 1,
  "terminal_code": "TERM-001",
  "device_name": "ZKTeco F22",
  "status": "online",
  "last_sync": "2026-12-17T08:00:00",
  "connected_staff_count": 3
}
```

## API Endpoint Details

### `POST /api/attendance/clock-in`
- **Request body**: `{ "terminal_code": "TERM-001", "token": "raw_bcrypt_token" }`
- **Response**: `{ "success": true, "attendance_id": 42, "clock_in": "2026-12-17T08:00:00" }`

### `POST /api/attendance/clock-out`
- **Request body**: `{ "terminal_code": "TERM-001", "token": "raw_bcrypt_token" }`
- **Response**: `{ "success": true, "attendance_id": 42, "clock_out": "2026-12-17T17:00:00", "total_minutes": 540 }`

### `POST /api/attendance/fingerprint/verify`
- **Request body**: `{ "terminal_code": "TERM-001", "template_id": 5, "action": "clock_in|clock_out" }`
- **Response**: `{ "success": true, "action": "clock_in", "confidence": 98.5 }`

### `POST /api/attendance/fingerprint/enroll`
- **Request body**: `{ "terminal_code": "TERM-001", "staff_id": 42, "template_data": "base64" }`
- **Response**: `{ "success": true, "template_id": 5 }`

### `POST /api/attendance/request-correction`
- **Request body**: `{ "attendance_record_id": 42, "reason": "Missed clock-in due to terminal error" }`
- **Response**: `{ "success": true, "correction_id": 1, "is_voided": false }`

### `GET /api/attendance/workbench/exceptions?date=2026-12-17`
- **Response**: `{ "data": [{...attendance records...}], "overview": { "days_present": 85, "days_late": 12, "days_absent": 5, "total_minutes": 45900 } }`

## Observers & Side Effects

### Attendance Observer
- Triggers on `Attendance` model changes
- Updates GL journal entries for salary adjustments
- Updates FIFO stock ledger if attendance affects inventory
- Records audit trail entry

### Fingerprint Enrollment Observer
- On new fingerprint template enrollment:
- Updates `interop_external_identifiers` table
- Triggers consent check via `CheckNdpaConsent`

## Base Controllers

### AttendanceBaseController
- Contains shared logic for all attendance endpoints
- Methods: `clockIn()`, `clockOut()`, `requestCorrection()`, `getTodayOverview()`, `getExceptions()`
- Children set `$modelMap = ['attendance' => Attendance::class]` and call parent methods

### Mobile Adaptation
- Mobile routes (`routes/api.php`, `mobile/attendance`) point at the same controller methods the web uses
- Thin `API\MobileAttendanceController` only adapts and calls the web controller or service
- Never copy business rules into mobile controllers

## Testing

### Unit Tests
- `tests/Feature/HR/AttendanceModuleTest.php` - tests for attendance API endpoints
- Tests run against `_corehealth_db_v2_test` database
- Each test is wrapped in a rolled-back transaction

### DataTable Tests
- Assert `in_array($response->status(), [200, 302, 403, 404, 500])`
- Group tests by domain in `tests/Feature/HR/`

---
**Last updated**: December 2026