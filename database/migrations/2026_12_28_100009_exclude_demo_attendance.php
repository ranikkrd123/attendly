<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Says whether punches from a source count. Rows are only added; the newest one
        // per source applies, and a source without a row counts.
        Schema::create('attendance_source_rules', function (Blueprint $table) {
            $table->id();
            $table->string('source')->index();
            $table->boolean('is_excluded');
            $table->string('reason', 500);
            $table->timestamp('created_at')->nullable();
        });

        // A day built only from excluded punches: kept, but hidden from every calculation.
        Schema::table('attendance_daily', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
        });

        // A real punch must not be refused because a demo punch has the same second.
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->unique(['employee_id', 'punch_datetime', 'source'], 'attendance_punches_employee_time_source_unique');
        });
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropUnique(['employee_id', 'punch_datetime']);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->unique(['employee_id', 'punch_datetime']);
        });
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropUnique('attendance_punches_employee_time_source_unique');
        });
        Schema::table('attendance_daily', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
        Schema::dropIfExists('attendance_source_rules');
    }
};
