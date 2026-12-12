<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'attendance_machine_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('attendance_machine_id', 64)->nullable()->after('phone');
            });
        }

        if (Schema::hasTable('trainers') && ! Schema::hasColumn('trainers', 'attendance_machine_id')) {
            Schema::table('trainers', function (Blueprint $table) {
                $table->string('attendance_machine_id', 64)->nullable()->after('biometric_id');
            });
        }

        if (! Schema::hasTable('staff_attendance_logs')) {
            Schema::create('staff_attendance_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('trainer_id')->nullable()->constrained('trainers')->nullOnDelete();
                $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
                $table->string('machine_user_id', 64);
                $table->string('machine_user_name', 120)->nullable();
                $table->dateTime('punch_time');
                $table->date('punch_date');
                $table->string('source', 32)->default('z305_bridge');
                $table->json('raw_payload')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'punch_date']);
                $table->index(['tenant_id', 'machine_user_id', 'punch_time'], 'staff_att_machine_time_idx');
                $table->index(['tenant_id', 'user_id', 'punch_date']);
                $table->index(['tenant_id', 'trainer_id', 'punch_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendance_logs');

        if (Schema::hasTable('trainers') && Schema::hasColumn('trainers', 'attendance_machine_id')) {
            Schema::table('trainers', function (Blueprint $table) {
                $table->dropColumn('attendance_machine_id');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'attendance_machine_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('attendance_machine_id');
            });
        }
    }
};
