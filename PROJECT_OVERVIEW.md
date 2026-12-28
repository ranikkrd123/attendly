# Personal HRMS (Attendly): how the project works, and how it compares with plan.md

Based on reading the code and checking the local database on 28 December 2026.

- [1. Summary](#1-summary)
- [2. How a request flows](#2-how-a-request-flows)
- [3. Folder structure](#3-folder-structure)
- [4. What happens behind each module](#4-what-happens-behind-each-module)
- [5. Database](#5-database)
- [6. Comparison with plan.md](#6-comparison-with-planmd)
- [7. Problems found](#7-problems-found)
- [8. Suggested order of work](#8-suggested-order-of-work)

---

## 1. Summary

This is an HR system for one company. HR uploads the punch file from an ESSL biometric machine. The system turns the punches into daily attendance, combines that with leave and holidays, and uses the result to calculate monthly salary and payslips.

```
ESSL .dat file ──► punches ──► daily attendance ──┐
Leave approval ───────────────► daily attendance ─┼──► monthly sheet, reports, dashboard
Holidays and weekly offs ─────────────────────────┤
                                                  └──► payroll ──► payslip PDF, bank advice
Salary structure, bonuses, PF/ESI/PT/TDS ────────────► payroll
```

**Against the plan:** every MVP sprint in `plan.md` has been built, and the project has gone well past the MVP. The main gaps are:

- Role permissions can be edited but are not enforced.
- Some settings are saved but never used.
- Forgot password does not work.
- Private files can be downloaded when the site runs from the project root (see [section 7](#7-problems-found)).

---

## 2. How a request flows

| Layer | Technology |
|---|---|
| Frontend | React 19, React Router, React Bootstrap, Recharts, built with Vite 7 |
| API | Laravel 12, PHP 8.2 or later |
| Login | Laravel Sanctum |
| Database | MySQL (`attendly_db`) |
| Files | Excel through `maatwebsite/excel`, PDF through `laravel-dompdf` |

1. `routes/web.php` returns the same page (`app.blade.php`) for every URL. React then takes over.
2. `resources/js/app.jsx` starts React, and `AppRoutes.jsx` chooses the page.
3. `ProtectedRoute.jsx` sends signed-out users to `/login` and keeps employees out of admin pages.
4. Pages call `/api/...` through `resources/js/api/client.js`, which adds the login token. A 401 reply sends the user back to login.
5. `routes/api.php` has three levels: public, any signed-in user, and admin only (the `EnsureAdmin` middleware).
6. Controllers validate the request. The larger calculations are in `app/Services`.

**Login:** `AuthController::login` checks the email and password, then returns the user and a token. The browser keeps the token in `localStorage`. From local addresses such as `127.0.0.1:8000`, Laravel also creates a session cookie, which is the cause of the logout bug in section 7.

---

## 3. Folder structure

```
app/
  Http/Controllers/Api/   API controllers, roughly one per module
  Http/Middleware/        EnsureAdmin: the only access check besides login
  Services/               Business logic (see below)
  Models/                 30 database models
  Exports/  Imports/      Excel exports, holiday import
  Mail/                   "Profile completed" email to HR
config/
  permissions.php         List of modules and actions for roles
  employee_profile.php    Documents and fields needed for a 100% profile
database/migrations/      Table definitions
database/seeders/         Shifts, leave types, admin, roles, demo data
resources/js/
  app.jsx, AppRoutes.jsx  Start-up and page routes
  navConfig.jsx           Admin and employee sidebar menus
  context/                Login state, notifications
  pages/                  One file per screen
  components/             Shared parts: attendance, payroll, reports, ui
resources/views/          Page shell and PDF templates
routes/api.php            All API routes
public/build/             Compiled frontend
```

**Services**

| Service | What it does |
|---|---|
| `DatParserService` | Reads each line of the ESSL `.dat` file and gets the device serial from the filename |
| `AttendanceService` | Removes duplicate punches, builds the daily record, calculates late minutes |
| `LeaveService` | Creates yearly balances, counts days, updates balance and attendance on approval |
| `PayrollService` | Counts payable days, calculates deductions, creates and locks payroll |
| `ReportService` | Attendance, leave and payroll report data |
| `EmployeeProfileService` | Profile completion percentage, reminders, leave blocking |
| `NotificationService` | Creates in-app notifications |

`test/antivrs/` is a 35 MB static website about antivirus products. It is not part of this application.

---

## 4. What happens behind each module

### Attendance import

1. **Preview:** the file is read and stored. HR sees matched employees, unknown machine IDs, existing punches and invalid lines. No attendance is saved yet.
2. **Confirm:** punches are saved, all or nothing.
   - The machine user ID must equal `employee_code`. Unknown IDs are skipped.
   - Punches less than 60 seconds after the last kept punch are ignored.
   - Punches already in the database are skipped, so re-importing a file is safe.
3. **Daily record:** first punch is check-in and last punch is check-out. A single punch counts as present with "missing checkout".
4. **Late minutes** count from shift start plus the grace period.
5. Days HR has corrected by hand are never overwritten by an import.

### How a day gets its status

The sheet, dashboard, reports and payroll use the same order:

1. A stored daily record, if there is one
2. Holiday
3. Weekly off (Saturday or Sunday, if the shift has weekends off)
4. Absent, if the day has passed
5. Today is pending, and future days are blank

So an absence is usually **not stored**. It is worked out from a missing record, which means any past working day without an import shows everyone as absent.

| Shift | Time | Grace | Weekend off |
|---|---|---|---|
| Day Shift A | 10:30 – 18:30 | 15 min | Yes |
| Day Shift B | 11:00 – 19:00 | 15 min | Yes |
| Afternoon Shift | 14:00 – 22:00 | 15 min | No |

### Leave

1. The employee applies. This is blocked until their profile is 100% complete: email, phone, WhatsApp number and six uploads (Aadhaar front and back, PAN front and back, qualification, photo). `PROFILE_BLOCK_LEAVE=false` turns the rule off.
2. Admins are notified.
3. On approval, the balance is reduced and each day is marked as leave or half day in attendance.
4. The employee is notified of the decision.

Types: Casual (12 days), Sick (12), Earned (15) and Unpaid (0).

### Payroll

Generating a month creates a payslip for each active employee who has a salary structure. Others are listed as skipped.

```
Regular gross   = sum of salary structure earnings
Per-day rate    = regular gross ÷ calendar days in the month
Loss of pay     = per-day rate × (absent days + unpaid leave days)

PF  = 12% of Basic, with Basic capped at ₹15,000
ESI = 0.75% of regular gross, only if gross is ₹21,000 or less
PT  = ₹200, only if gross is ₹15,000 or more
TDS = fixed monthly amount set per employee

Net pay = regular gross + bonuses − loss of pay − all deductions
```

The PF, ESI and PT figures are the defaults. They can be changed under Statutory Settings, and each can be switched off per employee.

- **Draft:** can be regenerated or deleted. Regenerating replaces all payslips for that month.
- **Locked:** read-only. Employees are notified and can then see and download their payslip.
- **Bank advice:** an Excel list of account details and net pay.

### Other modules

| Module | What happens |
|---|---|
| Employees | HR adds the employee and can create a login and salary structure at the same time. Deleting an employee also deletes their login, attendance, leave and payslips |
| Dashboard | Admins see company totals and charts. Employees see their month, balances and profile progress |
| Reports | Attendance, leave and payroll, with charts, Excel, PDF and saved filters |
| Notifications | The browser checks for new ones every 8 seconds. In-app only |
| Announcements, Notice Board | Draft, published or archived posts with attachments. Policies can be pinned |
| Directory | Employee search and an organisation chart based on each person's manager |
| Assets | Stock, assignment, return and history |
| Documents | HR uploads files per employee and chooses whether the employee can see them |
| Roles | Five built-in roles and an editor for 64 permissions |
| Settings | Company details, regional, email and branding |

---

## 5. Database

| Area | Tables |
|---|---|
| Accounts | `users`, `roles`, `permissions`, `permission_role`, `personal_access_tokens`, `sessions` |
| Organisation | `employees`, `departments`, `designations`, `shifts`, `holidays` |
| Attendance | `attendance_imports`, `attendance_punches`, `attendance_daily` |
| Leave | `leave_types`, `leave_balances`, `leave_requests` |
| Payroll | `salary_structures`, `salary_components`, `payroll_settings`, `payroll_adjustments`, `payroll_runs`, `payslips` |
| Communication | `announcements`, `notices`, their attachment tables, `notifications` |
| Other | `assets`, `asset_assignments`, `employee_documents`, `saved_reports`, `company_settings` |

`employees` is the centre of the design. A login (`users`) is linked through `employees.user_id`. An admin with no linked employee record cannot use My Attendance, My Leave or My Payslips.

**Current local data:** 7 employees, 9 users and 612 daily records from July 2025 to 5 August 2026. June 2026 payroll is locked and July 2026 is a draft. Nothing has been imported since early August, so later working days show as absent.

---

## 6. Comparison with plan.md

### The 26 phases

| # | Phase | Status | What is missing |
|---|---|---|---|
| 1 | Login and users | Partial | Password reset is broken, permissions not enforced, no 2FA or session management |
| 2 | Dashboard | Done | No separate manager dashboard |
| 3 | Employees | Partial | Education, experience, family, emergency contact, exit process |
| 4 | Departments | Done | |
| 5 | Designations | Done | |
| 6 | Attendance | Done for MVP | Web check-in, early exit, breaks, overtime |
| 7 | Monthly cycle | Partial | Attendance months cannot be locked or closed. Payroll does read attendance |
| 8 | Shifts | Partial | Shifts can be listed but not added or edited in the app. No roster |
| 9 | Leave | Mostly done | Calendar, balance check, overlap check |
| 10 | Holidays | Mostly done | Optional holidays are treated the same as normal ones |
| 11 | Payroll | Mostly done | Tax slabs, arrears, employer PF and ESI |
| 12 | Expenses | Not built | "Reimbursement" is a Coming Soon page |
| 13 | Assets | Done | |
| 14 | Performance | Not built | Coming Soon page |
| 15 | Recruitment | Not built | |
| 16 | Training | Not built | |
| 17 | Documents | Partial | Uploads work. No letters or templates |
| 18 | Announcements | Done | |
| 19 | Notice Board | Done | |
| 20 | Directory | Done | |
| 21 | Reports | Partial | No attrition or joining reports |
| 22 | Notifications | Partial | In-app only, apart from one optional email to HR |
| 23 | Settings | Partial | Several settings have no effect |
| 24 | Audit logs | Not built | |
| 25 | Backup and security | Not built | |
| 26 | External API | Not built | The API serves this frontend only |

### Where plan.md is wrong or out of date

| plan.md says | The code does |
|---|---|
| Forgot password is done | It fails for real accounts |
| Roles and permissions are done | Only the editor is done. Access depends on admin or employee alone |
| Working days, timezone and SMTP settings are done | The values are saved but never used |
| Database is `attendance_db` | `attendly_db` locally |
| Notifications check every 60 seconds | Every 8 seconds |
| Notifications never send email | An email goes to HR when a profile reaches 100%, if `HR_NOTIFICATION_EMAIL` is set |
| Bank advice is only for locked payroll | The button is hidden for drafts, but the API allows it |
| Payroll, assets, PDF reports and roles are out of scope (section 12) | All built |
| Five-role access and PDF reports are in the backlog | The role editor and PDF reports exist |
| `/api/attendance/import/preview`, `/api/dashboard/admin` | `/api/attendance/imports/preview`, and a single `/api/dashboard` |

### Built but not in the plan

- The rule that blocks leave until the profile is complete
- Profile completion tracking and daily reminders
- Coming Soon page for Projects

---

## 7. Problems found

"Confirmed" means it was tested or seen in the logs. "From code" means it was found by reading the code and has not been reproduced.

### Critical

**1. Private files can be downloaded without logging in.** *(Confirmed locally)*
At `http://localhost/attendly/`, Apache serves the whole project folder. `.env`, `storage/logs/laravel.log` and an employee document all returned successfully with no login. The root `.htaccess` serves any file that exists.
- Logs show the live site also runs from the project root, so it may have the same problem. The live site was **not** tested.
- `php artisan serve` on port 8000 is not affected.
- Fix: point the web server at `public/`, or block these paths in `.htaccess`. If the live site is affected, also change the database password, admin password and other secrets. Plan any `APP_KEY` change, because the saved SMTP password is encrypted with it.

### High

**2. Permissions are not enforced.** *(From code)*
`User::hasPermission()` is never called.
- The HR role has 58 of the 64 permissions but can use every admin feature, including changing roles, so an HR user can make themselves Super Admin.
- Managers and team leads get the same access as an ordinary employee.

**3. Forgot password fails.** *(Confirmed)*
Building the email gives `Route [password.reset] not defined`. Unknown emails get a normal reply while real ones cause an error, which also reveals which emails have accounts.

**4. Logout can leave the session active.** *(Confirmed in logs)*
`AuthController::logout` calls `delete()` on a session login, which has no such method. The page looks signed out, but the server session remains.

**5. Payroll ignores the joining date.** *(From code)*
Someone who joins on the 15th is counted absent on working days from the 1st to the 14th in the sheet, reports and payslip. Weekly offs and holidays before the joining date count as paid, so a mid-month joiner is slightly overpaid.

**6. Payroll can be locked before the month ends.** *(From code)*
Future days count as paid, so later absences would never be deducted.

### Medium *(all from code)*

| # | Problem | Effect |
|---|---|---|
| 7 | Leave does not check the balance or overlapping requests | Balances can go negative, and the same day can be deducted twice |
| 8 | Leave counts weekends and holidays | Friday to Monday uses 4 days. For unpaid leave, the weekend is also deducted from salary |
| 9 | Rejecting an approved leave restores the balance but not attendance | The days still show as leave. The API allows this |
| 10 | The app runs in UTC. `APP_TIMEZONE` and the timezone setting are ignored | From midnight to 5:30 AM IST, "today" is still yesterday |
| 11 | The working days setting has no effect | Weekly offs always come from the shift |
| 12 | The SMTP settings have no effect | Email uses `.env` only |
| 13 | A new login with no password given gets `password` | Easy to guess |
| 14 | Login has no attempt limit, and tokens never expire | Passwords can be guessed repeatedly, and a stolen token keeps working |
| 15 | Correcting a check-in does not recalculate late minutes | The employee still shows as late |
| 16 | Payroll ignores the salary structure's effective date | A future raise applies as soon as it is saved |

### Maintenance

- There are only Laravel's two example tests. Payroll and attendance calculations are untested.
- The project is not in Git, so there is no history or way to undo changes. The frontend routes file had already been lost and was rebuilt from the compiled build.
- `scripts/package-hostinger.sh` needs a `deploy/` folder that is not in this copy, so it cannot finish.
- The day-status rule is copied into four places: sheet, dashboard, reports and payroll. A change to one can make them disagree.

---

## 8. Suggested order of work

1. Block private files, then check the live site.
2. Put the project in Git, keeping `.env` out of it.
3. Fix logout, forgot password and the default password. Add a login attempt limit.
4. Enforce permissions on the API, starting with roles, settings and payroll.
5. Fix the payroll and leave rules: joining date, early locking, balance, overlaps and weekends. Add tests alongside.
6. Set the timezone to IST, and make the saved settings work or remove them.
7. Update `plan.md`, then choose the next module, such as reimbursement, performance or audit logs.

**Decisions needed before step 5**

- Should leave count weekends and holidays?
- Can employees take more leave than their balance?
- What should managers be able to see and approve?
