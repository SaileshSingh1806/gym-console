<div x-show="tab === 'attendance'" x-cloak class="trainer-screen space-y-4" x-data="{selectedDay: @js($myAttendanceDays->firstWhere('date', $todayAttendance['date'])['date'] ?? $myAttendanceDays->first()['date'])}">
    <div class="trainer-page-intro"><h1>Attendance</h1><p>Your shifts and working hours.</p></div>
    <section class="p-4 sm:p-5 rounded-2xl border border-[#26282D] bg-[#141518] space-y-4">
        <div class="flex items-center justify-between gap-3">
            <a aria-label="Previous month" href="{{ route('trainer.workspace', array_merge(request()->only('trainer_id'), ['tab'=>'attendance','attendance_month'=>$attendanceMonth->copy()->subMonthNoOverflow()->format('Y-m')])) }}" class="p-2 text-[#F5A524]">‹</a>
            <h2 class="font-semibold text-white">{{ $attendanceMonth->format('F Y') }}</h2>
            @if($attendanceMonth->format('Y-m') < now()->format('Y-m'))<a aria-label="Next month" href="{{ route('trainer.workspace', array_merge(request()->only('trainer_id'), ['tab'=>'attendance','attendance_month'=>$attendanceMonth->copy()->addMonthNoOverflow()->format('Y-m')])) }}" class="p-2 text-[#F5A524]">›</a>@else<span class="p-2 text-neutral-400">›</span>@endif
        </div>
        <div class="rounded-xl border border-[#26282D] bg-[#1B1D21] p-4">
            <p class="text-xs font-medium text-neutral-400">Hours completed</p>
            <p class="mt-2 text-4xl font-semibold tracking-tight tabular-nums text-white">{{ $myAttendanceSummary['total_formatted'] }}</p>
            <p class="mt-1 text-xs text-neutral-400">Required hours: {{ $myAttendanceSummary['required_formatted'] ?? 'Not set' }}</p>
        </div>
        <div class="grid grid-cols-2 divide-x divide-[#26282D] rounded-xl border border-[#26282D]">
            <div class="p-3"><p class="text-xs text-neutral-400">Days present</p><p class="mt-1 text-xl font-semibold tabular-nums text-white">{{ $myAttendanceSummary['present_days'] }}</p></div>
            <div class="p-3"><p class="text-xs text-neutral-400">Extra hours</p><p class="mt-1 text-xl font-semibold tabular-nums text-white">{{ $myAttendanceSummary['extra_formatted'] }}</p></div>
        </div>
        <div class="rounded-xl border border-[#26282D] px-3 divide-y divide-[#26282D]">
            @foreach(['Total shortfall'=>$myAttendanceSummary['short_formatted'],'Short shift days'=>$myAttendanceSummary['short_days'],'Missing punches (days)'=>$myAttendanceSummary['missing_days'],'Weekly offs'=>$myAttendanceSummary['weekly_offs'],'Approved leave'=>$myAttendanceSummary['leave_days']] as $label=>$value)
                <div class="flex items-center justify-between gap-3 py-3"><span class="text-sm text-neutral-400">{{ $label }}</span><strong class="text-sm font-semibold tabular-nums {{ (in_array($label,['Total shortfall','Short shift days']) && $myAttendanceSummary['short_days']) || ($label==='Missing punches (days)' && $myAttendanceSummary['missing_days']) ? 'text-rose-400' : 'text-white' }}">{{ $value }}</strong></div>
            @endforeach
        </div>
        <p class="text-xs leading-relaxed text-neutral-400">Summary through today. Extra hours and shortfall are net balances across completed scheduled shifts. Missing punches are excluded. Short shift days counts individual short days.</p>
    </section>
    <section class="p-4 rounded-2xl border border-[#26282D] bg-[#141518] space-y-3">
        <div><h2 class="font-semibold text-white">Attendance calendar</h2><p class="mt-1 text-xs text-neutral-400">Select a date to view shift details.</p></div>
        <div class="grid grid-cols-7 gap-1 text-center">
            @foreach(['M','T','W','T','F','S','S'] as $weekday)<span class="text-xs text-neutral-400 py-1">{{ $weekday }}</span>@endforeach
            @for($blank=1;$blank<$attendanceMonth->dayOfWeekIso;$blank++)<span></span>@endfor
            @foreach($myAttendanceDays as $day)
                @php($color = match($day['status']) {'Short shift','Missing check-out'=>'text-rose-400','Shift completed','Checked out'=>'text-emerald-400','In progress'=>'text-amber-400','Approved leave'=>'text-violet-300','Weekly off'=>'text-sky-400',default=>'text-neutral-400'})
                <button type="button" @click="selectedDay=@js($day['date'])" :aria-pressed="selectedDay===@js($day['date'])" aria-label="{{ $day['label'] }}: {{ $day['status'] }}" :class="selectedDay===@js($day['date']) ? 'ring-2 ring-inset ring-[#F5A524] bg-[#26282D]' : 'bg-[#1B1D21]'" class="min-h-11 rounded-lg border border-[#26282D] text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#F5A524] {{ $color }}">{{ $day['day'] }}</button>
            @endforeach
        </div>
        <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs"><span class="text-emerald-400">Present</span><span class="text-rose-400">Short / missing out</span><span class="text-amber-400">In progress</span><span class="text-sky-400">Weekly off</span><span class="text-violet-300">Leave</span><span class="text-neutral-400">No punch / upcoming</span></div>
    </section>
    @foreach($myAttendanceDays as $day)
        <section x-show="selectedDay===@js($day['date'])" class="p-4 rounded-2xl border border-[#26282D] bg-[#141518] space-y-3">
            <div class="flex justify-between gap-2"><h2 class="font-semibold text-white">{{ $day['label'] }}</h2><span class="rounded-full border border-current px-2.5 py-1 text-xs font-medium {{ match($day['status']) {'Short shift','Missing check-out'=>'text-rose-400','Shift completed','Checked out'=>'text-emerald-400','In progress'=>'text-amber-400',default=>'text-neutral-400'} }}">{{ $day['status'] }}</span></div>
            @forelse($day['shifts'] as $shift)
                <div class="rounded-xl border border-[#26282D] bg-[#1B1D21] p-3">
                    <div class="flex justify-between gap-2"><p class="text-sm font-semibold text-white">Shift {{ $shift['shift'] }}</p><span class="text-sm font-semibold tabular-nums text-white">{{ $shift['out'] ? \App\Services\TrainerAttendanceOverview::formatMinutes($shift['minutes']) : '—' }}</span></div>
                    <div class="mt-3 grid grid-cols-2 gap-3"><div><p class="text-xs text-neutral-400">Check-in</p><p class="mt-1 text-sm font-medium text-white">{{ $shift['in']->format('h:i A') }}</p></div><div><p class="text-xs text-neutral-400">Check-out</p><p class="mt-1 text-sm font-medium text-white">{{ $shift['out']?->format('h:i A') ?? 'No check-out' }}</p>@if($shift['overnight'])<p class="text-xs text-neutral-400">Next day</p>@endif</div></div>
                </div>
            @empty<p class="text-sm text-neutral-400">{{ $day['status'] }}</p>@endforelse
            <div class="border-t border-[#26282D] pt-3 flex justify-between text-sm"><span class="text-neutral-400">Completed hours</span><strong class="text-white">{{ $day['formatted_total'] }}</strong></div>
            @if($day['status']==='Short shift')<p class="text-sm font-semibold text-rose-400">{{ $day['formatted_remaining'] }} short of required hours</p>@endif
            @if($day['has_active_shift'] && $day['required_minutes'])<p class="text-sm text-amber-400">{{ $day['formatted_remaining'] }} remaining based on completed shifts</p>@endif
        </section>
    @endforeach
    @if($user->role === 'trainer')<a href="{{ route('trainer.schedule-requests.index') }}" class="block p-4 rounded-xl border border-[#26282D] bg-[#141518] text-white"><span class="font-semibold text-sm">Leave &amp; weekly offs</span><span class="float-right text-[#F5A524]">›</span><p class="text-xs text-neutral-400 mt-1">Requests and approval history</p></a>@endif
</div>
