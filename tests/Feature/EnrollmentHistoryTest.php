<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Membership;
use App\Services\EnrollmentHistory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentHistoryTest extends TestCase
{
    use RefreshDatabase;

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
