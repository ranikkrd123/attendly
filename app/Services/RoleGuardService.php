<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

/** Stops users from giving themselves or others more access than they hold. */
class RoleGuardService
{
    public function assertCanAssign(User $actor, User $target, ?Role $role): void
    {
        abort_if($actor->is($target), 403, 'You cannot change your own role.');
        $this->assertCanManageUser($actor, $target);

        if ($role && ! $actor->isSuperAdmin()) {
            abort_if($role->slug === 'super_admin', 403, 'Only a Super Admin can assign the Super Admin role.');
            $this->assertHolds($actor, $role->permissions()->pluck('key')->all());
        }

        if ($target->isSuperAdmin() && $role?->slug !== 'super_admin') {
            $others = User::where('id', '!=', $target->id)->where('is_active', true)
                ->whereHas('roleModel', fn ($q) => $q->where('slug', 'super_admin'))->exists();

            abort_unless($others, 422, 'This is the only active Super Admin. Assign another one first.');
        }
    }

    /** @param  list<int>|null  $permissionIds */
    public function assertCanSaveRole(User $actor, ?Role $role, ?array $permissionIds): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($role) {
            abort_if($role->slug === 'super_admin', 403, 'Only a Super Admin can change this role.');
            abort_if($actor->role_id === $role->id, 403, 'You cannot change your own role.');
            $this->assertHolds($actor, $role->permissions()->pluck('key')->all());
        }

        $this->assertHolds($actor, Permission::whereIn('id', $permissionIds ?? [])->pluck('key')->all());
    }

    /**
     * Changing someone's email, or archiving them, is enough to take over or remove
     * their account. So it needs at least as much access as they have.
     */
    public function assertCanManageUser(User $actor, User $target): void
    {
        if ($actor->isSuperAdmin() || $actor->is($target)) {
            return;
        }

        abort_if($target->isSuperAdmin(), 403, 'Only a Super Admin can manage this account.');
        $this->assertHolds($actor, $target->permissionKeys(), 'This account has access that you do not have, so you cannot manage it.');
    }

    /** @param  list<string>  $keys */
    private function assertHolds(User $actor, array $keys, string $message = 'You cannot grant permissions that you do not have.'): void
    {
        abort_if(array_diff($keys, $actor->permissionKeys()) !== [], 403, $message);
    }
}
