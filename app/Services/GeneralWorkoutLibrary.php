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
    public static function plans(int $tenantId): Collection
    {
        $strength = [
            ['Bench Press', 'Incline Dumbbell Press', 'Pec Deck Fly', 'Dumbbell Shoulder Press', 'Cable Lateral Raise', 'Cable Rope Tricep Pushdown'],
            ['Lat Pulldown', 'Seated Cable Row Neutral Grip', 'Single Arm Seated Cable Row', 'Cable Rope Face Pull', 'Dumbbell Bicep Curl Standing', 'Hammer Curls'],
            ['Dumbbell Squat', 'Leg Press', 'Leg Extension', 'Seated Leg Curl', 'Seated Calf Raise Machine', 'Plank'],
            ['Incline Barbell Press', 'Seated Machine Chest Press', 'Incline Cable Fly', 'Machine Shoulder Press', 'Machine Lateral Raise', 'Overhead Cable Rope Extension'],
            ['Close Grip Lat Pulldown', 'Seated Cable Row Wide Grip', 'Single Arm Seated Cable Row', 'Machine Reverse Fly', 'Seated Dumbbell Curl', 'Hammer Curls'],
            ['Romanian Deadlift', 'Hack Squat', 'Walking Lunges', 'Lying Leg Curl', 'Seated Calf Raises', 'Dead Bug'],
        ];
        $fitness = [
            ['Seated Machine Chest Press', 'Lat Pulldown', 'Seated Cable Row Neutral Grip', 'Dumbbell Shoulder Press'],
            ['Knee raise marches', 'Step-Ups (Bodyweight)', 'Dead Bug', 'Plank'],
            ['Leg Press', 'Goblet squat', 'Seated Leg Curl', 'Seated Calf Raises'],
            ['Incline Machine Press', 'Seated Cable Row Neutral Grip', 'Cable Lateral Raise', 'Dumbbell Bicep Curl Standing'],
            ['Knee raise marches', 'Step-Ups (Bodyweight)', 'Bird Dog', 'Plank'],
            ['Dumbbell Squat', 'Seated Machine Chest Press', 'Seated Cable Row Neutral Grip', 'Kettlebell Farmer Carry'],
        ];
        $conditioning = [
            ['Seated Machine Chest Press', 'Lat Pulldown', 'Seated Cable Row Neutral Grip', 'Knee raise marches', 'Step-Ups (Bodyweight)'],
            ['Knee raise marches', 'Step-Ups (Bodyweight)', 'Bird Dog', 'Dead Bug', 'Plank'],
            ['Leg Press', 'Goblet squat', 'Seated Leg Curl', 'Seated Calf Raises', 'Step-Ups (Bodyweight)'],
            ['Incline Machine Press', 'Seated Cable Row Neutral Grip', 'Cable Lateral Raise', 'Knee raise marches', 'Kettlebell Farmer Carry'],
            ['Step-Ups (Bodyweight)', 'Knee raise marches', 'Dead Bug', 'Bird Dog', 'Plank'],
            ['Dumbbell Squat', 'Seated Machine Chest Press', 'Seated Cable Row Neutral Grip', 'Kettlebell Farmer Carry', 'Step-Ups (Bodyweight)'],
        ];
        $definitions = [
            'muscle_gain' => ['Weight Gain', $strength],
            'weight_loss' => ['Weight Loss', $conditioning],
            'general_fitness' => ['Stay Fit', $fitness],
        ];

        $templates = WorkoutPlan::where('tenant_id', $tenantId)
            ->where('is_template', true)
            ->whereNull('member_id')
            ->whereIn('goal', array_keys($definitions))
            ->with(['exercises', 'trainer'])
            ->orderByDesc('id')
            ->get()
            ->filter(static fn (WorkoutPlan $plan): bool => $plan->exercises->isNotEmpty());

        $plans = collect();
        $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        $timed = ['Plank', 'Dead Bug', 'Bird Dog', 'Knee raise marches', 'Step-Ups (Bodyweight)', 'Kettlebell Farmer Carry'];

        foreach ($definitions as $goal => [$title, $schedule]) {
            $matching = $templates->where('goal', $goal);
            if ($matching->isNotEmpty()) {
                $plans = $plans->concat($matching);

                continue;
            }

            $planId = -100 - count($definitions) - array_search($goal, array_keys($definitions), true);
            $plan = new WorkoutPlan([
                'tenant_id' => $tenantId,
                'title' => $title,
                'goal' => $goal,
                'level' => 'General',
                'notes' => 'Start with a comfortable resistance. Beginners can train three non-consecutive days and build up gradually. Ask your trainer for exercise alternatives.',
            ]);
            $plan->id = $planId;
            $exercises = collect();
            foreach ($schedule as $dayIndex => $names) {
                foreach ($names as $index => $name) {
                    $isTimed = in_array($name, $timed, true);
                    $exercise = new WorkoutExercise([
                        'day' => $days[$dayIndex],
                        'exercise_name' => $name,
                        'sets' => $goal === 'muscle_gain' ? 3 : 2,
                        'reps' => $isTimed ? null : '10-12',
                        'tracking_type' => $isTimed ? 'time' : 'reps',
                        'duration_seconds' => $isTimed ? 30 : null,
                        'rest_seconds' => 60,
                        'sort_order' => $index,
                    ]);
                    $exercise->id = $planId * 1000 - $dayIndex * 100 - $index;
                    $exercises->push($exercise);
                }
            }
            $plan->setRelation('exercises', $exercises);
            $plan->setRelation('trainer', null);
            $plans->push($plan);
        }

        return $plans->values();
    }
}
