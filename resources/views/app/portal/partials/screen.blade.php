@php
    $currency = $tenant?->currency_symbol ?? '₹';
    $remainingAmt = max(0, (float) ($activeMembership?->final_amount ?? 0) - (float) ($activeMembership?->paid_amount ?? 0));
    $gymName = $tenant?->name ?? 'GymDeskHub';

    if (in_array($tab, ['overview', 'attendance'], true)) {
        $currentWeekDays = [];
        $startOfWeek = now()->copy()->startOfWeek();
        $attendedDates = $attendanceStats['week_dates'] ?? [];
        for ($dayIndex = 0; $dayIndex < 7; $dayIndex++) {
            $dayDate = $startOfWeek->copy()->addDays($dayIndex);
            $currentWeekDays[] = [
                'day' => $dayDate->format('D'),
                'date' => $dayDate->format('j'),
                'attended' => in_array($dayDate->toDateString(), $attendedDates),
                'isToday' => $dayDate->isToday(),
                'isFuture' => $dayDate->isFuture() && ! $dayDate->isToday(),
            ];
        }
    }

    if ($tab === 'overview') {
        $activeDiet = $member->activeDietPlan ?? $member->dietPlans->first();
    } elseif ($tab === 'attendance') {
        $latestMeasurement = $measurements[0] ?? null;
        $thisMonthCheckins = $attendanceStats['month'] ?? 0;
        $totalCheckins = $attendanceStats['total'] ?? 0;
    } elseif ($tab === 'pt') {
        $activePt = $member->memberPtPackages
            ->where('status', 'ACTIVE')
            ->filter(fn ($pkg) => ! $pkg->end_date || $pkg->end_date->endOfDay()->gte(now()))
            ->sortByDesc('id')
            ->first();
    } elseif ($tab === 'memberships') {
        $assignedLocker = $member->serviceBookings
            ->first(fn ($booking) => strtolower((string) ($booking->status ?? '')) === 'active' && ! empty($booking->locker_number));
        $metaLockerNumber = $member->metadata['locker_number'] ?? null;
    }
@endphp

@switch($tab)
    @case('overview')
        @include('app.portal.partials.home')
        @break
    @case('workouts')
    @case('diets')
        @include('app.portal.partials.train')
        @break
    @case('attendance')
        @include('app.portal.partials.progress')
        @break
    @case('pt')
        @include('app.portal.partials.coach')
        @break
    @case('memberships')
        @include('app.portal.partials.me')
        @break
@endswitch
