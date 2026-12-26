<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MemberPtPackage;
use App\Models\Plan;
use App\Models\PtSession;
use App\Models\Trainer;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class OwnerBulkPtSessionTest extends TestCase
{
    use DatabaseTransactions;

    private function createGymWithPtPackage(): array
    {
        $plan = Plan::where('slug', 'pro')->firstOrFail();
        $suffix = Str::random(8);
        $gym = app(TenantService::class)->registerGym([
            'gym_name' => "Bulk PT Gym {$suffix}",
            'email' => "bulkpt_{$suffix}@example.test",
            'owner_name' => 'Bulk PT Owner',
            'password' => 'password',
        ], $plan);

        app(SubscriptionService::class)->activateSubscription(
            $gym['tenant'],
            $plan,
            'monthly',
            'manual',
            'BULKPT-'.$suffix,
            (float) $plan->price_monthly,
        );
        TenantContext::setTenant($gym['tenant']);
        TenantContext::setBranch($gym['branch']);

        $member = Member::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_code' => 'MEM-'.Str::random(6),
            'first_name' => 'Test',
            'last_name' => 'Client',
            'phone' => '98'.fake()->numerify('########'),
            'join_date' => today()->subMonth(),
            'status' => 'ACTIVE',
        ]);

        $trainer = Trainer::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'first_name' => 'Coach',
            'last_name' => 'One',
            'phone' => '97'.fake()->numerify('########'),
            'status' => 'ACTIVE',
        ]);

        $package = MemberPtPackage::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'package_name' => '12 Sessions PT',
            'total_sessions' => 12,
            'used_sessions' => 1,
            'start_date' => today()->subDays(20),
            'end_date' => today()->addDays(10),
            'price' => 12000,
            'discount' => 0,
            'final_amount' => 12000,
            'paid_amount' => 12000,
            'status' => 'ACTIVE',
        ]);

        PtSession::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'member_pt_package_id' => $package->id,
            'session_date' => today()->subDays(10)->toDateString(),
            'start_time' => '08:00:00',
            'duration_minutes' => 60,
            'status' => 'COMPLETED',
            'focus_area' => 'PT Workout Session',
            'completed_at' => today()->subDays(10)->setTime(9, 0),
        ]);

        return [$gym, $package];
    }

    public function test_gym_owner_can_bulk_log_past_pt_sessions_and_skip_duplicates(): void
    {
        [$gym, $package] = $this->createGymWithPtPackage();
        $existingDate = today()->subDays(10)->toDateString();
        $newDate1 = today()->subDays(7)->toDateString();
        $newDate2 = today()->subDays(4)->toDateString();

        $response = $this->actingAs($gym['user'])
            ->post(route('app.pt-packages.bulk-log-sessions', $package->id), [
                'dates' => [$existingDate, $newDate1, $newDate2],
                'start_time' => '09:30',
                'focus_area' => 'Upper Body',
                'notes' => 'Synced from register',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $package->refresh();
        $this->assertSame(3, (int) $package->used_sessions);
        $this->assertSame('ACTIVE', $package->status);

        $this->assertDatabaseHas('pt_sessions', [
            'member_pt_package_id' => $package->id,
            'session_date' => $newDate1,
            'start_time' => '09:30:00',
            'status' => 'COMPLETED',
            'focus_area' => 'Upper Body',
            'notes' => 'Synced from register',
        ]);
        $this->assertDatabaseHas('pt_sessions', [
            'member_pt_package_id' => $package->id,
            'session_date' => $newDate2,
            'start_time' => '09:30:00',
            'status' => 'COMPLETED',
        ]);
        $this->assertSame(
            1,
            PtSession::where('member_pt_package_id', $package->id)->whereDate('session_date', $existingDate)->count()
        );
    }

    public function test_non_owner_roles_cannot_bulk_log_past_pt_sessions(): void
    {
        [$gym, $package] = $this->createGymWithPtPackage();

        $manager = User::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'name' => 'Manager User',
            'email' => 'manager_'.Str::random(6).'@example.test',
            'password' => bcrypt('password'),
            'role' => 'gym_manager',
            'is_active' => true,
        ]);

        $receptionist = User::create([
            'tenant_id' => $gym['tenant']->id,
            'branch_id' => $gym['branch']->id,
            'name' => 'Reception User',
            'email' => 'reception_'.Str::random(6).'@example.test',
            'password' => bcrypt('password'),
            'role' => 'receptionist',
            'is_active' => true,
        ]);

        foreach ([$manager, $receptionist] as $staff) {
            $response = $this->actingAs($staff)
                ->post(route('app.pt-packages.bulk-log-sessions', $package->id), [
                    'dates' => [today()->subDays(3)->toDateString()],
                ]);

            $response->assertForbidden();
        }

        $package->refresh();
        $this->assertSame(1, (int) $package->used_sessions);
    }
}
