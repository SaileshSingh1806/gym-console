<x-app-layout header="Fuel Bar">
<div class="max-w-7xl mx-auto space-y-6 p-2 sm:p-4">
    <header class="flex flex-wrap items-center justify-between gap-4">
        <div><p class="text-xs font-medium text-fg-muted tracking-wider uppercase">Operations / Fuel Bar</p><h1 class="text-3xl font-semibold tracking-tight mt-1">Fuel Bar</h1><p class="text-sm text-fg-muted mt-2">Food, orders and kitchen operations · {{ \App\Services\TenantContext::getBranch()?->name }}</p></div>
        <a href="{{ route('app.fuel.index',['tab'=>'menu','add'=>1]) }}" class="inline-flex items-center gap-2 rounded-xl bg-accent text-accent-on px-5 py-3 font-semibold">＋ Add food item</a>
    </header>
    @if(session('success'))<p role="status" class="rounded-xl border border-line bg-surface p-3">{{ session('success') }}</p>@endif
    @if($errors->any())<div role="alert" class="rounded-xl border border-rose-500 p-3">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    <nav aria-label="Fuel Bar sections" class="flex gap-5 overflow-x-auto border-b border-line">
        @foreach(['overview'=>'Overview','kitchen'=>'Kitchen orders','menu'=>'Food menu','history'=>'Order history','settings'=>'Settings'] as $key=>$label)
            <a href="{{ route('app.fuel.index',['tab'=>$key]) }}" @if($tab===$key) aria-current="page" @endif class="shrink-0 py-3 px-1 text-sm font-medium border-b-2 {{ $tab===$key?'border-accent text-accent-fg':'border-transparent text-fg-muted' }}">{{ $label }}</a>
        @endforeach
    </nav>
    @if($tab==='overview')
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach([['Test revenue today','₹'.number_format($revenue/100,2),'Verified test payments'],['Upcoming orders',$upcomingCount,'Next booking date'],['Menu items',$items->count(),'Branch catalog'],['Available servings',$items->filter(fn($i)=>$i->available && filled($i->portion_label))->sum('stock'),'Current inventory']] as $metric)
                <section class="rounded-2xl border border-line bg-surface p-5 space-y-2"><p class="text-sm text-fg-muted">{{ $metric[0] }}</p><p class="text-2xl sm:text-3xl font-semibold tabular-nums">{{ $metric[1] }}</p><p class="text-xs text-fg-muted">{{ $metric[2] }}</p></section>
            @endforeach
        </div>
        <section class="rounded-2xl border border-line bg-surface p-5 space-y-4">
            <div class="flex flex-wrap justify-between gap-3"><div><p class="text-xs font-semibold text-accent-fg uppercase tracking-wider">Next booking date</p><h2 class="text-2xl font-semibold mt-1">{{ \Carbon\Carbon::parse($nextDate)->format('l, d F') }}</h2><p class="text-sm text-fg-muted mt-1">Bookings close {{ $bookingCloses===$today?'today':'tomorrow' }} at 8 PM IST</p></div><a href="{{ route('app.fuel.index',['tab'=>'kitchen','period'=>'upcoming']) }}" class="self-start rounded-lg border border-line px-4 py-3 text-sm font-semibold text-accent-fg">View kitchen orders →</a></div>
            <div class="grid sm:grid-cols-2 gap-3">
                @foreach(['morning'=>'Morning','evening'=>'Evening'] as $key=>$label)
                    <div class="rounded-xl border border-line bg-canvas p-4 space-y-2"><div class="flex items-center gap-2"><svg aria-hidden="true" class="w-5 h-5 text-accent-fg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 18h18M12 3v4M5 6l2 2m10 0 2-2M7 14a5 5 0 0 1 10 0"/></svg><h3 class="font-semibold">{{ $label }}</h3></div><p class="text-2xl font-semibold">{{ $slotCounts[$key]['orders'] }} orders</p><p class="text-sm text-fg-muted">{{ $slotCounts[$key]['servings'] }} servings ordered</p></div>
                @endforeach
            </div>
        </section>
        @foreach(array_values(array_unique([$today, \Carbon\Carbon::parse($today)->addDay()->toDateString(), $nextDate])) as $sheetDate)
            @php
                $sheet = $preparationByDate->get($sheetDate,collect());
            @endphp
            @if($sheetDate === $nextDate || $sheet->isNotEmpty())
        <section class="rounded-2xl border border-line bg-surface p-5 space-y-4">
            <div class="flex justify-between items-center"><div><h2 class="text-lg font-semibold">Preparation summary</h2><p class="text-xs text-fg-muted mt-1">Confirmed orders for {{ \Carbon\Carbon::parse($sheetDate)->format('d M') }}</p></div></div>
            <div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="text-xs text-fg-muted border-b border-line"><tr><th class="py-3 pr-3">Food item</th><th class="text-right px-2">Morning</th><th class="text-right px-2">Evening</th><th class="text-right px-2">Other</th><th class="text-right pl-2">Total</th></tr></thead><tbody>
                @forelse($sheet as $row)
                    <tr class="border-b border-line"><td class="py-3 pr-3 font-medium">{{ $row['name'] }}</td><td class="text-right px-2">{{ $row['morning'] }}</td><td class="text-right px-2">{{ $row['evening'] }}</td><td class="text-right px-2">{{ $row['other'] }}</td><td class="text-right font-semibold">{{ $row['total'] }}</td></tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-fg-muted">No confirmed orders for this date yet.</td></tr>
                @endforelse
                @if($sheet->isNotEmpty())<tr class="font-semibold"><td class="py-3">Total servings</td><td class="text-right px-2">{{ $sheet->sum('morning') }}</td><td class="text-right px-2">{{ $sheet->sum('evening') }}</td><td class="text-right px-2">{{ $sheet->sum('other') }}</td><td class="text-right">{{ $sheet->sum('total') }}</td></tr>@endif
            </tbody></table></div><p class="text-xs text-fg-muted">Unpaid orders are excluded. Totals include confirmed, preparing, ready and collected orders.</p>
        </section>
            @endif
        @endforeach
        <section class="rounded-2xl border border-line bg-surface p-5 space-y-4"><div class="flex justify-between items-center"><h2 class="text-lg font-semibold">Menu availability</h2><a class="text-sm text-accent-fg" href="{{ route('app.fuel.index',['tab'=>'menu']) }}">Manage menu →</a></div>
            @forelse($items->take(5) as $item)
                <div class="flex items-center gap-3 border-b border-line pb-3">
                    @if($item->photo_path)<img src="{{ asset('storage/'.$item->photo_path) }}" alt="" class="w-16 h-16 rounded-xl object-cover">@else<div class="w-16 h-16 rounded-xl bg-canvas border border-line"></div>@endif
                    <div class="flex-1 min-w-0"><p class="font-semibold">{{ $item->name }}</p><p class="text-xs text-fg-muted">{{ $item->category }} · {{ $item->portion_label ?: 'Portion pending' }}</p><p class="text-sm {{ $item->available && $item->stock>0 && filled($item->portion_label)?'text-emerald-500':'text-fg-muted' }}">{{ $item->available && filled($item->portion_label)?$item->stock.' servings available':'Not orderable' }}</p></div><p class="font-semibold">₹{{ number_format($item->price_paise/100,2) }}</p>
                </div>
            @empty<p class="text-sm text-fg-muted">Add your first food item to get started.</p>@endforelse
        </section>
    @elseif($tab==='menu')
        <div class="flex items-center justify-between"><h2 class="text-xl font-semibold">Food menu</h2><p class="text-sm text-fg-muted">{{ $items->count() }} products</p></div>
        <details @if(request()->boolean('add') || old('_fuel_form')==='new') open @endif class="rounded-2xl border border-line bg-surface p-5"><summary class="cursor-pointer font-semibold text-accent-fg">＋ Add new food item</summary>@include('app.fuel.item-form',['item'=>null])</details>
        <div class="grid xl:grid-cols-2 gap-4">
            @forelse($items as $item)
                <article class="rounded-2xl border border-line bg-surface p-4 space-y-3">
                    <div class="flex gap-4 items-start">
                        @if($item->photo_path)<img src="{{ asset('storage/'.$item->photo_path) }}" alt="{{ $item->name }}" class="w-28 h-28 object-cover rounded-xl shrink-0">@else<div class="w-28 h-28 rounded-xl bg-canvas border border-line shrink-0 flex items-center justify-center text-xs text-fg-muted">No photo</div>@endif
                        <div class="flex-1 min-w-0 space-y-1"><p class="text-xs text-fg-muted">{{ $item->category }} · {{ ['veg'=>'Vegetarian','egg'=>'Egg','non_veg'=>'Non-vegetarian'][$item->dietary_type] ?? '' }}</p><h3 class="text-lg font-semibold break-words">{{ $item->name }}</h3><p class="text-sm text-fg-muted">{{ $item->portion_label ?: 'Portion pending' }}</p><p class="text-xl font-semibold">₹{{ number_format($item->price_paise/100,2) }}</p><p class="text-xs {{ $item->available && $item->stock>0 && filled($item->portion_label)?'text-emerald-500':'text-fg-muted' }}">{{ !$item->available?'Hidden':(!filled($item->portion_label)?'Portion pending':($item->stock>0?'Available':'Sold out')) }} · {{ $item->stock }} servings</p></div>
                    </div>
                    <details @if((string)old('_fuel_form')===(string)$item->id) open @endif class="border-t border-line pt-3"><summary class="cursor-pointer font-medium text-accent-fg text-sm">Edit food item</summary>@include('app.fuel.item-form',['item'=>$item])</details>
                </article>
            @empty<p class="text-fg-muted">No food items added yet.</p>@endforelse
        </div>
    @elseif(in_array($tab,['kitchen','history'],true))
        <div class="flex justify-between items-center gap-3"><h2 class="text-xl font-semibold">{{ $tab==='kitchen'?'Kitchen orders':'Order history' }}</h2><a href="{{ request()->fullUrl() }}" class="text-sm text-accent-fg">Refresh</a></div>
        @if($tab==='kitchen')
            <div class="flex gap-2 flex-wrap">
                @foreach(['today'=>'Today','upcoming'=>'Upcoming','overdue'=>'Overdue / unscheduled'] as $key=>$label)
                    <a href="{{ route('app.fuel.index',['tab'=>'kitchen','period'=>$key,'slot'=>$slot]) }}" class="rounded-lg border border-line px-4 py-2 text-sm {{ $period===$key?'bg-accent text-accent-on font-semibold':'bg-surface text-fg-muted' }}">{{ $label }}</a>
                @endforeach
            </div>
            <p class="text-sm text-fg-muted">{{ $period==='upcoming'?'All future collections':($period==='overdue'?'Uncollected past or legacy orders':\Carbon\Carbon::parse($today)->format('l, d F')) }}</p>
            <div class="flex gap-2 flex-wrap">@foreach(['all'=>'All shifts','morning'=>'Morning','evening'=>'Evening'] as $key=>$label)<a href="{{ route('app.fuel.index',['tab'=>'kitchen','period'=>$period,'slot'=>$key]) }}" class="rounded-full border border-line px-4 py-2 text-sm {{ $slot===$key?'bg-accent text-accent-on':'bg-surface text-fg-muted' }}">{{ $label }}</a>@endforeach</div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">@foreach(['paid'=>'Confirmed','preparing'=>'Preparing','ready'=>'Ready','collected'=>'Collected'] as $key=>$label)<div class="rounded-xl border border-line bg-surface p-4"><p class="text-xs text-fg-muted">{{ $label }}</p><p class="text-2xl font-semibold">{{ $statusCounts->get($key,0) }}</p></div>@endforeach</div>
        @else
            <form method="GET" action="{{ route('app.fuel.index') }}" class="flex flex-wrap gap-3 items-end rounded-xl border border-line bg-surface p-4"><input type="hidden" name="tab" value="history"><label class="text-sm">Ordered from<input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="block rounded-lg border border-line bg-canvas p-2 mt-1"></label><label class="text-sm">Ordered to<input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="block rounded-lg border border-line bg-canvas p-2 mt-1"></label><button class="rounded-lg bg-accent text-accent-on px-4 py-2">Filter</button><a class="p-2 text-sm text-fg-muted" href="{{ route('app.fuel.index',['tab'=>'history']) }}">Clear</a></form>
        @endif
        @forelse($orders as $order)
            @include('app.fuel.admin-order',['order'=>$order])
        @empty
            <section class="rounded-2xl border border-line bg-surface p-10 text-center space-y-2"><svg aria-hidden="true" class="w-10 h-10 mx-auto text-fg-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6m-6 4h6"/></svg><h3 class="font-semibold">No orders yet</h3><p class="text-sm text-fg-muted">Orders matching this view will appear here.</p></section>
        @endforelse
        {{ $orders->links() }}
    @else
        <h2 class="text-xl font-semibold">Fuel Bar settings</h2>
        <section class="rounded-2xl border border-line bg-surface p-5 space-y-4">
            <h3 class="text-lg font-semibold">Collection schedule</h3><p class="text-sm text-fg-muted">Set collection hours for this branch. Members see these times in their cart.</p>
            <form method="POST" action="{{ route('app.fuel.schedule.save') }}" class="space-y-4">@csrf
                @foreach(['morning'=>'Morning','evening'=>'Evening'] as $key=>$label)
                    <fieldset class="rounded-xl border border-line p-3"><legend class="px-2 font-semibold text-sm">{{ $label }}</legend><div class="grid grid-cols-2 gap-3">@foreach(['start'=>'Start time','end'=>'End time'] as $edge=>$caption)<label class="text-sm">{{ $caption }}<input required type="time" name="{{ $key.'_'.$edge }}" value="{{ old($key.'_'.$edge,$hours[$key.'_'.$edge] ?? '') }}" class="block w-full bg-canvas border border-line rounded-lg p-3 mt-1"></label>@endforeach</div></fieldset>
                @endforeach
                <div class="flex justify-between text-sm border-t border-line pt-3"><span class="text-fg-muted">Booking cutoff</span><strong>8 PM IST</strong></div><p class="text-xs text-fg-muted">Next-day preorders only; after cutoff, booking opens for the following day.</p>
                <button class="rounded-xl bg-accent text-accent-on px-5 py-3 font-semibold">Save collection hours</button>
            </form>
        </section>
        <section class="rounded-2xl border border-line bg-surface p-5 space-y-4">
            <div class="flex justify-between items-center"><h3 class="text-lg font-semibold">Online payments</h3><span class="text-xs text-fg-muted">{{ $paymentReady?'Test account configured':'Not connected' }}</span></div>
            <p class="text-sm text-fg-muted">Razorpay · This gym's own merchant account. Test mode only until live payment safeguards are completed.</p>
            <p class="text-xs text-fg-muted break-all">Webhook URL: {{ url('/api/fuel/webhook/'.$tenant->id) }} · payment.captured</p>
            @unless($paymentReady)
                <form method="POST" action="{{ route('app.fuel.configure') }}" class="space-y-3">@csrf
                    <label class="block text-sm">Merchant key ID<input required name="key" autocomplete="off" placeholder="rzp_test_… or rzp_live_…" class="block w-full rounded-lg border border-line bg-canvas p-3 mt-1"></label>
                    <label class="block text-sm">Merchant key secret<input required type="password" name="password" autocomplete="new-password" class="block w-full rounded-lg border border-line bg-canvas p-3 mt-1"></label>
                    <label class="block text-sm">Webhook signing secret (required for live)<input type="password" name="webhook_password" autocomplete="new-password" class="block w-full rounded-lg border border-line bg-canvas p-3 mt-1"></label>
                    <button class="rounded-xl bg-accent text-accent-on px-5 py-3 font-semibold">Verify and save account</button>
                </form>
            @endunless
        </section>
    @endif
</div>
</x-app-layout>
