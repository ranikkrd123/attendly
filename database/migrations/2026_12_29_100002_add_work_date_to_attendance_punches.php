<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The shift day, when it is not the punch's own date: a phone punch after midnight.
        // Existing punches keep it empty and keep belonging to their own date.
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->date('work_date')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('attendance_punches')->whereNotNull('work_date')->exists()) {
            throw new RuntimeException('Overnight punches have been recorded, so their shift day cannot be removed.');
        }

        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropColumn('work_date');
        });
    }
};
