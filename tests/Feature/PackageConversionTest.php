<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use App\Models\MemberPayment;
use App\Models\MemberPtPackage;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\PtPlan;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Services\PackageConversionService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PackageConversionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Branch $branch;
    private Member $member;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['name' => 'Conversion Gym', 'slug' => 'conversion-gym', 'email' => 'owner@conversion.test', 'phone' => '9999999999', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'ACTIVE']);
        $this->branch = Branch::create(['tenant_id' => $this->tenant->id, 'name' => 'Main', 'code' => 'MAIN', 'is_main' => true, 'is_active' => true]);
        $this->owner = User::create(['tenant_id' => $this->tenant->id, 'name' => 'Owner', 'email' => 'owner@conversion.test', 'password' => Hash::make('password'), 'role' => 'gym_owner', 'status' => 'ACTIVE']);
        TenantContext::setTenant($this->tenant);
        TenantContext::setBranch($this->branch);
        $this->member = Member::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'member_code' => 'CON001', 'first_name' => 'Test', 'last_name' => 'Member', 'phone' => '9876543210', 'join_date' => '2026-12-01', 'status' => 'ACTIVE']);
        $this->actingAs($this->owner);
    }

    public function test_partial_annual_payment_can_be_downgraded_and_extra_becomes_member_credit(): void
    {
        $annual = $this->membershipPlan('Annual', 10000, 1, 'years');
        $monthly = $this->membershipPlan('One Month', 2500, 1, 'months');
        $source = $this->membership($annual, 3500);
        $receipt = MemberPayment::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'member_id' => $this->member->id, 'membership_id' => $source->id, 'amount' => 3500, 'payment_method' => 'cash']);

        $conversion = app(PackageConversionService::class)->convertMembership($this->member, $source, $monthly, $this->data());
        $target = Membership::findOrFail($conversion->target_membership_id);

        $this->assertSame('downgrade', $conversion->direction);
        $this->assertSame('CANCELLED', $source->fresh()->status);
        $this->assertSame('2026-12-01', $target->start_date->toDateString());
        $this->assertSame('2500.00', $target->paid_amount);
        $this->assertSame(100000, app(MemberCreditService::class)->balanceCents($this->member));
        $this->assertDatabaseHas('member_payments', ['id' => $receipt->id, 'membership_id' => $source->id, 'amount' => 3500]);
    }

    public function test_existing_member_credit_and_partial_payment_can_be_used_on_next_upgrade(): void
    {
        $annual = $this->membershipPlan('Annual', 10000, 1, 'years');
        $monthly = $this->membershipPlan('One Month', 2500, 1, 'months');
        $quarterly = $this->membershipPlan('Three Months', 6500, 3, 'months');
        $annualMembership = $this->membership($annual, 3500);
        $first = app(PackageConversionService::class)->convertMembership($this->member, $annualMembership, $monthly, $this->data());
        $monthlyMembership = Membership::findOrFail($first->target_membership_id);

        $second = app(PackageConversionService::class)->convertMembership($this->member, $monthlyMembership, $quarterly, $this->data(['use_member_credit' => true, 'paid_now' => 1000]));
        $target = Membership::findOrFail($second->target_membership_id);

        $this->assertSame('upgrade', $second->direction);
        $this->assertSame(100000, $second->wallet_applied_cents);
        $this->assertSame(100000, $second->paid_now_cents);
        $this->assertSame('4500.00', $target->paid_amount);
        $this->assertSame(0, app(MemberCreditService::class)->balanceCents($this->member));
        $this->assertSame(2000.0, (float) $target->final_amount - (float) $target->paid_amount);
    }

    public function test_pt_conversion_preserves_used_sessions_and_partial_payment(): void
    {
        $trainer = Trainer::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'first_name' => 'Coach', 'last_name' => 'One', 'phone' => '9999990000', 'status' => 'ACTIVE']);
        $oldPlan = $this->ptPlan('12 Sessions', 12, 30, 12000);
        $newPlan = $this->ptPlan('24 Sessions', 24, 60, 18000);
        $source = MemberPtPackage::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'member_id' => $this->member->id, 'trainer_id' => $trainer->id, 'pt_plan_id' => $oldPlan->id, 'package_name' => $oldPlan->name, 'total_sessions' => 12, 'used_sessions' => 2, 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'price' => 12000, 'discount' => 0, 'final_amount' => 12000, 'paid_amount' => 3500, 'status' => 'ACTIVE']);

        $conversion = app(PackageConversionService::class)->convertPt($this->member, $source, $newPlan, $this->data(['paid_now' => 1000]));
        $target = MemberPtPackage::findOrFail($conversion->target_pt_package_id);

        $this->assertSame('CANCELLED', $source->fresh()->status);
        $this->assertSame(24, $target->total_sessions);
        $this->assertSame(2, $target->used_sessions);
        $this->assertSame(22, $target->remaining_sessions);
        $this->assertSame('4500.00', $target->paid_amount);
        $this->assertSame(13500.0, (float) $target->final_amount - (float) $target->paid_amount);
        $this->assertDatabaseHas('member_payments', ['member_pt_package_id' => $target->id, 'amount' => 1000]);
    }

    private function membershipPlan(string $name, float $price, int $duration, string $type): MembershipPlan
    {
        return MembershipPlan::create(['tenant_id' => $this->tenant->id, 'name' => $name, 'duration_type' => $type, 'duration_value' => $duration, 'price' => $price, 'tax_rate' => 0, 'is_active' => true]);
    }

    private function membership(MembershipPlan $plan, float $paid): Membership
    {
        return Membership::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'member_id' => $this->member->id, 'membership_plan_id' => $plan->id, 'start_date' => '2026-12-01', 'end_date' => '2027-12-01', 'price' => $plan->price, 'discount' => 0, 'tax' => 0, 'final_amount' => $plan->price, 'paid_amount' => $paid, 'status' => 'ACTIVE']);
    }

    private function ptPlan(string $name, int $sessions, int $validity, float $price): PtPlan
    {
        return PtPlan::create(['tenant_id' => $this->tenant->id, 'name' => $name, 'total_sessions' => $sessions, 'validity_days' => $validity, 'default_price' => $price, 'is_active' => true]);
    }

    private function data(array $overrides = []): array
    {
        return array_merge(['discount' => 0, 'paid_now' => 0, 'payment_method' => 'cash', 'request_id' => (string) Str::uuid(), 'reason' => 'Member requested package change'], $overrides);
    }
}
