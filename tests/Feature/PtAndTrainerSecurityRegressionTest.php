<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MemberPtPackage;
use App\Models\Plan;
use App\Models\PtSession;
use App\Models\Trainer;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class PtAndTrainerSecurityRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private function createGym(): array
    {
        $plan = Plan::where('slug', 'pro')->firstOrFail();
        $suffix = Str::random(8);
        $gym = app(TenantService::class)->registerGym([
            'gym_name' => "Integrity Gym {$suffix}",
            'email' => "integrity_{$suffix}@example.test",
            'owner_name' => 'Integrity Owner',
            'password' => 'password',
        ], $plan);

        app(SubscriptionService::class)->activateSubscription(
            $gym['tenant'],
            $plan,
            'monthly',
            'manual',
            'INTEGRITY-'.$suffix,
            (float) $plan->price_monthly,
        );
        TenantContext::setTenant($gym['tenant']);
        TenantContext::setBranch($gym['branch']);

        return $gym;
    }

    private function createMemberAndTrainer(array $gym): array
    {
        $member = Member::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_code' => 'MEM-'.Str::random(6),
            'first_name' => 'Security',
            'last_name' => 'Member',
            'phone' => '98'.fake()->numerify('########'),
            'join_date' => today(),
            'status' => 'ACTIVE',
        ]);
        $trainer = Trainer::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'first_name' => 'Security',
            'last_name' => 'Trainer',
            'phone' => '97'.fake()->numerify('########'),
            'status' => 'ACTIVE',
        ]);

        return [$member, $trainer];
    }

    public function test_completing_a_pt_session_is_idempotent_and_pending_confirmation_cannot_be_bypassed(): void
    {
        $gym = $this->createGym();
        [$member, $trainer] = $this->createMemberAndTrainer($gym);
        $package = MemberPtPackage::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'package_name' => 'Security Package',
            'total_sessions' => 5,
            'used_sessions' => 0,
            'start_date' => today(),
            'end_date' => today()->addMonth(),
            'status' => 'ACTIVE',
        ]);
        $scheduled = PtSession::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'member_pt_package_id' => $package->id,
            'session_date' => today(),
            'status' => 'SCHEDULED',
        ]);

        $this->actingAs($gym['owner'])->post(route('app.pt-sessions.complete', $scheduled))->assertSessionHas('success');
        $this->actingAs($gym['owner'])->post(route('app.pt-sessions.complete', $scheduled))->assertSessionHasErrors('status');

        $this->assertSame(1, $package->fresh()->used_sessions);
        $pending = PtSession::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'member_pt_package_id' => $package->id,
            'session_date' => today(),
            'status' => 'PENDING',
        ]);

        $this->actingAs($gym['owner'])->post(route('app.pt-sessions.complete', $pending))->assertSessionHasErrors('status');
        $this->assertSame('PENDING', $pending->fresh()->status);
        $this->assertSame(1, $package->fresh()->used_sessions);
    }

    public function test_manual_log_closes_the_existing_scheduled_slot_instead_of_creating_a_duplicate(): void
    {
        $gym = $this->createGym();
        [$member, $trainer] = $this->createMemberAndTrainer($gym);
        $package = MemberPtPackage::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'package_name' => 'Scheduled Package',
            'total_sessions' => 5,
            'used_sessions' => 0,
            'start_date' => today(),
            'end_date' => today()->addMonth(),
            'status' => 'ACTIVE',
        ]);
        $scheduled = PtSession::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'member_pt_package_id' => $package->id,
            'session_date' => today(),
            'start_time' => '10:00:00',
            'status' => 'SCHEDULED',
        ]);

        $this->actingAs($gym['owner'])->post(route('app.pt-packages.log-session', $package), [
            'count' => 1,
            'scheduled_session_id' => $scheduled->id,
        ])->assertSessionHas('success');

        $this->assertSame('COMPLETED', $scheduled->fresh()->status);
        $this->assertSame(1, $package->fresh()->used_sessions);
        $this->assertSame(1, PtSession::where('member_pt_package_id', $package->id)->count());
    }

    public function test_trainer_cannot_complete_another_trainers_session(): void
    {
        $gym = $this->createGym();
        [$member, $assignedTrainer] = $this->createMemberAndTrainer($gym);
        $trainerUser = User::factory()->create([
            'tenant_id' => $gym['tenant']->id,
            'role' => 'trainer',
            'status' => 'ACTIVE',
        ]);
        Trainer::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'user_id' => $trainerUser->id,
            'first_name' => 'Other',
            'last_name' => 'Trainer',
            'phone' => '95'.fake()->numerify('########'),
            'status' => 'ACTIVE',
        ]);
        $session = PtSession::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_id' => $member->id,
            'trainer_id' => $assignedTrainer->id,
            'session_date' => today(),
            'status' => 'SCHEDULED',
        ]);

        $this->actingAs($trainerUser)
            ->post(route('app.pt-sessions.complete', $session))
            ->assertForbidden();

        $this->assertSame('SCHEDULED', $session->fresh()->status);
    }

    public function test_member_cannot_open_trainer_workspace_or_create_templates(): void
    {
        $gym = $this->createGym();
        $memberUser = User::factory()->create([
            'tenant_id' => $gym['tenant']->id,
            'role' => 'member',
            'status' => 'ACTIVE',
        ]);
        $template = WorkoutPlan::create([
            'tenant_id' => $gym['tenant']->id,
            'title' => 'Gym Template',
            'goal' => 'general_fitness',
            'level' => 'beginner',
            'is_template' => true,
        ]);

        $this->actingAs($memberUser)->get(route('trainer.workspace'))->assertForbidden();
        $this->actingAs($memberUser)->post(route('trainer.plans.save-template'), [
            'plan_type' => 'workout',
            'source_plan_id' => $template->id,
            'title' => 'Unauthorized Copy',
        ])->assertForbidden();

        $this->assertDatabaseMissing('workout_plans', [
            'tenant_id' => $gym['tenant']->id,
            'title' => 'Unauthorized Copy',
        ]);
    }

    public function test_saving_workout_template_preserves_timed_tracking_and_video(): void
    {
        $gym = $this->createGym();
        $source = WorkoutPlan::create([
            'tenant_id' => $gym['tenant']->id,
            'title' => 'Timed Source',
            'goal' => 'general_fitness',
            'level' => 'beginner',
            'is_template' => true,
        ]);
        $source->exercises()->create([
            'day' => 'monday',
            'exercise_name' => 'Plank',
            'sets' => 3,
            'tracking_type' => 'time',
            'duration_seconds' => 60,
            'video_url' => 'https://example.test/plank.mp4',
            'sort_order' => 1,
        ]);

        $this->actingAs($gym['owner'])->postJson(route('trainer.plans.save-template'), [
            'plan_type' => 'workout',
            'source_plan_id' => $source->id,
            'title' => 'Timed Copy',
        ])->assertOk();

        $copy = WorkoutPlan::where('tenant_id', $gym['tenant']->id)->where('title', 'Timed Copy')->firstOrFail();
        $exercise = $copy->exercises()->firstOrFail();
        $this->assertSame('time', $exercise->tracking_type);
        $this->assertSame(60, $exercise->duration_seconds);
        $this->assertSame('https://example.test/plank.mp4', $exercise->video_url);
    }

    public function test_member_without_active_membership_cannot_reserve_supplement_stock(): void
    {
        $gym = $this->createGym();
        $memberUser = User::factory()->create([
            'tenant_id' => $gym['tenant']->id,
            'role' => 'member',
            'status' => 'ACTIVE',
        ]);
        Member::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'user_id' => $memberUser->id,
            'member_code' => 'MEM-'.Str::random(6),
            'first_name' => 'Expired',
            'last_name' => 'Member',
            'phone' => '96'.fake()->numerify('########'),
            'join_date' => today()->subMonth(),
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($memberUser)->post(route('app.portal.supplements.order'), [
            'inventory_item_id' => 999999,
            'quantity' => 1,
        ])->assertSessionHas('error', 'An active gym membership is required to reserve supplements.');

        $this->assertDatabaseCount('supplement_orders', 0);
    }
}
