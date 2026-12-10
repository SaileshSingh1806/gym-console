<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use App\Models\MemberPayment;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MembershipCreditService;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MembershipUpgradeAndDiscountTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Branch $branch;

    protected User $owner;

    protected MembershipPlan $threeMonthPlan;

    protected MembershipPlan $oneYearPlan;

    protected MembershipPlan $shortPassPlan;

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

        $this->tenant = Tenant::create([
            'name' => 'Upgrade Test Gym',
            'slug' => 'upgrade-test-gym',
            'email' => 'owner@upgradetestgym.com',
            'phone' => '9876543210',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
        ]);

        $this->branch = $this->tenant->branches()->create([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_main' => true,
            'is_active' => true,
        ]);

        $this->owner = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Gym Owner',
            'email' => 'owner@upgradetestgym.com',
            'phone' => '9876543210',
            'password' => Hash::make('Password@123'),
            'role' => 'gym_owner',
            'status' => 'ACTIVE',
        ]);

        TenantContext::setTenant($this->tenant);
        app(SubscriptionService::class)->activateSubscription(
            $this->tenant,
            $proPlan,
            'yearly',
            'manual',
            'TXN-UPG-INIT',
            49990
        );

        $this->threeMonthPlan = MembershipPlan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '3 Months',
            'duration_type' => 'months',
            'duration_value' => 3,
            'price' => 6500,
            'tax_rate' => 0,
            'is_active' => true,
        ]);

        $this->oneYearPlan = MembershipPlan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '1 Year Early Bird',
            'duration_type' => 'years',
            'duration_value' => 1,
            'price' => 9999,
            'tax_rate' => 0,
            'is_active' => true,
        ]);

        $this->shortPassPlan = MembershipPlan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '3 Day Trial',
            'duration_type' => 'days',
            'duration_value' => 3,
            'price' => 500,
            'tax_rate' => 0,
            'is_active' => true,
        ]);
    }

    private function createMemberWithMembership(MembershipPlan $plan, float $discount, float $paidAmount, string $status = 'ACTIVE', ?string $endDate = null): array
    {
        static $seq = 1;
        $seq++;

        $member = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'UPG' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'first_name' => 'Test',
            'last_name' => 'Member ' . $seq,
            'phone' => '9876500' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'join_date' => now()->toDateString(),
            'status' => $status === 'ACTIVE' ? 'ACTIVE' : 'EXPIRED',
        ]);

        $finalAmount = max(0, (float) $plan->price - $discount);

        $membership = Membership::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date' => now()->subDays(2)->toDateString(),
            'end_date' => $endDate ?? now()->addMonths(3)->toDateString(),
            'price' => $plan->price,
            'discount' => $discount,
            'tax' => 0,
            'final_amount' => $finalAmount,
            'paid_amount' => $paidAmount,
            'status' => $status,
        ]);

        $payment = null;
        if ($paidAmount > 0) {
            $payment = MemberPayment::create([
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'member_id' => $member->id,
                'membership_id' => $membership->id,
                'amount' => $paidAmount,
                'payment_method' => 'upi',
                'payment_date' => now()->subDays(2)->toDateString(),
            ]);
        }

        return [$member, $membership, $payment];
    }

    public function test_changing_plan_in_update_member_clears_old_discount_unless_specified(): void
    {
        [$member, $membership] = $this->createMemberWithMembership($this->threeMonthPlan, 500, 6000);

        // Switching to 1 Year without sending a discount clears the previous plan's 500 discount.
        $response = $this->actingAs($this->owner)->post(route('app.members.update', $member->id), [
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'phone' => $member->phone,
            'branch_id' => $this->branch->id,
            'status' => 'ACTIVE',
            'membership_plan_id' => $this->oneYearPlan->id,
            'membership_start_date' => now()->toDateString(),
            'membership_end_date' => now()->addYear()->toDateString(),
        ]);

        $response->assertSessionHas('success');
        $membership->refresh();
        $this->assertEquals($this->oneYearPlan->id, $membership->membership_plan_id);
        $this->assertEquals('9999.00', $membership->price);
        $this->assertEquals('0.00', $membership->discount);
        $this->assertEquals('9999.00', $membership->final_amount);

        // Switching back with an explicit discount applies the new discount cleanly.
        $response2 = $this->actingAs($this->owner)->post(route('app.members.update', $member->id), [
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'phone' => $member->phone,
            'branch_id' => $this->branch->id,
            'status' => 'ACTIVE',
            'membership_plan_id' => $this->threeMonthPlan->id,
            'membership_discount' => 250,
            'membership_start_date' => now()->toDateString(),
            'membership_end_date' => now()->addMonths(3)->toDateString(),
        ]);

        $response2->assertSessionHas('success');
        $membership->refresh();
        $this->assertEquals('6500.00', $membership->price);
        $this->assertEquals('250.00', $membership->discount);
        $this->assertEquals('6250.00', $membership->final_amount);
    }

    public function test_updating_discount_on_same_plan_recalculates_final_amount(): void
    {
        [$member, $membership] = $this->createMemberWithMembership($this->threeMonthPlan, 500, 6000);

        $response = $this->actingAs($this->owner)->post(route('app.members.update', $member->id), [
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'phone' => $member->phone,
            'branch_id' => $this->branch->id,
            'status' => 'ACTIVE',
            'membership_plan_id' => $this->threeMonthPlan->id,
            'membership_discount' => 0,
            'membership_start_date' => $membership->start_date->toDateString(),
            'membership_end_date' => $membership->end_date->toDateString(),
        ]);

        $response->assertSessionHas('success');
        $membership->refresh();
        $this->assertEquals('0.00', $membership->discount);
        $this->assertEquals('6500.00', $membership->final_amount);
    }

    public function test_active_unexpired_membership_receipt_can_be_adjusted_when_upgrading_plan(): void
    {
        [$member, $oldMembership, $oldPayment] = $this->createMemberWithMembership($this->threeMonthPlan, 500, 6000);

        // Active unexpired paid 3-month receipt appears as available credit.
        $available = MembershipCreditService::available($member);
        $this->assertCount(1, $available);
        $this->assertEquals(600000, $available[0]['available']);

        $response = $this->actingAs($this->owner)->post(route('app.members.add-subscription', $member->id), [
            'membership_plan_id' => $this->oneYearPlan->id,
            'start_date' => now()->toDateString(),
            'discount' => 0,
            'credit_mode' => 'full',
            'credit_ids' => [$oldPayment->id],
            'credit_reason' => 'Upgraded from 3 Months to 1 Year',
            'credit_request_id' => (string) Str::uuid(),
            'initial_payment_amount' => 3999,
            'payment_method' => 'upi',
        ]);

        $response->assertSessionHas('success');

        $oldMembership->refresh();
        $this->assertEquals('EXPIRED', $oldMembership->status);

        $newMembership = Membership::where('member_id', $member->id)
            ->where('membership_plan_id', $this->oneYearPlan->id)
            ->first();
        $this->assertNotNull($newMembership);
        $this->assertEquals('ACTIVE', $newMembership->status);
        $this->assertEquals('9999.00', $newMembership->final_amount);
        $this->assertEquals('9999.00', $newMembership->paid_amount);

        $this->assertDatabaseHas('membership_payment_credits', [
            'member_id' => $member->id,
            'source_payment_id' => $oldPayment->id,
            'target_membership_id' => $newMembership->id,
            'amount_cents' => 600000,
        ]);

        // Credit cannot be reused a second time.
        $this->assertCount(0, MembershipCreditService::available($member));

        // Protected credit-linked membership blocks plan or discount changes in Edit Member.
        $protectedResponse = $this->actingAs($this->owner)->post(route('app.members.update', $member->id), [
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'phone' => $member->phone,
            'branch_id' => $this->branch->id,
            'status' => 'ACTIVE',
            'membership_plan_id' => $this->oneYearPlan->id,
            'membership_discount' => 500,
        ]);
        $protectedResponse->assertSessionHas('error');
        $this->assertEquals('0.00', $newMembership->fresh()->discount);
    }

    public function test_expired_past_regular_membership_is_not_offered_as_upgrade_credit(): void
    {
        [$member] = $this->createMemberWithMembership(
            $this->threeMonthPlan,
            0,
            6500,
            'EXPIRED',
            now()->subDays(5)->toDateString()
        );

        $this->assertCount(0, MembershipCreditService::available($member));
    }

    public function test_short_pass_remains_eligible_for_credit_adjustment(): void
    {
        [$member] = $this->createMemberWithMembership(
            $this->shortPassPlan,
            0,
            500,
            'EXPIRED',
            now()->subDay()->toDateString()
        );

        $available = MembershipCreditService::available($member);
        $this->assertCount(1, $available);
        $this->assertEquals(50000, $available[0]['available']);
    }
}
