<?php

namespace App\Services;

use App\Models\Scopes\BranchScope;
use App\Models\StaffAttendanceLog;
use App\Models\StaffScheduleRequest;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class StaffAttendanceMonthlyReport
{
    public function __construct(protected TrainerAttendanceOverview $overview) {}

    /**
     * Tenant-wide roster: active employees plus former employees with records for the period.
     * Linked trainer/user accounts are represented once, by their trainer profile.
     */
    public function roster(Tenant $tenant, Carbon $month): Collection
    {
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();
        $logs = StaffAttendanceLog::where('tenant_id', $tenant->id)
            ->whereBetween('punch_date', [$start, $month->copy()->endOfMonth()->addDay()->toDateString()])
            ->select(['trainer_id', 'user_id'])->distinct()->get();
        $trainerIds = $logs->pluck('trainer_id')->filter()->unique();
        $userIds = $logs->pluck('user_id')->filter()->merge(
            StaffScheduleRequest::where('tenant_id', $tenant->id)->where('status', 'APPROVED')
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
                ->pluck('user_id')
        )->unique();

        $users = User::withTrashed()->where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin', 'gym_owner'])
            ->whereDoesntHave('memberProfile')->get()->keyBy('id');
        $eligibleUsers = $users->filter(fn (User $user) => $user->isStaff()
            && ((! $user->trashed() && $user->status === 'ACTIVE') || $userIds->contains($user->id)));

        $trainers = Trainer::withoutGlobalScope(BranchScope::class)->withTrashed()
            ->where('tenant_id', $tenant->id)->get()
            ->filter(fn (Trainer $trainer) => (! $trainer->trashed() && $trainer->status === 'ACTIVE')
                || $trainerIds->contains($trainer->id) || (! $trainer->trashed() && $trainer->user_id && $eligibleUsers->has($trainer->user_id)));

        $linked = $trainers->pluck('user_id')->filter();
        $rows = collect($trainers->map(fn (Trainer $trainer) => [
            'key' => 'trainer:'.$trainer->id,
            'name' => $trainer->full_name,
            'role' => 'Trainer',
            'trainer' => $trainer,
            'user' => $users->get($trainer->user_id),
        ])->values()->all());

        foreach ($eligibleUsers as $user) {
            if (! $linked->contains($user->id)) {
                $rows->push([
                    'key' => 'user:'.$user->id,
                    'name' => $user->name,
                    'role' => ucwords(str_replace('_', ' ', $user->role)),
                    'trainer' => null,
                    'user' => $user,
                ]);
            }
        }

        return $rows->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Build the same working-hour calculation used by the trainer app.
     * Gross shortfall and overtime remain visible separately from their net balance.
     */
    public function person(Tenant $tenant, ?Trainer $trainer, ?User $user, Carbon $month): array
    {
        $trainer = $trainer && (int) $trainer->tenant_id === (int) $tenant->id ? $trainer : null;
        $user = $user && (int) $user->tenant_id === (int) $tenant->id ? $user : null;
        if ($user && ! $trainer) {
            $trainer = Trainer::withoutGlobalScope(BranchScope::class)
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
        }
        if ($trainer && $user && (int) $trainer->user_id !== (int) $user->id) {
            $user = null;
        }

        $overview = $this->overview->build($tenant, $trainer, $user, $month);
        $workDate = $overview['today']['date'];
        $joined = $trainer?->joining_date?->toDateString();
        $days = $overview['days']->filter(fn ($day) => $day['date'] <= $workDate
            && (! $joined || $day['date'] >= $joined))->values();
        $grossShort = (int) $days->sum('short_minutes');
        $grossExtra = (int) $days->sum('extra_minutes');
        $net = $grossExtra - $grossShort;
        $leaves = $days->where('approved_leave', true)->where('weekly_off', false);
        $hasTarget = $overview['summary']['shift_target'] !== null;
        $format = fn (int $minutes) => TrainerAttendanceOverview::formatMinutes($minutes);
        $offWork = (int) $days->filter(fn ($day) => $day['weekly_off']
            || ($day['approved_leave'] && $day['leave_kind'] !== 'HALF_DAY'))->sum('worked_minutes');
        $missingOut = $days->where('status', 'Missing check-out')->count();
        $noPunch = $days->filter(fn ($day) => $day['status'] === 'No punch recorded' && $day['date'] < $workDate)->count();
        $ongoing = $days->where('status', 'In progress')->count();

        return [
            'days' => $days,
            'summary' => [
                'has_target' => $hasTarget,
                'shift_target' => $overview['summary']['shift_target'],
                'present_days' => $days->where('punch_count', '>', 0)->count(),
                'worked' => $format((int) $days->sum('worked_minutes')),
                'required' => $hasTarget ? $format((int) $days->sum('required_minutes')) : null,
                'short' => $hasTarget ? $format($grossShort) : null,
                'overtime' => $hasTarget ? $format($grossExtra) : null,
                'net_short' => $hasTarget ? $format(max(0, -$net)) : null,
                'net_overtime' => $hasTarget ? $format(max(0, $net)) : null,
                'net_minutes' => $hasTarget ? $net : null,
                'short_days' => $days->where('short_minutes', '>', 0)->count(),
                'paid_leaves' => $leaves->where('leave_kind', 'PAID')->count(),
                'unpaid_leaves' => $leaves->filter(fn ($day) => ! in_array($day['leave_kind'], ['PAID', 'HALF_DAY'], true))->count(),
                'half_days' => $leaves->where('leave_kind', 'HALF_DAY')->count(),
                'weekly_offs' => $days->where('weekly_off', true)->count(),
                'missing_out' => $missingOut,
                'no_punch' => $noPunch,
                'missing_days' => $missingOut + $noPunch,
                'in_progress' => $ongoing,
                'off_work' => $format($offWork),
                'period_through' => $days->last()['date'] ?? null,
            ],
        ];
    }
}
