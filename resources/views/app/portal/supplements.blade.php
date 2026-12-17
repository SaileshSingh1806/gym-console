<x-app-layout header="Supplements Store">
    @include('app.portal.partials.member-theme')
    <div class="member-portal-theme min-h-screen">
        <main class="max-w-3xl mx-auto px-4 py-5 pb-24 space-y-5">
            <div class="flex items-center justify-between gap-3">
                <a href="{{ route('app.portal.index') }}" class="inline-flex min-h-11 items-center text-sm font-medium member-text-accent">← Back to Home</a>
                <span class="text-xs member-text-muted">{{ $items->count() }} {{ Str::plural('product', $items->count()) }}</span>
            </div>

            @if(session('success'))
                <div role="status" class="rounded-xl border member-border-brand member-bg-brand-5 p-3.5 text-sm member-text-fg">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div role="alert" class="rounded-xl border border-rose-500/40 bg-rose-500/10 p-3.5 text-sm text-rose-400">{{ $errors->first() }}</div>
            @endif

            @if($items->isEmpty())
                <div class="rounded-2xl border member-border-line member-bg-surface p-8 text-center space-y-1">
                    <p class="text-base font-semibold member-text-fg">No supplements listed yet</p>
                    <p class="text-xs member-text-muted">Check with gym reception for available protein &amp; supplements.</p>
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    @foreach($items as $item)
                        <article class="rounded-2xl border member-border-line member-bg-surface overflow-hidden flex flex-col justify-between">
                            <div>
                                @if($item->image_path)
                                    <img src="{{ Storage::url($item->image_path) }}" alt="{{ $item->name }}" class="w-full h-44 object-cover bg-black/20">
                                @else
                                    <div class="w-full h-36 member-bg-raised flex items-center justify-center member-text-accent">
                                        <svg aria-hidden="true" class="w-12 h-12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6v3l2 2v11a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V8l2-2V3z"/><path d="M9 12h6"/></svg>
                                    </div>
                                @endif
                                <div class="p-4 space-y-1.5">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            @if($item->brand)
                                                <p class="text-[11px] font-semibold uppercase tracking-wide member-text-accent">{{ $item->brand }}</p>
                                            @endif
                                            <h2 class="text-base font-semibold member-text-fg">{{ $item->name }}</h2>
                                        </div>
                                        <span class="text-base font-bold member-text-fg shrink-0">₹{{ number_format((float) $item->selling_price, 0) }}</span>
                                    </div>
                                    @if($item->size_label)
                                        <p class="text-xs member-text-muted">{{ $item->size_label }}</p>
                                    @endif
                                    @if($item->description)
                                        <p class="text-xs member-text-muted line-clamp-2">{{ $item->description }}</p>
                                    @endif
                                </div>
                            </div>

                            <div class="px-4 pb-4 pt-1">
                                @if($item->stock_quantity > 0)
                                    <form method="POST" action="{{ route('app.portal.supplements.order') }}" class="flex items-center gap-2" onsubmit="return confirm('Reserve this supplement for gym pickup?')">
                                        @csrf
                                        <input type="hidden" name="inventory_item_id" value="{{ $item->id }}">
                                        <select name="quantity" class="min-h-11 rounded-lg border member-border-line member-bg-raised px-2.5 text-sm member-text-fg">
                                            @for($q = 1; $q <= min(5, $item->stock_quantity); $q++)
                                                <option value="{{ $q }}">{{ $q }}</option>
                                            @endfor
                                        </select>
                                        <button type="submit" class="min-h-11 flex-1 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold px-3">
                                            Reserve · Pay at Gym
                                        </button>
                                    </form>
                                @else
                                    <div class="min-h-11 rounded-lg border member-border-line member-bg-raised flex items-center justify-center text-xs font-semibold member-text-muted">
                                        Out of Stock
                                    </div>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif

            @if($orders->isNotEmpty())
                <section class="space-y-2.5 pt-2">
                    <h2 class="text-base font-semibold member-text-fg">My Supplement Orders</h2>
                    <div class="space-y-2">
                        @foreach($orders as $order)
                            <div class="rounded-xl border member-border-line member-bg-surface p-3.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold member-text-fg truncate">{{ $order->item?->name ?? 'Supplement' }} × {{ $order->quantity }}</p>
                                    <p class="text-xs member-text-muted">{{ $order->reference }} · {{ $order->created_at->format('d M Y, g:i A') }}</p>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-sm font-bold member-text-fg">₹{{ number_format((float) $order->total_amount, 0) }}</p>
                                    <p class="text-[11px] font-semibold {{ $order->order_status === 'COMPLETED' ? 'text-emerald-400' : ($order->order_status === 'CANCELLED' ? 'text-rose-400' : 'member-text-accent') }}">
                                        {{ $order->order_status }} · {{ $order->payment_status }}
                                    </p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </main>
    </div>
</x-app-layout>
