<?php

namespace App\Services;

use App\Models\StaffAttendanceLog;
use App\Models\StaffScheduleRequest;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use Carbon\Carbon;

class TrainerAttendanceOverview
{
    public static function formatMinutes(int $minutes): string
    {
        return sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60);
    }

    public function build(Tenant $tenant, ?Trainer $trainer, ?User $user, Carbon $month): array
    {
        $trainer = $trainer && (int) $trainer->tenant_id === (int) $tenant->id ? $trainer : null;
        $user = $user && (int) $user->tenant_id === (int) $tenant->id ? $user : null;
        if ($trainer && $user && (int) $trainer->user_id !== (int) $user->id) {
            $user = null;
        }
        $now = now();
        $night = (bool) ($trainer?->is_night_shift ?? $user?->is_night_shift ?? false);
        $workDate = $night && $now->hour < 12 ? $now->copy()->subDay() : $now->copy();
        $today = $workDate->toDateString();
        $hours = (float) ($trainer?->shift_hours ?? $user?->shift_hours ?? 0);
        $target = max(0, (int) round($hours * 60));
        $variants = StaffAttendanceService::idVariants((string) ($trainer?->attendance_machine_id ?? $user?->attendance_machine_id ?? ''));
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $logs = StaffAttendanceLog::where('tenant_id', $tenant->id)
            ->where(fn ($q) => $q->whereBetween('punch_date', [$start->copy()->subDay()->toDateString(), $end->copy()->addDay()->toDateString()])->orWhereBetween('punch_date', [$now->copy()->subDays(2)->toDateString(), $now->copy()->addDay()->toDateString()]))
            ->where('punch_time', '<=', $now)
            ->where(function ($q) use ($trainer, $user, $variants) {
                $q->whereRaw('1 = 0');
                if ($trainer) $q->orWhere('trainer_id', $trainer->id);
                if ($user) $q->orWhere(fn ($s) => $s->where('user_id', $user->id)->whereNull('trainer_id'));
                if ($trainer && $variants) {
                    // Only unmapped logs from the trainer's branch may use machine-ID fallback.
                    $q->orWhere(fn ($s) => $s->whereNull('trainer_id')->whereNull('user_id')
                        ->where('branch_id', $trainer->branch_id)->whereIn('machine_user_id', $variants));
                }
            })->orderBy('punch_time')->get()->groupBy(fn ($log) => $log->punch_date->toDateString());
        $scheduleFor = function (Carbon $date) use ($user, $tenant) {
            if (! $user) return ['offs' => [], 'leaves' => collect()];
            $schedule = app(PayrollService::class)->monthlySchedule($user, $date->month, $date->year);
            $leaves = StaffScheduleRequest::where('tenant_id', $tenant->id)->where('user_id', $user->id)
                ->where('status', 'APPROVED')->where('type', 'LEAVE')
                ->whereDate('start_date', '<=', $date->copy()->endOfMonth()->toDateString())
                ->whereDate('end_date', '>=', $date->copy()->startOfMonth()->toDateString())->get();
            return ['offs' => $schedule['weekly_off_dates'], 'leaves' => $leaves];
        };
        $schedule = $scheduleFor($start);
        $buildDay = function (Carbon $date, array $schedule) use ($logs, $night, $target, $hours, $now, $today) {
            $key = $date->toDateString();
            $future = $key > $today;
            $paired = StaffAttendanceService::pairDailyShifts(
                $logs->get($key, collect()),
                $night ? $logs->get($date->copy()->subDay()->toDateString(), collect()) : null,
                $night ? $logs->get($date->copy()->addDay()->toDateString(), collect()) : null,
                $night, $key
            );
            $worked = (int) $paired['total_minutes'];
            $shifts = collect($paired['shifts']);
            $open = $shifts->contains(fn ($s) => empty($s['out']));
            $windowOpen = $night ? $now->lt($date->copy()->addDay()->setTime(12, 0)) : $key === $today;
            $active = $open && $windowOpen && !$future;
            $off = in_array($date->day, $schedule['offs'], true);
            $leave = $schedule['leaves']->first(fn ($l) => $l->start_date->toDateString() <= $key && $l->end_date->toDateString() >= $key);
            $required = ($off || ($leave && $leave->leave_kind !== 'HALF_DAY')) ? 0 : ($leave ? (int) round($target / 2) : $target);
            $eval = StaffAttendanceService::evaluateShiftTarget($worked, $required / 60, $active);
            $remaining = max(0, $required - $worked);
            $status = match (true) {
                $future => 'Upcoming',
                $active => 'In progress',
                $open => 'Missing check-out',
                $off => 'Weekly off',
                (bool) $leave && $leave->leave_kind !== 'HALF_DAY' => 'Approved leave',
                $paired['punch_count'] === 0 => 'No punch recorded',
                $required > 0 && $remaining > 0 => 'Short shift',
                $required > 0 => 'Shift completed',
                default => 'Checked out',
            };
            // A missing punch is not proof of absence. Do not count it as a confirmed short shift.
            $short = $status === 'Short shift' ? $remaining : 0;
            return [
                'date' => $key, 'day' => $date->day, 'label' => $date->format('D, d M'),
                'shifts' => $paired['shifts'], 'punch_count' => $paired['punch_count'],
                'worked_minutes' => $worked, 'required_minutes' => $future ? 0 : $required,
                'remaining_minutes' => $remaining, 'short_minutes' => $short,
                'extra_minutes' => $required > 0 && ! $open ? max(0, $worked - $required) : 0,
                'formatted_total' => self::formatMinutes($worked), 'formatted_required' => self::formatMinutes($required),
                'formatted_remaining' => self::formatMinutes($remaining), 'status' => $status,
                'has_active_shift' => $active, 'target_eval' => $eval,
                'first_in' => $shifts->first()['in'] ?? null,
                'last_out' => $shifts->filter(fn ($s) => !empty($s['out']))->last()['out'] ?? null,
                'weekly_off' => $off, 'approved_leave' => (bool) $leave,
                'leave_kind' => $leave?->leave_kind,
            ];
        };
        $days = collect();
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $days->push($buildDay($date->copy(), $schedule));
        }
        // Before noon, an overnight shift belongs to the previous work date.
        $todayDay = $buildDay($workDate, $workDate->isSameMonth($start) ? $schedule : $scheduleFor($workDate));
        $elapsed = $days->filter(fn ($d) => $d['date'] <= $today);
        // Net only confirmed completed shift variances; missing punches and open shifts are not confirmed deficits.
        $netMinutes = (int) $elapsed->sum('extra_minutes') - (int) $elapsed->sum('short_minutes');
        return ['days' => $days, 'today' => $todayDay, 'summary' => [
            'present_days' => $elapsed->where('punch_count', '>', 0)->count(),
            'total_formatted' => self::formatMinutes((int) $elapsed->sum('worked_minutes')),
            'required_formatted' => $target ? self::formatMinutes((int) $elapsed->sum('required_minutes')) : null,
            'short_formatted' => self::formatMinutes(max(0, -$netMinutes)),
            'extra_formatted' => self::formatMinutes(max(0, $netMinutes)),
            'short_days' => $elapsed->where('short_minutes', '>', 0)->count(),
            'weekly_offs' => $elapsed->where('weekly_off', true)->count(),
            'leave_days' => $elapsed->where('approved_leave', true)->where('weekly_off', false)->count(),
            'missing_days' => $elapsed->filter(fn ($d) => $d['status'] === 'Missing check-out' || ($d['status'] === 'No punch recorded' && $d['date'] < $today))->count(),
            'is_night_shift' => $night, 'shift_target' => $target ? self::formatMinutes($target) : null,
            'today_status' => $todayDay['status'],
        ]];
    }
}
