<?php

namespace App\Services;

use App\Models\AttendanceDaily;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestDay;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave rules:
 *  - weekly offs and holidays inside the range are not charged;
 *  - paid leave cannot exceed the balance unless HR approves an exception;
 *  - each day is charged to the balance of the year it falls in;
 *  - a cancellation puts back exactly what the approval changed.
 *
 * Every change locks the employee row first, so two requests for the same person
 * are handled one after the other.
 */
class LeaveService
{
    /** Attendance fields an approval may change and a cancellation puts back. */
    private const ATTENDANCE_FIELDS = [
        'check_in', 'check_out', 'punch_count', 'total_work_minutes', 'late_minutes', 'missing_checkout',
        'status', 'is_corrected', 'corrected_by', 'import_batch_id', 'remarks', 'is_demo',
    ];

    public function __construct(
        private readonly DayStatusService $dayStatus,
        private readonly AttendanceService $attendance,
        private readonly PeriodLockService $periods,
    ) {}

    /**
     * Ensure the employee has a balance row for every active leave type for the year.
     *
     * @return Collection<int, LeaveBalance>
     */
    public function ensureBalances(Employee $employee, int $year): Collection
    {
        foreach (LeaveType::where('is_active', true)->get() as $type) {
            $this->balance($employee->id, $type, $year);
        }

        return LeaveBalance::with('leaveType:id,name,code,is_paid')
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->get();
    }

    /**
     * The days a request would charge.
     *
     * @return list<array{date: string, year: int, fraction: float}>
     */
    public function chargeableDays(Employee $employee, CarbonInterface|string $from, CarbonInterface|string $to, bool $isHalfDay): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();

        if (! $employee->shift) {
            throw ValidationException::withMessages([
                'from_date' => ['No shift is assigned to this employee, so weekly offs are not known. Ask HR to assign a shift first.'],
            ]);
        }

        $holidays = Holiday::where('date', '>=', $from->format('Y-m-d'))
            ->where('date', '<=', $to->format('Y-m-d'))
            ->get()
            ->mapWithKeys(fn ($h) => [$h->date->format('Y-m-d') => true]);

        $days = [];

        for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
            $key = $date->format('Y-m-d');

            if (! $employee->isEmployedOn($date) || $holidays->has($key) || $this->dayStatus->isWeeklyOff($date, $employee)) {
                continue;
            }

