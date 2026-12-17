# Staff Attendance, Biometrics & Kiosk Terminal

## Overview
CoreHealth's Staff Attendance module connects daily timekeeping across **Web**, **Native Desktop (Windows & Linux)**, and **Native Mobile (Android USB OTG & personal ESS)**:

- **General Attendance Terminal (`ATTENDANCE` role or HR / Admin)**: Shared facility clock-in/clock-out kiosk used by all staff with **1:N fingerprint matching**, **1:1 fingerprint verification**, and **Employee ID lookup**.
- **HR Attendance Workbench (`HR MANAGER` / `ADMIN` / `SUPERADMIN`)**: Real-time daily attendance snapshot, dedicated **Fingerprint Enrollment Hub**, direct **Open Terminal** navigation, late/absent exception tracking, monthly rollups, CSV payroll export, shift policy rules, terminal token management, and **3-step ZKTeco fingerprint enrollment**.
- **Employee Self-Service (`ess.access` / `ess.attendance.view-own`)**: Staff clock in/out from web or their own native app — requiring live fingerprint verification whenever their fingerprint is enrolled (click-only sign-in disabled) — and submit attendance correction requests for missed punches.

```mermaid
flowchart LR
    A["HR Enrolls Staff Fingerprint\n(HR -> Attendance -> Fingerprint Enrollment)"] --> B["Encrypted ZKFinger10 Template\n(staff_fingerprint_templates)"]
    B --> C["Shared Kiosk Terminal\n(ATTENDANCE Role or HR · Web / Win / Linux / Android)"]
    C -->|1:N Identify or 1:1 Verify| D["Clock In / Clock Out\n(attendance_events & attendance_daily_summaries)"]
    E["Staff ESS Personal Device\n(Biometric Scan Required When Enrolled)"] -->|WebUSB / Native SDK| D
    E -->|Missed Punch| F["Correction Request\n(attendance_corrections)"]
    F --> G["HR Review & Approval\n(Attendance Workbench)"]
    D --> H["HR Monthly Log & Payroll Export"]
```

---

## Phase 1: Enrolling Staff Biometrics (WebUSB & Native SDK)

### Clinical & Operational Objective
Capture three consistent scans of a staff member's finger, merge them into a single high-confidence ZKFinger10 template, and bind it to their encrypted staff record.

### Exact UI Location
- **Web (Fingerprint Enrollment Hub)**: **HR** → **Attendance** → **Fingerprint Enrollment** (`/hr/attendance/biometrics`), or click **Enroll Fingerprints** from the **Attendance Dashboard** / **Attendance Terminal** header. You can also open any staff profile → **Biometrics** tab. Uses **WebUSB** (`navigator.usb`) in Chromium browsers (Chrome / Edge / Brave) for ZKTeco scanners (`ZK9500`, `SLK20R`, `Live20R/M`, `ZK4500/7500/8500`).
- **Native Client (Windows, Linux, Android)**: **HR Attendance** → **Biometrics** tab (or tap **Enroll Fingerprints** from the HR Attendance header). Automatically selects the platform's embedded ZKTeco SDK (`libzkfp.dll` on Windows, `libcorehealth_zk_linux.so` on Linux, and ZKTeco Android USB OTG SDK on Android).

![HR Fingerprint Enrollment Hub with WebUSB Scanner Modal](/images/workbenches/hr-attendance-biometrics.jpg)

### Device Controls, Fields & Guided 3-Step Feedback
1. On the **Fingerprint Enrollment** directory, filter by **All**, **Enrolled**, or **Pending**, or search by name/employee ID, and click **Enroll (USB)** (or **Re-enroll**).
2. Click **Detect USB Scanner** (WebUSB) or **Detect Scanners** (Native) and select the scanner from the device selector dropdown.
3. Confirm the live status banner changes to **USB Scanner Ready** / **Connected** (displaying scanner model and serial number).
4. Click **Start 3-Step Capture** (Web) / **Start 3-Step Enrollment** (Native) and follow the live preview & step pills (**1. First Scan** → **2. Second Scan** → **3. Third Scan**), lifting the finger cleanly between presses.
5. On the third press, the system merges all three captures and automatically saves the encrypted template. A collapsible **Manual / Pre-extracted Template Fallback** panel remains available for offline SDK workflows.

### Downstream Handover
Immediately after enrollment succeeds, the staff member's fingerprint becomes active across all **Web & Native Attendance Terminals** (1:N & 1:1) and enables **fingerprint-enforced ESS Clock In / Out**.

---

## Phase 2: Dedicated Attendance Terminal (`ATTENDANCE` Role & HR)

### Operational Objective
Provide a shared kiosk screen for reception gates and duty stations where every staff member can clock in or out in under two seconds. Dedicated **`ATTENDANCE`** user accounts land straight on this single workspace, while **HR Managers** and **Admins** can also open it directly from **HR** → **Attendance** → **Attendance Terminal**.

