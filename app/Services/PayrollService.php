<?php

namespace App\Services;

use App\Support\BusinessTime;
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
    public function __construct(
        private readonly DayStatusService $dayStatus,
        private readonly SalaryStructureService $structures,
    ) {}

    /**
     * Build the attendance breakdown for an employee for a given month.
     * Loss-of-pay days = Absent + Unpaid leave. Paid leave, holidays and
     * weekly-offs are payable and never reduce salary. Days before joining or
     * after exit are not payable at all, whatever kind of day they are.
     *
     * @return array<string, mixed>
     */
    public function attendanceBreakdown(Employee $employee, int $month, int $year): array
    {
        $employee->loadMissing('shift');

        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = $start->daysInMonth;

        $records = AttendanceDaily::where('employee_id', $employee->id)
            ->where('attendance_date', '>=', $start->format('Y-m-d'))
            ->where('attendance_date', '<=', $end->format('Y-m-d'))
            ->get()
            ->keyBy(fn ($r) => $r->attendance_date->format('Y-m-d'));

        $holidays = Holiday::where('date', '>=', $start->format('Y-m-d'))
            ->where('date', '<=', $end->format('Y-m-d'))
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
            'not_employed' => 0,
        ];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->format('Y-m-d');
            $status = $this->dayStatus->resolve($records->get($key)?->status, $date, $employee, $holidays->has($key));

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

                case 'not_employed':
                    $counts['not_employed'] += 1;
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
            'not_employed_days' => $counts['not_employed'],
            'payable_days' => $daysInMonth - $lopDays - $counts['not_employed'],
        ];
    }

    /**
     * Compute a full payslip payload for an employee, or null if no salary structure applies.
     *
     * @return array<string, mixed>|null
     */
    public function buildPayslipData(Employee $employee, int $month, int $year): ?array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $structure = $this->structures->forPeriod($employee, $start, $start->copy()->endOfMonth())['structure'];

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

        // Worked out from the exact daily rate. Multiplying the rounded rate left a few
        // paise over, so a month with no payable days did not come to zero.
        $rate = $breakdown['days_in_month'] > 0 ? $regularGross / $breakdown['days_in_month'] : 0.0;
        $lopAmount = round($rate * $breakdown['lop_days'], 2);
        $unpaidTotal = round($rate * ($breakdown['lop_days'] + $breakdown['not_employed_days']), 2);
        $notEmployedAmount = round($unpaidTotal - $lopAmount, 2);
        $netPay = round($grossEarnings - $unpaidTotal - $totalDeductions, 2);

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
            'not_employed_amount' => $notEmployedAmount,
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
     * for everyone employed in it who has a salary structure.
     *
     * @return array{run: PayrollRun, generated: int, skipped: array<int, string>, warnings: list<string>}
     */
    public function generateRun(int $month, int $year, ?int $userId): array
    {
        return DB::transaction(function () use ($month, $year, $userId) {
            // insertOrIgnore plus a row lock makes two people generating the same month
            // take turns instead of failing or creating the run twice.
            PayrollRun::query()->insertOrIgnore([
                'month' => $month, 'year' => $year, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
            ]);

            $run = PayrollRun::where('month', $month)->where('year', $year)->lockForUpdate()->firstOrFail();

            if ($run->isLocked()) {
                throw new \RuntimeException('This payroll is locked and cannot be regenerated.');
            }

            if ($run->isFrozen()) {
                throw new \RuntimeException("This payroll is marked {$run->classification->label} and cannot be regenerated until it is confirmed.");
            }

            $run->update(['generated_by' => $userId, 'calculated_at' => now()]);
            $run->payslips()->delete();

            $generated = 0;
            $skipped = [];

            foreach ($this->employeesFor($month, $year) as $employee) {
                $data = $this->buildPayslipData($employee, $month, $year);

                if ($data === null) {
                    $skipped[] = $this->label($employee);

                    continue;
                }

                Payslip::create(['payroll_run_id' => $run->id, ...$data]);
                $generated++;
            }

            return [
                'run' => $run->fresh(),
                'generated' => $generated,
                'skipped' => $skipped,
                'warnings' => $this->warnings($run),
            ];
        });
    }

    /**
     * Lock a run. Refused while the month is still running, while required employee data
     * is missing, or when anything changed after the payroll was calculated.
     */
    public function lockRun(PayrollRun $run, ?int $userId): PayrollRun
    {
        return DB::transaction(function () use ($run, $userId) {
            $run = PayrollRun::lockForUpdate()->findOrFail($run->id);

            if ($run->isLocked()) {
                throw new \RuntimeException('Payroll is already locked.');
            }

            $problems = $this->lockProblems($run);

            if ($problems !== []) {
                throw new \RuntimeException(implode(' ', $problems));
            }

            $run->update(['status' => 'locked', 'locked_by' => $userId, 'locked_at' => now()]);

            return $run->fresh();
        });
    }

    /** @return list<string> */
    public function lockProblems(PayrollRun $run): array
    {
        if ($run->isFrozen()) {
            return ["This payroll is marked {$run->classification->label} and cannot be locked until it is confirmed."];
        }

        $end = Carbon::create($run->year, $run->month, 1)->endOfMonth()->startOfDay();

        if (BusinessTime::today()->lte($end)) {
            return ["This payroll cannot be locked before the month ends on {$end->format('d M Y')}."];
        }

        // Runs from before calculated_at existed fall back to when they were created.
        $calculatedOn = BusinessTime::local($run->calculated_at ?? $run->created_at)?->format('Y-m-d');

        if (! $calculatedOn || $calculatedOn <= $end->format('Y-m-d')) {
            return ['This payroll was calculated before the month ended. Generate it again, review it, then lock it.'];
        }

        $payslips = $run->payslips()->with('employee.shift')->get()->keyBy('employee_id');

        if ($payslips->isEmpty()) {
            return ['Cannot lock an empty payroll run.'];
        }

        $problems = [];
        $names = fn ($items) => $items->map(fn ($p) => $this->label($p->employee))->implode(', ');

        if (($missing = $payslips->filter(fn ($p) => ! $p->employee->joining_date))->isNotEmpty()) {
            $problems[] = "Joining date is missing for: {$names($missing)}.";
        }

        if (($missing = $payslips->filter(fn ($p) => ! $p->employee->shift))->isNotEmpty()) {
            $problems[] = "Shift is missing for: {$names($missing)}.";
        }

        if (($negative = $payslips->filter(fn ($p) => (float) $p->net_pay < 0))->isNotEmpty()) {
            $problems[] = "Net pay is negative for: {$names($negative)}.";
        }

        if ($this->isOutOfDate($run, $payslips)) {
            $problems[] = 'Attendance, leave, salary or employee data changed after this payroll was calculated. Generate it again, review it, then lock it.';
        }

        return $problems;
    }

    /** @param  \Illuminate\Support\Collection<int, Payslip>  $payslips */
    private function isOutOfDate(PayrollRun $run, $payslips): bool
    {
        $seen = 0;

        foreach ($this->employeesFor($run->month, $run->year) as $employee) {
            $data = $this->buildPayslipData($employee, $run->month, $run->year);

            if ($data === null) {
                continue;
            }

            $payslip = $payslips->get($employee->id);
            $seen++;

            if (! $payslip) {
                return true;
            }

            foreach (['payable_days', 'lop_days', 'gross_earnings', 'fixed_deductions', 'net_pay'] as $field) {
                if (abs((float) $payslip->{$field} - (float) $data[$field]) >= 0.005) {
                    return true;
                }
            }
        }

        return $seen !== $payslips->count();
    }

    /** @return list<string> */
    private function warnings(PayrollRun $run): array
    {
        $start = Carbon::create($run->year, $run->month, 1)->startOfDay();
        $warnings = [];

        foreach ($run->payslips()->with('employee.shift')->get() as $payslip) {
            $employee = $payslip->employee;
            $name = $this->label($employee);

            if (! $employee->joining_date) {
                $warnings[] = "{$name}: joining date is missing, so the full month was used.";
            }

            if ($demoDays = AttendanceDaily::countDemoDays([$employee->id], $start, $start->copy()->endOfMonth())) {
                $warnings[] = "{$name}: {$demoDays} day(s) had only demonstration punches, which do not count. Check the real attendance for those days.";
            }

            if (! $employee->shift) {
                $warnings[] = "{$name}: no shift, so weekly offs were not applied.";
            }

            if ((float) $payslip->net_pay < 0) {
                $warnings[] = "{$name}: net pay is negative.";
            }

            $later = $this->structures->forPeriod($employee, $start, $start->copy()->endOfMonth())['later_revision'];

            if ($later) {
                $warnings[] = "{$name}: salary changes on {$later->effective_from->format('d M Y')}. This month uses the earlier salary; add the difference as an adjustment.";
            }
        }

        return $warnings;
    }

    /** @return \Illuminate\Support\Collection<int, Employee> */
    private function employeesFor(int $month, int $year)
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();

        return Employee::with('shift')
            ->employedDuring($start, $start->copy()->endOfMonth())
            ->orderBy('employee_code')
            ->get();
    }

    private function label(Employee $employee): string
    {
        return "{$employee->full_name} ({$employee->employee_code})";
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
}
