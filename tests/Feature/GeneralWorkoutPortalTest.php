<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Services\GeneralWorkoutLibrary;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GeneralWorkoutPortalTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;

    protected Branch $branchA;

    protected User $ownerA;

    protected User $memberUserA;

    protected Member $memberA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->seed(PermissionSeeder::class);

        $proPlan = Plan::where('slug', 'pro')->first() ?? Plan::create([
            'name' => 'Pro Unlimited',
            'slug' => 'pro',
            'price_monthly' => 4999,
            'price_yearly' => 49990,
            'trial_days' => 14,
            'member_limit' => -1,
            'branch_limit' => 10,
            'staff_limit' => 50,
            'is_active' => true,
        ]);

        $this->tenantA = Tenant::create([
            'name' => 'General Workout Gym',
            'slug' => 'general-workout-gym',
            'email' => 'owner@generalworkoutgym.com',
            'phone' => '9876543210',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
        ]);

        $this->branchA = $this->tenantA->branches()->create([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_main' => true,
            'is_active' => true,
        ]);

        $this->ownerA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Owner',
            'email' => 'owner@generalworkoutgym.com',
            'phone' => '9876543210',
            'password' => Hash::make('Password@123'),
            'role' => 'gym_owner',
            'status' => 'ACTIVE',
        ]);

        TenantContext::setTenant($this->tenantA);
        app(SubscriptionService::class)->activateSubscription(
            $this->tenantA,
            $proPlan,
            'yearly',
            'manual',
            'TXN-GD-INIT',
            49990
        );

        $this->memberUserA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Member User',
            'email' => 'member@generalworkoutgym.com',
            'phone' => '9876500001',
            'password' => Hash::make('Password@123'),
            'role' => 'member',
            'status' => 'ACTIVE',
        ]);

        $this->memberA = Member::create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchA->id,
            'user_id' => $this->memberUserA->id,
            'member_code' => 'GD001',
            'first_name' => 'Member',
            'last_name' => 'User',
            'phone' => '9876500001',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);

        $plan = MembershipPlan::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Monthly',
            'duration_type' => 'months',
            'duration_value' => 1,
            'price' => 2000,
            'tax_rate' => 0,
            'is_active' => true,
        ]);

        Membership::create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchA->id,
            'member_id' => $this->memberA->id,
            'membership_plan_id' => $plan->id,
            'start_date' => now()->subDays(2)->toDateString(),
            'end_date' => now()->addDays(28)->toDateString(),
            'price' => 2000,
            'final_amount' => 2000,
            'paid_amount' => 2000,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_general_workouts_are_available_without_an_assigned_plan(): void
    {
        $plans = GeneralWorkoutLibrary::plans($this->tenantA->id);

        $this->assertCount(3, $plans);
        $this->assertEqualsCanonicalizing(['weight_loss', 'muscle_gain', 'general_fitness'], $plans->pluck('goal')->all());
        foreach ($plans as $plan) {
            $this->assertEqualsCanonicalizing(
                ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'],
                $plan->exercises->pluck('day')->unique()->values()->all()
            );
            $this->assertLessThan(0, $plan->id);
            $this->assertSame($plan->exercises->count(), $plan->exercises->pluck('id')->unique()->count());
        }

        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertSee('Choose your fitness goal')
            ->assertSee('Exercise Library')
            ->assertSee('Weight Loss')
            ->assertSee('Weight Gain')
            ->assertSee('Stay Fit')
            ->assertSee('View Workout')
            ->assertSee('Watch Video')
            ->assertSee('Mark as Complete');
    }

    public function test_home_excludes_heavy_tab_payload_and_preserves_lazy_workout_media(): void
    {
        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'overview']))
            ->assertOk()
            ->assertSee('Weekly Attendance')
            ->assertDontSee('Choose your fitness goal')
            ->assertDontSee('x-for="ex in visibleExercises"', false)
            ->assertViewHas('exerciseLibrary', [])
            ->assertViewHas('generalWorkoutPlans', fn ($plans) => $plans->isEmpty());

        $this->get(route('app.portal', ['tab' => 'workouts']), ['X-Portal-Screen' => '1'])
            ->assertOk()
            ->assertHeader('X-Portal-Screen', 'workouts')
            ->assertViewIs('app.portal.partials.screen')
            ->assertSee('loading="lazy" decoding="async" fetchpriority="low"', false)
            ->assertDontSee('previewSource', false)
            ->assertDontSee('preload="metadata" class="absolute inset-0', false)
            ->assertDontSee('Weekly Attendance');

        $this->get(route('app.portal', ['tab' => 'memberships']), ['X-Portal-Screen' => '1'])
            ->assertOk()
            ->assertSee('href="tel:9876543210"', false);
    }

    public function test_every_portal_screen_renders_directly_and_as_a_private_fragment(): void
    {
        $this->actingAs($this->memberUserA);
        foreach ([
            'overview' => 'Weekly Attendance',
            'workouts' => 'Choose your fitness goal',
            'diets' => 'Nutrition',
            'attendance' => 'Body measurements',
            'pt' => 'Coach',
            'memberships' => 'Contact gym',
        ] as $tab => $label) {
            $url = route('app.portal', ['tab' => $tab]);
            $this->get($url)->assertOk()->assertViewIs('app.portal.index')->assertSee($label);
            $response = $this->get($url, ['X-Portal-Screen' => '1'])
                ->assertOk()
                ->assertHeader('X-Portal-Screen', $tab)
                ->assertViewIs('app.portal.partials.screen')
                ->assertSee($label);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        }
        $this->get(route('app.portal', ['tab' => 'invalid']), ['X-Portal-Screen' => '1'])
            ->assertUnprocessable();
    }

    public function test_expired_member_cannot_request_portal_fragments(): void
    {
        $this->memberA->update(['status' => 'EXPIRED']);
        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']), ['X-Portal-Screen' => '1'])
            ->assertForbidden();
    }

    public function test_only_shared_same_tenant_templates_override_starter_plans(): void
    {
        $template = WorkoutPlan::create([
            'tenant_id' => $this->tenantA->id,
            'title' => 'Gym Shared Strength Routine',
            'goal' => 'muscle_gain',
            'is_template' => true,
        ]);
        $template->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);

        $otherTenant = Tenant::create([
            'name' => 'Other Gym',
            'slug' => 'other-workout-gym',
            'email' => 'owner@otherworkoutgym.com',
            'phone' => '9123456789',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
        ]);
        $other = WorkoutPlan::withoutGlobalScopes()->create([
            'tenant_id' => $otherTenant->id,
            'title' => 'Other Tenant Private Routine',
            'goal' => 'muscle_gain',
            'is_template' => true,
        ]);
        $other->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);

        $plans = GeneralWorkoutLibrary::plans($this->tenantA->id);
        $this->assertSame($template->id, $plans->firstWhere('goal', 'muscle_gain')->id);
        $this->assertFalse($plans->contains('id', $other->id));
    }

    public function test_assigned_workout_takes_priority_over_general_plans(): void
    {
        $assigned = WorkoutPlan::create([
            'tenant_id' => $this->tenantA->id,
            'member_id' => $this->memberA->id,
            'title' => 'Personal Strength Plan',
            'goal' => 'muscle_gain',
            'is_template' => false,
        ]);
        $assigned->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);

        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertSee('Personal Strength Plan')
            ->assertDontSee('Choose your fitness goal')
            ->assertDontSee('<span class="block text-sm font-semibold member-text-fg">Workout</span>', false);
    }

    public function test_multiple_assigned_workouts_are_selectable_cards(): void
    {
        foreach (['Initial Workout', 'Updated Workout'] as $title) {
            $plan = WorkoutPlan::create([
                'tenant_id' => $this->tenantA->id,
                'member_id' => $this->memberA->id,
                'title' => $title,
                'goal' => 'muscle_gain',
                'is_template' => false,
            ]);
            $plan->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);
        }

        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertSee('My Workout Plans')
            ->assertSee('Exercise Library')
            ->assertSee('Initial Workout')
            ->assertSee('Updated Workout')
            ->assertSee('View Plan')
            ->assertDontSee('@change="choosePlan($event.target.value)"', false);
    }

    public function test_workout_library_uses_batched_results_and_lazy_media(): void
    {
        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertSee('Choose a muscle group to explore exercises')
            ->assertSee('x-for="ex in visibleExercises"', false)
            ->assertSee('Show more exercises')
            ->assertSee('Watch Video')
            ->assertSee('Loading video…')
            ->assertSee('Retry Video')
            ->assertSee('loading="lazy" decoding="async" fetchpriority="low"', false)
            ->assertSee("x-on:load=\"\$el.classList.remove('opacity-0')", false)
            ->assertSee('x-on:workout-video-closed.window=', false)
            ->assertSee('this.activeVideo = { ...ex };', false)
            ->assertSee('retryPoster(image, source)', false)
            ->assertDontSee('x-on:error="$el.hidden = true"', false)
            ->assertDontSee(':poster="activeVideo.thumbnail_url', false)
            ->assertDontSee('previewSource', false);
    }
}
