<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('device_access_commands')) {
            Schema::create('device_access_commands', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
                $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
                $table->string('employee_no', 64);
                $table->string('action', 16); // block | unblock
                $table->string('status', 20)->default('pending'); // pending | completed | failed | cancelled
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->text('last_error')->nullable();
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['tenant_id', 'status', 'id']);
                $table->index(['member_id', 'status']);
            });
        }

        if (! Schema::hasColumn('members', 'biometric_access_blocked')) {
            Schema::table('members', function (Blueprint $table) {
                $table->boolean('biometric_access_blocked')->default(false)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('members', 'biometric_access_blocked')) {
            Schema::table('members', function (Blueprint $table) {
                $table->dropColumn('biometric_access_blocked');
            });
        }

        Schema::dropIfExists('device_access_commands');
    }
};
