<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\HrmsTestCase;

/** Roles, privilege escalation, and the employee account life cycle. */
class AccountAdminTest extends HrmsTestCase
{
    private function payload(array $extra = []): array
    {
        return ['employee_code' => 'N1', 'first_name' => 'New', 'last_name' => 'Person', 'email' => 'new@example.test', 'status' => 'active', 'create_account' => false, ...$extra];
    }

    private function grantRoles(User $user): void
    {
        $user->roleModel->permissions()->syncWithoutDetaching(Permission::where('module', 'roles')->pluck('id'));
    }

    public function test_hr_cannot_promote_themselves_or_anyone_else(): void
    {
        $hr = $this->user('hr');
        $colleague = $this->employee()->user;
        $super = $this->role('super_admin')->id;
        $this->as($hr)->putJson("/api/roles/users/{$hr->id}", ['role_id' => $super])->assertForbidden();

        // Still blocked when HR has been given the Roles module.
        $this->grantRoles($hr);
        $this->as($hr)->putJson("/api/roles/users/{$hr->id}", ['role_id' => $super])->assertForbidden();
        $this->as($hr)->putJson("/api/roles/users/{$colleague->id}", ['role_id' => $super])->assertForbidden();
        $this->as($hr)->putJson("/api/roles/users/{$colleague->id}", ['role_id' => $this->role('payroll_admin')->id])->assertForbidden();
        $this->as($hr)->putJson("/api/roles/users/{$colleague->id}", ['role_id' => $this->role('manager')->id])->assertOk();

        $all = Permission::pluck('id')->all();
        $this->as($hr)->putJson("/api/roles/{$this->role('hr')->id}", ['name' => 'HR', 'access_level' => 'admin', 'permission_ids' => $all])->assertForbidden();
        $this->as($hr)->putJson("/api/roles/{$this->role('employee')->id}", ['name' => 'Employee', 'access_level' => 'employee', 'permission_ids' => $all])->assertForbidden();
        $this->as($hr)->postJson('/api/roles', ['name' => 'Sneaky', 'access_level' => 'admin', 'permission_ids' => $all])->assertForbidden();

        $this->assertSame('hr', $hr->fresh()->roleModel->slug);
        $this->assertFalse($hr->fresh()->hasPermission('payroll.view'));
    }

    public function test_hr_cannot_take_over_a_more_powerful_account(): void
    {
        $hr = $this->user('hr');

        foreach (['super_admin' => 'S1', 'payroll_admin' => 'P1'] as $role => $code) {
            $target = $this->employee($code, [], $role);
            $this->as($hr)->putJson("/api/employees/{$target->id}", $this->payload(['employee_code' => $code, 'email' => 'mine@example.test']))->assertForbidden();
            $this->as($hr)->postJson("/api/employees/{$target->id}/archive", ['exit_date' => '2026-07-01', 'reason' => 'x'])->assertForbidden();
            $this->assertSame($target->email, $target->user->fresh()->email);
        }
    }

    public function test_payroll_and_hr_permissions_are_separate_and_configurable(): void
    {
        $hr = $this->user('hr');
        $this->as($hr)->getJson('/api/payroll/runs')->assertForbidden();

        $ids = $this->role('hr')->permissions()->pluck('permissions.id')->merge(Permission::where('key', 'payroll.view')->pluck('id'))->all();
        $this->as($this->user('super_admin'))->putJson("/api/roles/{$this->role('hr')->id}", ['name' => 'HR', 'access_level' => 'admin', 'permission_ids' => $ids])->assertOk();

        $this->as($hr)->getJson('/api/payroll/runs')->assertOk();
        $this->as($hr)->postJson('/api/payroll/runs', ['month' => 6, 'year' => 2026])->assertForbidden();
        $this->assertSame(1, AuditLog::where('action', 'role.updated')->count());
    }

    public function test_the_last_super_admin_is_protected(): void
    {
        $only = User::whereHas('roleModel', fn ($q) => $q->where('slug', 'super_admin'))->firstOrFail();
        $this->as($only)->putJson("/api/roles/users/{$only->id}", ['role_id' => $this->role('employee')->id])->assertForbidden();

        $second = $this->user('super_admin');
        $this->as($second)->putJson("/api/roles/users/{$only->id}", ['role_id' => $this->role('hr')->id])->assertOk();
        $this->assertSame('hr', $only->fresh()->roleModel->slug);
    }

