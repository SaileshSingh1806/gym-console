<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trainers')) {
            Schema::table('trainers', function (Blueprint $table) {
                if (! Schema::hasColumn('trainers', 'biometric_id')) {
                    $table->string('biometric_id', 64)->nullable()->after('phone');
                }
                if (! Schema::hasColumn('trainers', 'biometric_access_blocked')) {
                    $table->boolean('biometric_access_blocked')->default(false)->after('status');
                }
            });
        }

        if (Schema::hasTable('device_access_commands')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE device_access_commands MODIFY member_id BIGINT UNSIGNED NULL');
            }

            if (! Schema::hasColumn('device_access_commands', 'trainer_id')) {
                Schema::table('device_access_commands', function (Blueprint $table) {
                    $table->foreignId('trainer_id')->nullable()->after('member_id')->constrained('trainers')->cascadeOnDelete();
                    $table->index(['trainer_id', 'status']);
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('device_access_commands') && Schema::hasColumn('device_access_commands', 'trainer_id')) {
            Schema::table('device_access_commands', function (Blueprint $table) {
                $table->dropForeign(['trainer_id']);
                $table->dropIndex(['trainer_id', 'status']);
                $table->dropColumn('trainer_id');
            });
        }

        if (Schema::hasTable('trainers')) {
            Schema::table('trainers', function (Blueprint $table) {
                if (Schema::hasColumn('trainers', 'biometric_access_blocked')) {
                    $table->dropColumn('biometric_access_blocked');
                }
                if (Schema::hasColumn('trainers', 'biometric_id')) {
                    $table->dropColumn('biometric_id');
                }
            });
        }
    }
};
