<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AttendanceManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;

    protected Tenant $tenant;

    protected Branch $branch;

    protected Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::first() ?? Tenant::create([
            'name' => 'Fitness Attendance Gym',
            'slug' => 'attgym',
            'currency' => 'INR',
            'status' => 'ACTIVE',
        ]);
        $this->attachProSubscription($this->tenant);

        $this->branch = Branch::where('tenant_id', $this->tenant->id)->first() ?? Branch::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_main' => true,
        ]);

        $this->user = User::where('tenant_id', $this->tenant->id)->first() ?? User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Manager User',
            'email' => 'manager_att@gym.com',
            'password' => bcrypt('password123'),
            'role' => 'gym_manager',
            'is_owner' => false,
            'status' => 'ACTIVE',
        ]);

        $this->member = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Test',
            'last_name' => 'AttMember',
            'member_code' => 'TEST'.rand(10000, 99999),
            'phone' => '99999'.rand(10000, 99999),
            'join_date' => now()->toDateString(),
            'status' => 'ACTIVE',
        ]);
    }

    public function test_attendance_page_renders_successfully(): void
    {
        $response = $this->actingAs($this->user)->get(route('app.attendance.index'));
        $response->assertStatus(200);
        $response->assertSee('Gym Attendance & Live Access');
    }

    public function test_can_checkin_and_checkout_member(): void
    {
        // Check in
        // Check in 15 minutes ago
        $initialCheckIn = now()->subMinutes(15);
        $response = $this->actingAs($this->user)->post(route('app.attendance.store'), [
            'member_id' => $this->member->id,
            'action' => 'check_in',
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $att = Attendance::where('tenant_id', $this->tenant->id)
            ->where('member_id', $this->member->id)
            ->where('date', now()->toDateString())
            ->first();

        $this->assertNotNull($att);
        $this->assertNotNull($att->check_in);
        $this->assertNull($att->check_out);

        // Manually set check_in to 15 mins ago to verify it doesn't get overwritten on checkout
        $att->update(['check_in' => $initialCheckIn]);
        $originalCheckIn = $att->fresh()->check_in->toDateTimeString();

        // Check out via ID
        $checkoutResponse = $this->actingAs($this->user)->post(route('app.attendance.checkout', $att->id));
        $checkoutResponse->assertRedirect();
        $checkoutResponse->assertSessionHas('success');

        $att->refresh();
        $this->assertNotNull($att->check_out);
        // Check in must NOT change to current timestamp on checkout
        $this->assertEquals($originalCheckIn, $att->check_in->toDateTimeString());
        $this->assertNotEquals($att->check_in->toDateTimeString(), $att->check_out->toDateTimeString());
    }

    public function test_can_checkout_via_manual_form(): void
    {
        // Check in first
        $att = Attendance::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $this->member->id,
            'date' => now()->toDateString(),
            'check_in' => now()->subMinutes(30),
            'method' => 'manual',
            'status' => 'PRESENT',
        ]);

        $response = $this->actingAs($this->user)->post(route('app.attendance.store'), [
            'member_id' => $this->member->id,
            'action' => 'check_out',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $att->refresh();
        $this->assertNotNull($att->check_out);
    }

    public function test_member_portal_qr_attendance_is_disabled(): void
    {
        $this->user->update(['role' => 'member']);
        $this->member->update(['user_id' => $this->user->id]);

        foreach (['unrelated-qr', route('gym.checkin', ['slug' => $this->tenant->slug]), ''] as $token) {
            $this->actingAs($this->user)->postJson(route('app.portal.scan-checkin'), [
                'token' => $token,
            ])->assertStatus(410)->assertJson(['success' => false]);
        }

        $this->assertDatabaseMissing('attendance', [
            'tenant_id' => $this->tenant->id,
            'member_id' => $this->member->id,
        ]);
    }


    public function test_unlinked_member_cannot_confirm_pt_session(): void
    {
        $this->user->update(['role' => 'member']);
        $this->member->update(['user_id' => null]);
        $this->actingAs($this->user)->postJson(route('app.portal.confirm-pt-session'), [
            'otp_code' => '123456',
        ])->assertForbidden();
    }

    public function test_guest_cannot_confirm_public_pt_session(): void
    {
        $this->postJson(route('pt-session.confirm.submit', ['token' => 'example-token']), [
            'otp_code' => '123456',
        ])->assertForbidden();
    }


    public function test_attendance_history_filters_by_date_and_counts_unique_members(): void
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        foreach ([$today, $today, $yesterday] as $index => $date) {
            Attendance::create([
                'tenant_id' => $this->tenant->id,
                'branch_id' => $this->branch->id,
                'member_id' => $this->member->id,
                'date' => $date,
                'check_in' => $date.' 0'.($index + 6).':00:00',
                'check_out' => $date.' 0'.($index + 7).':00:00',
                'method' => 'manual',
                'status' => 'PRESENT',
            ]);
        }

        foreach ([$today => 2, $yesterday => 1] as $date => $expected) {
            $response = $this->actingAs($this->user)->get(route('app.attendance.index', ['date' => $date]));
            $response->assertOk()->assertViewHas('selectedDate', $date);
            $rows = $response->viewData('attendance')->getCollection()->where('member_id', $this->member->id);
            $this->assertCount($expected, $rows);
            $this->assertTrue($response->viewData('attendance')->getCollection()->every(fn ($row) => $row->date->toDateString() === $date));
        }
    }

}
