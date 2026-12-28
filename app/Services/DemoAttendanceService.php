<?php

namespace App\Services;

use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\AttendanceSourceRule;
use Illuminate\Support\Facades\DB;

/** Leaves demonstration punches out of attendance, or counts them again. No punch is ever changed. */
class DemoAttendanceService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AuditService $audit,
    ) {}

    /** @return array{punches: int, days: int, changed: int}|null null when nothing needed to change */
    public function setExcluded(bool $excluded, string $reason): ?array
    {
        return DB::transaction(function () use ($excluded, $reason) {
            $source = AttendancePunch::DEMO_SOURCE;

            if (in_array($source, AttendanceSourceRule::excludedSources(), true) === $excluded) {
                return null;
            }

            AttendanceSourceRule::create(['source' => $source, 'is_excluded' => $excluded, 'reason' => $reason]);

            $punches = AttendancePunch::where('source', $source)->orderBy('id')->get(['employee_id', 'punch_datetime']);
            $days = $punches->map(fn ($p) => [$p->employee_id, $p->punch_datetime->format('Y-m-d')])->unique(fn ($d) => implode('_', $d));
            $changes = [];

            foreach ($days as [$employeeId, $date]) {
                $find = fn () => AttendanceDaily::withDemo()->where('employee_id', $employeeId)->where('attendance_date', $date)->first()?->getAttributes();
                $before = $find();
                $this->attendance->rebuildDaily($employeeId, $date);
                $after = $find();

                if ($before !== $after) {
                    // Only what differs, so a day can be traced back from the audit log.
                    $changes[] = ['daily_id' => $after['id'] ?? null, 'before' => array_diff_assoc($before ?? [], $after ?? [])];
                }
            }

            $summary = ['source' => $source, 'punches' => $punches->count(), 'days' => $days->count(), 'changed' => count($changes)];
            $this->audit->log($excluded ? 'attendance.demo_excluded' : 'attendance.demo_restored', null, ['days' => $changes], $summary, $reason);

            return $summary;
        });
    }
}
