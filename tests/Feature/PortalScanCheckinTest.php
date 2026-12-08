<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Regression tests: the member app must only record attendance when the scanned QR
 * is this gym's entrance QR (/gym/{slug}/checkin), never for any random QR / empty body.
 */
class PortalScanCheckinTest extends TestCase
{
    use DatabaseTransactions;

    protected Tenant $tenant;

    protected Member $member;

    protected User $memberUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'name' => 'Scan Test Gym',
            'slug' => 'scan-test-gym-'.rand(1000, 9999),
            'currency' => 'INR',
            'status' => 'ACTIVE',
        ]);
        $this->attachProSubscription($this->tenant);

        $branch = Branch::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_main' => true,
        ]);

        $this->memberUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Scan Member',
            'email' => 'scan_member_'.rand(1000, 9999).'@gym.test',
            'phone' => '98'.rand(10000000, 99999999),
            'password' => bcrypt('password123'),
            'role' => 'member',
            'status' => 'ACTIVE',
        ]);

        $this->member = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $this->memberUser->id,
            'first_name' => 'Scan',
            'last_name' => 'Member',
            'member_code' => 'SCN'.rand(10000, 99999),
            'phone' => $this->memberUser->phone,
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);

        $plan = MembershipPlan::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Monthly',
            'duration_type' => 'months',
            'duration_value' => 1,
            'price' => 1000,
            'is_active' => true,
        ]);

        Membership::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $branch->id,
            'member_id' => $this->member->id,
            'membership_plan_id' => $plan->id,
            'price' => 1000,
            'final_amount' => 1000,
            'paid_amount' => 1000,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'status' => 'ACTIVE',
        ]);
    }

    protected function attendanceCount(): int
    {
        return Attendance::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->where('member_id', $this->member->id)
            ->count();
    }

    public function test_random_qr_does_not_mark_attendance(): void
    {
        foreach (['https://example.com/anything', 'hello', 'GYM0004', '123456789012'] as $text) {
            $this->actingAs($this->memberUser)
                ->postJson(route('app.portal.scan-checkin'), ['token' => $text])
                ->assertStatus(422)
                ->assertJson(['success' => false]);
        }

        $this->assertSame(0, $this->attendanceCount());
    }

    public function test_empty_body_does_not_mark_attendance(): void
    {
        $this->actingAs($this->memberUser)
            ->postJson(route('app.portal.scan-checkin'), [])
            ->assertStatus(422);

        $this->assertSame(0, $this->attendanceCount());
    }

    public function test_other_gyms_entrance_qr_is_rejected(): void
    {
        $this->actingAs($this->memberUser)
            ->postJson(route('app.portal.scan-checkin'), ['token' => url('/gym/some-other-gym/checkin')])
            ->assertStatus(422);

        $this->assertSame(0, $this->attendanceCount());
    }

    public function test_own_gym_entrance_qr_marks_attendance(): void
    {
        $this->actingAs($this->memberUser)
            ->postJson(route('app.portal.scan-checkin'), ['token' => route('gym.checkin', ['slug' => $this->tenant->slug])])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame(1, $this->attendanceCount());
    }

    public function test_expired_membership_cannot_check_in_even_with_valid_qr(): void
    {
        Membership::withoutGlobalScopes()->where('member_id', $this->member->id)->update([
            'end_date' => now()->subDay()->toDateString(),
        ]);

        $this->actingAs($this->memberUser)
            ->postJson(route('app.portal.scan-checkin'), ['token' => route('gym.checkin', ['slug' => $this->tenant->slug])])
            ->assertStatus(403);

        $this->assertSame(0, $this->attendanceCount());
    }

    public function test_desk_qr_scan_with_short_digits_never_matches_phone_suffix(): void
    {
        // Another member whose phone ends in the digits of this member's code must not be picked.
        $owner = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Desk Manager',
            'email' => 'desk_'.rand(1000, 9999).'@gym.test',
            'password' => bcrypt('password123'),
            'role' => 'gym_manager',
            'status' => 'ACTIVE',
        ]);

        $this->member->update(['member_code' => 'GYM0004']);
        Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->member->branch_id,
            'first_name' => 'Wrong',
            'last_name' => 'Person',
            'member_code' => 'OTH'.rand(10000, 99999),
            'phone' => '9876500004',
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($owner)
            ->postJson(route('app.attendance.qr-scan'), ['qr_token' => 'GYM0004'])
            ->assertOk()
            ->assertJsonPath('member.code', 'GYM0004');
    }
}
