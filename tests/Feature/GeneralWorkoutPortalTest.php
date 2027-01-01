<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Services\GeneralWorkoutLibrary;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use App\Services\WorkoutPlanAssignmentArchiver;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GeneralWorkoutPortalTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;

    protected Branch $branchA;

    protected User $ownerA;

    protected User $memberUserA;

    protected Member $memberA;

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

        $this->tenantA = Tenant::create([
            'name' => 'General Workout Gym',
            'slug' => 'general-workout-gym',
            'email' => 'owner@generalworkoutgym.com',
            'phone' => '9876543210',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
        ]);

        $this->branchA = $this->tenantA->branches()->create([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_main' => true,
            'is_active' => true,
        ]);

        $this->ownerA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Owner',
            'email' => 'owner@generalworkoutgym.com',
            'phone' => '9876543210',
            'password' => Hash::make('Password@123'),
            'role' => 'gym_owner',
            'status' => 'ACTIVE',
        ]);

        TenantContext::setTenant($this->tenantA);
        app(SubscriptionService::class)->activateSubscription(
            $this->tenantA,
            $proPlan,
            'yearly',
            'manual',
            'TXN-GD-INIT',
            49990
        );

        $this->memberUserA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Member User',
            'email' => 'member@generalworkoutgym.com',
            'phone' => '9876500001',
            'password' => Hash::make('Password@123'),
            'role' => 'member',
            'status' => 'ACTIVE',
        ]);

        $this->memberA = Member::create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchA->id,
            'user_id' => $this->memberUserA->id,
            'member_code' => 'GD001',
            'first_name' => 'Member',
            'last_name' => 'User',
            'phone' => '9876500001',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);

        $plan = MembershipPlan::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Monthly',
            'duration_type' => 'months',
            'duration_value' => 1,
            'price' => 2000,
            'tax_rate' => 0,
            'is_active' => true,
        ]);

        Membership::create([
            'tenant_id' => $this->tenantA->id,
            'branch_id' => $this->branchA->id,
            'member_id' => $this->memberA->id,
            'membership_plan_id' => $plan->id,
            'start_date' => now()->subDays(2)->toDateString(),
            'end_date' => now()->addDays(28)->toDateString(),
            'price' => 2000,
            'final_amount' => 2000,
            'paid_amount' => 2000,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_member_profile_limits_contact_updates_and_renders_receipts(): void
    {
        $this->actingAs($this->memberUserA)->post(route('app.portal.contact.update'), [
            'address' => 'New address', 'phone' => '0000000000', 'status' => 'EXPIRED',
            'emergency_contact_phone' => '9876543210',
        ])->assertSessionHas('profile_saved');
        $member = $this->memberA->fresh();
        $this->assertSame('New address', $member->address);
        $this->assertSame('9876500001', $member->phone);
        $this->assertSame('ACTIVE', $member->status);
        $this->post(route('app.portal.contact.update'), ['emergency_contact_phone'=>'invalid'])
            ->assertSessionHasErrors('emergency_contact_phone');

        $payment = $member->payments()->create([
            'tenant_id'=>$member->tenant_id, 'branch_id'=>$member->branch_id,
            'membership_id'=>$member->activeMembership->id, 'amount'=>500,
            'payment_method'=>'CASH', 'invoice_number'=>'INV-PROFILE-01',
        ]);
        $this->get(route('app.portal', ['tab'=>'memberships']), ['X-Portal-Screen'=>'1'])
            ->assertOk()->assertSee('View membership')->assertSee('Payment history')
            ->assertSee('View receipt')->assertSee(route('app.invoices.show', $payment->id), false);
    }

    public function test_armour_palette_sets_white_button_text_and_preserves_other_settings(): void
    {
        $this->tenantA->update([
            'settings' => ['member_accent_color' => '#ff0000', 'pwa_name' => 'My gym'],
        ]);
        $migration = require database_path('migrations/2027_01_01_153000_apply_armour_member_palette.php');
        $migration->up();
        $this->assertSame('#ff0000', $this->tenantA->fresh()->memberAccentColor());

        $this->tenantA->update(['slug' => 'armour-24-7-gym']);
        $migration->up();
        $this->assertSame('My gym', $this->tenantA->fresh()->settings['pwa_name']);
        $this->memberUserA->unsetRelation('tenant');
        $this->actingAs($this->memberUserA)->get(route('app.portal'))->assertOk()
            ->assertSee('--member-brand: 213 9 32', false)
            ->assertSee('--member-on-accent: #FFFFFF', false)
            ->assertSee('--member-fg: 255 255 255', false)
            ->assertSee('--member-fg: 0 0 0', false);
    }

    public function test_armour_member_palette_does_not_replace_other_gym_colours(): void
    {
        $url = route('app.portal', ['tab'=>'memberships']);
        $this->actingAs($this->memberUserA)->get($url)->assertOk()->assertDontSee('--member-brand: 255 0 0', false);
        $this->tenantA->update(['name'=>'ARMOUR 24-7 GYM']);
        $this->memberUserA->unsetRelation('tenant');
        $this->get($url)->assertOk()
            ->assertSee('--member-brand: 255 0 0', false)
            ->assertSee('const dark = preference.matches;', false);

        $this->get(route('app.portal'))->assertOk()
            ->assertSee('Weekly Attendance')
            ->assertSee('this month')
            ->assertSee('m-workout', false);
    }

    public function test_saved_member_colour_overrides_armour_default(): void
    {
        $this->tenantA->update([
            'name' => 'ARMOUR 24-7 GYM',
            'settings' => ['member_accent_color' => '#1256ab'],
        ]);
        $this->memberUserA->unsetRelation('tenant');

        $this->actingAs($this->memberUserA)->get(route('app.portal'))
            ->assertOk()
            ->assertSee('--member-brand: 18 86 171', false)
            ->assertDontSee('--member-brand: 255 0 0', false);

        $this->tenantA->settings = ['member_accent_color' => 'invalid'];
        $this->assertSame('#FF0000', $this->tenantA->memberAccentColor());
    }

    public function test_owner_can_save_member_font_colours_for_both_appearances(): void
    {
        $url = route('pwa.branding.save');
        $this->actingAs($this->ownerA)->post($url, [
            'member_accent_color' => '#ff0000',
            'member_font_dark' => '#fafafa',
            'member_font_light' => '#112233',
        ])->assertSessionHasNoErrors();

        $this->post($url, ['member_font_dark' => 'invalid'])->assertSessionHasErrors('member_font_dark');
        $this->post($url, ['member_accent_color' => '#007788'])->assertSessionHasNoErrors();
        $this->memberUserA->unsetRelation('tenant');
        $this->actingAs($this->memberUserA)->get(route('app.portal'))->assertOk()
            ->assertSee('--member-brand: 0 119 136', false)
            ->assertSee('--member-fg: 250 250 250', false)
            ->assertSee('--member-fg: 17 34 51', false);
    }

    public function test_member_alerts_are_private_deduplicated_and_preference_aware(): void
    {
        $alerts = new \App\Services\MemberAlerts();
        $url = route('member.alerts');
        $this->actingAs($this->memberUserA);
        foreach ([1,2] as $_) {
            $alerts::notify($this->memberA,'measurement','measurement:abc','New report','Open report','attendance');
        }
        $this->assertDatabaseCount('member_alerts',1);
        $this->get($url)->assertOk()->assertSee('New report')->assertSee('Mark all as read');
        $this->post($url,['action'=>'read'])->assertRedirect();
        $this->get($url.'?unread=1')->assertOk()->assertDontSee('New report');
        $this->post($url,['action'=>'preferences','enabled'=>['membership']])->assertRedirect();
        $alerts::notify($this->memberA,'offer','offer:1','Promo','Gym offer','overview');
        $this->assertDatabaseCount('member_alerts',1);
        $this->get(route('gym.alerts'))->assertForbidden();
        $this->assertFalse(\App\Services\MemberPush::validEndpoint('https://localhost/push'));
        $this->assertTrue(\App\Services\MemberPush::validEndpoint('https://fcm.googleapis.com/fcm/send/test'));
    }

    public function test_owner_can_review_and_queue_a_branch_announcement_once(): void
    {
        $url = route('gym.alerts');
        $this->actingAs($this->ownerA)->get($url)->assertOk()->assertSee('Review announcement');
        $input = ['title'=>'Notice','body'=>'New hours','category'=>'announcement','inbox'=>1,
            'audience'=>'active','branch'=>$this->branchA->id,'timing'=>'now','request_id'=>(string) \Illuminate\Support\Str::uuid()];
        $this->memberA->update(['metadata'=>['portal_access_enabled'=>false]]);
        $this->postJson($url,$input+['preview'=>1])->assertOk()->assertJson(['inbox'=>0,'push'=>0]);
        $this->memberA->update(['metadata'=>['portal_access_enabled'=>true]]);
        $this->postJson($url,$input+['preview'=>1])->assertOk()->assertJson(['inbox'=>1,'push'=>0]);
        $this->assertDatabaseCount('gym_broadcasts',0);
        $this->post($url,$input+['confirmed'=>1])->assertRedirect();
        $service = new \App\Services\MemberAlerts();
        $service->broadcasts($this->tenantA);
        $service->broadcasts($this->tenantA);
        $this->assertDatabaseCount('member_alerts',1);
        $this->actingAs($this->memberUserA)->get(route('member.alerts'))->assertOk()->assertSee('New hours');
    }

    public function test_expiry_and_dues_are_deduplicated_and_settlement_suppresses_pending_push(): void
    {
        $this->travelTo(now('Asia/Kolkata')->setTime(10,0));
        TenantContext::reset();
        $membership = Membership::where('tenant_id',$this->tenantA->id)->where('member_id',$this->memberA->id)->sole();
        $membership->update(['end_date'=>now('Asia/Kolkata')->addDays(3)->toDateString(),'paid_amount'=>500]);
        $service = new \App\Services\MemberAlerts();
        $service->reminders($this->tenantA);
        $service->reminders($this->tenantA);
        $this->assertDatabaseCount('member_alerts',2);
        $alert = \Illuminate\Support\Facades\DB::table('member_alerts')->where('category','payment')->first();
        $sender = new \App\Services\MemberPush();
        $this->assertTrue($sender->current($alert));
        $membership->update(['paid_amount'=>2000]);
        $this->assertFalse($sender->current($alert));
    }

    public function test_beginner_workout_is_available_without_an_assigned_plan(): void
    {
        $plans = GeneralWorkoutLibrary::plans($this->tenantA->id, $this->memberA->id);
        $plan = $plans->sole();

        $this->assertSame('Beginner Workout Plan', $plan->title);
        $this->assertSame('general_fitness', $plan->goal);
        $this->assertSame('Beginner', $plan->level);
        $this->assertEqualsCanonicalizing(
            ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'],
            $plan->exercises->pluck('day')->unique()->values()->all()
        );
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'] as $day) {
            $this->assertSame(7, $plan->exercises->where('day', $day)->count());
        }
        $this->assertLessThan(0, $plan->id);
        $this->assertSame(42, $plan->exercises->pluck('id')->unique()->count());

        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertSee('Beginner Workout Plan')
            ->assertSee('Exercise Library')
            ->assertSee('Chest')
            ->assertSee('Back')
            ->assertSee('Legs')
            ->assertSee('Shoulders')
            ->assertSee('Arms')
            ->assertSee('Rest Day')
            ->assertSee('Get PT Guidance')
            ->assertDontSee('Choose your fitness goal')
            ->assertSee('Daily exercises')
            ->assertDontSee('View Workout')
            ->assertDontSee('Hide Workout')
            ->assertSee('Choose set')
            ->assertSee('Watch Video')
            ->assertSee('Log Sets')
            ->assertSee('Workout History');
    }

    public function test_ended_assigned_plan_is_hidden_and_cannot_receive_new_logs(): void
    {
        $endedPlan = WorkoutPlan::create([
            'tenant_id' => $this->tenantA->id,
            'member_id' => $this->memberA->id,
            'title' => 'Removed Workout Plan',
            'goal' => 'general_fitness',
            'level' => 'beginner',
            'start_date' => today()->subMonth(),
            'end_date' => today()->subDay(),
            'is_template' => false,
        ]);
        $exercise = $endedPlan->exercises()->create([
            'day' => 'monday',
            'exercise_name' => 'Removed Exercise',
            'sets' => 3,
            'tracking_type' => 'reps',
            'reps' => '10',
            'sort_order' => 1,
        ]);

        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertDontSee('Removed Workout Plan');

        $this->postJson(route('app.portal.workout-logs.store'), [
            'plan_id' => $endedPlan->id,
            'exercise_id' => $exercise->id,
            'logged_on' => today()->toDateString(),
            'set_number' => 1,
            'reps' => 10,
        ])->assertNotFound();
    }

    public function test_beginner_workout_rotates_stably_between_members(): void
    {
        $firstGroup = GeneralWorkoutLibrary::plans($this->tenantA->id, 1)->sole();
        $secondGroup = GeneralWorkoutLibrary::plans($this->tenantA->id, 2)->sole();
        $sixthGroup = GeneralWorkoutLibrary::plans($this->tenantA->id, 6)->sole();

        $this->assertSame('Bench Press', $firstGroup->exercises->firstWhere('day', 'monday')->exercise_name);
        $this->assertSame('Lat Pulldown', $secondGroup->exercises->firstWhere('day', 'monday')->exercise_name);
        $this->assertSame('Knee raise marches', $sixthGroup->exercises->firstWhere('day', 'monday')->exercise_name);
        $this->assertSame(
            $secondGroup->exercises->where('day', 'monday')->pluck('exercise_name')->all(),
            GeneralWorkoutLibrary::plans($this->tenantA->id, 2)->sole()->exercises->where('day', 'monday')->pluck('exercise_name')->all()
        );
    }

    public function test_armour_assignments_are_archived_without_touching_other_tenants_and_can_be_restored(): void
    {
        $armour = Tenant::create([
            'name' => 'ARMOUR 24-7 GYM',
            'slug' => 'armour-24-7-gym',
            'status' => 'ACTIVE',
        ]);
        $armourBranch = $armour->branches()->create([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_main' => true,
            'is_active' => true,
        ]);
        $armourMember = Member::withoutGlobalScopes()->create([
            'tenant_id' => $armour->id,
            'branch_id' => $armourBranch->id,
            'member_code' => 'ARM001',
            'first_name' => 'Armour',
            'last_name' => 'Member',
            'phone' => '9876500010',
            'join_date' => today(),
            'status' => 'ACTIVE',
        ]);
        $armourPlan = WorkoutPlan::withoutGlobalScopes()->create([
            'tenant_id' => $armour->id,
            'member_id' => $armourMember->id,
            'title' => 'Old assigned plan',
            'goal' => 'muscle_gain',
            'is_template' => false,
        ]);
        $otherPlan = WorkoutPlan::create([
            'tenant_id' => $this->tenantA->id,
            'member_id' => $this->memberA->id,
            'title' => 'Other tenant plan',
            'goal' => 'muscle_gain',
            'is_template' => false,
        ]);

        $archiver = app(WorkoutPlanAssignmentArchiver::class);

        $this->assertSame(1, $archiver->archiveForTenantName('ARMOUR 24-7 GYM'));
        $this->assertDatabaseHas('workout_plan_assignment_archives', [
            'workout_plan_id' => $armourPlan->id,
            'tenant_id' => $armour->id,
            'member_id' => $armourMember->id,
        ]);
        $this->assertDatabaseHas('workout_plans', ['id' => $armourPlan->id, 'member_id' => null]);
        $this->assertDatabaseHas('workout_plans', ['id' => $otherPlan->id, 'member_id' => $this->memberA->id]);

        $this->assertSame(1, $archiver->restoreAll());
        $this->assertDatabaseHas('workout_plans', ['id' => $armourPlan->id, 'member_id' => $armourMember->id]);
    }

    public function test_home_excludes_heavy_tab_payload_and_preserves_lazy_workout_media(): void
    {
        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'overview']))
            ->assertOk()
            ->assertSee('Weekly Attendance')
            ->assertDontSee('Choose your fitness goal')
            ->assertDontSee('x-for="ex in visibleExercises"', false)
            ->assertViewHas('exerciseLibrary', [])
            ->assertViewHas('generalWorkoutPlans', fn ($plans) => $plans->isEmpty());

        $this->get(route('app.portal', ['tab' => 'workouts']), ['X-Portal-Screen' => '1'])
            ->assertOk()
            ->assertHeader('X-Portal-Screen', 'workouts')
            ->assertViewIs('app.portal.partials.screen')
            ->assertSee('loading="lazy" decoding="async" fetchpriority="low"', false)
            ->assertDontSee('previewSource', false)
            ->assertDontSee('preload="metadata" class="absolute inset-0', false)
            ->assertDontSee('Weekly Attendance');

        $this->get(route('app.portal', ['tab' => 'memberships']), ['X-Portal-Screen' => '1'])
            ->assertOk()
            ->assertSee('href="tel:9876543210"', false);
    }

    public function test_coach_tab_distinguishes_an_unassigned_package_from_an_enquiry(): void
    {
        $this->actingAs($this->memberUserA);
        $this->get(route('app.portal', ['tab' => 'pt']), ['X-Portal-Screen' => '1'])
            ->assertOk()
            ->assertSeeInOrder(['Personalised workouts', 'Personalised diet plan', 'One-on-one coaching', 'Enquire now'])
            ->assertDontSee('Your personal training package is active.');

        $data = [
            'activePt' => (object) [
                'trainer' => null, 'used_sessions' => 4, 'total_sessions' => 12,
                'remaining_sessions' => 8, 'end_date' => null, 'package_name' => 'Strength',
            ],
            'member' => (object) ['assignedTrainer' => null],
            'tenant' => $this->tenantA,
            'user' => $this->memberUserA,
            'canConfirmPt' => true,
            'upcomingPtSessions' => collect(),
            'ptSessionsHistory' => collect(),
        ];
        $this->view('app.portal.partials.coach', $data)
            ->assertSee('Your gym will assign a trainer shortly.')
            ->assertSee('Contact reception')
            ->assertDontSee('Enquire about personal training')
            ->assertDontSee('Enquire now')
            ->assertDontSee('Personalised workouts');

        $data['activePt']->trainer = (object) ['full_name' => 'Test Coach', 'photo_path' => null];
        $this->view('app.portal.partials.coach', $data)
            ->assertSee('Test Coach')
            ->assertSee('4 of 12 used')
            ->assertSee('No upcoming sessions')
            ->assertSee('Verify session')
            ->assertDontSee('Your gym will assign a trainer shortly.');
    }

    public function test_every_portal_screen_renders_directly_and_as_a_private_fragment(): void
    {
        $this->actingAs($this->memberUserA);
        foreach ([
            'overview' => 'Weekly Attendance',
            'workouts' => 'Beginner Workout Plan',
            'diets' => 'Nutrition',
            'attendance' => 'Body measurements',
            'pt' => 'Coach',
            'memberships' => 'Contact gym',
        ] as $tab => $label) {
            $url = route('app.portal', ['tab' => $tab]);
            $this->get($url)->assertOk()->assertViewIs('app.portal.index')->assertSee($label);
            $response = $this->get($url, ['X-Portal-Screen' => '1'])
                ->assertOk()
                ->assertHeader('X-Portal-Screen', $tab)
                ->assertViewIs('app.portal.partials.screen')
                ->assertSee($label);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        }
        $this->get(route('app.portal', ['tab' => 'invalid']), ['X-Portal-Screen' => '1'])
            ->assertUnprocessable();
    }

    public function test_measurement_trends_use_recorded_values_and_preserve_history(): void
    {
        $this->memberA->update(['metadata' => ['measurements' => [
            ['date' => '2026-12-01', 'weight' => 72, 'waist' => 32],
        ]]]);
        $url = route('app.portal', ['tab' => 'attendance']);
        $this->actingAs($this->memberUserA)->get($url)
            ->assertOk()->assertSee('Measurement trends')->assertSee('Download measurement CSV')
            ->assertDontSee('Weight trend');

        $this->memberA->update(['metadata' => ['measurements' => [
            ['date' => '2026-12-08', 'weight' => 73, 'waist' => 31],
            ['date' => '2026-12-01', 'weight' => 72, 'waist' => 32],
        ]]]);
        $this->get($url, ['X-Portal-Screen' => '1'])
            ->assertOk()->assertSee('Weight trend')->assertSee('Waist trend')
            ->assertDontSee('Body fat trend')->assertSee('Assessment History')
            ->assertSee('Download measurement CSV');
    }

    public function test_expired_member_cannot_request_portal_fragments(): void
    {
        $this->memberA->update(['status' => 'EXPIRED']);
        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']), ['X-Portal-Screen' => '1'])
            ->assertForbidden();
    }

    public function test_only_shared_same_tenant_templates_override_starter_plans(): void
    {
        $template = WorkoutPlan::create([
            'tenant_id' => $this->tenantA->id,
            'title' => 'Gym Shared Strength Routine',
            'goal' => 'general_fitness',
            'is_template' => true,
        ]);
        $template->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);

        $otherTenant = Tenant::create([
            'name' => 'Other Gym',
            'slug' => 'other-workout-gym',
            'email' => 'owner@otherworkoutgym.com',
            'phone' => '9123456789',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
        ]);
        $other = WorkoutPlan::withoutGlobalScopes()->create([
            'tenant_id' => $otherTenant->id,
            'title' => 'Other Tenant Private Routine',
            'goal' => 'muscle_gain',
            'is_template' => true,
        ]);
        $other->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);

        $plans = GeneralWorkoutLibrary::plans($this->tenantA->id, $this->memberA->id);
        $this->assertSame($template->id, $plans->firstWhere('goal', 'general_fitness')->id);
        $this->assertFalse($plans->contains('id', $other->id));
    }

    public function test_assigned_workout_takes_priority_over_general_plans(): void
    {
        $assigned = WorkoutPlan::create([
            'tenant_id' => $this->tenantA->id,
            'member_id' => $this->memberA->id,
            'title' => 'Personal Strength Plan',
            'goal' => 'muscle_gain',
            'is_template' => false,
        ]);
        $assigned->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);

        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertSee('Personal Strength Plan')
            ->assertDontSee('Choose your fitness goal')
            ->assertDontSee('<span class="block text-sm font-semibold member-text-fg">Workout</span>', false);
    }

    public function test_multiple_assigned_workouts_are_selectable_cards(): void
    {
        foreach (['Initial Workout', 'Updated Workout'] as $title) {
            $plan = WorkoutPlan::create([
                'tenant_id' => $this->tenantA->id,
                'member_id' => $this->memberA->id,
                'title' => $title,
                'goal' => 'muscle_gain',
                'is_template' => false,
            ]);
            $plan->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);
        }

        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertSee('My Workout Plans')
            ->assertSee('Exercise Library')
            ->assertSee('Initial Workout')
            ->assertSee('Updated Workout')
            ->assertSee('View Plan')
            ->assertDontSee('@change="choosePlan($event.target.value)"', false);
    }

    public function test_workout_library_uses_batched_results_and_lazy_media(): void
    {
        $this->actingAs($this->memberUserA)
            ->get(route('app.portal', ['tab' => 'workouts']))
            ->assertOk()
            ->assertSee('Choose a muscle group to explore exercises')
            ->assertSee('x-for="ex in visibleExercises"', false)
            ->assertSee('Show more exercises')
            ->assertSee('Watch Video')
            ->assertSee('Loading video…')
            ->assertSee('Retry Video')
            ->assertSee('loading="lazy" decoding="async" fetchpriority="low"', false)
            ->assertSee("x-on:load=\"\$el.classList.remove('opacity-0')", false)
            ->assertSee('x-on:workout-video-closed.window=', false)
            ->assertSee('this.activeVideo = { ...ex };', false)
            ->assertSee('retryPoster(image, source)', false)
            ->assertDontSee('x-on:error="$el.hidden = true"', false)
            ->assertDontSee(':poster="activeVideo.thumbnail_url', false)
            ->assertDontSee('previewSource', false);
    }

    public function test_workout_sets_are_persisted_updated_and_visible_in_history(): void
    {
        $this->actingAs($this->memberUserA);
        $plan = GeneralWorkoutLibrary::plans($this->tenantA->id, $this->memberA->id)->firstWhere('goal', 'general_fitness');
        // The opening exercise may be a timed warm-up. This case edits reps and weight.
        $exercise = $plan->exercises->first(fn ($item) => $item->tracking_type !== 'time');
        $this->assertNotNull($exercise);
        $date = now('Asia/Kolkata')->toDateString();
        $payload = ['plan_id' => $plan->id, 'exercise_id' => $exercise->id, 'set_number' => 1,
            'logged_on' => $date, 'reps' => 10, 'weight_kg' => 12.5];

        $response = $this->postJson(route('app.portal.workout-logs.store'), $payload)
            ->assertOk()->assertJsonPath('log.reps', 10)->assertJsonPath('log.exercise_name', $exercise->exercise_name);
        $id = $response->json('log.id');
        $this->postJson(route('app.portal.workout-logs.store'), array_replace($payload, ['reps' => 12]))
            ->assertOk()->assertJsonPath('log.id', $id)->assertJsonPath('log.reps', 12);
        $this->assertDatabaseCount('member_workout_logs', 1);
        $this->assertDatabaseHas('member_workout_logs', ['tenant_id' => $this->tenantA->id,
            'member_id' => $this->memberA->id, 'logged_on' => $date, 'weight_kg' => 12.5, 'reps' => 12]);
        $today = $this->getJson(route('app.portal.workout-logs.index'))->assertOk()
            ->assertJsonPath('date', $date)->assertJsonPath('logs.0.id', $id);
        $this->assertStringContainsString('no-store', $today->headers->get('Cache-Control'));
        $this->getJson(route('app.portal.workout-logs.index', ['mode' => 'history']))
            ->assertOk()->assertJsonPath('logs.0.id', $id)->assertJsonPath('has_more', false);

        $this->travel(1)->days();
        $this->getJson(route('app.portal.workout-logs.index'))
            ->assertOk()->assertJsonCount(0, 'logs');
        $this->getJson(route('app.portal.workout-logs.index', ['mode' => 'previous', 'plan_id' => $plan->id, 'exercise_id' => $exercise->id]))
            ->assertOk()->assertJsonPath('date', $date)->assertJsonPath('logs.0.reps', 12);
        $this->postJson(route('app.portal.workout-logs.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('logged_on');
        $this->deleteJson(route('app.portal.workout-logs.destroy', $id))->assertNotFound();
        $this->travelBack();
        $this->assertDatabaseCount('member_workout_logs', 1);
    }

    public function test_timed_sets_require_duration_and_can_be_removed_today(): void
    {
        $this->actingAs($this->memberUserA);
        $plan = GeneralWorkoutLibrary::plans($this->tenantA->id, $this->memberA->id)->firstWhere('goal', 'general_fitness');
        $exercise = $plan->exercises->firstWhere('tracking_type', 'time');
        $payload = ['plan_id' => $plan->id, 'exercise_id' => $exercise->id, 'set_number' => 1,
            'logged_on' => now('Asia/Kolkata')->toDateString(), 'reps' => 10];

        $this->postJson(route('app.portal.workout-logs.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('duration_seconds');
        $this->postJson(route('app.portal.workout-logs.store'), array_replace($payload, ['duration_seconds' => 30, 'set_number' => 30]))
            ->assertUnprocessable()->assertJsonValidationErrors('set_number');
        $this->postJson(route('app.portal.workout-logs.store'), array_replace($payload, ['duration_seconds' => 30, 'weight_kg' => -1]))
            ->assertUnprocessable()->assertJsonValidationErrors('weight_kg');
        $this->assertDatabaseCount('member_workout_logs', 0);
        $id = $this->postJson(route('app.portal.workout-logs.store'), array_replace($payload, ['duration_seconds' => 30]))
            ->assertOk()->assertJsonPath('log.duration_seconds', 30)->assertJsonPath('log.reps', null)->json('log.id');
        $this->deleteJson(route('app.portal.workout-logs.destroy', $id))
            ->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseCount('member_workout_logs', 0);
    }

    public function test_workout_logging_rejects_private_other_member_and_tenant_plans(): void
    {
        $this->actingAs($this->memberUserA);
        $plan = WorkoutPlan::create(['tenant_id' => $this->tenantA->id, 'member_id' => $this->memberA->id,
            'title' => 'My plan', 'goal' => 'muscle_gain', 'is_template' => false]);
        $exercise = $plan->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);
        $other = WorkoutPlan::create(['tenant_id' => $this->tenantA->id, 'title' => 'Private plan', 'goal' => 'muscle_gain', 'is_template' => false]);
        $otherExercise = $other->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);
        $otherTenant = Tenant::create(['name' => 'Another gym', 'slug' => 'another-gym', 'status' => 'ACTIVE']);
        $foreign = WorkoutPlan::withoutGlobalScopes()->create(['tenant_id' => $otherTenant->id, 'title' => 'Foreign plan', 'goal' => 'muscle_gain', 'is_template' => true]);
        $foreignExercise = $foreign->exercises()->create(['day' => 'monday', 'exercise_name' => 'Leg Press', 'sets' => 3, 'reps' => '12']);
        $payload = ['plan_id' => $plan->id, 'exercise_id' => $exercise->id, 'set_number' => 1,
            'logged_on' => now('Asia/Kolkata')->toDateString(), 'reps' => 10];

        $this->postJson(route('app.portal.workout-logs.store'), array_replace($payload, ['exercise_id' => $otherExercise->id]))->assertNotFound();
        $this->postJson(route('app.portal.workout-logs.store'), array_replace($payload, ['plan_id' => $other->id, 'exercise_id' => $otherExercise->id]))->assertNotFound();
        $this->postJson(route('app.portal.workout-logs.store'), array_replace($payload, ['plan_id' => $foreign->id, 'exercise_id' => $foreignExercise->id]))->assertNotFound();
        $this->assertDatabaseCount('member_workout_logs', 0);
        $this->postJson(route('app.portal.workout-logs.store'), $payload)->assertOk();
        $this->assertDatabaseCount('member_workout_logs', 1);
    }

    public function test_only_active_linked_members_can_access_workout_logs(): void
    {
        $this->getJson(route('app.portal.workout-logs.index'))->assertUnauthorized();
        $this->actingAs($this->ownerA)->getJson(route('app.portal.workout-logs.index'))->assertForbidden();
        $this->actingAs($this->memberUserA);
        $this->memberA->update(['status' => 'EXPIRED']);
        $this->getJson(route('app.portal.workout-logs.index'))->assertForbidden();
        $this->assertDatabaseCount('member_workout_logs', 0);
    }

    public function test_workout_history_and_removal_are_scoped_to_the_authenticated_member(): void
    {
        $other = Member::create(['tenant_id' => $this->tenantA->id, 'branch_id' => $this->branchA->id,
            'member_code' => 'OTHER', 'first_name' => 'Other', 'last_name' => 'Member',
            'phone' => '9876500002', 'join_date' => today(), 'status' => 'ACTIVE']);
        $date = now('Asia/Kolkata')->toDateString();
        $row = ['tenant_id' => $this->tenantA->id, 'member_id' => $other->id,
            'plan_id' => -103, 'exercise_id' => -103000, 'plan_title' => 'Private history',
            'exercise_name' => 'Bench Press', 'training_day' => 'monday', 'logged_on' => $date,
            'set_number' => 1, 'tracking_type' => 'reps', 'reps' => 10, 'created_at' => now(), 'updated_at' => now()];
        $id = \Illuminate\Support\Facades\DB::table('member_workout_logs')->insertGetId($row);

        $this->actingAs($this->memberUserA);
        $this->getJson(route('app.portal.workout-logs.index'))->assertOk()->assertJsonCount(0, 'logs');
        $this->getJson(route('app.portal.workout-logs.index', ['mode' => 'history']))->assertOk()->assertJsonCount(0, 'logs');
        $this->deleteJson(route('app.portal.workout-logs.destroy', $id))->assertNotFound();
        $this->assertDatabaseHas('member_workout_logs', ['id' => $id, 'member_id' => $other->id]);
    }
}
