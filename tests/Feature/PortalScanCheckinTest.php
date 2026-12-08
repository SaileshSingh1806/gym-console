<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Attendance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PortalScanCheckinTest extends TestCase
{
    use DatabaseTransactions;

    public function test_invalid_qr_payloads_are_rejected_before_member_lookup(): void
    {
        $tenant = Tenant::create([
            'name' => 'QR Security Test',
            'slug' => 'qr-security-'.uniqid(),
            'currency' => 'INR',
            'status' => 'ACTIVE',
        ]);
        $this->attachProSubscription($tenant);
        $user = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'QR Test Member',
            'email' => uniqid().'@example.test',
            'password' => bcrypt('test-password'),
            'role' => 'member',
            'status' => 'ACTIVE',
        ]);
        $this->actingAs($user);
        foreach ([[], ['token' => 'hello'], ['token' => ['invalid']], ['token' => url('/gym/other-gym/checkin')], ['token' => 'https://example.test/gym/'.$tenant->slug.'/checkin']] as $payload) {
            $this->postJson(route('app.portal.scan-checkin'), $payload)
                ->assertStatus(422)->assertJson(['success' => false]);
        }
        $this->postJson(route('app.portal.scan-checkin'), ['token' => route('gym.checkin', ['slug' => $tenant->slug])])
            ->assertStatus(404);
        $this->assertSame(0, Attendance::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }
}
