<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\MembershipPlan;
use App\Services\TenantContext;
use Illuminate\Support\Facades\Hash;
use App\Models\Member;
use App\Models\Membership;
use App\Services\EnrollmentHistory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function registrationContext(): array
    {
        $tenant = Tenant::create(['name' => 'Conversion Gym', 'slug' => 'enrollment-gym', 'email' => 'owner@enrollment.test', 'phone' => '9999999999', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'ACTIVE']);
        $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'Main', 'code' => 'MAIN', 'is_main' => true, 'is_active' => true]);
        $owner = User::create(['tenant_id' => $tenant->id, 'name' => 'Owner', 'email' => 'owner@enrollment.test', 'password' => Hash::make('password'), 'role' => 'gym_owner', 'status' => 'ACTIVE']);
        TenantContext::setTenant($tenant);
        TenantContext::setBranch($branch);
        $this->attachProSubscription($tenant);
        $this->actingAs($owner);
        return [$tenant, $branch];
    }

    public function test_three_member_package_rejects_incomplete_registration_and_preserves_total(): void
    {
        [$tenant, $branch] = $this->registrationContext();
        $plan = MembershipPlan::create([
            'tenant_id' => $tenant->id, 'name' => 'Trio', 'plan_type' => 'group', 'max_members' => 3,
            'duration_type' => 'years', 'duration_value' => 1, 'price' => 25000, 'tax_rate' => 0, 'is_active' => true,
        ]);
        $form = [
            'mode' => 'new', 'branch_id' => $branch->id, 'membership_plan_id' => $plan->id,
            'first_name' => 'First', 'last_name' => 'Member', 'phone' => '9876543210',
            'group_members' => [
                ['first_name' => 'Second', 'last_name' => 'Member', 'phone' => '9876543211'],
            ],
        ];
        $this->post(route('app.members.store'), $form)->assertSessionHasErrors('group_members');
        $this->assertSame(0, Member::count());
        $this->assertSame(0, Membership::count());

        $form['group_members'][] = ['first_name' => 'Third', 'last_name' => 'Member', 'phone' => '9876543212'];
        $this->post(route('app.members.store'), $form)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $shares = Member::with('memberships')->orderBy('phone')->get()
            ->map(fn (Member $member) => (int) round($member->memberships->sole()->final_amount * 100))->all();
        $this->assertSame([833334, 833333, 833333], $shares);
        $this->assertSame(2500000, array_sum($shares));
    }

    public function test_duo_registration_keeps_separate_profiles_and_splits_the_package_equally(): void
    {
        [$tenant, $branch] = $this->registrationContext();
        $plan = MembershipPlan::create([
            'tenant_id' => $tenant->id, 'name' => 'Couple', 'plan_type' => 'duo', 'max_members' => 2,
            'duration_type' => 'years', 'duration_value' => 1, 'price' => 15000, 'tax_rate' => 0, 'is_active' => true,
        ]);
        $form = [
            'mode' => 'new', 'branch_id' => $branch->id, 'membership_plan_id' => $plan->id,
            'first_name' => 'First', 'last_name' => 'Member', 'phone' => '9876543210',
            'group_members' => [[
                'first_name' => 'Second', 'last_name' => 'Member', 'phone' => '9876543210',
                'address' => 'Partner address', 'emergency_contact_name' => 'Family',
                'blood_group' => 'O+', 'weight' => 65,
            ]],
        ];
        $this->post(route('app.members.store'), $form)->assertSessionHasErrors('group_members.0.phone');
        $this->assertSame(0, Member::count());

        $form['group_members'][0]['phone'] = '9876543211';
        $this->post(route('app.members.store'), $form)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $first = Member::where('phone', '9876543210')->firstOrFail();
        $second = Member::where('phone', '9876543211')->firstOrFail();
        $this->assertNotSame($first->member_code, $second->member_code);
        $this->assertSame('Partner address', $second->address);
        $this->assertSame('Family', $second->emergency_contact_name);
        $this->assertSame('O+', $second->metadata['blood_group']);
        $firstShare = $first->memberships->sole()->final_amount;
        $secondShare = $second->memberships->sole()->final_amount;
        $this->assertEquals(7500, $firstShare);
        $this->assertEquals(7500, $secondShare);
        $this->assertEquals(15000, $firstShare + $secondShare);
        $history = new EnrollmentHistory();
        $this->assertSame([$second->id], $history->joinedWith($first)[$first->memberships->sole()->id]->modelKeys());
        $this->assertSame([$first->id], $history->joinedWith($second)[$second->memberships->sole()->id]->modelKeys());
    }

    private function person(int $id, array $subscriptions, array $meta = []): Member
    {
        $member = new Member(['metadata' => $meta]);
        $member->id = $id;
        $rows = new Collection();
        foreach ($subscriptions as $key) {
            $row = new Membership();
            $row->id = $key;
            $rows->push($row);
        }

        return $member->setRelation('memberships', $rows);
    }

    public function test_each_person_sees_only_their_own_cohort_on_the_original_membership(): void
    {
        $primary = $this->person(1, [11, 12, 13]);
        $partner = $this->person(2, [21, 22], [
            'group_primary_member_id' => 1, 'primary_membership_id' => 11, 'linked_membership_id' => 21,
        ]);
        $third = $this->person(3, [31], [
            'group_primary_member_id' => 1, 'primary_membership_id' => 11, 'linked_membership_id' => 31,
        ]);
        $later = $this->person(4, [41], [
            'group_primary_member_id' => 1, 'primary_membership_id' => 13, 'linked_membership_id' => 41,
        ]);
        $people = new Collection([$primary, $partner, $third, $later]);
        $history = new EnrollmentHistory();
        $first = $history->mapParticipants($primary, $people);
        $second = $history->mapParticipants($partner, $people);

        $this->assertEqualsCanonicalizing([2, 3], $first[11]->modelKeys());
        $this->assertSame([4], $first[13]->modelKeys());
        $this->assertArrayNotHasKey(12, $first);
        $this->assertEqualsCanonicalizing([1, 3], $second[21]->modelKeys());
        $this->assertArrayNotHasKey(22, $second);
        $this->assertSame([], $history->mapParticipants($partner, new Collection([$partner])));
    }
}
