<?php

namespace Tests\Feature;

use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Notification;
use App\Models\Payslip;
use App\Services\AttendanceService;
use Illuminate\Support\Facades\Password;
use Tests\HrmsTestCase;

/** What an employee sees in the app: only their own records, and only what is really recorded. */
class EmployeeSelfServiceTest extends HrmsTestCase
{
    private Employee $me;

    private Employee $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = $this->employee('ME');
        $this->other = $this->employee('OT');
    }

    private function mine(string $url)
    {
        return $this->as($this->me->user)->getJson($url);
    }

    private function punchDay(Employee $employee, string $date, string ...$times): void
    {
        $this->punch($employee, ...array_map(fn ($t) => "$date $t", $times));
        app(AttendanceService::class)->rebuildDaily($employee->id, $date);
    }

    public function test_the_dashboard_shows_only_what_is_recorded(): void
    {
        $empty = $this->mine('/api/dashboard')->assertOk();
        $empty->assertJsonPath('employee.employee_code', 'ME')->assertJsonPath('latest_payslip', null);
        $this->assertSame(['pending', null, null, null], array_values(array_intersect_key($empty->json('today_attendance'), array_flip(['status', 'check_in', 'check_out', 'work_minutes']))));

        $this->punchDay($this->other, '2026-07-15', '08:00:00', '09:00:00');
        $this->punchDay($this->me, '2026-07-15', '09:05:00');
        $this->mine('/api/dashboard')->assertJsonPath('today_attendance.status', 'present')
            ->assertJsonPath('today_attendance.check_in', '09:05')->assertJsonPath('today_attendance.check_out', null)
            ->assertJsonPath('today_attendance.work_minutes', null)->assertJsonPath('today_attendance.missing_checkout', true);

        $this->punchDay($this->me, '2026-07-15', '18:10:00');
        $this->mine('/api/dashboard')->assertJsonPath('today_attendance.check_out', '18:10')->assertJsonPath('today_attendance.work_minutes', 545);
    }

    public function test_attendance_history_shows_hours_and_only_own_punches(): void
    {
        $this->punchDay($this->me, '2026-07-01', '09:00:00', '13:00:00', '18:00:00');
        $this->punchDay($this->other, '2026-07-01', '07:07:00', '19:19:00');

        $this->mine('/api/attendance/my?month=7&year=2026')->assertOk()
            ->assertJsonPath('employee.employee_id', $this->me->id)
            ->assertJsonPath('employee.days.1.work_minutes', 540)->assertJsonPath('employee.days.1.check_in', '09:00');

        // An employee ID in the address changes nothing.
        $day = $this->mine('/api/attendance/my/2026-07-01?employee_id='.$this->other->id)->assertOk();
        $this->assertSame(['09:00', '13:00', '18:00'], array_column($day->json('data.punches'), 'time'));
        $this->assertSame('Biometric machine', $day->json('data.punches.0.source'));

        foreach (['2026-13-01', 'abc', '2026-07-1'] as $bad) {
            $this->mine("/api/attendance/my/$bad")->assertNotFound();
        }
    }

    public function test_demo_punches_are_not_shown_to_the_employee(): void
    {
        AttendancePunch::create(['employee_id' => $this->me->id, 'machine_user_id' => 'ME', 'punch_datetime' => '2026-07-02 09:00:00', 'source' => 'seed']);
        app(AttendanceService::class)->rebuildDaily($this->me->id, '2026-07-02');
        $this->artisan('hrms:demo-attendance exclude --reason="Test"')->assertSuccessful();

        $this->mine('/api/attendance/my/2026-07-02')->assertOk()->assertJsonCount(0, 'data.punches');
        $this->mine('/api/attendance/my?month=7&year=2026')->assertJsonPath('employee.days.2.status', 'absent');
    }

    public function test_the_latest_payslip_is_own_locked_and_not_a_demonstration(): void
    {
        $this->salary($this->me, 31000);
        $this->salary($this->other, 62000);
        $this->lockedPayroll(5, 2026);
        $this->lockedPayroll(6, 2026);
        $before = Payslip::orderBy('id')->get()->toJson();

        $this->mine('/api/dashboard')->assertJsonPath('latest_payslip.month', 6);

        $this->artisan('hrms:classify-payroll 2026 6 demo --reason="Test"')->assertSuccessful();
        $demo = Payslip::where(['employee_id' => $this->me->id, 'month' => 6])->first();
        $this->mine('/api/dashboard')->assertJsonPath('latest_payslip.month', 5);
        $this->mine('/api/payslips/my')->assertJsonCount(1, 'data')->assertJsonPath('data.0.month', 5);
        // Not listed, so its address must not open it either.
        $this->mine("/api/payslips/{$demo->id}")->assertForbidden();
        $this->mine("/api/payslips/{$demo->id}/pdf")->assertForbidden();

        $real = Payslip::where(['employee_id' => $this->me->id, 'month' => 5])->first();
        $this->mine("/api/payslips/{$real->id}")->assertOk();
        $this->assertStringStartsWith('%PDF', $this->as($this->me->user)->get("/api/payslips/{$real->id}/pdf")->assertOk()->getContent());

        $foreign = Payslip::where(['employee_id' => $this->other->id, 'month' => 5])->first();
        $this->mine("/api/payslips/{$foreign->id}")->assertForbidden();
        $this->mine("/api/payslips/{$foreign->id}/pdf")->assertForbidden();
        $this->assertStringNotContainsString('62000', $this->mine('/api/payslips/my?employee_id='.$this->other->id)->getContent());
        $this->assertSame($before, Payslip::orderBy('id')->get()->toJson());
    }

    public function test_the_profile_shows_employment_details_that_the_employee_cannot_change(): void
    {
        $this->me->update(['employment_type' => 'contract', 'date_of_birth' => '1995-03-04', 'manager_id' => $this->other->id]);

        $this->mine('/api/profile/me')->assertOk()
            ->assertJsonPath('data.details.employment_type', 'contract')->assertJsonPath('data.details.joining_date', '2025-01-01')
            ->assertJsonPath('data.details.date_of_birth', '1995-03-04')->assertJsonPath('data.details.manager', 'OT Test');

        $this->as($this->me->user)->putJson('/api/profile/contact', [
            'phone' => '9000000001', 'whatsapp_phone' => '9000000002',
            'employment_type' => 'permanent', 'joining_date' => '2020-01-01', 'employee_code' => 'X', 'email' => 'x@example.test',
            'department_id' => 1, 'manager_id' => null, 'status' => 'inactive', 'bank_account_no' => '1', 'user_id' => $this->other->user_id,
        ])->assertOk()->assertJsonPath('data.details.employment_type', 'contract');

        $fresh = $this->me->fresh();
        $this->assertSame('9000000001', $fresh->phone);
        $kept = ['employment_type', 'employee_code', 'email', 'department_id', 'manager_id', 'status', 'bank_account_no', 'user_id'];
        $this->assertSame($this->me->only($kept), $fresh->only($kept));
        $this->assertSame('2025-01-01', $fresh->joining_date->format('Y-m-d'));
    }

    public function test_only_hr_sets_the_employment_type_and_only_to_an_agreed_value(): void
    {
        $body = fn (?string $type) => ['employee_code' => 'NEW'.$type, 'first_name' => 'New', 'email' => "new$type@example.test", 'status' => 'active', 'employment_type' => $type];

        foreach (['permanent', 'contract', 'intern', 'temporary', null] as $type) {
            $this->as($this->user('hr'))->postJson('/api/employees', $body($type))->assertCreated()->assertJsonPath('data.employment_type', $type);
        }
        $this->as($this->user('hr'))->postJson('/api/employees', $body('freelance'))->assertUnprocessable()->assertJsonValidationErrors('employment_type');
        $this->as($this->me->user)->postJson('/api/employees', $body('intern'))->assertForbidden();
        $this->assertNull($this->me->fresh()->employment_type);
    }

    public function test_notifications_are_private_and_can_be_marked_read(): void
    {
        $mine = Notification::create(['user_id' => $this->me->user_id, 'type' => 'info', 'title' => 'Mine']);
        $second = Notification::create(['user_id' => $this->me->user_id, 'type' => 'info', 'title' => 'Second']);
        $theirs = Notification::create(['user_id' => $this->other->user_id, 'type' => 'info', 'title' => 'Theirs']);

        $list = $this->mine('/api/notifications')->assertOk();
        $this->assertEqualsCanonicalizing(['Mine', 'Second'], array_column($list->json('data'), 'title'));

        $this->as($this->me->user)->postJson("/api/notifications/{$theirs->id}/read")->assertForbidden();
        $this->as($this->me->user)->postJson("/api/notifications/{$mine->id}/read")->assertOk()->assertJsonPath('unread_count', 1);
        $this->as($this->me->user)->postJson('/api/notifications/read-all')->assertOk();
        $this->assertNotNull($second->fresh()->read_at);
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_leave_can_be_requested_and_a_pending_request_cancelled_only_by_its_owner(): void
    {
        $this->setBalance($this->me, 10);
        $this->applyLeave($this->me, '2026-07-20', '2026-07-21')->assertCreated();
        $leave = $this->lastLeave($this->me);

        $this->as($this->other->user)->postJson("/api/leave/requests/{$leave->id}/cancel")->assertForbidden();
        $this->assertSame([], $this->as($this->other->user)->getJson('/api/leave/my')->json('requests'));
        $this->as($this->me->user)->postJson("/api/leave/requests/{$leave->id}/cancel")->assertOk();
        $this->mine('/api/leave/my')->assertJsonPath('requests.0.status', 'cancelled');

        // Approved leave needs an approver to cancel it.
        $this->applyLeave($this->me, '2026-07-22', '2026-07-22')->assertCreated();
        $this->as($this->user('hr'))->putJson('/api/leave/requests/'.$this->lastLeave($this->me)->id.'/approve')->assertOk();
        $this->as($this->me->user)->postJson('/api/leave/requests/'.$this->lastLeave($this->me)->id.'/cancel')->assertForbidden();
        $this->assertSame(1, LeaveRequest::where('status', 'approved')->count());
    }

    public function test_accepting_an_invitation_is_recorded_as_an_activation(): void
    {
        $user = $this->me->user;
        $reset = fn (string $broker, array $extra) => $this->postJson('/api/auth/reset-password', [
            'email' => $user->email, 'token' => Password::broker($broker)->createToken($user), 'password' => 'Fresh-Start-77', 'password_confirmation' => 'Fresh-Start-77', ...$extra,
        ])->assertOk();

        $reset('invitations', ['invitation' => true]);
        $this->assertSame([1, 0], [AuditLog::where('action', 'auth.account_activated')->count(), AuditLog::where('action', 'auth.password_reset')->count()]);
        $reset('users', []);
        $this->assertSame([1, 1], [AuditLog::where('action', 'auth.account_activated')->count(), AuditLog::where('action', 'auth.password_reset')->count()]);
    }

    public function test_nobody_can_register_or_raise_their_own_role(): void
    {
        foreach (['register', 'signup', 'auth/register'] as $path) {
            $this->postJson("/api/$path", ['email' => 'new@example.test', 'password' => 'Fresh-Start-77'])->assertNotFound();
        }

        $admin = $this->role('super_admin')->id;
        $this->as($this->me->user)->putJson("/api/roles/users/{$this->me->user_id}", ['role_id' => $admin])->assertForbidden();
        $this->as($this->me->user)->putJson('/api/auth/password', [
            'current_password' => self::PASSWORD, 'password' => 'Fresh-Start-77', 'password_confirmation' => 'Fresh-Start-77', 'role' => 'admin', 'role_id' => $admin,
        ])->assertOk();
        $this->assertSame('employee', $this->me->user->fresh()->roleModel->slug);
    }

    public function test_an_account_without_an_employee_record_gets_a_clear_answer(): void
    {
        $user = $this->user('employee');

        foreach (['dashboard', 'attendance/my?month=7&year=2026', 'attendance/my/2026-07-01', 'payslips/my', 'leave/my', 'profile/me'] as $path) {
            $this->as($user)->getJson("/api/$path")->assertNotFound()->assertJsonPath('message', 'No employee record linked to your account.');
        }
        $this->assertSame(0, AttendanceDaily::count());
    }
}
