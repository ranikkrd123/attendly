<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\HrmsTestCase;

/**
 * Every protected endpoint against every built-in role. The table is written by hand,
 * not derived from the routes, so a wrong permission on a route is caught.
 *
 * S Super Admin, H HR, P Payroll Admin, M Manager, T Team Lead, E Employee
 */
class AccessMatrixTest extends HrmsTestCase
{
    private const ROLES = [
        'S' => 'super_admin', 'H' => 'hr', 'P' => 'payroll_admin',
        'M' => 'manager', 'T' => 'team_lead', 'E' => 'employee',
    ];

    private const PUBLIC = ['POST auth/login', 'POST auth/forgot-password', 'POST auth/reset-password'];

    private const EVERYONE = 'SHPMTE';

    private const EXPECTED = [
        // Signed-in users, about themselves or shared by everyone
        'GET auth/user' => self::EVERYONE, 'POST auth/logout' => self::EVERYONE, 'PUT auth/password' => self::EVERYONE,
        'GET health' => self::EVERYONE, 'GET dashboard' => self::EVERYONE, 'GET shifts' => self::EVERYONE,
        'GET leave-types' => self::EVERYONE, 'GET holidays' => self::EVERYONE, 'GET attendance/my' => self::EVERYONE,
        'GET attendance/my/{date}' => self::EVERYONE,
        'GET attendance/punch' => self::EVERYONE, 'POST attendance/punch/in' => self::EVERYONE,
        'POST attendance/punch/out' => self::EVERYONE, 'POST attendance/punch/without-location' => self::EVERYONE,
        'GET leave/my' => self::EVERYONE, 'POST leave/requests' => self::EVERYONE,
        'GET payslips/my' => self::EVERYONE, 'GET notifications' => self::EVERYONE, 'GET notifications/poll' => self::EVERYONE,
        'GET notifications/unread-count' => self::EVERYONE, 'POST notifications/read-all' => self::EVERYONE,
        'GET settings/branding' => self::EVERYONE, 'GET assets/my' => self::EVERYONE, 'GET documents/my' => self::EVERYONE,
        'GET profile/me' => self::EVERYONE, 'PUT profile/contact' => self::EVERYONE,
        'POST profile/documents/{category}' => self::EVERYONE, 'GET profile/documents/{category}/download' => self::EVERYONE,
        // Reachable by everyone; the controller checks the owner (see OwnershipTest)
        'POST leave/requests/{leaveRequest}/cancel' => self::EVERYONE, 'GET payslips/{payslip}' => self::EVERYONE,
        'GET payslips/{payslip}/pdf' => self::EVERYONE, 'POST notifications/{notification}/read' => self::EVERYONE,
        'GET employees/{employee}/profile-photo' => self::EVERYONE, 'GET documents/{document}' => self::EVERYONE,
        'GET documents/{document}/download' => self::EVERYONE,
        // Company information
        'GET announcements' => self::EVERYONE, 'GET announcements/{announcement}' => self::EVERYONE,
        'GET announcements/attachments/{attachment}/download' => self::EVERYONE,
        'GET notices' => self::EVERYONE, 'GET notices/options' => self::EVERYONE, 'GET notices/{notice}' => self::EVERYONE,
        'GET notices/attachments/{attachment}/download' => self::EVERYONE,
        'GET directory' => self::EVERYONE, 'GET directory/stats' => self::EVERYONE, 'GET directory/filters' => self::EVERYONE,
        'GET directory/org-chart' => self::EVERYONE, 'GET directory/{employee}' => self::EVERYONE,
        'GET announcements/stats' => 'SH', 'POST announcements' => 'SH', 'PUT announcements/{announcement}' => 'SH',
        'POST announcements/{announcement}' => 'SH', 'DELETE announcements/{announcement}' => 'SH',
        'DELETE announcements/{announcement}/attachments/{attachment}' => 'SH',
        'GET notices/stats' => 'SH', 'POST notices' => 'SH', 'PUT notices/{notice}' => 'SH', 'POST notices/{notice}' => 'SH',
        'DELETE notices/{notice}' => 'SH', 'DELETE notices/{notice}/attachments/{attachment}' => 'SH',
        // Employee records
        'GET employees' => 'SHP', 'GET employees/stats' => 'SHP', 'GET employees/{employee}' => 'SHP',
        'GET employees/form-data' => 'SHPMT', 'GET employees/{employee}/profile' => 'SH',
        'POST employees' => 'SH', 'PUT employees/{employee}' => 'SH',
        'POST employees/{employee}/invitation' => 'SH', 'DELETE employees/{employee}/invitation' => 'SH',
        'POST employees/{employee}/archive' => 'SH', 'POST employees/{employee}/restore' => 'SH',
        'GET documents' => 'SH', 'GET documents/stats' => 'SH', 'GET documents/options' => 'SH', 'POST documents' => 'SH',
        'PUT documents/{document}' => 'SH', 'POST documents/{document}' => 'SH', 'DELETE documents/{document}' => 'SH',
        'GET assets' => 'SH', 'GET assets/stats' => 'SH', 'GET assets/options' => 'SH', 'GET assets/{asset}' => 'SH',
        'POST assets' => 'SH', 'PUT assets/{asset}' => 'SH', 'DELETE assets/{asset}' => 'SH',
        'POST assets/{asset}/assign' => 'SH', 'POST assets/{asset}/return' => 'SH',
        'GET departments' => 'SHP', 'GET departments/{department}' => 'SHP', 'POST departments' => 'SH',
        'PUT departments/{department}' => 'SH', 'DELETE departments/{department}' => 'SH',
        'GET designations' => 'SHP', 'GET designations/{designation}' => 'SHP', 'POST designations' => 'SH',
        'PUT designations/{designation}' => 'SH', 'DELETE designations/{designation}' => 'SH',
        // Attendance and leave
        'GET attendance/imports' => 'SH', 'POST attendance/imports/preview' => 'SH', 'POST attendance/imports/{import}/confirm' => 'SH',
        'GET attendance/gps' => 'SH', 'POST attendance/gps/{session}/review' => 'SH',
        'POST attendance/daily/ensure' => 'SH', 'PUT attendance/daily/{daily}' => 'SH',
        'GET attendance/sheet' => 'SHPMT', 'GET attendance/daily/{daily}' => 'SHPMT', 'GET attendance/export' => 'SHP',
        'POST holidays' => 'SH', 'POST holidays/import' => 'SH', 'PUT holidays/{holiday}' => 'SH', 'DELETE holidays/{holiday}' => 'SH',
        'POST leave-types' => 'SH', 'PUT leave-types/{leaveType}' => 'SH', 'DELETE leave-types/{leaveType}' => 'SH',
        'GET leave/requests' => 'SHPMT', 'PUT leave/requests/{leaveRequest}/approve' => 'SHM', 'PUT leave/requests/{leaveRequest}/reject' => 'SHM',
        // Pay
        'GET salary-structures' => 'SP', 'GET salary-structures/employee/{employee}' => 'SP', 'POST salary-structures/employee/{employee}' => 'SP',
        'PUT salary-structures/{salaryStructure}' => 'SP', 'DELETE salary-structures/{salaryStructure}' => 'SP',
        'GET payroll/settings' => 'SP', 'PUT payroll/settings' => 'SP', 'GET payroll/adjustments' => 'SP', 'POST payroll/adjustments' => 'SP',
        'DELETE payroll/adjustments/{payrollAdjustment}' => 'SP', 'GET payroll/runs' => 'SP', 'POST payroll/runs' => 'SP',
        'GET payroll/runs/{payrollRun}' => 'SP', 'GET payroll/runs/{payrollRun}/bank-advice' => 'SP',
        'POST payroll/runs/{payrollRun}/lock' => 'SP', 'DELETE payroll/runs/{payrollRun}' => 'SP',
        // Reports
        'GET reports/attendance' => 'SHPM', 'GET reports/attendance/export' => 'SHP', 'GET reports/attendance/pdf' => 'SHP',
        'GET reports/leave' => 'SHPM', 'GET reports/leave/export' => 'SHP', 'GET reports/leave/pdf' => 'SHP',
        'GET reports/payroll' => 'SP', 'GET reports/payroll/export' => 'SP', 'GET reports/payroll/pdf' => 'SP',
        'GET reports/saved' => 'SHPM', 'POST reports/saved' => 'SHPM', 'DELETE reports/saved/{savedReport}' => 'SHPM',
        // Administration
        'GET settings' => 'S', 'GET settings/options' => 'S', 'PUT settings' => 'S', 'GET audit-logs' => 'S',
        'GET roles' => 'S', 'GET roles/stats' => 'S', 'GET roles/permissions' => 'S', 'GET roles/users' => 'S',
        'GET roles/{role}' => 'S', 'POST roles' => 'S', 'PUT roles/{role}' => 'S', 'DELETE roles/{role}' => 'S', 'PUT roles/users/{user}' => 'S',
    ];

