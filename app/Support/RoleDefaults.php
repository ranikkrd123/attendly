<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Built-in roles and their default permissions, shared by the seeder and migrations. */
final class RoleDefaults
{
    /** @return array<string, array{name: string, description: string, access_level: string, permissions: list<string>}> */
    public static function roles(): array
    {
        $modules = fn (array $names) => collect($names)
            ->flatMap(fn ($m) => collect(config("permissions.{$m}.actions", []))->map(fn ($a) => "{$m}.{$a}"))
            ->all();

        return [
            'super_admin' => [
                'name' => 'Super Admin',
                'description' => 'Full system access across all modules.',
                'access_level' => 'admin',
                'permissions' => $modules(array_keys(config('permissions', []))),
            ],
            'hr' => [
                'name' => 'HR',
                'description' => 'Manage employees, attendance, leave and HR modules. Payroll needs an explicit grant.',
                'access_level' => 'admin',
                'permissions' => $modules([
                    'dashboard', 'employees', 'departments', 'designations', 'attendance', 'leave', 'holidays',
                    'assets', 'documents', 'announcements', 'notice_board', 'directory', 'reports',
                ]),
            ],
            'payroll_admin' => [
                'name' => 'Payroll Admin',
                'description' => 'Manage salary structures and payroll. Read-only access to employees, attendance and leave.',
                'access_level' => 'admin',
                'permissions' => [
                    ...$modules(['payroll', 'salary_structures', 'reports']),
                    'dashboard.view', 'employees.view', 'departments.view', 'designations.view',
                    'attendance.view', 'attendance.export', 'leave.view', 'holidays.view',
                    'announcements.view', 'notice_board.view', 'directory.view',
                ],
            ],
            'manager' => [
                'name' => 'Manager',
                'description' => 'See own team, approve their leave, and view team reports.',
                'access_level' => 'employee',
                'permissions' => [
                    'dashboard.view', 'attendance.view', 'leave.view', 'leave.approve',
                    'directory.view', 'reports.view', 'announcements.view', 'notice_board.view',
                ],
            ],
            'team_lead' => [
                'name' => 'Team Lead',
                'description' => 'View team attendance and leave.',
                'access_level' => 'employee',
                'permissions' => [
                    'dashboard.view', 'attendance.view', 'leave.view', 'directory.view',
                    'announcements.view', 'notice_board.view',
                ],
            ],
            'employee' => [
                'name' => 'Employee',
                'description' => 'Self-service access: own attendance, leave, payslips, and company info.',
                'access_level' => 'employee',
                'permissions' => ['dashboard.view', 'announcements.view', 'notice_board.view', 'directory.view'],
            ],
        ];
    }

    /** Create any permission in config/permissions.php that is missing. */
    public static function syncPermissions(): void
    {
        foreach (config('permissions', []) as $module => $meta) {
            foreach ($meta['actions'] as $action) {
                DB::table('permissions')->updateOrInsert(
                    ['key' => "{$module}.{$action}"],
                    ['module' => $module, 'action' => $action, 'label' => $meta['label'].' — '.Str::headline($action), 'updated_at' => now()],
                );
            }
        }
    }

    public static function createRole(string $slug): void
    {
        $role = self::roles()[$slug];

        DB::table('roles')->insert([
            'slug' => $slug,
            'name' => $role['name'],
            'description' => $role['description'],
            'access_level' => $role['access_level'],
            'is_system' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::grant($slug, $role['permissions']);
    }

    /** @param  list<string>  $keys */
    public static function grant(string $slug, array $keys): void
    {
        if (! $roleId = self::roleId($slug)) {
            return;
        }

        foreach (DB::table('permissions')->whereIn('key', $keys)->pluck('id') as $id) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
        }
    }

    /** @param  list<string>  $keys */
    public static function revoke(string $slug, array $keys): void
    {
        DB::table('permission_role')
            ->where('role_id', self::roleId($slug))
            ->whereIn('permission_id', DB::table('permissions')->whereIn('key', $keys)->pluck('id'))
            ->delete();
    }

    /** @param  list<string>  $modules */
    public static function grantModules(string $slug, array $modules): void
    {
        self::grant($slug, DB::table('permissions')->whereIn('module', $modules)->pluck('key')->all());
    }

    /** @param  list<string>  $modules */
    public static function revokeModules(string $slug, array $modules): void
    {
        self::revoke($slug, DB::table('permissions')->whereIn('module', $modules)->pluck('key')->all());
    }

    private static function roleId(string $slug): ?int
    {
        return DB::table('roles')->where('slug', $slug)->value('id');
    }
}
