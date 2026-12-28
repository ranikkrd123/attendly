<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Global statutory settings (single row).
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('pf_enabled')->default(true);
            $table->decimal('pf_rate', 5, 2)->default(12.00);
            $table->decimal('pf_wage_ceiling', 12, 2)->default(15000);
            $table->boolean('esi_enabled')->default(true);
            $table->decimal('esi_rate', 5, 2)->default(0.75);
            $table->decimal('esi_gross_ceiling', 12, 2)->default(21000);
            $table->boolean('pt_enabled')->default(true);
            $table->decimal('pt_amount', 12, 2)->default(200);
            $table->decimal('pt_gross_threshold', 12, 2)->default(15000);
            $table->timestamps();
        });

        // Per-month bonus / one-off adjustments.
        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->enum('category', ['earning', 'deduction']);
            $table->string('name');
            $table->decimal('amount', 12, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['month', 'year', 'employee_id']);
        });

        Schema::table('salary_structures', function (Blueprint $table) {
            $table->boolean('pf_applicable')->default(true)->after('is_active');
            $table->boolean('esi_applicable')->default(true)->after('pf_applicable');
            $table->boolean('pt_applicable')->default(true)->after('esi_applicable');
            $table->decimal('tds_amount', 12, 2)->default(0)->after('pt_applicable');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->string('bank_name')->nullable()->after('date_of_birth');
            $table->string('bank_account_no')->nullable()->after('bank_name');
            $table->string('bank_ifsc')->nullable()->after('bank_account_no');
        });

        Schema::table('payslips', function (Blueprint $table) {
            $table->decimal('regular_gross', 12, 2)->default(0)->after('gross_earnings');
            $table->decimal('bonus_total', 12, 2)->default(0)->after('regular_gross');
            $table->decimal('statutory_total', 12, 2)->default(0)->after('fixed_deductions');
            $table->decimal('other_deductions', 12, 2)->default(0)->after('statutory_total');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type')->default('info');
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');

        Schema::table('payslips', function (Blueprint $table) {
            $table->dropColumn(['regular_gross', 'bonus_total', 'statutory_total', 'other_deductions']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'bank_account_no', 'bank_ifsc']);
        });

        Schema::table('salary_structures', function (Blueprint $table) {
            $table->dropColumn(['pf_applicable', 'esi_applicable', 'pt_applicable', 'tds_amount']);
        });

        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payroll_settings');
    }
};
