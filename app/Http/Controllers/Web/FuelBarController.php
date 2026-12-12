<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FuelBarController extends Controller
{
    private function tenant(Request $request)
    {
        $tenant = TenantContext::getTenant();
        abort_unless($tenant && (int) $request->user()->tenant_id === (int) $tenant->id, 403);
        return $tenant;
    }

    private function member(Request $request): Member
    {
        $tenant = $this->tenant($request);
        abort_unless($request->user()->role === 'member', 403);
        $members = Member::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('tenant_id', $tenant->id)->where('user_id', $request->user()->id)->limit(2)->get();
        abort_unless($members->count() === 1 && $members->first()->branch_id, 403);
        $member = $members->first();
        abort_unless(app(\App\Services\FeatureGateService::class)->getAllowedBranches($tenant)->contains('id', $member->branch_id), 403);
        return $member;
    }

    private function owner(Request $request): array
    {
        $tenant = $this->tenant($request);
        abort_unless($request->user()->role === 'gym_owner', 403);
        $branch = TenantContext::branchId();
        abort_unless($branch && $tenant->branches()->whereKey($branch)->exists(), 403);
        return [$tenant, $branch];
    }

    private function credentials($tenant): ?array
    {
        $config = DB::table('fuel_payment_accounts')->where('tenant_id', $tenant->id)->first();
        if (!$config) return null;
        try {
            $secret = Crypt::decryptString($config->secret_encrypted);
            if (!preg_match('/^rzp_test_[A-Za-z0-9]+$/D', $config->key_id) || !$secret) return null;
            return [$config->key_id, $secret];
        } catch (\Throwable $e) { return null; }
    }

    private function menu($tenantId, $branchId)
    {
        return DB::table('fuel_items')->where('tenant_id', $tenantId)->where('branch_id', $branchId);
    }

    private function orders($tenantId, $branchId)
    {
        return DB::table('fuel_orders')->where('tenant_id', $tenantId)->where('branch_id', $branchId);
    }

    public function index(Request $request)
    {
        $member = $this->member($request);
        $tenant = $this->tenant($request);
        $items = $this->menu($tenant->id, $member->branch_id)->where('available', true)->orderBy('category')->orderBy('name')->get();
        $paymentReady = $this->credentials($tenant) !== null && strtoupper($tenant->currency ?? 'INR') === 'INR';
        return response()->view('app.fuel.menu', compact('member', 'tenant', 'items', 'paymentReady'))->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request)
    {
        $member = $this->member($request);
        $orders = DB::table('fuel_orders')->where('tenant_id', $member->tenant_id)->where('member_id', $member->id)->latest('id')->paginate(20);
        $lines = DB::table('fuel_order_items')->whereIn('fuel_order_id', $orders->pluck('id'))->get()->groupBy('fuel_order_id');
        return response()->view('app.fuel.orders', compact('orders', 'lines'))->header('Cache-Control', 'private, no-store');
    }

    public function admin(Request $request)
    {
        [$tenant, $branch] = $this->owner($request);
        $items = $this->menu($tenant->id, $branch)->latest('id')->get();
        $orders = $this->orders($tenant->id, $branch)->latest('id')->paginate(25);
        $lines = DB::table('fuel_order_items')->whereIn('fuel_order_id', $orders->pluck('id'))->get()->groupBy('fuel_order_id');
        $revenue = $this->orders($tenant->id, $branch)->whereDate('paid_at', now()->toDateString())->sum('amount_paise');
        $paymentReady = $this->credentials($tenant) !== null;
        return view('app.fuel.admin', compact('tenant', 'items', 'orders', 'lines', 'revenue', 'paymentReady'));
    }

    public function saveItem(Request $request, ?int $id = null)
    {
        [$tenant, $branch] = $this->owner($request);
        $data = $request->validate([
            'name'=>'required|string|max:120', 'category'=>'required|string|max:60',
            'description'=>'required|string|max:2000', 'dietary_type'=>'required|in:veg,non_veg,egg',
            'allergens'=>'nullable|string|max:255', 'price'=>'required|numeric|min:1|max:10000|decimal:0,2',
            'stock'=>'required|integer|min:0|max:100000', 'calories'=>'nullable|integer|min:0|max:5000',
            'protein'=>'nullable|numeric|min:0|max:500', 'available'=>'nullable|boolean',
            'photo'=>'nullable|image|mimes:jpeg,png,webp|max:4096',
        ]);
        $photo = $request->file('photo')?->store('fuel/'.$tenant->id.'/'.$branch, 'public');
        $values = collect($data)->except(['price','photo','available'])->all();
        $values['price_paise'] = (int) round($data['price'] * 100);
        $values['available'] = $request->boolean('available');
        $values['updated_at'] = now();
        if ($photo) $values['photo_path'] = $photo;
        if ($id) {
            $query = $this->menu($tenant->id, $branch)->where('id', $id);
            abort_unless($query->exists(), 404);
            $query->update($values);
        } else {
            DB::table('fuel_items')->insert($values + ['tenant_id'=>$tenant->id,'branch_id'=>$branch,'created_at'=>now()]);
        }
        return back()->with('success', 'Food item saved.');
    }

    public function configure(Request $request)
    {
        [$tenant] = $this->owner($request);
        $data = $request->validate(['key'=>'required|regex:/^rzp_test_[A-Za-z0-9]+$/D|max:100', 'password'=>'required|string|max:255']);
        // No silent switch of merchant accounts once orders exist.
        DB::transaction(function () use ($tenant, $data) {
            $locked = \App\Models\Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('fuel_orders')->where('tenant_id', $tenant->id)->exists(), 409, 'Contact support before changing an existing payment account.');
            DB::table('fuel_payment_accounts')->updateOrInsert(['tenant_id'=>$tenant->id], ['key_id'=>$data['key'],'secret_encrypted'=>Crypt::encryptString($data['password']),'created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success', 'Food payment account saved.');
    }

    public function checkout(Request $request)
    {
        $member = $this->member($request);
        $tenant = $this->tenant($request);
        $data = $request->validate(['items'=>'required|array|min:1|max:20','items.*.id'=>'required|integer|distinct','items.*.qty'=>'required|integer|min:1|max:20','pickup'=>'required|in:asap,after','note'=>'nullable|string|max:500']);
        abort_unless(strtoupper($tenant->currency ?? 'INR') === 'INR', 422);
        $credentials = $this->credentials($tenant);
        abort_unless($credentials, 503, 'Online food payments are not configured.');
        // Lock tenant to serialize credential setup and member checkout. Reserve stock before payment.
        $order = DB::transaction(function () use ($tenant, $member, $data, $credentials) {
            $lockedTenant = \App\Models\Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->credentials($lockedTenant) === $credentials, 409, 'Payment configuration changed. Refresh and retry.');
            abort_if(DB::table('fuel_orders')->where('tenant_id', $tenant->id)->where('member_id', $member->id)->where('status', 'pending_payment')->exists(), 409, 'You have a pending order. Open My orders to resume payment.');
            $rows = $this->menu($tenant->id, $member->branch_id)->whereIn('id', array_column($data['items'],'id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $total = 0; $lines = [];
            foreach ($data['items'] as $line) {
                $item = $rows->get($line['id']);
                abort_unless($item && $item->available && $item->stock >= $line['qty'], 422, 'An item is unavailable or out of stock.');
                $total += $item->price_paise * $line['qty'];
                $lines[] = ['fuel_item_id'=>$item->id,'name'=>$item->name,'quantity'=>$line['qty'],'unit_price_paise'=>$item->price_paise,'created_at'=>now(),'updated_at'=>now()];
                $this->menu($tenant->id, $member->branch_id)->where('id',$item->id)->decrement('stock',$line['qty']);
            }
            abort_unless($total > 0 && $total <= 5000000, 422, 'Order total exceeds limit.');
            $id = DB::table('fuel_orders')->insertGetId(['tenant_id'=>$tenant->id,'branch_id'=>$member->branch_id,'member_id'=>$member->id,'reference'=>(string) Str::uuid(),'amount_paise'=>$total,'pickup_preference'=>$data['pickup'],'preparation_note'=>$data['note'] ?? null,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('fuel_order_items')->insert(array_map(fn ($line) => $line + ['fuel_order_id'=>$id], $lines));
            return DB::table('fuel_orders')->where('id',$id)->first();
        });
        return $this->gatewayCheckout($tenant, $order, $credentials);
    }

    public function resume(Request $request, string $reference)
    {
        $member = $this->member($request);
        $tenant = $this->tenant($request);
        $order = DB::table('fuel_orders')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->where('reference',$reference)->first();
        abort_unless($order && $order->status === 'pending_payment', 404);
        $credentials = $this->credentials($tenant);
        abort_unless($credentials, 503);
        return $this->gatewayCheckout($tenant, $order, $credentials);
    }

    private function gatewayCheckout($tenant, $order, array $credentials)
    {
        // Serialize gateway creation per order. Never accept amount or order ID from the browser.
        return DB::transaction(function () use ($tenant, $order, $credentials) {
            $order = DB::table('fuel_orders')->where('id',$order->id)->where('tenant_id',$tenant->id)->lockForUpdate()->first();
            abort_unless($order && $order->status === 'pending_payment', 409);
            if (!$order->gateway_order_id) {
                $response = Http::timeout(15)->withBasicAuth(...$credentials)->post('https://api.razorpay.com/v1/orders', [
                    'amount'=>$order->amount_paise,'currency'=>'INR','receipt'=>$order->reference,
                    'notes'=>['purpose'=>'fuel_bar','tenant_id'=>(string)$tenant->id],
                ]);
                $gatewayId = $response->json('id');
                abort_unless($response->successful() && is_string($gatewayId) && preg_match('/^order_[A-Za-z0-9]+$/D',$gatewayId), 503, 'Payment unavailable. Resume from My orders.');
                DB::table('fuel_orders')->where('id',$order->id)->update(['gateway_order_id'=>$gatewayId,'updated_at'=>now()]);
                $order->gateway_order_id = $gatewayId;
            }
            return response()->json(['reference'=>$order->reference,'key'=>$credentials[0],'order_id'=>$order->gateway_order_id,'amount'=>$order->amount_paise,'currency'=>'INR','name'=>$tenant->name]);
        });
    }

    public function verify(Request $request, string $reference)
    {
        $member = $this->member($request);
        $tenant = $this->tenant($request);
        $data = $request->validate(['razorpay_payment_id'=>'required|regex:/^pay_[A-Za-z0-9]+$/D|max:100','razorpay_order_id'=>'required|regex:/^order_[A-Za-z0-9]+$/D|max:100','razorpay_signature'=>'required|regex:/^[a-f0-9]{64}$/D']);
        $order = DB::table('fuel_orders')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->where('reference',$reference)->first();
        abort_unless($order && $order->gateway_order_id === $data['razorpay_order_id'], 404);
        $credentials = $this->credentials($tenant);
        abort_unless($credentials && hash_equals(hash_hmac('sha256',$order->gateway_order_id.'|'.$data['razorpay_payment_id'],$credentials[1]),$data['razorpay_signature']), 422, 'Payment signature is invalid.');
        $response = Http::timeout(15)->withBasicAuth(...$credentials)->get('https://api.razorpay.com/v1/payments/'.$data['razorpay_payment_id']);
        $payment = $response->json();
        abort_unless($response->successful() && ($payment['id'] ?? null) === $data['razorpay_payment_id'] && ($payment['status'] ?? null) === 'captured' && ($payment['order_id'] ?? null) === $order->gateway_order_id && ($payment['currency'] ?? null) === 'INR' && (int)($payment['amount'] ?? -1) === (int)$order->amount_paise && (int)($payment['amount_refunded'] ?? -1) === 0, 422, 'Payment not yet verified. Contact your gym if charged.');
        $this->recordCaptured($order, $data['razorpay_payment_id']);
        return response()->json(['success'=>true]);
    }

    public function reconcile(Request $request, string $reference)
    {
        $member = $this->member($request);
        $tenant = $this->tenant($request);
        $order = DB::table('fuel_orders')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->where('reference',$reference)->first();
        abort_unless($order, 404);
        if ($order->status !== 'pending_payment') return back()->with('success','Order already updated.');
        $credentials = $this->credentials($tenant);
        abort_unless($credentials && $order->gateway_order_id, 422, 'No payment session exists yet.');
        $response = Http::timeout(15)->withBasicAuth(...$credentials)->get('https://api.razorpay.com/v1/orders/'.$order->gateway_order_id.'/payments');
        abort_unless($response->successful(), 503, 'Could not check payment. Try again later.');
        $payment = collect($response->json('items', []))->first(fn ($p) =>
            is_string($p['id'] ?? null) && preg_match('/^pay_[A-Za-z0-9]+$/D',$p['id']) &&
            ($p['status'] ?? null) === 'captured' && ($p['order_id'] ?? null) === $order->gateway_order_id &&
            ($p['currency'] ?? null) === 'INR' && (int)($p['amount'] ?? -1) === (int)$order->amount_paise &&
            (int)($p['amount_refunded'] ?? -1) === 0);
        if (!$payment) return back()->with('error','No captured payment found. If already charged, contact your gym before retrying.');
        $this->recordCaptured($order,$payment['id']);
        return back()->with('success','Payment verified.');
    }

    private function recordCaptured($order, string $paymentId): void
    {
        DB::transaction(function () use ($order,$paymentId) {
            $locked = DB::table('fuel_orders')->where('id',$order->id)->lockForUpdate()->first();
            if ($locked->gateway_payment_id === $paymentId) return;
            abort_unless($locked->status === 'pending_payment' && !$locked->gateway_payment_id, 409);
            $pin = (string) random_int(100000,999999);
            DB::table('fuel_orders')->where('id',$order->id)->update(['status'=>'paid','gateway_payment_id'=>$paymentId,'paid_at'=>now(),'pickup_pin_hash'=>Hash::make($pin),'pickup_pin_encrypted'=>Crypt::encryptString($pin),'updated_at'=>now()]);
        });
    }

    public function status(Request $request, int $id)
    {
        [$tenant,$branch] = $this->owner($request);
        $data = $request->validate(['status'=>'required|in:preparing,ready,collected','pin'=>'nullable|digits:6']);
        DB::transaction(function () use ($tenant,$branch,$id,$data) {
            $order = $this->orders($tenant->id,$branch)->where('id',$id)->lockForUpdate()->first();
            abort_unless($order,404);
            $next = ['paid'=>'preparing','preparing'=>'ready','ready'=>'collected'];
            abort_unless(($next[$order->status] ?? null) === $data['status'],409);
            if ($data['status'] === 'collected') abort_unless($order->pickup_pin_hash && Hash::check((string)($data['pin'] ?? ''),$order->pickup_pin_hash),422,'Invalid pickup code.');
            $this->orders($tenant->id,$branch)->where('id',$id)->update(['status'=>$data['status'],'updated_at'=>now()]);
        });
        return back()->with('success','Order updated.');
    }
}
