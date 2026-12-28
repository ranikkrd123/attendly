<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('whatsapp_phone', 20)->nullable()->after('phone');
            $table->timestamp('profile_completed_at')->nullable()->after('status');
            $table->timestamp('profile_reminder_sent_at')->nullable()->after('profile_completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_phone', 'profile_completed_at', 'profile_reminder_sent_at']);
        });
    }
};
