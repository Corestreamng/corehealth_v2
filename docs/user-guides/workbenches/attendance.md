# Staff Attendance Workbench

## Overview
The Staff Attendance workbench provides terminal clock-in/clock-out functionality, personal attendance history for staff, and HR dashboard views for managing and monitoring attendance across the facility.

## Terminal Clock-in / Clock-out
- Staff use a terminal device to clock in and out using fingerprint or badge
- API: `POST /api/attendance/clock-in` and `POST /api/attendance/clock-out`
- Terminal bearer token format: `<terminal_code>:<raw_token>` with bcrypt hash
- Middleware: `attendance.terminal` validates the token before processing
- Fingerprint templates (ZKFPM) are stored server-side encrypted

## ESS Personal Attendance History
- Staff can view their own attendance records via the ESS portal
- Routes: `/hr/attendance/my-attendance` (Overview), `/hr/attendance/my-attendance/today`, `/hr/attendance/my-attendance/data`
- Shows: clock-in/clock-out times, total minutes, status (present/late/absent)
- Users can request corrections for missed clockings

## HR Workbench — Attendance Dashboard
- Routes: `/hr/attendance` (workbench), `/api/attendance/workbench/today-overview`, `/api/attendance/workbench/exceptions?date=YYYY-MM-DD`
- **Today Dashboard**: Summary cards showing days present, late, absent, and total minutes
- **Exceptions Table**: Lists staff with attendance exceptions for a selected date
  - Columns: Staff name, Unit, Status, Clock in, Clock out, Late minutes, Detail action
  - Select a date using the date filter pill
  - Click "Detail" to view full record

## Staff Monthly View
- View attendance by month for any staff member
- Route: `/hr/attendance/monthly?month=YYYY-MM`
- Shows monthly summary and per-day breakdown
- Filters by staff member, status, or date range

## Policy Management
- Define attendance policies (shift times, grace periods, overtime rules)
- API: `GET/POST /api/attendance/policies`
- Policies are applied when calculating late minutes and status

## Terminal Management
- Register and manage fingerprint terminals
- API: `GET/POST /api/attendance/terminals`
- Status: online/offline, last sync time, connected staff count
- Terminals can be enabled/disabled for clock-in/clock-out

## Payroll Monthly Summary Feed
- Auto-generated feed of attendance data for payroll processing
- Route: `/api/attendance/payroll/monthly-summary?month=YYYY-MM`
- Includes: total present days, late days, absent days, total minutes per staff member
- Used by payroll system to calculate salary adjustments

## Correction & Voiding
- Corrections use immutable audit trail:
  - `is_voided`: boolean flag on attendance record
  - `voided_by`: user who voided the record
  - `voided_at`: timestamp of void
  - `void_reason`: text reason for correction
- `attendance_adjustments` table records before/after values
- `attendance.adjust.locked-period`: periods where adjustments are prohibited

---
**Last updated**: December 2026