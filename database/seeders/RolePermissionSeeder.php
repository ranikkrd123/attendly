<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedPermissions();

        $permissions = Permission::all()->keyBy('key');

        $roles = [
            'super_admin' => [
                'name' => 'Super Admin',
                'description' => 'Full system access across all modules.',
                'access_level' => 'admin',
                'permissions' => $permissions->keys()->all(),
            ],
            'hr' => [
                'name' => 'HR',
                'description' => 'Manage employees, attendance, leave, payroll, and HR modules.',
                'access_level' => 'admin',
                'permissions' => $this->keysForModules($permissions, [
                    'dashboard', 'employees', 'departments', 'designations', 'attendance', 'leave',
                    'holidays', 'payroll', 'salary_structures', 'assets', 'documents', 'announcements',
                    'notice_board', 'directory', 'reports',
                ]),
            ],
            'manager' => [
                'name' => 'Manager',
                'description' => 'View team data, approve leave, and access reports.',
                'access_level' => 'employee',
                'permissions' => $this->keysMatching($permissions, [
                    'dashboard.view', 'attendance.view', 'leave.view', 'leave.edit',
                    'directory.view', 'reports.view', 'announcements.view', 'notice_board.view',
                ]),
            ],
            'team_lead' => [
                'name' => 'Team Lead',
                'description' => 'View team attendance and directory.',
                'access_level' => 'employee',
                'permissions' => $this->keysMatching($permissions, [
                    'dashboard.view', 'attendance.view', 'leave.view', 'directory.view',
                    'announcements.view', 'notice_board.view',
                ]),
            ],
            'employee' => [
                'name' => 'Employee',
                'description' => 'Self-service access: own attendance, leave, payslips, and company info.',
                'access_level' => 'employee',
                'permissions' => $this->keysMatching($permissions, [
                    'dashboard.view', 'announcements.view', 'notice_board.view', 'directory.view',
                ]),
            ],
        ];

        foreach ($roles as $slug => $config) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $config['name'],
                    'description' => $config['description'],
                    'access_level' => $config['access_level'],
                    'is_system' => true,
                    'is_active' => true,
                ],
            );

            $permissionIds = collect($config['permissions'])
                ->map(fn ($key) => $permissions->get($key)?->id)
                ->filter()
                ->values()
                ->all();

            $role->permissions()->sync($permissionIds);
        }

        $admin = User::where('role', 'admin')->first();
        $superAdminRole = Role::where('slug', 'super_admin')->first();

        if ($admin && $superAdminRole && ! $admin->role_id) {
            $admin->update([
                'role_id' => $superAdminRole->id,
                'role' => 'admin',
            ]);
        }
    }

    private function seedPermissions(): void
    {
        $catalog = config('permissions', []);
        $actionLabels = [
            'view' => 'View',
            'create' => 'Create',
            'edit' => 'Edit',
            'delete' => 'Delete',
            'export' => 'Export',
            'import' => 'Import',
        ];

        foreach ($catalog as $module => $meta) {
            foreach ($meta['actions'] as $action) {
                $key = "{$module}.{$action}";

                Permission::updateOrCreate(
                    ['key' => $key],
                    [
                        'module' => $module,
                        'action' => $action,
                        'label' => ($meta['label'] ?? Str::title(str_replace('_', ' ', $module)))
                            .' — '.($actionLabels[$action] ?? ucfirst($action)),
                    ],
                );
            }
        }
    }

    /** @param  \Illuminate\Support\Collection<string, Permission>  $permissions */
    private function keysForModules($permissions, array $modules): array
    {
        return $permissions
            ->filter(fn (Permission $p) => in_array($p->module, $modules, true))
            ->keys()
            ->all();
    }

    /** @param  \Illuminate\Support\Collection<string, Permission>  $permissions */
    private function keysMatching($permissions, array $keys): array
    {
        return collect($keys)
            ->filter(fn ($key) => $permissions->has($key))
            ->values()
            ->all();
    }
}
