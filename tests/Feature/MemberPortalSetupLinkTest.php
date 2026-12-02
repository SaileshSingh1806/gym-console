<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use App\Models\MemberPtPackage;
use App\Models\Plan;
use App\Models\PtPlan;
use App\Models\PtSession;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class MemberPortalSetupLinkTest extends TestCase
{
    use DatabaseTransactions;

    protected Tenant $tenant;

    protected Branch $branch;

    protected User $owner;

    protected Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        (new PermissionSeeder)->run();
        $proPlan = Plan::where('slug', 'pro')->first();

        $tenantService = app(TenantService::class);
        $subService = app(SubscriptionService::class);

        $rand = Str::random(5);
        $reg = $tenantService->registerGym([
            'gym_name' => "Armour's Gym {$rand}",
            'email' => "owner_portal_{$rand}@gym.com",
            'owner_name' => 'Portal Test Owner',
            'password' => 'password123',
        ], $proPlan);

        $this->tenant = $reg['tenant'];
        $this->tenant->update(['logo_url' => '/storage/logos/test-logo.png']);
        $this->owner = $reg['owner'];
        $this->branch = $reg['branch'];

        $subService->activateSubscription(
            $this->tenant,
            $proPlan,
            'yearly',
            'stripe',
            'ch_'.Str::random(10),
            499.00
        );

        $this->member = Member::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_code' => 'PORTAL'.Str::upper(Str::random(4)),
            'first_name' => 'Rahul',
            'last_name' => 'Sharma',
            'phone' => '9876543210',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_owner_can_enable_and_disable_member_portal_access(): void
    {
        $this->actingAs($this->owner)->postJson(route('app.members.update-password', $this->member->id), ['enabled'=>true])
            ->assertOk()->assertJson(['enabled'=>true]);
        $user = $this->member->fresh()->user;
        $this->assertNotNull($user);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('9876543210', $user->password));
        $this->assertSame('ACTIVE', $user->status);
        $user->update(['password'=>\Illuminate\Support\Facades\Hash::make('changed-password')]);
        $this->postJson(route('app.members.update-password', $this->member->id), ['enabled'=>true])->assertOk();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('changed-password', $user->fresh()->password));
        $this->postJson(route('app.members.update-password', $this->member->id), ['enabled'=>false])->assertOk()->assertJson(['enabled'=>false]);
        $this->assertSame('SUSPENDED', $user->fresh()->status);
        $this->assertFalse($this->member->fresh()->metadata['portal_access_enabled']);
    }

    public function test_reception_reset_preserves_access_and_revokes_tokens(): void
    {
        $this->actingAs($this->owner)->postJson(route('app.members.update-password', $this->member->id), ['enabled'=>true])->assertOk();
        $user = $this->member->fresh()->user;
        $user->update(['password'=>\Illuminate\Support\Facades\Hash::make('previous-password')]);
        $user->createToken('old-device');
        $url = route('app.members.reset-portal-password', $this->member->id);
        $this->postJson($url, ['confirmed'=>false])->assertUnprocessable();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('previous-password', $user->fresh()->password));
        $this->postJson($url, ['confirmed'=>true])->assertOk()->assertJson(['success'=>true])->assertJsonMissingPath('password');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('9876543210', $user->fresh()->password));
        $this->assertSame('ACTIVE', $user->fresh()->status);
        $this->assertTrue($this->member->fresh()->metadata['portal_access_enabled']);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotEmpty($user->fresh()->metadata['portal_password_reset_at']);
        $this->postJson(route('app.members.update-password', $this->member->id), ['enabled'=>false])->assertOk();
        $this->postJson($url, ['confirmed'=>true])->assertUnprocessable();
    }

    public function test_legacy_setup_link_is_disabled(): void
    {
        $this->actingAs($this->owner)->postJson(route('app.members.generate-portal-link', $this->member->id))->assertStatus(410);
        $this->postJson(route('portal.request-link'), ['identifier'=>$this->member->member_code])->assertStatus(410);
    }

    public function test_pt_session_confirm_view_with_logo_renders_without_syntax_error(): void
    {
        $trainer = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'name' => 'Coach Vikram',
            'phone' => '9988776655',
            'status' => 'ACTIVE',
        ]);

        $ptPlan = PtPlan::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'name' => '12 Sessions',
            'sessions_count' => 12,
            'duration_days' => 30,
            'price' => 6000,
            'is_active' => true,
        ]);

        $package = MemberPtPackage::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $this->member->id,
            'trainer_id' => $trainer->id,
            'pt_plan_id' => $ptPlan->id,
            'total_sessions' => 12,
            'remaining_sessions' => 11,
            'price' => 6000,
            'paid_amount' => 6000,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(30)->toDateString(),
            'status' => 'ACTIVE',
        ]);

        $session = PtSession::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'member_id' => $this->member->id,
            'trainer_id' => $trainer->id,
            'member_pt_package_id' => $package->id,
            'session_date' => now()->toDateString(),
            'status' => 'PENDING_CONFIRMATION',
            'confirmation_token' => Str::random(32),
        ]);

        $response = $this->get(route('pt-session.confirm', $session->confirmation_token));

        $response->assertStatus(200)
            ->assertSee('Personal Training Confirmation');
    }
}
