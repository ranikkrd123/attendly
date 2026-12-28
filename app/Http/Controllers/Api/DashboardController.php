<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessTime;
use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Models\Announcement;
use App\Models\AttendanceDaily;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Services\DayStatusService;
use App\Services\EmployeeProfileService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly EmployeeProfileService $profiles,
        private readonly NotificationService $notifications,
        private readonly DayStatusService $dayStatus,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $request->user()->isAdmin() && $request->user()->hasPermission('dashboard.view')
            ? $this->adminStats($request->user())
            : $this->employeeStats($request);
    }

    private function adminStats(User $user): JsonResponse
    {
        $today = BusinessTime::today();
        $monthStart = $today->copy()->startOfMonth();

        $employees = Employee::with('shift')->where('status', 'active')->get();
        $totalEmployees = $employees->count();

        $isHolidayToday = Holiday::whereDate('date', $today)->exists();
        $todayRecords = AttendanceDaily::whereDate('attendance_date', $today)
            ->get()
            ->keyBy('employee_id');

        $present = 0;
        $absent = 0;
        $onLeave = 0;

        foreach ($employees as $employee) {
            $status = $this->dayStatus->resolve(
                $todayRecords->get($employee->id)?->status,
                $today,
                $employee,
                $isHolidayToday,
            );

            match ($status) {
                'present', 'wfh' => $present++,
                'leave', 'half_day' => $onLeave++,
                'absent' => $absent++,
                default => null,
            };
        }

        $lateToday = $todayRecords->filter(fn ($r) => $r->late_minutes > 0)->count();

        $pendingLeaves = LeaveRequest::where('status', 'pending')->count();

        $recentPending = LeaveRequest::with([
            'employee:id,employee_code,first_name,last_name',
            'leaveType:id,name,code',
        ])
            ->where('status', 'pending')
            ->latest()
            ->take(5)
            ->get();

        $upcomingHolidays = Holiday::whereDate('date', '>=', $today)
            ->orderBy('date')
            ->take(5)
            ->get(['id', 'name', 'date', 'is_optional']);

        $lateThisMonth = AttendanceDaily::whereBetween('attendance_date', [$monthStart->format('Y-m-d'), $today->format('Y-m-d')])
            ->where('late_minutes', '>', 0)
            ->count();

        return response()->json([
            'role' => 'admin',
            'stats' => [
                'total_employees' => $totalEmployees,
                'present_today' => $present,
                'absent_today' => $absent,
                'late_today' => $lateToday,
                'on_leave_today' => $onLeave,
                'pending_leaves' => $pendingLeaves,
                'late_this_month' => $lateThisMonth,
                'payroll_this_month' => $user->hasPermission('payroll.view') ? $this->payrollThisMonth($today) : null,
            ],
            'attendance_trend' => $this->attendanceTrend($employees, $monthStart, $today),
            'leave_summary' => $this->leaveSummary($today->year),
            'department_distribution' => $this->departmentDistribution(),
            'recent_joiners' => $this->recentJoiners(),
            'work_anniversaries' => $this->workAnniversaries(),
            'pending_requests' => $user->hasPermission('leave.view') ? $recentPending : [],
            'upcoming_holidays' => $upcomingHolidays,
            'upcoming_birthdays' => $this->upcomingBirthdays(),
            'recent_announcements' => $this->recentAnnouncements(),
            'upcoming_events' => $this->upcomingEvents(),
            'pinned_policies' => $this->pinnedPolicies(),
            'today' => $today->format('Y-m-d'),
        ]);
    }

    /**
     * Net payroll for the current month: locked/draft run total if it exists,
     * otherwise the projected monthly gross from active salary structures.
     */
    private function payrollThisMonth(Carbon $today): float
    {
        $run = PayrollRun::withoutDemo()->where('month', $today->month)->where('year', $today->year)->first();

        if ($run) {
            return (float) Payslip::where('payroll_run_id', $run->id)->sum('net_pay');
        }

        return (float) SalaryStructure::with('components')
            ->where('is_active', true)
            ->get()
            ->sum(fn (SalaryStructure $s) => $s->grossEarnings());
    }

    /**
     * Daily present/absent/leave counts for the month up to today (for the area chart).
     *
     * @param  \Illuminate\Support\Collection<int, Employee>  $employees
     * @return array<int, array<string, mixed>>
     */
    private function attendanceTrend($employees, Carbon $monthStart, Carbon $today): array
    {
        $records = AttendanceDaily::whereBetween('attendance_date', [$monthStart->format('Y-m-d'), $today->format('Y-m-d')])
            ->get()
            ->groupBy(fn ($r) => $r->attendance_date->format('Y-m-d'));

        $holidays = Holiday::whereBetween('date', [$monthStart->format('Y-m-d'), $today->format('Y-m-d')])
            ->get()
            ->keyBy(fn ($h) => $h->date->format('Y-m-d'));

        $trend = [];

        for ($date = $monthStart->copy(); $date->lte($today); $date->addDay()) {
            $key = $date->format('Y-m-d');
            $dayRecords = ($records->get($key) ?? collect())->keyBy('employee_id');
            $isHoliday = $holidays->has($key);

            $present = 0;
            $absent = 0;
            $leave = 0;

            foreach ($employees as $employee) {
                $status = $this->dayStatus->resolve($dayRecords->get($employee->id)?->status, $date, $employee, $isHoliday);

                match ($status) {
                    'present', 'wfh' => $present++,
                    'leave', 'half_day' => $leave++,
                    'absent' => $absent++,
                    default => null,
                };
            }

            $trend[] = [
                'date' => $key,
                'label' => $date->format('j M'),
                'present' => $present,
                'absent' => $absent,
                'leave' => $leave,
            ];
        }

        return $trend;
    }

    /**
     * Approved leave days grouped by leave type for the year (for the donut).
     *
     * @return array<int, array<string, mixed>>
     */
    private function leaveSummary(int $year): array
    {
        return LeaveRequest::with('leaveType:id,name,code')
            ->where('status', 'approved')
            ->whereYear('from_date', $year)
            ->get()
            ->groupBy('leave_type_id')
            ->map(fn ($group) => [
                'name' => $group->first()->leaveType?->name ?? 'Other',
                'code' => $group->first()->leaveType?->code ?? '—',
                'days' => (float) $group->sum('days'),
            ])
            ->filter(fn ($row) => $row['days'] > 0)
            ->sortByDesc('days')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function departmentDistribution(): array
    {
        return Employee::where('status', 'active')
            ->with('department:id,name')
            ->get()
            ->groupBy(fn ($e) => $e->department?->name ?? 'Unassigned')
            ->map(fn ($group, $name) => ['name' => $name, 'count' => $group->count()])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function recentJoiners(): array
    {
        return Employee::where('status', 'active')
            ->whereNotNull('joining_date')
            ->with([
                'designation:id,name',
                'documents' => fn ($q) => $q->where('category', 'profile_photo'),
            ])
            ->orderByDesc('joining_date')
            ->take(5)
            ->get()
            ->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => trim($e->first_name.' '.($e->last_name ?? '')),
                'designation' => $e->designation?->name,
                'joining_date' => Carbon::parse($e->joining_date)->format('Y-m-d'),
                'day_label' => Carbon::parse($e->joining_date)->format('d M, Y'),
                'has_profile_photo' => $e->hasProfilePhoto(),
            ])
            ->all();
    }

    /**
     * Active employees whose work anniversary falls within the next 30 days.
     *
     * @return array<int, array<string, mixed>>
     */
    private function workAnniversaries(int $windowDays = 30): array
    {
        $today = BusinessTime::today();

        return Employee::where('status', 'active')
            ->whereNotNull('joining_date')
            ->get(['id', 'first_name', 'last_name', 'joining_date'])
            ->map(function (Employee $e) use ($today) {
                $joined = Carbon::parse($e->joining_date);
                $next = $joined->copy()->year($today->year);

                if ($next->lt($today)) {
                    $next->addYear();
                }

                $years = $next->year - $joined->year;

                return [
                    'name' => trim($e->first_name.' '.($e->last_name ?? '')),
                    'date' => $next->format('Y-m-d'),
                    'day_label' => $next->format('d M'),
                    'days_until' => (int) $today->diffInDays($next),
                    'is_today' => $next->isSameDay($today),
                    'years' => $years,
                ];
            })
            ->filter(fn ($a) => $a['years'] >= 1 && $a['days_until'] <= $windowDays)
            ->sortBy('days_until')
            ->take(5)
            ->values()
            ->all();
    }

    private function employeeStats(Request $request): JsonResponse
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();

        if (! $employee) {
            return response()->json(['message' => 'No employee record linked to your account.'], 404);
        }

        $employee->loadMissing(['shift', 'documents', 'department:id,name', 'designation:id,name']);

        $this->profiles->maybeRemindIncompleteProfile($employee, $this->notifications);
        $profile = $this->profiles->calculate($employee);

        $today = BusinessTime::today();
        $monthStart = $today->copy()->startOfMonth();
        $year = (int) $today->year;

        $records = AttendanceDaily::where('employee_id', $employee->id)
            ->whereBetween('attendance_date', [$monthStart->format('Y-m-d'), $today->format('Y-m-d')])
            ->get()
            ->keyBy(fn ($r) => $r->attendance_date->format('Y-m-d'));

        $holidayDates = Holiday::whereBetween('date', [$monthStart->format('Y-m-d'), $today->format('Y-m-d')])
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->flip();

        $present = 0;
        $absent = 0;
        $leave = 0;
        $lateDays = 0;
        $status = null;

        for ($date = $monthStart->copy(); $date->lte($today); $date->addDay()) {
            $key = $date->format('Y-m-d');
            $record = $records->get($key);

            $status = $this->dayStatus->resolve(
                $record?->status,
                $date,
                $employee,
                $holidayDates->has($key),
            );

            match ($status) {
                'present', 'wfh' => $present++,
                'leave', 'half_day' => $leave++,
                'absent' => $absent++,
                default => null,
            };

            if ($record && $record->late_minutes > 0) {
                $lateDays++;
            }
        }

        $balances = LeaveBalance::with('leaveType:id,name,code,is_paid')
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->get()
            ->map(fn ($b) => [
                'code' => $b->leaveType?->code,
                'name' => $b->leaveType?->name,
                'total' => (float) $b->total_days,
                'used' => (float) $b->used_days,
                'remaining' => (float) $b->total_days - (float) $b->used_days,
            ]);

        $pendingLeaves = LeaveRequest::where('employee_id', $employee->id)
            ->where('status', 'pending')
            ->count();

        $upcomingHolidays = Holiday::whereDate('date', '>=', $today)
            ->orderBy('date')
            ->take(5)
            ->get(['id', 'name', 'date', 'is_optional']);

        return response()->json([
            'role' => 'employee',
            'employee' => [
                'name' => trim($employee->first_name.' '.($employee->last_name ?? '')),
                'employee_code' => $employee->employee_code,
                'id' => $employee->id,
                'department' => $employee->department?->name,
                'designation' => $employee->designation?->name,
                'has_profile_photo' => $employee->hasProfilePhoto(),
            ],
            // The loop above ends on today. Recorded attendance only: nothing is worked out for a missing punch.
            'today_attendance' => [
                'status' => $status,
                'check_in' => $record?->check_in?->format('H:i'),
                'check_out' => $record?->check_out?->format('H:i'),
                'work_minutes' => $record?->total_work_minutes,
                'late_minutes' => $record?->late_minutes,
                'missing_checkout' => (bool) $record?->missing_checkout,
                'shift' => $employee->shift?->only(['name', 'start_time', 'end_time']),
            ],
            'latest_payslip' => Payslip::visibleToEmployee($employee)
                ->orderByDesc('year')->orderByDesc('month')
                ->first(['id', 'month', 'year', 'net_pay']),
            'month_summary' => [
                'present' => $present,
                'absent' => $absent,
                'leave' => $leave,
                'late' => $lateDays,
            ],
            'balances' => $balances,
            'pending_leaves' => $pendingLeaves,
            'upcoming_holidays' => $upcomingHolidays,
            'upcoming_birthdays' => $this->upcomingBirthdays(),
            'recent_announcements' => $this->recentAnnouncements(),
            'upcoming_events' => $this->upcomingEvents(),
            'pinned_policies' => $this->pinnedPolicies(),
            'today' => $today->format('Y-m-d'),
            'profile' => $profile,
        ]);
    }

    /**
     * Latest published announcements for dashboard feed.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recentAnnouncements(int $limit = 5): array
    {
        return Announcement::query()
            ->published()
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->take($limit)
            ->get(['id', 'title', 'priority', 'published_at', 'created_at'])
            ->map(fn (Announcement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'priority' => $a->priority,
                'published_at' => $a->published_at?->toIso8601String(),
                'day_label' => $a->published_at
                    ? BusinessTime::local($a->published_at)->format('d M, Y')
                    : BusinessTime::local($a->created_at)->format('d M, Y'),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function upcomingEvents(int $limit = 5): array
    {
        return Notice::query()
            ->ofType('event')
            ->published()
            ->whereDate('event_date', '>=', BusinessTime::todayString())
            ->orderBy('event_date')
            ->take($limit)
            ->get(['id', 'title', 'event_date', 'event_end_date', 'location'])
            ->map(fn (Notice $n) => [
                'id' => $n->id,
                'title' => $n->title,
                'event_date' => $n->event_date?->format('Y-m-d'),
                'day_label' => $n->event_date?->format('d M, Y'),
                'location' => $n->location,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pinnedPolicies(int $limit = 3): array
    {
        return Notice::query()
            ->ofType('policy')
            ->published()
            ->where('is_pinned', true)
            ->orderByDesc('effective_date')
            ->take($limit)
            ->get(['id', 'title', 'category', 'effective_date'])
            ->map(fn (Notice $n) => [
                'id' => $n->id,
                'title' => $n->title,
                'category' => $n->category,
                'day_label' => $n->effective_date?->format('d M, Y'),
            ])
            ->all();
    }

    /**
     * Active employees whose birthday falls within the next 30 days (inclusive of today).
     *
     * @return array<int, array<string, mixed>>
     */
    private function upcomingBirthdays(int $windowDays = 30): array
    {
        $today = BusinessTime::today();

        return Employee::where('status', 'active')
            ->whereNotNull('date_of_birth')
            ->with(['documents' => fn ($q) => $q->where('category', 'profile_photo')])
            ->get(['id', 'employee_code', 'first_name', 'last_name', 'date_of_birth', 'department_id'])
            ->map(function (Employee $e) use ($today) {
                $dob = Carbon::parse($e->date_of_birth);
                $next = $dob->copy()->year($today->year);

                if ($next->lt($today)) {
                    $next->addYear();
                }

                return [
                    'id' => $e->id,
                    'employee_code' => $e->employee_code,
                    'name' => trim($e->first_name.' '.($e->last_name ?? '')),
                    'date' => $next->format('Y-m-d'),
                    'day_label' => $next->format('d M'),
                    'days_until' => (int) $today->diffInDays($next),
                    'is_today' => $next->isSameDay($today),
                    'turning_age' => $next->year - $dob->year,
                    'has_profile_photo' => $e->hasProfilePhoto(),
                ];
            })
            ->filter(fn ($b) => $b['days_until'] <= $windowDays)
            ->sortBy('days_until')
            ->take(8)
            ->values()
            ->all();
    }
}
