<?php

namespace App\Services;

use App\Models\WorkoutExercise;
use App\Models\WorkoutPlan;
use Illuminate\Support\Collection;

class GeneralWorkoutLibrary
{
    /**
     * Starter plans are read-only, tenant-neutral defaults when a gym has no
     * corresponding shared template. Negative IDs are reserved for local progress.
     */
    public static function plans(int $tenantId, ?int $memberId = null): Collection
    {
        $schedule = [
            ['Bench Press', 'Incline Dumbbell Press', 'Seated Machine Chest Press', 'Pec Deck Fly', 'Incline Cable Fly', 'Cable Rope Pullover', 'Elevated push up'],
            ['Lat Pulldown', 'Seated Cable Row Neutral Grip', 'Single Arm Seated Cable Row', 'Close Grip Lat Pulldown', 'Seated Cable Row Wide Grip', 'Cable Rope Face Pull', 'Back Extension - Hyperextension'],
            ['Dumbbell Squat', 'Leg Press', 'Leg Extension', 'Seated Leg Curl', 'Walking Lunges', 'Hack Squat', 'Seated Calf Raise Machine'],
            ['Dumbbell Shoulder Press', 'Machine Shoulder Press', 'Cable Lateral Raise', 'Machine Lateral Raise', 'Dumbbell Front Raise', 'Machine Reverse Fly', 'Dumbbell Shrug'],
            ['Dumbbell Bicep Curl Standing', 'Hammer Curls', 'Seated Dumbbell Curl', 'Machine Bicep Curl', 'Cable Rope Tricep Pushdown', 'Overhead Cable Rope Extension', 'Bench Dips'],
            ['Knee raise marches', 'Step-Ups (Bodyweight)', 'Mountain Climbers', 'Crunches', 'Leg Raises', 'Dead Bug', 'Plank'],
        ];
        $rotationOffset = $memberId === null ? 0 : max(0, $memberId - 1) % count($schedule);
        $schedule = array_merge(array_slice($schedule, $rotationOffset), array_slice($schedule, 0, $rotationOffset));
        $goal = 'general_fitness';

        $templates = WorkoutPlan::where('tenant_id', $tenantId)
            ->where('is_template', true)
            ->whereNull('member_id')
            ->where('goal', $goal)
            ->with(['exercises', 'trainer'])
            ->orderByDesc('id')
            ->get()
            ->filter(static fn (WorkoutPlan $plan): bool => $plan->exercises->isNotEmpty());

        if ($templates->isNotEmpty()) {
            return $templates->values();
        }

        $planId = -101;
        $plan = new WorkoutPlan([
            'tenant_id' => $tenantId,
            'title' => 'Beginner Workout Plan',
            'goal' => $goal,
            'level' => 'Beginner',
            'notes' => 'Start with a comfortable resistance and focus on controlled movement. This plan is suitable for all beginners. Ask a trainer to check your form or suggest an easier alternative when needed.',
        ]);
        $plan->id = $planId;

        $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        $timed = ['Knee raise marches', 'Step-Ups (Bodyweight)', 'Mountain Climbers', 'Dead Bug', 'Plank'];
        $exercises = collect();

        foreach ($schedule as $dayIndex => $names) {
            foreach ($names as $index => $name) {
                $isTimed = in_array($name, $timed, true);
                $exercise = new WorkoutExercise([
                    'day' => $days[$dayIndex],
                    'exercise_name' => $name,
                    'sets' => 3,
                    'reps' => $isTimed ? null : '10-12',
                    'tracking_type' => $isTimed ? 'time' : 'reps',
                    'duration_seconds' => $isTimed ? 30 : null,
                    'rest_seconds' => $dayIndex === 5 ? 30 : 60,
                    'sort_order' => $index,
                ]);
                $exercise->id = $planId * 1000 - $dayIndex * 100 - $index;
                $exercises->push($exercise);
            }
        }

        $plan->setRelation('exercises', $exercises);
        $plan->setRelation('trainer', null);

        return collect([$plan]);
    }
}
