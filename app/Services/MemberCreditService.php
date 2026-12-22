<?php

namespace App\Services;

use App\Models\Member;
use App\Models\MemberCreditTransaction;

class MemberCreditService
{
    public function balanceCents(Member $member): int
    {
        $credits = MemberCreditTransaction::withoutGlobalScopes()->where('tenant_id', $member->tenant_id)
            ->where('member_id', $member->id)
            ->where('type', 'credit')
            ->sum('amount_cents');
        $debits = MemberCreditTransaction::withoutGlobalScopes()->where('tenant_id', $member->tenant_id)
            ->where('member_id', $member->id)
            ->where('type', 'debit')
            ->sum('amount_cents');

        return max(0, (int) $credits - (int) $debits);
    }
}
