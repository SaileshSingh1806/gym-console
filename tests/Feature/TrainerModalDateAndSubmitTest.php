<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrainerModalDateAndSubmitTest extends TestCase
{
    use DatabaseTransactions;

    protected Tenant $tenant;

    protected Branch $branch;

    protected User $owner;

    protected string $originalPhpTimezone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalPhpTimezone = date_default_timezone_get();

        (new PermissionSeeder)->run();
        $proPlan = Plan::where('slug', 'pro')->first();

        $tenantService = app(TenantService::class);
        $subService = app(SubscriptionService::class);

        $rand = Str::random(5);
        $reg = $tenantService->registerGym([
            'gym_name' => "Trainers Test Gym {$rand}",
            'email' => "owner_trainer_{$rand}@gym.com",
            'owner_name' => 'Trainers Test Owner',
            'password' => 'password123',
        ], $proPlan);

        $this->tenant = $reg['tenant'];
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
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalPhpTimezone);

        parent::tearDown();
    }

    public function test_trainer_joining_date_serializes_without_timezone_shift_on_trainers_and_pt_pages(): void
    {
        config(['app.timezone' => 'Asia/Kolkata']);
        date_default_timezone_set('Asia/Kolkata');

        $trainer = Trainer::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'first_name' => 'Chauhan',
            'last_name' => 'Nirbhay',
            'phone' => '9558202356',
            'joining_date' => '2026-10-31',
            'status' => 'ACTIVE',
        ]);

        $this->assertSame('2026-10-31', $trainer->toArray()['joining_date']);
        $this->assertSame('2026-10-31', $trainer->joining_date->toDateString());

        $trainersResponse = $this->actingAs($this->owner)->get(route('app.trainers.index'));
        $trainersResponse->assertOk();
        $trainersResponse->assertSee('2026-10-31', false);
        $trainersResponse->assertDontSee('2026-10-30T18:30:00', false);

        $ptResponse = $this->actingAs($this->owner)->get(route('app.pt.index'));
        $ptResponse->assertOk();
        $ptResponse->assertSee('2026-10-31', false);
        $ptResponse->assertDontSee('2026-10-30T18:30:00', false);
    }

    public function test_trainers_page_renders_processing_span_reset_script_and_validation_errors(): void
    {
        $pageResponse = $this->actingAs($this->owner)->get(route('app.trainers.index'));
        $pageResponse->assertOk();
        $pageResponse->assertSee('<span>Save Trainer</span>', false);
        $pageResponse->assertSee('resetSubmittingFormState', false);
        $pageResponse->assertSee('global-image-cropper-overlay', false);
        $pageResponse->assertSee('data-crop="true"', false);

        $errorResponse = $this->actingAs($this->owner)
            ->from(route('app.trainers.index'))
            ->followingRedirects()
            ->post(route('app.trainers.store'), [
                'full_name' => '',
                'phone' => '',
            ]);

        $errorResponse->assertOk();
        $errorResponse->assertSee('The first name field is required.');
        $errorResponse->assertSee('The phone field is required.');
    }
}
