<?php

namespace App\Services;

use App\Models\AttendanceDaily;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PayrollService
{
    /**
     * Build the attendance breakdown for an employee for a given month.
     * Loss-of-pay days = Absent + Unpaid leave. Paid leave, holidays and
     * weekly-offs are payable and never reduce salary.
     *
     * @return array<string, mixed>
     */
    public function attendanceBreakdown(Employee $employee, int $month, int $year): array
    {
        $employee->loadMissing('shift');

        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = $start->daysInMonth;
        $today = Carbon::today();

        $records = AttendanceDaily::where('employee_id', $employee->id)
            ->whereBetween('attendance_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()
            ->keyBy(fn ($r) => $r->attendance_date->format('Y-m-d'));

        $holidays = Holiday::whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()
            ->keyBy(fn ($h) => $h->date->format('Y-m-d'));

        $leaveMap = $this->approvedLeaveMap($employee->id, $start, $end);

        $counts = [
            'present' => 0.0,
            'paid_leave' => 0.0,
            'unpaid_leave' => 0.0,
            'weekly_off' => 0,
            'holiday' => 0,
            'absent' => 0.0,
        ];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->format('Y-m-d');
            $status = $this->effectiveStatus($records->get($key)?->status, $date, $employee, $holidays->has($key), $today);

            switch ($status) {
                case 'present':
                case 'wfh':
                    $counts['present'] += 1;
                    break;

                case 'half_day':
                    $counts['present'] += 0.5;
                    // The other half is leave; unpaid only if an unpaid leave covers the day.
                    if (isset($leaveMap[$key]) && ! $leaveMap[$key]['paid']) {
                        $counts['unpaid_leave'] += 0.5;
                    } else {
                        $counts['paid_leave'] += 0.5;
                    }
                    break;

                case 'leave':
                    if (isset($leaveMap[$key]) && ! $leaveMap[$key]['paid']) {
                        $counts['unpaid_leave'] += 1;
                    } else {
                        $counts['paid_leave'] += 1;
                    }
                    break;

                case 'holiday':
                    $counts['holiday'] += 1;
                    break;

                case 'weekly_off':
                    $counts['weekly_off'] += 1;
                    break;

                case 'absent':
                    $counts['absent'] += 1;
                    break;

                default:
                    // pending (today) / future — treated as payable, no LOP.
                    break;
            }
        }

        $lopDays = $counts['absent'] + $counts['unpaid_leave'];

        return [
            'days_in_month' => $daysInMonth,
            'present_days' => $counts['present'],
            'paid_leave_days' => $counts['paid_leave'],
            'unpaid_leave_days' => $counts['unpaid_leave'],
            'weekly_off_days' => $counts['weekly_off'],
            'holiday_days' => $counts['holiday'],
            'absent_days' => $counts['absent'],
            'lop_days' => $lopDays,
            'payable_days' => $daysInMonth - $lopDays,
        ];
    }

    /**
     * Compute a full payslip payload for an employee, or null if no active structure.
     *
     * @return array<string, mixed>|null
     */
    public function buildPayslipData(Employee $employee, int $month, int $year): ?array
    {
        $structure = $employee->salaryStructures()
            ->where('is_active', true)
            ->with('components')
            ->orderByDesc('effective_from')
            ->first();

        if (! $structure) {
            return null;
        }

        $earnings = $structure->components
            ->where('category', 'earning')
            ->sortBy('sort_order')
            ->map(fn ($c) => ['name' => $c->name, 'amount' => (float) $c->amount, 'type' => 'regular'])
            ->values()
            ->all();

        $deductions = $structure->components
            ->where('category', 'deduction')
            ->sortBy('sort_order')
            ->map(fn ($c) => ['name' => $c->name, 'amount' => (float) $c->amount, 'type' => 'regular'])
            ->values()
            ->all();

        // Regular gross drives the per-day rate used for loss-of-pay.
        $regularGross = round(array_sum(array_column($earnings, 'amount')), 2);

        // Bonus / one-off adjustments for this month.
        [$bonusLines, $otherDeductionLines] = $this->adjustmentLines($employee->id, $month, $year);
        $earnings = array_merge($earnings, $bonusLines);
        $deductions = array_merge($deductions, $otherDeductionLines);

        $bonusTotal = round(array_sum(array_column($bonusLines, 'amount')), 2);
        $otherDeductions = round(array_sum(array_column($otherDeductionLines, 'amount')), 2);

        // Statutory deductions (auto-calculated) appended to deduction lines.
        $statutoryLines = $this->statutoryLines($structure, $regularGross);
        $deductions = array_merge($deductions, $statutoryLines);
        $statutoryTotal = round(array_sum(array_column($statutoryLines, 'amount')), 2);

        $grossEarnings = round($regularGross + $bonusTotal, 2);
        // Total of every non-LOP deduction (structure + statutory + one-off).
        $totalDeductions = round(array_sum(array_column($deductions, 'amount')), 2);

        $breakdown = $this->attendanceBreakdown($employee, $month, $year);

        $perDay = $breakdown['days_in_month'] > 0
            ? round($regularGross / $breakdown['days_in_month'], 2)
            : 0.0;

        $lopAmount = round($perDay * $breakdown['lop_days'], 2);
        $netPay = round($grossEarnings - $lopAmount - $totalDeductions, 2);

        return array_merge($breakdown, [
            'employee_id' => $employee->id,
            'month' => $month,
            'year' => $year,
            'gross_earnings' => $grossEarnings,
            'regular_gross' => $regularGross,
            'bonus_total' => $bonusTotal,
            'fixed_deductions' => $totalDeductions,
            'statutory_total' => $statutoryTotal,
            'other_deductions' => $otherDeductions,
            'per_day_rate' => $perDay,
            'lop_amount' => $lopAmount,
            'net_pay' => $netPay,
            'earnings' => $earnings,
            'deductions' => $deductions,
        ]);
    }

    /**
     * Auto-calculated statutory deduction lines (PF, ESI, PT, TDS).
     *
     * @return array<int, array{name: string, amount: float, type: string}>
     */
    private function statutoryLines($structure, float $regularGross): array
    {
        $settings = \App\Models\PayrollSetting::current();
        $lines = [];

        if ($settings->pf_enabled && $structure->pf_applicable) {
            $base = min($structure->basicAmount(), (float) $settings->pf_wage_ceiling);
            $pf = round(((float) $settings->pf_rate / 100) * $base, 2);
            if ($pf > 0) {
                $lines[] = ['name' => 'Provident Fund (PF)', 'amount' => $pf, 'type' => 'statutory'];
            }
        }

        if ($settings->esi_enabled && $structure->esi_applicable && $regularGross <= (float) $settings->esi_gross_ceiling) {
            $esi = round(((float) $settings->esi_rate / 100) * $regularGross, 2);
            if ($esi > 0) {
                $lines[] = ['name' => 'ESI', 'amount' => $esi, 'type' => 'statutory'];
            }
        }

        if ($settings->pt_enabled && $structure->pt_applicable && $regularGross >= (float) $settings->pt_gross_threshold) {
            $pt = round((float) $settings->pt_amount, 2);
            if ($pt > 0) {
                $lines[] = ['name' => 'Professional Tax', 'amount' => $pt, 'type' => 'statutory'];
            }
        }

        $tds = round((float) $structure->tds_amount, 2);
        if ($tds > 0) {
            $lines[] = ['name' => 'TDS', 'amount' => $tds, 'type' => 'statutory'];
        }

        return $lines;
    }

    /**
     * @return array{0: array<int, array>, 1: array<int, array>}
     */
    private function adjustmentLines(int $employeeId, int $month, int $year): array
    {
        $adjustments = \App\Models\PayrollAdjustment::where('employee_id', $employeeId)
            ->where('month', $month)
            ->where('year', $year)
            ->orderBy('id')
            ->get();

        $bonus = $adjustments->where('category', 'earning')
            ->map(fn ($a) => ['name' => $a->name, 'amount' => (float) $a->amount, 'type' => 'bonus'])
            ->values()
            ->all();

        $other = $adjustments->where('category', 'deduction')
            ->map(fn ($a) => ['name' => $a->name, 'amount' => (float) $a->amount, 'type' => 'other'])
            ->values()
            ->all();

        return [$bonus, $other];
    }

    /**
     * Generate (or regenerate a draft) payroll run for a month, creating payslips
     * for every active employee that has a salary structure.
     *
     * @return array{run: PayrollRun, generated: int, skipped: array<int, string>}
     */
    public function generateRun(int $month, int $year, ?int $userId): array
    {
        return DB::transaction(function () use ($month, $year, $userId) {
            $run = PayrollRun::firstOrNew(['month' => $month, 'year' => $year]);

            if ($run->exists && $run->isLocked()) {
                throw new \RuntimeException('This payroll is locked and cannot be regenerated.');
            }

            $run->fill(['status' => 'draft', 'generated_by' => $userId])->save();

            // Clear existing draft payslips so regeneration is clean.
            $run->payslips()->delete();

            $employees = Employee::with(['salaryStructures' => fn ($q) => $q->where('is_active', true)->with('components')])
                ->where('status', 'active')
                ->orderBy('employee_code')
                ->get();

            $generated = 0;
            $skipped = [];

            foreach ($employees as $employee) {
                $data = $this->buildPayslipData($employee, $month, $year);

                if ($data === null) {
                    $skipped[] = trim($employee->first_name.' '.($employee->last_name ?? '')).' ('.$employee->employee_code.')';

                    continue;
                }

                Payslip::updateOrCreate(
                    ['payroll_run_id' => $run->id, 'employee_id' => $employee->id],
                    $data,
                );
                $generated++;
            }

            return ['run' => $run->fresh(), 'generated' => $generated, 'skipped' => $skipped];
        });
    }

    public function lockRun(PayrollRun $run, ?int $userId): PayrollRun
    {
        $run->update([
            'status' => 'locked',
            'locked_by' => $userId,
            'locked_at' => now(),
        ]);

        return $run->fresh();
    }

    /**
     * Map each covered date of approved leave to paid/unpaid + fraction.
     *
     * @return array<string, array{paid: bool, fraction: float}>
     */
    private function approvedLeaveMap(int $employeeId, Carbon $start, Carbon $end): array
    {
        $leaves = LeaveRequest::with('leaveType:id,is_paid')
            ->where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('from_date', '<=', $end->format('Y-m-d'))
            ->where('to_date', '>=', $start->format('Y-m-d'))
            ->get();

        $map = [];

        foreach ($leaves as $leave) {
            $paid = (bool) ($leave->leaveType?->is_paid);
            $fraction = $leave->is_half_day ? 0.5 : 1.0;

            foreach (Carbon::parse($leave->from_date)->daysUntil($leave->to_date) as $date) {
                $map[$date->format('Y-m-d')] = ['paid' => $paid, 'fraction' => $fraction];
            }
        }

        return $map;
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