            $days[] = ['date' => $key, 'year' => $date->year, 'fraction' => $isHalfDay ? 0.5 : 1.0];
        }

        return $days;
    }

    /** @param  array<string, mixed>  $data  Validated input */
    public function submit(Employee $employee, array $data): LeaveRequest
    {
        return DB::transaction(function () use ($employee, $data) {
            $employee = $this->lockEmployee($employee->id);
            $type = LeaveType::findOrFail($data['leave_type_id']);
            $isHalfDay = (bool) ($data['is_half_day'] ?? false);
            $wantsException = (bool) ($data['exception_requested'] ?? false);

            if (! $type->is_active) {
                throw ValidationException::withMessages(['leave_type_id' => ['This leave type is no longer available.']]);
            }

            $this->periods->assertRangeOpen($data['from_date'], $data['to_date']);
            $this->assertNoOverlap($employee->id, $data['from_date'], $data['to_date']);

            $days = $this->requireDays($employee, $data['from_date'], $data['to_date'], $isHalfDay);
            $short = $type->is_paid ? $this->shortfall($employee, $type, $days, countPending: true) : [];

            if ($short !== [] && ! $wantsException) {
                throw ValidationException::withMessages(['leave_type_id' => [$this->shortfallMessage($type, $short)]]);
            }

            return LeaveRequest::create([
                'employee_id' => $employee->id,
                'leave_type_id' => $type->id,
                'from_date' => $data['from_date'],
                'to_date' => $data['to_date'],
                'is_half_day' => $isHalfDay,
                'half_day_type' => $isHalfDay ? $data['half_day_type'] : null,
                'days' => array_sum(array_column($days, 'fraction')),
                'exception_requested' => $short !== [],
                'reason' => $data['reason'] ?? null,
                'status' => 'pending',
            ]);
        });
    }

    /** @param  string|null  $overrideReason  Given when HR allows leave beyond the balance */
    public function approve(LeaveRequest $request, User $approver, ?string $remarks = null, ?string $overrideReason = null): LeaveRequest
    {
        return DB::transaction(function () use ($request, $approver, $remarks, $overrideReason) {
            $employee = $this->lockEmployee($request->employee_id);
            $leave = $this->lockRequest($request);
            abort_unless($leave->status === 'pending', 422, 'This request is already processed.');

            $this->periods->assertRangeOpen($leave->from_date, $leave->to_date);
            $this->assertNoOverlap($employee->id, $leave->from_date, $leave->to_date, $leave->id);

            // Worked out again: holidays or the shift may have changed since it was submitted.
            $type = $leave->leaveType;
            $days = $this->requireDays($employee, $leave->from_date, $leave->to_date, $leave->is_half_day);
            $short = $type->is_paid ? $this->shortfall($employee, $type, $days) : [];

            if ($short !== [] && blank($overrideReason)) {
                throw ValidationException::withMessages([
                    'override_reason' => [$this->shortfallMessage($type, $short).' HR can approve it as an exception with a reason.'],
                ]);
            }

            foreach ($this->perYear($days) as $year => $amount) {
                $this->balance($employee->id, $type, $year, lock: true)->increment('used_days', $amount);
            }

            foreach ($days as $day) {
                $this->markAttendance($leave, $type, $day);
            }

            $leave->update([
                'status' => 'approved',
                'days' => array_sum(array_column($days, 'fraction')),
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'admin_remarks' => $remarks,
                'override_reason' => $short !== [] ? $overrideReason : null,
            ]);

            return $leave;
        });
    }

    public function reject(LeaveRequest $request, User $approver, ?string $remarks = null): LeaveRequest
    {
        return DB::transaction(function () use ($request, $approver, $remarks) {
            $this->lockEmployee($request->employee_id);
            $leave = $this->lockRequest($request);

            abort_if($leave->status === 'approved', 422, 'This leave is already approved. Cancel it instead, so the balance and attendance are put back.');
            abort_unless($leave->status === 'pending', 422, 'This request is already processed.');

            $leave->update([
                'status' => 'rejected',
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'admin_remarks' => $remarks,
            ]);

            return $leave;
        });
    }

    public function cancel(LeaveRequest $request, User $actor, ?string $reason = null): LeaveRequest
    {
        return DB::transaction(function () use ($request, $actor, $reason) {
            $this->lockEmployee($request->employee_id);
            $leave = $this->lockRequest($request);
            abort_unless(in_array($leave->status, ['pending', 'approved'], true), 422, 'This request is already closed.');

            if ($leave->status === 'approved') {
                $this->periods->assertRangeOpen($leave->from_date, $leave->to_date);
                $this->undoApproval($leave);
            }

            $leave->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $leave;
        });
    }

    private function undoApproval(LeaveRequest $leave): void
    {
        $charged = $leave->chargedDays()->orderBy('leave_date')->get();

        if ($charged->isEmpty()) {
            $this->undoLegacyApproval($leave);

            return;
        }

        foreach ($charged->groupBy('balance_year') as $year => $days) {
            $this->refund($leave, (int) $year, (float) $days->sum('fraction'));
        }

        foreach ($charged as $day) {
            $this->restoreAttendance($leave, $day);
        }
    }

    /** Leave approved before each charged day was recorded: it charged every calendar day to one year. */
    private function undoLegacyApproval(LeaveRequest $leave): void
    {
        $this->refund($leave, $leave->from_date->year, (float) $leave->days);

        $rows = AttendanceDaily::where('employee_id', $leave->employee_id)
            ->where('attendance_date', '>=', $leave->from_date->format('Y-m-d'))
            ->where('attendance_date', '<=', $leave->to_date->format('Y-m-d'))
            ->whereIn('status', ['leave', 'half_day'])
            ->whereNull('corrected_by')
            ->where('remarks', 'like', 'Leave: %')
            ->lockForUpdate()
            ->get();

        foreach ($rows as $row) {
            $date = $row->attendance_date->format('Y-m-d');
            $row->delete();
            $this->attendance->rebuildDaily($leave->employee_id, $date);
        }
    }

    private function refund(LeaveRequest $leave, int $year, float $amount): void
    {
        $balance = $this->balance($leave->employee_id, $leave->leaveType, $year, lock: true);
        $balance->update(['used_days' => max(0, (float) $balance->used_days - $amount)]);
    }

    /** @param  array{date: string, year: int, fraction: float}  $day */
    private function markAttendance(LeaveRequest $leave, LeaveType $type, array $day): void
    {
        $row = $this->attendanceRow($leave->employee_id, $day['date']);

        LeaveRequestDay::create([
            'leave_request_id' => $leave->id,
            'employee_id' => $leave->employee_id,
            'leave_date' => $day['date'],
            'balance_year' => $day['year'],
            'fraction' => $day['fraction'],
            'is_paid' => $type->is_paid,
            'attendance_before' => $row ? collect($row->getAttributes())->only(self::ATTENDANCE_FIELDS)->all() : null,
        ]);

        $row ??= new AttendanceDaily(['employee_id' => $leave->employee_id, 'attendance_date' => $day['date']]);
        $row->fill([
            'status' => $day['fraction'] < 1 ? 'half_day' : 'leave',
            'is_corrected' => false,
            'corrected_by' => null,
            'leave_request_id' => $leave->id,
            'remarks' => 'Leave: '.$type->name,
            'is_demo' => false,
        ])->save();

        // Bring in any punches already imported for the day.
        $this->attendance->rebuildDaily($leave->employee_id, $day['date']);
    }

    private function restoreAttendance(LeaveRequest $leave, LeaveRequestDay $day): void
    {
        $date = $day->leave_date->format('Y-m-d');
        $row = $this->attendanceRow($leave->employee_id, $date);

        if (! $row || $row->leave_request_id !== $leave->id) {
            return;
        }

        // HR has since set this day to something other than leave: keep HR's decision.
        if ($row->is_corrected && ! in_array($row->status, ['leave', 'half_day'], true)) {
            $row->update(['leave_request_id' => null]);

            return;
        }

        $before = $day->attendance_before;

        if ($before) {
            $row->setRawAttributes(array_merge($row->getAttributes(), $before, ['leave_request_id' => null]));
            $row->save();
        } else {
            $row->delete();
        }

        // Unless HR had corrected the day, work it out again from the punches.
        if (! ($before['is_corrected'] ?? false)) {
            $this->attendance->rebuildDaily($leave->employee_id, $date);
        }
    }

    private function attendanceRow(int $employeeId, string $date): ?AttendanceDaily
    {
        return AttendanceDaily::withDemo()->where('employee_id', $employeeId)
            ->where('attendance_date', $date)
            ->lockForUpdate()
            ->first();
    }

    private function lockEmployee(int $id): Employee
    {
        return Employee::with('shift')->lockForUpdate()->findOrFail($id);
    }

    private function lockRequest(LeaveRequest $request): LeaveRequest
    {
        return LeaveRequest::with('leaveType')->lockForUpdate()->findOrFail($request->id);
    }

    private function balance(int $employeeId, LeaveType $type, int $year, bool $lock = false): LeaveBalance
    {
        $balance = LeaveBalance::firstOrCreate(
            ['employee_id' => $employeeId, 'leave_type_id' => $type->id, 'year' => $year],
            ['total_days' => $type->default_days, 'used_days' => 0],
        );

        return $lock ? LeaveBalance::lockForUpdate()->findOrFail($balance->id) : $balance;
    }

    private function assertNoOverlap(int $employeeId, CarbonInterface|string $from, CarbonInterface|string $to, ?int $exceptId = null): void
    {
        $clash = LeaveRequest::where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'approved'])
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where('from_date', '<=', Carbon::parse($to)->format('Y-m-d'))
            ->where('to_date', '>=', Carbon::parse($from)->format('Y-m-d'))
            ->first();

        if ($clash) {
            throw ValidationException::withMessages([
                'from_date' => ["These dates overlap another {$clash->status} leave request ({$clash->from_date->format('d M Y')} to {$clash->to_date->format('d M Y')})."],
            ]);
        }
    }

    /** @return list<array{date: string, year: int, fraction: float}> */
    private function requireDays(Employee $employee, CarbonInterface|string $from, CarbonInterface|string $to, bool $isHalfDay): array
    {
        $days = $this->chargeableDays($employee, $from, $to, $isHalfDay);

        if ($days === []) {
            throw ValidationException::withMessages([
                'from_date' => ['These dates are all weekly offs, holidays or outside the employment period, so no leave is needed.'],
            ]);
        }

        return $days;
    }

    /**
     * How far each year's balance falls short. Empty when there is enough.
     *
     * @return array<int, array{available: float, needed: float}>
     */
    private function shortfall(Employee $employee, LeaveType $type, array $days, bool $countPending = false): array
    {
        $pending = [];

        if ($countPending) {
            $requests = LeaveRequest::where('employee_id', $employee->id)
                ->where('leave_type_id', $type->id)
                ->where('status', 'pending')
                ->get();

            foreach ($requests as $request) {
                foreach ($this->perYear($this->chargeableDays($employee, $request->from_date, $request->to_date, $request->is_half_day)) as $year => $amount) {
                    $pending[$year] = ($pending[$year] ?? 0) + $amount;
                }
            }
        }

        $short = [];

        foreach ($this->perYear($days) as $year => $needed) {
            $balance = $this->balance($employee->id, $type, $year, lock: true);
            $available = (float) $balance->total_days - (float) $balance->used_days - ($pending[$year] ?? 0);

            if ($needed > $available) {
                $short[$year] = ['available' => $available, 'needed' => $needed];
            }
        }

        return $short;
    }

    /** @param  array<int, array{available: float, needed: float}>  $short */
    private function shortfallMessage(LeaveType $type, array $short): string
    {
        $parts = collect($short)->map(fn ($s, $year) => sprintf('%s needed but %s available in %d', $s['needed'] + 0, max(0, $s['available']) + 0, $year));

        return "Not enough {$type->name} balance: {$parts->implode('; ')}. Use unpaid leave for the extra days, or ask HR for an exception.";
    }

    /** @return array<int, float> */
    private function perYear(array $days): array
    {
        $totals = [];

        foreach ($days as $day) {
            $totals[$day['year']] = ($totals[$day['year']] ?? 0) + $day['fraction'];
        }

        return $totals;
    }
}
