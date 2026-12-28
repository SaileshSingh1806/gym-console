<x-app-layout header="Daily cash closing">
    @php
        $symbol = $gym->currency_symbol ?: '₹';
        $money = fn ($value)=>$symbol.number_format($value/100,2);
        $input = 'bg-raised border-line rounded-lg text-sm max-w-full';
    @endphp
    <div class="max-w-4xl mx-auto space-y-5 text-sm text-fg">
        <h1 class="text-xl font-semibold">Daily cash closing</h1>
        <form class="flex items-center flex-wrap gap-3">
            <select class="{{ $input }}" name="branch" aria-label="Branch">
                @foreach($branches as $location)
                    <option value="{{ $location->id }}" @selected($branch==$location->id)>{{ $location->name }}</option>
                @endforeach
            </select>
            <input class="{{ $input }}" type="date" name="date" max="{{ $today }}" value="{{ $date }}" required>
            <button class="font-semibold border border-line rounded-lg px-4 py-2">View day</button>
            <a class="underline" href="{{ route('app.finance.register',['branch'=>$branch,'from'=>$date,'to'=>$date]) }}">Finance register</a>
        </form>
        @foreach($errors->all() as $error)
            <p class="text-red-500">{{ $error }}</p>
        @endforeach
        @if($unknown)
            <p class="font-semibold text-amber-600">Resolve the unidentified payment or split in the register before closing.</p>
        @endif
        @if($closed && ($receipts!=$closed->receipts || $refunds!=$closed->refunds || $expenses!=$closed->expenses))
            <p class="text-amber-600">The register changed after closing. Original expected cash was {{ $money($closed->expected) }}. Updated expected cash is {{ $money($closed->opening+$net) }}.</p>
        @endif
        <section class="grid sm:grid-cols-3 gap-3">
            @foreach(['Cash received'=>$receipts,'Cash refunds'=>$refunds,'Cash expenses'=>$expenses] as $label=>$value)
                <div class="bg-surface border border-line rounded-xl p-4"><div class="text-fg-muted">{{ $label }}</div><strong class="text-lg">{{ $money($value) }}</strong></div>
            @endforeach
        </section>
        @if($closed)
            <section class="rounded-xl bg-surface border border-line p-5 space-y-2">
                <h2 class="font-semibold">Closed · {{ $closed->closed_at }} · User #{{ $closed->closed_by }}</h2>
                <p>Opening {{ $money($closed->opening) }} · Expected {{ $money($closed->expected) }} · Counted {{ $money($closed->counted) }}</p>
                <p>Difference {{ $money($closed->variance) }} {{ $closed->notes }}</p>
            </section>
        @else
            <form method="post" action="{{ route('app.finance.closing',compact('branch','date')) }}" class="rounded-xl border border-line bg-surface p-5 space-y-4"
                x-data="{ net: {{ $net }}, opening: {{ Js::from(old('opening','')) }}, counted: {{ Js::from(old('counted','')) }}, get expected(){ return Math.round(Number(this.opening)*100)+this.net }, get difference(){ return Math.round(Number(this.counted)*100)-this.expected } }">
                @csrf
                <input type="hidden" name="register_snapshot" value="{{ $receipts }}:{{ $refunds }}:{{ $expenses }}">
                <p class="text-fg-muted">Expected cash includes the opening float plus cash received, less cash refunds and cash expenses. Saving records a snapshot without posting another transaction.</p>
                <div class="grid sm:grid-cols-2 gap-3">
                    @foreach(['opening'=>'Opening cash','counted'=>'Counted cash'] as $key=>$label)
                        <label>{{ $label }} ({{ $symbol }})<input class="{{ $input }} mt-1 block w-full" type="number" name="{{ $key }}" x-model="{{ $key }}" min="0" step="0.01" required></label>
                    @endforeach
                </div>
                <div class="font-semibold">Expected {{ $symbol }}<span x-text="(expected/100).toFixed(2)"></span>
                    <span x-show="counted !== ''"> · Difference {{ $symbol }}<span x-text="(difference/100).toFixed(2)"></span></span>
                </div>
                <textarea class="{{ $input }} w-full" name="notes" :required="difference !== 0" placeholder="Explain any shortage or excess">{{ old('notes') }}</textarea>
                <button @disabled($unknown) class="rounded-lg bg-amber-500 text-slate-950 font-semibold px-4 py-2 disabled:opacity-50">Save final closing</button>
            </form>
        @endif
        <h2 class="font-semibold">Recent closings</h2>
        @foreach($history as $entry)
            <a class="block border-b border-line pb-3" href="{{ route('app.finance.closing',['branch'=>$branch,'date'=>$entry->business_date]) }}">{{ $entry->business_date }} · Counted {{ $money($entry->counted) }} · Difference {{ $money($entry->variance) }}</a>
        @endforeach
    </div>
</x-app-layout>