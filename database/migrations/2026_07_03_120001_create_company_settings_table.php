<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();

            // Company profile
            $table->string('company_name')->default('Personal HRMS');
            $table->string('legal_name')->nullable();
            $table->string('registration_number')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('pincode', 10)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();

            // Regional
            $table->string('timezone')->default('Asia/Kolkata');
            $table->string('currency', 3)->default('INR');
            $table->string('currency_symbol', 5)->default('₹');
            $table->string('date_format')->default('d-m-Y');

            // Working days (JSON array: mon, tue, wed, thu, fri, sat, sun)
            $table->json('working_days')->nullable();

            // SMTP / mail
            $table->string('smtp_host')->nullable();
            $table->unsignedSmallInteger('smtp_port')->nullable();
            $table->string('smtp_username')->nullable();
            $table->text('smtp_password')->nullable();
            $table->string('smtp_encryption')->nullable(); // tls, ssl, or null
            $table->string('mail_from_address')->nullable();
            $table->string('mail_from_name')->nullable();

            // Branding
            $table->string('app_display_name')->default('Personal HRMS');
            $table->string('primary_color', 7)->default('#2563eb');
            $table->string('logo_url')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
