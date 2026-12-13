<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('gym_service_bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamp('paid_at')->nullable();
        });
        Schema::table('inventory_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->boolean('is_sale')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('gym_service_bookings', fn (Blueprint $table) => $table->dropColumn(['branch_id', 'paid_at']));
        Schema::table('inventory_logs', fn (Blueprint $table) => $table->dropColumn(['branch_id', 'is_sale']));
    }
};
