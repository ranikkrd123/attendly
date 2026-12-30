# Personal HRMS — Development Plan

> **Version:** 1.0.0  
> **Last updated:** July 2026  
> **Status:** Foundation complete — MVP in progress

> **Scope change, 29 December 2026:** Assets, Announcements, Notice Board and Directory were removed because they are not in the client specification. Their database tables and data are kept. Mentions of them below are history.

---

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Tech Stack](#2-tech-stack)
3. [Roles & Permissions](#3-roles--permissions)
4. [MVP Scope (v1)](#4-mvp-scope-v1)
5. [Build Phases & Roadmap](#5-build-phases--roadmap)
6. [Attendance System (ESSL Import)](#6-attendance-system-essl-import)
7. [Database Schema](#7-database-schema)
8. [API Structure](#8-api-structure)
9. [Frontend Pages](#9-frontend-pages)
10. [Sprint Plan](#10-sprint-plan)
11. [Current Progress](#11-current-progress)
12. [Out of Scope (v1)](#12-out-of-scope-v1)

---

## 1. Project Overview

**Personal HRMS** is a full Human Resource Management System for a single company. It covers employee management, attendance (via ESSL biometric import), leave, payroll, and supporting HR modules.

| Item | Value |
|------|-------|
| App name | Personal HRMS |
| Company model | Single company |
| Timezone | Asia/Kolkata (IST) |
| Language | English |
| Deployment (initial) | Local development |

---

## 2. Tech Stack

| Layer | Technology |
|-------|------------|
| Backend | Laravel 12 (REST API) |
| Frontend | React SPA + Bootstrap 5 |
| Auth | Laravel Sanctum (Bearer tokens) |
| Database | MySQL 8 |
| Build | Vite 7 |
| HTTP client | Axios |
| Routing | React Router |

### Architecture

```
React SPA (Bootstrap 5)
        ↓  REST API (JSON)
Laravel 12 + Sanctum
        ↓
MySQL 8 (attendance_db)
```

---

## 3. Roles & Permissions

### Full roadmap (future)

| Role | Access |
|------|--------|
| Super Admin | Full access (`*`) |
| HR | Employees, attendance, leave, payroll, reports, documents |
| Manager | Team attendance, leave approval, team reports |
| Team Lead | Team attendance, leave recommendation |
| Employee | Self attendance, leave, profile, documents, payslip |

### MVP (v1) — simplified

| Role | Access |
|------|--------|
| **Admin (HR)** | Full MVP modules: employees, departments, designations, attendance import, leave approval, holidays, dashboards |
| **Employee** | View own attendance, apply leave, view leave balance, employee dashboard |

---

## 4. MVP Scope (v1)

### Included in MVP

| Module | Features |
|--------|----------|
| **Auth** | Login, logout, forgot password |
| **Employees** | Minimal CRUD: code, name, email, department, designation, joining date, status, shift |
| **Departments** | Admin CRUD |
| **Designations** | Admin CRUD |
| **Shifts** | 3 predefined shifts; HR assigns per employee |
| **Attendance** | ESSL `.dat` import, preview, daily summary, monthly grid, HR corrections, Excel export |
| **Holidays** | Manual add + Excel import |
| **Leave** | Types (CL, SL, EL, UL), apply, approve/reject, balance, half-day |
| **Dashboard** | Separate Admin + Employee dashboards |

### Excluded from MVP (later phases)

- Payroll, PF, ESIC, tax, payslips
- Full 5-role RBAC
- 2FA, session management, audit logs
- Expenses, assets, recruitment, training, etc.
- Biometric API (import-only for now)
- PDF export

---

## 5. Build Phases & Roadmap

All 26 phases from the functional specification, ordered by priority.

### Phase 1 — Authentication & User Management `[HIGH]` `[MVP: partial]`

| Module | Pages | MVP |
|--------|-------|-----|
| Login | list, create, edit, view | ✅ Login |
| Forgot Password | — | ✅ |
| Reset Password | — | ⬜ |
| Profile | — | ⬜ |
| Roles | — | ⬜ (MVP: admin/employee only) |
| Permissions | — | ⬜ |
| 2FA | — | ⬜ |
| Session Management | — | ⬜ |

---

### Phase 2 — Dashboard `[HIGH]` `[MVP: partial]`

| Module | MVP |
|--------|-----|
| Admin Dashboard | ✅ Shell |
| HR Dashboard | ⬜ (merged into Admin in MVP) |
| Manager Dashboard | ⬜ |
| Employee Dashboard | ✅ Shell |
| Widgets | ⬜ |
| Charts | ⬜ |

---

### Phase 3 — Employee Management `[HIGH]` `[MVP: partial]`

| Module | Fields / Notes | MVP |
|--------|----------------|-----|
| **Employees** | employee_id, photo, first_name, last_name, gender, dob, blood_group, email, mobile, address, joining_date, department, designation, manager, employment_type, status, bank_account, ifsc, pan, aadhaar | ✅ Minimal fields |
| Employment | — | ⬜ |
| Salary | — | ⬜ |
| Bank | — | ⬜ |
| Documents | — | ⬜ |
| Emergency Contact | — | ⬜ |
| Education | — | ⬜ |
| Experience | — | ⬜ |
| Family | — | ⬜ |
| Exit | — | ⬜ |

**MVP employee fields:** `employee_code`, `first_name`, `last_name`, `email`, `department_id`, `designation_id`, `shift_id`, `joining_date`, `status`

**Mapping rule:** `employee_code` = ESSL machine user ID (e.g. machine `20` → code `20`)

---

### Phase 4 — Department Management `[HIGH]` `[MVP]`

| Module | MVP |
|--------|-----|
| Departments | ✅ CRUD |

---

### Phase 5 — Designation Management `[HIGH]` `[MVP]`

| Module | MVP |
|--------|-----|
| Designations | ✅ CRUD |

---

### Phase 6 — Attendance `[HIGH]` `[MVP]`

| Module | MVP |
|--------|-----|
| Check In | ⬜ (via import, not web punch) |
| Check Out | ⬜ (via import) |
| Manual Attendance | ⬜ |
| **Attendance Sheet** | ✅ Monthly grid |
| Attendance Calendar | ⬜ |
| Late | ✅ (15 min grace) |
| Early Exit | ⬜ |
| Break | ⬜ |
| Overtime | ⬜ |
| Reports | ⬜ |

**Attendance sheet workflow:**

- Default view: current month
- New month: automatic blank sheet
- History: stored permanently
- Filters: month, year, department, employee
- Statuses: Present, Absent, Leave, Half Day, Holiday, WFH, Weekly Off

**Database rule:** Never create monthly attendance tables. Use `attendance_date` and filter by month/year.

---

### Phase 7 — Monthly Attendance Cycle `[HIGH]` `[MVP: partial]`

| Module | MVP |
|--------|-----|
| Auto New Month | ✅ (implicit via date filter) |
| History | ✅ |
| Month Filter | ✅ |
| Lock Month | ⬜ |
| Close Month | ⬜ |
| Payroll Sync | ⬜ |

---

### Phase 8 — Shift Management `[HIGH]` `[MVP]`

| Module | MVP |
|--------|-----|
| **Shift** | ✅ 3 shifts seeded |
| Roster | ⬜ |
| Weekend | ✅ Day shifts: Sat/Sun off |
| Grace Time | ✅ 15 minutes |

**Predefined shifts:**

| Shift | Code | Timing | Weekend off |
|-------|------|--------|---------------|
| Day Shift A | DAY_A | 10:30 AM – 6:30 PM | Yes |
| Day Shift B | DAY_B | 11:00 AM – 7:00 PM | Yes |
| Afternoon Shift | AFTERNOON | 2:00 PM – 10:00 PM | No |

---

### Phase 9 — Leave Management `[HIGH]` `[MVP]`

| Module | MVP |
|--------|-----|
| Leave Types | ✅ CL, SL, EL, UL |
| Apply | ✅ Employee self-service |
| Approval | ✅ Admin approves/rejects |
| Balance | ✅ |
| History | ✅ |
| Calendar | ⬜ |

**Leave types (seeded):**

- Casual Leave (CL) — 12 days
- Sick Leave (SL) — 12 days
- Earned Leave (EL) — 15 days
- Unpaid Leave (UL) — 0 days

**Half-day leave:** Supported in MVP.

---

### Phase 10 — Holiday Management `[HIGH]` `[MVP]`

| Module | MVP |
|--------|-----|
| Holiday List | ✅ Manual + Excel import |
| Optional Holidays | ⬜ |

---

### Phase 11 — Payroll `[HIGH]` `[POST-MVP]`

| Module | Notes |
|--------|-------|
| Salary Structure | |
| Generate Payroll | Workflow: read attendance → earnings → deductions → payslip PDF → lock |
| Payslip | |
| Bonus | |
| Deduction | |
| Tax | |
| PF | |
| ESIC | |

**MVP:** Skip payroll entirely.

---

### Phase 12 — Expense `[MEDIUM]`

| Module |
|--------|
| Expense Claim |
| Approval |
| Bills |

---

### Phase 13 — Assets `[MEDIUM]`

| Module |
|--------|
| Asset Inventory |
| Assign |
| Return |
| History |

---

### Phase 14 — Performance `[MEDIUM]`

| Module |
|--------|
| Goals |
| Review |
| KPI |
| Promotion |

---

### Phase 15 — Recruitment `[MEDIUM]`

| Module |
|--------|
| Jobs |
| Candidates |
| Interview |
| Offer |

---

### Phase 16 — Training `[MEDIUM]`

| Module |
|--------|
| Programs |
| Certificates |

---

### Phase 17 — Documents `[MEDIUM]`

| Module |
|--------|
| Letters |
| Templates |
| PDF |

---

### Phase 18 — Announcements `[MEDIUM]`

| Module |
|--------|
| Posts |
| Attachments |

---

### Phase 19 — Notice Board `[MEDIUM]`

| Module |
|--------|
| Policies |
| Events |

---

### Phase 20 — Directory `[MEDIUM]`

| Module |
|--------|
| Search |
| Org Chart |

---

### Phase 21 — Reports `[MEDIUM]`

| Module |
|--------|
| Attendance |
| Leave |
| Payroll |
| Employee |
| Attrition |
| Joining |

**MVP:** Excel export for monthly attendance sheet only.

---

### Phase 22 — Notifications `[MEDIUM]`

| Module |
|--------|
| Email |
| Browser |
| SMS |

---

### Phase 23 — Settings `[MEDIUM]`

| Module |
|--------|
| Company |
| SMTP |
| Working Days |
| Timezone |
| Currency |
| Branding |

---

### Phase 24 — Audit Logs `[MEDIUM]`

| Module |
|--------|
| Login Logs |
| Activity Logs |

---

### Phase 25 — Backup & Security `[MEDIUM]`

| Module |
|--------|
| Backup |
| Restore |
| Password Policy |
| IP Restriction |

---

### Phase 26 — API `[MEDIUM]`

| Module |
|--------|
| Auth API |
| Employee API |
| Attendance API |
| Leave API |
| Payroll API |

**Note:** MVP uses REST API for React SPA; dedicated external API docs can come in this phase.

---

## 6. Attendance System (ESSL Import)

### Data source

- **Device:** ESSL / eTimeTrackLite
- **Format:** Tab-separated `.dat` file
- **Process:** HR exports from machine → uploads to HRMS

### File format

```
EmployeeID    DateTime              Verify  WorkCode  Sensor  Reserved
       20    2025-07-01 09:36:56    1       4         1       0
```

| Column | Description |
|--------|-------------|
| 1 | Machine user ID → maps to `employee_code` |
| 2 | Punch datetime (`Y-m-d H:i:s`) |
| 3 | Verify type (1 = fingerprint) |
| 4 | Work code |
| 5 | Device/sensor ID |
| 6 | Reserved (0) |

### Import rules

| Rule | Behavior |
|------|----------|
| Store punches | All punches saved in `attendance_punches` |
| Display | First punch = check-in, last punch = check-out |
| Dedup | Ignore duplicates within 60 seconds |
| Re-import | Skip duplicate `(employee_id, punch_datetime)` |
| Unknown ID | Skip + report in import summary |
| Single punch | Mark Present, flag "missing checkout" |
| Preview | Show matched/skipped/duplicate counts before save |
| HR correction | Edit check-in/out on daily summary after import |

### Import flow

```
HR uploads .dat
    → Parse & validate
    → Preview (matched / skipped / duplicates)
    → HR confirms
    → Save to attendance_punches
    → Build attendance_daily (first/last per day)
    → Update monthly grid
```

### Monthly grid statuses

| Code | Status |
|------|--------|
| P | Present |
| A | Absent |
| L | Leave |
| HD | Half Day |
| H | Holiday |
| WFH | Work From Home |
| WO | Weekly Off |

---

## 7. Database Schema

### Core tables (MVP)

```
users
├── id, name, email, role (admin|employee), password, timestamps

departments
├── id, name, description, is_active, timestamps

designations
├── id, name, description, is_active, timestamps

shifts
├── id, name, code, start_time, end_time, grace_minutes, weekend_off, is_active, timestamps

employees
├── id, user_id, employee_code, first_name, last_name, email
├── department_id, designation_id, shift_id, joining_date, status, timestamps

holidays
├── id, name, date, is_optional, description, timestamps

leave_types
├── id, name, code, default_days, is_paid, is_active, timestamps

leave_balances
├── id, employee_id, leave_type_id, year, total_days, used_days, timestamps

leave_requests
├── id, employee_id, leave_type_id, from_date, to_date
├── is_half_day, half_day_type, days, reason, status
├── approved_by, approved_at, admin_remarks, timestamps

attendance_imports
├── id, filename, device_serial, total/imported/skipped/duplicate_records
├── status (preview|completed|failed), preview_data (JSON), imported_by, timestamps

attendance_punches
├── id, employee_id, machine_user_id, punch_datetime
├── verify_type, work_code, device_sensor, device_serial
├── import_batch_id, source, timestamps
└── UNIQUE (employee_id, punch_datetime)

attendance_daily
├── id, employee_id, attendance_date, check_in, check_out
├── punch_count, total_work_minutes, late_minutes, missing_checkout
├── status, is_corrected, corrected_by, import_batch_id, remarks, timestamps
└── UNIQUE (employee_id, attendance_date)
```

### Roadmap tables (post-MVP)

- `payrolls`, `salary_structures`, `payslips`
- `expense_claims`, `assets`, `asset_assignments`
- `performance_goals`, `reviews`, `kpis`
- `job_postings`, `candidates`, `interviews`, `offers`
- `training_programs`, `certificates`
- `documents`, `announcements`, `notices`
- `audit_logs`, `login_logs`
- `company_settings`

---

## 8. API Structure

### Auth (implemented)

```
POST   /api/auth/login
POST   /api/auth/logout          [auth]
GET    /api/auth/user            [auth]
POST   /api/auth/forgot-password
GET    /api/health               [auth]
```

### MVP endpoints (to build)

```
# Departments
GET    /api/departments
POST   /api/departments
GET    /api/departments/{id}
PUT    /api/departments/{id}
DELETE /api/departments/{id}

# Designations
GET    /api/designations
POST   /api/designations
...

# Employees
GET    /api/employees
POST   /api/employees
GET    /api/employees/{id}
PUT    /api/employees/{id}
DELETE /api/employees/{id}

# Shifts
GET    /api/shifts

# Attendance
POST   /api/attendance/import/preview    [admin]
POST   /api/attendance/import/confirm    [admin]
GET    /api/attendance/sheet             [admin]  ?month=&year=&department_id=
GET    /api/attendance/daily/{id}        [admin]
PUT    /api/attendance/daily/{id}        [admin]  (HR correction)
GET    /api/attendance/my                [employee] ?month=&year=
GET    /api/attendance/export            [admin]  ?month=&year=  (Excel)

# Holidays
GET    /api/holidays
POST   /api/holidays
POST   /api/holidays/import              [admin]
...

# Leave
GET    /api/leave-types
GET    /api/leave/balance                [employee]
GET    /api/leave/requests
POST   /api/leave/requests               [employee]
PUT    /api/leave/requests/{id}/approve  [admin]
PUT    /api/leave/requests/{id}/reject   [admin]

# Dashboard
GET    /api/dashboard/admin              [admin]
GET    /api/dashboard/employee           [employee]
```

---

## 9. Frontend Pages

### Sidebar (MVP)

**Admin:** Dashboard, Employees, Departments, Designations, Attendance, Leave, Holidays  
**Employee:** Dashboard, My Attendance, My Leave

### Route map

```
/login
/dashboard
/employees          [admin]
/departments        [admin]
/designations       [admin]
/attendance         [admin]  — import, sheet, corrections
/leave              [admin]  — approvals
/holidays           [admin]
/my-attendance      [employee]
/my-leave           [employee]
```

### Full sidebar (roadmap)

Dashboard, Employees, Departments, Designations, Attendance, Shifts, Leave, Holidays, Payroll, Expenses, Assets, Performance, Recruitment, Training, Documents, Announcements, Notice Board, Directory, Reports, Settings, Audit Logs, Backup, API

---

## 10. Sprint Plan

### Sprint 0 — Foundation ✅ DONE

- [x] Laravel 12 + MySQL setup
- [x] Sanctum API auth
- [x] React SPA + Bootstrap 5 + Vite
- [x] Database migrations (all MVP tables)
- [x] Eloquent models
- [x] Seeders: shifts, leave types, admin user
- [x] Login page + dashboard shell
- [x] Role-based layout (Admin / Employee)

### Sprint 1 — Auth & Master Data ✅ DONE

- [x] Forgot password (API + UI)
- [x] Reset password (API + UI)
- [x] Admin middleware
- [x] Departments CRUD (API + UI)
- [x] Designations CRUD (API + UI)
- [x] Shifts list API

### Sprint 2 — Employees ✅ DONE

- [x] Employee CRUD (API + UI)
- [x] Link employee to user account (email login)
- [x] Assign department, designation, shift
- [x] Employee list with filters (search, department, shift, status)

### Sprint 3 — Attendance Import ✅ DONE

- [x] ESSL `.dat` parser service (`DatParserService`)
- [x] Import preview API + UI (matched/unmatched/duplicates + date range)
- [x] Import confirm + punch storage
- [x] Daily summary builder (first/last punch, work minutes, late minutes)
- [x] Duplicate handling (60 sec dedup + re-import skip)
- [x] Recent imports history

### Sprint 4 — Attendance Sheet ✅ DONE

- [x] Monthly grid view (employees × days) with color-coded statuses
- [x] Status calculation (present, absent, weekly off, holiday, future=blank)
- [x] Late minutes (15 min grace per shift) shown on grid
- [x] HR correction modal (edit check-in/out, status, remarks; shows raw punches)
- [x] Ensure-daily endpoint (correct days with no punches)
- [x] Excel export (.xlsx via maatwebsite/excel)
- [x] Employee "My Attendance" page + `/attendance/my` API

### Sprint 5 — Holidays & Leave ✅ DONE

- [x] Holiday CRUD + Excel import (`name`, `date`, `is_optional`, `description`)
- [x] Leave apply (employee) with half-day (first/second half, single-day guard)
- [x] Leave approval / rejection (admin) with remarks
- [x] Leave balance tracking (auto-provisioned per active type per year)
- [x] Sync approved leave → attendance status (marks days leave/half_day, corrected)
- [x] Admin leave-type CRUD + employee "My Leave" self-service page

### Sprint 6 — Dashboards & Polish ✅ DONE

- [x] Admin dashboard widgets (active employees, present/absent/on-leave today, pending leaves, late this month)
- [x] Admin dashboard lists (pending leave requests, upcoming holidays) with quick links
- [x] Employee dashboard (this-month present/absent/leave/late summary, leave balances, upcoming holidays)
- [x] Role-aware `/dashboard` API + loading/error states on the page
- [x] Clickable stat cards linking to the relevant modules

### Post-MVP — Payroll Phase 1 ✅ DONE

- [x] Configurable salary structures per employee (earnings + fixed deductions), active-version handling
- [x] Monthly payroll run → payslips for all active employees with a structure
- [x] LOP engine: per-day rate = gross ÷ calendar days; deduct Absent + Unpaid leave (paid leave/holiday/week-off don't reduce)
- [x] Draft → Lock workflow (locked runs are read-only; regeneration blocked)
- [x] PDF payslips (barryvdh/laravel-dompdf) + on-screen payslip modal
- [x] Employee self-service: view/download own payslips (locked runs only), with access guards
- [x] `DemoAttendanceSeeder` also seeds salary structures for payroll demos

### Post-MVP — Reports Phase 1 ✅ DONE

- [x] Attendance report: per-employee summary, daily trend (stacked bar), status distribution (pie), Excel export
- [x] Leave report: by type (pie), monthly trend (bar), by-employee table, status summary, Excel export
- [x] Payroll report: totals, cost-by-department (bar), per-employee table, Excel export
- [x] `ReportService` (aggregates reuse the shared attendance status rules) + `GenericReportExport`
- [x] Reports page with tabs + filters (month/year/department); charts via `recharts` (code-split chunk)
- [x] Admin-only routes with role guards verified

### Post-MVP — Payroll Phase 2 ✅ DONE

- [x] Global statutory settings (single row): PF (rate + wage ceiling), ESI (rate + gross ceiling), Professional Tax (amount + threshold), each toggleable — admin UI via **Statutory Settings** modal on the Payroll page
- [x] Per-employee statutory applicability on the salary structure (PF/ESI/PT switches) + manual monthly **TDS** amount
- [x] Auto-calculated statutory deductions at payroll time:
  - PF = `pf_rate% × min(Basic, wage ceiling)`
  - ESI = `esi_rate% × gross` (only when gross ≤ ESI ceiling)
  - PT = flat amount (only when gross ≥ threshold)
  - TDS = manual per-employee monthly amount
- [x] **Bonus & one-off adjustments** per month (`payroll_adjustments`): bonuses add to earnings, one-off deductions subtract; applied on next generation; locked months are read-only
- [x] **Bank advice** Excel export per locked run (emp code, name, bank, account, IFSC, net pay + total) — bank fields added to employee profile
- [x] Payslip model/PDF/modal extended: `regular_gross`, `bonus_total`, `statutory_total`, `other_deductions`; lines tagged (bonus / statutory / one-off). LOP still uses regular gross ÷ calendar days
- [x] `DemoAttendanceSeeder` updated: statutory flags on structures, demo bank details; manual PF removed (now statutory)

### Post-MVP — Notifications ✅ DONE

- [x] `notifications` table + `Notification` model + `NotificationService` (`notify`, `notifyAdmins`)
- [x] Event hooks: new leave request → admins; leave approved/rejected → employee; payroll run locked → each employee (payslip available)
- [x] API: list (recent 50), unread-count, mark-read, mark-all-read (per-user, ownership-guarded)
- [x] Header **notification bell** with unread badge (polls every 60s) + dropdown **notification center**; click marks read and deep-links (`/leave`, `/my-leave`, `/my-payslips`)

### Post-MVP — Reports Phase 2 ✅ DONE

- [x] PDF exports for attendance, leave, and payroll reports (dompdf blade templates with brand styling)
- [x] Saved report presets per user (`saved_reports` table): save/load/delete filter combinations via **Saved Presets** dropdown
- [x] New charts:
  - Attendance: department-wise attendance %, top 10 late arrivals
  - Leave: request status pie (approved/pending/rejected)
  - Payroll: deduction breakdown pie (LOP, fixed, statutory, other)
- [x] Shared `ReportToolbar` component: Excel + PDF export buttons, preset management
- [x] Extended `ReportService` with `by_department`, `late_leaders`, `by_status_chart`, `deduction_breakdown`

### Post-MVP — Settings ✅ DONE

- [x] `company_settings` table (single row) + `CompanySetting` model
- [x] **Company profile**: name, legal name, registration, address, contact details
- [x] **Regional**: timezone, currency, currency symbol, date format
- [x] **Working days**: configurable Mon–Sun checkboxes (JSON storage)
- [x] **Email (SMTP)**: host, port, username, encrypted password, encryption, from address/name
- [x] **Branding**: app display name, primary color, logo URL; sidebar loads display name via `/settings/branding`
- [x] Payslips and report PDFs use `CompanySetting::displayName()` instead of hardcoded app name
- [x] Admin Settings page with tabbed UI (Company / Regional / Email / Branding)

### Post-MVP — Backlog

- Full 5-role RBAC (Super Admin / HR / Manager / Team Lead / Employee)
- Reports Phase 2: PDF report exports, saved/scheduled reports, more charts
- Payroll Phase 3: full slab-based TDS with annual projection, arrears, employer PF/ESI contributions
- Expenses, assets, recruitment, etc.

---

## 11. Current Progress

| Item | Status |
|------|--------|
| Laravel 12 project | ✅ |
| MySQL `attendance_db` | ✅ |
| Sanctum auth | ✅ |
| React + Bootstrap SPA | ✅ |
| MVP migrations | ✅ |
| Models & relationships | ✅ |
| Seeders (shifts, leave types, admin) | ✅ |
| Login API + UI | ✅ |
| Forgot / Reset password | ✅ |
| Admin middleware | ✅ |
| Departments CRUD | ✅ |
| Designations CRUD | ✅ |
| Shifts API | ✅ |
| Employees CRUD | ✅ |
| Employee login accounts | ✅ |
| Attendance import (.dat) | ✅ |
| Attendance sheet + grid | ✅ |
| HR correction | ✅ |
| Excel export | ✅ |
| My Attendance (employee) | ✅ |
| Leave module (apply/approve/balance) | ✅ |
| Holidays (CRUD + Excel import) | ✅ |
| Dashboards (admin + employee) | ✅ |
| Demo data seeder (`DemoAttendanceSeeder`) | ✅ |
| Salary structures (earnings + deductions) | ✅ |
| Payroll run + LOP + lock | ✅ |
| Payslip PDF + employee self-service | ✅ |
| Employee Date of Birth field | ✅ |
| Upcoming Birthdays feed (dashboard) | ✅ |
| Reports (attendance/leave/payroll + charts) | ✅ |
| Statutory deductions (PF/ESI/PT/TDS auto-calc) | ✅ |
| Bonus & one-off payroll adjustments | ✅ |
| Bank advice export + employee bank details | ✅ |
| Notification bell + center (leave/payroll events) | ✅ |
| Reports Phase 2 (PDF export, saved presets, extra charts) | ✅ |
| System Settings (company, regional, SMTP, branding) | ✅ |
| Announcements (posts, attachments, employee feed) | ✅ |
| Notice Board (policies, events, attachments) | ✅ |
| Employee Directory (search, org chart, profiles) | ✅ |
| Assets (inventory, assign, return, history) | ✅ |
| Employee Documents (upload, categories, employee self-service) | ✅ |
| Roles & Permissions (5 system roles, permission matrix, user assignment) | ✅ |

**Admin login:** Configured via `.env` (`ADMIN_EMAIL`, `ADMIN_PASSWORD`)

**Run locally:**

```bash
# Terminal 1
php artisan serve

# Terminal 2
npm run dev
```

Open: http://127.0.0.1:8000/login

---

## 12. Out of Scope (v1)

- Payroll, PF, ESIC, tax, payslips
- Web check-in / check-out (import only)
- Biometric device API integration
- Manager, Team Lead, Super Admin roles
- 2FA, session management, audit logs
- PDF reports (Excel only in MVP)
- Expenses, assets, performance, recruitment, training
- Multi-tenant / multi-company
- Mobile app
- SMS / push notifications

---

## Appendix A — Permission Model (Full Roadmap)

Each module supports: `view`, `create`, `edit`, `delete`, `export`, `import`

Pages per module: `list`, `create`, `edit`, `view`

*(Implement with Spatie Laravel Permission in a later phase.)*

---

## Appendix B — Key Business Rules

1. **Employee code = machine user ID** for ESSL import matching.
2. **One attendance table** — filter by month/year; no monthly tables.
3. **Day shift weekend off** — Sat/Sun auto-marked Weekly Off for Day-A and Day-B only.
4. **Afternoon shift** — no automatic weekend off.
5. **Single punch** — Present + missing checkout flag.
6. **Leave approval** — Admin only in MVP; approved leave updates attendance status.
7. **Half-day leave** — Supported; 0.5 day deducted from balance.
8. **Today = pending** — A working day with no punch yet counts as *pending* (not Absent) until the day passes; only past days with no record are Absent. Applied consistently in the sheet and dashboards.
9. **Demo data** — `php artisan db:seed --class=DemoAttendanceSeeder` generates recent attendance, holidays, and sample leave for local QA (idempotent; not part of default seeding).
10. **Statutory deductions** — PF/ESI/PT are auto-calculated at payroll time from global settings, gated by per-employee switches on the salary structure; do **not** also add them as manual salary components (avoids double counting). TDS is a manual monthly amount per employee.
11. **Payroll adjustments** — bonuses/one-off deductions are keyed by month+year+employee and take effect on the next (re)generation of that month's run. They cannot be added/removed once the month is locked.
12. **Notifications** — generated on leave apply (→ admins), leave approve/reject (→ employee), and payroll lock (→ employees). Delivered in-app only (bell + center); no email/SMS/push.

---

## Appendix C — Environment Variables

```env
APP_NAME="Personal HRMS"
APP_TIMEZONE=Asia/Kolkata
DB_DATABASE=attendance_db

ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=password
```

---

*This plan aligns with `hrms-roadmap-complete.json` and MVP decisions confirmed during project setup.*
