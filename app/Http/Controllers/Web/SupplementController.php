<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Member;
use App\Models\MemberPayment;
use App\Models\Scopes\BranchScope;
use App\Models\SupplementOrder;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SupplementController extends Controller
{
    private function isOwner(User $user): bool
    {
        return $user->isGymOwner() || $user->isSuperAdmin();
    }

    /**
     * Admin / Receptionist Supplements Store & Sales Console.
     */
    public function index(Request $request): View
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $branch = TenantContext::getBranch() ?? $user->branch ?? Branch::where('tenant_id', $tenant->id)->first();
        $isOwner = $this->isOwner($user);

        $items = InventoryItem::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->where('category', 'Supplements')
            ->orderBy('name')
            ->get();

        $orders = SupplementOrder::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->with(['item', 'member', 'soldBy'])
            ->latest()
            ->take(60)
            ->get();

        $members = Member::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->where('status', 'ACTIVE')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'member_code', 'phone']);

        $tz = $tenant->timezone ?: config('app.timezone');
        $todayStart = now($tz)->startOfDay()->utc();
        $monthStart = now($tz)->startOfMonth()->utc();

        $paidQuery = SupplementOrder::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->where('payment_status', 'PAID')
            ->where('order_status', 'COMPLETED');

        $pendingPickups = SupplementOrder::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->whereIn('order_status', ['BOOKED', 'READY'])
            ->count();

        $summary = [
            'today_revenue' => (float) (clone $paidQuery)->where('created_at', '>=', $todayStart)->sum('total_amount'),
            'month_revenue' => (float) (clone $paidQuery)->where('created_at', '>=', $monthStart)->sum('total_amount'),
            'pending_pickups' => $pendingPickups,
            'low_stock_count' => $items->filter(fn ($i) => $i->stock_quantity <= max(1, (int) $i->reorder_threshold))->count(),
        ];

        if ($isOwner) {
            $summary['today_profit'] = (float) (clone $paidQuery)->where('created_at', '>=', $todayStart)->sum('profit_amount');
            $summary['month_profit'] = (float) (clone $paidQuery)->where('created_at', '>=', $monthStart)->sum('profit_amount');
            $summary['total_profit'] = (float) (clone $paidQuery)->sum('profit_amount');
        }

        return view('app.supplements.index', compact(
            'items',
            'orders',
            'members',
            'summary',
            'isOwner',
            'tenant'
        ));
    }

    /**
     * Create or update a supplement item. Cost price is strictly owner-only.
     */
    public function saveItem(Request $request, ?int $id = null): RedirectResponse
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $branch = TenantContext::getBranch() ?? $user->branch ?? Branch::where('tenant_id', $tenant->id)->first();
        $isOwner = $this->isOwner($user);

        $rules = [
            'name' => 'required|string|max:255',
            'brand' => 'nullable|string|max:120',
            'size_label' => 'nullable|string|max:120',
            'sku' => 'nullable|string|max:100',
            'selling_price' => 'required|numeric|min:0',
            'stock_quantity' => 'required|integer|min:0',
            'reorder_threshold' => 'nullable|integer|min:0',
            'description' => 'nullable|string|max:1000',
            'show_in_portal' => 'nullable|boolean',
            'image' => 'nullable|image|max:2048',
        ];

        if ($isOwner) {
            $rules['cost_price'] = 'required|numeric|min:0';
        }

        $validated = $request->validate($rules);

        $item = $id
            ? InventoryItem::withoutGlobalScope(BranchScope::class)->where('tenant_id', $tenant->id)->where('category', 'Supplements')->findOrFail($id)
            : new InventoryItem([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'category' => 'Supplements',
            ]);

        $imagePath = $item->image_path;
        if ($request->hasFile('image')) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            $imagePath = $request->file('image')->store('supplements', 'public');
        }

        $sku = trim((string) ($validated['sku'] ?? ''));
        if ($sku === '' && ! $item->exists) {
            $sku = 'SUP-'.strtoupper(Str::random(6));
        }

        $item->fill([
            'sku' => $sku !== '' ? $sku : $item->sku,
            'name' => $validated['name'],
            'category' => 'Supplements',
            'brand' => $validated['brand'] ?? null,
            'size_label' => $validated['size_label'] ?? null,
            'description' => $validated['description'] ?? null,
            'image_path' => $imagePath,
            'show_in_portal' => $request->boolean('show_in_portal'),
            'selling_price' => $validated['selling_price'],
            'stock_quantity' => $validated['stock_quantity'],
            'reorder_threshold' => $validated['reorder_threshold'] ?? 3,
        ]);

        if ($isOwner) {
            $item->cost_price = $validated['cost_price'];
        } elseif (! $item->exists) {
            $item->cost_price = 0;
        }

        $item->save();

        ActivityLog::log(
            $id ? 'supplement_updated' : 'supplement_created',
            ($id ? 'Updated supplement: ' : 'Added supplement: ').$item->name,
            $item
        );

        return back()->with('success', ($id ? 'Supplement updated: ' : 'Supplement added: ').$item->name);
    }

    /**
     * Record a counter/reception supplement sale and deduct stock atomically.
     */
    public function counterSale(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $branch = TenantContext::getBranch() ?? $user->branch ?? Branch::where('tenant_id', $tenant->id)->first();

        $validated = $request->validate([
            'inventory_item_id' => 'required|integer',
            'member_id' => 'nullable|integer',
            'quantity' => 'required|integer|min:1|max:50',
            'payment_method' => 'required|in:CASH,UPI,CARD',
            'notes' => 'nullable|string|max:300',
        ]);

        $member = null;
        if (! empty($validated['member_id'])) {
            $member = Member::withoutGlobalScope(BranchScope::class)
                ->where('tenant_id', $tenant->id)
                ->findOrFail((int) $validated['member_id']);
        }

        $order = DB::transaction(function () use ($tenant, $branch, $user, $member, $validated) {
            $item = InventoryItem::withoutGlobalScope(BranchScope::class)
                ->where('tenant_id', $tenant->id)
                ->where('category', 'Supplements')
                ->lockForUpdate()
                ->findOrFail((int) $validated['inventory_item_id']);

            $qty = (int) $validated['quantity'];
            if ($item->stock_quantity < $qty) {
                throw ValidationException::withMessages([
                    'quantity' => "Only {$item->stock_quantity} unit(s) left in stock for {$item->name}.",
                ]);
            }

            $item->decrement('stock_quantity', $qty);

            $reference = 'SUP-'.strtoupper(Str::random(8));

            InventoryLog::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $item->branch_id ?? $branch->id,
                'is_sale' => true,
                'inventory_item_id' => $item->id,
                'type' => 'OUT',
                'quantity' => $qty,
                'unit_price' => $item->selling_price,
                'reference_number' => $reference,
                'notes' => 'Supplement counter sale',
            ]);

            $unitCost = (float) $item->cost_price;
            $unitSelling = (float) $item->selling_price;
            $totalAmount = round($unitSelling * $qty, 2);
            $profitAmount = round(($unitSelling - $unitCost) * $qty, 2);

            $paymentId = null;
            if ($member) {
                $payment = MemberPayment::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $item->branch_id ?? $branch->id,
                    'member_id' => $member->id,
                    'invoice_number' => 'SUP-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                    'amount' => $totalAmount,
                    'payment_method' => $validated['payment_method'],
                    'payment_date' => now($tenant->timezone ?: config('app.timezone'))->toDateString(),
                    'received_by_user_id' => $user->id,
                    'notes' => "Supplement: {$item->name} x{$qty}",
                ]);
                $paymentId = $payment->id;
            }

            return SupplementOrder::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $item->branch_id ?? $branch->id,
                'inventory_item_id' => $item->id,
                'member_id' => $member?->id,
                'sold_by_user_id' => $user->id,
                'member_payment_id' => $paymentId,
                'reference' => $reference,
                'quantity' => $qty,
                'unit_cost_price' => $unitCost,
                'unit_selling_price' => $unitSelling,
                'total_amount' => $totalAmount,
                'profit_amount' => $profitAmount,
                'payment_method' => $validated['payment_method'],
                'payment_status' => 'PAID',
                'order_status' => 'COMPLETED',
                'source' => 'COUNTER',
                'notes' => $validated['notes'] ?? null,
            ]);
        });

        ActivityLog::log('supplement_sold', "Sold supplement order {$order->reference} (₹{$order->total_amount})", $order);

        return back()->with('success', "Sale recorded ({$order->reference}) — ₹".number_format((float) $order->total_amount, 2));
    }

    /**
     * Update a portal or counter order status (Ready, Completed/Paid, or Cancelled with stock restore).
     */
    public function updateOrderStatus(Request $request, int $id): RedirectResponse
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;

        $validated = $request->validate([
            'order_status' => 'required|in:READY,COMPLETED,CANCELLED',
            'payment_method' => 'nullable|in:CASH,UPI,CARD',
        ]);

        DB::transaction(function () use ($tenant, $user, $id, $validated) {
            $order = SupplementOrder::withoutGlobalScope(BranchScope::class)
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->findOrFail($id);

            $newStatus = $validated['order_status'];
            if ($order->order_status === $newStatus) {
                return;
            }

            if ($order->order_status === 'CANCELLED') {
                throw ValidationException::withMessages(['order_status' => 'Cancelled orders cannot be reopened.']);
            }

            if ($newStatus === 'CANCELLED') {
                $item = InventoryItem::withoutGlobalScope(BranchScope::class)
                    ->where('tenant_id', $tenant->id)
                    ->lockForUpdate()
                    ->find($order->inventory_item_id);
                if ($item) {
                    $item->increment('stock_quantity', $order->quantity);
                    InventoryLog::create([
                        'tenant_id' => $tenant->id,
                        'branch_id' => $order->branch_id,
                        'is_sale' => false,
                        'inventory_item_id' => $item->id,
                        'type' => 'IN',
                        'quantity' => $order->quantity,
                        'unit_price' => $order->unit_selling_price,
                        'reference_number' => $order->reference,
                        'notes' => "Supplement order {$order->reference} cancelled",
                    ]);
                }
                $order->update([
                    'order_status' => 'CANCELLED',
                    'payment_status' => $order->payment_status === 'PAID' ? 'REFUNDED' : 'CANCELLED',
                ]);

                return;
            }

            $updates = ['order_status' => $newStatus];
            if ($newStatus === 'COMPLETED' && $order->payment_status !== 'PAID') {
                $method = $validated['payment_method'] ?? 'CASH';
                $paymentId = $order->member_payment_id;
                if ($order->member_id && ! $paymentId) {
                    $item = InventoryItem::withoutGlobalScope(BranchScope::class)->find($order->inventory_item_id);
                    $payment = MemberPayment::create([
                        'tenant_id' => $tenant->id,
                        'branch_id' => $order->branch_id,
                        'member_id' => $order->member_id,
                        'invoice_number' => 'SUP-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                        'amount' => $order->total_amount,
                        'payment_method' => $method,
                        'payment_date' => now($tenant->timezone ?: config('app.timezone'))->toDateString(),
                        'received_by_user_id' => $user->id,
                        'notes' => 'Supplement: '.($item?->name ?? 'Order')." x{$order->quantity}",
                    ]);
                    $paymentId = $payment->id;
                }
                $updates['payment_status'] = 'PAID';
                $updates['payment_method'] = $method;
                $updates['sold_by_user_id'] = $user->id;
                $updates['member_payment_id'] = $paymentId;
            }

            $order->update($updates);
        });

        return back()->with('success', 'Supplement order updated.');
    }

    /**
     * Member Portal: Browse supplements and view personal supplement orders.
     */
    public function portal(Request $request): View
    {
        $user = auth()->user();
        $tenant = $user->tenant;
        $member = Member::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $items = InventoryItem::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('branch_id', $member->branch_id)
            ->where('category', 'Supplements')
            ->where('show_in_portal', true)
            ->orderByDesc('stock_quantity')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'brand',
                'size_label',
                'description',
                'image_path',
                'selling_price',
                'stock_quantity',
            ]);

        $orders = SupplementOrder::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->with(['item:id,name,brand,size_label,image_path'])
            ->latest()
            ->take(20)
            ->get([
                'id',
                'inventory_item_id',
                'reference',
                'quantity',
                'unit_selling_price',
                'total_amount',
                'payment_method',
                'payment_status',
                'order_status',
                'created_at',
            ]);

        return view('app.portal.supplements', compact('tenant', 'member', 'items', 'orders'));
    }

    /**
     * Member Portal: Reserve a supplement for gym pickup (Pay at Reception).
     */
    public function portalOrder(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $tenant = $user->tenant;
        $member = Member::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $validated = $request->validate([
            'inventory_item_id' => 'required|integer',
            'quantity' => 'required|integer|min:1|max:10',
        ]);

        $order = DB::transaction(function () use ($tenant, $member, $user, $validated) {
            $item = InventoryItem::withoutGlobalScope(BranchScope::class)
                ->where('tenant_id', $tenant->id)
                ->where('branch_id', $member->branch_id)
                ->where('category', 'Supplements')
                ->where('show_in_portal', true)
                ->lockForUpdate()
                ->findOrFail((int) $validated['inventory_item_id']);

            $qty = (int) $validated['quantity'];
            if ($item->stock_quantity < $qty) {
                throw ValidationException::withMessages([
                    'quantity' => "Only {$item->stock_quantity} unit(s) available right now.",
                ]);
            }

            $item->decrement('stock_quantity', $qty);

            $reference = 'SUP-'.strtoupper(Str::random(8));

            InventoryLog::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $member->branch_id,
                'is_sale' => true,
                'inventory_item_id' => $item->id,
                'type' => 'OUT',
                'quantity' => $qty,
                'unit_price' => $item->selling_price,
                'reference_number' => $reference,
                'notes' => "Member portal order ({$member->full_name})",
            ]);

            $unitCost = (float) $item->cost_price;
            $unitSelling = (float) $item->selling_price;
            $totalAmount = round($unitSelling * $qty, 2);
            $profitAmount = round(($unitSelling - $unitCost) * $qty, 2);

            return SupplementOrder::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $member->branch_id,
                'inventory_item_id' => $item->id,
                'member_id' => $member->id,
                'sold_by_user_id' => null,
                'member_payment_id' => null,
                'reference' => $reference,
                'quantity' => $qty,
                'unit_cost_price' => $unitCost,
                'unit_selling_price' => $unitSelling,
                'total_amount' => $totalAmount,
                'profit_amount' => $profitAmount,
                'payment_method' => 'PAY_AT_GYM',
                'payment_status' => 'PENDING',
                'order_status' => 'BOOKED',
                'source' => 'PORTAL',
                'notes' => 'Booked via Member Portal (Pay at Gym Reception)',
            ]);
        });

        return back()->with('success', "Order placed! #{$order->reference} — pick up & pay ₹".number_format((float) $order->total_amount, 2).' at gym reception.');
    }
}
