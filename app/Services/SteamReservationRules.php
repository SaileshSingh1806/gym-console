<?php

namespace App\Services;

use App\Models\ClassBooking;
use App\Models\ClassSchedule;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Scopes\BranchScope;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class SteamReservationRules
{
    public static function isSteam(GymClass $class): bool
    {
        return strtolower((string) $class->class_type) === 'steam';
    }

    public static function accessMessage(ClassSchedule $schedule, Member $member, string $date): ?string
    {
        $access = $schedule->steam_access ?? 'all';
        if ($access !== 'all' && strtolower(trim((string) $member->gender)) !== $access) {
            return ucfirst($access).' members only.';
        }
        if ($schedule->steam_blocked_date?->toDateString() === $date) {
            return 'Unavailable · Maintenance';
        }

        return null;
    }

    public static function bookingMessage(GymClass $class, ClassSchedule $schedule, Member $member, Carbon $date, Carbon $now): ?string
    {
        if ($reason = self::accessMessage($schedule, $member, $date->toDateString())) {
            return $reason;
        }
        $starts = $date->copy()->setTimeFromTimeString($schedule->start_time);
        if ($class->steam_advance_hours !== null && $starts->gt($now->copy()->addHours($class->steam_advance_hours))) {
            return 'Booking opens '.$class->steam_advance_hours.' hours before start.';
        }

        return null;
    }

    public static function usedToday(Member $member, string $date, ?int $exceptBookingId = null, bool $lock = false): bool
    {
        $query = ClassBooking::withoutGlobalScope(BranchScope::class)
            ->where('class_bookings.tenant_id', $member->tenant_id)
            ->where('class_bookings.branch_id', $member->branch_id)
            ->where('member_id', $member->id)
            ->whereDate('booking_date', $date)
            ->whereIn('status', ['BOOKED', 'ATTENDED', 'NO_SHOW'])
            ->whereHas('schedule', fn ($q) => $q->withoutGlobalScope(BranchScope::class)
                ->where('class_schedules.tenant_id', $member->tenant_id)
                ->where('class_schedules.branch_id', $member->branch_id)
                ->whereHas('gymClass', fn ($q) => $q->withoutGlobalScope(BranchScope::class)
                    ->where('gym_classes.tenant_id', $member->tenant_id)
                    ->where('gym_classes.branch_id', $member->branch_id)
                    ->whereRaw('LOWER(class_type) = ?', ['steam'])));
        if ($exceptBookingId !== null) {
            $query->where('class_bookings.id', '!=', $exceptBookingId);
        }

        return $lock ? $query->lockForUpdate()->get(['class_bookings.id'])->isNotEmpty() : $query->exists();
    }

    public static function validateSettings(array $validated, array $schedules): void
    {
        if (strtolower((string) $validated['class_type']) !== 'steam') {
            return;
        }
        if (empty($validated['capacity'])) {
            throw ValidationException::withMessages(['capacity' => 'Set the maximum members per Steam slot.']);
        }
        if ((int) ($validated['duration_minutes'] ?? 60) !== 60) {
            throw ValidationException::withMessages(['duration_minutes' => 'Steam slots must be one hour.']);
        }
        $seen = [];
        foreach ($schedules as $row) {
            if (empty($row['day_of_week']) && empty($row['start_time'])) {
                continue;
            }
            $start = $row['start_time'] ?? '';
            $end = $row['end_time'] ?? '';
            if (! preg_match('/^(?:[01][0-9]|2[0-2]):00(?::00)?$/', $start)
                || ! preg_match('/^(?:[01][0-9]|2[0-3]):00(?::00)?$/', $end)
                || (int) substr($end, 0, 2) !== (int) substr($start, 0, 2) + 1
                || empty($row['day_of_week'])
                || ! in_array($row['steam_access'] ?? null, ['all', 'male', 'female'], true)) {
                throw ValidationException::withMessages(['session' => 'Steam requires a full hourly slot, weekday and member access rule.']);
            }
            $key = $row['day_of_week'].':'.substr($start, 0, 5);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['session' => 'Duplicate Steam time slots are not allowed.']);
            }
            $seen[$key] = true;
        }
    }
}
