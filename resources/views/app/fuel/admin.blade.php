<x-app-layout header="Fuel Bar">
    <div class="max-w-6xl mx-auto space-y-6">
        <header class="space-y-2"><p class="text-sm text-fg-muted">Food &amp; nutrition · Selected branch</p><h1 class="text-3xl font-semibold tracking-tight">Fuel Bar Management</h1><p class="text-sm text-fg-muted">Manage your menu, stock and pickup orders.</p></header>
        @if(session('success'))<p role="status" class="rounded-xl border border-line p-3">{{ session('success') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-xl border border-rose-500 p-3">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="rounded-xl bg-surface border border-line p-4"><p class="text-xs text-fg-muted">Today's test revenue</p><p class="text-2xl font-semibold">₹{{ number_format($revenue/100,2) }}</p></div>
            <div class="rounded-xl bg-surface border border-line p-4"><p class="text-xs text-fg-muted">Menu items</p><p class="text-2xl font-semibold">{{ $items->count() }}</p></div>
            <div class="rounded-xl bg-surface border border-line p-4"><p class="text-xs text-fg-muted">Available items</p><p class="text-2xl font-semibold">{{ $items->where('available',true)->where('stock','>',0)->count() }}</p></div>
            <div class="rounded-xl bg-surface border border-line p-4"><p class="text-xs text-fg-muted">Orders</p><p class="text-2xl font-semibold">{{ $orders->total() }}</p></div>
        </div>
        <details class="rounded-xl border border-line bg-surface p-4">
            <summary class="cursor-pointer font-semibold">Razorpay test account · {{ $paymentReady ? 'Configured' : 'Not configured' }}</summary>
            <p class="text-sm text-fg-muted mt-3">Use this gym's own Razorpay test credentials. Live mode is intentionally disabled until reconciliation and refund handling are verified. Account changes after the first order require support.</p>
            @unless($paymentReady)
            <form method="POST" action="{{ route('app.fuel.configure') }}" class="grid sm:grid-cols-2 gap-3 mt-4">@csrf
                <label class="text-sm">Test key ID<input required name="key" autocomplete="off" placeholder="rzp_test_…" class="block w-full rounded-lg border border-line bg-canvas p-3 mt-1"></label>
                <label class="text-sm">Test key secret<input required type="password" name="password" autocomplete="new-password" class="block w-full rounded-lg border border-line bg-canvas p-3 mt-1"></label>
                <button type="submit" class="rounded-lg bg-accent text-accent-on font-semibold p-3">Save test account</button>
            </form>
            @endunless
        </details>
        <section class="space-y-3">
            <h2 class="text-xl font-semibold">Menu management</h2>
            <details class="rounded-xl border border-line bg-surface p-4">
                <summary class="cursor-pointer font-semibold">+ Add food item</summary>
                @include('app.fuel.item-form',['item'=>null])
            </details>
            @foreach($items as $item)
            <details class="rounded-xl border border-line bg-surface p-4">
                <summary class="cursor-pointer"><span class="font-semibold">{{ $item->name }}</span> · ₹{{ number_format($item->price_paise/100,2) }} · {{ $item->stock }} in stock · {{ $item->available?'Available':'Hidden' }}</summary>
                @if($item->photo_path)<img src="{{ asset('storage/'.$item->photo_path) }}" alt="{{ $item->name }}" class="w-28 h-28 object-cover rounded-xl mt-3">@endif
                @include('app.fuel.item-form',['item'=>$item])
            </details>
            @endforeach
        </section>
        <section class="space-y-3">
            <form method="GET" action="{{ route('app.fuel.index') }}" class="flex gap-2 items-end flex-wrap"><label class="text-sm">Pickup date<input type="date" name="pickup_date" value="{{ $pickupFilter }}" class="block rounded-lg bg-canvas border border-line p-2"></label><button class="rounded-lg border border-line p-2">Filter</button><a href="{{ route('app.fuel.index') }}" class="p-2 text-sm">All dates</a></form>
            <div class="flex justify-between items-center"><h2 class="text-xl font-semibold">Kitchen orders</h2><a href="{{ route('app.fuel.index') }}" class="text-sm text-accent-fg">Refresh orders</a></div>
            @forelse($orders as $order)
                <article class="rounded-xl border border-line bg-surface p-4 space-y-3">
                    <div class="flex justify-between gap-3"><div><h3 class="font-semibold">#{{ $order->id }} · {{ ucfirst(str_replace('_',' ',$order->status)) }}</h3><p class="text-xs text-fg-muted">Member #{{ $order->member_id }} · {{ $order->created_at }}</p></div><p class="font-semibold">₹{{ number_format($order->amount_paise/100,2) }}</p></div>
                    @foreach($lines->get($order->id,collect()) as $line)<p class="text-sm">{{ $line->quantity }} × {{ $line->name }} @if($line->portion_label) · {{ $line->portion_label }} @endif</p>@endforeach
                    <p class="font-semibold">Pickup: {{ $order->pickup_date ? \Carbon\Carbon::parse($order->pickup_date)->format('D, d M Y') : 'Not specified' }}</p>
                    <p class="text-sm text-fg-muted">{{ ['morning'=>'Morning','evening'=>'Evening','after'=>'Pickup after workout','asap'=>'Prepare now'][$order->pickup_preference] ?? 'Not specified' }}</p>
                    @if($order->preparation_note)<p class="text-sm">Instructions: {{ $order->preparation_note }}</p>@endif
                    @php
                        $next = ['paid'=>'preparing','preparing'=>'ready','ready'=>'collected'][$order->status] ?? null;
                    @endphp
                    @if($next && (!$order->pickup_date || $order->pickup_date <= now('Asia/Kolkata')->toDateString()))
                        <form action="{{ route('app.fuel.status',$order->id) }}" method="POST" class="flex gap-2 flex-wrap">@csrf<input type="hidden" name="status" value="{{ $next }}">
                        @if($next==='collected')<input name="pin" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="Pickup code" class="rounded-lg border border-line bg-canvas p-2">@endif
                        <button class="rounded-lg bg-accent text-accent-on p-3 text-sm font-semibold">{{ ['preparing'=>'Start preparing','ready'=>'Mark ready','collected'=>'Verify & collect'][$next] }}</button></form>
                    @endif
                </article>
            @empty
                <p class="rounded-xl border border-line p-6 text-fg-muted">No orders for this branch.</p>
            @endforelse
            {{ $orders->links() }}
        </section>
    </div>
</x-app-layout>
