<?php

use App\Services\WorkoutPlanAssignmentArchiver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_plan_assignment_archives', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workout_plan_id')->unique();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('member_id')->index();
            $table->timestamp('archived_at');
        });

        app(WorkoutPlanAssignmentArchiver::class)->archiveForTenantName('ARMOUR 24-7 GYM');
    }

    public function down(): void
    {
        if (! Schema::hasTable('workout_plan_assignment_archives')) {
            return;
        }

        app(WorkoutPlanAssignmentArchiver::class)->restoreAll();

        Schema::dropIfExists('workout_plan_assignment_archives');
    }
};
