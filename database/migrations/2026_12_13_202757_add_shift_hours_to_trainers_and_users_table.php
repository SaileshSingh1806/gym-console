<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainers', function (Blueprint $table) {
            if (! Schema::hasColumn('trainers', 'shift_hours')) {
                $table->decimal('shift_hours', 4, 2)->nullable()->after('is_night_shift');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'shift_hours')) {
                $table->decimal('shift_hours', 4, 2)->nullable()->after('is_night_shift');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trainers', function (Blueprint $table) {
            if (Schema::hasColumn('trainers', 'shift_hours')) {
                $table->dropColumn('shift_hours');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'shift_hours')) {
                $table->dropColumn('shift_hours');
            }
        });
    }
};
