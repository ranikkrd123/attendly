<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Says what a payroll run is (demo, unverified, live) without changing the run itself.
 * Rows are only added; the newest one applies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_classifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->string('label', 20);
            $table->string('reason', 500);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_classifications');
    }
};
