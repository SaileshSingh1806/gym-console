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
<section aria-labelledby="request-history-heading" class="min-w-0 space-y-3 pt-2">
    <div class="flex items-baseline justify-between gap-3">
        <h2 id="request-history-heading" class="text-base font-semibold tracking-tight text-fg">Request history</h2>
        <span class="text-xs tabular-nums text-fg-muted">{{ $requests->total() }} {{ $requests->total() === 1 ? 'request' : 'requests' }}</span>
    </div>
    <div class="overflow-hidden rounded-xl border border-line bg-surface divide-y divide-line">
        @forelse($requests as $item)
            @php
                $halfDay = $item->leave_kind === 'HALF_DAY';
                $isLeave = $item->type === 'LEAVE';
                $end = $item->replacement_date ?? $item->end_date;
                $singleDay = !$end || $item->start_date->isSameDay($end);
                $days = $isLeave && $end ? (int) $item->start_date->diffInDays($end) + 1 : 1;
                $tone = match ($item->status) {
                    'APPROVED' => 'text-emerald-600 dark:text-emerald-400',
                    'REJECTED' => 'text-red-600 dark:text-red-400',
                    default => 'text-amber-600 dark:text-amber-400',
                };
                $longReason = mb_strlen($item->reason ?? '') > 120 || substr_count($item->reason ?? '', "\n") > 2;
            @endphp
            <article class="min-w-0 px-4 py-4 sm:px-5" x-data="{ expanded: false }">
                <div class="flex items-start justify-between gap-2">
                    <h3 class="min-w-0 text-sm font-semibold leading-5 text-fg">{{ $isLeave ? ($halfDay ? 'Half Day Leave' : 'Full Day Leave') : 'Weekly off change' }}</h3>
                    <span class="shrink-0 inline-flex items-center gap-1.5 pt-0.5 text-xs font-medium {{ $tone }}"><span aria-hidden="true" class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ ucfirst(strtolower($item->status)) }}</span>
                </div>
                <div class="mt-1.5 flex flex-wrap items-baseline gap-x-2 gap-y-0.5 text-xs leading-5 text-fg-muted">
                    <span>{{ $item->start_date->format('d M Y') }}@if(!$singleDay) – {{ $end->format('d M Y') }}@endif</span>
                    @if($isLeave)<span aria-hidden="true">·</span><span>{{ $halfDay ? '0.5 day' : $days.' '.($days === 1 ? 'day' : 'days') }}</span>@endif
                </div>
                <div class="mt-3 min-w-0">
                    <p class="mb-1 text-xs font-medium text-fg-muted">Reason</p>
                    <p id="request-reason-{{ $item->id }}" class="text-sm leading-relaxed text-fg-muted whitespace-pre-wrap break-words" style="overflow-wrap:anywhere" @if($longReason) :class="expanded ? '' : 'line-clamp-2'" @endif>{{ $item->reason }}</p>
                    @if($longReason)
                        <button type="button" class="mt-1 min-h-9 text-xs font-semibold text-fg underline underline-offset-4" @click="expanded = !expanded" :aria-expanded="expanded" aria-controls="request-reason-{{ $item->id }}" x-text="expanded ? 'Show less' : 'Read more'">Read more</button>
                    @endif
                </div>
                @if($item->review_comment)
                    <div class="mt-3 border-t border-line pt-3">
                        <p class="mb-1 text-xs font-medium text-fg-muted">Review comment</p>
                        <p class="text-sm leading-relaxed text-fg whitespace-pre-wrap break-words" style="overflow-wrap:anywhere">{{ $item->review_comment }}</p>
                    </div>
                @endif
            </article>
        @empty
            <p class="px-4 py-8 text-center text-sm text-fg-muted">No requests yet.</p>
        @endforelse
    </div>
    {{ $requests->links() }}
</section>
</div></x-app-layout>
