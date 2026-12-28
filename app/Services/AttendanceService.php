<?php

namespace App\Services;

use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\AttendanceEvent;
use App\Models\Employee;
use App\Models\Holiday;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceService
{
    /**
     * Minimum gap (seconds) between two punches for the same employee to be
     * treated as distinct. Punches closer than this are treated as duplicates.
     */
    public const DEDUP_SECONDS = 60;

    public function __construct(private readonly DayStatusService $dayStatus) {}

    /**
     * Rebuild the attendance_daily summary for a given employee and date
     * from the stored punches. HR-corrected records are left alone. Days on approved
     * leave keep their leave status but still take the punches, so importing after a
     * half-day approval no longer loses the hours worked.
     */
    public function rebuildDaily(int $employeeId, string $date, ?int $importBatchId = null): ?AttendanceDaily
    {
        // Shared locks read what is stored now. Inside a long import, a plain read would show
        // the day as it was when the import began and lose a phone punch made since.
        $existing = AttendanceDaily::withDemo()->where('employee_id', $employeeId)
            ->where('attendance_date', $date)
            ->sharedLock()
            ->first();

        // Earlier versions flagged approved leave as corrected although nobody corrected it.
        $oldLeaveMark = $existing && ! $existing->corrected_by && in_array($existing->status, ['leave', 'half_day'], true);

        if ($existing && $existing->is_corrected && ! $oldLeaveMark) {
            return $existing;
        }

        $punches = AttendancePunch::where('employee_id', $employeeId)
            ->whereDate('punch_datetime', $date)
            ->counted()
            ->orderBy('punch_datetime')
            ->sharedLock()
            ->get();
        $punches = $this->withoutRepeatsAcrossSources($punches);

        if ($punches->isEmpty()) {
            if ($existing) {
                $this->clearUncounted($existing);
            }

            return null;
        }

        $checkIn = $punches->first()->punch_datetime;
        $checkOut = $punches->last()->punch_datetime;
        $punchCount = $punches->count();
        // Someone who has just punched in on the phone is still at work, whatever came before.
        $missingCheckout = $punchCount === 1 || $punches->last()->direction === AttendanceEvent::IN;

        $workMinutes = null;
        if (! $missingCheckout) {
            $workMinutes = $checkIn->diffInMinutes($checkOut);
        }

        // Leave approved by earlier versions has no request linked to the day.
        $onLeave = $existing && ($existing->leave_request_id !== null || in_array($existing->status, ['leave', 'half_day'], true));
        $morningOff = $onLeave && ($existing->status === 'leave' || $existing->leaveRequest?->half_day_type === 'first_half');
        $lateMinutes = $morningOff ? 0 : $this->calculateLateMinutes($employeeId, $checkIn);

        $daily = $existing ?? new AttendanceDaily(['employee_id' => $employeeId, 'attendance_date' => $date]);
        $daily->fill([
            'check_in' => $checkIn,
            'check_out' => $missingCheckout ? null : $checkOut,
            'punch_count' => $punchCount,
            'total_work_minutes' => $workMinutes,
            'late_minutes' => $lateMinutes,
            'missing_checkout' => $missingCheckout,
            'status' => $onLeave ? $existing->status : 'present',
            'import_batch_id' => $importBatchId ?? $existing?->import_batch_id,
            'is_demo' => false,
        ])->save();

        return $daily;
    }

    /**
     * Using the phone and the machine within a minute is one arrival, not an arrival and a
     * departure. Days with only machine punches are untouched: the import already did this.
     *
     * @param  Collection<int, AttendancePunch>  $punches
     * @return Collection<int, AttendancePunch>
     */
    private function withoutRepeatsAcrossSources(Collection $punches): Collection
    {
        if ($punches->pluck('direction')->filter()->isEmpty()) {
            return $punches;
        }

        $kept = collect();

        foreach ($punches as $punch) {
            $last = $kept->last();

            if ($last && $last->source !== $punch->source
                && $last->punch_datetime->diffInSeconds($punch->punch_datetime) < self::DEDUP_SECONDS) {
                continue;
            }

            $kept->push($punch);
        }

        return $kept;
    }

    /** The day has no punches that count. If uncounted ones built it, they must stop counting. */
    private function clearUncounted(AttendanceDaily $daily): void
    {
        $uncounted = AttendancePunch::where('employee_id', $daily->employee_id)
            ->whereDate('punch_datetime', $daily->attendance_date)->get(['source', 'attendance_event_id']);

        if ($uncounted->isEmpty()) {
            return;
        }

        // Refused phone punches: the day goes back to what it was without them.
        if ($uncounted->whereNull('attendance_event_id')->isEmpty()
            && $daily->leave_request_id === null && ! in_array($daily->status, ['leave', 'half_day'], true)) {
            $date = $daily->attendance_date;
            $status = $this->dayStatus->resolve(
                null, $date, Employee::with('shift')->findOrFail($daily->employee_id),
                Holiday::where('date', $date->format('Y-m-d'))->exists(),
            );
            $daily->update([
                'status' => in_array($status, ['holiday', 'weekly_off'], true) ? $status : 'absent',
                'check_in' => null, 'check_out' => null, 'punch_count' => 0, 'total_work_minutes' => null,
                'late_minutes' => 0, 'missing_checkout' => false,
            ]);

            return;
        }

        // Leave still applies, so keep the day and clear only what the punches filled in.
        $daily->update($daily->leave_request_id !== null || in_array($daily->status, ['leave', 'half_day'], true)
            ? ['check_in' => null, 'check_out' => null, 'punch_count' => 0, 'total_work_minutes' => null, 'late_minutes' => 0, 'missing_checkout' => false]
            : ['is_demo' => true]);
    }

    /** The row for a day HR is about to edit. A hidden demonstration day starts again as an empty one. */
    public function openDaily(int $employeeId, string $date, string $status): AttendanceDaily
    {
        $daily = AttendanceDaily::withDemo()->firstOrCreate(
            ['employee_id' => $employeeId, 'attendance_date' => $date],
            ['status' => $status, 'punch_count' => 0],
        );

        if ($daily->is_demo) {
            $daily->update([
                'status' => $status, 'check_in' => null, 'check_out' => null, 'punch_count' => 0, 'total_work_minutes' => null,
                'late_minutes' => 0, 'missing_checkout' => false, 'is_demo' => false,
            ]);
        }

        return $daily;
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
