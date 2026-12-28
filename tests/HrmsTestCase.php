<?php

namespace Tests;

use App\Models\AttendanceDaily;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\Role;
use App\Models\SalaryStructure;
use App\Models\Shift;
use App\Models\User;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

/** Seeded roles, shifts and leave types, plus short helpers for building HR data. */
abstract class HrmsTestCase extends TestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'Correct-Horse-1';

    /** Sent by the web app, so Sanctum treats the request as first-party. */
    protected const BROWSER = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['employee_profile.block_leave_until_complete' => false]);
        $this->at('2026-07-15 12:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Set the company clock (IST). */
    protected function at(string $localTime): void
    {
        Carbon::setTestNow(Carbon::parse($localTime, 'Asia/Kolkata')->utc());
    }

    protected function role(string $slug): Role
    {
        return Role::where('slug', $slug)->firstOrFail();
    }

    protected function user(string $role, ?string $email = null): User
    {
        static $n = 0;
        $email ??= $role.(++$n).'@example.test';
        $model = $this->role($role);

        return User::create([
            'name' => $email, 'email' => $email, 'password' => self::PASSWORD,
            'role' => $model->access_level, 'role_id' => $model->id,
        ]);
    }

    protected function employee(string $code = 'E1', array $extra = [], string $role = 'employee'): Employee
    {
        return Employee::create([
            'user_id' => $this->user($role, strtolower($code).'@example.test')->id,
            'employee_code' => $code, 'first_name' => $code, 'last_name' => 'Test',
            'email' => strtolower($code).'@example.test', 'phone' => '90000'.crc32($code) % 100000,
            'status' => 'active', 'joining_date' => '2025-01-01',
            'shift_id' => Shift::where('weekend_off', true)->value('id'),
            ...$extra,
        ]);
    }

    protected function salary(Employee $employee, float $amount = 30000, string $from = '2025-01-01', array $extra = []): SalaryStructure
    {
        $structure = $employee->salaryStructures()->create([
            'effective_from' => $from, 'is_active' => true, 'pf_applicable' => false,
            'esi_applicable' => false, 'pt_applicable' => false, 'tds_amount' => 0, ...$extra,
        ]);
        $structure->components()->create(['category' => 'earning', 'name' => 'Basic', 'amount' => $amount, 'sort_order' => 0]);

        return $structure;
    }

    protected function salaryPayload(float $amount, string $from): array
    {
        return [
            'effective_from' => $from, 'pf_applicable' => false, 'esi_applicable' => false, 'pt_applicable' => false,
            'tds_amount' => 0, 'components' => [['category' => 'earning', 'name' => 'Basic', 'amount' => $amount]],
        ];
    }

    /** Present on every working day (Mon to Fri) of the range. */
    protected function present(Employee $employee, string $from, string $to): void
    {
        foreach (Carbon::parse($from)->daysUntil($to) as $date) {
            if (! $date->isWeekend()) {
                AttendanceDaily::create(['employee_id' => $employee->id, 'attendance_date' => $date->format('Y-m-d'), 'status' => 'present', 'punch_count' => 2]);
            }
        }
    }

    protected function punch(Employee $employee, string ...$times): void
    {
        foreach ($times as $time) {
            AttendancePunch::create(['employee_id' => $employee->id, 'machine_user_id' => $employee->employee_code, 'punch_datetime' => $time, 'source' => 'import']);
        }
    }

    protected function day(Employee $employee, string $date): ?AttendanceDaily
    {
        return AttendanceDaily::where('employee_id', $employee->id)->where('attendance_date', $date)->first();
    }

    protected function leaveType(bool $paid = true): LeaveType
    {
        return LeaveType::where('is_paid', $paid)->where('is_active', true)->firstOrFail();
    }

    protected function setBalance(Employee $employee, float $total, int $year = 2026): void
    {
        LeaveBalance::updateOrCreate(
            ['employee_id' => $employee->id, 'leave_type_id' => $this->leaveType()->id, 'year' => $year],
            ['total_days' => $total, 'used_days' => 0],
        );
    }

    protected function used(Employee $employee, int $year = 2026): float
    {
        return (float) LeaveBalance::where('employee_id', $employee->id)
            ->where('leave_type_id', $this->leaveType()->id)->where('year', $year)->value('used_days');
    }

    protected function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs(User::findOrFail($user->id), 'sanctum');
    }

    protected function applyLeave(Employee $employee, string $from, string $to, array $extra = []): TestResponse
    {
        return $this->as($employee->user)->postJson('/api/leave/requests', [
            'leave_type_id' => $this->leaveType()->id, 'from_date' => $from, 'to_date' => $to,
            'is_half_day' => false, 'reason' => 'Test', ...$extra,
        ]);
    }

    protected function lastLeave(Employee $employee): LeaveRequest
    {
        return LeaveRequest::where('employee_id', $employee->id)->latest('id')->firstOrFail();
    }

    protected function lockedPayroll(int $month, int $year): PayrollRun
    {
        $payroll = app(PayrollService::class);

        return $payroll->lockRun($payroll->generateRun($month, $year, null)['run'], null);
    }
}
