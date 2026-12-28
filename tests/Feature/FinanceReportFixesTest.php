<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Member;
use App\Models\MemberPayment;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\SupplementOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BalanceSheetService;
use App\Services\FinanceRegister;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceReportFixesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Branch $branch;

    private Member $member;

    private InventoryItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 6, 10));
        $this->tenant = Tenant::create(['name' => 'Fix Gym', 'slug' => 'fix-gym', 'email' => 'o@fix.test', 'phone' => '9999999999', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'ACTIVE']);
        $this->branch = Branch::create(['tenant_id' => $this->tenant->id, 'name' => 'Main', 'code' => 'MAIN', 'is_main' => true, 'is_active' => true]);
        $owner = User::create(['tenant_id' => $this->tenant->id, 'name' => 'Owner', 'email' => 'o@fix.test', 'password' => Hash::make('password'), 'role' => 'gym_owner', 'status' => 'ACTIVE']);
        TenantContext::setTenant($this->tenant);
        TenantContext::setBranch($this->branch);
        $this->member = $this->makeMember($this->branch, 'FIX1');
        $this->item = InventoryItem::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'name' => 'Whey', 'category' => 'Supplements', 'stock_quantity' => 50, 'cost_price' => 1000, 'selling_price' => 2000]);
        $this->attachProSubscription($this->tenant);
        $this->actingAs($owner);
    }

    private function makeMember(Branch $branch, string $code): Member
    {
        return Member::create(['tenant_id' => $this->tenant->id, 'branch_id' => $branch->id, 'member_code' => $code, 'first_name' => 'Test', 'last_name' => $code, 'phone' => '98765'.random_int(10000, 99999), 'join_date' => '2026-01-01', 'status' => 'ACTIVE']);
    }

    private function receipt(float $amount, array $extra = []): MemberPayment
    {
        return MemberPayment::create($extra + ['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'member_id' => $this->member->id, 'amount' => $amount, 'payment_date' => '2026-06-10', 'payment_method' => 'cash']);
    }

    private function membership(float $fee): Membership
    {
        $plan = MembershipPlan::create(['tenant_id' => $this->tenant->id, 'name' => 'Annual', 'duration_type' => 'years', 'duration_value' => 1, 'price' => $fee, 'tax_rate' => 0, 'is_active' => true]);

        return Membership::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'member_id' => $this->member->id, 'membership_plan_id' => $plan->id, 'start_date' => '2026-06-10', 'end_date' => '2027-06-10', 'price' => $fee, 'discount' => 0, 'tax' => 0, 'final_amount' => $fee, 'paid_amount' => 0, 'status' => 'ACTIVE']);
    }

    /** [net collection from the register, total income from the balance sheet] */
    private function totals(?int $branch = null): array
    {
        $register = app(FinanceRegister::class)->build($this->tenant->id, $branch, '2026-06-01', '2026-06-30');
        $sheet = app(BalanceSheetService::class)->report($this->tenant->id, $branch, 'month', 2026, 6, 2, false);

        return [(float) $register['Overview'][1][6][1], (float) $sheet['totalIncome']];
    }

    private function sell(?int $member): void
    {
        $this->post(route('app.supplements.sale'), ['inventory_item_id' => $this->item->id, 'quantity' => 1, 'member_id' => $member, 'payment_method' => 'UPI'])->assertSessionHasNoErrors();
    }

    public function test_supplement_sales_are_counted_once_and_cancellation_is_refunded(): void
    {
        $this->sell($this->member->id);
        $this->assertSame([2000.0, 2000.0], $this->totals());
        $this->sell(null);
        $this->assertSame([4000.0, 4000.0], $this->totals());
        $sheet = app(BalanceSheetService::class)->report($this->tenant->id, null, 'month', 2026, 6, 2, false);
        $this->assertEquals(0, $sheet['membershipIncome']);
        $this->assertEquals(4000, $sheet['posSales']);
        foreach (SupplementOrder::all() as $order) {
            $this->patchOrder($order, 'CANCELLED');
        }
        $this->assertSame([0.0, 0.0], $this->totals());
    }

    public function test_unpaid_portal_booking_is_not_income_until_collected(): void
    {
        $order = SupplementOrder::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'inventory_item_id' => $this->item->id, 'member_id' => $this->member->id, 'reference' => 'SUP-PORTAL1', 'quantity' => 1, 'unit_selling_price' => 2000, 'total_amount' => 2000, 'payment_method' => 'PAY_AT_GYM', 'payment_status' => 'PENDING', 'order_status' => 'BOOKED', 'source' => 'PORTAL']);
        InventoryLog::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'inventory_item_id' => $this->item->id, 'is_sale' => true, 'type' => 'OUT', 'quantity' => 1, 'unit_price' => 2000, 'reference_number' => 'SUP-PORTAL1']);
        $this->assertSame([0.0, 0.0], $this->totals());
        $this->patchOrder($order, 'COMPLETED');
        $this->assertSame([2000.0, 2000.0], $this->totals());
    }

    private function patchOrder(SupplementOrder $order, string $status): void
    {
        $this->post(route('app.supplements.orders.status', $order->id), ['order_status' => $status])->assertSessionHasNoErrors();
    }

    public function test_only_system_markers_void_a_receipt(): void
    {
        $this->receipt(100, ['notes' => 'Amount transferred to HDFC, old booking cancelled']);
        $this->receipt(200, ['notes' => '[REVERSED] wrong entry']);
        $this->receipt(400, ['notes' => "Fee\n[TRANSFERRED / CANCELLED on 10/06/2026 by Owner | moved]"]);
        $this->assertSame([100.0, 100.0], $this->totals());
    }

    public function test_split_receipt_is_reported_under_its_real_modes(): void
    {
        $this->receipt(1500, ['payment_method' => 'split', 'notes' => 'Fee | Split Payment: CASH ₹1,000.00 (Ref: A1) + UPI ₹500.00']);
        $modes = collect(app(FinanceRegister::class)->build($this->tenant->id, null, '2026-06-01', '2026-06-30')['Payment modes'][1])->pluck(1, 0)->all();
        $this->assertEquals(['CASH' => 1000, 'UPI' => 500], $modes);
    }

    public function test_membership_collection_cannot_exceed_the_balance(): void
    {
        $membership = $this->membership(5000);
        $this->post(route('app.members.collect-fee', $this->member->id), ['membership_id' => $membership->id, 'amount' => 6000])->assertSessionHasErrors('amount');
        $this->assertSame(0, MemberPayment::count());
        $this->post(route('app.members.collect-fee', $this->member->id), ['membership_id' => $membership->id, 'amount' => 5000])->assertSessionHasNoErrors();
        $this->assertSame(1, MemberPayment::count());
    }

    public function test_deleting_a_member_keeps_collections_and_drops_their_dues(): void
    {
        $membership = $this->membership(5000);
        $this->receipt(2000, ['membership_id' => $membership->id]);
        $this->delete(route('app.members.delete', $this->member->id))->assertSessionHas('success');
        $overview = array_column(app(FinanceRegister::class)->build($this->tenant->id, null, '2026-06-01', '2026-06-30')['Overview'][1], 1, 0);
        $this->assertEquals(2000, $overview['Net collection']);
        $this->assertEquals(5000, $overview['Net billing incl. credits and cancellations']);
        $this->assertEquals(0, $overview['Closing dues']);
        $this->assertEquals(0, app(BalanceSheetService::class)->report($this->tenant->id, null, 'month', 2026, 6, 2, false)['totalDues']);
    }

    public function test_all_branches_includes_every_branch_and_report_data_is_not_invented(): void
    {
        $second = Branch::create(['tenant_id' => $this->tenant->id, 'name' => 'Second', 'code' => 'SEC', 'is_active' => true]);
        $other = $this->makeMember($second, 'FIX2');
        $this->receipt(100);
        $this->receipt(300, ['branch_id' => $second->id, 'member_id' => $other->id]);
        $filters = ['start_date' => '2026-06-01', 'end_date' => '2026-06-30', 'branch_id' => 'all'];
        $this->get(route('app.finance.expense-report', $filters))->assertOk()->assertViewHas('totalMembers', 2);
        $this->get(route('app.finance.expense-report', ['branch_id' => $second->id] + $filters))->assertViewHas('totalMembers', 1);
        $this->get(route('app.finance.expense-report.pdf', $filters))->assertOk()->assertViewHas('totalMembers', 2)->assertViewHas('goals', []);
        $this->assertSame($this->branch->id, TenantContext::getBranchId());

        $collected = fn ($sheets) => $sheets['Overview'][1][4][1];
        $this->get(route('app.finance.register', ['branch' => 'all']))->assertOk()->assertViewHas('sheets', fn ($s) => $collected($s) == 400);
        $this->get(route('app.finance.register', ['branch' => $second->id]))->assertViewHas('sheets',fn ($s) => $collected($s) == 300);
        $this->get(route('app.finance.register'))->assertViewHas('sheets',fn ($s) => $collected($s) == 100);
    }
}
