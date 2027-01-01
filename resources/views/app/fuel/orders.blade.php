<x-app-layout header="My food orders">
    <div class="m-shop max-w-xl mx-auto member-text-fg space-y-4">
        <div class="flex items-center justify-between"><a href="{{ route('app.portal.fuel.index') }}" class="min-h-11 flex items-center member-text-accent">← Fuel Bar</a><a href="{{ route('app.portal.fuel.orders') }}" class="min-h-11 flex items-center member-text-accent">Refresh</a></div>
        <h1 class="text-2xl font-semibold">My food orders</h1>
        @if(session('success'))<p role="status" class="text-sm">{{ session('success') }}</p>@endif
        @if(session('error'))<p role="alert" class="text-sm text-rose-400">{{ session('error') }}</p>@endif
        @forelse($orders as $order)
        <article class="rounded-2xl border member-border-line member-bg-surface p-4 space-y-3" x-data="{busy:false,error:''}">
            <div class="flex justify-between gap-2"><div><p class="text-xs member-text-muted">Order #{{ $order->id }}</p><p class="font-semibold">{{ ucfirst(str_replace('_',' ',$order->status)) }}</p></div><p class="text-lg font-semibold">₹{{ number_format($order->amount_paise/100,2) }}</p></div>
            @foreach($lines->get($order->id, collect()) as $line)
            <div class="flex justify-between text-sm"><span>{{ $line->quantity }} × {{ $line->name }} @if($line->portion_label)<small class="block member-text-muted">{{ $line->portion_label }} @if($line->serving_weight) · {{ $line->serving_weight * $line->quantity }} g total @endif</small>@endif</span><span>₹{{ number_format($line->quantity*$line->unit_price_paise/100,2) }}</span></div>
            @endforeach
            @if($order->status === 'pending_payment')
                <p class="text-xs member-text-muted">If you have already been charged, do not retry payment before contacting the gym.</p>
                <button type="button" :disabled="busy" @click="busy=true;error='';window.fuelCheckout(@js(route('app.portal.fuel.resume',$order->reference))).catch(e=>error=e.message).finally(()=>busy=false)" class="min-h-11 w-full rounded-lg member-bg-brand member-text-on-brand font-semibold">Resume payment</button>
                @if($order->gateway_order_id)<form method="POST" action="{{ route('app.portal.fuel.reconcile',$order->reference) }}">@csrf<button class="min-h-11 w-full rounded-lg border member-border-line member-text-accent">Check payment status</button></form>@endif
                <form method="POST" action="{{ route('app.portal.fuel.cancel',$order->reference) }}" onsubmit="return confirm('Cancel this unpaid order?')">@csrf<button class="min-h-11 w-full rounded-lg border member-border-line text-rose-500">Cancel order</button></form>
                <p role="alert" x-text="error" class="text-sm text-rose-400"></p>
            @elseif($order->status==='cancelled' && $order->gateway_order_id)
                <form method="POST" action="{{ route('app.portal.fuel.reconcile',$order->reference) }}">@csrf<button class="min-h-11 w-full rounded-lg border member-border-line member-text-accent">Check payment status</button></form>
            @elseif($order->status==='payment_review')
                <p class="text-sm member-text-muted">Payment received after cancellation. Contact your gym for payment review. Do not pay again for this order.</p>
            @elseif(in_array($order->status,['paid','preparing','ready','collected'],true))
                <p class="text-xs member-text-muted">Payment confirmed (preview) · {{ $order->paid_at }}</p>
                <div class="grid grid-cols-4 gap-1 text-center text-xs member-text-muted">
                @foreach(['paid'=>'Paid','preparing'=>'Preparing','ready'=>'Ready','collected'=>'Collected'] as $state=>$label)
                <div class="space-y-1"><div class="h-1 rounded {{ array_search($state,['paid','preparing','ready','collected']) <= array_search($order->status,['paid','preparing','ready','collected']) ? 'member-bg-brand':'member-bg-raised' }}"></div><span>{{ $label }}</span></div>
                @endforeach
                </div>
                @if($order->status === 'ready' && $order->pickup_pin_encrypted)
                    <div class="rounded-xl member-bg-raised p-4 text-center"><p class="text-xs member-text-muted">YOUR PICKUP CODE</p><p class="text-3xl font-semibold tracking-widest">{{ \Illuminate\Support\Facades\Crypt::decryptString($order->pickup_pin_encrypted) }}</p><p class="text-xs member-text-muted">Show this at the counter.</p></div>
                @endif
            @endif
            <p class="text-sm font-semibold">Pickup: {{ $order->pickup_date ? \Carbon\Carbon::parse($order->pickup_date)->format('D, d M Y') : 'Not specified' }}</p>
            <p class="text-xs member-text-muted">{{ ['morning'=>'Morning','evening'=>'Evening','after'=>'Pickup after workout','asap'=>'Prepare now'][$order->pickup_preference] ?? 'Not specified' }} · {{ $order->created_at }}</p>
        </article>
        @empty
        <p class="text-center py-8 member-text-muted">No food orders yet.</p>
        @endforelse
        {{ $orders->links() }}
    </div>
    @include('app.fuel.checkout-script')
</x-app-layout>