    /** @return list<string> */
    private function apiRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/'))
            ->flatMap(fn ($r) => collect($r->methods())->reject(fn ($m) => in_array($m, ['HEAD', 'PATCH'], true))->map(fn ($m) => $m.' '.substr($r->uri(), 4)))
            ->unique()->sort()->values()->all();
    }

    public function test_the_table_covers_every_api_route(): void
    {
        $listed = [...array_keys(self::EXPECTED), ...self::PUBLIC];
        sort($listed);

        $this->assertSame($this->apiRoutes(), $listed);
    }

    #[DataProvider('roles')]
    public function test_every_endpoint_for(string $letter, string $slug): void
    {
        $wrong = [];
        $checked = 0;
        $user = $this->employee('X'.$letter, [], $slug)->user;

        foreach (self::EXPECTED as $route => $allowed) {
            [$status, $message] = $this->hit($route, $user);
            $checked++;
            $ok = str_contains($allowed, $letter)
                ? ! in_array($status, [401, 403], true) && $status < 500
                : $status === 403;

            if (! $ok) {
                $wrong[] = "{$slug} {$route}: {$status} {$message}";
            }
        }

        $this->assertSame([], $wrong);
        $this->assertSame(count(self::EXPECTED), $checked);
    }

    public static function roles(): iterable
    {
        foreach (self::ROLES as $letter => $slug) {
            yield $slug => [$letter, $slug];
        }
    }

    public function test_every_endpoint_needs_a_sign_in(): void
    {
        $open = array_filter(array_keys(self::EXPECTED), fn ($route) => $this->hit($route)[0] !== 401);

        $this->assertSame([], array_values($open));
    }

    public function test_a_user_without_a_role_or_with_a_disabled_role_has_no_admin_access(): void
    {
        $none = User::create(['name' => 'N', 'email' => 'n@example.test', 'password' => self::PASSWORD, 'role' => 'admin']);
        $hr = $this->user('hr');
        $this->role('hr')->update(['is_active' => false]);

        foreach ([$none, $hr] as $user) {
            $this->as($user)->getJson('/api/employees')->assertForbidden();
            $this->as($user)->getJson('/api/payroll/runs')->assertForbidden();
        }
    }

    /** @return array{0: int, 1: string} */
    private function hit(string $route, ?User $user = null): array
    {
        [$method, $uri] = explode(' ', $route);
        // Ids that do not exist: permission is checked before the record is looked up.
        $uri = str_replace('{category}', 'profile_photo', $uri);
        $uri = preg_replace('/\{\w+\}/', '999999', $uri);

        $user ? $this->as($user) : $this->app['auth']->forgetGuards();
        $response = $this->json($method, '/api/'.$uri);

        return [$response->status(), $response->status() >= 400 && $response->headers->get('content-type') === 'application/json' ? substr((string) $response->json('message'), 0, 150) : ''];
    }
}