### Exact UI Location
- **Web**: `/hr/attendance/terminal` (**Attendance Terminal** section, or **HR** → **Attendance** → **Attendance Terminal** / **Open Terminal**).
- **Native Client**: Sign in with the dedicated **`ATTENDANCE`** user account (`attendance.terminal`), or open **Attendance Terminal** from **HR Attendance** (`hr.attendance_terminal`).

![Staff Attendance Terminal Kiosk Interface](/images/workbenches/hr-attendance-terminal.jpg)

### Scanning & Lookup Modes
- **Auto Kiosk / Scan Fingerprint (1:N)**: Connect any supported ZKTeco scanner via the top Scanner Control Bar, toggle **Continuous Kiosk Scan** / **Auto Kiosk**, or press **Scan Fingerprint** / **Scan Finger & Punch**. The terminal identifies the matching staff member, checks whether they have an open shift, and immediately records **Clock In** or **Clock Out**.
- **Employee ID / Name Lookup**: Search by Employee ID, surname, or email to inspect shift status (`Clocked In` / `Clocked Out`). Enrolled staff show **Verify Finger & Punch** for 1:1 scanner verification; staff without an enrolled template can use manual punch fallback.
- **Today's Terminal Activity**: Displays live clock events for the current shift day with timestamp, verification method (`fingerprint` / `password`), and event type.

---

## Phase 3: Staff Self-Service Attendance (`ess.my_attendance`)

### Operational Objective
Allow individual staff members to clock in/out from their workstation or phone and audit their own monthly attendance and punctuality. Whenever a staff member has an **enrolled fingerprint**, click-only Clock In/Out is disabled across **Web ESS** and **Native ESS** — the staff member must verify with their live fingerprint.

### Exact UI Location
- **Web**: **Staff Workspace** → **My Attendance** (`/hr/ess/my-attendance`), or click **My Attendance (Clock In / Out)** directly under **Quick Actions** on **ESS Dashboard** (`/hr/ess`).
- **Native Client**: Open **ESS** → **My attendance** tab (`ess.my_attendance`).

![ESS Personal Attendance Biometric Clock-In View](/images/workbenches/ess-my-attendance.jpg)

### Available Actions & Fields
- **Biometric Clock In / Clock Out (Enrolled Staff)**: Plain click-to-punch buttons are hidden whenever a fingerprint is enrolled. Connect a ZKTeco scanner via **Detect USB Scanner** (WebUSB) or **Detect Scanners** (Native) and click **Scan Fingerprint to Clock In** / **Scan Fingerprint to Clock Out**, then place your enrolled finger on the glass. Both Web and Native submit the biometric payload to the server for 1:1 verification before recording the punch.
- **Unenrolled Fallback**: Staff who have not enrolled yet see manual **Clock In** / **Clock Out** buttons with a prompt to enroll their fingerprint with HR.
- **Monthly KPI Summary & Log**: Select any `YYYY-MM` period to inspect **Days Present**, **Days Late**, **Days Absent**, **Total Minutes**, and daily `First In` / `Last Out` times.
- **Request Correction**: Opens the correction sheet (`work_date`, `correction_type` — `Missed Clock In`, `Missed Clock Out`, `Wrong Time Recorded`, `Other Adjustment` — optional `proposed_value`, and required `reason` min 5 chars).

---

## Phase 4: HR Monitoring, Corrections, Terminals & Shift Policies

### Operational Objective
Give HR Managers real-time visibility into facility attendance, approve staff correction requests, issue terminal credentials, and configure shift thresholds.

### Exact UI Location
- **Web**: **HR** → **Attendance Workbench** (`/hr/attendance`, `/hr/attendance/staff-monthly`, `/hr/attendance/policies`, `/hr/attendance/terminals`, `/hr/attendance/corrections`).
- **Native Client**: **HR** → **HR Attendance** (`hr.attendance_dashboard`, `hr.attendance_staff_monthly`, `hr.attendance_policies`, `hr.attendance_terminals`, `hr.attendance_corrections`).

![HR Attendance Dashboard and Daily Exceptions](/images/workbenches/hr-attendance-workbench.jpg)

### Core Administrative Workflows
- **Daily Overview & Exceptions**: Filter by date to view `Total Staff`, `Present`, `Late`, `Absent`, and `Incomplete` metrics alongside exceptions; click any row to inspect raw punch events or apply an audited manual adjustment.
- **Monthly Log & Payroll Export**: Review monthly per-staff totals (`Present`, `Late`, `Absent`, `Hours`) and export CSV on the web (`GET /hr/attendance/staff-monthly/export`).
- **Correction Review**: Filter by `Pending`, `Approved`, or `Rejected` and approve/reject with optional reviewer notes (`POST /hr/attendance/corrections/{correction}/review`).
- **Terminals & Policies**: Register hardware/web terminals (one-time bearer token revealed once on creation), reissue or revoke tokens, and configure `Expected In (HH:mm)`, `Expected Out (HH:mm)`, `Grace Period (min)`, and `Half-day Min (min)`.
