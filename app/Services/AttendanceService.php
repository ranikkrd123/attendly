<?php

namespace App\Services;

use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceService
{
    /**
     * Minimum gap (seconds) between two punches for the same employee to be
     * treated as distinct. Punches closer than this are treated as duplicates.
     */
    public const DEDUP_SECONDS = 60;

    /**
     * Rebuild the attendance_daily summary for a given employee and date
     * from the stored punches. HR-corrected records are left alone. Days on approved
     * leave keep their leave status but still take the punches, so importing after a
     * half-day approval no longer loses the hours worked.
     */
    public function rebuildDaily(int $employeeId, string $date, ?int $importBatchId = null): ?AttendanceDaily
    {
        $existing = AttendanceDaily::where('employee_id', $employeeId)
            ->where('attendance_date', $date)
            ->first();

        if ($existing && $existing->is_corrected) {
            return $existing;
        }

        $punches = AttendancePunch::where('employee_id', $employeeId)
            ->whereDate('punch_datetime', $date)
            ->orderBy('punch_datetime')
            ->get();

        if ($punches->isEmpty()) {
            return null;
        }

        $checkIn = $punches->first()->punch_datetime;
        $checkOut = $punches->last()->punch_datetime;
        $punchCount = $punches->count();
        $missingCheckout = $punchCount === 1;

        $workMinutes = null;
        if (! $missingCheckout) {
            $workMinutes = $checkIn->diffInMinutes($checkOut);
        }

        $onLeave = $existing?->leave_request_id !== null;
        $morningOff = $onLeave && ($existing->status === 'leave' || $existing->leaveRequest?->half_day_type === 'first_half');
        $lateMinutes = $morningOff ? 0 : $this->calculateLateMinutes($employeeId, $checkIn);

        return AttendanceDaily::updateOrCreate(
            ['employee_id' => $employeeId, 'attendance_date' => $date],
            [
                'check_in' => $checkIn,
                'check_out' => $missingCheckout ? null : $checkOut,
                'punch_count' => $punchCount,
                'total_work_minutes' => $workMinutes,
                'late_minutes' => $lateMinutes,
                'missing_checkout' => $missingCheckout,
                'status' => $onLeave ? $existing->status : 'present',
                'import_batch_id' => $importBatchId ?? $existing?->import_batch_id,
            ]
        );
    }

    /**
     * Late minutes = minutes the check-in exceeds the shift start + grace.
     */
    public function calculateLateMinutes(int $employeeId, Carbon $checkIn): int
    {
        $employee = Employee::with('shift')->find($employeeId);
        $shift = $employee?->shift;

        if (! $shift || ! $shift->start_time) {
            return 0;
        }

        $shiftStart = Carbon::parse($checkIn->format('Y-m-d').' '.$shift->start_time);
        $allowedStart = $shiftStart->copy()->addMinutes((int) $shift->grace_minutes);

        if ($checkIn->greaterThan($allowedStart)) {
            return $allowedStart->diffInMinutes($checkIn);
        }

        return 0;
    }

    /**
     * Given ordered rows for one employee, filter out near-duplicate punches
     * that fall within the dedup window.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function dedupeRows(Collection $rows): Collection
    {
        $kept = collect();
        $lastAt = null;

        foreach ($rows->sortBy('punch_datetime') as $row) {
            $current = Carbon::parse($row['punch_datetime']);

            if ($lastAt !== null && $lastAt->diffInSeconds($current) < self::DEDUP_SECONDS) {
                continue;
            }

            $kept->push($row);
            $lastAt = $current;
        }

        return $kept;
    }
}
