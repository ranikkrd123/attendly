<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->boolean('is_active')->default(true);
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'is_active']);
        });

        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_structure_id')->constrained()->cascadeOnDelete();
            $table->enum('category', ['earning', 'deduction']);
            $table->string('name');
            $table->decimal('amount', 12, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->enum('status', ['draft', 'locked'])->default('draft');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['month', 'year']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');

            // Attendance breakdown
            $table->unsignedSmallInteger('days_in_month')->default(0);
            $table->decimal('payable_days', 5, 1)->default(0);
            $table->decimal('lop_days', 5, 1)->default(0);
            $table->decimal('present_days', 5, 1)->default(0);
            $table->decimal('paid_leave_days', 5, 1)->default(0);
            $table->decimal('unpaid_leave_days', 5, 1)->default(0);
            $table->unsignedSmallInteger('weekly_off_days')->default(0);
            $table->unsignedSmallInteger('holiday_days')->default(0);
            $table->decimal('absent_days', 5, 1)->default(0);

            // Money
            $table->decimal('gross_earnings', 12, 2)->default(0);
            $table->decimal('fixed_deductions', 12, 2)->default(0);
            $table->decimal('per_day_rate', 12, 2)->default(0);
            $table->decimal('lop_amount', 12, 2)->default(0);
            $table->decimal('net_pay', 12, 2)->default(0);

            // Component snapshot at generation time
            $table->json('earnings')->nullable();
            $table->json('deductions')->nullable();

            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index(['employee_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('salary_components');
        Schema::dropIfExists('salary_structures');
    }
};
