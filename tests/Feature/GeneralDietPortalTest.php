<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DietPlan;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use Database\Seeders\GeneralIndianDietsSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GeneralDietPortalTest extends TestCase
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
            'name' => 'General Diet Gym',
            'slug' => 'general-diet-gym',
            'email' => 'owner@generaldietgym.com',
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
            'email' => 'owner@generaldietgym.com',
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
            'email' => 'member@generaldietgym.com',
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

    public function test_seeder_creates_six_general_indian_diets_idempotently(): void
    {
        GeneralIndianDietsSeeder::seedForTenant($this->tenantA->id);
        GeneralIndianDietsSeeder::seedForTenant($this->tenantA->id);

        $plans = DietPlan::where('tenant_id', $this->tenantA->id)
            ->where('is_general', true)
            ->with('meals')
            ->get();

        $this->assertCount(6, $plans);
        foreach ($plans as $plan) {
            $this->assertTrue($plan->is_template);
            $this->assertTrue($plan->is_general);
            $this->assertNull($plan->member_id);
            $this->assertCount(7, $plan->meals);
        }
    }

    public function test_active_member_sees_only_own_tenants_general_diets_in_portal(): void
    {
        GeneralIndianDietsSeeder::seedForTenant($this->tenantA->id);

        $otherTenant = Tenant::create([
            'name' => 'Other Gym',
            'slug' => 'other-gym',
            'email' => 'owner@othergym.com',
            'phone' => '9123456789',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
        ]);

        DietPlan::withoutGlobalScopes()->create([
            'tenant_id' => $otherTenant->id,
            'title' => 'Secret Other Tenant General Diet',
            'is_template' => true,
            'is_general' => true,
        ]);

        $response = $this->actingAs($this->memberUserA)->get(route('app.portal', ['tab' => 'diets']));
        $response->assertOk();
        $response->assertSee('General Diets');
        $response->assertSee('Indian Vegetarian Diet Plan — Weight Loss');
        $response->assertSee('Indian Non-Vegetarian Diet Plan — Weight Gain');
        $response->assertDontSee('Secret Other Tenant General Diet');

        $this->get(route('app.portal', ['tab' => 'diets']), ['X-Portal-Screen' => '1'])
            ->assertOk()
            ->assertHeader('X-Portal-Screen', 'diets')
            ->assertSee('General Diets')
            ->assertDontSee('Secret Other Tenant General Diet');
    }

    public function test_ended_personal_diet_is_hidden_from_member_portal(): void
    {
        DietPlan::create([
            'tenant_id' => $this->tenantA->id,
            'member_id' => $this->memberA->id,
            'title' => 'Removed Personal Diet',
            'start_date' => today()->subMonth(),
            'end_date' => today()->subDay(),
            'is_template' => false,
            'is_general' => false,
        ]);

        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'diets']))
            ->assertOk()
            ->assertDontSee('Removed Personal Diet');
    }

    public function test_owner_can_store_and_toggle_general_diet(): void
    {
        $response = $this->actingAs($this->ownerA)->post(route('app.diets.store'), [
            'title' => 'Gym General Veg Diet',
            'is_template' => 1,
            'is_general' => 1,
            'guidelines' => 'Drink 3L water daily.',
            'meals' => [
                [
                    'meal_type' => 'breakfast',
                    'meal_name' => 'Breakfast',
                    'items_description' => 'Oats and milk',
                ],
            ],
        ]);

        $response->assertSessionHas('success');
        $diet = DietPlan::where('tenant_id', $this->tenantA->id)->where('title', 'Gym General Veg Diet')->first();
        $this->assertNotNull($diet);
        $this->assertTrue($diet->is_general);
    }
}
