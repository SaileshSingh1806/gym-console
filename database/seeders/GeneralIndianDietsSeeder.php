<?php

namespace Database\Seeders;

use App\Models\DietMeal;
use App\Models\DietPlan;
use Illuminate\Database\Seeder;

class GeneralIndianDietsSeeder extends Seeder
{
    public function run(): void
    {
        // Optionally target a single tenant via GENERAL_DIET_TENANT_ID env var.
        $tenantId = env('GENERAL_DIET_TENANT_ID');
        if ($tenantId) {
            self::seedForTenant((int) $tenantId);
        }
    }

    /**
     * Seed the 6 standard Indian general diet plans idempotently for a tenant.
     *
     * @return array<int, DietPlan>
     */
    public static function seedForTenant(int $tenantId): array
    {
        $plans = self::definitions();
        $created = [];

        foreach ($plans as $planData) {
            $plan = DietPlan::withoutGlobalScopes()->updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'title' => $planData['title'],
                ],
                [
                    'member_id' => null,
                    'trainer_id' => null,
                    'is_template' => true,
                    'is_general' => true,
                    'guidelines' => $planData['guidelines'],
                ]
            );

            DietMeal::where('diet_plan_id', $plan->id)->delete();

            $order = 1;
            foreach ($planData['meals'] as $meal) {
                DietMeal::create([
                    'diet_plan_id' => $plan->id,
                    'meal_type' => $meal['meal_type'],
                    'recommended_time' => $meal['recommended_time'],
                    'meal_name' => $meal['meal_name'],
                    'items_description' => $meal['items_description'],
                    'sort_order' => $order++,
                ]);
            }

