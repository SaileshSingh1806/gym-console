<?php

namespace App\Services;

use App\Models\StaffAttendanceLog;
use App\Models\Trainer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StaffAttendanceService
{
    public const DEDUPE_SECONDS = 120;

    /**
     * Ingest a single staff/trainer punch with 2-minute duplicate-tap filtering.
     *
     * @return array{inserted: bool, duplicate: bool, log: ?StaffAttendanceLog}
     */
    public function ingestPunch(
        int $tenantId,
        string $machineUserId,
        Carbon $punchTime,
        ?string $machineUserName = null,
        ?int $deviceId = null,
        ?int $branchId = null,
        string $source = 'z305_bridge',
        ?array $rawPayload = null
    ): array {
        $machineId = trim($machineUserId);
        if ($machineId === '') {
            return ['inserted' => false, 'duplicate' => false, 'log' => null];
        }

        $windowStart = $punchTime->copy()->subSeconds(self::DEDUPE_SECONDS);
        $windowEnd = $punchTime->copy()->addSeconds(self::DEDUPE_SECONDS);

        $candidates = self::idVariants($machineId);

        $exists = StaffAttendanceLog::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('machine_user_id', $candidates)
            ->whereBetween('punch_time', [$windowStart, $windowEnd])
            ->exists();

        if ($exists) {
            return ['inserted' => false, 'duplicate' => true, 'log' => null];
        }

        [$userId, $trainerId, $resolvedBranchId] = $this->resolveStaffOrTrainer($tenantId, $machineId);

        $log = StaffAttendanceLog::create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId ?? $resolvedBranchId,
            'user_id' => $userId,
            'trainer_id' => $trainerId,
            'device_id' => $deviceId,
            'machine_user_id' => $machineId,
            'machine_user_name' => $machineUserName ? mb_substr(trim($machineUserName), 0, 120) : null,
            'punch_time' => $punchTime->toDateTimeString(),
            'punch_date' => $punchTime->toDateString(),
            'source' => $source,
            'raw_payload' => $rawPayload,
        ]);

        return ['inserted' => true, 'duplicate' => false, 'log' => $log];
    }

    /**
     * Build candidate machine ID variants (raw, unpadded, and 8-digit zero-padded).
     *
     * @return array<int, string>
     */
    public static function idVariants(string $machineUserId): array
    {
        $trimmed = trim($machineUserId);
        if ($trimmed === '') {
            return [];
        }

        $unpadded = ltrim($trimmed, '0');
        if ($unpadded === '') {
            $unpadded = '0';
        }

        $variants = [$trimmed, $unpadded];
        if (ctype_digit($unpadded) && strlen($unpadded) < 8) {
            $variants[] = str_pad($unpadded, 8, '0', STR_PAD_LEFT);
        }

        return array_values(array_unique($variants));
    }

    /**
     * Resolve trainer_id and user_id from Z305 attendance_machine_id.
     *
     * @return array{0: ?int, 1: ?int, 2: ?int}
     */
    public function resolveStaffOrTrainer(int $tenantId, string $machineUserId): array
    {
        $candidates = self::idVariants($machineUserId);
        if (empty($candidates)) {
            return [null, null, null];
        }

        $trainer = Trainer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('attendance_machine_id', $candidates)
            ->first();

        $user = User::where('tenant_id', $tenantId)
            ->whereIn('attendance_machine_id', $candidates)
            ->first();

        if (! $user && $trainer?->user_id) {
            $user = User::where('tenant_id', $tenantId)->find($trainer->user_id);
        }

        return [
            $user?->id,
            $trainer?->id,
            $trainer?->branch_id,
        ];
    }

    /**
     * Map a Z305 machine ID to a Trainer or Staff User and backfill unmapped logs.
     */
    public function mapMachineId(int $tenantId, string $machineUserId, ?int $trainerId = null, ?int $userId = null): int
    {
        $machineId = trim($machineUserId);

        return DB::transaction(function () use ($tenantId, $machineId, $trainerId, $userId): int {
            $resolvedUserId = $userId;
            $resolvedTrainerId = $trainerId;

            if ($trainerId) {
                $trainer = Trainer::withoutGlobalScopes()->where('tenant_id', $tenantId)->findOrFail($trainerId);
                $trainer->update(['attendance_machine_id' => $machineId]);
                if (! $resolvedUserId && $trainer->user_id) {
                    $resolvedUserId = $trainer->user_id;
                }
            }

            if ($resolvedUserId) {
                $user = User::where('tenant_id', $tenantId)->find($resolvedUserId);
                if ($user) {
                    $user->update(['attendance_machine_id' => $machineId]);
                    if (! $resolvedTrainerId) {
                        $linkedTrainer = Trainer::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('user_id', $user->id)
                            ->first();
                        $resolvedTrainerId = $linkedTrainer?->id;
                    }
                }
            }

            $candidates = self::idVariants($machineId);

            return StaffAttendanceLog::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('machine_user_id', $candidates)
                ->update([
                    'user_id' => $resolvedUserId,
                    'trainer_id' => $resolvedTrainerId,
                ]);
        });
    }

    /**
     * Group a single day's chronological punches into Shift 1, Shift 2, ... pairs,
     * automatically pairing overnight night shifts (e.g. 10 PM -> 7 AM next day).
     *
     * @param  Collection<int, StaffAttendanceLog>  $punches
     * @param  Collection<int, StaffAttendanceLog>|null  $prevDayPunches
     * @param  Collection<int, StaffAttendanceLog>|null  $nextDayPunches
     * @return array{
     *   shifts: array<int, array{shift: int, in: Carbon, out: ?Carbon, minutes: int, overnight: bool}>,
     *   total_minutes: int,
     *   formatted_total: string,
     *   punch_count: int,
     *   effective_punches: Collection<int, StaffAttendanceLog>
     * }
     */
    public static function pairDailyShifts(
        Collection $punches,
        ?Collection $prevDayPunches = null,
        ?Collection $nextDayPunches = null,
        bool $isNightShift = false,
        ?string $selectedDate = null
    ): array {
        if ($isNightShift && $selectedDate) {
            $windowStart = Carbon::parse($selectedDate)->setTime(12, 0, 0);
            $windowEnd = Carbon::parse($selectedDate)->addDay()->setTime(11, 59, 59);

            $combined = $punches->merge($nextDayPunches ?? collect());
            $sorted = $combined
                ->filter(function ($log) use ($windowStart, $windowEnd) {
                    $t = Carbon::parse($log->punch_time);

                    return $t->between($windowStart, $windowEnd);
                })
                ->sortBy('punch_time')
                ->values();

            $effectivePunches = $sorted;
            $shifts = [];
            $totalMinutes = 0;

            for ($i = 0; $i < $sorted->count(); $i += 2) {
                $in = Carbon::parse($sorted[$i]->punch_time);
                $out = isset($sorted[$i + 1]) ? Carbon::parse($sorted[$i + 1]->punch_time) : null;
                $overnight = $out ? ($out->toDateString() !== $in->toDateString()) : false;
                $minutes = $out ? max(0, (int) $in->diffInMinutes($out)) : 0;
                $totalMinutes += $minutes;

                $shifts[] = [
                    'shift' => (int) ($i / 2) + 1,
                    'in' => $in,
                    'out' => $out,
                    'minutes' => $minutes,
                    'overnight' => $overnight,
                ];
            }

            $hours = intdiv($totalMinutes, 60);
            $mins = $totalMinutes % 60;

            return [
                'shifts' => $shifts,
                'total_minutes' => $totalMinutes,
                'formatted_total' => sprintf('%dh %02dm', $hours, $mins),
                'punch_count' => $effectivePunches->count(),
                'effective_punches' => $effectivePunches,
            ];
        }

        $sorted = $punches->sortBy('punch_time')->values();

        // If previous day ended with an unpaired evening/night IN punch (>= 18:00),
        // the first early-morning punch today (<= 11:00) is its OUT punch, not today's IN.
        if ($prevDayPunches && $prevDayPunches->isNotEmpty() && $sorted->isNotEmpty()) {
            $prevSorted = $prevDayPunches->sortBy('punch_time')->values();
            if ($prevSorted->count() % 2 === 1) {
                $prevLast = Carbon::parse($prevSorted->last()->punch_time);
                $todayFirst = Carbon::parse($sorted->first()->punch_time);
                if ($prevLast->hour >= 18 && $todayFirst->hour <= 11) {
                    $sorted = $sorted->slice(1)->values();
                }
            }
        }

        $effectivePunches = $sorted->values();
        $shifts = [];
        $totalMinutes = 0;

        for ($i = 0; $i < $sorted->count(); $i += 2) {
            $in = Carbon::parse($sorted[$i]->punch_time);
            $out = isset($sorted[$i + 1]) ? Carbon::parse($sorted[$i + 1]->punch_time) : null;
            $overnight = false;

            // If this is an unpaired evening/night IN punch (>= 18:00), pair with next morning's first punch (<= 11:00).
            if (! $out && $in->hour >= 18 && $nextDayPunches && $nextDayPunches->isNotEmpty()) {
                $nextFirst = $nextDayPunches->sortBy('punch_time')->first();
                if ($nextFirst) {
                    $nextOut = Carbon::parse($nextFirst->punch_time);
                    if ($nextOut->hour <= 11) {
                        $out = $nextOut;
                        $overnight = true;
                    }
                }
            }

            $minutes = $out ? max(0, (int) $in->diffInMinutes($out)) : 0;
            $totalMinutes += $minutes;

            $shifts[] = [
                'shift' => (int) ($i / 2) + 1,
                'in' => $in,
                'out' => $out,
                'minutes' => $minutes,
                'overnight' => $overnight,
            ];
        }

        $hours = intdiv($totalMinutes, 60);
        $mins = $totalMinutes % 60;

        return [
            'shifts' => $shifts,
            'total_minutes' => $totalMinutes,
            'formatted_total' => sprintf('%dh %02dm', $hours, $mins),
            'punch_count' => $effectivePunches->count(),
            'effective_punches' => $effectivePunches,
        ];
    }

    /**
     * Evaluate worked minutes against a configured daily shift-hour target.
     *
     * @return array{
     *   has_target: bool,
     *   target_minutes: int,
     *   formatted_target: ?string,
     *   is_short: bool,
     *   short_minutes: int,
     *   formatted_short: ?string
     * }
     */
    public static function evaluateShiftTarget(int $workedMinutes, ?float $shiftHours, bool $hasActiveShift = false): array
    {
        if (! $shiftHours || $shiftHours <= 0) {
            return [
                'has_target' => false,
                'target_minutes' => 0,
                'formatted_target' => null,
                'is_short' => false,
                'short_minutes' => 0,
                'formatted_short' => null,
            ];
        }

        $targetMinutes = (int) round($shiftHours * 60);
        $isShort = ! $hasActiveShift && $workedMinutes < $targetMinutes;
        $shortMinutes = $isShort ? ($targetMinutes - $workedMinutes) : 0;

        return [
            'has_target' => true,
            'target_minutes' => $targetMinutes,
            'formatted_target' => rtrim(rtrim(number_format($shiftHours, 2, '.', ''), '0'), '.') . 'h',
            'is_short' => $isShort,
            'short_minutes' => $shortMinutes,
            'formatted_short' => $isShort
                ? sprintf('%dh %02dm', intdiv($shortMinutes, 60), $shortMinutes % 60)
                : null,
        ];
    }
}
