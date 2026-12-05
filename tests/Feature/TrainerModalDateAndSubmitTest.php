<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use App\Models\MemberPayment;
use App\Models\MemberPtPackage;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Plan;
use App\Models\PtSession;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrainerModalDateAndSubmitTest extends TestCase
{
    use DatabaseTransactions;

    protected Tenant $tenant;

    protected Branch $branch;

    protected User $owner;

    protected string $originalPhpTimezone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalPhpTimezone = date_default_timezone_get();

        (new PermissionSeeder)->run();
        $proPlan = Plan::where('slug', 'pro')->first();

        $tenantService = app(TenantService::class);
        $subService = app(SubscriptionService::class);

        $rand = Str::random(5);
        $reg = $tenantService->registerGym([
            'gym_name' => "Trainers Test Gym {$rand}",
            'email' => "owner_trainer_{$rand}@gym.com",
            'owner_name' => 'Trainers Test Owner',
            'password' => 'password123',
        ], $proPlan);

        $this->tenant = $reg['tenant'];
        $this->owner = $reg['owner'];
        $this->branch = $reg['branch'];

        $subService->activateSubscription(
            $this->tenant,
            $proPlan,
            'yearly',
            'stripe',
            'ch_'.Str::random(10),
            499.00
        );
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalPhpTimezone);

        parent::tearDown();
    }

    public function test_trainer_joining_date_serializes_without_timezone_shift_on_trainers_and_pt_pages(): void
    {
        config(['app.timezone' => 'Asia/Kolkata']);
        date_default_timezone_set('Asia/Kolkata');

        $trainer = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Chauhan',
            'last_name' => 'Nirbhay',
            'phone' => '9558202356',
            'joining_date' => '2026-10-31',
            'status' => 'ACTIVE',
        ]);

        $this->assertSame('2026-10-31', $trainer->toArray()['joining_date']);
        $this->assertSame('2026-10-31', $trainer->joining_date->toDateString());

        $trainersResponse = $this->actingAs($this->owner)->get(route('app.trainers.index'));
        $trainersResponse->assertOk();
        $trainersResponse->assertSee('2026-10-31', false);
        $trainersResponse->assertDontSee('2026-10-30T18:30:00', false);

        $ptResponse = $this->actingAs($this->owner)->get(route('app.pt.index'));
        $ptResponse->assertOk();
        $ptResponse->assertSee('2026-10-31', false);
        $ptResponse->assertDontSee('2026-10-30T18:30:00', false);
    }

    public function test_trainers_page_renders_processing_span_reset_script_and_validation_errors(): void
    {
        $pageResponse = $this->actingAs($this->owner)->get(route('app.trainers.index'));
        $pageResponse->assertOk();
        $pageResponse->assertSee('<span>Save Trainer</span>', false);
        $pageResponse->assertSee('resetSubmittingFormState', false);
        $pageResponse->assertSee('global-image-cropper-overlay', false);
        $pageResponse->assertSee('data-crop="true"', false);

        $errorResponse = $this->actingAs($this->owner)
            ->from(route('app.trainers.index'))
            ->followingRedirects()
            ->post(route('app.trainers.store'), [
                'full_name' => '',
                'phone' => '',
            ]);

        $errorResponse->assertOk();
        $errorResponse->assertSee('The first name field is required.');
        $errorResponse->assertSee('The phone field is required.');
    }

    public function test_assign_pt_package_syncs_unassigned_member_trainer_id(): void
    {
        $trainer = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Mukesh',
            'last_name' => 'Modi',
            'phone' => '7283931079',
            'status' => 'ACTIVE',
        ]);

        $otherTrainer = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Other',
            'last_name' => 'Coach',
            'phone' => '7283931080',
            'status' => 'ACTIVE',
        ]);

        $unassignedMember = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'PTUN'.Str::upper(Str::random(4)),
            'first_name' => 'Nirmal',
            'last_name' => 'Patel',
            'phone' => '8866059206',
            'status' => 'ACTIVE',
        ]);

        $alreadyAssignedMember = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'trainer_id' => $otherTrainer->id,
            'member_code' => 'PTAS'.Str::upper(Str::random(4)),
            'first_name' => 'Payal',
            'last_name' => 'Bhavsar',
            'phone' => '9998808892',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($this->owner)->post(route('app.pt-packages.store'), [
            'member_id' => $unassignedMember->id,
            'trainer_id' => $trainer->id,
            'package_name' => '1 Month Package',
            'total_sessions' => 12,
            'validity_days' => 30,
            'start_date' => now()->toDateString(),
            'price' => 11000,
        ])->assertRedirect();

        $this->assertSame($trainer->id, $unassignedMember->fresh()->trainer_id);

        $this->actingAs($this->owner)->post(route('app.pt-packages.store'), [
            'member_id' => $alreadyAssignedMember->id,
            'trainer_id' => $trainer->id,
            'package_name' => '1 Month Package',
            'total_sessions' => 12,
            'validity_days' => 30,
            'start_date' => now()->toDateString(),
            'price' => 11000,
        ])->assertRedirect();

        $this->assertSame($otherTrainer->id, $alreadyAssignedMember->fresh()->trainer_id);
    }

    public function test_trainer_photo_syncs_to_staff_user_avatar_and_renders_in_staff_roster(): void
    {
        $staffUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Bagal Aryan',
            'phone' => '9510348735',
            'role' => 'trainer',
            'status' => 'ACTIVE',
            'password' => bcrypt('password123'),
        ]);

        Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'user_id' => $staffUser->id,
            'first_name' => 'Bagal',
            'last_name' => 'Aryan',
            'phone' => '9510348735',
            'photo_path' => 'trainers/sample-trainer.webp',
            'status' => 'ACTIVE',
        ]);

        $response = $this->actingAs($this->owner)->get(route('app.staff.index'));
        $response->assertOk();
        $response->assertSee('/storage/trainers/sample-trainer.webp', false);
    }

    public function test_personal_training_page_renders_member_and_trainer_photos(): void
    {
        $trainer = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Mukesh',
            'last_name' => 'Modi',
            'phone' => '7283931079',
            'photo_path' => 'trainers/mukesh-modi.webp',
            'status' => 'ACTIVE',
        ]);

        $member = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'PTIMG'.Str::upper(Str::random(4)),
            'first_name' => 'Nirmal',
            'last_name' => 'Patel',
            'phone' => '8866059206',
            'photo_path' => 'members/photos/nirmal-patel.webp',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($this->owner)->post(route('app.pt-packages.store'), [
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'package_name' => '36 sessions PT',
            'total_sessions' => 36,
            'validity_days' => 90,
            'start_date' => now()->toDateString(),
            'price' => 40000,
        ])->assertRedirect();

        $ptResponse = $this->actingAs($this->owner)->get(route('app.pt.index'));
        $ptResponse->assertOk();
        $ptResponse->assertSee('/storage/members/photos/nirmal-patel.webp', false);
        $ptResponse->assertSee('/storage/trainers/mukesh-modi.webp', false);
    }

    public function test_pt_session_log_filters_by_trainer_and_syncs_with_member_profile(): void
    {
        $trainerA = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Mukesh',
            'last_name' => 'Modi',
            'phone' => '7283931079',
            'status' => 'ACTIVE',
        ]);

        $trainerB = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Chauhan',
            'last_name' => 'Nirbhay',
            'phone' => '9558202356',
            'status' => 'ACTIVE',
        ]);

        $memberA = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'trainer_id' => $trainerA->id,
            'member_code' => 'PTSYNC1',
            'first_name' => 'Nirmal',
            'last_name' => 'Patel',
            'phone' => '8866059206',
            'status' => 'ACTIVE',
        ]);

        $memberB = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'trainer_id' => $trainerB->id,
            'member_code' => 'PTSYNC2',
            'first_name' => 'Test',
            'last_name' => 'OtherMember',
            'phone' => '8866059299',
            'status' => 'ACTIVE',
        ]);

        $pkgA = MemberPtPackage::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $memberA->id,
            'trainer_id' => $trainerA->id,
            'package_name' => '36 sessions PT',
            'total_sessions' => 36,
            'used_sessions' => 2,
            'start_date' => '2026-11-22',
            'end_date' => '2027-02-20',
            'price' => 40000,
            'final_amount' => 40000,
            'paid_amount' => 25000,
            'status' => 'ACTIVE',
        ]);

        PtSession::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $memberA->id,
            'trainer_id' => $trainerA->id,
            'member_pt_package_id' => $pkgA->id,
            'session_date' => '2026-11-24',
            'start_time' => '21:24:08',
            'duration_minutes' => 60,
            'status' => 'COMPLETED',
        ]);

        PtSession::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $memberA->id,
            'trainer_id' => $trainerA->id,
            'member_pt_package_id' => $pkgA->id,
            'session_date' => '2026-11-26',
            'start_time' => '21:24:13',
            'duration_minutes' => 60,
            'status' => 'COMPLETED',
        ]);

        PtSession::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $memberB->id,
            'trainer_id' => $trainerB->id,
            'session_date' => '2026-11-25',
            'start_time' => '10:00:00',
            'duration_minutes' => 60,
            'status' => 'COMPLETED',
        ]);

        $filteredResponse = $this->actingAs($this->owner)->get(route('app.pt.index', [
            'tab' => 'sessions',
            'subtab' => 'logs',
            'trainer_id' => $trainerA->id,
        ]));
        $filteredResponse->assertOk();
        $filteredResponse->assertSee('Nirmal Patel');
        $filteredResponse->assertDontSee('OtherMember');
        $filteredResponse->assertSee('Session #1 &bull; 35 left / 36', false);
        $filteredResponse->assertSee('Session #2 &bull; 34 left / 36', false);

        $memberResponse = $this->actingAs($this->owner)->get(route('app.members.show', $memberA->id));
        $memberResponse->assertOk();
        $memberResponse->assertSee('36 sessions PT');
        $memberResponse->assertSee('2 / 36 Sessions Used');
        $memberResponse->assertSee('24 Nov 2026');
    }

    public function test_member_registration_edit_and_payments_sync_across_profile_and_user(): void
    {
        $trainer = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Coach',
            'last_name' => 'Sync',
            'phone' => '9111222333',
            'status' => 'ACTIVE',
        ]);

        $plan = MembershipPlan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Annual Plan',
            'price' => 12000,
            'duration_type' => 'months',
            'duration_value' => 12,
            'tax_rate' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner)->post(route('app.members.store'), [
            'mode' => 'new',
            'first_name' => 'Aarav',
            'last_name' => 'Mehta',
            'phone' => '9898981234',
            'email' => 'aarav@example.com',
            'branch_id' => $this->branch->id,
            'trainer_id' => $trainer->id,
            'membership_plan_id' => $plan->id,
            'discount' => 500,
            'paid_now_amount' => 11500,
            'payment_method' => 'cash',
            'city' => 'Ahmedabad',
        ])->assertRedirect();

        $member = Member::where('tenant_id', $this->tenant->id)->where('phone', '9898981234')->firstOrFail();
        $this->assertSame($trainer->id, $member->trainer_id);

        $portalUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => $member->full_name,
            'email' => $member->email,
            'phone' => $member->phone,
            'role' => 'member',
            'status' => 'ACTIVE',
            'password' => bcrypt('secret123'),
        ]);
        $member->update(['user_id' => $portalUser->id]);

        $this->actingAs($this->owner)->post(route('app.members.update', $member->id), [
            'first_name' => 'Aarav',
            'last_name' => 'Patel',
            'phone' => '9898989999',
            'email' => 'aarav.patel@example.com',
            'city' => '',
            'branch_id' => $this->branch->id,
            'status' => 'ACTIVE',
        ])->assertRedirect();

        $portalUser->refresh();
        $member->refresh();
        $this->assertSame('Aarav Patel', $portalUser->name);
        $this->assertSame('9898989999', $portalUser->phone);
        $this->assertSame('aarav.patel@example.com', $portalUser->email);
        $this->assertNull($member->metadata['city']);

        $this->actingAs($this->owner)->post(route('app.members.toggle-freeze', $member->id))->assertRedirect();
        $this->assertSame('SUSPENDED', $portalUser->fresh()->status);

        MemberPayment::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $member->id,
            'membership_id' => null,
            'invoice_number' => 'PT-SYNC-1001',
            'amount' => 5000,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'upi',
            'notes' => 'PT Package Standalone Receipt',
        ]);

        $profileResponse = $this->actingAs($this->owner)->get(route('app.members.show', $member->id));
        $profileResponse->assertOk();
        $profileResponse->assertSee('500.00');
        $profileResponse->assertSee('PT-SYNC-1001');
    }

    public function test_member_measurements_support_two_section_body_and_bca_metrics_with_date_sorting_and_tab_badge_contrast(): void
    {
        $member = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'ARM-MEAS-01',
            'first_name' => 'Payal',
            'last_name' => 'Bhavsar',
            'phone' => '9998808892',
            'status' => 'ACTIVE',
            'join_date' => now()->toDateString(),
        ]);

        // Log newer entry first with explicit BCA values
        $this->actingAs($this->owner)->post(route('app.members.store-measurement', $member->id), [
            'date' => '2026-11-23',
            'weight' => 73.3,
            'height' => 155.5,
            'neck' => 13.5,
            'shoulders' => 41,
            'chest' => 38,
            'bicep_left' => 12.5,
            'bicep_right' => 12.6,
            'forearm' => 9.8,
            'wrist' => 6.2,
            'upper_abdomen' => 32,
            'waist' => 34,
            'lower_abdomen' => 36,
            'hips' => 40,
            'thigh_left' => 23,
            'thigh_right' => 23,
            'calves' => 14.5,
            'ankle' => 8.5,
            'body_fat' => 38.6,
            'visceral_fat' => 12.5,
            'resting_metabolism' => 1454,
            'bmi' => 30.3,
            'body_age' => 61,
        ])->assertRedirect();

        // Log older backdated entry omitting BMI (should auto-compute and sort behind newer date)
        $this->actingAs($this->owner)->post(route('app.members.store-measurement', $member->id), [
            'date' => '2026-11-01',
            'weight' => 75.0,
            'height' => 160.0,
            'body_fat' => 39.2,
        ])->assertRedirect();

        $member->refresh();
        $measurements = $member->metadata['measurements'] ?? [];

        $this->assertCount(2, $measurements);
        $this->assertSame('2026-11-23', $measurements[0]['date']);
        $this->assertSame(73.3, (float) $member->metadata['weight']);
        $this->assertSame(12.5, (float) $measurements[0]['visceral_fat']);
        $this->assertSame(1454, (int) $measurements[0]['resting_metabolism']);
        $this->assertSame(30.3, (float) $measurements[0]['bmi']);
        $this->assertSame(61, (int) $measurements[0]['body_age']);

        // Backdated entry auto-calculates BMI: 75 / (1.6^2) = 29.3
        $this->assertSame('2026-11-01', $measurements[1]['date']);
        $this->assertSame(29.3, (float) $measurements[1]['bmi']);

        $showResponse = $this->actingAs($this->owner)->get(route('app.members.show', $member->id));
        $showResponse->assertOk();
        $showResponse->assertSee('bg-[#16130B]/15 text-[#16130B]', false);
        $showResponse->assertSee('BCA &amp; BMI Report', false);
        $showResponse->assertSee('Body Measurements', false);
        $showResponse->assertSee('1454');
        $showResponse->assertSee('30.3');

        // Verify Member Portal + REST API MemberResource also sync the two-section Body & BCA data
        $portalUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => $member->full_name,
            'email' => 'payal.sync@example.com',
            'phone' => $member->phone,
            'role' => 'member',
            'status' => 'ACTIVE',
            'password' => bcrypt('secret123'),
        ]);
        $member->update(['user_id' => $portalUser->id]);

        $portalResponse = $this->actingAs($portalUser)->get(route('app.portal'));
        $portalResponse->assertOk();
        $portalResponse->assertSee('BCA &amp; BMI Report', false);
        $portalResponse->assertSee('Body Measurements', false);
        $portalResponse->assertSee('1454');
        $portalResponse->assertSee('30.3');

        $apiResponse = $this->actingAs($portalUser)->getJson("/api/v1/members/{$member->id}");
        $apiResponse->assertOk()
            ->assertJsonPath('data.latest_measurement.bmi', 30.3)
            ->assertJsonPath('data.latest_measurement.visceral_fat', 12.5)
            ->assertJsonPath('data.latest_measurement.resting_metabolism', 1454);
    }
}
