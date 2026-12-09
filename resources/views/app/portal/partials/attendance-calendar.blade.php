@php
    $calendarToday = now()->startOfDay();
    $calendarStart = $calendarToday->copy()->startOfMonth();
    $calendarDates = $attendanceStats['month_dates'] ?? [];
    $calendarOffset = $calendarStart->dayOfWeekIso - 1;
    $calendarCells = (int) ceil(($calendarOffset + $calendarStart->daysInMonth) / 7) * 7;
@endphp
<section class="rounded-xl bg-[#141518] border border-[#26282D] p-4 space-y-4" aria-label="Monthly attendance calendar">
    <div class="flex items-center justify-between gap-2">
        <div>
            <h3 class="text-base font-semibold text-white">{{ $calendarStart->format('F Y') }}</h3>
            <p class="text-xs text-slate-300 mt-1">Monthly attendance</p>
        </div>
        <div class="text-right">
            <p class="text-lg font-semibold tabular-nums text-white">{{ count($calendarDates) }}</p>
            <p class="text-xs text-slate-300">Active days</p>
        </div>
    </div>
    <div class="grid grid-cols-7 gap-1.5 text-center">
        @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
            <span class="text-xs font-medium text-slate-300 py-1">{{ $weekday }}</span>
        @endforeach
        @for($cell = 0; $cell < $calendarCells; $cell++)
            @php $dayNumber = $cell - $calendarOffset + 1; @endphp
            @if($dayNumber < 1 || $dayNumber > $calendarStart->daysInMonth)
                <div aria-hidden="true"></div>
            @else
                @php
                    $calendarDate = $calendarStart->copy()->addDays($dayNumber - 1);
                    $calendarVisited = in_array($calendarDate->toDateString(), $calendarDates, true);
                    $calendarIsToday = $calendarDate->isSameDay($calendarToday);
                    $calendarFuture = $calendarDate->gt($calendarToday);
                @endphp
                <div aria-label="{{ $calendarDate->format('l, d F Y') }}: {{ $calendarVisited ? 'Visited' : ($calendarFuture ? 'Future date' : 'No visit recorded') }}{{ $calendarIsToday ? ', Today' : '' }}"
                     @if($calendarIsToday) aria-current="date" @endif
                     class="min-h-10 rounded-lg border flex flex-col items-center justify-center gap-0.5 text-xs tabular-nums {{ $calendarVisited ? 'bg-emerald-500/10 border-emerald-500/20 text-emerald-400' : ($calendarFuture ? 'bg-[#141518] border-[#26282D] text-slate-500' : 'bg-[#1B1D21] border-[#26282D] text-slate-300') }} {{ $calendarIsToday ? 'ring-1 ring-[#F5A524]' : '' }}">
                    <span class="font-semibold">{{ $dayNumber }}</span>
                    @if($calendarVisited)<span aria-hidden="true" class="text-xs leading-none">✓</span>@endif
                </div>
            @endif
        @endfor
    </div>
    <div class="flex flex-wrap items-center justify-center gap-4 text-xs text-slate-300">
        <span class="flex items-center gap-1.5"><span class="text-emerald-400" aria-hidden="true">✓</span> Visited</span>
        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded border border-[#F5A524]" aria-hidden="true"></span> Today</span>
    </div>
</section>
