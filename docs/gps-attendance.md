# GPS attendance

Employees punch in and out from Attendly on their phone. It works from anywhere: there is no geofence, no background tracking, and signing in or out never punches.

## How it fits the attendance engine
1. A tap is stored once in `attendance_events`, exactly as received, with the server's time. Events cannot be changed or deleted through the app.
2. The Punch In and its Punch Out form one row in `attendance_sessions`. A unique key allows one open session per employee.
3. Each event adds one row to `attendance_punches`, next to the machine's punches. `AttendanceService::rebuildDaily()` works out the day from both. No second calculation exists.

Corrections use the existing "Correct attendance" function. A reason is now required, and the audit log keeps the old and new values. There is no separate corrections table.

## Rules in force
| Situation | Result |
|---|---|
| Several sessions, or phone and machine on one day | First punch in, last punch out. This is the existing rule |
| Phone and machine used within 60 seconds | Counted as one punch, the existing limit for repeats |
| Last punch is a phone Punch In | The day has no check-out yet |
| No location | Kept, but counts only after HR accepts it |
| Accuracy worse than 200 m, or phone clock off by more than 5 minutes | Counts, and HR is asked to look |
| Forgotten Punch Out | Next day's Punch In still works. No time is made up; HR sees the gap |
| Punch Out after midnight | Closes the session but does not touch either day's hours. HR decides |
| Day already corrected by HR | Later punches are kept but do not change it |
| Month with locked payroll | Nothing in it can change |
| Own attendance | Somebody else must review it |

## Who sees locations
Only roles with `attendance.locations` (Super Admin and HR). `attendance.review` allows decisions. Managers, team leads and payroll see times, never places. Opening the map sends that one position to OpenStreetMap.

A phone's location can be faked. It is supporting information, not proof.

## Requirements
Phones give a location only over HTTPS. Punching needs an internet connection; nothing is stored to be sent later.
