<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Tests\HrmsTestCase;

/** Assets, Announcements, Notice Board and Directory are not in the client specification. */
class RemovedModulesTest extends HrmsTestCase
{
    public function test_the_removed_modules_have_no_api(): void
    {
        $admin = $this->user('super_admin');

        foreach (['assets', 'assets/my', 'announcements', 'notices', 'directory', 'directory/org-chart'] as $path) {
            $this->as($admin)->getJson("/api/{$path}")->assertNotFound();
        }
    }

    public function test_permissions_left_from_a_removed_module_are_ignored(): void
    {
        $admin = $this->user('super_admin');
        $hr = Role::where('slug', 'hr')->firstOrFail();
        $before = [$hr->permissions()->count(), Permission::inUse()->count()];

        // An existing install still has this row and grant.
        $old = Permission::create(['module' => 'assets', 'action' => 'view', 'key' => 'assets.view', 'label' => 'Assets']);
        DB::table('permission_role')->insert(['role_id' => $hr->id, 'permission_id' => $old->id]);

        $this->assertSame($before, [$hr->permissions()->count(), Permission::inUse()->count()]);
        $this->assertFalse($this->user('hr')->hasPermission('assets.view'));
        $this->as($admin)->getJson('/api/roles/stats')->assertOk()->assertJsonPath('total_permissions', $before[1]);
        $this->as($admin)->getJson("/api/roles/{$hr->id}")->assertOk()->assertJsonMissing(['key' => 'assets.view']);
    }
}
