<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\RoleDefaults;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        RoleDefaults::syncPermissions();

        foreach (RoleDefaults::roles() as $slug => $config) {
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

            $role->permissions()->sync(Permission::whereIn('key', $config['permissions'])->pluck('id'));
        }

        // An account without a role has no admin access, so give the first admin one.
        User::where('role', 'admin')->whereNull('role_id')
            ->update(['role_id' => Role::where('slug', 'super_admin')->value('id')]);
    }
}
