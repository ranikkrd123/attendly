<?php

namespace Tests\Feature;

use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Payslip;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\PayrollService;
use App\Support\BusinessTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\HrmsTestCase;

class AttendanceTest extends HrmsTestCase
{
    private Employee $e;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = $this->employee('101');
        $this->hr = $this->user('hr');
    }

    private function correct(string $date, array $body)
    {
        $id = $this->as($this->hr)->postJson('/api/attendance/daily/ensure', ['employee_id' => $this->e->id, 'date' => $date])->assertOk()->json('data.id');

        return $this->as($this->hr)->putJson("/api/attendance/daily/{$id}", $body + ['remarks' => 'Checked with the employee']);
    }

    private function import(array $punches): array
    {
        Storage::fake('local');
        $lines = implode("\r\n", array_map(fn ($p) => "101\t{$p}\t1\t0\t1\t0", $punches));
        $id = $this->as($this->hr)->post('/api/attendance/imports/preview', ['file' => UploadedFile::fake()->createWithContent('1_attlog.dat', $lines)], ['Accept' => 'application/json'])->assertSuccessful()->json('import_id');

        return [$id, $this->as($this->hr)->postJson("/api/attendance/imports/{$id}/confirm")];
    }

    public function test_locked_months_cannot_change_in_any_way(): void
    {
        $this->salary($this->e);
        $this->present($this->e, '2026-06-01', '2026-06-29');
        $holiday = Holiday::create(['name' => 'H', 'date' => '2026-06-30', 'type' => 'national']);
        $day = $this->day($this->e, '2026-06-10');
        $this->lockedPayroll(6, 2026);
        $state = fn () => [Payslip::first()->getAttributes(), AttendanceDaily::orderBy('id')->get()->map->getAttributes()->all(), Holiday::all()->map->getAttributes()->all()];
        $before = $state();

        $this->as($this->hr);
        $this->putJson("/api/attendance/daily/{$day->id}", ['status' => 'absent'])->assertUnprocessable();
        $this->postJson('/api/attendance/daily/ensure', ['employee_id' => $this->e->id, 'date' => '2026-06-30'])->assertUnprocessable();
        $this->postJson('/api/holidays', ['name' => 'New', 'date' => '2026-06-05', 'type' => 'national'])->assertUnprocessable();
        $this->putJson("/api/holidays/{$holiday->id}", ['name' => 'H', 'date' => '2026-07-30', 'type' => 'national'])->assertUnprocessable();
        $this->deleteJson("/api/holidays/{$holiday->id}")->assertUnprocessable();
        // The same applies to a Super Admin.
        $this->as($this->user('super_admin'))->putJson("/api/attendance/daily/{$day->id}", ['status' => 'absent'])->assertUnprocessable();

        $this->assertSame($before, $state());
    }

    public function test_import_skips_locked_months_and_keeps_the_rest(): void
    {
        $this->salary($this->e);
        $this->lockedPayroll(6, 2026);

        [$id, $reply] = $this->import(['2026-06-30 09:00:00', '2026-06-30 18:00:00', '2026-07-01 09:00:00', '2026-07-01 18:00:00']);
        $reply->assertOk()->assertJsonPath('summary.skipped_locked', 2);

        $this->assertSame(2, AttendancePunch::count());
        $this->assertNull($this->day($this->e, '2026-06-30'));
        $day = $this->day($this->e, '2026-07-01');
        // Punch times are the machine's local time and come back unchanged.
        $this->assertSame(['present', '09:00', '18:00'], [$day->status, $day->check_in->format('H:i'), $day->check_out->format('H:i')]);

        $this->as($this->hr)->postJson("/api/attendance/imports/{$id}/confirm")->assertUnprocessable();
        $this->import(['2026-07-01 09:00:00', '2026-07-01 18:00:00'])[1]->assertOk();
        $this->assertSame(2, AttendancePunch::count());
    }

    public function test_import_does_not_overwrite_a_correction(): void
    {
        $this->correct('2026-07-01', ['status' => 'wfh', 'remarks' => 'Agreed'])->assertOk();
        $this->import(['2026-07-01 09:00:00', '2026-07-01 18:00:00'])[1]->assertOk();

        $this->assertSame('wfh', $this->day($this->e, '2026-07-01')->status);
    }

    public function test_corrections_recalculate_late_minutes_and_are_audited(): void
    {
        $this->e->shift->update(['start_time' => '09:00:00', 'grace_minutes' => 15]);
        $this->correct('2026-07-01', ['status' => 'present', 'check_in' => '10:30', 'check_out' => '18:00'])->assertOk();
        $this->assertSame(75, (int) $this->day($this->e, '2026-07-01')->late_minutes);

        $this->correct('2026-07-01', ['status' => 'present', 'check_in' => '09:00', 'check_out' => '18:00', 'remarks' => 'Machine clock was wrong'])->assertOk();
        $day = $this->day($this->e, '2026-07-01');
        $this->assertSame([0, 540], [(int) $day->late_minutes, (int) $day->total_work_minutes]);

        $log = AuditLog::where('action', 'attendance.corrected')->latest('id')->first();
        $this->assertSame([75, 0, 'Machine clock was wrong', $this->hr->id], [$log->old_values['late_minutes'], $log->new_values['late_minutes'], $log->reason, $log->actor_id]);
        $this->correct('2026-07-01', ['status' => 'present', 'check_in' => '18:00', 'check_out' => '09:00'])->assertUnprocessable();
    }

    public function test_opening_a_day_does_not_turn_an_off_day_into_an_absence(): void
    {
        Holiday::create(['name' => 'H', 'date' => '2026-07-06', 'type' => 'national']);
        $open = fn ($date) => $this->as($this->hr)->postJson('/api/attendance/daily/ensure', ['employee_id' => $this->e->id, 'date' => $date]);

        foreach (['2026-07-04' => 'weekly_off', '2026-07-06' => 'holiday', '2026-07-07' => 'absent'] as $date => $status) {
            $open($date)->assertOk();
            $this->assertSame($status, $this->day($this->e, $date)->status);
        }

        $open('2026-07-16')->assertUnprocessable();
        $open('2024-12-31')->assertUnprocessable();
    }

    public function test_the_company_date_is_indian_time_and_timestamps_are_utc(): void
    {
        // 02:00 on 1 July in India is still 30 June in UTC.
        $this->at('2026-07-01 02:00');
        $this->assertSame('2026-07-01', BusinessTime::todayString());
        $this->assertSame('UTC', config('app.timezone'));

        $this->correct('2026-07-01', ['status' => 'present', 'check_in' => '01:30'])->assertOk();
        $this->assertSame('2026-06-30 20:30:00', $this->day($this->e, '2026-07-01')->getRawOriginal('created_at'));
        $this->assertSame('2026-07-01 01:30:00', $this->day($this->e, '2026-07-01')->getRawOriginal('check_in'));

        $day = collect($this->as($this->e->user)->getJson('/api/attendance/my?month=7&year=2026')->assertOk()->json('employee.days'));
        $this->assertSame('01:30', $day['1']['check_in']);
    }

    public function test_attendance_times_are_sent_without_a_zone(): void
    {
        $this->correct('2026-07-01', ['status' => 'present', 'check_in' => '09:00', 'check_out' => '18:00'])->assertOk();
        $json = $this->day($this->e, '2026-07-01')->toArray();

        $this->assertStringContainsString('09:00:00', $json['check_in']);
        $this->assertStringEndsNotWith('Z', $json['check_in']);
    }

    public function test_the_sheet_marks_days_outside_employment(): void
    {
        $this->e->update(['joining_date' => '2026-07-08']);
        $this->as($this->hr);
        $days = $this->getJson('/api/attendance/sheet?month=7&year=2026')->assertOk()->json('employees.0.days');

        $this->assertSame(['not_employed', 'absent', 'pending', null], [$days['7']['status'], $days['8']['status'], $days['15']['status'], $days['16']['status']]);
        $this->get('/api/attendance/export?month=7&year=2026')->assertOk();
    }

    private function demoPunch(string ...$times): void
    {
        foreach ($times as $time) {
            AttendancePunch::create(['employee_id' => $this->e->id, 'machine_user_id' => '101', 'punch_datetime' => $time, 'source' => 'seed']);
        }
    }

    private function rebuild(string ...$dates): void
    {
        foreach ($dates as $date) {
            app(AttendanceService::class)->rebuildDaily($this->e->id, $date);
        }
    }

    /** Everything stored about attendance, without the time a row was last touched. */
    private function stored(string $table): string
    {
        return DB::table($table)->orderBy('id')->get()->map(fn ($r) => collect((array) $r)->except('updated_at'))->toJson();
    }

    public function test_demo_punches_stop_counting_everywhere_and_can_be_restored_exactly(): void
    {
        $this->salary($this->e);
        // 1 July demo only. 2 July both. 3 July real. 6 July demo only, corrected by HR.
        $this->demoPunch('2026-07-01 10:30:00', '2026-07-01 18:30:00', '2026-07-02 08:00:00', '2026-07-06 10:30:00');
        $this->punch($this->e, '2026-07-02 11:30:00', '2026-07-02 18:30:00', '2026-07-03 10:30:00', '2026-07-03 18:30:00');
        $this->rebuild('2026-07-01', '2026-07-02', '2026-07-03', '2026-07-06');
        $this->correct('2026-07-06', ['status' => 'wfh', 'check_in' => '10:00', 'check_out' => '18:00'])->assertOk();
        $lop = fn () => app(PayrollService::class)->buildPayslipData($this->e->fresh(), 7, 2026)['lop_days'];
        $report = fn () => $this->as($this->hr)->getJson('/api/reports/attendance?month=7&year=2026')->assertOk()->json();
        $sheet = fn () => $this->as($this->hr)->getJson('/api/attendance/sheet?month=7&year=2026')->assertOk()->json('employees.0.days');
        $daily = $this->stored('attendance_daily');
        $punches = DB::table('attendance_punches')->orderBy('id')->get()->toJson();
        $before = ['lop' => $lop(), 'present' => $report()['summary']['total_present']];

        $this->artisan('hrms:demo-attendance exclude')->assertFailed(); // no reason given
        $this->artisan('hrms:demo-attendance exclude --reason="Owner approved"')->assertSuccessful();
        $this->artisan('hrms:demo-attendance exclude --reason="Again"')->assertSuccessful();

        $days = $sheet();
        $this->assertSame('absent', $days[1]['status']);
        $this->assertSame(['present', '11:30'], [$days[2]['status'], $days[2]['check_in']]); // only the real punches
        $this->assertSame(['present', '10:30'], [$days[3]['status'], $days[3]['check_in']]);
        $this->assertSame('wfh', $days[6]['status']); // HR's decision stands
        $this->assertEquals($before['lop'] + 1, $lop());
        $this->assertEquals($before['present'] - 1, $report()['summary']['total_present']);
        $this->assertSame(1, $report()['demo_days_excluded']);
        $this->as($this->hr)->get('/api/reports/attendance/pdf?month=7&year=2026')->assertOk();
        $this->assertSame($punches, DB::table('attendance_punches')->orderBy('id')->get()->toJson());

        $this->artisan('hrms:demo-attendance restore --reason="Undo"')->assertSuccessful();
        $this->assertSame($daily, $this->stored('attendance_daily'));
        $this->assertEquals($before['lop'], $lop());
        $this->assertSame(['attendance.demo_excluded', 'attendance.demo_restored'], AuditLog::where('action', 'like', 'attendance.demo%')->orderBy('id')->pluck('action')->all());
    }

    public function test_real_attendance_from_any_source_still_counts_on_a_demo_day(): void
    {
        $this->demoPunch('2026-07-01 10:30:00', '2026-07-02 10:30:00');
        $this->rebuild('2026-07-01', '2026-07-02');
        $this->artisan('hrms:demo-attendance exclude --reason="Owner approved"')->assertSuccessful();
        $this->assertNull($this->day($this->e, '2026-07-01'));

        // A machine import with the very same second as a demo punch is not a duplicate.
        [, $reply] = $this->import(['2026-07-01 10:30:00', '2026-07-01 18:30:00']);
        $reply->assertOk()->assertJsonPath('summary.imported', 2)->assertJsonPath('summary.duplicates', 0);
        $this->assertSame(['present', 2, false], [$this->day($this->e, '2026-07-01')->status, $this->day($this->e, '2026-07-01')->punch_count, $this->day($this->e, '2026-07-01')->is_demo]);
        [, $again] = $this->import(['2026-07-01 10:30:00', '2026-07-01 18:30:00']);
        $again->assertJsonPath('summary.imported', 0)->assertJsonPath('summary.duplicates', 2);

        // GPS punches do not exist yet, but any new source counts without extra setup.
        AttendancePunch::create(['employee_id' => $this->e->id, 'machine_user_id' => '101', 'punch_datetime' => '2026-07-02 10:35:00', 'source' => 'gps']);
        $this->rebuild('2026-07-02');
        $this->assertSame('10:35', $this->day($this->e, '2026-07-02')->check_in->format('H:i'));
    }

    public function test_hr_and_leave_can_use_a_hidden_demo_day(): void
    {
        $this->setBalance($this->e, 5);
        $this->demoPunch('2026-07-01 10:30:00', '2026-07-02 10:30:00', '2026-07-03 10:30:00');
        $this->rebuild('2026-07-01', '2026-07-02', '2026-07-03');
        AttendanceDaily::where('attendance_date', '2026-07-03')->update(['status' => 'leave', 'is_corrected' => true, 'remarks' => 'Leave: Casual Leave']); // as earlier versions stored it
        $this->artisan('hrms:demo-attendance exclude --reason="Owner approved"')->assertSuccessful();
        $this->assertSame(['leave', 0], [$this->day($this->e, '2026-07-03')->status, $this->day($this->e, '2026-07-03')->punch_count]);

        $this->correct('2026-07-01', ['status' => 'present', 'check_in' => '10:00', 'check_out' => '18:00'])->assertOk();
        $this->assertSame('present', $this->day($this->e, '2026-07-01')->status);

        $this->applyLeave($this->e, '2026-07-02', '2026-07-02')->assertSuccessful();
        $leave = $this->lastLeave($this->e);
        $this->as($this->hr)->putJson("/api/leave/requests/{$leave->id}/approve")->assertOk();
        $day = $this->day($this->e, '2026-07-02');
        $this->assertSame(['leave', 0, null], [$day->status, $day->punch_count, $day->check_in]);
        $this->as($this->hr)->postJson("/api/leave/requests/{$leave->id}/cancel", ['reason' => 'Changed'])->assertOk();
        $this->assertNull($this->day($this->e, '2026-07-02')); // hidden again, not turned into attendance
        $this->assertSame(0.0, $this->used($this->e));

        $this->artisan('hrms:demo-attendance restore --reason="Undo"')->assertSuccessful();
        $this->assertSame(['leave', 1], [$this->day($this->e, '2026-07-03')->status, $this->day($this->e, '2026-07-03')->punch_count]);
        $this->assertSame('present', $this->day($this->e, '2026-07-02')->status);
    }

    public function test_excluding_demo_punches_leaves_locked_payroll_untouched(): void
    {
        $this->salary($this->e);
        foreach (['2026-06-01', '2026-06-02'] as $date) {
            $this->demoPunch("{$date} 10:30:00", "{$date} 18:30:00");
            $this->rebuild($date);
        }
        $this->lockedPayroll(6, 2026);
        $payroll = $this->stored('payslips').$this->stored('payroll_runs');

        $this->artisan('hrms:demo-attendance exclude --reason="Owner approved"')->assertSuccessful();

        $this->assertSame($payroll, $this->stored('payslips').$this->stored('payroll_runs'));
        $this->assertNull($this->day($this->e, '2026-06-01'));
    }
}
