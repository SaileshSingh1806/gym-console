<?php

namespace App\Services;

use App\Models\Member;
use App\Models\Membership;

class EnrollmentHistory
{
    /** Load cohorts once for the current page, even when a search hides the payer. */
    public function billingForPage(\Illuminate\Support\Collection $members): array
    {
        $candidates = $members->filter(function ($member) {
            $row = $member->activeMembership ?? $member->latestMembership;
            return $row && (isset($member->metadata['group_primary_member_id'])
                || (int) $row->plan?->max_members > 1
                || in_array(strtolower((string) $row->plan?->plan_type), ['duo','family','group']));
        });
        if ($candidates->isEmpty()) {
            return [];
        }

        $ids = $candidates->map(fn ($m) => (int) ($m->metadata['group_primary_member_id'] ?? $m->id))->unique()->values()->all();
        $people = Member::whereIn('tenant_id', $candidates->pluck('tenant_id')->unique())
            ->where(function ($query) use ($ids) {
                $query->whereIn('id', $ids);
                foreach ($ids as $id) {
                    $query->orWhere('metadata->group_primary_member_id', $id);
                }
            })->with('memberships')->get();

        $result = [];
        foreach ($candidates as $member) {
            $row = $member->activeMembership ?? $member->latestMembership;
            $primaryId = $member->metadata['group_primary_member_id'] ?? $member->id;
            $local = $people->filter(fn ($p) => $p->tenant_id == $member->tenant_id && $p->branch_id == $member->branch_id);
            $others = $this->mapParticipants($member, $local)[$row->id] ?? null;
            if ($others) {
                $result[$row->id] = ['primary'=>$local->find($primaryId), 'count'=>1 + $others->count()];
            }
        }
        return $result;
    }

    /** Key by membership, so individual renewals never inherit the old group. */
    public function joinedWith(Member $member): array
    {
        $primaryId = $member->metadata['group_primary_member_id'] ?? $member->id;
        $people = Member::where('tenant_id', $member->tenant_id)
            ->where('branch_id', $member->branch_id)
            ->where(function ($query) use ($primaryId) {
                $query->whereKey($primaryId)->orWhere('metadata->group_primary_member_id', (int) $primaryId);
            })
            ->with('memberships')
            ->get();

        return $this->mapParticipants($member, $people);
    }

    public function mapParticipants(Member $member, \Illuminate\Database\Eloquent\Collection $people): array
    {
        $primaryId = $member->metadata['group_primary_member_id'] ?? $member->id;
        $people = $people->keyBy('id');
        $primary = $people->get($primaryId);
        if (!$primary || !$people->has($member->id)) {
            return [];
        }

        $groups = [];
        foreach ($people->except([$primaryId]) as $person) {
            $meta = $person->metadata;
            if ((int) ($meta['group_primary_member_id'] ?? 0) !== (int) $primaryId) {
                continue;
            }
            if (isset($meta['primary_membership_id'])) {
                $original = $primary->memberships->find($meta['primary_membership_id']);
                $linked = $person->memberships->find($meta['linked_membership_id'] ?? null);
            } else {
                // Older enrolments only stored the primary member and a linked-plan note.
                $linked = $person->memberships->first(fn (Membership $row) => str_starts_with((string) $row->notes, 'Linked to '));
                if (!$linked) {
                    continue;
                }
                $matches = $primary->memberships->filter(fn (Membership $row) =>
                    $row->membership_plan_id == $linked->membership_plan_id
                    && $row->start_date == $linked->start_date && $row->end_date == $linked->end_date
                );
                $original = $matches->count() === 1 ? $matches->first() : null;
            }
            if ($original && $linked) {
                $groups[$original->id][$primary->id] = $original->id;
                $groups[$original->id][$person->id] = $linked->id;
            }
        }

        $history = [];
        foreach ($groups as $participants) {
            if (isset($participants[$member->id])) {
                $history[$participants[$member->id]] = $people->only(array_keys($participants))->except([$member->id]);
            }
        }

        return $history;
    }
}
