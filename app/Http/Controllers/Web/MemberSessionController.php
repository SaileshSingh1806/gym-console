<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ClassBooking;
use App\Models\ClassSchedule;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Scopes\BranchScope;
use App\Services\TenantContext;
use App\Services\ClassReservationService;
use App\Services\SteamReservationRules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MemberSessionController extends Controller
{
    private function member(Request $request): Member
    {
        $user = $request->user();
        $tenant = TenantContext::getTenant();
        abort_unless($tenant && $user->isMember() && (int) $user->tenant_id === (int) $tenant->id
            && strtoupper((string) $user->status) === 'ACTIVE', 403);
        $member = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)->firstOrFail();
        abort_unless($member->isMembershipActive(), 403);
        return $member;
    }

    private function schedules(Member $member)
    {
        return ClassSchedule::withoutGlobalScope(BranchScope::class)->where('tenant_id', $member->tenant_id)
            ->where('branch_id', $member->branch_id);
    }

    private function bookings(Member $member)
    {
        return ClassBooking::withoutGlobalScope(BranchScope::class)->where('tenant_id', $member->tenant_id)
            ->where('branch_id', $member->branch_id);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['session' => $message]);
    }

    private function date(string $date): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $date, TenantContext::getTenant()->timezone ?: config('app.timezone'));
    }

    private function today(): Carbon
    {
        return Carbon::today(TenantContext::getTenant()->timezone ?: config('app.timezone'));
    }

    public function index(Request $request)
    {
        $member = $this->member($request);
        $data = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'period' => 'nullable|in:today,tomorrow,upcoming',
            'category' => 'nullable|in:all,zumba,yoga,steam,other',
            'view' => 'nullable|in:discover,bookings',
        ]);
        $today = $this->today();
        $tomorrow = $today->copy()->addDay();
        $lastDate = $today->copy()->addDays(13);
        $date = $this->date($data['date'] ?? $today->toDateString());
        if ($date->lt($today) || $date->gt($lastDate)) {
            $date = $today->copy();
        }
        $period = $data['period'] ?? ($date->isSameDay($today) ? 'today' : ($date->isSameDay($tomorrow) ? 'tomorrow' : 'upcoming'));
        $rangeView = $period === 'upcoming' && isset($data['period']);
        if (isset($data['period'])) {
            $date = $today->copy()->addDays(match ($period) {
                'tomorrow' => 1,
                'upcoming' => 2,
                default => 0,
            });
        }
        $endDate = $rangeView ? $lastDate : $date;
        $category = $data['category'] ?? 'all';
        $sessionView = $data['view'] ?? 'discover';
        $now = Carbon::now($today->timezone);
        $dayGroups = collect();
        $history = null;

        if ($sessionView === 'discover') {
            $schedules = $this->schedules($member)->where('class_schedules.is_active', true)
                ->when(! $rangeView, fn ($query) => $query->where('day_of_week', strtolower($date->format('l'))))
                ->whereHas('gymClass', fn ($q) => $q->withoutGlobalScope(BranchScope::class)->where('gym_classes.tenant_id', $member->tenant_id)->where('gym_classes.branch_id', $member->branch_id)->where('gym_classes.is_active', true)->where('gym_classes.status', 'ACTIVE'))
                ->with(['gymClass' => fn ($q) => $q->withoutGlobalScope(BranchScope::class)->where('gym_classes.tenant_id', $member->tenant_id)->where('gym_classes.branch_id', $member->branch_id)->with('instructor'), 'trainer'])
                ->orderBy('start_time')->orderBy('id')->get()
                ->filter(function ($schedule) use ($category) {
                    if (! $schedule->gymClass) {
                        return false;
                    }
                    $type = strtolower((string) $schedule->gymClass->class_type);

                    return $category === 'all' || ($category === 'other' ? ! in_array($type, ['zumba', 'yoga', 'steam']) : $type === $category);
                });
            $scheduleIds = $schedules->pluck('id');
            $rangeBookings = $this->bookings($member)
                ->whereIn('class_schedule_id', $scheduleIds)
                ->whereBetween('booking_date', [$date->toDateString(), $endDate->toDateString()]);
            $reservedByDate = (clone $rangeBookings)
                ->whereIn('status', ['BOOKED', 'ATTENDED'])
                ->select('class_schedule_id', 'booking_date')
                ->selectRaw('COUNT(*) AS reserved_count')
                ->groupBy('class_schedule_id', 'booking_date')->get()
                ->keyBy(fn ($row) => $row->booking_date->toDateString().':'.$row->class_schedule_id);
            $mineByDate = (clone $rangeBookings)->where('member_id', $member->id)->get()
                ->groupBy(fn ($booking) => $booking->booking_date->toDateString());
            $schedulesByWeekday = $schedules->groupBy('day_of_week');

            for ($day = $date->copy(); $day->lte($endDate); $day->addDay()) {
                $dateKey = $day->toDateString();
                $daySchedules = $schedulesByWeekday->get(strtolower($day->format('l')), collect())
                    ->reject(fn ($schedule) => $schedule->gymClass->isOffOn($dateKey) || $schedule->steam_blocked_date?->toDateString() === $dateKey)
                    ->map(function ($schedule) use ($reservedByDate, $dateKey) {
                        $occurrence = clone $schedule;
                        $occurrence->reserved_count = (int) ($reservedByDate->get($dateKey.':'.$schedule->id)?->reserved_count ?? 0);

                        return $occurrence;
                    });
                if ($rangeView && $daySchedules->isEmpty()) {
                    continue;
                }
                $steamSlots = $daySchedules->filter(fn ($schedule) => SteamReservationRules::isSteam($schedule->gymClass));
                $showSteamSlots = $category === 'steam' && ! $rangeView;
                $steamRestrictions = collect();
                if ($showSteamSlots && $steamSlots->isNotEmpty()) {
                    $steamUsedToday = SteamReservationRules::usedToday($member, $dateKey);
                    $steamRestrictions = $steamSlots->mapWithKeys(function ($schedule) use ($member, $day, $now, $steamUsedToday) {
                        $reason = SteamReservationRules::bookingMessage($schedule->gymClass, $schedule, $member, $day, $now);

                        return [$schedule->id => $reason ?? ($steamUsedToday ? 'Daily Steam reservation limit reached.' : null)];
                    });
                }
                $dayGroups->push([
                    'date' => $day->copy(),
                    'schedules' => $daySchedules,
                    'mine' => $mineByDate->get($dateKey, collect())->keyBy('class_schedule_id'),
                    'steamSlots' => $steamSlots,
                    'steamRestrictions' => $steamRestrictions,
                    'showSteamSlots' => $showSteamSlots,
                ]);
            }
        } else {
            $history = $this->bookings($member)->where('member_id', $member->id)
                ->with(['schedule.gymClass'])->orderByDesc('booking_date')->orderByDesc('id')->paginate(20)->withQueryString();
        }
        $membershipEnd = Membership::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $member->tenant_id)->where('branch_id', $member->branch_id)
            ->where('member_id', $member->id)->where('status', 'ACTIVE')
            ->whereDate('start_date', '<=', $today->toDateString())
            ->whereDate('end_date', '>=', $today->toDateString())->max('end_date');
        $fragment = $request->header('X-Session-Content') === '1';
        $response = response()->view($fragment ? 'app.portal.partials.session-content' : 'app.portal.sessions', compact('member','history','date','today','now','category','sessionView','membershipEnd','period','rangeView','dayGroups','lastDate'))
            ->header('Cache-Control', 'private, no-store, max-age=0, must-revalidate')
            ->header('Vary', 'X-Session-Content');

        return $fragment ? $response->header('X-Session-Content', '1') : $response;
    }

    public function store(Request $request, int $id)
    {
        $member = $this->member($request);
        $data = $request->validate(['date' => 'required|date_format:Y-m-d']);
        $date = $this->date($data['date']);
        $today = $this->today();
        if ($date->lt($today) || $date->gt($today->copy()->addDays(13))) $this->fail('Choose a date within the next 14 days.');
        DB::transaction(function () use ($member, $id, $date) {
            $lockedMember = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id', $member->tenant_id)->lockForUpdate()->findOrFail($member->id);
            abort_unless($lockedMember->status === 'ACTIVE' && (int)$lockedMember->branch_id === (int)$member->branch_id, 403);
            $valid = Membership::withoutGlobalScope(BranchScope::class)->where('tenant_id', $member->tenant_id)->where('member_id', $member->id)
                ->where('status', 'ACTIVE')->whereDate('start_date', '<=', $this->today())
                ->whereDate('end_date', '>=', $date)->exists();
            if (! $valid) $this->fail('Your membership must be valid on the session date.');
            [$class,$schedule] = ClassReservationService::lock($this->schedules($member)->findOrFail($id));
            if (! $schedule->is_active || ! $class->is_active || $class->status !== 'ACTIVE'
                || $schedule->day_of_week !== strtolower($date->format('l'))) $this->fail('This session is no longer available.');
            $starts = $date->copy()->setTimeFromTimeString($schedule->start_time);
            if ($starts->lte(Carbon::now($date->timezone))) $this->fail('This session has already started.');
            if ((float)$class->fee > 0) $this->fail('Please contact your gym to book this paid session.');
            $query = $this->bookings($member)->where('class_schedule_id', $id)->where('booking_date', $date->toDateString());
            $existing = (clone $query)->where('member_id', $member->id)->lockForUpdate()->first();
            if ($existing && $existing->status === 'BOOKED') return;
            if ($existing && $existing->status !== 'CANCELLED') $this->fail('This session already has an attendance record.');
            ClassReservationService::reserve($class,$schedule,$lockedMember,$date->toDateString());
        });
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Session booked successfully.']);
        }
        return redirect()->route('app.portal.sessions', array_filter(['date'=>$date->toDateString(),'category'=>$request->input('category') === 'steam' ? 'steam' : null]))->with('success', 'Session booked successfully.');
    }

    public function cancel(Request $request, int $id)
    {
        $member = $this->member($request);
        DB::transaction(function () use ($member, $id) {
            $booking = $this->bookings($member)->where('member_id', $member->id)->findOrFail($id);
            [$class,$schedule] = ClassReservationService::lock($this->schedules($member)->findOrFail($booking->class_schedule_id));
            $booking = $this->bookings($member)->where('member_id', $member->id)->lockForUpdate()->findOrFail($id);
            if ($booking->status !== 'BOOKED') $this->fail('Only confirmed bookings can be cancelled.');
            $starts = $this->date($booking->booking_date->toDateString())->setTimeFromTimeString($schedule->start_time);
            $now = Carbon::now($starts->timezone);
            if ($starts->lte($now) || $now->gt($starts->copy()->subHours(max(0, $class->cancellation_hours)))) $this->fail('The cancellation window has closed. Contact your gym.');
            $booking->update(['status'=>'CANCELLED']);
        });
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Booking cancelled.']);
        }
        return redirect()->route('app.portal.sessions', ['view'=>'bookings'])->with('success', 'Booking cancelled.');
    }
}