    public function test_there_is_no_default_password(): void
    {
        $hr = $this->user('hr');

        $this->as($hr)->postJson('/api/employees', $this->payload(['create_account' => true]))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->as($hr)->postJson('/api/employees', $this->payload(['create_account' => true, 'password' => 'password']))->assertUnprocessable();
        $this->as($hr)->postJson('/api/employees', $this->payload(['create_account' => true, 'password' => 'Welcome-2026-x']))->assertCreated();

        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Welcome-2026-x', $user->password));
        $this->assertSame('employee', $user->roleModel->slug);
        $this->assertStringNotContainsString('Welcome-2026-x', AuditLog::all()->toJson());
    }

    public function test_weak_accounts_must_reset_by_email_before_signing_in_again(): void
    {
        $weak = $this->user('employee', 'person@company.in');
        $weak->forceFill(['password' => Hash::make('password123')])->save();
        $stuck = $this->user('employee', 'person@example.com');
        $stuck->forceFill(['password' => Hash::make('password123')])->save();
        $strong = $this->user('hr', 'hr@company.in');
        $token = $weak->createToken('t')->plainTextToken;
        $strong->createToken('t');
        $login = fn ($password) => $this->postJson('/api/auth/login', ['email' => $weak->email, 'password' => $password]);

        // Listing changes nothing, and without real email nobody is locked out.
        $this->artisan('hrms:default-passwords')->assertSuccessful();
        config(['mail.default' => 'log']);
        $this->artisan('hrms:default-passwords --require-reset')->assertFailed();
        $this->assertFalse($weak->fresh()->mustResetPassword());

        // An address that cannot receive the link is skipped and reported.
        config(['mail.default' => 'smtp']);
        $this->artisan('hrms:default-passwords --require-reset')->expectsOutputToContain("user {$stuck->id}")->assertFailed();
        $this->assertFalse($stuck->fresh()->mustResetPassword());
        $this->assertFalse($strong->fresh()->mustResetPassword());
        $this->assertSame(1, $strong->tokens()->count());

        // The password is not silently replaced, but it no longer works anywhere.
        $this->assertTrue(Hash::check('password123', $weak->fresh()->password));
        $this->assertSame(0, $weak->tokens()->count());
        $this->withToken($token)->getJson('/api/auth/user')->assertUnauthorized();
        $login('password123')->assertUnprocessable()->assertJsonFragment(['message' => 'For security, this account needs a new password. Use "Forgot password" to get a reset link by email.']);
        $login('Wrong-Guess-99')->assertJsonFragment(['message' => 'The provided credentials are incorrect.']);
        $this->as($weak)->getJson('/api/leave/requests')->assertUnauthorized();

        // Running it again adds nothing.
        $this->artisan("hrms:default-passwords --require-reset --user={$weak->id}")->assertSuccessful();
        $this->assertSame(1, AuditLog::where('action', 'auth.password_reset_required')->count());

        $this->app['auth']->forgetGuards();
        $reset = ['email' => $weak->email, 'token' => Password::createToken($weak), 'password' => 'Fresh-Start-2468', 'password_confirmation' => 'Fresh-Start-2468'];
        $this->postJson('/api/auth/reset-password', [...$reset, 'password' => 'password123', 'password_confirmation' => 'password123'])->assertUnprocessable();
        $this->assertTrue($weak->fresh()->mustResetPassword());
        $this->postJson('/api/auth/reset-password', $reset)->assertOk();
        $this->assertFalse($weak->fresh()->mustResetPassword());
        $login('Fresh-Start-2468')->assertOk();
        $this->assertStringNotContainsString('password123', AuditLog::all()->toJson());
    }

