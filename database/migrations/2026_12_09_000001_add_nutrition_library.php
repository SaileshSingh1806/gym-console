<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('nutrition_library_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('diet_plan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('pdf_path')->nullable();
            $table->string('title', 160)->nullable();
            $table->string('goal', 20);
            $table->string('preference', 10);
            $table->unique(['tenant_id', 'goal', 'preference']);
        });
        Schema::create('nutrition_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->foreignId('gym_service_booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('ends_on');
            $table->foreignId('granted_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'member_id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('nutrition_entitlements');
        Schema::dropIfExists('nutrition_library_slots');
    }
};
