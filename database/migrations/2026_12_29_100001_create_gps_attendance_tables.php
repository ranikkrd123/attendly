<?php

use App\Support\RoleDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One Punch In and the Punch Out that belongs to it.
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained();
            $table->date('work_date');
            $table->string('status', 20);
            // The employee's ID while the session is open, otherwise empty. Being unique,
            // it makes a second open session impossible whatever the code does.
            $table->unsignedBigInteger('active_key')->nullable()->unique();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('worked_minutes')->nullable();
            $table->json('flags')->nullable();
            $table->string('review_status', 20)->default('none');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index(['work_date', 'review_status']);
        });

        // What was sent, exactly as received. Never changed afterwards.
        Schema::create('attendance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained();
            $table->foreignId('employee_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 3);
            $table->string('source', 20);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy_meters', 10, 2)->nullable();
            $table->string('location_problem', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->string('device', 100)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->uuid('idempotency_key');
            $table->timestamp('created_at')->nullable();

            $table->unique(['employee_id', 'idempotency_key']);
            $table->unique(['attendance_session_id', 'type']);
        });

        // Machine punches keep these empty and keep counting.
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->foreignId('attendance_event_id')->nullable()->unique()->constrained();
            $table->string('direction', 3)->nullable();
            $table->boolean('is_counted')->default(true);
        });

        if (DB::table('roles')->exists()) {
            RoleDefaults::syncPermissions();
            foreach (['super_admin', 'hr'] as $role) {
                RoleDefaults::grant($role, ['attendance.locations', 'attendance.review']);
            }
        }
    }

    public function down(): void
    {
        if (DB::table('attendance_events')->exists()) {
            throw new RuntimeException('GPS attendance has been recorded, so these tables cannot be removed.');
        }

        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_event_id');
        });
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropColumn(['direction', 'is_counted']);
        });
        Schema::dropIfExists('attendance_events');
        Schema::dropIfExists('attendance_sessions');
        DB::table('permissions')->whereIn('key', ['attendance.locations', 'attendance.review'])->delete();
    }
};
