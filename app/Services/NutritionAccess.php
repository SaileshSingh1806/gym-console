<?php

namespace App\Services;

use App\Models\Member;
use App\Models\MemberPtPackage;
use App\Models\Scopes\BranchScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NutritionAccess
{
    public static function linkedMember(User $user, int $tenantId): ?Member
    {
        if (! $user->isMember() || (int) $user->tenant_id !== $tenantId
            || strtoupper((string) $user->status) !== 'ACTIVE' || ! $user->hasFeature('diet_nutrition')) {
            return null;
        }
        return Member::withoutGlobalScope(BranchScope::class)->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)->first();
    }

    public static function personalized(Member $member): bool
    {
        if (MemberPtPackage::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $member->tenant_id)->where('member_id', $member->id)
            ->where('status', 'ACTIVE')->whereDate('start_date', '<=', today())
            ->whereDate('end_date', '>=', today())->whereColumn('used_sessions', '<', 'total_sessions')->exists()) {
            return true;
        }
        return DB::table('nutrition_entitlements as e')
            ->where('e.tenant_id', $member->tenant_id)->where('e.member_id', $member->id)
            ->whereDate('e.ends_on', '>=', today())
            ->where(function ($query) {
                $query->where('e.source', 'complimentary')->orWhere(function ($paid) {
                    $paid->where('e.source', 'paid')->whereExists(function ($booking) {
                        $booking->selectRaw('1')->from('gym_service_bookings as b')
                            ->whereColumn('b.id', 'e.gym_service_booking_id')
                            ->whereColumn('b.tenant_id', 'e.tenant_id')->whereColumn('b.member_id', 'e.member_id')
                            ->whereIn('b.status', ['active', 'completed'])->where('b.amount_paid', '>', 0);
                    });
                });
            })->exists();
    }

    public static function requirePersonalized(Member $member): void
    {
        if (! self::personalized($member)) {
            throw ValidationException::withMessages(['member_id' => 'This member needs active PT or verified personalized nutrition access. Ask the gym owner to enable access in Nutrition Library.']);
        }
    }

    public static function assignmentMember(User $actor, int $tenantId, int $memberId): Member
    {
        abort_unless(! $actor->isMember() && (int) $actor->tenant_id === $tenantId, 403);
        $query = Member::where('tenant_id', $tenantId);
        if ($actor->isGymOwner()) {
            $query->withoutGlobalScope(BranchScope::class);
        } elseif ($actor->role === 'trainer') {
            $trainer = $actor->trainerProfile()->where('tenant_id', $tenantId)->firstOrFail();
            $query->where(fn ($q) => $q->where('trainer_id', $trainer->id)
                ->orWhereHas('memberPtPackages', fn ($p) => $p->where('tenant_id', $tenantId)
                    ->where('trainer_id', $trainer->id)->where('status', 'ACTIVE')->whereDate('end_date', '>=', today())));
        } else {
            $query->whereIn('branch_id', $actor->branches()->where('branches.tenant_id', $tenantId)->select('branches.id'));
        }
        return $query->findOrFail($memberId);
    }
}
