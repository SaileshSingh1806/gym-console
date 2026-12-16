<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\StaffAttendanceLog;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use App\Services\StaffAttendanceService;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Branch $branch;

    protected User $owner;

    protected Trainer $trainer;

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
            'name' => 'Z305 Test Gym',
            'slug' => 'z305-test-gym',
            'email' => 'owner@z305test.com',
            'phone' => '9876543210',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'ACTIVE',
            'settings' => ['mac_bridge_secret' => 'z305-bridge-secret-1234567890'],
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
            'email' => 'owner@z305test.com',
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
            'TXN-Z305-INIT',
            49990
        );

        $this->trainer = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Himanshu',
            'last_name' => 'Yadav',
            'phone' => '8849179492',
            'biometric_id' => '00000193', // Hikvision door ID
            'attendance_machine_id' => '5', // Separate Z305 ID
            'status' => 'ACTIVE',
        ]);
    }

    public function test_four_punches_pair_into_two_shifts_and_dedupe_double_tap(): void
    {
        $date = now()->toDateString();

        $res = $this->withHeaders(['X-Bridge-Secret' => 'z305-bridge-secret-1234567890'])
            ->postJson('/api/v1/devices/bridge/staff-punches', [
                'punches' => [
                    ['machine_user_id' => '5', 'punch_time' => "{$date} 06:00:00"],
                    ['machine_user_id' => '5', 'punch_time' => "{$date} 06:01:00"], // duplicate within 2 min
                    ['machine_user_id' => '5', 'punch_time' => "{$date} 10:00:00"],
                    ['machine_user_id' => '5', 'punch_time' => "{$date} 17:00:00"],
                    ['machine_user_id' => '5', 'punch_time' => "{$date} 22:00:00"],
                ],
            ]);

        $res->assertOk();
        $res->assertJsonPath('inserted', 4);
        $res->assertJsonPath('duplicates', 1);

        $logs = StaffAttendanceLog::where('tenant_id', $this->tenant->id)
            ->where('trainer_id', $this->trainer->id)
            ->get();
        $this->assertCount(4, $logs);

        $paired = StaffAttendanceService::pairDailyShifts($logs);
        $this->assertCount(2, $paired['shifts']);
        $this->assertEquals(540, $paired['total_minutes']); // 4h + 5h = 9h
        $this->assertEquals('9h 00m', $paired['formatted_total']);
    }

    public function test_repeated_morning_checkout_extends_first_shift_and_preserves_five_punches(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 23:50:00'));
        try {
            $this->trainer->update(['shift_hours' => 8, 'is_night_shift' => false]);
            foreach (['06:00:00', '10:00:00', '10:30:00', '17:00:00', '21:00:00'] as $time) {
                app(StaffAttendanceService::class)->ingestPunch($this->tenant->id, '5', Carbon::parse('2026-12-16 '.$time));
            }
            $logs = StaffAttendanceLog::where('tenant_id', $this->tenant->id)->where('trainer_id', $this->trainer->id)->get();

            $paired = StaffAttendanceService::pairDailyShifts($logs);
            $overview = app(\App\Services\TrainerAttendanceOverview::class)->build(
                $this->tenant, $this->trainer->fresh(), null, now()->startOfMonth()
            );

            $this->assertCount(5, $logs);
            $this->assertCount(5, $paired['effective_punches']);
            $this->assertSame(5, $paired['punch_count']);
            $this->assertCount(2, $paired['shifts']);
            $this->assertSame('10:30', $paired['shifts'][0]['out']->format('H:i'));
            $this->assertSame('17:00', $paired['shifts'][1]['in']->format('H:i'));
            $this->assertSame(510, $paired['total_minutes']);
            $this->assertSame('Shift completed', $overview['today']['status']);
            $this->assertSame(510, $overview['today']['worked_minutes']);
            $this->assertCount(2, $overview['today']['shifts']);
            $this->assertSame(5, $overview['today']['punch_count']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_two_hour_boundary_starts_a_new_shift_and_keeps_missing_checkout(): void
    {
        $logs = collect(['06:00:00', '10:00:00', '11:59:59', '13:59:59'])
            ->map(fn ($time) => new StaffAttendanceLog(['punch_time' => '2026-12-16 '.$time]));

        $paired = StaffAttendanceService::pairDailyShifts($logs->reverse());

        $this->assertCount(2, $paired['shifts']);
        $this->assertSame('11:59:59', $paired['shifts'][0]['out']->format('H:i:s'));
        $this->assertSame('13:59:59', $paired['shifts'][1]['in']->format('H:i:s'));
        $this->assertNull($paired['shifts'][1]['out']);
        $this->assertSame(359, $paired['total_minutes']);
    }

    public function test_evening_repeat_checkout_does_not_create_a_false_shift_for_night_trainer(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 23:50:00'));
        try {
            $this->trainer->update(['shift_hours' => 5, 'is_night_shift' => true]);
            foreach (['17:25:00', '22:27:00', '22:33:00'] as $time) {
                app(StaffAttendanceService::class)->ingestPunch($this->tenant->id, '5', Carbon::parse('2026-12-16 '.$time));
            }

            $overview = app(\App\Services\TrainerAttendanceOverview::class)->build(
                $this->tenant, $this->trainer->fresh(), null, now()->startOfMonth()
            );

            $this->assertCount(1, $overview['today']['shifts']);
            $this->assertSame('22:33', $overview['today']['last_out']->format('H:i'));
            $this->assertSame(308, $overview['today']['worked_minutes']);
            $this->assertSame('Shift completed', $overview['today']['status']);
            $this->assertSame(3, $overview['today']['punch_count']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_repeated_overnight_out_remains_on_previous_work_date(): void
    {
        $dayOne = collect([new StaffAttendanceLog(['punch_time' => '2026-12-16 22:00:00'])]);
        $dayTwo = collect(['07:00:00', '07:30:00'])
            ->map(fn ($time) => new StaffAttendanceLog(['punch_time' => '2026-12-17 '.$time]));

        $paired = StaffAttendanceService::pairDailyShifts($dayOne, null, $dayTwo, true, '2026-12-16');
        $next = StaffAttendanceService::pairDailyShifts($dayTwo, $dayOne, null, true, '2026-12-17');
        $legacy = StaffAttendanceService::pairDailyShifts($dayOne, null, $dayTwo);
        $legacyNext = StaffAttendanceService::pairDailyShifts($dayTwo, $dayOne);

        $this->assertCount(1, $paired['shifts']);
        $this->assertTrue($paired['shifts'][0]['overnight']);
        $this->assertSame(570, $paired['total_minutes']);
        $this->assertSame(3, $paired['punch_count']);
        $this->assertSame(0, $next['punch_count']);
        $this->assertSame(570, $legacy['total_minutes']);
        $this->assertSame(0, $legacyNext['punch_count']);
    }

    public function test_unmapped_z305_id_can_be_mapped_without_overwriting_hikvision_id(): void
    {
        $date = now()->toDateString();

        $this->withHeaders(['X-Bridge-Secret' => 'z305-bridge-secret-1234567890'])
            ->postJson('/api/v1/devices/bridge/staff-punches', [
                'punches' => [
                    ['machine_user_id' => '12', 'machine_user_name' => 'Reception', 'punch_time' => "{$date} 09:00:00"],
                ],
            ])->assertOk();

        $this->actingAs($this->owner)->post(route('app.staff-attendance.map'), [
            'machine_user_id' => '12',
            'target' => 'trainer:' . $this->trainer->id,
        ])->assertSessionHas('success');

        $this->trainer->refresh();
        $this->assertEquals('12', $this->trainer->attendance_machine_id);
        $this->assertEquals('00000193', $this->trainer->biometric_id); // Hikvision ID untouched
    }

    public function test_overnight_night_shift_pairs_10pm_with_next_morning_7am_only_when_enabled(): void
    {
        $day1 = now()->toDateString();
        $day2 = now()->addDay()->toDateString();

        $this->withHeaders(['X-Bridge-Secret' => 'z305-bridge-secret-1234567890'])
            ->postJson('/api/v1/devices/bridge/staff-punches', [
                'punches' => [
                    ['machine_user_id' => '5', 'punch_time' => "{$day1} 22:00:00"],
                    ['machine_user_id' => '5', 'punch_time' => "{$day2} 07:00:00"],
                ],
            ])->assertOk();

        // By default (is_night_shift = false), same-day pairing does NOT pair overnight.
        $this->assertFalse($this->trainer->fresh()->is_night_shift);
        $d1Logs = StaffAttendanceLog::where('tenant_id', $this->tenant->id)->whereDate('punch_date', $day1)->get();
        $d2Logs = StaffAttendanceLog::where('tenant_id', $this->tenant->id)->whereDate('punch_date', $day2)->get();
        $defaultDay1 = StaffAttendanceService::pairDailyShifts($d1Logs);
        $this->assertNull($defaultDay1['shifts'][0]['out']);

        // Enable Night Shift toggle via endpoint -> overnight pairing kicks in.
        $this->actingAs($this->owner)->post(route('app.staff-attendance.night-shift'), [
            'target' => 'trainer:' . $this->trainer->id,
        ])->assertSessionHas('success');
        $this->assertTrue($this->trainer->fresh()->is_night_shift);

        $pairedDay1 = StaffAttendanceService::pairDailyShifts($d1Logs, collect(), $d2Logs);
        $this->assertCount(1, $pairedDay1['shifts']);
        $this->assertTrue($pairedDay1['shifts'][0]['overnight']);
        $this->assertEquals(540, $pairedDay1['total_minutes']); // 9 hours
        $this->assertEquals('9h 00m', $pairedDay1['formatted_total']);

        // Next day morning 7 AM should be consumed as Day 1's OUT, not a stray IN on Day 2.
        $pairedDay2 = StaffAttendanceService::pairDailyShifts($d2Logs, $d1Logs, collect());
        $this->assertEquals(0, $pairedDay2['punch_count']);
    }
    public function test_attendance_overview_uses_configured_target_and_completed_shifts(): void
    {
        $this->trainer->update(['shift_hours' => 8]);
        $day = now()->startOfMonth()->addDay()->subMonthNoOverflow();
        foreach (['06:00:00', '12:30:00'] as $time) {
            StaffAttendanceLog::create([
                'tenant_id' => $this->tenant->id, 'branch_id' => $this->branch->id,
                'trainer_id' => $this->trainer->id, 'machine_user_id' => '5',
                'punch_time' => $day->toDateString().' '.$time, 'punch_date' => $day->toDateString(),
                'source' => 'test',
            ]);
        }
        $overview = app(\App\Services\TrainerAttendanceOverview::class)->build($this->tenant, $this->trainer->fresh(), null, $day->copy()->startOfMonth());
        $record = $overview['days']->firstWhere('date', $day->toDateString());
        $this->assertSame('Short shift', $record['status']);
        $this->assertSame(390, $record['worked_minutes']);
        $this->assertSame(90, $record['short_minutes']);
        $this->assertSame('1h 30m', $overview['summary']['short_formatted']);
    }

    public function test_current_work_date_is_not_counted_as_missing_before_first_punch(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));
        try {
            $this->trainer->update(['shift_hours' => 8, 'is_night_shift' => false]);
            $overview = app(\App\Services\TrainerAttendanceOverview::class)->build(
                $this->tenant, $this->trainer->fresh(), null, now()->startOfMonth()
            );
            $this->assertSame('No punch recorded', $overview['today']['status']);
            $this->assertSame(0, $overview['summary']['missing_days']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_night_shift_next_work_date_is_upcoming_before_noon(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 08:00:00'));
        try {
            $this->trainer->update(['shift_hours' => 8, 'is_night_shift' => true]);
            foreach (['2026-12-01 22:00:00', '2026-12-02 07:00:00'] as $time) {
                app(StaffAttendanceService::class)->ingestPunch($this->tenant->id, '5', Carbon::parse($time));
            }
            $overview = app(\App\Services\TrainerAttendanceOverview::class)->build(
                $this->tenant, $this->trainer->fresh(), null, now()->startOfMonth()
            );
            $this->assertSame('2026-12-01', $overview['today']['date']);
            $this->assertSame(540, $overview['today']['worked_minutes']);
            $this->assertSame('Upcoming', $overview['days']->firstWhere('date', '2026-12-02')['status']);
            $this->assertSame('8h 00m', $overview['summary']['required_formatted']);
            $this->assertSame(0, $overview['summary']['missing_days']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_monthly_extra_hours_are_offset_by_confirmed_shortfall(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 12:00:00'));
        try {
            $this->trainer->update(['shift_hours' => 8, 'is_night_shift' => false]);
            foreach (['2026-12-01 06:00:00', '2026-12-01 16:00:00', '2026-12-02 06:00:00', '2026-12-02 09:00:00'] as $time) {
                app(StaffAttendanceService::class)->ingestPunch($this->tenant->id, '5', Carbon::parse($time));
            }
            $overview = app(\App\Services\TrainerAttendanceOverview::class)->build(
                $this->tenant, $this->trainer->fresh(), null, now()->startOfMonth()
            );
            $this->assertSame('0h 00m', $overview['summary']['extra_formatted']);
            $this->assertSame('3h 00m', $overview['summary']['short_formatted']);
            $this->assertSame(1, $overview['summary']['short_days']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_owner_monthly_report_separates_gross_variances_leave_and_missing_out(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 23:50:00'));
        try {
            $staff = User::create([
                'tenant_id' => $this->tenant->id, 'name' => 'Linked Trainer',
                'email' => 'linked@z305test.com', 'password' => Hash::make('Password@123'),
                'role' => 'trainer', 'status' => 'ACTIVE',
                'metadata' => ['weekly_off_mode' => 'fixed', 'weekly_off_days' => [0]],
            ]);
            $this->trainer->update(['user_id' => $staff->id, 'shift_hours' => 8, 'is_night_shift' => false]);
            foreach (['2026-12-04'=>'PAID', '2026-12-05'=>'UNPAID', '2026-12-07'=>'HALF_DAY'] as $date => $kind) {
                \App\Models\StaffScheduleRequest::create([
                    'tenant_id' => $this->tenant->id, 'user_id' => $staff->id,
                    'type' => 'LEAVE', 'status' => 'APPROVED', 'leave_kind' => $kind,
                    'start_date' => $date, 'end_date' => $date, 'reason' => 'Approved leave',
                ]);
            }
            foreach (['2026-12-01 06:00:00', '2026-12-01 16:00:00', '2026-12-02 06:00:00', '2026-12-02 09:00:00', '2026-12-03 06:00:00', '2026-12-06 06:00:00', '2026-12-06 08:00:00', '2026-12-07 06:00:00', '2026-12-07 10:00:00'] as $time) {
                app(StaffAttendanceService::class)->ingestPunch($this->tenant->id, '5', Carbon::parse($time));
            }

            $report = app(\App\Services\StaffAttendanceMonthlyReport::class);
            $roster = $report->roster($this->tenant, now()->startOfMonth());
            $person = $report->person($this->tenant, $this->trainer->fresh(), $staff, now()->startOfMonth());
            $summary = $person['summary'];

            $this->assertCount(1, $roster);
            $this->assertSame('trainer:'.$this->trainer->id, $roster->first()['key']);
            $this->assertSame('19h 00m', $summary['worked']);
            $this->assertSame('28h 00m', $summary['required']);
            $this->assertSame('5h 00m', $summary['short']);
            $this->assertSame('2h 00m', $summary['overtime']);
            $this->assertSame('3h 00m', $summary['net_short']);
            $this->assertSame(1, $summary['paid_leaves']);
            $this->assertSame(1, $summary['unpaid_leaves']);
            $this->assertSame(1, $summary['half_days']);
            $this->assertSame(1, $summary['weekly_offs']);
            $this->assertSame(1, $summary['missing_out']);
            $this->assertSame(0, $summary['no_punch']);
            $this->assertSame('2h 00m', $summary['off_work']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_monthly_attendance_blade_compiles_to_valid_php(): void
    {
        $source = file_get_contents(resource_path('views/app/staff-attendance/monthly.blade.php'));

        $compiled = app('blade.compiler')->compileString($source);

        // TOKEN_PARSE throws ParseError if a Blade raw PHP block swallows HTML.
        $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE));
    }

    public function test_owner_can_view_monthly_report_and_export_tenant_scoped_csv(): void
    {
        $this->withoutVite();
        $foreign = Tenant::create([
            'name'=>'Other Gym', 'slug'=>'other-gym-report', 'email'=>'report@other.test',
            'phone'=>'9876543211', 'currency'=>'INR', 'timezone'=>'Asia/Kolkata', 'status'=>'ACTIVE',
        ]);
        $foreignUser = User::create([
            'tenant_id'=>$foreign->id, 'name'=>'Foreign Payroll Employee', 'email'=>'staff@other.test',
            'password'=>Hash::make('Password@123'), 'role'=>'receptionist', 'status'=>'ACTIVE',
        ]);
        User::create([
            'tenant_id'=>$this->tenant->id, 'name'=>'=A1', 'email'=>'export@z305test.com',
            'password'=>Hash::make('Password@123'), 'role'=>'receptionist', 'status'=>'ACTIVE',
        ]);

        $this->actingAs($this->owner)->get(route('app.staff-attendance.monthly', [
            'period'=>'2026-12', 'person'=>'trainer:'.$this->trainer->id,
        ]))->assertOk()->assertSee('Monthly Summary')->assertSee($this->trainer->full_name)->assertDontSee($foreignUser->name);

        $csv = $this->get(route('app.staff-attendance.monthly', ['period'=>'2026-12', 'export'=>'csv']));
        $csv->assertOk();
        $this->assertStringContainsString("'=A1", $csv->streamedContent());
        $this->assertStringNotContainsString($foreignUser->name, $csv->streamedContent());

        $this->get(route('app.staff-attendance.monthly', [
            'period'=>'2026-12', 'person'=>'user:'.$foreignUser->id,
        ]))->assertNotFound();
    }

    public function test_receptionist_cannot_open_or_export_owner_monthly_report(): void
    {
        $receptionist = User::create([
            'tenant_id'=>$this->tenant->id, 'name'=>'Receptionist', 'email'=>'reception@z305test.com',
            'password'=>Hash::make('Password@123'), 'role'=>'receptionist', 'status'=>'ACTIVE',
        ]);

        $this->actingAs($receptionist)->get(route('app.staff-attendance.monthly'))->assertForbidden();
        $this->get(route('app.staff-attendance.monthly', ['export'=>'csv']))->assertForbidden();
    }

    public function test_unconfigured_working_hours_do_not_produce_salary_variances(): void
    {
        $this->trainer->update(['shift_hours' => null]);
        $report = app(\App\Services\StaffAttendanceMonthlyReport::class)->person(
            $this->tenant, $this->trainer->fresh(), null, now()->startOfMonth()
        );

        $this->assertFalse($report['summary']['has_target']);
        $this->assertNull($report['summary']['required']);
        $this->assertNull($report['summary']['short']);
        $this->assertNull($report['summary']['overtime']);
        $this->assertNull($report['summary']['net_minutes']);
    }

    public function test_z305_transaction_metadata_is_preserved_and_retries_are_acknowledgeable(): void
    {
        $row = [
            'machine_user_id' => '5',
            'punch_time' => '2026-12-13 18:58:55',
            'transaction_id' => '477',
            'device_serial' => 'T260104467',
            'device_uid' => '313832e3-538064e4',
            'attend_stat' => 'Duty Off',
            'verification_mode' => 'FP',
        ];
        $headers = ['X-Bridge-Secret' => 'z305-bridge-secret-1234567890'];
        $this->withHeaders($headers)->postJson('/api/v1/devices/bridge/staff-punches', ['punches' => [$row]])
            ->assertOk()->assertJsonPath('inserted', 1);
        $this->withHeaders($headers)->postJson('/api/v1/devices/bridge/staff-punches', ['punches' => [$row]])
            ->assertOk()->assertJsonPath('duplicates', 1);
        $log = StaffAttendanceLog::where('tenant_id', $this->tenant->id)->where('trainer_id', $this->trainer->id)->sole();
        $this->assertSame('477', $log->raw_payload['transaction_id']);
        $this->assertSame('Duty Off', $log->raw_payload['attend_stat']);
    }
}
