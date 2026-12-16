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

    public const MINIMUM_SHIFT_BREAK_SECONDS = 2 * 60 * 60;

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
     * Derive shifts from chronological punches, extending OUT within a two-hour break.
     * Night shifts retain the existing noon-to-noon work date.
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
        } else {
            $sorted = $punches->sortBy('punch_time')->values();

            // Legacy callers may supply adjacent days without a noon-to-noon work date.
            // Consume the previous evening's overnight OUT punches only once.
            if ($prevDayPunches && $prevDayPunches->isNotEmpty()) {
                $previousShifts = self::buildShifts($prevDayPunches->sortBy('punch_time')->values());
                $overnightPunches = self::overnightCheckoutPunches($previousShifts, $sorted);
                $sorted = $sorted->slice($overnightPunches->count())->values();
            }

            if ($nextDayPunches && $nextDayPunches->isNotEmpty()) {
                $overnightPunches = self::overnightCheckoutPunches(
                    self::buildShifts($sorted),
                    $nextDayPunches->sortBy('punch_time')->values()
                );
                $sorted = $sorted->concat($overnightPunches)->values();
            }
        }

        $shifts = self::buildShifts($sorted);
        $totalMinutes = array_sum(array_column($shifts, 'minutes'));

        return [
            'shifts' => $shifts,
            'total_minutes' => $totalMinutes,
            'formatted_total' => sprintf('%dh %02dm', intdiv($totalMinutes, 60), $totalMinutes % 60),
            'punch_count' => $sorted->count(),
            'effective_punches' => $sorted,
        ];
    }

    /**
     * A punch less than two hours after a completed shift extends its OUT.
     * At exactly two hours or later, it starts a new shift. Raw punches
     * remain untouched; only the derived shift boundaries are updated.
     *
     * @param  Collection<int, StaffAttendanceLog>  $sorted
     * @return array<int, array{shift: int, in: Carbon, out: ?Carbon, minutes: int, overnight: bool}>
     */
    private static function buildShifts(Collection $sorted): array
    {
        $shifts = [];

        foreach ($sorted as $log) {
            $punch = Carbon::parse($log->punch_time);
            $lastIndex = count($shifts) - 1;
            $last = $shifts[$lastIndex] ?? null;

            if ($last === null || ($last['out'] !== null && $punch->getTimestamp() - $last['out']->getTimestamp() >= self::MINIMUM_SHIFT_BREAK_SECONDS)) {
                $shifts[] = [
                    'shift' => count($shifts) + 1,
                    'in' => $punch,
                    'out' => null,
                    'minutes' => 0,
                    'overnight' => false,
                ];

                continue;
            }

            $shifts[$lastIndex]['out'] = $punch;
            $shifts[$lastIndex]['minutes'] = max(0, (int) $last['in']->diffInMinutes($punch));
            $shifts[$lastIndex]['overnight'] = $last['in']->toDateString() !== $punch->toDateString();
        }

        return $shifts;
    }

    /**
     * Find early-morning checkout punches for an unclosed evening shift.
     *
     * @param  array<int, array{shift: int, in: Carbon, out: ?Carbon, minutes: int, overnight: bool}>  $shifts
     * @param  Collection<int, StaffAttendanceLog>  $nextPunches
     * @return Collection<int, StaffAttendanceLog>
     */
    private static function overnightCheckoutPunches(array $shifts, Collection $nextPunches): Collection
    {
        $last = $shifts[count($shifts) - 1] ?? null;
        if ($last === null || $last['out'] !== null || $last['in']->hour < 18) {
            return collect();
        }

        $checkoutPunches = collect();
        $previousOut = null;
        foreach ($nextPunches as $log) {
            $punch = Carbon::parse($log->punch_time);
            if ($punch->hour > 11 || ($previousOut !== null && $punch->getTimestamp() - $previousOut->getTimestamp() >= self::MINIMUM_SHIFT_BREAK_SECONDS)) {
                break;
            }

            $checkoutPunches->push($log);
            $previousOut = $punch;
        }

        return $checkoutPunches;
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
