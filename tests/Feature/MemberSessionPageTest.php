<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassSchedule;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MemberSessionPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_linked_member_can_open_empty_and_populated_session_pages(): void
    {
        $tenant = Tenant::create(['name'=>'Session Test Gym','slug'=>'session-test-'.uniqid(),'currency'=>'INR','timezone'=>'Asia/Kolkata','status'=>'ACTIVE']);
        $this->attachProSubscription($tenant);
        $branch = Branch::create(['tenant_id'=>$tenant->id,'name'=>'Main','code'=>'MAIN','is_main'=>true]);
        $user = User::create(['tenant_id'=>$tenant->id,'name'=>'Member','email'=>uniqid().'@example.test','password'=>bcrypt('test-password'),'role'=>'member','status'=>'ACTIVE']);
        $member = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'user_id'=>$user->id,'member_code'=>'TEST-'.uniqid(),'first_name'=>'Test','last_name'=>'Member','phone'=>'9876543210','join_date'=>today()->toDateString(),'status'=>'ACTIVE']);
        $plan = MembershipPlan::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Monthly','price'=>1000,'duration_type'=>'months','duration_value'=>1]);
        Membership::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$member->id,'membership_plan_id'=>$plan->id,'start_date'=>today()->subDay(),'end_date'=>today()->addMonth(),'price'=>1000,'final_amount'=>1000,'paid_amount'=>1000,'status'=>'ACTIVE']);
        $this->actingAs($user)->get(route('app.portal.sessions'))->assertOk()->assertSee('No sessions scheduled');
        $class = GymClass::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Test Yoga','class_type'=>'Yoga','capacity'=>10,'fee'=>0,'status'=>'ACTIVE','is_active'=>true]);
        $date = now('Asia/Kolkata')->addDay();
        ClassSchedule::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'gym_class_id'=>$class->id,'day_of_week'=>strtolower($date->format('l')),'start_time'=>'07:00:00','end_time'=>'08:00:00','is_active'=>true]);
        $this->get(route('app.portal.sessions',['date'=>$date->toDateString(),'category'=>'yoga']))->assertOk()->assertSee('Test Yoga');
        $this->get(route('app.portal.sessions',['view'=>'bookings']))->assertOk()->assertSee('No bookings yet');
    }
}
