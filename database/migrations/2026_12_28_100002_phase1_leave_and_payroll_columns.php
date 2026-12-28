<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending')->change();
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->boolean('exception_requested')->default(false)->after('days');
            $table->string('override_reason', 500)->nullable()->after('admin_remarks');
            $table->foreignId('cancelled_by')->nullable()->after('override_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            $table->string('cancel_reason', 500)->nullable()->after('cancelled_at');
        });

        // One row per day actually charged. It records which year's balance paid for
        // the day and what attendance looked like before, so a cancellation can put
        // back exactly what the approval changed.
        Schema::create('leave_request_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('leave_date');
            $table->unsignedSmallInteger('balance_year');
            $table->decimal('fraction', 2, 1);
            $table->boolean('is_paid');
            $table->json('attendance_before')->nullable();
            $table->timestamps();

            $table->unique(['leave_request_id', 'leave_date']);
            $table->index(['employee_id', 'leave_date']);
        });

        Schema::table('attendance_daily', function (Blueprint $table) {
            $table->foreignId('leave_request_id')->nullable()->after('import_batch_id')->constrained()->nullOnDelete();
        });

        Schema::table('salary_structures', function (Blueprint $table) {
            // Set when a later revision replaces this one from the same date or earlier.
            $table->timestamp('superseded_at')->nullable()->after('is_active');
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->timestamp('calculated_at')->nullable()->after('generated_by');
        });

        Schema::table('payslips', function (Blueprint $table) {
            // Days before joining or after exit. Existing payslips keep 0.
            $table->decimal('not_employed_days', 5, 1)->default(0)->after('absent_days');
            $table->decimal('not_employed_amount', 12, 2)->default(0)->after('lop_amount');
        });

        // Old replaced structures whose date is not earlier than their replacement
        // were corrections, not history, so payroll must not pick them.
        foreach (DB::table('salary_structures')->where('is_active', false)->get() as $old) {
            $replaced = DB::table('salary_structures')
                ->where('employee_id', $old->employee_id)
                ->where('id', '>', $old->id)
                ->where('effective_from', '<=', $old->effective_from)
                ->exists();

            if ($replaced) {
                DB::table('salary_structures')->where('id', $old->id)->update(['superseded_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (DB::table('leave_requests')->where('status', 'cancelled')->exists()) {
            throw new RuntimeException('Cancelled leave requests exist; rolling back would lose them.');
        }

        Schema::table('payslips', fn (Blueprint $table) => $table->dropColumn(['not_employed_days', 'not_employed_amount']));
        Schema::table('payroll_runs', fn (Blueprint $table) => $table->dropColumn('calculated_at'));
        Schema::table('salary_structures', fn (Blueprint $table) => $table->dropColumn('superseded_at'));
        Schema::table('attendance_daily', fn (Blueprint $table) => $table->dropConstrainedForeignId('leave_request_id'));
        Schema::dropIfExists('leave_request_days');
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['exception_requested', 'override_reason', 'cancelled_at', 'cancel_reason']);
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->change();
        });
    }
};
