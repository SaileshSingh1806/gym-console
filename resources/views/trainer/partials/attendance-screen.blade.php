<div x-show="tab === 'attendance'" x-cloak class="trainer-screen space-y-4" x-data="{selectedDay: @js($myAttendanceDays->firstWhere('date', $todayAttendance['date'])['date'] ?? $myAttendanceDays->first()['date'])}">
    <div class="trainer-page-intro"><h1>Attendance</h1><p>Your shifts and working hours.</p></div>
    <section class="p-4 sm:p-5 rounded-2xl border border-[#26282D] bg-[#141518] space-y-4">
        <div class="flex items-center justify-between gap-3">
            <a aria-label="Previous month" href="{{ route('trainer.workspace', array_merge(request()->only('trainer_id'), ['tab'=>'attendance','attendance_month'=>$attendanceMonth->copy()->subMonthNoOverflow()->format('Y-m')])) }}" class="p-2 text-[#F5A524]">‹</a>
            <h2 class="font-semibold text-white">{{ $attendanceMonth->format('F Y') }}</h2>
            @if($attendanceMonth->format('Y-m') < now()->format('Y-m'))<a aria-label="Next month" href="{{ route('trainer.workspace', array_merge(request()->only('trainer_id'), ['tab'=>'attendance','attendance_month'=>$attendanceMonth->copy()->addMonthNoOverflow()->format('Y-m')])) }}" class="p-2 text-[#F5A524]">›</a>@else<span class="p-2 text-neutral-400">›</span>@endif
        </div>
        <div class="grid grid-cols-2 gap-2">
            @foreach(['Days present'=>$myAttendanceSummary['present_days'],'Hours completed'=>$myAttendanceSummary['total_formatted'],'Required hours'=>$myAttendanceSummary['required_formatted'] ?? 'Not set','Total shortfall'=>$myAttendanceSummary['short_formatted'],'Short shift days'=>$myAttendanceSummary['short_days'],'Extra hours'=>$myAttendanceSummary['extra_formatted'],'Weekly offs'=>$myAttendanceSummary['weekly_offs'],'Approved leave'=>$myAttendanceSummary['leave_days']] as $label=>$value)
                <div class="p-3 rounded-xl bg-[#1B1D21] border border-[#26282D]"><p class="text-xs text-neutral-400">{{ $label }}</p><p class="text-lg font-semibold tabular-nums mt-1 {{ in_array($label,['Total shortfall','Short shift days']) && $myAttendanceSummary['short_days'] ? 'text-rose-400' : 'text-white' }}">{{ $value }}</p></div>
            @endforeach
        </div>
        <p class="text-xs text-neutral-400">Through today · Shortfall includes completed, under-target shifts only. Missing punches: {{ $myAttendanceSummary['missing_days'] }} days.</p>
    </section>
    <section class="p-4 rounded-2xl border border-[#26282D] bg-[#141518] space-y-3">
        <h2 class="font-semibold text-white">Attendance calendar</h2>
        <div class="grid grid-cols-7 gap-1 text-center">
            @foreach(['M','T','W','T','F','S','S'] as $weekday)<span class="text-xs text-neutral-400 py-1">{{ $weekday }}</span>@endforeach
            @for($blank=1;$blank<$attendanceMonth->dayOfWeekIso;$blank++)<span></span>@endfor
            @foreach($myAttendanceDays as $day)
                @php($color = match($day['status']) {'Short shift','Missing check-out'=>'text-rose-400','Shift completed','Checked out'=>'text-emerald-400','In progress'=>'text-amber-400','Approved leave'=>'text-violet-300','Weekly off'=>'text-sky-400',default=>'text-neutral-400'})
                <button type="button" @click="selectedDay=@js($day['date'])" :aria-pressed="selectedDay===@js($day['date'])" aria-label="{{ $day['label'] }}: {{ $day['status'] }}" class="min-h-10 rounded-lg border border-[#26282D] bg-[#1B1D21] text-sm font-semibold {{ $color }}">{{ $day['day'] }}</button>
            @endforeach
        </div>
        <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs"><span class="text-emerald-400">Present</span><span class="text-rose-400">Short / missing out</span><span class="text-amber-400">In progress</span><span class="text-sky-400">Weekly off</span><span class="text-violet-300">Leave</span><span class="text-neutral-400">No punch / upcoming</span></div>
    </section>
    @foreach($myAttendanceDays as $day)
        <section x-show="selectedDay===@js($day['date'])" class="p-4 rounded-2xl border border-[#26282D] bg-[#141518] space-y-3">
            <div class="flex justify-between gap-2"><h2 class="font-semibold text-white">{{ $day['label'] }}</h2><span class="text-xs {{ $day['status']==='Short shift' ? 'text-rose-400' : 'text-neutral-400' }}">{{ $day['status'] }}</span></div>
            @forelse($day['shifts'] as $shift)
                <div class="flex items-center justify-between gap-2 border-t border-[#26282D] pt-3"><div><p class="text-sm font-semibold text-white">Shift {{ $shift['shift'] }}</p><p class="text-xs text-neutral-400 mt-1">{{ $shift['in']->format('h:i A') }} – {{ $shift['out']?->format('h:i A') ?? 'No check-out' }} {{ $shift['overnight'] ? '(next day)' : '' }}</p></div><span class="text-sm tabular-nums text-white">{{ $shift['out'] ? \App\Services\TrainerAttendanceOverview::formatMinutes($shift['minutes']) : '—' }}</span></div>
            @empty<p class="text-sm text-neutral-400">{{ $day['status'] }}</p>@endforelse
            <div class="border-t border-[#26282D] pt-3 flex justify-between text-sm"><span class="text-neutral-400">Completed hours</span><strong class="text-white">{{ $day['formatted_total'] }}</strong></div>
            @if($day['status']==='Short shift')<p class="text-sm font-semibold text-rose-400">{{ $day['formatted_remaining'] }} short of required hours</p>@endif
            @if($day['has_active_shift'] && $day['required_minutes'])<p class="text-sm text-amber-400">{{ $day['formatted_remaining'] }} remaining based on completed shifts</p>@endif
        </section>
    @endforeach
    @if($user->role === 'trainer')<a href="{{ route('trainer.schedule-requests.index') }}" class="block p-4 rounded-xl border border-[#26282D] bg-[#141518] text-white"><span class="font-semibold text-sm">Leave &amp; weekly offs</span><span class="float-right text-[#F5A524]">›</span><p class="text-xs text-neutral-400 mt-1">Requests and approval history</p></a>@endif
</div>
