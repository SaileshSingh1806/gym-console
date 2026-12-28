<x-app-layout header="Enquiry history">
    @php
        $a = $lead->acquisition ?? [];
        $zone = $tenant->timezone ?: config('app.timezone');
        $input = 'rounded-lg border-line bg-raised text-sm w-full';
        $timeline = $events->map(fn ($e)=>[\Carbon\Carbon::parse($e->occurred_at)->tz($zone)->format('Y-m-d H:i'),$e->kind,$e->details,$e->actor]);
        $timeline->push([$lead->enquired_at?->copy()->tz($zone)->format('Y-m-d H:i'),'Enquiry',$a['mode'] ?? $lead->source,null]);
        if ($lead->journey->joined) $timeline->push([$lead->journey->joined->toDateString(),'Joined',$lead->journey->plan?->plan?->name,null]);
        foreach ($lead->journey->receipts as $receipt) {
            $timeline->push([$receipt->payment_date?->toDateString(),'Payment received',$receipt->invoice_number.' · '.$receipt->payment_method.' · '.number_format($receipt->amount,2),$receipt->received_by_user_id ? 'Staff #'.$receipt->received_by_user_id : null]);
        }
    @endphp
    <div class="max-w-5xl mx-auto space-y-5 text-sm text-fg">
        <div class="flex gap-4 flex-wrap items-center">
            <a href="{{ route('app.crm.enquiries') }}">← Enquiries</a>
            <a href="{{ route('crm.insights') }}">Follow-ups</a>
            <a href="{{ route('app.leads.edit',$lead->id) }}">Edit enquiry</a>
            @if($lead->converted_member_id)
                <a class="underline" href="{{ route('app.members.show',$lead->converted_member_id) }}">Member profile</a>
            @else
                <a class="rounded-lg bg-fg text-surface px-4 py-2" href="{{ route('app.members.create',['lead_id'=>$lead->id]) }}">Join member</a>
            @endif
        </div>
        <section class="bg-surface border border-line rounded-xl p-5 space-y-3">
            <h1 class="text-xl font-semibold">{{ $lead->name }} · {{ $lead->journey->state }}</h1>
            <p>{{ $lead->phone }} · {{ $lead->assignedTo?->name ?? 'Unassigned' }} · {{ $lead->city }}</p>
            @include('app.crm.journey-row',['prospect'=>$lead])
            <p>{{ $a['mode'] ?? '' }} · {{ $directory->get(str_replace('custom_','',$lead->source ?? ''))?->name ?? $lead->source }} · {{ $a['detail'] ?? '' }} {{ $a['context'] ?? '' }}
                {{ $directory->get($a['campaign'] ?? null)?->name }} {{ $directory->get($a['influencer'] ?? null)?->name }}</p>
            <p>Interest · {{ $lead->membershipPlan?->name ?? 'Undecided' }} · {{ $lead->member_count ?: 1 }} person(s) · {{ $a['goal'] ?? '' }} · Trial required {{ $a['trial'] ?? '—' }}</p>
            <p>List price {{ $a['list_price'] ?? '—' }} · Offered {{ $lead->estimated_value ?? '—' }} · Net collected {{ number_format($lead->net_collection,2) }}</p>
            <p>Expected joining {{ $a['expected'] ?? '—' }} · Next follow-up {{ $lead->follow_up_date?->toDateString() ?? '—' }} {{ $a['time'] ?? '' }}</p>
            <p>{{ $lead->remarks }} {{ $lead->notes !== $lead->remarks ? $lead->notes : '' }}</p>
        </section>
        @if(!$lead->converted_member_id && auth()->user()->hasPermission('crm.leads.edit'))
            <form action="{{ route('crm.contact',$lead->id) }}" method="post" class="grid sm:grid-cols-2 gap-3 p-5 bg-surface rounded-xl border border-line">
                @csrf
                @foreach($errors->all() as $error)
                    <p class="text-red-500">{{ $error }}</p>
                @endforeach
                <label>Activity<select class="{{ $input }}" name="kind">
                    @foreach(['Call','WhatsApp','Visit','Offer','Follow-up','Lost','Reopen'] as $kind)
                        <option @selected($lead->status==='LOST' && $kind==='Reopen')>{{ $kind }}</option>
                    @endforeach
                </select></label>
                <label>New offer<input class="{{ $input }}" type="number" min="0" step=".01" name="offer"></label>
                <label>Next follow-up<input class="{{ $input }}" type="date" name="follow_up_date" value="{{ $lead->follow_up_date?->toDateString() }}"></label>
                <label>Time<input class="{{ $input }}" type="time" name="time" value="{{ $a['time'] ?? '10:00' }}"></label>
                <label>Lost reason<input class="{{ $input }}" name="reason" placeholder="Price, distance, timing…"></label>
                <label>Activity notes<input class="{{ $input }}" name="details" required maxlength="1000"></label>
                <button class="border border-line rounded-lg p-2 font-semibold">Save activity</button>
            </form>
        @endif
        <h2 class="font-semibold">Activity timeline</h2>
        @foreach($timeline->sortByDesc(0) as [$when,$title,$body,$actor])
            <article class="border-l-2 border-line pl-4">
                <p class="text-xs text-fg-muted">{{ $when }} {{ $actor }}</p>
                <h3 class="font-semibold">{{ $title }}</h3>
                <p class="break-words">{{ $body }}</p>
            </article>
        @endforeach
    </div>
</x-app-layout>
