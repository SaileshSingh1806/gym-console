<x-app-layout header="Supplements Store">
    @include('app.portal.partials.member-theme')
    @php
        $brands = $items->pluck('brand')->filter()->unique()->sort()->values();
        $storeItems = $items->map(fn ($item) => [
            'id' => $item->id,
            'name' => $item->name,
            'brand' => $item->brand,
            'size_label' => $item->size_label,
            'description' => $item->description,
            'image_url' => $item->image_path ? Storage::url($item->image_path) : null,
            'selling_price' => (float) $item->selling_price,
            'stock_quantity' => (int) $item->stock_quantity,
        ])->values();
    @endphp
    <div class="member-portal-theme min-h-screen"
        x-data="{
            items: {{ Js::from($storeItems) }},
            search: '',
            selectedBrand: 'all',
            detailItem: null,
            confirmOrder: null,
            qtyById: {},
            getQty(id) {
                return this.qtyById[id] || 1;
            },
            incQty(id, max) {
                const cur = this.getQty(id);
                if (cur < Math.min(5, max)) this.qtyById[id] = cur + 1;
            },
            decQty(id) {
                const cur = this.getQty(id);
                if (cur > 1) this.qtyById[id] = cur - 1;
            },
            openConfirm(item) {
                const qty = this.getQty(item.id);
                this.detailItem = null;
                this.confirmOrder = {
                    item,
                    qty,
                    total: Number(item.selling_price || 0) * qty
                };
            },
            get filtered() {
                const q = this.search.trim().toLowerCase();
                return this.items.filter(item => {
                    if (this.selectedBrand !== 'all' && item.brand !== this.selectedBrand) return false;
                    if (q && !(item.name || '').toLowerCase().includes(q) && !(item.brand || '').toLowerCase().includes(q) && !(item.size_label || '').toLowerCase().includes(q)) return false;
                    return true;
                });
            },
            formatPrice(val) {
                return '₹' + Number(val || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 });
            }
        }">
        <main class="max-w-5xl mx-auto px-4 py-5 pb-24 space-y-5">
            <!-- Top Store Bar -->
            <div class="flex items-center justify-between gap-3">
                <a href="{{ route('app.portal') }}" class="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold member-text-accent">
                    <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
                    <span>Home</span>
                </a>
                @if($orders->isNotEmpty())
                    <a href="#my-supplement-orders" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border member-border-line member-bg-surface text-xs font-semibold member-text-fg">
                        <span>My Orders</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] member-bg-brand member-text-on-brand">{{ $orders->count() }}</span>
                    </a>
                @endif
            </div>

            @if($items->isNotEmpty())
            <!-- Store Hero / Search -->
            <div class="rounded-2xl border member-border-line member-bg-surface p-4 sm:p-5 space-y-3.5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider member-bg-brand-5 member-text-accent">
                            100% Authentic · Gym Pickup
                        </span>
                        <h1 class="text-xl sm:text-2xl font-bold member-text-fg mt-1.5 tracking-tight">Supplements Store</h1>
                        <p class="text-xs member-text-muted mt-0.5">Order online and pick up directly at gym reception.</p>
                    </div>
                    <span class="text-xs font-semibold member-text-muted shrink-0" x-text="filtered.length + (filtered.length === 1 ? ' product' : ' products')"></span>
                </div>

                <!-- Search -->
                <div class="relative">
                    <svg aria-hidden="true" class="w-4 h-4 member-text-muted absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <input type="search" x-model="search" placeholder="Search whey protein, creatine, brand, flavour..."
                        class="w-full min-h-11 pl-10 pr-4 rounded-xl border member-border-line member-bg-raised text-sm member-text-fg placeholder:member-text-muted focus:outline-none focus:member-border-brand">
                </div>

                @if($brands->isNotEmpty())
                    <div class="flex items-center gap-2 overflow-x-auto pb-0.5">
                        <button type="button" @click="selectedBrand = 'all'"
                            :class="selectedBrand === 'all' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted border member-border-line'"
                            class="min-h-8 px-3 rounded-full text-xs font-semibold shrink-0 transition-colors">
                            All Brands
                        </button>
                        @foreach($brands as $brand)
                            <button type="button" @click="selectedBrand = {{ Js::from($brand) }}"
                                :class="selectedBrand === {{ Js::from($brand) }} ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted border member-border-line'"
                                class="min-h-8 px-3 rounded-full text-xs font-semibold shrink-0 transition-colors">
                                {{ $brand }}
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
            @endif

            @if(session('success'))
                <div role="status" class="rounded-2xl border border-emerald-500/35 bg-emerald-500/10 p-4 flex items-start gap-3 shadow-sm">
                    <div class="w-9 h-9 rounded-full bg-emerald-500/20 text-emerald-500 flex items-center justify-center shrink-0">
                        <svg aria-hidden="true" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20 6L9 17l-5-5"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold member-text-fg">Order Confirmed!</p>
                        <p class="text-xs member-text-muted mt-0.5">{{ session('success') }}</p>
                    </div>
                    <a href="#my-supplement-orders" class="text-xs font-bold member-text-accent shrink-0 self-center">View Order →</a>
                </div>
            @endif
            @if($errors->any())
                <div role="alert" class="rounded-xl border border-rose-500/40 bg-rose-500/10 p-3.5 text-sm text-rose-400">{{ $errors->first() }}</div>
            @endif

            <!-- E-Commerce Product Grid -->
            @if($items->isEmpty())
                <style>
                    .supp-empty { text-align:center; padding:clamp(36px,9vh,88px) 12px 40px }
                    .supp-empty svg { display:block; margin:auto; width:184px; max-width:100% }
                    .supp-empty h2 { font-size:21px; line-height:1.25; letter-spacing:-.6px; margin:28px 0 10px; font-weight:700 }
                    .supp-empty p { font-size:14px; line-height:1.6; max-width:280px; margin:auto }
                    .supp-empty a { display:inline-flex; align-items:center; justify-content:center; margin-top:26px; min-height:46px; border-radius:12px; padding:0 26px; font-size:14px; font-weight:700 }
                </style>
                <h1 class="member-text-fg" style="font-size:28px;letter-spacing:-1px;font-weight:750;line-height:1.2">Supplement Store</h1>
                <section class="supp-empty member-text-fg">
                    <svg viewBox="0 0 184 142" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                        <circle cx="92" cy="75" r="65" fill="rgb(var(--member-raised))" stroke="none"/>
                        <path d="M10 128H174" opacity=".4"/>
                        <g fill="rgb(var(--member-surface))">
                            <path d="M106 49h48l-6 74q0 5-6 5h-24q-6 0-6-5Z"/>
                            <rect x="103" y="40" width="54" height="10" rx="4"/>
                            <path d="M110 40l6-12h17v-7h13v19Z"/>
                            <path d="M44 47v7q-12 6-12 15v50q0 9 9 9h59q9 0 9-9V69q0-9-12-15v-7Z"/>
                            <rect x="39" y="33" width="63" height="15" rx="4"/>
                        </g>
                        <path d="M47 37v7m6-7v7m6-7v7m6-7v7m6-7v7m6-7v7m6-7v7m6-7v7m6-7v7M32 72h77M32 113h77" opacity=".45"/>
                        <g class="member-text-accent">
                            <path d="M53 103l12-21h9l-12 21zm14 0 12-21h9l-12 21z" fill="currentColor" stroke="none"/>
                            <path d="M128 69h12m-8 10h8m-12 10h12m-8 10h8" stroke-width="3"/>
                        </g>
                    </svg>
                    <h2>No supplements listed yet</h2>
                    <p class="member-text-muted">Check with gym reception to see what’s available at your branch.</p>
                    <a class="member-bg-brand member-text-on-brand" href="{{ route('app.portal') }}">Back to Home</a>
                </section>
            @else
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 sm:gap-4">
                    <template x-for="item in filtered" :key="item.id">
                        <article class="group rounded-2xl border member-border-line member-bg-surface overflow-hidden flex flex-col justify-between hover:member-border-brand transition-all shadow-sm">
                            <div>
                                <!-- Clean Padded Product Showcase (No Cropping!) -->
                                <button type="button" @click="detailItem = item"
                                    class="relative w-full aspect-square bg-white p-3 sm:p-4 flex items-center justify-center overflow-hidden border-b member-border-line">
                                    <template x-if="item.image_url">
                                        <img :src="item.image_url" :alt="item.name" class="w-full h-full object-contain group-hover:scale-105 transition-transform duration-200">
                                    </template>
                                    <template x-if="!item.image_url">
                                        <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                                            <svg aria-hidden="true" class="w-9 h-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6v3l2 2v11a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V8l2-2V3z"/><path d="M9 12h6"/></svg>
                                        </div>
                                    </template>

                                    <!-- Top-left Stock Badge -->
                                    <span x-show="item.stock_quantity > 0 && item.stock_quantity <= 5"
                                        class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-700 border border-amber-500/30 backdrop-blur-sm"
                                        x-text="'Only ' + item.stock_quantity + ' left'"></span>
                                    <span x-show="item.stock_quantity > 5"
                                        class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-700 border border-emerald-500/30 backdrop-blur-sm">
                                        In Stock
                                    </span>
                                    <span x-show="item.stock_quantity <= 0"
                                        class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/15 text-rose-700 border border-rose-500/30 backdrop-blur-sm">
                                        Out of Stock
                                    </span>

                                    <!-- Bottom-left Size Pill -->
                                    <template x-if="item.size_label">
                                        <span class="absolute bottom-2 left-2 px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-900/80 text-white backdrop-blur-sm" x-text="item.size_label"></span>
                                    </template>
                                </button>

                                <!-- Product Info -->
                                <div class="p-3 sm:p-3.5 space-y-1">
                                    <p x-show="item.brand" class="text-[10px] font-bold uppercase tracking-wider member-text-accent truncate" x-text="item.brand"></p>
                                    <button type="button" @click="detailItem = item" class="text-left w-full">
                                        <h2 class="text-xs sm:text-sm font-semibold member-text-fg line-clamp-2 leading-snug" x-text="item.name"></h2>
                                    </button>
                                    <div class="pt-1 flex items-baseline justify-between gap-2">
                                        <span class="text-base sm:text-lg font-bold member-text-fg tabular-nums" x-text="formatPrice(item.selling_price)"></span>
                                        <span class="text-[10px] member-text-muted">Pay at gym</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Action Bar: Stepper + Reserve Button -->
                            <div class="px-3 sm:px-3.5 pb-3.5 pt-1">
                                <template x-if="item.stock_quantity > 0">
                                    <div class="flex items-center gap-1.5">
                                        <div class="inline-flex items-center rounded-lg border member-border-line member-bg-raised h-9 shrink-0">
                                            <button type="button" @click="decQty(item.id)" class="w-7 h-full text-sm font-bold member-text-muted hover:member-text-fg">−</button>
                                            <span class="w-6 text-center text-xs font-bold member-text-fg tabular-nums" x-text="getQty(item.id)"></span>
                                            <button type="button" @click="incQty(item.id, item.stock_quantity)" class="w-7 h-full text-sm font-bold member-text-muted hover:member-text-fg">+</button>
                                        </div>
                                        <button type="button" @click="openConfirm(item)" class="h-9 flex-1 rounded-lg member-bg-brand member-text-on-brand text-xs font-bold px-2.5 truncate">
                                            Buy Now
                                        </button>
                                    </div>
                                </template>
                                <template x-if="item.stock_quantity <= 0">
                                    <div class="h-9 rounded-lg border member-border-line member-bg-raised flex items-center justify-center text-xs font-semibold member-text-muted">
                                        Out of Stock
                                    </div>
                                </template>
                            </div>
                        </article>
                    </template>
                </div>

                <div x-show="filtered.length === 0" x-cloak class="rounded-2xl border member-border-line member-bg-surface p-8 text-center">
                    <p class="text-sm member-text-muted">No matching supplements found.</p>
                    <button type="button" class="min-h-11 text-sm font-semibold member-text-accent" @click="search = ''; selectedBrand = 'all'">Clear filters</button>
                </div>
            @endif

            <!-- My Orders -->
            @if($orders->isNotEmpty())
                <section id="my-supplement-orders" class="space-y-3 pt-2">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-bold member-text-fg">My Supplement Orders</h2>
                        <span class="text-xs member-text-muted">{{ $orders->count() }} {{ Str::plural('order', $orders->count()) }}</span>
                    </div>
                    <div class="space-y-2.5">
                        @foreach($orders as $order)
                            <div class="rounded-2xl border member-border-line member-bg-surface p-3.5 flex items-center gap-3">
                                @if($order->item?->image_path)
                                    <img src="{{ Storage::url($order->item->image_path) }}" alt="" class="w-12 h-12 rounded-xl object-contain bg-white p-1 border member-border-line shrink-0">
                                @else
                                    <div class="w-12 h-12 rounded-xl member-bg-raised member-text-accent flex items-center justify-center shrink-0">
                                        <svg aria-hidden="true" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 3h6v3l2 2v11a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V8l2-2V3z"/></svg>
                                    </div>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold member-text-fg truncate">{{ $order->item?->name ?? 'Supplement' }} × {{ $order->quantity }}</p>
                                    <p class="text-xs member-text-muted">{{ $order->reference }} · {{ $order->created_at->format('d M Y, g:i A') }}</p>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-sm font-bold member-text-fg tabular-nums">₹{{ number_format((float) $order->total_amount, 0) }}</p>
                                    <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold
                                        {{ $order->order_status === 'COMPLETED' ? 'bg-emerald-500/15 text-emerald-400' : ($order->order_status === 'CANCELLED' ? 'bg-rose-500/15 text-rose-400' : 'bg-amber-500/15 text-amber-400') }}">
                                        {{ $order->order_status === 'BOOKED' ? 'Order Placed · Pay at Gym' : ($order->order_status === 'READY' ? 'Ready for Pickup' : ucfirst(strtolower($order->order_status))) }}
                                    </span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </main>

        <!-- Product Quick-View Modal -->
        <div x-show="detailItem !== null" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/75 backdrop-blur-sm p-0 sm:p-4" @click.self="detailItem = null">
            <div class="w-full sm:max-w-md rounded-t-3xl sm:rounded-2xl border member-border-line member-bg-surface overflow-hidden shadow-2xl">
                <div class="relative bg-white p-6 flex items-center justify-center h-64 border-b member-border-line">
                    <button type="button" @click="detailItem = null" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-slate-900/10 text-slate-700 flex items-center justify-center text-sm font-bold">✕</button>
                    <template x-if="detailItem && detailItem.image_url">
                        <img :src="detailItem.image_url" :alt="detailItem.name" class="w-full h-full object-contain">
                    </template>
                </div>
                <div class="p-5 space-y-3" x-show="detailItem">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider member-text-accent" x-text="detailItem?.brand || ''"></p>
                        <h3 class="text-lg font-bold member-text-fg mt-0.5" x-text="detailItem?.name"></h3>
                        <p class="text-xs member-text-muted mt-0.5" x-text="detailItem?.size_label || ''"></p>
                    </div>
                    <div class="flex items-center justify-between pt-1">
                        <span class="text-2xl font-bold member-text-fg tabular-nums" x-text="formatPrice(detailItem?.selling_price)"></span>
                        <span class="text-xs font-semibold member-text-muted" x-text="(detailItem?.stock_quantity || 0) + ' units in stock'"></span>
                    </div>
                    <p x-show="detailItem?.description" class="text-xs member-text-muted leading-relaxed" x-text="detailItem?.description"></p>
                    <template x-if="detailItem && detailItem.stock_quantity > 0">
                        <div class="pt-2 flex items-center gap-2">
                            <div class="inline-flex items-center rounded-xl border member-border-line member-bg-raised h-11 shrink-0">
                                <button type="button" @click="decQty(detailItem.id)" class="w-9 h-full text-base font-bold member-text-muted">−</button>
                                <span class="w-7 text-center text-sm font-bold member-text-fg tabular-nums" x-text="getQty(detailItem.id)"></span>
                                <button type="button" @click="incQty(detailItem.id, detailItem.stock_quantity)" class="w-9 h-full text-base font-bold member-text-muted">+</button>
                            </div>
                            <button type="button" @click="openConfirm(detailItem)" class="h-11 flex-1 rounded-xl member-bg-brand member-text-on-brand text-sm font-bold">
                                Buy Now · Pay at Gym
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Order Confirmation Modal -->
        <div x-show="confirmOrder !== null" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/75 backdrop-blur-sm p-0 sm:p-4" @click.self="confirmOrder = null">
            <div class="w-full sm:max-w-md rounded-t-3xl sm:rounded-2xl border member-border-line member-bg-surface p-5 space-y-4 shadow-2xl" x-show="confirmOrder">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-bold member-text-fg">Confirm Your Order</h3>
                    <button type="button" @click="confirmOrder = null" class="w-8 h-8 rounded-full member-bg-raised member-text-muted flex items-center justify-center text-sm font-bold">✕</button>
                </div>
                <div class="rounded-xl border member-border-line member-bg-raised p-3 flex items-center gap-3">
                    <template x-if="confirmOrder?.item?.image_url">
                        <img :src="confirmOrder.item.image_url" alt="" class="w-14 h-14 rounded-lg object-contain bg-white p-1 shrink-0">
                    </template>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold member-text-fg truncate" x-text="confirmOrder?.item?.name"></p>
                        <p class="text-xs member-text-muted" x-text="(confirmOrder?.item?.size_label ? confirmOrder.item.size_label + ' · ' : '') + 'Qty: ' + (confirmOrder?.qty || 1)"></p>
                    </div>
                    <span class="text-base font-bold member-text-fg tabular-nums shrink-0" x-text="formatPrice(confirmOrder?.total)"></span>
                </div>
                <div class="rounded-xl member-bg-brand-5 border member-border-brand p-3 text-xs member-text-fg">
                    Pay <strong x-text="formatPrice(confirmOrder?.total)"></strong> at <strong>Gym Reception</strong> when you pick up your supplement.
                </div>
                <form method="POST" action="{{ route('app.portal.supplements.order') }}" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="inventory_item_id" :value="confirmOrder?.item?.id">
                    <input type="hidden" name="quantity" :value="confirmOrder?.qty || 1">
                    <button type="button" @click="confirmOrder = null" class="h-11 px-4 rounded-xl border member-border-line text-sm font-semibold member-text-muted">Cancel</button>
                    <button type="submit" class="h-11 flex-1 rounded-xl member-bg-brand member-text-on-brand text-sm font-bold">
                        Confirm Order
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
