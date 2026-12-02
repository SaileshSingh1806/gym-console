<x-app-layout header="Custom Diet Plans">
<div class="max-w-5xl mx-auto space-y-5 pb-24">
<div class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-semibold text-fg">Custom Diet Plans</h1><p class="text-sm text-fg-muted mt-1">Create branded nutrition documents with your own content.</p></div><div class="flex flex-wrap gap-2"><a href="{{ route('custom-diets.upload') }}" class="rounded-lg px-4 py-3 border border-line bg-surface text-fg text-sm font-medium">Upload PDF</a><a href="{{ route('custom-diets.create') }}" class="rounded-lg px-4 py-3 text-sm font-semibold" style="background:#F5A524;color:#16130B">Create custom plan</a></div></div>
@if(auth()->user()->role !== 'trainer')<nav class="gdh-tabs" aria-label="Diet plan type"><a class="gdh-tab" href="{{ route('app.diets.index') }}">Diet Plans</a><a class="gdh-tab" aria-current="page" href="{{ route('custom-diets.index') }}">Custom Diet Plans</a></nav>@else<a href="{{ route('trainer.workspace') }}" class="text-sm text-fg-muted">← Trainer workspace</a>@endif
@if(session('success'))<p class="text-sm text-fg">{{ session('success') }}</p>@endif
<div class="divide-y divide-line border border-line rounded-lg bg-surface">
@forelse($plans as $plan)
<article class="p-4 flex flex-wrap items-center justify-between gap-3"><div class="min-w-0"><h2 class="font-medium text-fg break-words">{{ $plan->title }}</h2><p class="text-sm text-fg-muted">{{ $plan->member?->full_name }} · {{ $plan->plan_date->format('d M Y') }} · {{ $plan->published_at?'Published':'Draft' }} · {{ $plan->pdf_path?'PDF':'Editable document' }}</p></div><div class="flex flex-wrap gap-2 text-sm">
<a class="border border-line rounded-lg px-3 py-2 text-fg" href="{{ route('custom-diets.document',$plan->id) }}">View</a>
@if(!$plan->pdf_path && (auth()->user()->role==='trainer'||auth()->user()->hasPermission('diets.edit')))<a class="border border-line rounded-lg px-3 py-2 text-fg" href="{{ route('custom-diets.edit',$plan->id) }}">Edit</a>@endif
@if(!$plan->pdf_path && (auth()->user()->role==='trainer'||auth()->user()->hasPermission('diets.create')))<form method="POST" action="{{ route('custom-diets.duplicate',$plan->id) }}">@csrf<button class="border border-line rounded-lg px-3 py-2 text-fg">Duplicate</button></form>@endif
@if(auth()->user()->role==='trainer'||auth()->user()->hasPermission('diets.delete'))<form method="POST" action="{{ route('custom-diets.destroy',$plan->id) }}" data-confirm="Delete this custom diet plan?">@csrf @method('DELETE')<button class="px-3 py-2 text-red-500">Delete</button></form>@endif
</div></article>
@empty<p class="p-8 text-center text-sm text-fg-muted">No custom diet plans yet.</p>@endforelse
</div>{{ $plans->links() }}
</div></x-app-layout>