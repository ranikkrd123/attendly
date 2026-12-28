<?php

namespace App\Services;

use App\Models\AttendanceDaily;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class LeaveService
{
    /**
     * Ensure the employee has a balance row for every active leave type for the year.
     *
     * @return Collection<int, LeaveBalance>
     */
    public function ensureBalances(Employee $employee, int $year): Collection
    {
        $types = LeaveType::where('is_active', true)->get();

        foreach ($types as $type) {
            LeaveBalance::firstOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year],
                ['total_days' => $type->default_days, 'used_days' => 0]
            );
        }

        return LeaveBalance::with('leaveType:id,name,code,is_paid')
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->get();
    }

    /**
     * Number of leave days for a request (0.5 for half-day, else inclusive calendar days).
     */
    public function calculateDays(string $from, string $to, bool $isHalfDay): float
    {
        if ($isHalfDay) {
            return 0.5;
        }

        return Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
    }

    /**
     * Apply an approved leave to the balance and attendance sheet.
     */
    public function applyApproval(LeaveRequest $leave): void
    {
        $year = $leave->from_date->year;

        $balance = LeaveBalance::firstOrCreate(
            ['employee_id' => $leave->employee_id, 'leave_type_id' => $leave->leave_type_id, 'year' => $year],
            ['total_days' => 0, 'used_days' => 0]
        );

        $balance->increment('used_days', (float) $leave->days);

        $status = $leave->is_half_day ? 'half_day' : 'leave';
        $period = Carbon::parse($leave->from_date)->daysUntil($leave->to_date);

        foreach ($period as $date) {
            AttendanceDaily::updateOrCreate(
                ['employee_id' => $leave->employee_id, 'attendance_date' => $date->format('Y-m-d')],
                [
                    'status' => $status,
                    'is_corrected' => true,
                    'remarks' => 'Leave: '.($leave->leaveType->name ?? 'Approved'),
                ]
            );
        }
    }

    /**
     * Reverse a previously approved leave (used when rejecting after approval).
     */
    public function reverseApproval(LeaveRequest $leave): void
    {
        $year = $leave->from_date->year;

        $balance = LeaveBalance::where('employee_id', $leave->employee_id)
            ->where('leave_type_id', $leave->leave_type_id)
            ->where('year', $year)
            ->first();

        if ($balance) {
            $balance->used_days = max(0, (float) $balance->used_days - (float) $leave->days);
            $balance->save();
        }
    }
}
