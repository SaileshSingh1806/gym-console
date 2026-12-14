@php
    $day = $todayAttendance;
    $tone = match($day['status']) {'Short shift','Missing check-out' => 'text-rose-400','Shift completed','Checked out' => 'text-emerald-400','In progress' => 'text-amber-400',default => 'text-neutral-400'};
    $progress = $day['required_minutes'] ? min(100, round($day['worked_minutes'] / $day['required_minutes'] * 100)) : 0;
@endphp
<section class="rounded-2xl border border-[#26282D] bg-[#141518] p-5 space-y-4" aria-label="Today's attendance">
    <div class="flex items-center justify-between gap-2"><div><h2 class="text-base font-semibold text-white">My attendance</h2><p class="mt-1 text-xs text-neutral-400">{{ $day['label'] }}</p></div><span class="rounded-full border border-current px-2.5 py-1 text-xs font-medium {{ $tone }}">{{ $day['status'] }}</span></div>
    @if($myAttendanceSummary['is_night_shift'])<p class="text-xs text-neutral-400">Night shift · {{ $day['label'] }}</p>@endif
    <div><p class="text-xs text-neutral-400">Completed working hours</p><p class="mt-1 text-4xl font-semibold tracking-tight tabular-nums text-white">{{ $day['formatted_total'] }} @if($day['required_minutes'])<span class="text-sm font-normal text-neutral-400">/ {{ $day['formatted_required'] }} required</span>@endif</p></div>
    @if($day['required_minutes'])
        <div class="h-1.5 rounded-full bg-[#1B1D21] overflow-hidden" role="progressbar" aria-label="Completed working hours" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100"><div class="h-full rounded-full {{ $day['status']==='Short shift' ? 'bg-rose-500' : 'bg-[#F5A524]' }}" style="width:{{ $progress }}%"></div></div>
    @endif
    <div class="grid grid-cols-2 divide-x divide-[#26282D] rounded-xl border border-[#26282D] bg-[#1B1D21] text-sm"><div class="p-3"><p class="text-xs text-neutral-400">First check-in</p><p class="font-semibold text-white mt-1">{{ $day['first_in']?->format('h:i A') ?? '—' }}</p></div><div class="p-3"><p class="text-xs text-neutral-400">Last check-out</p><p class="font-semibold text-white mt-1">{{ $day['last_out']?->format('h:i A') ?? '—' }}</p></div></div>
    @if($day['status']==='Short shift')<div class="border-t border-[#26282D] pt-3"><p class="text-sm font-semibold text-rose-400">Shift hours not completed · {{ $day['formatted_remaining'] }} short</p><p class="text-xs text-neutral-400 mt-1">Based on completed shifts; later punches may update this total.</p></div>
    @elseif($day['has_active_shift'] && $day['required_minutes'])<p class="text-xs text-amber-400">{{ $day['formatted_remaining'] }} remaining based on completed shifts</p>
    @elseif($day['status']==='Missing check-out')<p class="text-xs text-rose-400">A check-out is missing. Contact the gym desk to review your record.</p>@endif
    <button type="button" @click="setTab('attendance')" class="w-full rounded-xl border border-[#35383E] px-4 py-3 text-left text-sm font-semibold text-white hover:bg-[#1B1D21] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#F5A524]">View attendance <span class="float-right">→</span></button>
</section>
