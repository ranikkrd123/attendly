<?php

namespace App\Services;

use App\Models\AttendanceDaily;
use App\Models\AttendanceEvent;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Punch In and Punch Out from the employee's own device.
 *
 * Each tap is stored once as an event, and as a row in attendance_punches, so the day is
 * worked out by the same AttendanceService that handles the biometric machine. The server's
 * clock decides every time. A tap without a location does not count until HR accepts it.
 *
 * A session belongs to the day it started on, or, on a night shift, to the evening the shift
 * began. A Punch Out after midnight therefore counts for that day.
 */
class GpsAttendanceService
{
    /** Flags that only inform HR. "no_location" is different: it stops the punch from counting. */
    public const FLAGS = ['no_location', 'low_accuracy', 'clock_difference', 'on_leave', 'crossed_midnight', 'no_punch_out', 'too_long', 'month_locked'];

    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly PeriodLockService $periods,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    public function openSession(Employee $employee): ?AttendanceSession
    {
        return AttendanceSession::where('active_key', $employee->id)->first();
    }

    /**
     * @param  array<string, mixed>  $data  validated location or location problem, captured_at, device, idempotency_key
     * @return array{session: AttendanceSession, created: bool} created is false when this request was already handled
     */
    public function punch(Employee $employee, User $user, string $type, array $data, ?string $ip, ?string $userAgent): array
    {
        // Three attempts: the database may break a deadlock by cancelling one side.
        return DB::transaction(function () use ($employee, $user, $type, $data, $ip, $userAgent) {
            // Taps by the same person take turns here, so everything read below is current.
            $employee = Employee::with('shift')->lockForUpdate()->findOrFail($employee->id);

            $earlier = AttendanceEvent::where('employee_id', $employee->id)
                ->where('idempotency_key', $data['idempotency_key'])->first();

            if ($earlier) {
                abort_if($earlier->type !== $type, 422, 'This request was already used for another punch.');

                return ['session' => $earlier->session, 'created' => false];
            }

            $now = now()->startOfSecond();
            $today = BusinessTime::today();

            abort_unless($employee->status === 'active' && $employee->isEmployedOn($today), 422, 'Attendance cannot be recorded for you today. Contact HR.');
            $this->periods->assertOpen([$today]);

            $last = AttendanceEvent::where('employee_id', $employee->id)->latest('id')->first();
            abort_if($last && $last->recorded_at->gte($now), 409, 'Your last punch was only just recorded. Wait a moment and try again.');

            $open = $this->openSession($employee);
            $session = $type === AttendanceEvent::IN
                ? $this->start($employee, $open, $now, $today)
                : $this->finish($open, $now, $today, $employee);

            $event = AttendanceEvent::create([
                'attendance_session_id' => $session->id,
                'employee_id' => $employee->id,
                'user_id' => $user->id,
                'type' => $type,
                'source' => isset($data['location_problem']) ? AttendanceEvent::MANUAL : AttendanceEvent::GPS,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'accuracy_meters' => $data['accuracy'] ?? null,
                'location_problem' => $data['location_problem'] ?? null,
                'note' => $data['note'] ?? null,
                'recorded_at' => $now,
                'captured_at' => Carbon::parse($data['captured_at'])->utc(),
                'device' => $data['device'] ?? null,
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
                'ip_address' => $ip,
                'idempotency_key' => $data['idempotency_key'],
            ]);

            $this->flag($session, $this->flagsFor($event, $session));
            if ($this->addPunch($event, $session, $employee)) {
                $this->attendance->rebuildDaily($employee->id, $session->work_date->format('Y-m-d'));
            }

            if ($event->source === AttendanceEvent::MANUAL) {
                $this->notifications->notifyAdmins(
                    'Punch without a location',
                    "{$employee->full_name} asked to record a Punch ".ucfirst($type).' without a location.',
                    '/gps-attendance', 'attendance', 'attendance.review',
                );
            }

            return ['session' => $session->fresh(), 'created' => true];
        }, 3);
    }

    /**
     * Decide on a session: approved, rejected, or partial, which refuses only a Punch Out
     * that had no location. The events stay as they are; only whether they count changes.
     */
    public function review(AttendanceSession $session, User $reviewer, string $decision, string $reason): AttendanceSession
    {
        return DB::transaction(function () use ($session, $reviewer, $decision, $reason) {
            $employee = Employee::lockForUpdate()->findOrFail($session->employee_id);
            $session = AttendanceSession::lockForUpdate()->findOrFail($session->id);
            $date = $session->work_date->format('Y-m-d');

            abort_if($employee->user_id === $reviewer->id, 403, 'Someone else must review your own attendance.');
            abort_if($session->review_status === $decision, 409, 'This decision was already made.');
            $this->periods->assertOpen([$date]);

            $events = $session->events()->get()->keyBy('type');
            abort_if($decision === 'partial' && ! (
                $events->get(AttendanceEvent::IN)?->source === AttendanceEvent::GPS
                && $events->get(AttendanceEvent::OUT)?->source === AttendanceEvent::MANUAL
            ), 422, 'Only a Punch Out without a location can be refused on its own.');

            $before = $session->only(['review_status', 'review_note', 'reviewed_by']);
            $session->update([
                'review_status' => $decision, 'review_note' => $reason,
                'reviewed_by' => $reviewer->id, 'reviewed_at' => now(),
            ]);
            foreach ($events as $type => $event) {
                AttendancePunch::where('attendance_event_id', $event->id)->update([
                    'is_counted' => $decision === 'approved' || ($decision === 'partial' && $type === AttendanceEvent::IN),
                ]);
            }
            $this->attendance->rebuildDaily($employee->id, $date);

            $this->audit->log("attendance.gps_{$decision}", $session, $before, [
                'review_status' => $decision, 'work_date' => $date, 'flags' => $session->flags,
            ], $reason);

            if ($employee->user_id) {
                $this->notifications->notify(
                    $employee->user_id,
                    ['approved' => 'Attendance accepted', 'rejected' => 'Attendance not accepted', 'partial' => 'Punch Out not accepted'][$decision],
                    "Your punches of {$session->work_date->format('d M Y')}: {$reason}",
                    '/my-attendance', 'attendance',
                );
            }

            return $session->fresh();
        }, 3);
    }

