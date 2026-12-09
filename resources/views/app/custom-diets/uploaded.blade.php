@if($isMember)
@include('app.custom-diets.viewer', [
    'viewerTitle' => $plan->title,
    'viewerSubtitle' => 'Diet plan · '.$plan->plan_date->format('d M Y'),
    'viewerBack' => route('app.portal', ['tab' => 'diets']),
    'viewerDownload' => route('custom-diets.pdf', $plan->id, false),
    'viewerInline' => route('custom-diets.pdf', ['id'=>$plan->id, 'inline'=>1], false),
])
@else
<x-app-layout header="Diet Document"><div class="max-w-3xl mx-auto space-y-4 pb-24"><a href="{{ $isMember?route('app.portal', ['tab' => 'diets']):route('custom-diets.index') }}" class="text-sm text-fg-muted">← Back</a><h1 class="text-2xl font-semibold text-fg">{{ $plan->title }}</h1><p class="text-sm text-fg-muted">{{ $plan->member->full_name }} · {{ $plan->plan_date->format('d M Y') }}</p><div class="border border-line rounded-lg bg-surface p-5 space-y-3"><p class="text-sm text-fg">Branded PDF document</p><a href="{{ route('custom-diets.pdf',$plan->id) }}" class="inline-block rounded-lg px-4 py-3 font-semibold text-sm" style="background:#F5A524;color:#16130B">Download PDF</a>@if(!$isMember && (auth()->user()->role==='trainer'||auth()->user()->hasPermission('diets.edit')))<form method="POST" action="{{ route('custom-diets.upload.publish',$plan->id) }}">@csrf<input type="hidden" name="publish" value="{{ $plan->published_at?0:1 }}"><button class="border border-line rounded-lg px-4 py-2 text-sm text-fg">{{ $plan->published_at?'Unpublish':'Publish to member' }}</button></form>@endif</div></div></x-app-layout>
@endif
