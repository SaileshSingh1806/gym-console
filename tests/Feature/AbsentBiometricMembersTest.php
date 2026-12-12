<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Member;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AbsentBiometricMembersTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Branch $branch;

    protected User $owner;

    protected Device $device;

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

        $this->tenant = Tenant::create([
            'name' => 'Absent Filter Gym',
            'slug' => 'absent-filter-gym',
            'email' => 'owner@absentfilter.com',
            'phone' => '9876543210',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
        ]);

        $this->branch = $this->tenant->branches()->create([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_main' => true,
            'is_active' => true,
        ]);

        $this->owner = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Owner',
            'email' => 'owner@absentfilter.com',
            'phone' => '9876543210',
            'password' => Hash::make('Password@123'),
            'role' => 'gym_owner',
            'status' => 'ACTIVE',
        ]);

        TenantContext::setTenant($this->tenant);
        app(SubscriptionService::class)->activateSubscription(
            $this->tenant,
            $proPlan,
            'yearly',
            'manual',
            'TXN-ABS-INIT',
            49990
        );

        $this->device = Device::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'name' => 'Main Entrance',
            'type' => 'hikvision_facial',
            'ip_address' => '192.168.31.250',
            'port' => 80,
            'status' => 'ONLINE',
        ]);
    }

    public function test_absent_7d_filter_returns_only_active_biometric_members_absent_7_plus_days(): void
    {
        $absentBio = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'AB001',
            'first_name' => 'Rahul',
            'last_name' => 'Absent',
            'phone' => '9876500001',
            'join_date' => now()->subMonth()->toDateString(),
            'status' => 'ACTIVE',
        ]);
        Attendance::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $absentBio->id,
            'device_id' => $this->device->id,
            'date' => now()->subDays(10)->toDateString(),
            'check_in' => now()->subDays(10),
        ]);

        $recentBio = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'AB002',
            'first_name' => 'Priya',
            'last_name' => 'Regular',
            'phone' => '9876500002',
            'join_date' => now()->subMonth()->toDateString(),
            'status' => 'ACTIVE',
        ]);
        Attendance::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $recentBio->id,
            'device_id' => $this->device->id,
            'date' => now()->subDays(2)->toDateString(),
            'check_in' => now()->subDays(2),
        ]);

        $neverBio = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'AB003',
            'first_name' => 'NoBio',
            'last_name' => 'Member',
            'phone' => '9876500003',
            'join_date' => now()->subMonth()->toDateString(),
            'status' => 'ACTIVE',
        ]);

        $response = $this->actingAs($this->owner)->get(route('app.members.index', ['filter' => 'absent_7d']));
        $response->assertOk();
        $response->assertSee('Rahul Absent');
        $response->assertDontSee('Priya Regular');
        $response->assertDontSee('NoBio Member');
    }
}
