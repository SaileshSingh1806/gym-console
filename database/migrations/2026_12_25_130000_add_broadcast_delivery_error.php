<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gym_broadcasts', function (Blueprint $table) {
            $table->string('delivery_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gym_broadcasts', function (Blueprint $table) {
            $table->dropColumn('delivery_error');
        });
    }
};