            $created[] = $plan->fresh('meals');
        }

        return $created;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'title' => 'Indian Vegetarian Diet Plan — Weight Loss',
                'guidelines' => "Recommended Foods:\n• Cucumber, tomatoes, carrots\n• Broccoli, spinach, bottle gourd\n• Moong dal, chickpeas, rajma\n• Curd and paneer in suitable portions\n• Oats and porridge\n• Guava, apple, papaya\n• Roasted chana",
                'meals' => [
                    ['meal_type' => 'morning_snack', 'recommended_time' => '06:30:00', 'meal_name' => 'Early Morning', 'items_description' => '1 glass of water'],
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:30:00', 'meal_name' => 'Breakfast', 'items_description' => 'Vegetable poha OR oats OR 2 moong dal chillas'],
                    ['meal_type' => 'morning_snack', 'recommended_time' => '11:00:00', 'meal_name' => 'Mid-Morning', 'items_description' => '1 apple OR guava OR papaya'],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:30:00', 'meal_name' => 'Lunch', 'items_description' => '2 chapatis; 1 bowl dal; vegetables; salad; curd'],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:00:00', 'meal_name' => 'Evening Snack', 'items_description' => 'Green tea (optional) + roasted chana'],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:00:00', 'meal_name' => 'Dinner', 'items_description' => '2 chapatis; paneer OR dal; vegetables; salad'],
                    ['meal_type' => 'post_workout', 'recommended_time' => '22:00:00', 'meal_name' => 'Before Bed', 'items_description' => 'Unsweetened milk if hungry'],
                ],
            ],
            [
                'title' => 'Indian Non-Vegetarian Diet Plan — Weight Loss',
                'guidelines' => "Recommended Foods:\n• Eggs\n• Skinless chicken\n• Fish\n• Dal, chickpeas and rajma\n• Low-fat curd\n• Non-starchy vegetables and salads\n• Whole grains in suitable portions",
                'meals' => [
                    ['meal_type' => 'morning_snack', 'recommended_time' => '06:30:00', 'meal_name' => 'Early Morning', 'items_description' => '1 glass of water'],
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:30:00', 'meal_name' => 'Breakfast', 'items_description' => '2 boiled eggs + vegetables OR vegetable oats / moong dal chilla'],
                    ['meal_type' => 'morning_snack', 'recommended_time' => '11:00:00', 'meal_name' => 'Mid-Morning', 'items_description' => '1 apple OR guava OR papaya'],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:30:00', 'meal_name' => 'Lunch', 'items_description' => '2 chapatis; grilled chicken (about 100–120 g cooked) OR fish; vegetables; salad; curd'],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:00:00', 'meal_name' => 'Evening Snack', 'items_description' => 'Green tea (optional) + roasted chana OR plain curd'],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:00:00', 'meal_name' => 'Dinner', 'items_description' => 'Grilled fish/chicken (about 100–120 g cooked) OR 2-egg vegetable omelette; vegetables + 1–2 chapatis'],
                    ['meal_type' => 'post_workout', 'recommended_time' => '22:00:00', 'meal_name' => 'Before Bed', 'items_description' => 'Unsweetened milk if hungry'],
                ],
            ],
            [
                'title' => 'Indian Vegetarian Diet Plan — Weight Gain',
                'guidelines' => "Recommended Foods:\n• Banana, mango, chikoo\n• Milk, curd, paneer\n• Almonds, walnuts, peanuts\n• Oats and porridge\n• Rajma, chickpeas, soybeans\n• Rice and potatoes\n• Peanut butter",
                'meals' => [
                    ['meal_type' => 'morning_snack', 'recommended_time' => '06:30:00', 'meal_name' => 'Early Morning', 'items_description' => '1 glass milk; 5 almonds; 2 walnuts'],
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:30:00', 'meal_name' => 'Breakfast', 'items_description' => '2 paneer parathas OR oats; 1 banana'],
                    ['meal_type' => 'morning_snack', 'recommended_time' => '11:00:00', 'meal_name' => 'Mid-Morning', 'items_description' => '1 seasonal fruit; a handful of peanuts'],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:30:00', 'meal_name' => 'Lunch', 'items_description' => '3 chapatis; 1 bowl dal; rice; vegetables; curd'],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:00:00', 'meal_name' => 'Evening Snack', 'items_description' => 'Banana shake OR peanut butter sandwich'],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:00:00', 'meal_name' => 'Dinner', 'items_description' => '3 chapatis; paneer curry; salad'],
                    ['meal_type' => 'post_workout', 'recommended_time' => '22:00:00', 'meal_name' => 'Before Bed', 'items_description' => '1 glass milk, if desired'],
                ],
            ],
            [
                'title' => 'Indian Non-Vegetarian Diet Plan — Weight Gain',
                'guidelines' => "Recommended Foods:\n• Eggs\n• Chicken (prefer grilled, roasted or lightly cooked)\n• Fish\n• Milk, curd and paneer\n• Oats and whole grains\n• Nuts, seeds and peanut butter\n• Dal, rajma and chickpeas",
                'meals' => [
                    ['meal_type' => 'morning_snack', 'recommended_time' => '06:30:00', 'meal_name' => 'Early Morning', 'items_description' => '1 glass milk; 5 almonds; 2 walnuts'],
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:30:00', 'meal_name' => 'Breakfast', 'items_description' => '2–3 eggs (boiled/omelette) + whole-wheat toast OR oats + 1 banana'],
                    ['meal_type' => 'morning_snack', 'recommended_time' => '11:00:00', 'meal_name' => 'Mid-Morning', 'items_description' => '1 seasonal fruit + handful of peanuts'],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:30:00', 'meal_name' => 'Lunch', 'items_description' => '3 chapatis or rice; chicken curry (about 120–150 g cooked) OR fish; dal; vegetables; curd'],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:00:00', 'meal_name' => 'Evening Snack', 'items_description' => 'Banana shake OR peanut butter sandwich'],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:00:00', 'meal_name' => 'Dinner', 'items_description' => '3 chapatis or rice; grilled chicken/fish (about 120–150 g cooked) OR egg curry; salad'],
                    ['meal_type' => 'post_workout', 'recommended_time' => '22:00:00', 'meal_name' => 'Before Bed', 'items_description' => '1 glass of milk, if desired'],
                ],
            ],
            [
                'title' => 'Indian Vegetarian Diet Plan — Weight Maintenance',
                'guidelines' => "Recommended Foods:\n• Seasonal fruits and vegetables\n• Dal, paneer, milk and curd\n• Chapati, rice and oats\n• Nuts and seeds\n• Fresh salads\n• Sprouts and legumes\n• Whole grains",
                'meals' => [
                    ['meal_type' => 'morning_snack', 'recommended_time' => '06:30:00', 'meal_name' => 'Early Morning', 'items_description' => '1 glass of water; 5 almonds'],
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:30:00', 'meal_name' => 'Breakfast', 'items_description' => '2 vegetable chillas OR poha OR upma'],
                    ['meal_type' => 'morning_snack', 'recommended_time' => '11:00:00', 'meal_name' => 'Mid-Morning', 'items_description' => '1 seasonal fruit'],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:30:00', 'meal_name' => 'Lunch', 'items_description' => '2–3 chapatis; dal; vegetables; curd; salad'],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:00:00', 'meal_name' => 'Evening Snack', 'items_description' => 'Roasted chana OR makhana; green tea (optional)'],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:00:00', 'meal_name' => 'Dinner', 'items_description' => '2 chapatis; dal OR paneer; vegetables'],
                    ['meal_type' => 'post_workout', 'recommended_time' => '22:00:00', 'meal_name' => 'Before Bed', 'items_description' => '1 glass of milk, if desired'],
                ],
            ],
            [
                'title' => 'Indian Non-Vegetarian Diet Plan — Weight Maintenance',
                'guidelines' => "Recommended Foods:\n• Eggs\n• Chicken and fish\n• Dal, beans and chickpeas\n• Milk, curd and paneer\n• Seasonal fruits and vegetables\n• Whole grains\n• Nuts and seeds",
                'meals' => [
                    ['meal_type' => 'morning_snack', 'recommended_time' => '06:30:00', 'meal_name' => 'Early Morning', 'items_description' => '1 glass of water; 5 almonds'],
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:30:00', 'meal_name' => 'Breakfast', 'items_description' => '2 eggs with whole-wheat toast OR vegetable poha / oats'],
                    ['meal_type' => 'morning_snack', 'recommended_time' => '11:00:00', 'meal_name' => 'Mid-Morning', 'items_description' => '1 seasonal fruit'],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:30:00', 'meal_name' => 'Lunch', 'items_description' => '2–3 chapatis or rice; chicken/fish (about 100–120 g cooked) OR eggs; dal; vegetables; curd'],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:00:00', 'meal_name' => 'Evening Snack', 'items_description' => 'Roasted chana OR makhana OR plain yogurt'],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:00:00', 'meal_name' => 'Dinner', 'items_description' => '2 chapatis; fish/chicken (about 100–120 g cooked) OR egg curry; vegetables + salad'],
                    ['meal_type' => 'post_workout', 'recommended_time' => '22:00:00', 'meal_name' => 'Before Bed', 'items_description' => '1 glass of milk, if desired'],
                ],
            ],
        ];
    }
}
