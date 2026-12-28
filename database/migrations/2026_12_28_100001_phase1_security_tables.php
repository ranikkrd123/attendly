<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('action', 80);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            // No foreign key: the trail must outlive whatever it describes.
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['action', 'created_at']);
            $table->index('employee_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role_id');
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->date('exit_date')->nullable()->after('joining_date');
            $table->string('exit_reason', 500)->nullable()->after('exit_date');
            $table->timestamp('archived_at')->nullable()->after('status');
            $table->foreignId('archived_by')->nullable()->after('archived_at')->constrained('users')->nullOnDelete();
            $table->unique('user_id', 'employees_user_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // The foreign key needs an index. MariaDB usually still has the original one.
            if (! Schema::hasIndex('employees', 'employees_user_id_foreign')) {
                $table->index('user_id', 'employees_user_id_foreign');
            }

            $table->dropUnique('employees_user_id_unique');
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn(['exit_date', 'exit_reason', 'archived_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'deactivated_at']);
        });

        Schema::dropIfExists('audit_logs');
    }
};
