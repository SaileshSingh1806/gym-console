<x-app-layout header="Supplements Store &amp; Sales">
    <div x-data="{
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

        <!-- Quick Counter Sale -->
        <div class="p-5 rounded-2xl bg-surface dark:bg-slate-900/70 border border-line space-y-4">
            <div>
                <h2 class="text-base font-semibold text-fg dark:text-white">Quick Counter Sale</h2>
                <p class="text-xs text-fg-muted">Record an immediate reception sale at selling price. Stock deducts automatically.</p>
            </div>
            <form method="POST" action="{{ route('app.supplements.sale') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                @csrf
                <div class="lg:col-span-2">
                    <label class="block text-xs font-semibold text-fg-muted mb-1">Supplement *</label>
                    <select name="inventory_item_id" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                        <option value="">Select supplement...</option>
                        @foreach($items->where('stock_quantity', '>', 0) as $item)
                            <option value="{{ $item->id }}">
                                {{ $item->name }}{{ $item->size_label ? ' ('.$item->size_label.')' : '' }} — ₹{{ number_format((float) $item->selling_price, 0) }} [Stock: {{ $item->stock_quantity }}]
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-fg-muted mb-1">Member (Optional)</label>
                    <select name="member_id" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                        <option value="">Walk-in / Guest</option>
                        @foreach($members as $m)
                            <option value="{{ $m->id }}">{{ $m->first_name }} {{ $m->last_name }} ({{ $m->member_code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted mb-1">Qty *</label>
                        <input type="number" name="quantity" value="1" min="1" max="50" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted mb-1">Payment *</label>
                        <select name="payment_method" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                            <option value="CASH">Cash</option>
                            <option value="UPI">UPI</option>
                            <option value="CARD">Card</option>
                        </select>
                    </div>
                </div>
                <div>
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer">
                        Record Sale
                    </button>
                </div>
            </form>
        </div>

        <!-- Supplements Catalog -->
        <div class="rounded-2xl bg-surface dark:bg-slate-900/70 border border-line overflow-hidden">
            <div class="p-4 border-b border-line flex items-center justify-between">
                <h2 class="text-base font-semibold text-fg dark:text-white">Supplements Catalog ({{ $items->count() }})</h2>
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
                            <tr class="hover:bg-raised/40">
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
                                    <button type="button" @click="openEdit({{ Js::from($itemPayload) }})"
                                        class="px-3 py-1 rounded-lg border border-line hover:bg-raised text-xs font-semibold text-fg dark:text-white cursor-pointer">
                                        Edit
                                    </button>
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

        <!-- Recent Sales & Portal Orders -->
        <div class="rounded-2xl bg-surface dark:bg-slate-900/70 border border-line overflow-hidden">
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
                            <tr class="hover:bg-raised/40">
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
