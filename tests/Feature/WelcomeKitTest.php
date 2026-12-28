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

class WelcomeKitTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_welcome_link(): void
    {
        $tenant = Tenant::create(['name' => 'Conversion Gym', 'slug' => 'enrollment-gym', 'email' => 'owner@enrollment.test', 'phone' => '9999999999', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'ACTIVE']);
        $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'Main', 'code' => 'MAIN', 'is_main' => true, 'is_active' => true]);
        $owner = User::create(['tenant_id' => $tenant->id, 'name' => 'Owner', 'email' => 'owner@enrollment.test', 'password' => Hash::make('password'), 'role' => 'gym_owner', 'status' => 'ACTIVE']);
        TenantContext::setTenant($tenant);
        TenantContext::setBranch($branch);
        $this->attachProSubscription($tenant);
        $this->actingAs($owner);
        $ref = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_code'=>'R01',
            'gender'=>'MALE','first_name'=>'Referring','last_name'=>'Member','phone'=>'9123456780','join_date'=>today(),'status'=>'ACTIVE']);
        $plan = MembershipPlan::create(['tenant_id'=>$tenant->id,'name'=>'Annual','duration_type'=>'years',
            'duration_value'=>1,'price'=>10000,'tax_rate'=>0,'is_active'=>true]);
        $keys = ['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$ref->id];
        $membership = Membership::create($keys+['membership_plan_id'=>$plan->id,'start_date'=>today()->subDays(20),'end_date'=>today()->addMonth(),
            'price'=>10000,'discount'=>0,'tax'=>0,'final_amount'=>10000,'paid_amount'=>5000,'status'=>'ACTIVE']);
        \App\Models\MemberPayment::create($keys+['membership_id'=>$membership->id,'amount'=>5000,'payment_method'=>'split',
            'notes'=>'Split Payment: CASH ₹2,000.00 + UPI ₹3,000.00','payment_date'=>today()]);
        $male = 'https://chat.whatsapp.com/Men123';
        $common = 'https://chat.whatsapp.com/Common';
        $config = ['mode'=>'separate','common'=>$common,'male'=>$male];
        $this->post(route('welcome.save'), $config)->assertSessionHasNoErrors();
        $share = route('welcome.share',$ref->id);
        $redirect = $this->post($share)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/919123456780?', $redirect);
        preg_match('~/welcome/[a-f0-9]{64}~', rawurldecode($redirect), $match);
        auth()->logout();
        TenantContext::setTenant(null);
        $this->get($match[0])->assertOk()->assertSee($male)->assertDontSee($common)
            ->assertSee('View latest invoice')->assertSee('Complete health declaration');
        $this->travel(8)->days();
        $this->get($match[0])->assertNotFound();
    }

    public function test_no_group_fallback(): void
    {
        $controller = \App\Http\Controllers\Web\WelcomeKitController::class;
        $config = ['mode'=>'separate','common'=>'all','female'=>'women'];
        $this->assertNull($controller::group($config, 'Male'));
        $this->assertNull($controller::group($config, null));
        $this->assertSame('women', $controller::group($config, 'FEMALE'));
        $this->assertSame('all', $controller::group(['mode'=>'common']+$config, null));
        $this->assertNull($controller::group(['mode'=>'disabled']+$config, 'female'));
    }
}
