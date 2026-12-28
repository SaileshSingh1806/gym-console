<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\MembershipPlan;
use App\Services\TenantContext;
use Illuminate\Support\Facades\Hash;
use App\Models\Member;
use App\Models\Membership;
use App\Services\EnrollmentHistory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeskWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_preview_inactivity_and_cash_closing(): void
    {
        $tenant = Tenant::create(['name' => 'Conversion Gym', 'slug' => 'enrollment-gym', 'email' => 'owner@enrollment.test', 'phone' => '9999999999', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'ACTIVE']);
        $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'Main', 'code' => 'MAIN', 'is_main' => true, 'is_active' => true]);
        $owner = User::create(['tenant_id' => $tenant->id, 'name' => 'Owner', 'email' => 'owner@enrollment.test', 'password' => Hash::make('password'), 'role' => 'gym_owner', 'status' => 'ACTIVE']);
        TenantContext::setTenant($tenant);
        TenantContext::setBranch($branch);
        $this->attachProSubscription($tenant);
        $this->actingAs($owner);
        $ref = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_code'=>'R01',
            'first_name'=>'Referring','last_name'=>'Member','phone'=>'9123456780','join_date'=>today(),'status'=>'ACTIVE']);
        $plan = MembershipPlan::create(['tenant_id'=>$tenant->id,'name'=>'Annual','duration_type'=>'years',
            'duration_value'=>1,'price'=>10000,'tax_rate'=>0,'is_active'=>true]);
        $date = now('Asia/Kolkata')->toDateString();
        $this->get(route('app.members.create'))->assertOk()->assertSee('Review registration');
        $this->post(route('app.crm.enquiries.store'),['branch_id'=>$branch->id,'phone'=>'9876543210','name'=>'Desk Prospect','source'=>'walk_in','estimated_value'=>9000])->assertSessionHasNoErrors();
        $this->postJson(route('app.members.preview'),['branch_id'=>$branch->id,'phone'=>'+91 9876543210','membership_plan_id'=>$plan->id,
            'start_date'=>'2026-12-28','discount'=>500])->assertOk()->assertJsonPath('lead.name','Desk Prospect')
            ->assertJsonPath('quote.total',950000)->assertJsonPath('quote.expiry','28 Dec 2027');
        $this->assertDatabaseCount('member_payments',0);
        $keys = ['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$ref->id];
        $membership = Membership::create($keys+['membership_plan_id'=>$plan->id,'start_date'=>today()->subDays(20),'end_date'=>today()->addMonth(),
            'price'=>10000,'discount'=>0,'tax'=>0,'final_amount'=>10000,'paid_amount'=>5000,'status'=>'ACTIVE']);
        $this->get(route('app.members.inactive',['days'=>15]))->assertOk()->assertSee('R01');
        $this->get(route('app.members.inactive',['days'=>30]))->assertOk()->assertDontSee('R01');
        \App\Models\Attendance::create($keys+['date'=>$date,'check_in'=>now(),'method'=>'manual']);
        $this->get(route('app.members.inactive'))->assertOk()->assertDontSee('R01');

        \App\Models\MemberPayment::create($keys+['membership_id'=>$membership->id,'amount'=>5000,'payment_method'=>'split',
            'notes'=>'Split Payment: CASH ₹2,000.00 + UPI ₹3,000.00','payment_date'=>$date]);
        $category = \App\Models\ExpenseCategory::create(['tenant_id'=>$tenant->id,'name'=>'Cleaning']);
        \App\Models\Expense::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'title'=>'Cleaning','expense_category_id'=>$category->id,'expense_date'=>$date,'amount'=>200,'payment_method'=>'cash']);
        $url = route('app.finance.closing',['branch'=>$branch->id,'date'=>$date]);
        $this->get($url)->assertOk();
        $cash = ['opening'=>500,'counted'=>2250,'register_snapshot'=>'200000:0:20000'];
        $this->post($url,['register_snapshot'=>'0:0:0']+$cash)->assertSessionHasErrors('closing');
        $this->post($url,$cash)->assertSessionHasErrors('notes');
        $this->post($url,$cash+['notes'=>'Short by 50'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('desk_cash_closings',['expected'=>230000,'variance'=>-5000,'closed_by'=>$owner->id]);
        $this->post($url,$cash)->assertSessionHasErrors('closing');
        $this->get($url)->assertOk()->assertSee('Short by 50');
        $this->assertDatabaseCount('desk_cash_closings',1);
    }

    public function test_nested_views_do_not_repeat_settings_queries(): void
    {
        \App\Models\Setting::setGlobal('app_name', 'Performance Gym');
        $factory = app('view');
        $first = $factory->make('layouts.app');
        $factory->callComposer($first);
        $this->assertSame('Performance Gym', $first->getData()['platformSettings']['app_name']);

        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            for ($i = 0; $i < 20; $i++) {
                $nested = $factory->make('layouts.app');
                $factory->callComposer($nested);
                $this->assertSame('Performance Gym', $nested->getData()['platformSettings']['app_name']);
            }
            $this->assertCount(0, $db->getQueryLog());
        } finally {
            $db->disableQueryLog();
        }

        $this->assertSame([], \App\Models\Setting::getAllGlobal(['mail_host_missing']));
        $this->assertSame(['app_name'=>'Performance Gym'], \App\Models\Setting::getAllGlobal(['app_name']));
    }
}
