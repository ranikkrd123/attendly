<?php

namespace Tests\Feature;

use App\Models\AttendanceDaily;
use App\Models\AttendanceEvent;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\PayrollService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\HrmsTestCase;

/** Punch In and Punch Out from a phone, and how they join the machine's punches. */
class GpsAttendanceTest extends HrmsTestCase
{
    private Employee $e;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = $this->employee('201');
        $this->hr = $this->user('hr');
    }

    private function gps(string $type, string $at, array $extra = [], ?Employee $employee = null): TestResponse
    {
        $this->at($at);

        return $this->as(($employee ?? $this->e)->user)->postJson("/api/attendance/punch/{$type}", [
            'latitude' => 12.9716, 'longitude' => 77.5946, 'accuracy' => 18.5,
            'captured_at' => now()->toIso8601String(), 'idempotency_key' => (string) Str::uuid(), ...$extra,
        ]);
    }

    private function noLocation(string $type, string $at, array $extra = []): TestResponse
    {
        $this->at($at);

        return $this->as($this->e->user)->postJson('/api/attendance/punch/without-location', [
            'type' => $type, 'location_problem' => 'denied', 'note' => 'Phone refuses the location',
            'captured_at' => now()->toIso8601String(), 'idempotency_key' => (string) Str::uuid(), ...$extra,
        ]);
    }

    private function review(string $decision, ?User $by = null, string $reason = 'Checked with the manager'): TestResponse
    {
        $id = AttendanceSession::latest('id')->value('id');

        return $this->as($by ?? $this->hr)->postJson("/api/attendance/gps/{$id}/review", ['decision' => $decision, 'reason' => $reason]);
    }

    private function importMachine(string ...$times): array
    {
        Storage::fake('local');
        $lines = implode("\n", array_map(fn ($t) => "201\t{$t}\t1\t0\t1\t0", $times));
        $id = $this->as($this->hr)->post('/api/attendance/imports/preview', ['file' => UploadedFile::fake()->createWithContent('1_attlog.dat', $lines)], ['Accept' => 'application/json'])->assertSuccessful()->json('import_id');

        return $this->postJson("/api/attendance/imports/{$id}/confirm")->assertOk()->json('summary');
    }

    private function assertDay(string $date, ?string $in, ?string $out, ?int $minutes, string $status = 'present'): void
    {
        $day = $this->day($this->e, $date);
        $this->assertSame([$in, $out, $minutes, $status, $in !== null && $out === null], [
            $day?->check_in?->format('H:i'), $day?->check_out?->format('H:i'), $day?->total_work_minutes, $day?->status, (bool) $day?->missing_checkout,
        ]);
    }

    public function test_punch_in_records_the_event_and_marks_the_day(): void
    {
        $this->gps('in', '2026-07-15 10:25', ['device' => 'app'])->assertCreated()
            ->assertJsonPath('data.open.started', '10:25')->assertJsonPath('data.open.review_status', 'none');

        $event = AttendanceEvent::sole();
        $this->assertSame([12.9716, 77.5946, 18.5, 'in', 'gps', 'app', '127.0.0.1'], [
            $event->latitude, $event->longitude, $event->accuracy_meters, $event->type, $event->source, $event->device, $event->ip_address,
        ]);
        $this->assertSame('2026-07-15 04:55:00', $event->recorded_at->format('Y-m-d H:i:s'));
        $this->assertNotNull($event->user_agent);
        $this->assertDay('2026-07-15', '10:25', null, null);

        $this->as($this->e->user)->getJson('/api/dashboard')->assertJsonPath('today_attendance.check_in', '10:25')
            ->assertJsonPath('today_attendance.missing_checkout', true);
    }

    public function test_punch_out_takes_its_own_location_and_uses_server_time_for_the_hours(): void
    {
        $this->gps('in', '2026-07-15 10:25')->assertCreated();
        // The phone's clock is wrong by hours; the hours worked must not follow it.
        $this->gps('out', '2026-07-15 18:40', ['latitude' => 13.0, 'longitude' => 77.7, 'accuracy' => 30, 'captured_at' => '2026-07-15T23:59:00+05:30'])
            ->assertCreated()->assertJsonPath('data.open', null)->assertJsonPath('data.sessions.0.worked_minutes', 495);

        $session = AttendanceSession::sole();
        $this->assertSame(['closed', null, 495], [$session->status, $session->active_key, $session->worked_minutes]);
        $this->assertSame([12.9716, 13.0], $session->events->pluck('latitude')->all());
        $this->assertContains('clock_difference', $session->flags);
        $this->assertDay('2026-07-15', '10:25', '18:40', 495);
    }

    public function test_a_second_punch_in_and_a_punch_out_without_a_session_are_refused(): void
    {
        $this->gps('out', '2026-07-15 10:00')->assertConflict();
        $this->gps('in', '2026-07-15 10:25')->assertCreated();
        $this->gps('in', '2026-07-15 10:30')->assertConflict();
        $this->gps('out', '2026-07-15 18:30')->assertCreated();
        $this->gps('out', '2026-07-15 18:31')->assertConflict();

        $this->assertSame([1, 2, 2], [AttendanceSession::count(), AttendanceEvent::count(), AttendancePunch::count()]);
    }

    public function test_the_database_itself_refuses_a_second_open_session(): void
    {
        $this->gps('in', '2026-07-15 10:25')->assertCreated();

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        AttendanceSession::create(['employee_id' => $this->e->id, 'work_date' => '2026-07-15', 'status' => 'open', 'active_key' => $this->e->id]);
    }

    public function test_a_repeated_request_is_answered_without_recording_it_again(): void
    {
        $key = ['idempotency_key' => (string) Str::uuid()];
        $this->gps('in', '2026-07-15 10:25', $key)->assertCreated();
        // The phone did not get the reply and sends it again later.
        $this->gps('in', '2026-07-15 10:40', $key)->assertOk()->assertJsonPath('data.open.started', '10:25');
        $this->gps('out', '2026-07-15 18:30', $key)->assertUnprocessable();
        $this->assertSame([1, 1], [AttendanceEvent::count(), AttendancePunch::count()]);

        // Another person's key is separate.
        $this->gps('in', '2026-07-15 10:41', $key, $this->employee('202'))->assertCreated();
    }

    public function test_invalid_or_missing_location_is_refused_and_records_nothing(): void
    {
        foreach ([
            ['latitude' => 91], ['latitude' => -91], ['longitude' => 181], ['longitude' => 'abc'], ['latitude' => null], ['longitude' => null],
            ['accuracy' => null], ['accuracy' => 0], ['accuracy' => -5], ['captured_at' => null], ['captured_at' => 'soon'],
            ['idempotency_key' => null], ['idempotency_key' => 'x'],
        ] as $wrong) {
            $this->gps('in', '2026-07-15 10:25', $wrong)->assertUnprocessable()->assertJsonValidationErrors(array_key_first($wrong));
        }

        $this->assertSame([0, 0, 0, 0], [AttendanceSession::count(), AttendanceEvent::count(), AttendancePunch::count(), AttendanceDaily::count()]);
    }

    public function test_an_employee_id_or_a_time_in_the_request_changes_nothing(): void
    {
        $other = $this->employee('202');
        $this->gps('in', '2026-07-15 10:25', ['employee_id' => $other->id, 'user_id' => $other->user_id, 'recorded_at' => '2026-07-01 09:00', 'work_date' => '2026-07-01', 'source' => 'import'])->assertCreated();

        $event = AttendanceEvent::sole();
        $this->assertSame([$this->e->id, $this->e->user_id, 'gps'], [$event->employee_id, $event->user_id, $event->source]);
        $this->assertSame('2026-07-15', $event->session->work_date->format('Y-m-d'));
        $this->assertNull($this->day($other, '2026-07-15'));

        // One person's session does not let another punch out of it.
        $this->gps('out', '2026-07-15 11:00', ['employee_id' => $this->e->id], $other)->assertConflict();
        $this->as($other->user)->getJson('/api/attendance/punch')->assertJsonPath('data.open', null)->assertJsonPath('data.sessions', []);
        $this->as($other->user)->getJson('/api/attendance/my/2026-07-15')->assertJsonPath('data.sessions', []);
    }

    public function test_only_current_employees_can_punch(): void
    {
        $this->postJson('/api/attendance/punch/in', [])->assertUnauthorized();
        $this->as($this->hr)->getJson('/api/attendance/punch')->assertNotFound();

        $this->e->update(['joining_date' => '2026-08-01']);
        $this->gps('in', '2026-07-15 10:25')->assertUnprocessable();
        $this->e->update(['joining_date' => '2025-01-01', 'exit_date' => '2026-07-14']);
        $this->gps('in', '2026-07-15 10:26')->assertUnprocessable();
        $this->assertSame(0, AttendanceEvent::count());
    }

    public function test_locations_are_for_hr_only(): void
    {
        $lead = $this->employee('301', [], 'manager');
        $this->e->update(['manager_id' => $lead->id]);
        $this->gps('in', '2026-07-15 10:25')->assertCreated();

        foreach ([$this->e->user, $lead->user, $this->user('team_lead'), $this->user('payroll_admin')] as $user) {
            $this->as($user)->getJson('/api/attendance/gps')->assertForbidden();
            $this->review('approved', $user)->assertForbidden();
        }

        $this->as($this->hr)->getJson('/api/attendance/gps')->assertOk()->assertJsonPath('data.0.events.0.latitude', 12.9716)->assertJsonPath('data.0.events.0.accuracy', 18.5);
        // The team view shows the times but never the place.
        $daily = $this->day($this->e, '2026-07-15');
        $this->assertStringNotContainsString('12.97', $this->as($lead->user)->getJson("/api/attendance/daily/{$daily->id}")->assertOk()->getContent());
    }

    public function test_without_a_location_nothing_counts_until_hr_accepts_it(): void
    {
        foreach (['denied', 'unavailable', 'timeout', 'unsupported'] as $i => $problem) {
            $person = $this->employee("40{$i}");
            $this->at('2026-07-15 10:00');
            $this->as($person->user)->postJson('/api/attendance/punch/without-location', [
                'type' => 'in', 'location_problem' => $problem, 'note' => 'No location here',
                'captured_at' => now()->toIso8601String(), 'idempotency_key' => (string) Str::uuid(),
            ])->assertCreated();
            $this->assertNull($this->day($person, '2026-07-15'), $problem);
        }

        $this->noLocation('in', '2026-07-15 10:20')->assertCreated()->assertJsonPath('data.open.review_status', 'pending');
        $this->assertNull(AttendanceEvent::latest('id')->first()->latitude);
        $this->assertSame(5, Notification::where('user_id', $this->hr->id)->where('title', 'Punch without a location')->count());

        // A located Punch Out does not make the unproven Punch In count.
        $this->gps('out', '2026-07-15 18:30')->assertCreated();
        $this->assertNull($this->day($this->e, '2026-07-15'));

        $this->review('approved')->assertOk();
        $this->assertDay('2026-07-15', '10:20', '18:30', 490);
        $this->assertSame(1, Notification::where('user_id', $this->e->user_id)->where('title', 'Attendance accepted')->count());
        $this->review('approved')->assertConflict();
    }

    public function test_a_request_without_location_needs_a_reason_and_a_known_problem(): void
    {
        $this->noLocation('in', '2026-07-15 10:20', ['note' => ''])->assertJsonValidationErrors('note');
        $this->noLocation('in', '2026-07-15 10:20', ['location_problem' => 'forgot'])->assertJsonValidationErrors('location_problem');
        $this->noLocation('sideways', '2026-07-15 10:20')->assertJsonValidationErrors('type');
        $this->noLocation('out', '2026-07-15 10:20')->assertConflict();
        $this->assertSame(0, AttendanceEvent::count());
    }

    public function test_hr_can_refuse_only_the_punch_out_that_had_no_location(): void
    {
        $this->gps('in', '2026-07-15 10:20')->assertCreated();
        $this->noLocation('out', '2026-07-15 18:30')->assertCreated();
        $this->assertDay('2026-07-15', '10:20', null, null);

        $this->review('partial')->assertOk();
        $this->assertDay('2026-07-15', '10:20', null, null);
        $this->review('approved')->assertOk();
        $this->assertDay('2026-07-15', '10:20', '18:30', 490);

        $this->gps('in', '2026-07-16 10:20')->assertCreated();
        $this->review('partial')->assertUnprocessable();
    }

    public function test_refusing_a_session_undoes_the_day_and_keeps_the_events(): void
    {
        $this->gps('in', '2026-07-15 10:20')->assertCreated();
        $this->gps('out', '2026-07-15 18:30')->assertCreated();
        $events = AttendanceEvent::all()->toArray();

        $this->review('rejected', reason: '')->assertJsonValidationErrors('reason');
        $this->review('rejected', reason: 'Was not working')->assertOk();

        $this->assertDay('2026-07-15', null, null, null, 'absent');
        $this->assertSame($events, AttendanceEvent::all()->toArray());
        $this->assertSame(2, AttendancePunch::where('is_counted', false)->count());

        $entry = AuditLog::where('action', 'attendance.gps_rejected')->sole();
        $this->assertSame([$this->hr->id, 'Was not working', $this->e->id], [$entry->actor_id, $entry->reason, $entry->employee_id]);
        $this->assertSame(['none', 'rejected'], [$entry->old_values['review_status'], $entry->new_values['review_status']]);

        // On a weekly off, the day must go back to a weekly off, not to an unpaid absence.
        $this->gps('in', '2026-07-18 10:20')->assertCreated();
        $this->review('rejected')->assertOk();
        $this->assertSame('weekly_off', $this->day($this->e, '2026-07-18')->status);
    }

    public function test_nobody_reviews_their_own_attendance(): void
    {
        $hrPerson = $this->employee('501', [], 'hr');
        $this->gps('in', '2026-07-15 10:20', [], $hrPerson)->assertCreated();

        $this->review('approved', $hrPerson->user)->assertForbidden();
        $this->review('approved')->assertOk();
    }

    public function test_events_cannot_be_changed_or_deleted(): void
    {
        $this->gps('in', '2026-07-15 10:20')->assertCreated();
        $event = AttendanceEvent::sole();

        foreach ([fn () => $event->update(['latitude' => 1]), fn () => $event->delete()] as $change) {
            try {
                $change();
                $this->fail('The event was changed.');
            } catch (\LogicException) {
                $this->assertSame(12.9716, AttendanceEvent::sole()->latitude);
            }
        }
    }

    public function test_a_correction_needs_a_reason_and_leaves_the_punches_alone(): void
    {
        $this->gps('in', '2026-07-15 10:20')->assertCreated();
        $id = $this->day($this->e, '2026-07-15')->id;
        $before = [AttendanceEvent::all()->toArray(), AttendancePunch::all()->toArray()];
        $body = ['status' => 'present', 'check_in' => '10:20', 'check_out' => '18:30'];

        $this->as($this->hr)->putJson("/api/attendance/daily/{$id}", $body)->assertJsonValidationErrors('remarks');
        $this->putJson("/api/attendance/daily/{$id}", $body + ['remarks' => 'Phone battery died'])->assertOk();

        $this->assertDay('2026-07-15', '10:20', '18:30', 490);
        $this->assertSame($before, [AttendanceEvent::all()->toArray(), AttendancePunch::all()->toArray()]);
        $entry = AuditLog::where('action', 'attendance.corrected')->sole();
        $this->assertSame([$this->hr->id, 'Phone battery died'], [$entry->actor_id, $entry->reason]);

        // A later punch is kept but does not overwrite what HR decided.
        $this->gps('out', '2026-07-15 21:00')->assertCreated();
        $this->assertDay('2026-07-15', '10:20', '18:30', 490);
    }

    public function test_machine_and_phone_punches_share_one_day(): void
    {
        $this->gps('in', '2026-07-15 10:40')->assertCreated();
        $this->gps('out', '2026-07-15 17:00')->assertCreated();
        $this->at('2026-07-16 09:00');
        $this->assertSame(2, $this->importMachine('2026-07-15 10:20:00', '2026-07-15 18:45:00')['imported']);

        $this->assertDay('2026-07-15', '10:20', '18:45', 505);
        $this->assertSame(1, AttendanceDaily::where('employee_id', $this->e->id)->count());
        $this->as($this->hr)->getJson('/api/attendance/gps')->assertJsonPath('data.0.machine_punches', ['10:20', '18:45']);
        $this->as($this->e->user)->getJson('/api/attendance/my/2026-07-15')
            ->assertJsonPath('data.punches.*.source', ['Biometric machine', 'Phone (GPS)', 'Phone (GPS)', 'Biometric machine']);
    }

    public function test_a_phone_punch_never_hides_a_machine_punch(): void
    {
        $this->gps('in', '2026-07-15 10:30:00')->assertCreated();
        $this->at('2026-07-15 20:00');

        // Same second on the machine: the import must still store it.
        $summary = $this->importMachine('2026-07-15 10:30:00', '2026-07-15 18:30:00');
        $this->assertSame([2, 0], [$summary['imported'], $summary['duplicates']]);
        $this->assertSame(2, AttendancePunch::where('source', 'import')->count());
        $this->assertDay('2026-07-15', '10:30', '18:30', 480);
        $this->assertSame(0, $this->importMachine('2026-07-15 10:30:00', '2026-07-15 18:30:00')['imported']);
    }

    public function test_arriving_with_both_phone_and_machine_is_not_a_departure(): void
    {
        $this->at('2026-07-15 10:31');
        $this->importMachine('2026-07-15 10:29:40');
        $this->gps('in', '2026-07-15 10:30:10')->assertCreated();
        $this->assertDay('2026-07-15', '10:29', null, null);

        // Minutes apart, the phone's Punch In still cannot be a check-out.
        $this->at('2026-07-16 10:31');
        $this->importMachine('2026-07-16 10:20:00');
        $this->gps('in', '2026-07-16 10:35:00')->assertCreated();
        $this->assertDay('2026-07-16', '10:20', null, null);
    }

    public function test_a_phone_punch_in_after_machine_punches_reopens_the_day(): void
    {
        $this->at('2026-07-15 13:30');
        $this->importMachine('2026-07-15 10:20:00', '2026-07-15 13:00:00');
        $this->gps('in', '2026-07-15 14:00')->assertCreated();
        $this->assertDay('2026-07-15', '10:20', null, null);
        $this->gps('out', '2026-07-15 19:00')->assertCreated();
        $this->assertDay('2026-07-15', '10:20', '19:00', 520);
    }

    public function test_several_sessions_in_a_day_follow_the_first_in_last_out_rule(): void
    {
        foreach ([['in', '10:20'], ['out', '13:00'], ['in', '14:00'], ['out', '18:20']] as [$type, $time]) {
            $this->gps($type, "2026-07-15 {$time}")->assertCreated();
        }

        $this->assertSame([160, 260], AttendanceSession::pluck('worked_minutes')->all());
        $this->assertDay('2026-07-15', '10:20', '18:20', 480);
    }

    public function test_a_punch_out_after_midnight_counts_for_the_day_the_session_started(): void
    {
        $this->gps('in', '2026-07-15 22:00')->assertCreated();
        $this->at('2026-07-16 05:00');
        $this->as($this->e->user)->getJson('/api/attendance/punch')->assertJsonPath('data.open.status', 'open')->assertJsonPath('data.sessions.0.is_open', true);
        $this->gps('out', '2026-07-16 06:00')->assertCreated()->assertJsonPath('data.sessions.0.ended', '06:00');

        $session = AttendanceSession::sole();
        $this->assertSame([480, ['crossed_midnight'], 'pending'], [$session->worked_minutes, $session->flags, $session->review_status]);
        $this->assertDay('2026-07-15', '22:00', '06:00', 480);
        $this->assertSame('2026-07-16', $this->day($this->e, '2026-07-15')->check_out->format('Y-m-d'));
        $this->assertNull($this->day($this->e, '2026-07-16'));

        // The next night is a day of its own.
        $this->gps('in', '2026-07-16 22:10')->assertCreated();
        $this->gps('out', '2026-07-17 06:00')->assertCreated();
        $this->assertDay('2026-07-15', '22:00', '06:00', 480);
        $this->assertDay('2026-07-16', '22:10', '06:00', 470);
        $this->assertNull($this->day($this->e, '2026-07-17'));

        $this->as($this->e->user)->getJson('/api/attendance/my/2026-07-16')->assertJsonPath('data.punches.*.time', ['22:10', '06:00'])->assertJsonPath('data.punches.*.next_day', [false, true]);
        $this->getJson('/api/attendance/my/2026-07-17')->assertJsonPath('data.punches', []);
        $this->getJson('/api/attendance/my?month=7&year=2026')->assertJsonPath('employee.days.16.check_out_next_day', true)->assertJsonPath('employee.days.16.check_in_next_day', false);
    }

    public function test_a_session_of_sixteen_hours_counts_and_a_longer_one_is_a_forgotten_punch_out(): void
    {
        $this->gps('in', '2026-07-14 18:00:00')->assertCreated();
        $this->gps('out', '2026-07-15 10:00:00')->assertCreated();
        $this->assertDay('2026-07-14', '18:00', '10:00', 960);

        $this->gps('in', '2026-07-15 18:00:00')->assertCreated();
        $this->gps('out', '2026-07-16 10:00:01')->assertCreated()->assertJsonPath('message', 'Punch Out recorded, but too long after your Punch In to count. HR will check the day.');

        $session = AttendanceSession::latest('id')->first();
        $this->assertSame(['closed', 960, ['crossed_midnight', 'too_long'], 'pending'], [$session->status, $session->worked_minutes, $session->flags, $session->review_status]);
        $this->assertSame(2, $session->events()->count());
        $this->assertDay('2026-07-15', '18:00', null, null);
        $this->assertNull($this->day($this->e, '2026-07-16'));
    }

    public function test_a_night_shift_belongs_to_the_evening_it_began(): void
    {
        $night = Shift::create(['name' => 'Night', 'code' => 'NIGHT', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'grace_minutes' => 15]);
        $this->e->update(['shift_id' => $night->id]);

        // A break after midnight, and a first arrival after midnight.
        foreach ([['in', '14 22:05'], ['out', '15 01:00'], ['in', '15 02:00'], ['out', '15 06:05'], ['in', '16 00:30'], ['out', '16 06:00']] as [$type, $time]) {
            $this->gps($type, "2026-07-{$time}")->assertCreated();
        }

        $this->assertDay('2026-07-14', '22:05', '06:05', 480);
        $this->assertDay('2026-07-15', '00:30', '06:00', 330);
        $this->assertSame([0, 135], [(int) $this->day($this->e, '2026-07-14')->late_minutes, (int) $this->day($this->e, '2026-07-15')->late_minutes]);
        $this->assertNull($this->day($this->e, '2026-07-16'));
        $this->assertSame([[]], AttendanceSession::pluck('flags')->unique()->values()->all());
    }

    public function test_refusing_an_overnight_session_clears_only_its_own_day(): void
    {
        $this->gps('in', '2026-07-15 22:00')->assertCreated();
        $this->noLocation('out', '2026-07-16 06:00')->assertCreated();
        $this->assertDay('2026-07-15', '22:00', null, null);
        $this->review('approved')->assertOk();
        $this->assertDay('2026-07-15', '22:00', '06:00', 480);
        $this->review('rejected')->assertOk();
        $this->assertDay('2026-07-15', null, null, null, 'absent');
        $this->assertNull($this->day($this->e, '2026-07-16'));
    }

    public function test_an_overnight_punch_out_does_not_change_a_month_with_locked_payroll(): void
    {
        $this->salary($this->e);
        $this->gps('in', '2026-06-30 22:00')->assertCreated();
        $this->at('2026-07-01 02:00');
        $this->lockedPayroll(6, 2026);
        $before = [DB::table('payslips')->get()->toJson(), DB::table('attendance_daily')->get()->toJson(), DB::table('attendance_punches')->get()->toJson()];

        $this->gps('out', '2026-07-01 06:00')->assertCreated();
        $this->assertSame($before, [DB::table('payslips')->get()->toJson(), DB::table('attendance_daily')->get()->toJson(), DB::table('attendance_punches')->get()->toJson()]);
        $session = AttendanceSession::sole();
        $this->assertSame([480, ['crossed_midnight', 'month_locked'], 'pending'], [$session->worked_minutes, $session->flags, $session->review_status]);
    }

    public function test_hr_can_correct_a_day_that_ended_after_midnight(): void
    {
        $this->gps('in', '2026-07-14 22:00')->assertCreated();
        $id = $this->day($this->e, '2026-07-14')->id;
        $this->at('2026-07-15 12:00');
        $fix = fn (array $body, ?int $day = null) => $this->as($this->hr)->putJson('/api/attendance/daily/'.($day ?? $id), $body + ['status' => 'present', 'remarks' => 'Forgot to punch out']);

        $fix(['check_in' => '22:00', 'check_out' => '06:00'])->assertJsonValidationErrors('check_out');
        $fix(['check_in' => '09:00', 'check_out' => '09:00', 'check_out_next_day' => true])->assertJsonValidationErrors('check_out');
        $fix(['check_in' => '22:00', 'check_out' => '06:00', 'check_out_next_day' => true])->assertOk();
        $this->assertDay('2026-07-14', '22:00', '06:00', 480);
        $this->assertSame('2026-07-15 06:00', $this->day($this->e, '2026-07-14')->check_out->format('Y-m-d H:i'));
        $this->assertNull($this->day($this->e, '2026-07-15'));

        $today = $this->postJson('/api/attendance/daily/ensure', ['employee_id' => $this->e->id, 'date' => '2026-07-15'])->json('data.id');
        $fix(['check_in' => '22:00', 'check_out' => '06:00', 'check_out_next_day' => true], $today)->assertJsonValidationErrors('check_out');
    }

    public function test_a_forgotten_punch_out_is_shown_to_hr_and_does_not_block_the_next_day(): void
    {
        $this->gps('in', '2026-07-15 10:20')->assertCreated();
        $this->at('2026-07-16 10:00');
        $this->as($this->hr)->getJson('/api/attendance/gps?attention=1')->assertJsonPath('data.0.status', 'incomplete')->assertJsonPath('needs_attention', 1);

        $this->gps('in', '2026-07-16 10:20')->assertCreated();
        $old = AttendanceSession::orderBy('id')->first();
        $this->assertSame(['incomplete', null, null, ['no_punch_out']], [$old->status, $old->ended_at, $old->worked_minutes, $old->flags]);
        $this->assertDay('2026-07-15', '10:20', null, null);
        $this->assertDay('2026-07-16', '10:20', null, null);
    }

    public function test_leave_stays_leave_and_hr_is_told(): void
    {
        $this->setBalance($this->e, 5);
        $this->applyLeave($this->e, '2026-07-15', '2026-07-15')->assertCreated();
        $this->as($this->hr)->putJson('/api/leave/requests/'.LeaveRequest::sole()->id.'/approve')->assertOk();

        $this->gps('in', '2026-07-15 10:20')->assertCreated()->assertJsonPath('data.open.flags', ['on_leave']);
        $this->assertSame('leave', $this->day($this->e, '2026-07-15')->status);
        $this->review('rejected')->assertOk();
        $day = $this->day($this->e, '2026-07-15');
        $this->assertSame(['leave', null, 1.0], [$day->status, $day->check_in, $this->used($this->e)]);
    }

    public function test_poor_accuracy_counts_and_is_flagged(): void
    {
        $this->gps('in', '2026-07-15 10:20', ['accuracy' => 1500])->assertCreated()->assertJsonPath('data.open.flags', ['low_accuracy']);
        $this->assertDay('2026-07-15', '10:20', null, null);
    }

    public function test_locked_payroll_stops_every_change(): void
    {
        $this->salary($this->e);
        $this->gps('in', '2026-06-30 10:20')->assertCreated();
        $this->gps('out', '2026-06-30 18:30')->assertCreated();
        $this->at('2026-07-15 12:00');
        $this->lockedPayroll(6, 2026);
        $state = fn () => [DB::table('payslips')->get()->toJson(), DB::table('attendance_daily')->get()->toJson(), DB::table('attendance_punches')->get()->toJson()];
        $before = $state();

        $this->review('rejected')->assertUnprocessable();
        $this->assertSame($before, $state());
        $this->assertSame('none', AttendanceSession::sole()->review_status);
    }

    public function test_an_old_open_session_can_be_closed_after_its_month_is_locked_without_changing_that_month(): void
    {
        $this->salary($this->e);
        $this->gps('in', '2026-06-30 10:20')->assertCreated();
        $this->at('2026-07-15 12:00');
        $this->lockedPayroll(6, 2026);
        $before = [DB::table('payslips')->get()->toJson(), DB::table('attendance_daily')->get()->toJson()];

        $this->gps('out', '2026-07-15 12:10')->assertCreated();
        $this->gps('in', '2026-07-15 12:20')->assertCreated();
        $this->assertSame($before[0], DB::table('payslips')->get()->toJson());
        $this->assertSame($before[1], DB::table('attendance_daily')->where('attendance_date', '<', '2026-07-01')->get()->toJson());
    }

    public function test_payroll_counts_a_phone_day_like_a_machine_day(): void
    {
        $other = $this->employee('202');
        foreach ([$this->e, $other] as $person) {
            $this->salary($person);
        }
        $this->gps('in', '2026-07-14 10:20')->assertCreated();
        $this->gps('out', '2026-07-14 18:30')->assertCreated();
        $this->punch($other, '2026-07-14 10:20:00', '2026-07-14 18:30:00');
        app(AttendanceService::class)->rebuildDaily($other->id, '2026-07-14');

        $payroll = app(PayrollService::class);
        $this->assertSame($payroll->attendanceBreakdown($other, 7, 2026), $payroll->attendanceBreakdown($this->e, 7, 2026));
    }

    public function test_hr_can_filter_the_list(): void
    {
        $other = $this->employee('202');
        $this->gps('in', '2026-07-14 10:20')->assertCreated();
        $this->gps('out', '2026-07-14 18:20')->assertCreated();
        $this->gps('in', '2026-07-15 10:20', [], $other)->assertCreated();

        $list = fn (string $query) => $this->as($this->hr)->getJson("/api/attendance/gps?{$query}")->assertOk()->json('data.*.employee.code');
        $this->assertSame(['202', '201'], $list(''));
        $this->assertSame(['201'], $list('employee_id='.$this->e->id));
        $this->assertSame(['202'], $list('from=2026-07-15&to=2026-07-15'));
        $this->assertSame([], $list('attention=1'));
        $this->getJson('/api/attendance/gps?from=2026-07-15&to=2026-07-01')->assertUnprocessable();
    }

    public function test_signing_in_and_out_does_not_touch_attendance(): void
    {
        $this->gps('in', '2026-07-15 10:20')->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(self::BROWSER)->postJson('/api/auth/login', ['email' => $this->e->user->email, 'password' => self::PASSWORD])->assertOk();
        $this->withHeaders(self::BROWSER)->postJson('/api/auth/logout')->assertSuccessful();

        $this->assertSame(['open', 1], [AttendanceSession::sole()->status, AttendanceEvent::count()]);
    }
}
