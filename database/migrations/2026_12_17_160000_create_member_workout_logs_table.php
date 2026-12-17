<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_workout_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            // Signed IDs support the read-only starter plans. Snapshots preserve history if a plan changes.
            $table->bigInteger('plan_id');
            $table->bigInteger('exercise_id');
            $table->string('plan_title');
            $table->string('exercise_name');
            $table->string('training_day');
            $table->date('logged_on');
            $table->unsignedSmallInteger('set_number');
            $table->string('tracking_type', 12);
            $table->unsignedSmallInteger('reps')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->decimal('weight_kg', 7, 2)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'member_id', 'logged_on', 'plan_id', 'exercise_id', 'set_number'], 'member_workout_set_unique');
            $table->index(['tenant_id', 'member_id', 'plan_id', 'exercise_id', 'logged_on'], 'member_workout_previous_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_workout_logs');
    }
};
