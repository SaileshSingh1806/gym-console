<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('steam_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->date('booking_date');
            $table->unsignedTinyInteger('slot_hour'); // 8,9,10,11,17,18,19,20,21
            $table->string('status', 20)->default('BOOKED'); // BOOKED, ATTENDED, CANCELLED
            $table->timestamp('cancelled_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'booking_date', 'slot_hour', 'status'], 'steam_slot_lookup_idx');
            $table->index(['tenant_id', 'member_id', 'booking_date'], 'steam_member_day_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('steam_bookings');
    }
};
