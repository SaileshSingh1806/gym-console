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
<label class="block text-sm text-fg-muted">Leave type<select name="leave_kind" :disabled="type!=='LEAVE'" class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg"><option value="PAID">Paid leave</option><option value="UNPAID">Unpaid leave</option><option value="HALF_DAY">Half day</option></select></label>
</div>
<label x-show="type==='OFF_CHANGE'" class="block text-sm text-fg-muted">Replacement off date<input type="date" name="replacement_date" value="{{ old('replacement_date') }}" :disabled="type!=='OFF_CHANGE'" :required="type==='OFF_CHANGE'" class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg"></label>
<label class="block text-sm text-fg-muted">Reason<textarea name="reason" required maxlength="1000" rows="3" class="mt-1 w-full p-3 rounded-lg border border-line bg-raised text-fg">{{ old('reason') }}</textarea></label>
<button type="submit" class="w-full rounded-lg p-3 font-semibold text-sm" style="background:#F5A524;color:#16130B">Submit request</button>
</form>
<h2 class="font-semibold text-fg">Request history</h2>
<div class="divide-y divide-line border border-line rounded-lg bg-surface">
@forelse($requests as $item)
<article class="p-4 space-y-2"><div class="flex justify-between gap-3"><strong class="text-fg text-sm">{{ $item->type==='LEAVE'?'Leave · '.str_replace('_',' ',$item->leave_kind):'Weekly off change' }}</strong><span class="text-sm text-fg-muted">{{ ucfirst(strtolower($item->status)) }}</span></div><p class="text-sm text-fg">{{ $item->start_date->format('d M Y') }} → {{ ($item->replacement_date??$item->end_date)->format('d M Y') }}</p><p class="text-sm text-fg-muted break-words">{{ $item->reason }}</p>@if($item->review_comment)<p class="text-sm text-fg">Review comment: {{ $item->review_comment }}</p>@endif</article>
@empty<p class="p-6 text-center text-sm text-fg-muted">No requests yet.</p>@endforelse
</div>{{ $requests->links() }}
</div></x-app-layout>