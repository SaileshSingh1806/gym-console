<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\ClassBooking;
use App\Models\ClassSchedule;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MemberUpcomingSessions;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MemberSessionPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_class_status_changes_at_end_time_without_marking_attendance(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 07:30:00', 'Asia/Kolkata'));
        $tenant = Tenant::create(['name'=>'Session Test Gym','slug'=>'session-test-'.uniqid(),'currency'=>'INR','timezone'=>'Asia/Kolkata','status'=>'ACTIVE']);
        $this->attachProSubscription($tenant);
        $branch = Branch::create(['tenant_id'=>$tenant->id,'name'=>'Main','code'=>'MAIN','is_main'=>true]);
        $user = User::create(['tenant_id'=>$tenant->id,'name'=>'Member','email'=>uniqid().'@example.test','password'=>bcrypt('test-password'),'role'=>'member','status'=>'ACTIVE']);
        $member = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'user_id'=>$user->id,'member_code'=>'TEST-'.uniqid(),'first_name'=>'Test','last_name'=>'Member','phone'=>'9876543210','join_date'=>today()->toDateString(),'status'=>'ACTIVE']);
        $plan = MembershipPlan::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Monthly','price'=>1000,'duration_type'=>'months','duration_value'=>1]);
        Membership::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$member->id,'membership_plan_id'=>$plan->id,'start_date'=>today()->subDay(),'end_date'=>today()->addMonth(),'price'=>1000,'final_amount'=>1000,'paid_amount'=>1000,'status'=>'ACTIVE']);
        $class = GymClass::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Morning Yoga','class_type'=>'Yoga','capacity'=>10,'fee'=>0,'status'=>'ACTIVE','is_active'=>true]);
        $schedule = ClassSchedule::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'gym_class_id'=>$class->id,'day_of_week'=>'wednesday','start_time'=>'07:00:00','end_time'=>'08:00:00','is_active'=>true]);

        $this->actingAs($user)->get(route('app.portal.sessions',['date'=>'2026-12-16','category'=>'yoga']))
            ->assertOk()->assertSee('Session started')->assertDontSee('Session completed');
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 08:00:00', 'Asia/Kolkata'));
        $this->get(route('app.portal.sessions',['date'=>'2026-12-16','category'=>'yoga']), ['X-Session-Content' => '1'])
            ->assertOk()->assertHeader('X-Session-Content', '1')->assertViewIs('app.portal.partials.session-content')
            ->assertSee('Session completed')->assertDontSee('Session started')->assertDontSee('Enroll');
        $this->get(route('app.portal.sessions',['date'=>'2026-12-16','category'=>'yoga']))
            ->assertOk()->assertSee('Session completed')->assertDontSee('Session started')->assertDontSee('Enroll');

        $booking = ClassBooking::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'class_schedule_id'=>$schedule->id,'member_id'=>$member->id,'booking_date'=>'2026-12-16','status'=>'BOOKED']);
        $this->get(route('app.portal.sessions',['view'=>'bookings']))
            ->assertOk()->assertSee('Session completed')->assertDontSee('Cancel Booking');
        $this->assertSame('BOOKED', $booking->fresh()->status);
        $this->travelBack();
    }

    public function test_linked_member_can_open_empty_and_populated_session_pages(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 12:00:00', 'Asia/Kolkata'));
        $tenant = Tenant::create(['name'=>'Session Test Gym','slug'=>'session-test-'.uniqid(),'currency'=>'INR','timezone'=>'Asia/Kolkata','status'=>'ACTIVE']);
        $this->attachProSubscription($tenant);
        $branch = Branch::create(['tenant_id'=>$tenant->id,'name'=>'Main','code'=>'MAIN','is_main'=>true]);
        $user = User::create(['tenant_id'=>$tenant->id,'name'=>'Member','email'=>uniqid().'@example.test','password'=>bcrypt('test-password'),'role'=>'member','status'=>'ACTIVE']);
        $member = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'user_id'=>$user->id,'member_code'=>'TEST-'.uniqid(),'first_name'=>'Test','last_name'=>'Member','phone'=>'9876543210','join_date'=>today()->toDateString(),'status'=>'ACTIVE']);
        $plan = MembershipPlan::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Monthly','price'=>1000,'duration_type'=>'months','duration_value'=>1]);
        Membership::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$member->id,'membership_plan_id'=>$plan->id,'start_date'=>today()->subDay(),'end_date'=>today()->addMonth(),'price'=>1000,'final_amount'=>1000,'paid_amount'=>1000,'status'=>'ACTIVE']);
        $this->actingAs($user)->get(route('app.portal.sessions'))->assertOk()->assertSee('No sessions scheduled');
        $class = GymClass::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Test Yoga','class_type'=>'Yoga','capacity'=>10,'fee'=>0,'cancellation_hours'=>0,'status'=>'ACTIVE','is_active'=>true]);
        $date = now('Asia/Kolkata')->addDay();
        $schedule = ClassSchedule::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'gym_class_id'=>$class->id,'day_of_week'=>strtolower($date->format('l')),'start_time'=>'07:00:00','end_time'=>'08:00:00','is_active'=>true]);
        $this->get(route('app.portal.sessions',['date'=>$date->toDateString(),'category'=>'yoga']))->assertOk()->assertSee('Test Yoga')->assertSee('Tomorrow')->assertSee('Enroll');
        $this->get(route('app.portal.sessions',['date'=>$date->copy()->addWeek()->toDateString(),'category'=>'yoga']))
            ->assertOk()->assertSee('Test Yoga')->assertSee('All upcoming classes');
        $this->get(route('app.portal.sessions',['period'=>'upcoming']))
            ->assertOk()->assertSee('Test Yoga')->assertSee($date->copy()->addWeek()->format('l, d F'))->assertDontSee('Tomorrow\'s sessions');
        $this->get(route('app.portal.sessions',['period'=>'tomorrow']))->assertOk()->assertSee('Test Yoga');
        $this->get(route('app.portal.sessions',['view'=>'bookings']))->assertOk()->assertSee('No bookings yet');

        $this->postJson(route('app.portal.sessions.store', $schedule->id), ['date' => $date->toDateString()])
            ->assertOk()->assertJsonPath('message', 'Session booked successfully.');
        $booking = ClassBooking::where('member_id', $member->id)->where('class_schedule_id', $schedule->id)->firstOrFail();
        $this->get(route('app.portal.sessions', ['date' => $date->toDateString()]), ['X-Session-Content' => '1'])
            ->assertOk()->assertSee('Booked')->assertDontSee('Enroll');
        $this->get(route('app.portal.sessions', ['view' => 'bookings']), ['X-Session-Content' => '1'])
            ->assertOk()->assertSee('Confirmed');
        $this->postJson(route('app.portal.sessions.cancel', $booking->id))
            ->assertOk()->assertJsonPath('message', 'Booking cancelled.');
        $this->get(route('app.portal.sessions', ['date' => $date->toDateString()]), ['X-Session-Content' => '1'])
            ->assertOk()->assertSee('Enroll')->assertDontSee('My Booking');
        $this->get(route('app.portal.sessions', ['view' => 'bookings']), ['X-Session-Content' => '1'])
            ->assertOk()->assertSee('Cancelled')->assertDontSee('Cancel Booking');
        $this->assertSame('CANCELLED', $booking->fresh()->status);
        $this->travelBack();
    }

    public function test_upcoming_preview_keeps_tomorrow_visible_when_today_has_three_sessions(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 06:00:00', 'Asia/Kolkata'));
        $tenant = Tenant::create(['name'=>'Preview Gym','slug'=>'preview-test-'.uniqid(),'currency'=>'INR','timezone'=>'Asia/Kolkata','status'=>'ACTIVE']);
        $branch = Branch::create(['tenant_id'=>$tenant->id,'name'=>'Main','code'=>'MAIN','is_main'=>true]);
        $member = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_code'=>'TEST-'.uniqid(),'first_name'=>'Test','last_name'=>'Member','phone'=>'9876543210','join_date'=>'2026-12-16','status'=>'ACTIVE']);
        $class = GymClass::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Yoga','class_type'=>'Yoga','capacity'=>10,'fee'=>0,'status'=>'ACTIVE','is_active'=>true]);
        foreach (['07:00:00', '09:00:00', '11:00:00'] as $start) {
            ClassSchedule::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'gym_class_id'=>$class->id,'day_of_week'=>'wednesday','start_time'=>$start,'end_time'=>\Carbon\Carbon::parse($start)->addHour()->format('H:i:s'),'is_active'=>true]);
        }
        ClassSchedule::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'gym_class_id'=>$class->id,'day_of_week'=>'thursday','start_time'=>'07:00:00','end_time'=>'08:00:00','is_active'=>true]);

        TenantContext::reset();
        TenantContext::setTenant($tenant);
        $preview = MemberUpcomingSessions::forMember($member, $tenant);
        TenantContext::reset();

        $this->assertCount(3, $preview);
        $this->assertSame(['2026-12-16', '2026-12-16', '2026-12-17'], $preview->pluck('date')->all());
        $this->travelBack();
    }

    public function test_steam_booking_enforces_gender_maintenance_and_daily_limit(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 07:00:00', 'Asia/Kolkata'));
        $tenant = Tenant::create(['name'=>'Steam Test Gym','slug'=>'steam-test-'.uniqid(),'currency'=>'INR','timezone'=>'Asia/Kolkata','status'=>'ACTIVE']);
        $this->attachProSubscription($tenant);
        $branch = Branch::create(['tenant_id'=>$tenant->id,'name'=>'Main','code'=>'MAIN','is_main'=>true]);
        $user = User::create(['tenant_id'=>$tenant->id,'name'=>'Member','email'=>uniqid().'@example.test','password'=>bcrypt('test-password'),'role'=>'member','status'=>'ACTIVE']);
        $member = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'user_id'=>$user->id,'member_code'=>'TEST-'.uniqid(),'first_name'=>'Test','last_name'=>'Member','phone'=>'9876543210','gender'=>'male','join_date'=>'2026-12-15','status'=>'ACTIVE']);
        $plan = MembershipPlan::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Monthly','price'=>1000,'duration_type'=>'months','duration_value'=>1]);
        Membership::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$member->id,'membership_plan_id'=>$plan->id,'start_date'=>'2026-12-15','end_date'=>'2027-01-15','price'=>1000,'final_amount'=>1000,'paid_amount'=>1000,'status'=>'ACTIVE']);
        $class = GymClass::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Steam Room','class_type'=>'Steam','capacity'=>2,'fee'=>0,'status'=>'ACTIVE','is_active'=>true,'steam_advance_hours'=>24]);
        $base = ['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'gym_class_id'=>$class->id,'day_of_week'=>'wednesday','is_active'=>true];
        $female = ClassSchedule::create($base + ['start_time'=>'08:00:00','end_time'=>'09:00:00','steam_access'=>'female']);
        $blocked = ClassSchedule::create($base + ['start_time'=>'09:00:00','end_time'=>'10:00:00','steam_access'=>'male','steam_blocked_date'=>'2026-12-16']);
        $first = ClassSchedule::create($base + ['start_time'=>'10:00:00','end_time'=>'11:00:00','steam_access'=>'male']);
        $second = ClassSchedule::create($base + ['start_time'=>'11:00:00','end_time'=>'12:00:00','steam_access'=>'male']);

        $this->actingAs($user)->get(route('app.portal.sessions',['date'=>'2026-12-16','category'=>'steam']))
            ->assertOk()->assertSee('Female only')->assertDontSee('9:00 AM – 10:00 AM')->assertSee('Hourly slots');
        $this->post(route('app.portal.sessions.store',$female->id),['date'=>'2026-12-16','category'=>'steam'])->assertSessionHasErrors('session');
        $this->post(route('app.portal.sessions.store',$blocked->id),['date'=>'2026-12-16','category'=>'steam'])->assertSessionHasErrors('session');
        $this->post(route('app.portal.sessions.store',$first->id),['date'=>'2026-12-16','category'=>'steam'])->assertSessionHas('success');
        $this->post(route('app.portal.sessions.store',$second->id),['date'=>'2026-12-16','category'=>'steam'])->assertSessionHasErrors('session');
        $this->assertDatabaseHas('class_bookings',['class_schedule_id'=>$first->id,'member_id'=>$member->id,'status'=>'BOOKED']);
        $this->assertDatabaseMissing('class_bookings',['class_schedule_id'=>$second->id,'member_id'=>$member->id]);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 11:00:00', 'Asia/Kolkata'));
        $this->get(route('app.portal.sessions',['date'=>'2026-12-16','category'=>'steam']))
            ->assertOk()->assertSee('Session completed')->assertSee('Session started');
        $this->assertDatabaseHas('class_bookings',['class_schedule_id'=>$first->id,'member_id'=>$member->id,'status'=>'BOOKED']);
        $this->travelBack();
    }

    public function test_home_weekly_attendance_counts_visits_not_unique_days(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 12:00:00', 'Asia/Kolkata'));
        $tenant = Tenant::create(['name'=>'Attendance Test Gym','slug'=>'weekly-attendance-'.uniqid(),'currency'=>'INR','timezone'=>'Asia/Kolkata','status'=>'ACTIVE']);
        $this->attachProSubscription($tenant);
        $branch = Branch::create(['tenant_id'=>$tenant->id,'name'=>'Main','code'=>'MAIN','is_main'=>true]);
        $user = User::create(['tenant_id'=>$tenant->id,'name'=>'Member','email'=>uniqid().'@example.test','password'=>bcrypt('test-password'),'role'=>'member','status'=>'ACTIVE']);
        $member = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'user_id'=>$user->id,'member_code'=>'TEST-'.uniqid(),'first_name'=>'Test','last_name'=>'Member','phone'=>'9876543210','join_date'=>'2026-12-01','status'=>'ACTIVE']);
        $plan = MembershipPlan::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Monthly','price'=>1000,'duration_type'=>'months','duration_value'=>1]);
        Membership::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$member->id,'membership_plan_id'=>$plan->id,'start_date'=>'2026-12-01','end_date'=>'2027-01-01','price'=>1000,'final_amount'=>1000,'paid_amount'=>1000,'status'=>'ACTIVE']);
        foreach (['2026-12-10 07:00:00','2026-12-14 07:00:00','2026-12-14 17:00:00','2026-12-16 07:00:00'] as $checkIn) {
            Attendance::create([
                'tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$member->id,
                'date'=>substr($checkIn,0,10),'check_in'=>$checkIn,'method'=>'manual','status'=>'PRESENT',
            ]);
        }

        $response = $this->actingAs($user)->get(route('app.portal'));
        $response->assertOk()->assertSee('Weekly Attendance')->assertSee('Last visit: Today');
        $response->assertViewHas('attendanceStats', fn ($stats) => $stats['week'] === 3
            && count($stats['week_dates']) === 2 && $stats['month'] === 4);
        $this->travelBack();
    }

    public function test_day_off_is_date_specific_and_blocks_member_and_desk_reservations(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 07:00:00', 'Asia/Kolkata'));
        $tenant = Tenant::create(['name'=>'Day Off Test Gym','slug'=>'day-off-'.uniqid(),'currency'=>'INR','timezone'=>'Asia/Kolkata','status'=>'ACTIVE']);
        $this->attachProSubscription($tenant);
        $branch = Branch::create(['tenant_id'=>$tenant->id,'name'=>'Main','code'=>'MAIN','is_main'=>true]);
        $owner = User::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Owner','email'=>uniqid().'@example.test','password'=>bcrypt('test-password'),'role'=>'gym_owner','status'=>'ACTIVE']);
        $user = User::create(['tenant_id'=>$tenant->id,'name'=>'Member','email'=>uniqid().'@example.test','password'=>bcrypt('test-password'),'role'=>'member','status'=>'ACTIVE']);
        $member = Member::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'user_id'=>$user->id,'member_code'=>'TEST-'.uniqid(),'first_name'=>'Test','last_name'=>'Member','phone'=>'9876543210','join_date'=>'2026-12-15','status'=>'ACTIVE']);
        $plan = MembershipPlan::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Monthly','price'=>1000,'duration_type'=>'months','duration_value'=>1]);
        Membership::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'member_id'=>$member->id,'membership_plan_id'=>$plan->id,'start_date'=>'2026-12-15','end_date'=>'2027-01-15','price'=>1000,'final_amount'=>1000,'paid_amount'=>1000,'status'=>'ACTIVE']);
        $class = GymClass::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'name'=>'Day Off Yoga','class_type'=>'Yoga','capacity'=>4,'fee'=>0,'status'=>'ACTIVE','is_active'=>true]);
        $schedule = ClassSchedule::create(['tenant_id'=>$tenant->id,'branch_id'=>$branch->id,'gym_class_id'=>$class->id,'day_of_week'=>'wednesday','start_time'=>'08:00:00','end_time'=>'09:00:00','is_active'=>true]);
        $this->actingAs($owner)->post(route('app.classes.day-off',['action'=>'off']), ['gym_class_id'=>'all','date'=>'2026-12-16'])->assertSessionHas('success');
        $this->post(route('app.classes.day-off'), ['gym_class_id'=>(string)$class->id,'date'=>'2026-12-23','action'=>'off'])->assertSessionHas('success');
        $this->assertSame(['2026-12-16','2026-12-23'], $class->fresh()->session_off_dates);
        $this->get(route('app.classes.index'))->assertOk()->assertSee('Closed for today');
        $this->post(route('app.classes.book',$schedule->id),['member_id'=>$member->id,'booking_date'=>'2026-12-16'])->assertSessionHasErrors('session');

        $this->actingAs($user)->get(route('app.portal.sessions',['date'=>'2026-12-16']))->assertOk()->assertDontSee('Day Off Yoga');
        $this->post(route('app.portal.sessions.store',$schedule->id),['date'=>'2026-12-16'])->assertSessionHasErrors('session');
        $this->assertTrue(MemberUpcomingSessions::forMember($member,$tenant)->isEmpty());
        $this->assertDatabaseMissing('class_bookings',['class_schedule_id'=>$schedule->id,'member_id'=>$member->id,'booking_date'=>'2026-12-16']);

        $this->actingAs($owner)->post(route('app.classes.day-off',['action'=>'open']), ['gym_class_id'=>(string)$class->id,'date'=>'2026-12-16'])->assertSessionHas('success');
        $this->assertSame(['2026-12-23'], $class->fresh()->session_off_dates);
        $this->actingAs($user)->get(route('app.portal.sessions',['date'=>'2026-12-16']))->assertOk()->assertSee('Day Off Yoga');
        $this->get(route('app.portal.sessions',['date'=>'2026-12-23']))->assertOk()->assertDontSee('Day Off Yoga');
        $this->travelBack();
    }
}