    public function test_the_admin_seeder_refuses_a_weak_password(): void
    {
        $before = User::count();

        foreach (['', 'password'] as $weak) {
            putenv("ADMIN_PASSWORD={$weak}");
            $_ENV['ADMIN_PASSWORD'] = $_SERVER['ADMIN_PASSWORD'] = $weak;
            putenv('ADMIN_EMAIL=second@example.test');
            $_ENV['ADMIN_EMAIL'] = $_SERVER['ADMIN_EMAIL'] = 'second@example.test';

            try {
                $this->seed(AdminSeeder::class);
                $this->fail('A weak password was accepted.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('ADMIN_PASSWORD', $e->getMessage());
            } finally {
                foreach (['ADMIN_PASSWORD' => 'Admin-Test-Pass-1', 'ADMIN_EMAIL' => 'admin@example.test'] as $k => $v) {
                    putenv("{$k}={$v}");
                    $_ENV[$k] = $_SERVER[$k] = $v;
                }
            }
        }

        $this->assertSame($before, User::count());
    }

    public function test_an_email_already_used_by_a_login_gives_a_clear_error(): void
    {
        $taken = $this->user('hr', 'taken@example.test');
        $this->as($taken)->postJson('/api/employees', $this->payload(['email' => 'taken@example.test', 'create_account' => true, 'password' => 'Welcome-2026-x']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_archiving_keeps_the_history_and_ends_access(): void
    {
        $hr = $this->user('hr');
        $e = $this->employee();
        $this->salary($e);
        $this->present($e, '2026-06-01', '2026-06-30');
        $this->lockedPayroll(6, 2026);
        $token = $e->user->createToken('t')->plainTextToken;
        $counts = fn () => array_map(fn ($t) => DB::table($t)->count(), ['employees', 'users', 'attendance_daily', 'payslips', 'salary_structures']);
        $before = $counts();

        $this->as($hr)->deleteJson("/api/employees/{$e->id}")->assertStatus(405);
        $this->as($hr)->postJson("/api/employees/{$e->id}/archive", ['exit_date' => '2026-07-14'])->assertUnprocessable();
        $this->as($hr)->postJson("/api/employees/{$e->id}/archive", ['exit_date' => '2026-07-20', 'reason' => 'x'])->assertUnprocessable();
        $this->as($hr)->postJson("/api/employees/{$e->id}/archive", ['exit_date' => '2026-07-14', 'reason' => 'Resigned'])->assertOk();

        $this->assertSame($before, $counts());
        $this->assertSame([0, false], [$e->user->tokens()->count(), $e->user->fresh()->is_active]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/user')->assertUnauthorized();
        $this->flushHeaders()->postJson('/api/auth/login', ['email' => $e->email, 'password' => self::PASSWORD])->assertUnprocessable();
        $this->assertSame('Resigned', AuditLog::where('action', 'employee.archived')->value('reason'));

        $this->as($hr)->postJson("/api/employees/{$e->id}/restore", ['reason' => 'Rejoined'])->assertOk();
        $this->assertTrue($e->user->fresh()->canSignIn());
    }

    public function test_employees_cannot_be_deleted_even_from_the_database(): void
    {
        $e = $this->employee();
        $this->present($e, '2026-07-01', '2026-07-01');

        try {
            $e->delete();
            $this->fail('The employee was deleted.');
        } catch (\LogicException) {
        }

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('employees')->where('id', $e->id)->delete();
    }

    public function test_status_only_changes_through_archive_and_salary_needs_permission(): void
    {
        $hr = $this->user('hr');
        $e = $this->employee();
        $body = $this->payload(['employee_code' => 'E1', 'email' => $e->email]);

        $this->as($hr)->putJson("/api/employees/{$e->id}", ['status' => 'inactive'] + $body)->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->as($hr)->putJson("/api/employees/{$e->id}", $body + ['salary_structure' => ['enabled' => true] + $this->salaryPayload(90000, '2026-07-01')])->assertForbidden();
        $this->as($hr)->putJson("/api/employees/{$e->id}", $body)->assertOk();
        $this->assertSame(0, $e->salaryStructures()->count());

        $this->as($this->user('super_admin'))->putJson("/api/employees/{$e->id}", $body + ['salary_structure' => ['enabled' => true] + $this->salaryPayload(90000, '2026-07-01')])->assertOk();
        $this->assertSame(1, $e->salaryStructures()->count());
    }

    public function test_the_audit_log_cannot_be_changed_and_masks_bank_accounts(): void
    {
        $e = $this->employee('E1', ['bank_account_no' => '111122223333']);
        $this->as($this->user('hr'))->putJson("/api/employees/{$e->id}", $this->payload(['employee_code' => 'E1', 'email' => $e->email, 'bank_account_no' => '444455556666']))->assertOk();

        $log = AuditLog::where('action', 'employee.updated')->firstOrFail();
        $this->assertStringNotContainsString('444455556666', json_encode($log->new_values));
        $this->assertStringEndsWith('6666', $log->new_values['bank_account_no']);
        $this->as($this->user('super_admin'))->getJson("/api/audit-logs?employee_id={$e->id}")->assertOk()->assertJsonPath('total', 1);

        $this->expectException(\LogicException::class);
        $log->update(['action' => 'x']);
    }

    public function test_settings_cannot_move_the_business_time_zone(): void
    {
        $this->as($this->user('super_admin'))->putJson('/api/settings', ['company_name' => 'X', 'timezone' => 'America/New_York'])->assertUnprocessable()->assertJsonValidationErrors('timezone');
    }
}
