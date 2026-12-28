<?php

namespace App\Services;

use App\Models\AttendanceDaily;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use Carbon\Carbon;

class ReportService
{
    public function __construct(private readonly DayStatusService $dayStatus) {}

    /**
     * Per-employee monthly attendance summary + daily trend + status distribution.
     *
     * @param  list<int>|null  $employeeIds  Limit to these employees; null means everyone
     * @return array<string, mixed>
     */
    public function attendanceReport(int $month, int $year, ?int $departmentId = null, ?array $employeeIds = null): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = $start->daysInMonth;

        $employees = Employee::with(['department:id,name', 'shift'])
            ->employedDuring($start, $end)
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('id', $employeeIds))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->orderBy('employee_code')
            ->get();

        $records = AttendanceDaily::whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('attendance_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()
            ->groupBy(fn ($r) => $r->employee_id.'_'.$r->attendance_date->format('Y-m-d'));

        $holidays = Holiday::whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()
            ->keyBy(fn ($h) => $h->date->format('Y-m-d'));

        $distribution = ['present' => 0, 'absent' => 0, 'leave' => 0, 'half_day' => 0, 'weekly_off' => 0, 'holiday' => 0];
        $dailyTrend = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dailyTrend[$d] = ['day' => $d, 'present' => 0, 'absent' => 0, 'leave' => 0];
        }

        $perEmployee = [];

        foreach ($employees as $employee) {
            $row = [
                'employee_code' => $employee->employee_code,
                'name' => trim($employee->first_name.' '.($employee->last_name ?? '')),
                'department' => $employee->department?->name,
                'present' => 0.0,
                'absent' => 0.0,
                'leave' => 0.0,
                'half_day' => 0,
                'weekly_off' => 0,
                'holiday' => 0,
                'late' => 0,
            ];

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $date = Carbon::create($year, $month, $d);
                $key = $employee->id.'_'.$date->format('Y-m-d');
                $daily = $records->get($key)?->first();

                $status = $this->dayStatus->resolve($daily?->status, $date, $employee, $holidays->has($date->format('Y-m-d')));

                if ($daily && $daily->late_minutes > 0) {
                    $row['late']++;
                }

                switch ($status) {
                    case 'present':
                    case 'wfh':
                        $row['present'] += 1;
                        $distribution['present']++;
                        $dailyTrend[$d]['present']++;
                        break;
                    case 'half_day':
                        $row['present'] += 0.5;
                        $row['half_day']++;
                        $distribution['half_day']++;
                        $dailyTrend[$d]['present']++;
                        break;
                    case 'leave':
                        $row['leave'] += 1;
                        $distribution['leave']++;
                        $dailyTrend[$d]['leave']++;
                        break;
                    case 'absent':
                        $row['absent'] += 1;
                        $distribution['absent']++;
                        $dailyTrend[$d]['absent']++;
                        break;
                    case 'weekly_off':
                        $row['weekly_off']++;
                        $distribution['weekly_off']++;
                        break;
                    case 'holiday':
                        $row['holiday']++;
                        $distribution['holiday']++;
                        break;
                    default:
                        break;
                }
            }

            $perEmployee[] = $row;
        }

        $totalPresent = array_sum(array_column($perEmployee, 'present'));
        $totalAbsent = array_sum(array_column($perEmployee, 'absent'));
        $totalLeave = array_sum(array_column($perEmployee, 'leave'));
        $totalLate = array_sum(array_column($perEmployee, 'late'));

        $byDepartment = [];
        foreach ($perEmployee as $row) {
            $dept = $row['department'] ?? 'Unassigned';
            if (! isset($byDepartment[$dept])) {
                $byDepartment[$dept] = [
                    'department' => $dept,
                    'employees' => 0,
                    'present' => 0.0,
                    'absent' => 0.0,
                    'leave' => 0.0,
                    'late' => 0,
                ];
            }
            $byDepartment[$dept]['employees']++;
            $byDepartment[$dept]['present'] += $row['present'];
            $byDepartment[$dept]['absent'] += $row['absent'];
            $byDepartment[$dept]['leave'] += $row['leave'];
            $byDepartment[$dept]['late'] += $row['late'];
        }

        foreach ($byDepartment as &$deptRow) {
            $base = $deptRow['present'] + $deptRow['absent'] + $deptRow['leave'];
            $deptRow['attendance_pct'] = $base > 0 ? round(($deptRow['present'] / $base) * 100, 1) : 0.0;
        }
        unset($deptRow);

        $lateLeaders = collect($perEmployee)
            ->filter(fn ($r) => $r['late'] > 0)
            ->sortByDesc('late')
            ->take(10)
            ->values()
            ->all();

        return [
            'month' => $month,
            'year' => $year,
            'department_id' => $departmentId,
            'days_in_month' => $daysInMonth,
            'demo_days_excluded' => AttendanceDaily::countDemoDays($employees->pluck('id'), $start, $end),
            'summary' => [
                'employees' => $employees->count(),
                'total_present' => $totalPresent,
                'total_absent' => $totalAbsent,
                'total_leave' => $totalLeave,
                'total_late' => $totalLate,
                'avg_attendance_pct' => $this->attendancePercentage($totalPresent, $totalAbsent, $totalLeave),
            ],
            'per_employee' => $perEmployee,
            'daily_trend' => array_values($dailyTrend),
            'status_distribution' => $distribution,
            'by_department' => array_values($byDepartment),
            'late_leaders' => $lateLeaders,
        ];
    }

    /**
     * Leave aggregates for a year: by type, by status, by employee, monthly trend.
     *
     * @param  list<int>|null  $employeeIds  Limit to these employees; null means everyone
     * @return array<string, mixed>
     */
    public function leaveReport(int $year, ?int $departmentId = null, ?array $employeeIds = null): array
    {
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = $start->copy()->endOfYear();

        $requests = LeaveRequest::with(['leaveType:id,name,code', 'employee:id,employee_code,first_name,last_name,department_id'])
            ->whereBetween('from_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', $employeeIds))
            ->when($departmentId, fn ($q) => $q->whereHas('employee', fn ($w) => $w->where('department_id', $departmentId)))
            ->get();

        $byStatus = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
        $byType = [];
        $byEmployee = [];
        $monthlyTrend = array_fill(1, 12, 0.0);

        foreach ($requests as $r) {
            $byStatus[$r->status] = ($byStatus[$r->status] ?? 0) + 1;

            if ($r->status !== 'approved') {
                continue;
            }

            $typeName = $r->leaveType?->name ?? 'Unknown';
            $byType[$typeName] = ($byType[$typeName] ?? 0) + (float) $r->days;

            $empKey = $r->employee?->employee_code ?? '—';
            if (! isset($byEmployee[$empKey])) {
                $byEmployee[$empKey] = [
                    'employee_code' => $empKey,
                    'name' => trim(($r->employee?->first_name ?? '').' '.($r->employee?->last_name ?? '')),
                    'days' => 0.0,
                    'requests' => 0,
                ];
            }
            $byEmployee[$empKey]['days'] += (float) $r->days;
            $byEmployee[$empKey]['requests']++;

            $monthlyTrend[Carbon::parse($r->from_date)->month] += (float) $r->days;
        }

        $byTypeArr = [];
        foreach ($byType as $name => $days) {
            $byTypeArr[] = ['type' => $name, 'days' => $days];
        }

        $trend = [];
        foreach ($monthlyTrend as $m => $days) {
            $trend[] = ['month' => Carbon::create($year, $m, 1)->format('M'), 'days' => $days];
        }

        $byStatusArr = [];
        foreach ($byStatus as $status => $count) {
            $byStatusArr[] = ['status' => ucfirst($status), 'count' => $count, 'key' => $status];
        }

        return [
            'year' => $year,
            'department_id' => $departmentId,
            'summary' => [
                'total_requests' => $requests->count(),
                'approved' => $byStatus['approved'] ?? 0,
                'pending' => $byStatus['pending'] ?? 0,
                'rejected' => $byStatus['rejected'] ?? 0,
                'total_days' => array_sum(array_column($byTypeArr, 'days')),
            ],
            'by_status' => $byStatus,
            'by_status_chart' => $byStatusArr,
            'by_type' => $byTypeArr,
            'by_employee' => array_values($byEmployee),
            'monthly_trend' => $trend,
        ];
    }

    /**
     * Payroll aggregates for a month's run: totals, by department, per employee.
     *
     * @return array<string, mixed>
     */
    public function payrollReport(int $month, int $year): array
    {
        $run = PayrollRun::where('month', $month)->where('year', $year)->first();

        if (! $run || $run->isDemo()) {
            return [
                'month' => $month,
                'year' => $year,
                'has_run' => false,
                'is_demo' => (bool) $run,
                'summary' => null,
                'by_department' => [],
                'per_employee' => [],
            ];
        }

        $payslips = $run->payslips()
            ->with(['employee:id,employee_code,first_name,last_name,department_id', 'employee.department:id,name'])
            ->get();

        $byDept = [];
        $perEmployee = [];
        $totals = [
            'lop' => 0.0,
            'not_employed' => 0.0,
            'fixed' => 0.0,
            'statutory' => 0.0,
            'other' => 0.0,
        ];

        foreach ($payslips as $p) {
            // fixed_deductions is already the total of structure, statutory and one-off
            // deductions. statutory_total and other_deductions are parts of it.
            $deductions = (float) $p->fixed_deductions;
            $notEmployed = (float) $p->not_employed_amount;
            $dept = $p->employee?->department?->name ?? 'Unassigned';
            if (! isset($byDept[$dept])) {
                $byDept[$dept] = ['department' => $dept, 'headcount' => 0, 'gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0];
            }
            $byDept[$dept]['headcount']++;
            $byDept[$dept]['gross'] += (float) $p->gross_earnings;
            $byDept[$dept]['deductions'] += $deductions + (float) $p->lop_amount + $notEmployed;
            $byDept[$dept]['net'] += (float) $p->net_pay;

            $totals['lop'] += (float) $p->lop_amount;
            $totals['not_employed'] += $notEmployed;
            $totals['fixed'] += $deductions - (float) $p->statutory_total - (float) $p->other_deductions;
            $totals['statutory'] += (float) $p->statutory_total;
            $totals['other'] += (float) $p->other_deductions;

            $perEmployee[] = [
                'employee_code' => $p->employee?->employee_code,
                'name' => trim(($p->employee?->first_name ?? '').' '.($p->employee?->last_name ?? '')),
                'department' => $dept,
                'gross' => (float) $p->gross_earnings,
                'lop' => (float) $p->lop_amount,
                'not_employed' => $notEmployed,
                'deductions' => $deductions,
                'net' => (float) $p->net_pay,
            ];
        }

        $deductionBreakdown = array_values(array_filter([
            ['label' => 'LOP', 'amount' => $totals['lop']],
            ['label' => 'Not Employed', 'amount' => $totals['not_employed']],
            ['label' => 'Fixed Deductions', 'amount' => $totals['fixed']],
            ['label' => 'Statutory', 'amount' => $totals['statutory']],
            ['label' => 'Other Deductions', 'amount' => $totals['other']],
        ], fn ($row) => round($row['amount'], 2) > 0));

        return [
            'month' => $month,
            'year' => $year,
            'has_run' => true,
            'status' => $run->status,
            'classification' => $run->classification?->label,
            'summary' => [
                'headcount' => $payslips->count(),
                'total_gross' => (float) $payslips->sum('gross_earnings'),
                'total_deductions' => round((float) $payslips->sum('fixed_deductions') + (float) $payslips->sum('lop_amount') + (float) $payslips->sum('not_employed_amount'), 2),
                'total_lop' => (float) $payslips->sum('lop_amount'),
                'total_net' => (float) $payslips->sum('net_pay'),
            ],
            'by_department' => array_values($byDept),
            'per_employee' => $perEmployee,
            'deduction_breakdown' => $deductionBreakdown,
        ];
    }

    private function attendancePercentage(float $present, float $absent, float $leave): float
    {
        $base = $present + $absent + $leave;

        return $base > 0 ? round(($present / $base) * 100, 1) : 0.0;
    }
}
