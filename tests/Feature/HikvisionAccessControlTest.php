<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\AppController;
use App\Models\AccessLog;
use App\Models\Attendance;
use App\Models\Device;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Plan;
use App\Services\AccessControl\AccessControlService;
use App\Services\MembershipService;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HikvisionAccessControlTest extends TestCase
{
    use DatabaseTransactions;

    public function test_hikvision_event_grants_access_and_records_attendance(): void
    {
        $plan = Plan::where('slug', 'pro')->first();
        $tenantService = app(TenantService::class);
        $membershipService = app(MembershipService::class);
        $accessControlService = app(AccessControlService::class);
        $rand = Str::random(6);

        $registration = $tenantService->registerGym([
            'gym_name' => "Apex Fitness {$rand}",
            'email' => "apex_{$rand}@gym.com",
            'owner_name' => 'Apex Owner',
            'password' => 'password',
        ], $plan);

        $tenant = $registration['tenant'];
        $branch = $registration['branch'];
        TenantContext::setTenant($tenant);
        TenantContext::setBranch($branch);

        $device = Device::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Front Turnstile',
            'type' => 'hikvision_facial',
            'serial_number' => "HKV-APEX-{$rand}",
            'direction' => 'in',
            'status' => 'ONLINE',
        ]);

        $mPlan = MembershipPlan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Monthly',
            'duration_type' => 'months',
            'duration_value' => 1,
            'price' => 50.00,
        ]);

        $member = Member::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'member_code' => "APEX-{$rand}",
            'first_name' => 'Arnold',
            'last_name' => 'Schwarzenegger',
            'phone' => '99999999',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);

        $membershipService->assignMembership($member, $mPlan);

        // Simulate incoming Hikvision event webhook
        $payload = [
            'member_code' => "APEX-{$rand}",
            'dateTime' => now()->toIso8601String(),
        ];

        $result = $accessControlService->processDeviceEvent($device, $payload);

        $this->assertTrue($result['granted']);

        // Assert Access Log is GRANTED
        $this->assertDatabaseHas('access_logs', [
            'tenant_id' => $tenant->id,
            'member_id' => $member->id,
            'device_id' => $device->id,
            'access_status' => 'GRANTED',
        ]);

        // Assert Attendance was created
        $this->assertDatabaseHas('attendance', [
            'tenant_id' => $tenant->id,
            'member_id' => $member->id,
            'status' => 'PRESENT',
        ]);
    }

    public function test_essl_desktop_middleware_event_grants_access_and_records_attendance(): void
    {
        $plan = Plan::where('slug', 'pro')->first();
        $tenantService = app(TenantService::class);
        $membershipService = app(MembershipService::class);
        $accessControlService = app(AccessControlService::class);
        $rand = Str::random(6);

        $registration = $tenantService->registerGym([
            'gym_name' => "eSSL PowerGym {$rand}",
            'email' => "essl_{$rand}@gym.com",
            'owner_name' => 'eSSL Owner',
            'password' => 'password',
        ], $plan);

        $tenant = $registration['tenant'];
        $branch = $registration['branch'];
        TenantContext::setTenant($tenant);
        TenantContext::setBranch($branch);

        $device = Device::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'eSSL SilkBio Reception',
            'type' => 'essl_desktop',
            'serial_number' => "ESSL-{$rand}",
            'direction' => 'in',
            'status' => 'ONLINE',
        ]);

        $mPlan = MembershipPlan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Gold Annual',
            'duration_type' => 'months',
            'duration_value' => 12,
            'price' => 500.00,
        ]);

        $member = Member::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'member_code' => "ESSL-MEM-{$rand}",
            'first_name' => 'Ronnie',
            'last_name' => 'Coleman',
            'phone' => '88888888',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);

        $membershipService->assignMembership($member, $mPlan);

        // Simulate incoming eSSL desktop middleware punch payload
        $payload = [
            'EnrollNumber' => "ESSL-MEM-{$rand}",
            'PunchTime' => now()->format('Y-m-d H:i:s'),
            'DeviceId' => "ESSL-{$rand}",
        ];

        $result = $accessControlService->processDeviceEvent($device, $payload);

        $this->assertTrue($result['granted']);
        $this->assertEquals('Ronnie Coleman', $result['member']);

        // Assert Access Log is GRANTED
        $this->assertDatabaseHas('access_logs', [
            'tenant_id' => $tenant->id,
            'member_id' => $member->id,
            'device_id' => $device->id,
            'access_status' => 'GRANTED',
        ]);

        // Assert Attendance was created
        $this->assertDatabaseHas('attendance', [
            'tenant_id' => $tenant->id,
            'member_id' => $member->id,
            'status' => 'PRESENT',
        ]);
    }

    public function test_device_crud_in_settings(): void
    {
        $plan = Plan::where('slug', 'pro')->first();
        $tenantService = app(TenantService::class);
        $rand = Str::random(6);

        $registration = $tenantService->registerGym([
            'gym_name' => "Device Settings Gym {$rand}",
            'email' => "devset_{$rand}@gym.com",
            'owner_name' => 'Settings Owner',
            'password' => 'password',
        ], $plan);

        $tenant = $registration['tenant'];
        $user = $registration['owner'];
        $branch = $registration['branch'];

        $subscriptionService = app(SubscriptionService::class);
        $subscriptionService->activateSubscription($tenant, $plan, 'monthly', 'manual', 'TXN_DEV_TEST', 1000.0);
        $tenant->refresh();
        $user->unsetRelation('tenant');
        $user->refresh();
        TenantContext::setTenant($tenant);
        TenantContext::setBranch($branch);

        $this->actingAs($user);

        // 1. Verify Controller settings method returns view with devices
        $view = app(AppController::class)->settings(request());
        $this->assertEquals('app.settings.index', $view->name());
        $this->assertArrayHasKey('devices', $view->getData());

        // 2. Create device
        $device = Device::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Front Desk eSSL K90',
            'model' => 'eSSL K90',
            'type' => 'essl_desktop',
            'direction' => 'both',
            'ip_address' => '192.168.1.150',
            'port' => 4370,
            'serial_number' => "K90-{$rand}",
            'status' => 'ONLINE',
        ]);

        $this->assertDatabaseHas('devices', [
            'tenant_id' => $tenant->id,
            'name' => 'Front Desk eSSL K90',
            'type' => 'essl_desktop',
            'serial_number' => "K90-{$rand}",
        ]);

        // 3. Ping test device
        $testResponse = $this->post(route('app.devices.test', $device->id));
        $testResponse->assertRedirect(route('app.settings.index', ['tab' => 'devices']));

        // 4. Delete device
        $deleteResponse = $this->delete(route('app.devices.delete', $device->id));
        $deleteResponse->assertRedirect(route('app.settings.index', ['tab' => 'devices']));
        $this->assertDatabaseMissing('devices', [
            'id' => $device->id,
        ]);
    }

    public function test_hikvision_acs_event_sync_pulls_matched_and_unmapped_scans_with_dedup_and_mapping(): void
    {
        $plan = Plan::where('slug', 'pro')->first();
        $tenantService = app(TenantService::class);
        $membershipService = app(MembershipService::class);
        $subscriptionService = app(SubscriptionService::class);
        $rand = Str::random(6);

        $registration = $tenantService->registerGym([
            'gym_name' => "Armour Sync Test {$rand}",
            'email' => "sync_{$rand}@gym.com",
            'owner_name' => 'Owner',
            'password' => 'password',
        ], $plan);

        $tenant = $registration['tenant'];
        $user = $registration['owner'];
        $branch = $registration['branch'];
        $subscriptionService->activateSubscription($tenant, $plan, 'monthly', 'manual', "TXN_SYNC_{$rand}", 1000.0);
        $user->unsetRelation('tenant');
        $user->refresh();

        TenantContext::setTenant($tenant);
        TenantContext::setBranch($branch);
        $this->actingAs($user);

        $device = Device::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Strength Room',
            'model' => 'DS-K1T343EFWX',
            'type' => 'hikvision_facial',
            'ip_address' => '192.168.31.251',
            'port' => 80,
            'username' => 'admin',
            'password' => 'secret123',
            'direction' => 'in',
            'status' => 'ONLINE',
        ]);

        $mPlan = MembershipPlan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Annual',
            'duration_type' => 'months',
            'duration_value' => 12,
            'price' => 12000.00,
        ]);

        $matchedMember = Member::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'member_code' => "ARM{$rand}",
            'first_name' => 'Meet',
            'last_name' => 'Desai',
            'phone' => '9876543210',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);
        $membershipService->assignMembership($matchedMember, $mPlan);

        $unmappedMember = Member::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'member_code' => "UNMAP{$rand}",
            'first_name' => 'Rohan',
            'last_name' => 'Patel',
            'phone' => '9123456789',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);
        $membershipService->assignMembership($unmappedMember, $mPlan);

        $scan1Time = now()->subHours(2)->format('Y-m-d\TH:i:s+05:30');
        $scan2Time = now()->subHour()->format('Y-m-d\TH:i:s+05:30');
        $doorNoiseTime = now()->subMinutes(30)->format('Y-m-d\TH:i:s+05:30');

        Http::fake([
            'http://192.168.31.251:80/ISAPI/AccessControl/AcsEvent*' => Http::response([
                'AcsEvent' => [
                    'searchID' => '1',
                    'responseStatusStrg' => 'OK',
                    'numOfMatches' => 3,
                    'InfoList' => [
                        [
                            'major' => 5,
                            'minor' => 75,
                            'serialNo' => 9001,
                            'time' => $scan1Time,
                            'employeeNoString' => "ARM{$rand}",
                            'name' => 'Meet Desai',
                            'currentVerifyMode' => 'face',
                        ],
                        [
                            'major' => 5,
                            'minor' => 38,
                            'serialNo' => 9002,
                            'time' => $scan2Time,
                            'employeeNoString' => '402',
                            'name' => 'Rohan Patel',
                            'currentVerifyMode' => 'fp',
                        ],
                        [
                            'major' => 5,
                            'minor' => 21,
                            'serialNo' => 9003,
                            'time' => $doorNoiseTime,
                        ],
                    ],
                ],
            ], 200),
        ]);

        // 1. Trigger UI sync route
        $syncResponse = $this->post(route('app.devices.sync', $device->id), ['days' => 1]);
        $syncResponse->assertRedirect(route('app.settings.index', ['tab' => 'devices']));
        $syncResponse->assertSessionHas('success');

        $this->assertDatabaseHas('access_logs', [
            'tenant_id' => $tenant->id,
            'device_id' => $device->id,
            'member_id' => $matchedMember->id,
            'access_status' => 'GRANTED',
        ]);

        $this->assertDatabaseHas('attendance', [
            'tenant_id' => $tenant->id,
            'member_id' => $matchedMember->id,
            'device_id' => $device->id,
            'method' => 'facial',
            'status' => 'PRESENT',
        ]);

        // Unmapped scan is logged with machine details and NOT skipped
        $unmappedLog = AccessLog::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('device_id', $device->id)
            ->whereNull('member_id')
            ->first();

        $this->assertNotNull($unmappedLog);
        $this->assertSame('DENIED_UNRECOGNIZED', $unmappedLog->access_status);
        $this->assertSame('Rohan Patel', $unmappedLog->metadata['machine_user_name']);
        $this->assertSame('402', $unmappedLog->metadata['machine_employee_no']);
        $this->assertSame('Fingerprint', $unmappedLog->metadata['verify_mode']);

        // Door unlocked status noise (serialNo 9003 without credentials) is NOT logged
        $this->assertSame(
            2,
            AccessLog::withoutGlobalScopes()->where('device_id', $device->id)->count()
        );

        // 2. Second sync deduplicates existing serial numbers cleanly
        $this->post(route('app.devices.sync', $device->id), ['days' => 1])
            ->assertSessionHas('success');
        $this->assertSame(
            2,
            AccessLog::withoutGlobalScopes()->where('device_id', $device->id)->count()
        );

        // 3. Map the unmapped machine user onto CRM member -> retroactively grants log & marks attendance
        $mapResponse = $this->post(route('app.devices.logs.link', $unmappedLog->id), [
            'member_id' => $unmappedMember->id,
        ]);
        $mapResponse->assertRedirect(route('app.settings.index', ['tab' => 'devices']));
        $mapResponse->assertSessionHas('success');

        $unmappedLog->refresh();
        $unmappedMember->refresh();
        $this->assertSame($unmappedMember->id, $unmappedLog->member_id);
        $this->assertSame('GRANTED', $unmappedLog->access_status);
        $this->assertSame('402', $unmappedMember->metadata['biometric_id']);

        $this->assertDatabaseHas('attendance', [
            'tenant_id' => $tenant->id,
            'member_id' => $unmappedMember->id,
            'device_id' => $device->id,
            'status' => 'PRESENT',
        ]);
    }

    public function test_multiple_biometric_scans_across_doors_create_single_daily_attendance(): void
    {
        $plan = Plan::where('slug', 'pro')->first();
        $tenantService = app(TenantService::class);
        $membershipService = app(MembershipService::class);
        $accessControlService = app(AccessControlService::class);
        $rand = Str::random(6);

        $registration = $tenantService->registerGym([
            'gym_name' => "Single Att Gym {$rand}",
            'email' => "single_{$rand}@gym.com",
            'owner_name' => 'Owner',
            'password' => 'password',
        ], $plan);

        $tenant = $registration['tenant'];
        $branch = $registration['branch'];
        TenantContext::setTenant($tenant);
        TenantContext::setBranch($branch);

        $mainDoor = Device::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Main Entrance',
            'type' => 'hikvision_facial',
            'ip_address' => '192.168.31.250',
            'direction' => 'in',
            'status' => 'ONLINE',
        ]);

        $strengthDoor = Device::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Strength Room',
            'type' => 'hikvision_facial',
            'ip_address' => '192.168.31.251',
            'direction' => 'in',
            'status' => 'ONLINE',
        ]);

        $mPlan = MembershipPlan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Annual',
            'duration_type' => 'months',
            'duration_value' => 12,
            'price' => 12000.00,
        ]);

        $member = Member::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'member_code' => "SING{$rand}",
            'first_name' => 'Kaushal',
            'last_name' => 'Dave',
            'phone' => '9998887776',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);
        $membershipService->assignMembership($member, $mPlan);

        $today = now()->toDateString();

        // 1. Scan at Strength Room at 13:14, then simulate auto-checkout
        $accessControlService->processDeviceEvent($strengthDoor, [
            'member_code' => "SING{$rand}",
            'serialNo' => 7001,
            'dateTime' => "{$today} 13:14:24",
        ], unlockDoor: false);

        Attendance::where('member_id', $member->id)->update([
            'check_out' => "{$today} 14:14:24",
            'status' => 'AUTO_CHECKOUT',
        ]);

        // 2. Main Entrance backlog arrives out-of-order: 13:13:43 and 14:16:27
        $accessControlService->processDeviceEvent($mainDoor, [
            'member_code' => "SING{$rand}",
            'serialNo' => 7002,
            'dateTime' => "{$today} 13:13:43",
        ], unlockDoor: false);

        $accessControlService->processDeviceEvent($mainDoor, [
            'member_code' => "SING{$rand}",
            'serialNo' => 7003,
            'dateTime' => "{$today} 14:16:27",
        ], unlockDoor: false);

        $rows = Attendance::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->where('date', $today)
            ->get();

        $this->assertCount(1, $rows);
        $this->assertSame('13:13:43', $rows->first()->check_in->format('H:i:s'));

        $this->assertNull($rows->first()->check_out);
        $this->assertSame('14:16:27', $rows->first()->last_seen_at->format('H:i:s'));

        // Four hours since the last scan is still the same visit, across devices.
        $accessControlService->processDeviceEvent($strengthDoor, [
            'member_code' => "SING{$rand}",
            'serialNo' => 7005,
            'dateTime' => "{$today} 18:16:27",
        ], unlockDoor: false);
        $this->assertSame(1, Attendance::where('member_id', $member->id)->count());

        // Exactly five hours since the latest scan begins a second visit.
        $accessControlService->processDeviceEvent($mainDoor, [
            'member_code' => "SING{$rand}",
            'serialNo' => 7006,
            'dateTime' => "{$today} 23:16:27",
        ], unlockDoor: false);

        // A delayed scan cannot create a third visit or rewind the latest visit.
        $accessControlService->processDeviceEvent($strengthDoor, [
            'member_code' => "SING{$rand}",
            'serialNo' => 7007,
            'dateTime' => "{$today} 18:15:00",
        ], unlockDoor: false);

        $visits = Attendance::where('member_id', $member->id)->orderBy('check_in')->get();
        $this->assertCount(2, $visits);
        $this->assertSame('13:13:43', $visits->first()->check_in->format('H:i:s'));
        $this->assertSame('18:16:27', $visits->first()->last_seen_at->format('H:i:s'));
        $this->assertSame('23:16:27', $visits->last()->check_in->format('H:i:s'));
        $this->assertSame('23:16:27', $visits->last()->last_seen_at->format('H:i:s'));
        $summary = app(\App\Services\AttendanceService::class)->getTodaySummary($branch->id, $tenant->id);
        $this->assertSame(1, $summary['total_present']);
        $this->assertSame(2, $summary['total_visits']);

        // Old historical backlog event prior to cutoff must be skipped without DB bloat
        $mainDoor->update(['configuration' => ['ignore_before' => "{$today} 00:00:00"]]);
        $oldResult = $accessControlService->processDeviceEvent($mainDoor->fresh(), [
            'member_code' => "SING{$rand}",
            'serialNo' => 7004,
            'dateTime' => now()->subDays(10)->toDateTimeString(),
        ], unlockDoor: false);

        $this->assertFalse($oldResult['granted']);
        $this->assertTrue($oldResult['skipped']);
    }
}
