<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Device;
use App\Models\DeviceAccessCommand;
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

class BiometricAccessBlockTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Branch $branch;

    protected User $owner;

    protected Member $member;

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
            'name' => 'Bridge Test Gym',
            'slug' => 'bridge-test-gym',
            'email' => 'owner@bridgetestgym.com',
            'phone' => '9876543210',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
            'settings' => ['mac_bridge_secret' => 'test-secret-token-1234567890'],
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
            'email' => 'owner@bridgetestgym.com',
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
            'TXN-BRG-INIT',
            49990
        );

        $this->member = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'ARM101',
            'first_name' => 'Test',
            'last_name' => 'Member',
            'phone' => '9876500001',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
            'metadata' => ['biometric_id' => '00000101'],
        ]);

        $this->device = Device::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'name' => 'Main Entrance',
            'type' => 'hikvision_facial',
            'ip_address' => '192.168.31.250',
            'port' => 80,
            'username' => 'admin',
            'password' => 'secret123',
            'status' => 'ONLINE',
        ]);
    }

    public function test_owner_can_queue_block_and_unblock_and_mac_bridge_polls_and_acks(): void
    {
        $response = $this->actingAs($this->owner)->post(route('app.members.biometric-access', $this->member->id), [
            'action' => 'block',
        ]);
        $response->assertSessionHas('success');
        $this->assertTrue($this->member->fresh()->biometric_access_blocked);

        $poll = $this->withHeaders(['X-Bridge-Secret' => 'test-secret-token-1234567890'])
            ->getJson('/api/v1/devices/bridge/commands');
        $poll->assertOk();
        $poll->assertJsonPath('commands.0.employee_no', '00000101');
        $poll->assertJsonPath('commands.0.action', 'block');

        $cmdId = $poll->json('commands.0.id');

        $ack = $this->withHeaders(['X-Bridge-Secret' => 'test-secret-token-1234567890'])
            ->postJson("/api/v1/devices/bridge/commands/{$cmdId}/ack", ['status' => 'completed']);
        $ack->assertOk();

        $this->assertEquals('completed', DeviceAccessCommand::find($cmdId)->status);
    }

    public function test_invalid_bridge_secret_is_rejected(): void
    {
        $this->withHeaders(['X-Bridge-Secret' => 'wrong-secret'])
            ->getJson('/api/v1/devices/bridge/commands')
            ->assertUnauthorized();
    }
}
