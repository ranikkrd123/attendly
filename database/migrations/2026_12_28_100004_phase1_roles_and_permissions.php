<?php

use App\Support\RoleDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the Payroll Admin role and the new permissions to an existing install.
 * A fresh install has no roles yet and gets them from RolePermissionSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('roles')->exists()) {
            return;
        }

        RoleDefaults::syncPermissions();

        $roleId = fn (string $slug) => DB::table('roles')->where('slug', $slug)->value('id');

        if (! $roleId('payroll_admin')) {
            RoleDefaults::createRole('payroll_admin');
        }

        // Super Admin always holds everything.
        RoleDefaults::grant('super_admin', DB::table('permissions')->pluck('key')->all());

        // HR keeps its people modules. Payroll and salary now need an explicit grant.
        RoleDefaults::grant('hr', ['leave.approve', 'leave.override']);
        RoleDefaults::revokeModules('hr', ['payroll', 'salary_structures']);

        // Managers decide leave through leave.approve; leave.edit now means leave types.
        RoleDefaults::grant('manager', ['leave.approve']);
        RoleDefaults::revoke('manager', ['leave.edit']);

        // Accounts created before roles existed: write down the access they already
        // have, because an account without a role no longer gets any admin access.
        DB::table('users')->whereNull('role_id')->where('role', 'admin')->update(['role_id' => $roleId('super_admin')]);
        DB::table('users')->whereNull('role_id')->where('role', 'employee')->update(['role_id' => $roleId('employee')]);
    }

    public function down(): void
    {
        $payrollAdmin = DB::table('roles')->where('slug', 'payroll_admin')->value('id');

        if (! $payrollAdmin) {
            return;
        }

        if (DB::table('users')->where('role_id', $payrollAdmin)->exists()) {
            throw new RuntimeException('Move users out of the Payroll Admin role before rolling back.');
        }

        RoleDefaults::grantModules('hr', ['payroll', 'salary_structures']);
        RoleDefaults::grant('manager', ['leave.edit']);
        DB::table('roles')->where('id', $payrollAdmin)->delete();
        DB::table('permissions')->whereIn('key', ['leave.approve', 'leave.override', 'payroll.lock', 'audit_logs.view'])->delete();
    }
};
