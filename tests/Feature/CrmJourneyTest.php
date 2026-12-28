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

class CrmJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_referral_timeline_joining_receipts_and_reports(): void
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
        $data = ['branch_id'=>$branch->id,'name'=>'New Person','phone'=>'9876543210','source'=>'member_referral',
            'referrer_id'=>$ref->id,'acq'=>['mode'=>'Walk-in','priority'=>'Hot','people'=>'1'],
            'membership_plan_id'=>$plan->id,'enquired_at'=>now('Asia/Kolkata')->subDays(10)->format('Y-m-d\TH:i')];
        $this->post(route('crm.settings'),['kind'=>'campaign','name'=>'New Year'])->assertSessionHasNoErrors();
        $campaign = \Illuminate\Support\Facades\DB::table('crm_directory')->where('tenant_id',$tenant->id)->value('id');
        $this->assertNotNull($campaign);
        $category = \App\Models\ExpenseCategory::create(['tenant_id'=>$tenant->id,'name'=>'Marketing']);
        $expense = \App\Models\Expense::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'title'=>'Reel','expense_category_id'=>$category->id,'expense_date'=>today(),'amount'=>2500,'payment_method'=>'cash']);
        $this->post(route('crm.settings'),['kind'=>'expense','expense'=>$expense->id,'campaign'=>$campaign])->assertSessionHasNoErrors();
        $this->assertEquals($campaign,$expense->fresh()->crm_campaign_id);
        $data['acq']['campaign'] = (string)$campaign;
        $this->getJson(route('crm.referrers',['q'=>'R01']))->assertOk()->assertJsonFragment(['id'=>$ref->id]);
        $this->post(route('app.crm.enquiries.store'),$data)->assertSessionHasNoErrors();
        $lead = \App\Models\Lead::firstOrFail();
        $this->assertEquals($ref->id,$lead->referrer_id);
        $this->post(route('app.crm.enquiries.store'),array_replace($data,['phone'=>'+91 9876543210']))->assertSessionHasErrors('phone');
        $this->post(route('app.leads.stage',$lead->id),['stage'=>'PAID','paid_amount'=>10000]);
        $this->post(route('app.crm.trials.store'),['lead_id'=>$lead->id,'trial_date'=>today()->toDateString(),'trial_time'=>'10:00'])->assertSessionHasNoErrors();
        $trial = \App\Models\LeadTrial::where('lead_id',$lead->id)->firstOrFail();
        $this->post(route('app.crm.trials.status',$trial->id),['status'=>'completed'])->assertSessionHasNoErrors();
        $this->assertSame('TRIAL_COMPLETED',$lead->refresh()->stage);
        $this->assertNull($lead->converted_member_id);
        $this->assertDatabaseCount('member_payments',0);
        $this->post(route('crm.contact',$lead->id),['kind'=>'Lost','reason'=>'Timing','details'=>'Late shift'])->assertSessionHasNoErrors();
        $this->post(route('crm.contact',$lead->id),['kind'=>'Reopen','details'=>'Changed shift'])->assertSessionHasNoErrors();
        $this->get(route('crm.history',$lead->id))->assertOk()->assertSee('Late shift');
        $this->post(route('app.members.store'),['mode'=>'new','branch_id'=>$branch->id,'lead_id'=>$lead->id,
            'membership_plan_id'=>$plan->id,'first_name'=>'New','last_name'=>'Person','phone'=>$lead->phone,
            'join_date'=>now('Asia/Kolkata')->toDateString()])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $lead->refresh();
        $this->assertNotNull($lead->crm_membership_id);
        $this->get(route('crm.history',$lead->id))->assertOk()->assertSee('Payment pending')->assertSee('10 days');
        foreach ([4000,6000] as $amount) {
            \App\Models\MemberPayment::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$lead->converted_member_id,
                'membership_id'=>$lead->crm_membership_id,'amount'=>$amount,'payment_method'=>'cash','payment_date'=>today()]);
            $this->get(route('crm.history',$lead->id))->assertOk()->assertSee($amount===4000 ? 'Partially paid' : 'Fully paid');
        }
        $this->get(route('crm.insights',['from'=>today()->subDays(14)->toDateString(),'to'=>today()->addDay()->toDateString()]))->assertOk()->assertSee('10,000.00')->assertSee('300%');
        $this->getJson(route('crm.duplicate',['phone'=>$lead->phone]))->assertOk()->assertJsonPath('url',route('crm.history',$lead->id));
        $this->get(route('app.dashboard'))->assertOk();
        foreach (['app.crm.enquiries','app.leads.index','app.leads.create','app.crm.conversions','app.crm.index','app.crm.reports'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('app.leads.edit',$lead->id))->assertOk();
        $this->get(route('app.members.show',$ref->id))->assertOk()->assertSee('New Person');
    }
}
