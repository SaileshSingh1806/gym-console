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

class FinanceRegisterTest extends TestCase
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


    public function test_register_separates_dates_and_records_only_money_already_returned(): void
    {
        $this->attachProSubscription($this->tenant);
        $this->travelTo(now()->setDate(2026,1,2));
        $package = $this->membership($this->membershipPlan('Annual',15000,1,'years'),5000);
        $p = MemberPayment::create(['tenant_id'=>$this->tenant->id,'branch_id'=>$this->branch->id,
            'member_id'=>$this->member->id,'membership_id'=>$package->id,'amount'=>5000,
            'payment_date'=>'2026-01-02','payment_method'=>'cash']);
        $this->travelTo(now()->setDate(2026,2,5));
        $url = route('app.finance.record-refund');
        $data = ['payment_id'=>$p->id,'amount'=>'750.50','method'=>'Cash','reference'=>'R-1',
            'reason'=>'Goodwill','confirmed'=>'yes','request_id'=>(string) Str::uuid(),'refunded_on'=>'2026-02-02'];
        $this->post($url,$data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post($url,$data)->assertRedirect();
        $this->assertDatabaseCount('recorded_refunds',1);
        $this->postJson($url,array_replace($data,['request_id'=>(string) Str::uuid(),'amount'=>'4250','reference'=>'R2']))->assertUnprocessable();
        $this->assertSame('5000.00',$package->fresh()->paid_amount);
        $report = app(\App\Services\FinanceRegister::class);
        $jan = $report->build($this->tenant->id,$this->branch->id,'2026-01-01','2026-01-31');
        $feb = $report->build($this->tenant->id,$this->branch->id,'2026-02-01','2026-02-28');
        $jan = array_column($jan['Overview'][1], 1, 0);
        $feb = array_column($feb['Overview'][1], 1, 0);
        $this->assertEquals(15000,$jan['Net billing incl. credits and cancellations']);
        $this->assertEquals(5000,$jan['Net collection']);
        $this->assertEquals(10000,$jan['Closing dues']);
        $this->assertEquals(10000,$feb['Opening dues']);
        $this->assertEquals(-750.50,$feb['Net collection']);
        $legacy = app(\App\Services\BalanceSheetService::class)->report($this->tenant->id,$this->branch->id,'month',2026,2,1,false);
        $this->assertEquals($legacy['totalIncome'],$feb['Net collection']);
        $this->get(route('app.finance.register',['tab'=>'Refunds','receipt'=>$p->invoice_number]))->assertOk()->assertSee('action="'.route('app.finance.record-refund').'"', false);
        $this->get(route('app.finance.register',['format'=>'pdf']))->assertOk()->assertSee('Sales');
        $response = $this->get(route('app.finance.register',['format'=>'xlsx']))->assertOk();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $this->assertStringContainsString('Refunds',$zip->getFromName('xl/workbook.xml'));
        $zip->close();
    }

    public function test_later_payment_does_not_erase_previous_month_dues(): void
    {
        $this->travelTo(now()->setDate(2026,1,5));
        $plan = $this->membershipPlan('Annual',15000,1,'years');
        $package = $this->membership($plan,15000);
        foreach (['2026-01-05'=>5000,'2026-02-05'=>10000] as $date=>$amount) {
            MemberPayment::create(['tenant_id'=>$this->tenant->id,'branch_id'=>$this->branch->id,
                'member_id'=>$this->member->id,'membership_id'=>$package->id,'amount'=>$amount,
                'payment_date'=>$date,'payment_method'=>'cash']);
        }
        $this->travelTo(now()->setDate(2026,2,8));
        $report = app(\App\Services\FinanceRegister::class);
        $jan = array_column($report->build($this->tenant->id,null,'2026-01-01','2026-01-31')['Overview'][1], 1, 0);
        $feb = array_column($report->build($this->tenant->id,null,'2026-02-01','2026-02-28')['Overview'][1], 1, 0);
        $this->assertEquals(10000,$jan['Closing dues']);
        $this->assertEquals(10000,$feb['Opening dues']);
        $this->assertEquals(0,$feb['Closing dues']);
        $this->assertEquals(0,$feb['Net billing incl. credits and cancellations']);
        $this->assertEquals(10000,$feb['Gross receipts']);
    }

    private function membershipPlan(string $name, float $price, int $duration, string $type): MembershipPlan
    {
        return MembershipPlan::create(['tenant_id' => $this->tenant->id, 'name' => $name, 'duration_type' => $type, 'duration_value' => $duration, 'price' => $price, 'tax_rate' => 0, 'is_active' => true]);
    }

    private function membership(MembershipPlan $plan, float $paid): Membership
    {
        return Membership::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id, 'member_id' => $this->member->id, 'membership_plan_id' => $plan->id, 'start_date' => '2026-12-01', 'end_date' => '2027-12-01', 'price' => $plan->price, 'discount' => 0, 'tax' => 0, 'final_amount' => $plan->price, 'paid_amount' => $paid, 'status' => 'ACTIVE']);
    }

}