    private function start(Employee $employee, ?AttendanceSession $open, Carbon $now, Carbon $today): AttendanceSession
    {
        if ($open) {
            abort_unless(
                $open->isFromEarlierDay() || $open->isTooLong($now), 409,
                'You are already punched in since '.BusinessTime::local($open->started_at)->format('g:i A').'.',
            );

            // Forgotten Punch Out. No time is made up for it: HR sees the gap.
            $open->update(['status' => AttendanceSession::INCOMPLETE, 'active_key' => null]);
            $this->flag($open, ['no_punch_out']);
        }

        $day = $this->shiftDay($employee, $now, $today);
        $this->periods->assertOpen([$day]);

        return AttendanceSession::create([
            'employee_id' => $employee->id, 'work_date' => $day->format('Y-m-d'), 'status' => AttendanceSession::OPEN,
            'active_key' => $employee->id, 'started_at' => $now, 'review_status' => 'none', 'flags' => [],
        ]);
    }

    /** Someone on a night shift who punches in after midnight is still on yesterday's shift. */
    private function shiftDay(Employee $employee, Carbon $now, Carbon $today): Carbon
    {
        $yesterday = $today->copy()->subDay();

        return $employee->shift?->crossesMidnight()
            && BusinessTime::local($now)->format('H:i:s') < $employee->shift->end_time
            && $employee->isEmployedOn($yesterday) ? $yesterday : $today;
    }

    private function finish(?AttendanceSession $open, Carbon $now, Carbon $today, Employee $employee): AttendanceSession
    {
        abort_unless($open !== null, 409, 'You are not punched in, so there is nothing to punch out of.');

        $open->update([
            'status' => AttendanceSession::CLOSED, 'active_key' => null, 'ended_at' => $now,
            'worked_minutes' => (int) $open->started_at->diffInMinutes($now),
        ]);

        // Expected on a night shift. Otherwise the time counts and HR is asked to look.
        $overnight = ! $open->work_date->isSameDay($today);
        $this->flag($open, array_keys(array_filter([
            'crossed_midnight' => $overnight && ! $employee->shift?->crossesMidnight(),
            'too_long' => $open->isTooLong(),
            'month_locked' => $overnight && $this->periods->isLockedNow($open->work_date),
        ])));

        return $open;
    }

    /** @return list<string> */
    private function flagsFor(AttendanceEvent $event, AttendanceSession $session): array
    {
        $onLeave = AttendanceDaily::where('employee_id', $event->employee_id)
            ->where('attendance_date', $session->work_date->format('Y-m-d'))->where('status', 'leave')->exists();

        return array_keys(array_filter([
            'no_location' => $event->source === AttendanceEvent::MANUAL,
            'low_accuracy' => $event->accuracy_meters !== null && $event->accuracy_meters > config('hrms.gps.review_accuracy_meters'),
            'clock_difference' => abs($event->captured_at->diffInSeconds($event->recorded_at)) > config('hrms.gps.review_clock_seconds'),
            'on_leave' => $onLeave,
        ]));
    }

    /** New flags put the session in HR's list again, unless HR has already refused it. */
    private function flag(AttendanceSession $session, array $flags): void
    {
        $new = array_values(array_diff($flags, $session->flags ?? []));

        if ($flags === []) {
            return;
        }

        $session->update([
            'flags' => [...($session->flags ?? []), ...$new],
            'review_status' => $session->review_status === 'rejected' ? 'rejected' : 'pending',
        ]);
    }

    private function addPunch(AttendanceEvent $event, AttendanceSession $session, Employee $employee): bool
    {
        $at = BusinessTime::local($event->recorded_at);

        $day = $session->work_date->format('Y-m-d');

        // A forgotten Punch Out must not become a day of 20 hours, and a month with locked
        // payroll must not change. The event and the session keep the time for HR.
        if ($event->type === AttendanceEvent::OUT && array_intersect(['too_long', 'month_locked'], $session->flags ?? [])) {
            return false;
        }

        $counted = $event->source === AttendanceEvent::GPS;

        if ($event->type === AttendanceEvent::OUT) {
            // A Punch Out means nothing while its Punch In does not count.
            $counted = $counted && AttendancePunch::where('is_counted', true)
                ->whereIn('attendance_event_id', $session->events()->where('type', AttendanceEvent::IN)->pluck('id'))->exists();
        }

        AttendancePunch::create([
            'employee_id' => $employee->id,
            'machine_user_id' => $employee->employee_code,
            'punch_datetime' => $at->format('Y-m-d H:i:s'),
            'work_date' => $at->format('Y-m-d') === $day ? null : $day,
            'source' => $event->source,
            'attendance_event_id' => $event->id,
            'direction' => $event->type,
            'is_counted' => $counted,
        ]);

        return true;
    }
}
