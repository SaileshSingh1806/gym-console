<?php

namespace App\Services;

use App\Models\ClassBooking;
use App\Models\ClassSchedule;
use App\Models\Member;
use App\Models\Scopes\BranchScope;
use App\Models\Tenant;
use Carbon\Carbon;

class MemberUpcomingSessions
{
    public static function forMember(Member $member, Tenant $tenant)
    {
        $now = Carbon::now($tenant->timezone ?: config('app.timezone'));
        $today = $now->copy()->startOfDay();
        $last = $today->copy()->addDays(13);
        $schedules = ClassSchedule::withoutGlobalScope(BranchScope::class)
            ->where('class_schedules.tenant_id', $tenant->id)->where('class_schedules.branch_id', $member->branch_id)
            ->where('class_schedules.is_active', true)
            ->whereHas('gymClass', fn ($q) => $q->withoutGlobalScope(BranchScope::class)
                ->where('gym_classes.tenant_id', $tenant->id)->where('gym_classes.branch_id', $member->branch_id)
                ->where('gym_classes.is_active', true)->where('gym_classes.status', 'ACTIVE'))
            ->with(['gymClass' => fn ($q) => $q->withoutGlobalScope(BranchScope::class)
                ->where('gym_classes.tenant_id', $tenant->id)->where('gym_classes.branch_id', $member->branch_id)])
            ->get();
        $occurrences = collect();
        foreach ($schedules as $schedule) {
            if (! $schedule->gymClass) continue;
            for ($offset = 0; $offset < 14; $offset++) {
                $day = $today->copy()->addDays($offset);
                if (strtolower($day->format('l')) !== $schedule->day_of_week) continue;
                $start = $day->copy()->setTimeFromTimeString($schedule->start_time);
                if ($start->lte($now)) continue;
                if ($schedule->gymClass->isOffOn($day->toDateString()) || $schedule->steam_blocked_date?->toDateString() === $day->toDateString()) {
                    continue;
                }
                if (SteamReservationRules::isSteam($schedule->gymClass) && SteamReservationRules::accessMessage($schedule, $member, $day->toDateString())) {
                    continue;
                }
                $occurrences->push(['schedule'=>$schedule,'start'=>$start,'date'=>$day->toDateString()]);
            }
        }
        $sorted = $occurrences->sortBy(fn ($row) => $row['start']->timestamp)->unique(fn ($row) => SteamReservationRules::isSteam($row['schedule']->gymClass) ? 'steam:'.$row['date'] : $row['schedule']->id.':'.$row['date'])->values();
        $next = $sorted->take(3);
        $tomorrow = $today->copy()->addDay()->toDateString();
        // Keep tomorrow discoverable even when three or more sessions remain today.
        $firstTomorrow = $sorted->firstWhere('date', $tomorrow);
        if ($firstTomorrow && ! $next->contains('date', $tomorrow)) {
            $next = $next->take(2)->push($firstTomorrow);
        }
        if ($next->isEmpty()) return $next;
        $bookings = ClassBooking::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)->where('branch_id', $member->branch_id)
            ->whereIn('class_schedule_id', $next->pluck('schedule.id')->unique()->all())
            ->whereBetween('booking_date', [$today->toDateString(), $last->toDateString()])
            ->whereIn('status', ['BOOKED','ATTENDED'])
            ->get(['class_schedule_id','booking_date','member_id','status'])
            ->groupBy(fn ($row) => $row->class_schedule_id.':'.$row->booking_date->toDateString());
        return $next->map(function ($row) use ($bookings, $member) {
            $schedule = $row['schedule'];
            $reserved = $bookings->get($schedule->id.':'.$row['date'], collect());
            $row['left'] = max(0, $schedule->gymClass->capacity - $reserved->count());
            $row['booked'] = $reserved->contains(fn ($booking) => (int)$booking->member_id === (int)$member->id && $booking->status === 'BOOKED');
            $type = strtolower((string)$schedule->gymClass->class_type);
            $row['category'] = in_array($type, ['yoga','zumba','steam'], true) ? $type : 'other';
            return $row;
        });
    }
}
