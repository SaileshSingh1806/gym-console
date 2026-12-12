<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trainers') && ! Schema::hasColumn('trainers', 'is_night_shift')) {
            Schema::table('trainers', function (Blueprint $table) {
                $table->boolean('is_night_shift')->default(false)->after('biometric_access_blocked');
            });
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'is_night_shift')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_night_shift')->default(false)->after('attendance_machine_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('trainers') && Schema::hasColumn('trainers', 'is_night_shift')) {
            Schema::table('trainers', function (Blueprint $table) {
                $table->dropColumn('is_night_shift');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_night_shift')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_night_shift');
            });
        }
    }
};
