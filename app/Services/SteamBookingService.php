<?php

namespace App\Services;

use App\Models\Member;
use App\Models\SteamBooking;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SteamBookingService
{
    /**
     * Steam slot scheduling is enabled exclusively for Armour Gym.
     */
    public static function isEnabledForTenant(?Tenant $tenant): bool
    {
        if (! $tenant) {
            return false;
        }

        if (! empty($tenant->settings['steam_booking_enabled'])) {
            return true;
        }

        return (int) $tenant->id === 168
            || str_contains(strtolower((string) $tenant->slug), 'armour');
    }

    /**
     * Allowed gender on a given date: Sunday = female, Wednesday & Friday = male.
     */
    public static function allowedGenderForDate(Carbon $date): ?string
    {
        return match ($date->dayOfWeek) {
            Carbon::SUNDAY => 'female',
            Carbon::WEDNESDAY, Carbon::FRIDAY => 'male',
            default => null,
        };
    }

    /**
     * Normalize stored member gender ('M', 'Male', 'female', etc.) to 'male' or 'female'.
     */
    public static function normalizeGender(?string $gender): ?string
    {
        $g = strtolower(trim((string) $gender));
        if (in_array($g, ['male', 'm'], true)) {
            return 'male';
        }
        if (in_array($g, ['female', 'f'], true)) {
            return 'female';
        }

        return null;
    }

    /**
     * Hourly Steam slots: Morning 8 AM - 12 PM, Evening 5 PM - 10 PM.
     *
     * @return array<int, array{hour: int, label: string, session: string}>
     */
    public static function slots(): array
    {
        return [
            8  => ['hour' => 8,  'label' => '08:00 AM – 09:00 AM', 'session' => 'Morning'],
            9  => ['hour' => 9,  'label' => '09:00 AM – 10:00 AM', 'session' => 'Morning'],
            10 => ['hour' => 10, 'label' => '10:00 AM – 11:00 AM', 'session' => 'Morning'],
            11 => ['hour' => 11, 'label' => '11:00 AM – 12:00 PM', 'session' => 'Morning'],
            17 => ['hour' => 17, 'label' => '05:00 PM – 06:00 PM', 'session' => 'Evening'],
            18 => ['hour' => 18, 'label' => '06:00 PM – 07:00 PM', 'session' => 'Evening'],
            19 => ['hour' => 19, 'label' => '07:00 PM – 08:00 PM', 'session' => 'Evening'],
            20 => ['hour' => 20, 'label' => '08:00 PM – 09:00 PM', 'session' => 'Evening'],
            21 => ['hour' => 21, 'label' => '09:00 PM – 10:00 PM', 'session' => 'Evening'],
        ];
    }

    public static function maxPerSlot(Tenant $tenant): int
    {
        $cap = (int) ($tenant->settings['steam_slot_capacity'] ?? 4);

        return max(1, min(20, $cap));
    }

    /**
     * Build slot availability for a given date.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDaySlots(Tenant $tenant, Carbon $date, ?int $memberId = null): array
    {
        $dateStr = $date->toDateString();
        $capacity = self::maxPerSlot($tenant);
        $now = now();

        $activeBookings = SteamBooking::where('tenant_id', $tenant->id)
            ->whereDate('booking_date', $dateStr)
            ->whereIn('status', ['BOOKED', 'ATTENDED'])
            ->get();

        $countsByHour = $activeBookings->groupBy('slot_hour')->map->count();
        $memberBooking = $memberId
            ? $activeBookings->firstWhere('member_id', $memberId)
            : null;

        $result = [];
        foreach (self::slots() as $hour => $meta) {
            $bookedCount = (int) $countsByHour->get($hour, 0);
            $slotEnd = $date->copy()->setTime($hour + 1, 0, 0);
            $isPast = $slotEnd->lte($now);
            $spotsLeft = max(0, $capacity - $bookedCount);

            $result[] = [
                'hour' => $hour,
                'label' => $meta['label'],
                'session' => $meta['session'],
                'capacity' => $capacity,
                'booked_count' => $bookedCount,
                'spots_left' => $spotsLeft,
                'is_past' => $isPast,
                'is_mine' => $memberBooking && (int) $memberBooking->slot_hour === $hour,
                'my_booking_id' => ($memberBooking && (int) $memberBooking->slot_hour === $hour) ? $memberBooking->id : null,
            ];
        }

        return $result;
    }

    /**
     * Book an hourly Steam slot for a member (1 booking per day, gender-restricted by day).
     */
    public function bookSlot(Tenant $tenant, Member $member, string $dateStr, int $slotHour): SteamBooking
    {
        if (! self::isEnabledForTenant($tenant)) {
            throw ValidationException::withMessages(['slot' => 'Steam booking is not enabled for this gym.']);
        }

        if ($member->status !== 'ACTIVE') {
            throw ValidationException::withMessages(['slot' => 'Only active members can book a Steam slot.']);
        }

        $date = Carbon::parse($dateStr)->startOfDay();
        if ($date->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['slot' => 'Cannot book a Steam slot for a past date.']);
        }

        $allowedGender = self::allowedGenderForDate($date);
        if (! $allowedGender) {
            throw ValidationException::withMessages(['slot' => 'Steam is only open on Sunday (Female) and Wednesday & Friday (Male).']);
        }

        $memberGender = self::normalizeGender($member->gender);
        if (! $memberGender) {
            throw ValidationException::withMessages(['slot' => 'Your gender is not set on your profile. Please ask reception to update it before booking Steam.']);
        }
        if ($memberGender !== $allowedGender) {
            $dayName = $date->format('l');
            $allowedLabel = ucfirst($allowedGender);
            throw ValidationException::withMessages(['slot' => "{$dayName} Steam slots are reserved for {$allowedLabel} members only."]);
        }

        $slots = self::slots();
        if (! isset($slots[$slotHour])) {
            throw ValidationException::withMessages(['slot' => 'Invalid Steam hour selected.']);
        }

        $slotEnd = $date->copy()->setTime($slotHour + 1, 0, 0);
        if ($slotEnd->lte(now())) {
            throw ValidationException::withMessages(['slot' => 'This Steam slot has already ended.']);
        }

        $capacity = self::maxPerSlot($tenant);

        return DB::transaction(function () use ($tenant, $member, $dateStr, $slotHour, $capacity): SteamBooking {
            $existingDay = SteamBooking::where('tenant_id', $tenant->id)
                ->whereDate('booking_date', $dateStr)
                ->whereIn('status', ['BOOKED', 'ATTENDED'])
                ->lockForUpdate()
                ->get();

            $alreadyMine = $existingDay->firstWhere('member_id', $member->id);
            if ($alreadyMine) {
                throw ValidationException::withMessages(['slot' => 'You already have a Steam booking for this day (limit: 1 per day).']);
            }

            $slotCount = $existingDay->where('slot_hour', $slotHour)->count();
            if ($slotCount >= $capacity) {
                throw ValidationException::withMessages(['slot' => 'This hourly Steam slot is full. Please choose another hour.']);
            }

            return SteamBooking::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $member->branch_id,
                'member_id' => $member->id,
                'booking_date' => $dateStr,
                'slot_hour' => $slotHour,
                'status' => 'BOOKED',
            ]);
        });
    }

    /**
     * Upcoming Steam days in the next $daysAhead days.
     *
     * @return Collection<int, array{date: string, label: string, day_name: string, allowed_gender: string}>
     */
    public function upcomingSteamDays(int $daysAhead = 14): Collection
    {
        $days = collect();
        $today = now()->startOfDay();
        for ($i = 0; $i < $daysAhead; $i++) {
            $d = $today->copy()->addDays($i);
            $gender = self::allowedGenderForDate($d);
            if ($gender) {
                $days->push([
                    'date' => $d->toDateString(),
                    'label' => $i === 0 ? 'Today (' . $d->format('d M') . ')' : $d->format('D, d M'),
                    'day_name' => $d->format('l'),
                    'allowed_gender' => $gender,
                ]);
            }
        }

        return $days;
    }
}
