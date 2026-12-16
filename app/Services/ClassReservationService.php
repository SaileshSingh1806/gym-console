<?php
namespace App\Services;

use App\Models\ClassBooking;
use App\Models\ClassSchedule;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Scopes\BranchScope;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class ClassReservationService
{
    // Call inside a transaction. All writers take class then schedule locks.
    public static function lock(ClassSchedule $schedule): array
    {
        $class = GymClass::withoutGlobalScope(BranchScope::class)->where('tenant_id', $schedule->tenant_id)
            ->where('branch_id', $schedule->branch_id)->lockForUpdate()->findOrFail($schedule->gym_class_id);
        $locked = ClassSchedule::withoutGlobalScope(BranchScope::class)->where('tenant_id', $class->tenant_id)
            ->where('branch_id', $class->branch_id)->where('gym_class_id', $class->id)->lockForUpdate()->findOrFail($schedule->id);
        return [$class, $locked];
    }
    public static function bookings(ClassSchedule $schedule)
    {
        return ClassBooking::withoutGlobalScope(BranchScope::class)->where('tenant_id', $schedule->tenant_id)
            ->where('branch_id', $schedule->branch_id)->where('class_schedule_id', $schedule->id);
    }
    public static function check(GymClass $class, ClassSchedule $schedule, string $date, string $status, ?ClassBooking $existing, ?Member $member = null): void
    {
        if (!in_array($status, ['BOOKED','ATTENDED'], true) || ($existing && in_array($existing->status, ['BOOKED','ATTENDED'], true))) return;
        if (!$class->is_active || $class->status !== 'ACTIVE' || !$schedule->is_active)
            throw ValidationException::withMessages(['session'=>'This session is inactive.']);
        if ($class->isOffOn($date) || $schedule->steam_blocked_date?->toDateString() === $date) {
            throw ValidationException::withMessages(['session' => 'This session is marked OFF (Maintenance) on this date.']);
        }
        if (SteamReservationRules::isSteam($class)) {
            abort_unless($member && (int) $member->tenant_id === (int) $schedule->tenant_id && (int) $member->branch_id === (int) $schedule->branch_id, 403);
            $timezone = $class->tenant?->timezone ?: config('app.timezone');
            $day = Carbon::parse($date, $timezone)->startOfDay();
            if ($schedule->day_of_week !== strtolower($day->format('l'))) {
                throw ValidationException::withMessages(['session' => 'This Steam slot is not scheduled on this day.']);
            }
            $reason = $status === 'BOOKED'
                ? SteamReservationRules::bookingMessage($class, $schedule, $member, $day, Carbon::now($timezone))
                : SteamReservationRules::accessMessage($schedule, $member, $date);
            if ($reason) {
                throw ValidationException::withMessages(['session' => $reason]);
            }
            if (SteamReservationRules::usedToday($member, $date, $existing?->id, true)) {
                throw ValidationException::withMessages(['session' => 'Only one Steam reservation is allowed per day.']);
            }
        }
        $count = self::bookings($schedule)->whereDate('booking_date', $date)->whereIn('status',['BOOKED','ATTENDED'])->lockForUpdate()->get(['id'])->count();
        if ($count >= $class->capacity) throw ValidationException::withMessages(['session'=>'This session is full.']);
    }
    public static function reserve(GymClass $class, ClassSchedule $schedule, Member $member, string $date, string $status='BOOKED'): ClassBooking
    {
        abort_unless((int)$member->tenant_id === (int)$schedule->tenant_id && (int)$member->branch_id === (int)$schedule->branch_id,403);
        $existing = self::bookings($schedule)->whereDate('booking_date',$date)->where('member_id',$member->id)->lockForUpdate()->first();
        self::check($class,$schedule,$date,$status,$existing,$member);
        if ($existing) { $existing->update(['status'=>$status]); return $existing; }
        return ClassBooking::create(['tenant_id'=>$schedule->tenant_id,'branch_id'=>$schedule->branch_id,'class_schedule_id'=>$schedule->id,'member_id'=>$member->id,'booking_date'=>$date,'status'=>$status]);
    }
}
