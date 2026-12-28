<?php

namespace Tests\Feature;

use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Payslip;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Http\UploadedFile;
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

        return $this->as($this->hr)->putJson("/api/attendance/daily/{$id}", $body);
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
}
