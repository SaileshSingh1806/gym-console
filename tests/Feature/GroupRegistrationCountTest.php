<?php

namespace Tests\Feature;

use App\Models\MembershipPlan;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class GroupRegistrationCountTest extends TestCase
{
    public function test_three_person_group_requires_two_additional_profiles(): void
    {
        $plan = new MembershipPlan(['plan_type' => 'group', 'max_members' => 3, 'price' => 25000]);
        $this->assertTrue($plan->requiresFullGroup());
        foreach ([0, 1, 2, 3] as $count) {
            $input = $count ? ['group_members' => array_fill(0, $count, ['first_name' => 'Sample'])] : [];
            $validator = Validator::make($input, ['group_members' => $plan->additionalMemberRules()]);
            $this->assertSame($count === 2, $validator->passes(), "Additional members: $count");
        }
    }

    public function test_family_remains_flexible_and_duo_requires_one_partner(): void
    {
        $family = new MembershipPlan(['plan_type' => 'family', 'max_members' => 4]);
        $duo = new MembershipPlan(['plan_type' => 'duo', 'max_members' => 2]);
        $input = ['group_members' => [['first_name' => 'A'], ['first_name' => 'B']]];
        $this->assertTrue(Validator::make($input, ['group_members' => $family->additionalMemberRules()])->passes());
        $this->assertFalse(Validator::make($input, ['group_members' => $duo->additionalMemberRules()])->passes());
    }
}
