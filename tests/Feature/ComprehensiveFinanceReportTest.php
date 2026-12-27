<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Member;
use App\Models\MemberPayment;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Plan;
use App\Services\FinanceRegister;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComprehensiveFinanceReportTest extends TestCase
{
    use DatabaseTransactions;

    private function createGym(): array
    {
        $plan = Plan::where('slug', 'pro')->firstOrFail();
        $suffix = Str::random(8);
        $gym = app(TenantService::class)->registerGym([
            'gym_name' => "Finance Audit Gym {$suffix}",
            'email' => "finaudit_{$suffix}@example.test",
            'owner_name' => 'Finance Owner',
            'password' => 'password',
        ], $plan);

        app(SubscriptionService::class)->activateSubscription(
            $gym['tenant'],
            $plan,
            'monthly',
            'manual',
            'FINAUDIT-'.$suffix,
            (float) $plan->price_monthly,
        );
        TenantContext::setTenant($gym['tenant']);
        TenantContext::setBranch($gym['branch']);

        return $gym;
    }

    public function test_finance_register_separates_opex_and_capex_and_computes_ageing_and_kpis(): void
    {
        $gym = $this->createGym();
        $tenantId = $gym['tenant']->id;
        $branchId = $gym['branch']->id;

        $plan = MembershipPlan::create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'name' => 'Annual Standard',
            'price' => 10000,
            'duration_type' => 'months',
            'duration_value' => 12,
            'is_active' => true,
        ]);

        $member = Member::create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'member_code' => 'FIN-001',
            'first_name' => 'Aarav',
            'last_name' => 'Shah',
            'phone' => '98'.fake()->numerify('########'),
            'join_date' => today()->subDays(45),
            'status' => 'ACTIVE',
        ]);

        $membership = Membership::create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'member_id' => $member->id,
            'membership_plan_id' => $plan->id,
            'start_date' => today()->subDays(45)->toDateString(),
            'end_date' => today()->addMonths(10)->toDateString(),
            'price' => 10000,
            'discount' => 1000,
            'tax' => 0,
            'final_amount' => 9000,
            'paid_amount' => 5000,
            'status' => 'ACTIVE',
        ]);
        $membership->forceFill(['created_at' => today()->subDays(45)])->saveQuietly();

        MemberPayment::create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'member_id' => $member->id,
            'membership_id' => $membership->id,
            'invoice_number' => 'INV-FIN-1',
            'amount' => 5000,
            'payment_method' => 'upi',
            'payment_date' => today()->toDateString(),
        ]);

        $opexCat = ExpenseCategory::create(['tenant_id' => $tenantId, 'name' => 'Gym Rent', 'type' => 'operating']);
        $capexCat = ExpenseCategory::create(['tenant_id' => $tenantId, 'name' => 'Interior, Renovation & Setup', 'type' => 'capex']);

        Expense::create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'expense_category_id' => $opexCat->id,
            'title' => 'Monthly Rent',
            'amount' => 2000,
            'expense_date' => today()->toDateString(),
            'payment_method' => 'bank_transfer',
        ]);

        Expense::create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'expense_category_id' => $capexCat->id,
            'title' => 'New Mirror Setup',
            'amount' => 1500,
            'expense_date' => today()->toDateString(),
            'payment_method' => 'bank_transfer',
        ]);

        $from = today()->startOfMonth()->toDateString();
        $to = today()->toDateString();
        $sheets = app(FinanceRegister::class)->build($tenantId, $branchId, $from, $to);

        $overview = collect($sheets['Overview'][1])->mapWithKeys(fn ($r) => [$r[0] => (float) $r[1]]);
        $this->assertSame(5000.0, $overview['Net collection']);
        $this->assertSame(2000.0, $overview['Operating expenses (OpEx)']);
        $this->assertSame(1500.0, $overview['Capital expenditure (CapEx)']);
        $this->assertSame(3000.0, $overview['Operating profit (EBITDA)']);
        $this->assertSame(1500.0, $overview['Cash surplus']);
        $this->assertSame(4000.0, $overview['Closing dues']);

        $this->assertCount(1, $sheets['Ageing'][1]);
        $this->assertSame('31-60 days', $sheets['Ageing'][1][0][4]);
        $this->assertSame('Partial', $sheets['Ageing'][1][0][5]);
        $this->assertSame(4000.0, $sheets['Ageing'][1][0][8]);
        $this->assertCount(6, $sheets['Monthly P&L'][1]);
    }
}
