<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class OwnerPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_has_owner_reset_action_without_old_support_copy(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('Gym owner? Reset password')
            ->assertDontSee('Members: contact your gym reception')
            ->assertDontSee('Owners and staff:');
    }

    public function test_only_gym_owner_receives_password_reset_notification(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['role' => 'gym_owner', 'status' => 'ACTIVE']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'ACTIVE']);
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'ACTIVE']);

        $this->post(route('password.email'), ['email' => $owner->email])->assertSessionHas('status');
        $this->post(route('password.email'), ['email' => $member->email])->assertSessionHas('status');
        $this->post(route('password.email'), ['email' => $trainer->email])->assertSessionHas('status');

        Notification::assertSentTo($owner, ResetPassword::class);
        Notification::assertNotSentTo($member, ResetPassword::class);
        Notification::assertNotSentTo($trainer, ResetPassword::class);
    }

    public function test_owner_can_reset_password_but_member_cannot_use_owner_flow(): void
    {
        $owner = User::factory()->create(['role' => 'gym_owner', 'status' => 'ACTIVE']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'ACTIVE']);

        $this->post(route('password.update'), ['email' => $owner->email, 'token' => Password::createToken($owner), 'password' => 'NewSecurePassword123!', 'password_confirmation' => 'NewSecurePassword123!'])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewSecurePassword123!', $owner->fresh()->password));

        $this->post(route('password.update'), ['email' => $member->email, 'token' => Password::createToken($member), 'password' => 'MemberShouldNotChange123!', 'password_confirmation' => 'MemberShouldNotChange123!'])->assertSessionHasErrors('email');
        $this->assertFalse(Hash::check('MemberShouldNotChange123!', $member->fresh()->password));
    }
}
