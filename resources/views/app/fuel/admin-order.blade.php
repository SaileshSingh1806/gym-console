<article class="rounded-2xl border border-line bg-surface p-5 space-y-4">
    <div class="flex flex-wrap justify-between gap-3">
        <div><p class="text-xs text-fg-muted">ORDER #{{ $order->id }}</p><h3 class="text-lg font-semibold">{{ $members->get($order->member_id)?->full_name ?? 'Member #'.$order->member_id }}</h3><p class="text-xs text-fg-muted">{{ $order->created_at }}</p></div>
        <div class="text-right"><p class="font-semibold">₹{{ number_format($order->amount_paise/100,2) }}</p><span class="inline-block rounded-md border border-line px-2 py-1 text-xs mt-1">{{ ['paid'=>'Confirmed','pending_payment'=>'Awaiting payment','preparing'=>'Preparing','ready'=>'Ready','collected'=>'Collected'][$order->status] ?? ucfirst($order->status) }}</span></div>
    </div>
    <div class="rounded-xl bg-canvas border border-line p-3 flex flex-wrap gap-3 justify-between text-sm">
        <div><p class="text-xs text-fg-muted">Collection date</p><p class="font-semibold">{{ $order->pickup_date ? \Carbon\Carbon::parse($order->pickup_date)->format('D, d M Y') : 'Not specified' }}</p></div>
        <div><p class="text-xs text-fg-muted">Collection slot</p><p class="font-semibold">{{ ['morning'=>'Morning','evening'=>'Evening','after'=>'After workout (legacy)','asap'=>'Prepare now (legacy)'][$order->pickup_preference] ?? 'Not specified' }}</p></div>
    </div>
    <div class="space-y-2">
        @foreach($lines->get($order->id,collect()) as $line)
            <div class="flex justify-between gap-3 text-sm"><div><p class="font-medium">{{ $line->quantity }} × {{ $line->name }}</p>@if($line->portion_label)<p class="text-xs text-fg-muted">{{ $line->portion_label }}</p>@endif</div><span>₹{{ number_format($line->quantity*$line->unit_price_paise/100,2) }}</span></div>
        @endforeach
    </div>
    @if($order->preparation_note)<p class="rounded-lg border border-line p-3 text-sm"><strong>Instructions:</strong> {{ $order->preparation_note }}</p>@endif
    @if($tab==='history')
        <div class="text-xs text-fg-muted border-t border-line pt-3 space-y-1"><p>{{ $order->paid_at ? 'Test payment confirmed: '.$order->paid_at : 'Payment not confirmed' }}</p>@if($order->gateway_payment_id)<p>Payment reference: {{ $order->gateway_payment_id }}</p>@endif</div>
    @endif
    @php
        $next = ['paid'=>'preparing','preparing'=>'ready','ready'=>'collected'][$order->status] ?? null;
    @endphp
    @if($tab==='kitchen' && $next && (!$order->pickup_date || $order->pickup_date <= $today))
        <form action="{{ route('app.fuel.status',$order->id) }}" method="POST" class="flex flex-wrap items-center gap-2 border-t border-line pt-3">@csrf
            <input type="hidden" name="status" value="{{ $next }}">
            @if($next==='collected')<label class="text-sm">Pickup code<input name="pin" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="6-digit code" class="block rounded-lg border border-line bg-canvas p-2"></label>@endif
            <button class="rounded-xl bg-accent text-accent-on px-4 py-3 text-sm font-semibold">{{ ['preparing'=>'Start preparing','ready'=>'Mark ready','collected'=>'Verify & collect'][$next] }}</button>
        </form>
    @endif
</article>
