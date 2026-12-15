<x-app-layout :header="$tenant->name">
<div class="max-w-3xl mx-auto pb-28 space-y-4">
<a href="{{ route('trainer.workspace',['tab'=>'profile']) }}" class="text-sm text-fg-muted">← Back to profile</a>
<h1 class="text-2xl font-semibold text-fg">Leave &amp; weekly offs</h1>
<p class="text-sm text-fg-muted">Request time off or temporarily change your weekly off.</p>
@if(session('success'))<p class="p-3 border border-line rounded-lg text-fg">{{ session('success') }}</p>@endif
@if(session('warning'))<p class="text-sm text-amber-500">{{ session('warning') }}</p>@endif
@if($errors->any())<div class="text-sm text-red-500">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@php($meta = auth()->user()->metadata ?? [])
<div class="border border-line rounded-lg bg-surface p-4 text-sm"><span class="text-fg-muted">Regular weekly off</span><p class="text-fg mt-1">{{ ($meta['weekly_off_mode']??'none')==='fixed' ? collect($meta['weekly_off_days']??[])->map(fn($d)=>['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'][$d]??'')->filter()->join(', ') : ucfirst($meta['weekly_off_mode']??'Not configured') }}</p></div>
<form method="POST" action="{{ route('trainer.schedule-requests.store') }}" x-data="{type:{{ \Illuminate\Support\Js::from(old('type','LEAVE')) }}}" class="border border-line rounded-lg bg-surface p-4 space-y-4">
@csrf
<h2 class="font-semibold text-fg">New request</h2>
<label class="block text-sm text-fg-muted">Request type<select name="type" x-model="type" class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg"><option value="LEAVE">Leave</option><option value="OFF_CHANGE">Change weekly off</option></select></label>
<label class="block text-sm text-fg-muted"><span x-text="type==='LEAVE'?'From date':'Original weekly off date'"></span><input name="start_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('start_date') }}" required class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg"></label>
<div x-show="type==='LEAVE'" class="space-y-3">
<label class="block text-sm text-fg-muted">To date<input type="date" name="end_date" value="{{ old('end_date') }}" :disabled="type!=='LEAVE'" :required="type==='LEAVE'" class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg"></label>
<label class="block text-sm text-fg-muted">Leave type<select name="leave_kind" :disabled="type!=='LEAVE'" class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg"><option value="FULL_DAY" @selected(old('leave_kind','FULL_DAY')==='FULL_DAY')>Full Day</option>@if($shiftHours >= 8)<option value="HALF_DAY" @selected(old('leave_kind')==='HALF_DAY')>Half Day</option>@endif</select></label>
</div>
<label x-show="type==='OFF_CHANGE'" class="block text-sm text-fg-muted">Replacement off date<input type="date" name="replacement_date" value="{{ old('replacement_date') }}" :disabled="type!=='OFF_CHANGE'" :required="type==='OFF_CHANGE'" class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg"></label>
<label class="block text-sm text-fg-muted">Reason<textarea name="reason" required maxlength="1000" rows="3" class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg">{{ old('reason') }}</textarea></label>
<button type="submit" class="w-full rounded-lg p-3 font-semibold text-sm" style="background:#F5A524;color:#16130B">Submit request</button>
</form>
<section aria-labelledby="request-history-heading" class="min-w-0 space-y-4 pt-2" x-data="{ filter: 'ALL', active: null }">
    <div class="flex items-baseline justify-between gap-3">
        <h2 id="request-history-heading" class="text-lg font-semibold tracking-tight text-fg">Leave history</h2>
        <span class="text-xs text-fg-muted">{{ $requests->total() }} {{ $requests->total() === 1 ? 'request' : 'requests' }}</span>
    </div>
    <div class="flex flex-wrap gap-2" role="group" aria-label="Filter requests on this page">
        @foreach(['ALL'=>'All requests','PENDING'=>'Pending','APPROVED'=>'Approved','REJECTED'=>'Rejected'] as $key=>$label)
            <button type="button" @click="filter = @js($key)" :aria-pressed="filter === @js($key)" :class="filter === @js($key) ? 'bg-raised text-fg border-line' : 'text-fg-muted border-transparent'" class="rounded-lg border px-3 py-2 text-xs font-medium">{{ $label }}</button>
        @endforeach
    </div>
    @forelse($requests->getCollection()->sortByDesc('start_date')->groupBy(fn($item)=>$item->start_date->format('F Y')) as $month=>$items)
        <div class="space-y-2" x-show="filter === 'ALL' || @js($items->pluck('status')->unique()->values()->all()).includes(filter)">
            <h3 class="text-xs font-medium uppercase tracking-wider text-fg-muted">{{ $month }}</h3>
            <div class="divide-y divide-line">
                @foreach($items as $item)
                    @php
                        $isLeave = $item->type === 'LEAVE';
                        $halfDay = $item->leave_kind === 'HALF_DAY';
                        $end = $item->replacement_date ?? $item->end_date;
                        $single = !$end || $item->start_date->isSameDay($end);
                        $days = $end ? (int)$item->start_date->diffInDays($end)+1 : 1;
                        $duration = $isLeave ? ($halfDay ? '0.5 day' : $days.' '.($days===1?'day':'days')) : 'Weekly off change';
                        $title = $isLeave ? ($halfDay?'Half Day Leave':'Full Day Leave') : 'Weekly off change';
                        $tone = match($item->status) {'APPROVED'=>'text-emerald-600 dark:text-emerald-400','REJECTED'=>'text-red-600 dark:text-red-400',default=>'text-amber-600 dark:text-amber-400'};
                    @endphp
                    <div x-show="filter === 'ALL' || filter === @js($item->status)">
                        <button type="button" @click="active = {{ (int)$item->id }}; $nextTick(() => $refs.sheet{{ (int)$item->id }}.focus())" class="flex w-full items-center gap-4 py-4 text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2">
                            <span class="w-12 shrink-0 text-center"><span class="block text-2xl font-semibold tabular-nums leading-none text-fg">{{ $item->start_date->format('d') }}</span><span class="mt-1 block text-xs uppercase text-fg-muted">{{ $item->start_date->format('D') }}</span></span>
                            <span class="h-10 w-px shrink-0 bg-line" aria-hidden="true"></span>
                            <span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-fg">{{ $title }}</span><span class="mt-1 block text-xs text-fg-muted">{{ $isLeave ? $duration : 'To '.($end?->format('d M') ?? '—') }}</span><span class="mt-1 block text-xs font-medium {{ $tone }}">{{ ucfirst(strtolower($item->status)) }}</span></span>
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0 text-fg-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                        <template x-teleport="body">
                            <div x-show="active === {{ (int)$item->id }}" x-cloak @keydown.escape.window="if(active === {{ (int)$item->id }}) active = null" class="fixed inset-0 z-[100000] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" @click.self="active = null">
                                <section role="dialog" aria-modal="true" aria-labelledby="leave-title-{{ $item->id }}" x-ref="sheet{{ (int)$item->id }}" tabindex="-1" x-trap.noscroll="active === {{ (int)$item->id }}" class="max-h-[85dvh] w-full max-w-md overflow-y-auto rounded-t-3xl border border-line bg-surface p-5 pb-8 text-fg sm:rounded-2xl">
                                    <div class="mx-auto mb-4 h-1 w-8 rounded-full bg-line sm:hidden"></div>
                                    <div class="flex items-center justify-between gap-3"><h3 id="leave-title-{{ $item->id }}" class="text-base font-semibold">Leave details</h3><button type="button" @click="active = null" aria-label="Close details" class="min-h-10 min-w-10 text-xl text-fg-muted">×</button></div>
                                    <div class="mt-4 space-y-1"><p class="text-sm font-medium {{ $tone }}">{{ ucfirst(strtolower($item->status)) }}</p><p class="text-2xl font-semibold tracking-tight">{{ $title }}</p><p class="text-sm text-fg-muted">{{ $item->start_date->format('l, d F Y') }}@if(!$single) – {{ $end->format('d M Y') }}@endif</p></div>
                                    <dl class="mt-5 space-y-3 border-y border-line py-4 text-sm">
                                        @if($isLeave)<div class="flex justify-between gap-3"><dt class="text-fg-muted">Duration</dt><dd>{{ $duration }}</dd></div>@endif
                                        <div class="flex justify-between gap-3"><dt class="text-fg-muted">Requested on</dt><dd>{{ $item->created_at?->format('d M Y') ?? '—' }}</dd></div>
                                    </dl>
                                    <div class="py-4"><h4 class="text-sm font-semibold">Reason</h4><p class="mt-2 whitespace-pre-wrap break-words text-sm leading-relaxed text-fg-muted" style="overflow-wrap:anywhere">{{ $item->reason }}</p></div>
                                    <div class="space-y-2 border-t border-line pt-4"><h4 class="text-sm font-semibold">Approval details</h4><p class="text-sm font-medium {{ $tone }}">{{ $item->status === 'PENDING' ? 'Awaiting approval' : ucfirst(strtolower($item->status)).' by '.($item->reviewer?->name ?? 'management') }}</p>
                                        @if($item->status === 'PENDING')<p class="text-xs text-fg-muted">Your request is awaiting review.</p>@elseif($item->reviewed_at)<p class="text-xs text-fg-muted">{{ $item->reviewed_at->format('d M Y · h:i A') }}</p>@endif
                                        @if($item->review_comment)<p class="whitespace-pre-wrap break-words text-sm text-fg-muted" style="overflow-wrap:anywhere">{{ $item->review_comment }}</p>@endif
                                    </div>
                                    <button type="button" @click="active = null" class="mt-5 min-h-11 w-full rounded-lg border border-line text-sm font-semibold">Close</button>
                                </section>
                            </div>
                        </template>
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <p class="py-8 text-center text-sm text-fg-muted">No requests yet.</p>
    @endforelse
    @if($requests->count())
        <p x-show="filter !== 'ALL' && !@js($requests->getCollection()->pluck('status')->unique()->values()->all()).includes(filter)" class="py-5 text-center text-sm text-fg-muted">No matching requests on this page.</p>
    @endif
    {{ $requests->links() }}
</section>
</div></x-app-layout>
