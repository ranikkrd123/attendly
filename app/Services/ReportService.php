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
    /**
     * Per-employee monthly attendance summary + daily trend + status distribution.
     *
     * @return array<string, mixed>
     */
    public function attendanceReport(int $month, int $year, ?int $departmentId = null): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = $start->daysInMonth;
        $today = Carbon::today();

        $employees = Employee::with(['department:id,name', 'shift'])
            ->where('status', 'active')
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

                $status = $this->effectiveStatus($daily?->status, $date, $employee, $holidays->has($date->format('Y-m-d')), $today);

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
     * @return array<string, mixed>
     */
    public function leaveReport(int $year, ?int $departmentId = null): array
    {
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = $start->copy()->endOfYear();

        $requests = LeaveRequest::with(['leaveType:id,name,code', 'employee:id,employee_code,first_name,last_name,department_id'])
            ->whereBetween('from_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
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

        if (! $run) {
            return [
                'month' => $month,
                'year' => $year,
                'has_run' => false,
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
            'fixed' => 0.0,
            'statutory' => 0.0,
            'other' => 0.0,
        ];

        foreach ($payslips as $p) {
            $dept = $p->employee?->department?->name ?? 'Unassigned';
            if (! isset($byDept[$dept])) {
                $byDept[$dept] = ['department' => $dept, 'headcount' => 0, 'gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0];
            }
            $byDept[$dept]['headcount']++;
            $byDept[$dept]['gross'] += (float) $p->gross_earnings;
            $byDept[$dept]['deductions'] += (float) $p->fixed_deductions + (float) $p->lop_amount + (float) $p->statutory_total + (float) $p->other_deductions;
            $byDept[$dept]['net'] += (float) $p->net_pay;

            $totals['lop'] += (float) $p->lop_amount;
            $totals['fixed'] += (float) $p->fixed_deductions;
            $totals['statutory'] += (float) $p->statutory_total;
            $totals['other'] += (float) $p->other_deductions;

            $perEmployee[] = [
                'employee_code' => $p->employee?->employee_code,
                'name' => trim(($p->employee?->first_name ?? '').' '.($p->employee?->last_name ?? '')),
                'department' => $dept,
                'gross' => (float) $p->gross_earnings,
                'lop' => (float) $p->lop_amount,
                'deductions' => (float) $p->fixed_deductions + (float) $p->statutory_total + (float) $p->other_deductions,
                'net' => (float) $p->net_pay,
            ];
        }

        $deductionBreakdown = array_values(array_filter([
            ['label' => 'LOP', 'amount' => $totals['lop']],
            ['label' => 'Fixed Deductions', 'amount' => $totals['fixed']],
            ['label' => 'Statutory', 'amount' => $totals['statutory']],
            ['label' => 'Other Deductions', 'amount' => $totals['other']],
        ], fn ($row) => $row['amount'] > 0));

        return [
            'month' => $month,
            'year' => $year,
            'has_run' => true,
            'status' => $run->status,
            'summary' => [
                'headcount' => $payslips->count(),
                'total_gross' => (float) $payslips->sum('gross_earnings'),
                'total_deductions' => (float) $payslips->sum('fixed_deductions') + (float) $payslips->sum('lop_amount') + (float) $payslips->sum('statutory_total') + (float) $payslips->sum('other_deductions'),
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

    private function effectiveStatus(?string $recordStatus, Carbon $date, Employee $employee, bool $isHoliday, Carbon $today): ?string
    {
        if ($recordStatus) {
            return $recordStatus;
        }

        if ($isHoliday) {
            return 'holiday';
        }

        if ($date->isWeekend() && $employee->shift?->weekend_off) {
            return 'weekly_off';
        }

        if ($date->lt($today)) {
            return 'absent';
        }

        return null;
    }
}
