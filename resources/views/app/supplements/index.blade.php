<x-app-layout header="Supplements Store & Sales">
    <style>
        .sup-pos-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.5rem;
            align-items: start;
        }
        .sup-sku-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.75rem;
        }
        @media (min-width: 640px) {
            .sup-sku-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (min-width: 1024px) {
            .sup-pos-grid {
                grid-template-columns: minmax(0, 1.45fr) minmax(340px, 1fr);
            }
            .sup-pos-cart {
                position: sticky;
                top: 1.25rem;
            }
        }
    </style>
    <div x-data="{
        activeTab: 'pos',
        showModal: false,
        editId: null,
        form: {
            name: '',
            brand: '',
            size_label: '',
            sku: '',
            cost_price: '',
            selling_price: '',
            stock_quantity: 10,
            reorder_threshold: 3,
            description: '',
            show_in_portal: true
        },
        openAdd() {
            this.editId = null;
            this.form = { name: '', brand: '', size_label: '', sku: '', cost_price: '', selling_price: '', stock_quantity: 10, reorder_threshold: 3, description: '', show_in_portal: true };
            this.showModal = true;
        },
        openEdit(item) {
            this.editId = item.id;
            this.form = {
                name: item.name || '',
                brand: item.brand || '',
                size_label: item.size_label || '',
                sku: item.sku || '',
                cost_price: item.cost_price ?? '',
                selling_price: item.selling_price ?? '',
                stock_quantity: item.stock_quantity ?? 0,
                reorder_threshold: item.reorder_threshold ?? 3,
                description: item.description || '',
                show_in_portal: !!item.show_in_portal
            };
            this.showModal = true;
        }
    }" class="space-y-6">

        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-fg dark:text-white tracking-tight">Supplements Store</h1>
                <p class="text-sm text-fg-muted mt-1">
                    @if($isOwner)
                        Manage supplements, cost &amp; selling prices, stock, counter sales, and net profit.
                    @else
                        Manage supplement stock, counter sales, and member portal pickups at selling price.
                    @endif
                </p>
            </div>
            <button type="button" @click="openAdd()"
                class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm transition-colors cursor-pointer shrink-0">
                + Add Supplement
            </button>
        </div>

        <!-- KPI Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-4 rounded-xl bg-surface dark:bg-slate-900/70 border border-line">
                <div class="text-xs font-medium text-fg-muted">Today's Sales</div>
                <div class="text-2xl font-semibold text-fg dark:text-white mt-1 tabular-nums">₹{{ number_format($summary['today_revenue'], 2) }}</div>
                @if($isOwner)
                    <div class="text-xs font-semibold text-emerald-500 mt-1 tabular-nums">Profit: ₹{{ number_format($summary['today_profit'], 2) }}</div>
                @endif
            </div>
            <div class="p-4 rounded-xl bg-surface dark:bg-slate-900/70 border border-line">
                <div class="text-xs font-medium text-fg-muted">This Month Sales</div>
                <div class="text-2xl font-semibold text-fg dark:text-white mt-1 tabular-nums">₹{{ number_format($summary['month_revenue'], 2) }}</div>
                @if($isOwner)
                    <div class="text-xs font-semibold text-emerald-500 mt-1 tabular-nums">Profit: ₹{{ number_format($summary['month_profit'], 2) }}</div>
                @endif
            </div>
            <div class="p-4 rounded-xl bg-surface dark:bg-slate-900/70 border border-line">
                <div class="text-xs font-medium text-fg-muted">Pending Portal Pickups</div>
                <div class="text-2xl font-semibold text-amber-500 mt-1 tabular-nums">{{ $summary['pending_pickups'] }}</div>
                <div class="text-xs text-fg-muted mt-1">Reserved by members</div>
            </div>
            <div class="p-4 rounded-xl bg-surface dark:bg-slate-900/70 border border-line">
                @if($isOwner)
                    <div class="text-xs font-medium text-fg-muted">All-Time Net Profit</div>
                    <div class="text-2xl font-semibold text-emerald-500 mt-1 tabular-nums">₹{{ number_format($summary['total_profit'], 2) }}</div>
                    <div class="text-xs text-fg-muted mt-1">{{ $summary['low_stock_count'] }} low-stock item(s)</div>
                @else
                    <div class="text-xs font-medium text-fg-muted">Low Stock Items</div>
                    <div class="text-2xl font-semibold text-rose-500 mt-1 tabular-nums">{{ $summary['low_stock_count'] }}</div>
                    <div class="text-xs text-fg-muted mt-1">{{ $items->count() }} total supplements</div>
                @endif
            </div>
        </div>

        <!-- Clean Navigation Tabs -->
        <div class="flex flex-wrap items-center gap-2 p-1.5 rounded-2xl bg-surface dark:bg-slate-900/70 border border-line w-fit">
            <button type="button" @click="activeTab = 'pos'"
                :class="activeTab === 'pos' ? 'bg-indigo-600 text-white shadow-sm' : 'text-fg-muted hover:text-fg dark:hover:text-white'"
                class="px-4 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer">
                POS Counter
            </button>
            <button type="button" @click="activeTab = 'catalog'"
                :class="activeTab === 'catalog' ? 'bg-indigo-600 text-white shadow-sm' : 'text-fg-muted hover:text-fg dark:hover:text-white'"
                class="px-4 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer">
                Catalog &amp; Stock ({{ $items->count() }})
            </button>
            <button type="button" @click="activeTab = 'orders'"
                :class="activeTab === 'orders' ? 'bg-indigo-600 text-white shadow-sm' : 'text-fg-muted hover:text-fg dark:hover:text-white'"
                class="px-4 py-2 rounded-xl text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-2">
                <span>Orders &amp; History ({{ $orders->count() }})</span>
                @if($summary['pending_pickups'] > 0)
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-slate-950">{{ $summary['pending_pickups'] }}</span>
                @endif
            </button>
        </div>

        <!-- TAB 1: POS Counter Sale -->
        <div x-show="activeTab === 'pos'" class="space-y-4">
        @php
            $posProducts = $items->where('stock_quantity', '>', 0)->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'brand' => $item->brand,
                'sku' => $item->sku,
                'size_label' => $item->size_label,
                'selling_price' => (float) $item->selling_price,
                'cost_price' => $isOwner ? (float) $item->cost_price : 0,
                'stock_quantity' => (int) $item->stock_quantity,
                'image_url' => $item->image_path ? Storage::url($item->image_path) : null,
            ])->values();
            $posMembers = $members->map(fn ($m) => [
                'id' => $m->id,
                'name' => trim($m->first_name.' '.$m->last_name),
                'code' => $m->member_code,
                'phone' => $m->phone,
            ])->values();
        @endphp
        <div x-data="{
            products: {{ Js::from($posProducts) }},
            members: {{ Js::from($posMembers) }},
            cart: [],
            showSaleConfirm: false,
            productSearch: '',
            selectedMemberId: '',
            memberSearch: '',
            memberDropdownOpen: false,
            paymentMethod: 'CASH',
            notes: '',
            get filteredProducts() {
                const q = this.productSearch.trim().toLowerCase();
                if (!q) return this.products;
                return this.products.filter(p =>
                    p.name.toLowerCase().includes(q) ||
                    (p.brand || '').toLowerCase().includes(q) ||
                    (p.sku || '').toLowerCase().includes(q) ||
                    (p.size_label || '').toLowerCase().includes(q)
                );
            },
            get selectedMember() {
                if (!this.selectedMemberId) return null;
                return this.members.find(m => String(m.id) === String(this.selectedMemberId)) || null;
            },
            get filteredMembers() {
                const q = this.memberSearch.trim().toLowerCase();
                if (!q) return this.members.slice(0, 8);
                return this.members.filter(m =>
                    m.name.toLowerCase().includes(q) ||
                    (m.code || '').toLowerCase().includes(q) ||
                    (m.phone || '').toLowerCase().includes(q)
                ).slice(0, 8);
            },
            cartQtyFor(id) {
                const line = this.cart.find(c => c.id === id);
                return line ? line.qty : 0;
            },
            addToCart(p) {
                const existing = this.cart.find(c => c.id === p.id);
                if (existing) {
                    if (existing.qty < Math.min(50, p.stock_quantity)) {
                        existing.qty++;
                    }
                } else {
                    this.cart.push({ ...p, qty: 1 });
                }
            },
            incCart(id) {
                const line = this.cart.find(c => c.id === id);
                if (line && line.qty < Math.min(50, line.stock_quantity)) line.qty++;
            },
            decCart(id) {
                const idx = this.cart.findIndex(c => c.id === id);
                if (idx === -1) return;
                if (this.cart[idx].qty > 1) {
                    this.cart[idx].qty--;
                } else {
                    this.cart.splice(idx, 1);
                }
            },
            removeFromCart(id) {
                this.cart = this.cart.filter(c => c.id !== id);
            },
            clearCart() {
                this.cart = [];
            },
            selectMember(m) {
                this.selectedMemberId = m ? String(m.id) : '';
                this.memberSearch = '';
                this.memberDropdownOpen = false;
            },
            get totalItems() {
                return this.cart.reduce((s, c) => s + c.qty, 0);
            },
            get totalPayable() {
                return this.cart.reduce((s, c) => s + (c.selling_price * c.qty), 0);
            },
            get estProfit() {
                return this.cart.reduce((s, c) => s + ((c.selling_price - c.cost_price) * c.qty), 0);
            },
            fmt(v) {
                return '₹' + Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
        }" class="rounded-2xl bg-surface dark:bg-slate-900/70 border border-line p-6 space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-fg dark:text-white">Counter Sale (POS Billing)</h2>
                    <p class="text-xs text-fg-muted">Search customer &amp; add 1 or more supplements to the cart. Stock &amp; revenue update automatically.</p>
                </div>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 self-start">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                    Multi-SKU Cart POS
                </span>
            </div>

            @if($posProducts->isEmpty())
                <div class="rounded-xl border border-dashed border-line p-6 text-center text-xs text-fg-muted">
                    No in-stock supplements available for sale. Add stock to a supplement below first.
                </div>
            @else
                <form x-ref="posSaleForm" method="POST" action="{{ route('app.supplements.sale') }}">
                    @csrf
                    <input type="hidden" name="member_id" :value="selectedMemberId">
                    <input type="hidden" name="payment_method" :value="paymentMethod">
                    <template x-for="(line, idx) in cart" :key="line.id">
                        <div>
                            <input type="hidden" :name="'items[' + idx + '][inventory_item_id]'" :value="line.id">
                            <input type="hidden" :name="'items[' + idx + '][quantity]'" :value="line.qty">
                        </div>
                    </template>

                    <div class="sup-pos-grid">
                    <!-- LEFT: Customer + Product Cards -->
                    <div class="space-y-5 min-w-0">
                        <!-- Step 1: Customer / Member Search -->
                        <div class="space-y-2 relative">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold text-fg dark:text-white">1. Customer / Member</label>
                                <button type="button" @click="selectMember(null)"
                                    :class="!selectedMemberId ? 'bg-indigo-600 text-white' : 'bg-raised text-fg-muted border border-line'"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold cursor-pointer transition-colors">
                                    Walk-in Guest
                                </button>
                            </div>
                            <div class="relative" @click.away="memberDropdownOpen = false">
                                <input type="text" x-model="memberSearch" @focus="memberDropdownOpen = true" @input="memberDropdownOpen = true"
                                    placeholder="Search member by name, code (e.g. ARM179) or phone..."
                                    class="w-full rounded-xl bg-raised border border-line px-3.5 py-2.5 text-xs text-fg dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
                                <div x-show="memberDropdownOpen" x-cloak
                                    class="absolute z-30 mt-1 w-full rounded-xl bg-surface dark:bg-slate-900 border border-line shadow-xl max-h-56 overflow-y-auto divide-y divide-line">
                                    <template x-for="m in filteredMembers" :key="m.id">
                                        <button type="button" @mousedown.prevent="selectMember(m)" @click="selectMember(m)"
                                            class="w-full px-3.5 py-2.5 text-left hover:bg-raised flex items-center justify-between gap-2 text-xs cursor-pointer">
                                            <div>
                                                <span class="font-semibold text-fg dark:text-white" x-text="m.name"></span>
                                                <span class="text-fg-muted ml-1.5" x-text="'(' + m.code + ')'"></span>
                                            </div>
                                            <span class="text-[11px] text-fg-muted tabular-nums" x-text="m.phone || ''"></span>
                                        </button>
                                    </template>
                                    <div x-show="filteredMembers.length === 0" class="px-3.5 py-3 text-xs text-fg-muted">No member matched.</div>
                                </div>
                            </div>
                            <div x-show="selectedMember" x-cloak class="rounded-xl bg-emerald-500/10 border border-emerald-500/25 px-3 py-2 flex items-center justify-between gap-2 text-xs">
                                <span class="font-semibold text-emerald-400 truncate" x-text="'✓ Selected: ' + (selectedMember?.name || '') + ' (' + (selectedMember?.code || '') + ')'"></span>
                                <button type="button" @click="selectMember(null)" class="text-[11px] text-rose-400 hover:underline shrink-0 cursor-pointer">Switch to Walk-in</button>
                            </div>
                        </div>

                        <!-- Step 2: Search & Add Supplements to Cart -->
                        <div class="space-y-2.5">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <label class="text-xs font-semibold text-fg dark:text-white">2. Add Supplements (<span x-text="filteredProducts.length"></span> SKUs)</label>
                                <input type="search" x-model="productSearch" placeholder="Search SKU, name, brand..."
                                    class="sm:w-56 rounded-lg bg-raised border border-line px-3 py-1.5 text-xs text-fg dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
                            </div>
                            <div class="sup-sku-grid max-h-96 overflow-y-auto pr-1">
                                <template x-for="p in filteredProducts" :key="p.id">
                                    <button type="button" @click="addToCart(p)"
                                        :class="cartQtyFor(p.id) > 0 ? 'border-indigo-500 bg-indigo-500/10 ring-1 ring-indigo-500/30' : 'border-line bg-raised/60 hover:bg-raised'"
                                        class="rounded-xl border p-2.5 text-left flex items-center gap-3 transition-all cursor-pointer">
                                        <div class="w-12 h-12 rounded-lg bg-white p-1 flex items-center justify-center shrink-0 border border-line overflow-hidden">
                                            <template x-if="p.image_url">
                                                <img :src="p.image_url" alt="" class="w-full h-full object-contain">
                                            </template>
                                            <template x-if="!p.image_url">
                                                <span class="text-xs font-bold text-slate-500" x-text="p.name.substring(0,2).toUpperCase()"></span>
                                            </template>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-1">
                                                <p class="text-xs font-semibold text-fg dark:text-white truncate" x-text="p.name"></p>
                                                <span x-show="cartQtyFor(p.id) > 0" class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-600 text-white shrink-0" x-text="cartQtyFor(p.id) + '×'"></span>
                                            </div>
                                            <p class="text-[11px] text-fg-muted truncate" x-text="(p.brand ? p.brand + ' · ' : '') + (p.size_label || p.sku || '')"></p>
                                            <div class="flex items-center justify-between mt-1">
                                                <span class="text-xs font-bold text-emerald-400 tabular-nums" x-text="fmt(p.selling_price)"></span>
                                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-surface text-fg-muted" x-text="'Stock: ' + p.stock_quantity"></span>
                                            </div>
                                        </div>
                                    </button>
                                </template>
                                <div x-show="filteredProducts.length === 0" class="sm:col-span-2 py-6 text-center text-xs text-fg-muted">
                                    No supplements matched your search.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT: Live Cart & Bill Summary -->
                    <div class="sup-pos-cart rounded-2xl bg-raised/70 border border-line p-5 flex flex-col justify-between space-y-4">
                        <div class="space-y-3.5">
                            <div class="flex items-center justify-between border-b border-line pb-2.5">
                                <span class="text-xs font-bold uppercase tracking-wider text-fg-muted">Cart &amp; Bill (<span x-text="totalItems"></span>)</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" x-show="cart.length > 0" @click="clearCart()" class="text-[11px] font-semibold text-rose-400 hover:underline cursor-pointer">Clear Cart</button>
                                    <span class="text-[11px] font-semibold text-indigo-400" x-text="selectedMember ? 'Member' : 'Walk-in'"></span>
                                </div>
                            </div>

                            <!-- Billing To -->
                            <div class="rounded-xl bg-surface/80 border border-line p-3">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-fg-muted block">Billing To</span>
                                <template x-if="selectedMember">
                                    <div class="mt-0.5 flex items-center justify-between gap-2">
                                        <div>
                                            <p class="text-sm font-semibold text-fg dark:text-white" x-text="selectedMember.name"></p>
                                            <p class="text-[11px] text-fg-muted" x-text="selectedMember.code + (selectedMember.phone ? ' · ' + selectedMember.phone : '')"></p>
                                        </div>
                                        <button type="button" @click="selectMember(null)" class="text-[11px] text-rose-400 hover:underline cursor-pointer">Clear</button>
                                    </div>
                                </template>
                                <template x-if="!selectedMember">
                                    <p class="text-sm font-semibold text-fg dark:text-white mt-0.5">Walk-in / Guest Customer</p>
                                </template>
                            </div>

                            <!-- Cart Items List -->
                            <div class="space-y-2 max-h-56 overflow-y-auto pr-0.5">
                                <template x-for="line in cart" :key="line.id">
                                    <div class="rounded-xl bg-surface/80 border border-line p-2.5 flex items-center gap-2.5">
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-semibold text-fg dark:text-white truncate" x-text="line.name"></p>
                                            <p class="text-[11px] text-fg-muted tabular-nums" x-text="fmt(line.selling_price) + ' × ' + line.qty + ' = ' + fmt(line.selling_price * line.qty)"></p>
                                        </div>
                                        <div class="inline-flex items-center rounded-lg border border-line bg-raised h-7 shrink-0">
                                            <button type="button" @click="decCart(line.id)" class="w-6 h-full text-xs font-bold text-fg-muted hover:text-fg dark:hover:text-white cursor-pointer">−</button>
                                            <span class="w-6 text-center text-xs font-bold text-fg dark:text-white tabular-nums" x-text="line.qty"></span>
                                            <button type="button" @click="incCart(line.id)" class="w-6 h-full text-xs font-bold text-fg-muted hover:text-fg dark:hover:text-white cursor-pointer">+</button>
                                        </div>
                                        <button type="button" @click="removeFromCart(line.id)" title="Remove from cart"
                                            class="w-7 h-7 rounded-lg bg-rose-500/10 text-rose-400 hover:bg-rose-500/20 flex items-center justify-center text-xs font-bold shrink-0 cursor-pointer">
                                            ✕
                                        </button>
                                    </div>
                                </template>
                                <div x-show="cart.length === 0" class="rounded-xl border border-dashed border-line p-5 text-center text-xs text-fg-muted">
                                    Cart is empty. Click any supplement on the left to add it.
                                </div>
                            </div>

                            <!-- Payment Method Pills -->
                            <div class="space-y-1.5">
                                <span class="text-[11px] font-semibold text-fg-muted block">Payment Method</span>
                                <div class="grid grid-cols-3 gap-2">
                                    @foreach(['CASH' => 'Cash', 'UPI' => 'UPI', 'CARD' => 'Card'] as $pmKey => $pmLabel)
                                        <button type="button" @click="paymentMethod = '{{ $pmKey }}'"
                                            :class="paymentMethod === '{{ $pmKey }}' ? 'bg-indigo-600 text-white border-indigo-500' : 'bg-surface text-fg-muted border-line hover:text-fg dark:hover:text-white'"
                                            class="py-2 rounded-xl border text-xs font-semibold transition-colors cursor-pointer">
                                            {{ $pmLabel }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <!-- Total & Submit -->
                        <div class="pt-3 border-t border-line space-y-3">
                            <div class="flex items-baseline justify-between">
                                <span class="text-xs font-semibold text-fg-muted">Total Payable</span>
                                <div class="text-right">
                                    <span class="text-xl font-bold text-fg dark:text-white tabular-nums" x-text="fmt(totalPayable)"></span>
                                    @if($isOwner)
                                        <p class="text-[11px] font-semibold text-emerald-500 tabular-nums" x-text="'Est. Profit: ' + fmt(estProfit)"></p>
                                    @endif
                                </div>
                            </div>
                            <button type="button" :disabled="cart.length === 0" @click="if(cart.length) showSaleConfirm = true"
                                class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold shadow-sm transition-colors cursor-pointer">
                                <span x-text="cart.length ? ('Complete Sale (' + totalItems + ' item' + (totalItems > 1 ? 's' : '') + ') · ' + fmt(totalPayable)) : 'Add items to cart'"></span>
                            </button>
                        </div>
                    </div>
                    </div>
                </form>

                <!-- Confirm Counter Sale Modal -->
                <div x-show="showSaleConfirm" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4" @click.self="showSaleConfirm = false" @keydown.escape.window="showSaleConfirm = false">
                    <div class="w-full max-w-md rounded-2xl bg-surface dark:bg-slate-900 border border-line shadow-2xl overflow-hidden">
                        <div class="flex items-center justify-between p-4 border-b border-line">
                            <div>
                                <h3 class="text-base font-semibold text-fg dark:text-white">Confirm Counter Sale</h3>
                                <p class="text-[11px] text-fg-muted">Please verify customer, items &amp; payment before completing.</p>
                            </div>
                            <button type="button" @click="showSaleConfirm = false" class="w-8 h-8 rounded-lg bg-raised text-fg-muted flex items-center justify-center cursor-pointer">✕</button>
                        </div>
                        <div class="p-4 space-y-3 text-xs">
                            <div class="rounded-xl bg-raised/70 border border-line p-3 flex items-center justify-between">
                                <span class="text-fg-muted font-semibold">Customer</span>
                                <span class="font-bold text-fg dark:text-white" x-text="selectedMember ? (selectedMember.name + ' (' + selectedMember.code + ')') : 'Walk-in / Guest'"></span>
                            </div>
                            <div class="rounded-xl bg-raised/70 border border-line p-3 space-y-2 max-h-48 overflow-y-auto">
                                <span class="text-[11px] font-semibold text-fg-muted block">Items (<span x-text="totalItems"></span>)</span>
                                <template x-for="line in cart" :key="line.id">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-fg dark:text-white truncate" x-text="line.name + ' × ' + line.qty"></span>
                                        <span class="font-semibold text-fg dark:text-white tabular-nums shrink-0" x-text="fmt(line.selling_price * line.qty)"></span>
                                    </div>
                                </template>
                            </div>
                            <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/25 p-3 flex items-center justify-between">
                                <div>
                                    <span class="text-[11px] text-fg-muted block">Payment: <strong class="text-fg dark:text-white" x-text="paymentMethod"></strong></span>
                                    @if($isOwner)
                                        <span class="text-[11px] font-semibold text-emerald-500 tabular-nums" x-text="'Est. Profit: ' + fmt(estProfit)"></span>
                                    @endif
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] uppercase tracking-wider text-fg-muted block">Total Payable</span>
                                    <span class="text-lg font-bold text-fg dark:text-white tabular-nums" x-text="fmt(totalPayable)"></span>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-2 p-4 border-t border-line bg-raised/40">
                            <button type="button" @click="showSaleConfirm = false" class="px-4 py-2 rounded-xl border border-line text-xs font-semibold text-fg-muted hover:text-fg dark:hover:text-white cursor-pointer">
                                Cancel
                            </button>
                            <button type="button" @click="showSaleConfirm = false; $refs.posSaleForm.submit()" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm cursor-pointer">
                                Confirm &amp; Complete Sale
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
        </div>

        <!-- TAB 2: Supplements Catalog (10+ SKU Manager) -->
        <div x-show="activeTab === 'catalog'" x-cloak x-data="{
            skuSearch: '',
            skuFilter: 'all',
            matchesSku(name, brand, sku, stock, threshold, inPortal) {
                if (this.skuFilter === 'low' && stock > Math.max(1, threshold)) return false;
                if (this.skuFilter === 'out' && stock > 0) return false;
                if (this.skuFilter === 'portal' && !inPortal) return false;
                const q = this.skuSearch.trim().toLowerCase();
                if (!q) return true;
                return (name + ' ' + brand + ' ' + sku).toLowerCase().includes(q);
            }
        }" class="rounded-2xl bg-surface dark:bg-slate-900/70 border border-line overflow-hidden">
            <div class="p-4 border-b border-line flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-fg dark:text-white">Supplements Catalog ({{ $items->count() }} SKUs)</h2>
                <div class="flex flex-wrap items-center gap-2">
                    <input type="search" x-model="skuSearch" placeholder="Filter SKUs..."
                        class="rounded-lg bg-raised border border-line px-3 py-1.5 text-xs text-fg dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
                    <div class="inline-flex rounded-lg bg-raised p-0.5 border border-line text-[11px] font-semibold">
                        <button type="button" @click="skuFilter = 'all'" :class="skuFilter === 'all' ? 'bg-indigo-600 text-white' : 'text-fg-muted'" class="px-2.5 py-1 rounded-md cursor-pointer">All</button>
                        <button type="button" @click="skuFilter = 'low'" :class="skuFilter === 'low' ? 'bg-amber-600 text-white' : 'text-fg-muted'" class="px-2.5 py-1 rounded-md cursor-pointer">Low Stock</button>
                        <button type="button" @click="skuFilter = 'out'" :class="skuFilter === 'out' ? 'bg-rose-600 text-white' : 'text-fg-muted'" class="px-2.5 py-1 rounded-md cursor-pointer">Out</button>
                        <button type="button" @click="skuFilter = 'portal'" :class="skuFilter === 'portal' ? 'bg-emerald-600 text-white' : 'text-fg-muted'" class="px-2.5 py-1 rounded-md cursor-pointer">Portal</button>
                    </div>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-raised/70 text-fg-muted uppercase text-[11px]">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Size / Flavour</th>
                            @if($isOwner)
                                <th class="px-4 py-3">Original Price</th>
                            @endif
                            <th class="px-4 py-3">Selling Price</th>
                            @if($isOwner)
                                <th class="px-4 py-3">Profit / Unit</th>
                            @endif
                            <th class="px-4 py-3">Stock</th>
                            <th class="px-4 py-3">Member Portal</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse($items as $item)
                            @php
                                $unitProfit = (float) $item->selling_price - (float) $item->cost_price;
                                $lowStock = $item->stock_quantity <= max(1, (int) $item->reorder_threshold);
                                $itemPayload = [
                                    'id' => $item->id,
                                    'name' => $item->name,
                                    'brand' => $item->brand,
                                    'size_label' => $item->size_label,
                                    'sku' => $item->sku,
                                    'selling_price' => $item->selling_price,
                                    'stock_quantity' => $item->stock_quantity,
                                    'reorder_threshold' => $item->reorder_threshold,
                                    'description' => $item->description,
                                    'show_in_portal' => $item->show_in_portal,
                                ];
                                if ($isOwner) {
                                    $itemPayload['cost_price'] = $item->cost_price;
                                }
                            @endphp
                            <tr x-show="matchesSku({{ Js::from($item->name) }}, {{ Js::from($item->brand ?? '') }}, {{ Js::from($item->sku ?? '') }}, {{ (int) $item->stock_quantity }}, {{ (int) $item->reorder_threshold }}, {{ $item->show_in_portal ? 'true' : 'false' }})" class="hover:bg-raised/40">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if($item->image_path)
                                            <img src="{{ Storage::url($item->image_path) }}" alt="" class="w-10 h-10 rounded-lg object-cover border border-line shrink-0">
                                        @else
                                            <div class="w-10 h-10 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center font-bold shrink-0">
                                                {{ strtoupper(substr($item->name, 0, 2)) }}
                                            </div>
                                        @endif
                                        <div>
                                            <div class="font-semibold text-fg dark:text-white">{{ $item->name }}</div>
                                            <div class="text-[11px] text-fg-muted">{{ $item->brand ?: '—' }} · {{ $item->sku }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-fg-muted">{{ $item->size_label ?: '—' }}</td>
                                @if($isOwner)
                                    <td class="px-4 py-3 font-medium text-fg-muted tabular-nums">₹{{ number_format((float) $item->cost_price, 2) }}</td>
                                @endif
                                <td class="px-4 py-3 font-semibold text-fg dark:text-white tabular-nums">₹{{ number_format((float) $item->selling_price, 2) }}</td>
                                @if($isOwner)
                                    <td class="px-4 py-3 font-semibold tabular-nums {{ $unitProfit >= 0 ? 'text-emerald-500' : 'text-rose-500' }}">
                                        ₹{{ number_format($unitProfit, 2) }}
                                    </td>
                                @endif
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $lowStock ? 'bg-rose-500/15 text-rose-400' : 'bg-emerald-500/15 text-emerald-400' }}">
                                        {{ $item->stock_quantity }} in stock
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $item->show_in_portal ? 'bg-indigo-500/15 text-indigo-400' : 'bg-raised text-fg-muted' }}">
                                        {{ $item->show_in_portal ? 'Visible' : 'Hidden' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" @click="openEdit({{ Js::from($itemPayload) }})"
                                            class="px-3 py-1 rounded-lg border border-line hover:bg-raised text-xs font-semibold text-fg dark:text-white cursor-pointer">
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('app.supplements.items.delete', $item->id) }}" onsubmit="return confirm('Delete this supplement SKU?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-500/10 text-rose-400 hover:bg-rose-500/20 text-xs font-semibold cursor-pointer">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isOwner ? 8 : 6 }}" class="px-4 py-10 text-center text-fg-muted">
                                    No supplements added yet. Click <strong>+ Add Supplement</strong> to get started.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 3: Recent Sales & Portal Orders -->
        <div x-show="activeTab === 'orders'" x-cloak class="rounded-2xl bg-surface dark:bg-slate-900/70 border border-line overflow-hidden">
            <div class="p-4 border-b border-line">
                <h2 class="text-base font-semibold text-fg dark:text-white">Recent Sales &amp; Member Portal Orders</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-raised/70 text-fg-muted uppercase text-[11px]">
                        <tr>
                            <th class="px-4 py-3">Ref / Date</th>
                            <th class="px-4 py-3">Source</th>
                            <th class="px-4 py-3">Member</th>
                            <th class="px-4 py-3">Supplement</th>
                            <th class="px-4 py-3">Amount</th>
                            @if($isOwner)
                                <th class="px-4 py-3">Profit</th>
                            @endif
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse($orders as $order)
                            <tr x-show="matchesSku({{ Js::from($item->name) }}, {{ Js::from($item->brand ?? '') }}, {{ Js::from($item->sku ?? '') }}, {{ (int) $item->stock_quantity }}, {{ (int) $item->reorder_threshold }}, {{ $item->show_in_portal ? 'true' : 'false' }})" class="hover:bg-raised/40">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-fg dark:text-white">{{ $order->reference }}</div>
                                    <div class="text-[11px] text-fg-muted">{{ $order->created_at->format('d M, h:i A') }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $order->source === 'PORTAL' ? 'bg-indigo-500/15 text-indigo-400' : 'bg-raised text-fg-muted' }}">
                                        {{ $order->source }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-fg dark:text-white">{{ $order->member?->full_name ?? 'Walk-in Guest' }}</td>
                                <td class="px-4 py-3 text-fg-muted">{{ $order->item?->name ?? 'Item' }} × {{ $order->quantity }}</td>
                                <td class="px-4 py-3 font-semibold text-fg dark:text-white tabular-nums">
                                    ₹{{ number_format((float) $order->total_amount, 2) }}
                                    <div class="text-[10px] text-fg-muted">{{ $order->payment_method }} · {{ $order->payment_status }}</div>
                                </td>
                                @if($isOwner)
                                    <td class="px-4 py-3 font-semibold tabular-nums {{ $order->order_status === 'CANCELLED' ? 'text-fg-muted line-through' : 'text-emerald-500' }}">
                                        ₹{{ number_format((float) $order->profit_amount, 2) }}
                                    </td>
                                @endif
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold
                                        {{ $order->order_status === 'COMPLETED' ? 'bg-emerald-500/15 text-emerald-400' : ($order->order_status === 'CANCELLED' ? 'bg-rose-500/15 text-rose-400' : 'bg-amber-500/15 text-amber-400') }}">
                                        {{ $order->order_status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if(in_array($order->order_status, ['BOOKED', 'READY'], true))
                                        <div class="inline-flex items-center gap-1.5">
                                            @if($order->order_status === 'BOOKED')
                                                <form method="POST" action="{{ route('app.supplements.orders.status', $order->id) }}">
                                                    @csrf
                                                    <input type="hidden" name="order_status" value="READY">
                                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-amber-500/15 text-amber-400 hover:bg-amber-500/25 text-[11px] font-semibold cursor-pointer">
                                                        Ready
                                                    </button>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('app.supplements.orders.status', $order->id) }}" class="inline-flex items-center gap-1">
                                                @csrf
                                                <input type="hidden" name="order_status" value="COMPLETED">
                                                <select name="payment_method" class="rounded-lg bg-raised border border-line px-1.5 py-1 text-[11px] text-fg dark:text-white">
                                                    <option value="CASH">Cash</option>
                                                    <option value="UPI">UPI</option>
                                                    <option value="CARD">Card</option>
                                                </select>
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-semibold cursor-pointer">
                                                    Paid &amp; Done
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('app.supplements.orders.status', $order->id) }}" onsubmit="return confirm('Cancel order and restore stock?')">
                                                @csrf
                                                <input type="hidden" name="order_status" value="CANCELLED">
                                                <button type="submit" class="px-2 py-1 rounded-lg bg-rose-500/15 text-rose-400 hover:bg-rose-500/25 text-[11px] font-semibold cursor-pointer">
                                                    Cancel
                                                </button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-fg-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isOwner ? 8 : 7 }}" class="px-4 py-8 text-center text-fg-muted">No supplement sales or portal orders yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Add / Edit Supplement Modal -->
        <div x-show="showModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4" @click.self="showModal = false">
            <div class="w-full max-w-lg rounded-2xl bg-surface dark:bg-slate-900 border border-line shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between p-4 border-b border-line">
                    <h3 class="text-base font-semibold text-fg dark:text-white" x-text="editId ? 'Edit Supplement' : 'Add Supplement'"></h3>
                    <button type="button" @click="showModal = false" class="w-8 h-8 rounded-lg bg-raised text-fg-muted flex items-center justify-center cursor-pointer">✕</button>
                </div>
                <form method="POST" :action="editId ? '{{ url('/app/supplements/items') }}/' + editId : '{{ route('app.supplements.items.save') }}'" enctype="multipart/form-data" class="p-4 space-y-3 text-xs">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Supplement Name *</label>
                            <input type="text" name="name" x-model="form.name" required placeholder="e.g. Whey Protein Isolate" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Brand</label>
                            <input type="text" name="brand" x-model="form.brand" placeholder="e.g. Optimum Nutrition" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Weight / Flavour</label>
                            <input type="text" name="size_label" x-model="form.size_label" placeholder="e.g. 2 kg · Double Rich Chocolate" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">SKU (Optional)</label>
                            <input type="text" name="sku" x-model="form.sku" placeholder="Auto-generated if empty" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        @if($isOwner)
                            <div>
                                <label class="block font-semibold text-fg-muted mb-1">Original / Cost Price (₹) *</label>
                                <input type="number" step="0.01" min="0" name="cost_price" x-model="form.cost_price" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                            </div>
                        @endif
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Selling Price (₹) *</label>
                            <input type="number" step="0.01" min="0" name="selling_price" x-model="form.selling_price" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Stock Quantity *</label>
                            <input type="number" min="0" name="stock_quantity" x-model="form.stock_quantity" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Low Stock Alert At</label>
                            <input type="number" min="0" name="reorder_threshold" x-model="form.reorder_threshold" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                    </div>
                    <div>
                        <label class="block font-semibold text-fg-muted mb-1">Product Photo</label>
                        <input type="file" name="image" accept="image/*" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                    </div>
                    <div>
                        <label class="block font-semibold text-fg-muted mb-1">Description (Shown to Members)</label>
                        <textarea name="description" x-model="form.description" rows="2" placeholder="Benefits, servings, usage..." class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white"></textarea>
                    </div>
                    <label class="inline-flex items-center gap-2 cursor-pointer pt-1">
                        <input type="checkbox" name="show_in_portal" value="1" x-model="form.show_in_portal" class="rounded border-line">
                        <span class="font-semibold text-fg dark:text-white">Show in Member Portal Store</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-3 border-t border-line">
                        <button type="button" @click="showModal = false" class="px-4 py-2 rounded-xl border border-line text-fg-muted cursor-pointer">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold cursor-pointer">Save Supplement</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
