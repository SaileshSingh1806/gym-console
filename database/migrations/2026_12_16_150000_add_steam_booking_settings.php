<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gym_classes', function (Blueprint $table) {
            $table->unsignedSmallInteger('steam_advance_hours')->nullable();
        });
        Schema::table('class_schedules', function (Blueprint $table) {
            $table->string('steam_access', 10)->nullable();
            $table->date('steam_blocked_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('class_schedules', function (Blueprint $table) {
            $table->dropColumn(['steam_access', 'steam_blocked_date']);
        });
        Schema::table('gym_classes', function (Blueprint $table) {
            $table->dropColumn('steam_advance_hours');
        });
    }
};
