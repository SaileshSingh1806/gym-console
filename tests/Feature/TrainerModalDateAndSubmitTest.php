<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use App\Models\MemberPtPackage;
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
            'used_sessions' => 1,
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

        $memberResponse = $this->actingAs($this->owner)->get(route('app.members.show', $memberA->id));
        $memberResponse->assertOk();
        $memberResponse->assertSee('36 sessions PT');
        $memberResponse->assertSee('1 / 36 Sessions Used');
        $memberResponse->assertSee('24 Nov 2026');
    }
}
