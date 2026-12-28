<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting an employee used to delete their attendance, leave, salary and payslips,
 * including payslips in locked payrolls. The database now refuses instead.
 */
return new class extends Migration
{
    private const TABLES = [
        'attendance_punches', 'attendance_daily', 'leave_balances', 'leave_requests',
        'salary_structures', 'payroll_adjustments', 'payslips', 'employee_documents', 'asset_assignments',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['employee_id']);
                $table->foreign('employee_id')->references('id')->on('employees')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['employee_id']);
                $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
            });
        }
    }
};
