<x-app-layout header="Leave &amp; weekly offs">
<div class="space-y-4">
@if(auth()->user()->role === 'trainer')<a href="{{ route('trainer.workspace',['tab'=>'profile']) }}" class="text-sm text-fg-muted">← Back to profile</a>@endif
<h1 class="text-2xl font-semibold text-fg">Leave &amp; weekly offs</h1><p class="text-sm text-fg-muted">Review trainer requests for your authorized branches.</p>
@if(session('success'))<p class="text-sm text-fg">{{ session('success') }}</p>@endif
@if(session('warning'))<p class="text-sm text-amber-500">{{ session('warning') }}</p>@endif
@if($errors->any())<div class="text-sm text-red-500">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="gdh-tabs flex flex-wrap gap-2">@foreach(['PENDING','APPROVED','REJECTED','ALL'] as $filter)<a href="{{ route('app.schedule-requests.index',['status'=>$filter]) }}" class="gdh-tab px-3 py-2 rounded-lg text-sm" @if($status===$filter) aria-current="page" style="background:#F5A524;color:#16130B" @endif>{{ ucfirst(strtolower($filter)) }}</a>@endforeach</div>
<div class="grid gap-3">
@forelse($requests as $item)
<article class="border border-line bg-surface rounded-lg p-4 space-y-3">
<div class="flex flex-wrap justify-between gap-2"><div><h2 class="font-semibold text-fg">{{ $item->user?->name ?? 'Trainer' }}</h2><p class="text-sm text-fg-muted">#{{ $item->id }} · {{ $item->type==='LEAVE'?'Leave · '.str_replace('_',' ',$item->leave_kind):'Weekly off change' }}</p></div><span class="text-sm text-fg-muted">{{ ucfirst(strtolower($item->status)) }}</span></div>
<p class="text-sm text-fg">{{ $item->start_date->format('d M Y') }} → {{ ($item->replacement_date??$item->end_date)->format('d M Y') }}</p>
<p class="text-sm text-fg-muted break-words">{{ $item->reason }}</p>
@if($item->status==='PENDING')
<div x-data="{reject:false}" class="border-t border-line pt-3 space-y-3">
<div class="flex gap-2 justify-end"><form method="POST" action="{{ route('app.schedule-requests.review',$item->id) }}">@csrf<input type="hidden" name="status" value="APPROVED"><button type="submit" class="rounded-lg px-4 py-2 text-sm font-semibold" style="background:#F5A524;color:#16130B">Approve</button></form><button type="button" @click="reject=!reject" class="rounded-lg border border-line px-4 py-2 text-sm text-red-500">Reject</button></div>
<form x-show="reject" x-cloak method="POST" action="{{ route('app.schedule-requests.review',$item->id) }}" class="space-y-2">@csrf<input type="hidden" name="status" value="REJECTED"><label class="block text-sm text-fg-muted">Rejection reason<textarea name="comment" required maxlength="1000" rows="3" class="mt-1 w-full rounded-lg p-3 bg-raised border border-line text-fg"></textarea></label><button type="submit" class="px-4 py-2 rounded-lg bg-red-600 text-white text-sm">Confirm rejection</button></form>
</div>
@else
<p class="text-xs text-fg-muted">Reviewed by {{ $item->reviewer?->name ?? 'Management' }} · {{ $item->reviewed_at?->format('d M Y, h:i A') }}</p>@if($item->review_comment)<p class="text-sm text-fg">Comment: {{ $item->review_comment }}</p>@endif
@endif
</article>
@empty<p class="p-8 text-center text-fg-muted">No requests found.</p>@endforelse
</div>{{ $requests->links() }}
</div></x-app-layout>