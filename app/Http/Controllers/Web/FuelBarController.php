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

    private function member(Request $request, bool $requireCurrent = true): Member
    {
        $tenant = $this->tenant($request);
        abort_unless($request->user()->role === 'member', 403);
        $members = Member::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('tenant_id', $tenant->id)->where('user_id', $request->user()->id)->limit(2)->get();
        abort_unless($members->count() === 1 && $members->first()->branch_id, 403);
        $member = $members->first();
        abort_unless(app(\App\Services\FeatureGateService::class)->getAllowedBranches($tenant)->contains('id', $member->branch_id), 403);
        abort_if($requireCurrent && $member->hasExpiredMembership(), 403, 'Renew your membership to order food.');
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
            if (!preg_match('/^rzp_(test|live)_[A-Za-z0-9]+$/D', $config->key_id) || !$secret) return null;
            if (str_starts_with($config->key_id,'rzp_live_') && (!$config->live_enabled || !$config->webhook_secret_encrypted || !config('services.fuel.live_enabled'))) return null;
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

    private function nextPickupDate(): string
    {
        $now = now('Asia/Kolkata');
        return $now->copy()->addDays($now->hour >= 20 ? 2 : 1)->toDateString();
    }

    public function index(Request $request)
    {
        $member = $this->member($request);
        $tenant = $this->tenant($request);
        $items = $this->menu($tenant->id, $member->branch_id)->where('available', true)->orderBy('category')->orderBy('name')->get();
        $pickupDates = [$this->nextPickupDate()];
        $hours = $this->collectionHours($tenant,(int)$member->branch_id);
        $paymentReady = $this->credentials($tenant) !== null && strtoupper($tenant->currency ?? 'INR') === 'INR';
        return response()->view('app.fuel.menu', compact('member', 'tenant', 'items', 'paymentReady', 'pickupDates', 'hours'))->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request)
    {
        $member = $this->member($request, false);
        $orders = DB::table('fuel_orders')->where('tenant_id', $member->tenant_id)->where('member_id', $member->id)->latest('id')->paginate(20);
        $lines = DB::table('fuel_order_items')->whereIn('fuel_order_id', $orders->pluck('id'))->get()->groupBy('fuel_order_id');
        return response()->view('app.fuel.orders', compact('orders', 'lines'))->header('Cache-Control', 'private, no-store');
    }

    private function collectionHours($tenant, int $branch): array
    {
        $hours = $tenant->settings['fuel_collection_hours'][$branch] ?? [];
        return is_array($hours) ? array_intersect_key($hours, array_flip(['morning_start','morning_end','evening_start','evening_end'])) : [];
    }

    public function saveSchedule(Request $request)
    {
        [$tenant, $branch] = $this->owner($request);
        $data = $request->validate([
            'morning_start'=>'required|date_format:H:i',
            'morning_end'=>'required|date_format:H:i|after:morning_start',
            'evening_start'=>'required|date_format:H:i|after_or_equal:morning_end',
            'evening_end'=>'required|date_format:H:i|after:evening_start',
        ]);
        DB::transaction(function () use ($tenant,$branch,$data) {
            $locked = \App\Models\Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $settings = $locked->settings ?? [];
            $settings['fuel_collection_hours'][$branch] = $data;
            $locked->update(['settings'=>$settings]);
        });
        return back()->with('success','Collection hours saved.');
    }

    public function admin(Request $request)
    {
        [$tenant, $branch] = $this->owner($request);
        $filters = $request->validate([
            'tab'=>'nullable|in:overview,kitchen,menu,history,settings',
            'period'=>'nullable|in:today,upcoming,overdue',
            'slot'=>'nullable|in:all,morning,evening',
            'from'=>'nullable|date_format:Y-m-d',
            'to'=>['nullable','date_format:Y-m-d', \Illuminate\Validation\Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);
        $tab = $filters['tab'] ?? 'overview';
        $period = $filters['period'] ?? 'today';
        $slot = $filters['slot'] ?? 'all';
        $today = now('Asia/Kolkata')->toDateString();
        $nextDate = $this->nextPickupDate();
        $tomorrow = now('Asia/Kolkata')->addDay()->toDateString();
        $bookingCloses = now('Asia/Kolkata')->hour >= 20 ? $tomorrow : $today;
        $collectionDate = $period === 'upcoming' ? $nextDate : $today;
        $items = $this->menu($tenant->id,$branch)->latest('id')->get();
        $paidStates = ['paid','preparing','ready','collected'];
        $base = $this->orders($tenant->id,$branch);
        $upcoming = (clone $base)->where('pickup_date',$nextDate)->whereIn('status',$paidStates)->whereNotNull('paid_at');
        $upcomingCount = (clone $upcoming)->count();
        $prep = DB::table('fuel_order_items as li')->join('fuel_orders as o','o.id','=','li.fuel_order_id')
            ->where('o.tenant_id',$tenant->id)->where('o.branch_id',$branch)
            ->whereIn('o.pickup_date',array_values(array_unique([$today,$tomorrow,$nextDate])))->whereIn('o.status',$paidStates)->whereNotNull('o.paid_at')
            ->select('li.fuel_item_id','li.name','o.pickup_preference','o.pickup_date')
            ->selectRaw('SUM(li.quantity) as servings')->groupBy('li.fuel_item_id','li.name','o.pickup_preference','o.pickup_date')->get();
        $preparationByDate = $prep->groupBy('pickup_date')->map(fn ($dateRows) => $dateRows->groupBy('fuel_item_id')->map(function ($rows) {
            return ['name'=>$rows->first()->name,'morning'=>(int)$rows->where('pickup_preference','morning')->sum('servings'),'evening'=>(int)$rows->where('pickup_preference','evening')->sum('servings'),'other'=>(int)$rows->whereNotIn('pickup_preference',['morning','evening'])->sum('servings'),'total'=>(int)$rows->sum('servings')];
        })->values());
        $preparation = $preparationByDate->get($nextDate,collect());
        $slotCounts = [];
        foreach (['morning','evening'] as $s) {
            $slotCounts[$s] = ['orders'=>(clone $upcoming)->where('pickup_preference',$s)->count(),'servings'=>$preparation->sum($s)];
        }
        $query = clone $base;
        if ($tab === 'kitchen') {
            $query->whereIn('status',$paidStates)->whereNotNull('paid_at');
            if ($period === 'overdue') {
                $query->where(fn($q)=>$q->where('pickup_date','<',$today)->orWhereNull('pickup_date'))->where('status','!=','collected');
            } elseif ($period === 'upcoming') {
                // Include tomorrow even after the 8 PM booking cutoff advances.
                $query->where('pickup_date','>',$today);
            } else {
                $query->where('pickup_date',$today);
            }
            if ($slot !== 'all') $query->where('pickup_preference',$slot);
        } elseif ($tab === 'history') {
            if (!empty($filters['from'])) $query->whereDate('created_at','>=',$filters['from']);
            if (!empty($filters['to'])) $query->whereDate('created_at','<=',$filters['to']);
        }
        $statusCounts = (clone $query)->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total','status');
        if ($tab === 'kitchen') $query->orderBy('pickup_date');
        $orders = in_array($tab,['kitchen','history'],true) ? $query->orderByDesc('id')->paginate(25)->withQueryString() : collect();
        $lines = DB::table('fuel_order_items')->whereIn('fuel_order_id',$orders->pluck('id'))->get()->groupBy('fuel_order_id');
        $members = Member::withoutGlobalScopes()->where('tenant_id',$tenant->id)->whereIn('id',$orders->pluck('member_id'))->get()->keyBy('id');
        $revenue = (clone $base)->whereDate('paid_at',$today)->whereIn('status',$paidStates)->sum('amount_paise');
        $paymentReady = $this->credentials($tenant) !== null;
        $hours = $this->collectionHours($tenant,$branch);
        return view('app.fuel.admin', compact('tenant','items','orders','lines','members','revenue','paymentReady','tab','period','slot','today','nextDate','bookingCloses','collectionDate','upcomingCount','preparation','slotCounts','statusCounts','filters','hours','preparationByDate'));
    }

    public function saveItem(Request $request, ?int $id = null)
    {
        [$tenant, $branch] = $this->owner($request);
        $data = $request->validate([
            'name'=>'required|string|max:120', 'category'=>'required|string|max:60',
            'description'=>'required|string|max:2000', 'dietary_type'=>'required|in:veg,non_veg,egg',
            'allergens'=>'nullable|string|max:255', 'price'=>'required|numeric|min:1|max:10000|decimal:0,2',
            'stock'=>'required|integer|min:0|max:100000', 'calories'=>'nullable|integer|min:0|max:5000',
            'protein'=>'nullable|numeric|min:0|max:500', 'portion_label'=>'required|string|max:120', 'serving_weight'=>'nullable|numeric|min:1|max:5000', 'carbs'=>'nullable|numeric|min:0|max:5000', 'fat'=>'nullable|numeric|min:0|max:5000', 'fiber'=>'nullable|numeric|min:0|max:5000', 'nutrition_verified'=>'nullable|boolean', 'available'=>'nullable|boolean',
            'photo'=>'nullable|image|mimes:jpeg,png,webp|max:4096',
        ]);
        if ($request->boolean('nutrition_verified')) {
            $macros = (float)($data['protein'] ?? 0) + (float)($data['carbs'] ?? 0) + (float)($data['fat'] ?? 0);
            if (isset($data['serving_weight']) && ($macros > (float)$data['serving_weight'] || (float)($data['fiber'] ?? 0) > (float)$data['serving_weight'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['protein'=>'Nutrients cannot exceed the total serving weight. Check your per-serving values.']);
            }
        }
        if ($id) abort_unless($this->menu($tenant->id,$branch)->where('id',$id)->exists(),404);
        $photo = $request->file('photo')?->store('fuel/'.$tenant->id.'/'.$branch, 'public');
        $values = collect($data)->except(['price','photo','available'])->all();
        $values['price_paise'] = (int) round($data['price'] * 100);
        $values['available'] = $request->boolean('available');
        $values['nutrition_verified'] = $request->boolean('nutrition_verified');
        $values['updated_at'] = now();
        if ($photo) $values['photo_path'] = $photo;
        try {
            $oldPhoto = DB::transaction(function () use ($tenant,$branch,$id,$values) {
                if ($id) {
                    $query = $this->menu($tenant->id,$branch)->where('id',$id);
                    $old = $query->lockForUpdate()->first();
                    abort_unless($old,404);
                    $query->update($values);
                    return $old->photo_path;
                }
                DB::table('fuel_items')->insert($values + ['tenant_id'=>$tenant->id,'branch_id'=>$branch,'created_at'=>now()]);
                return null;
            });
        } catch (\Throwable $e) {
            if ($photo) \Illuminate\Support\Facades\Storage::disk('public')->delete($photo);
            throw $e;
        }
        if ($photo && $oldPhoto && $oldPhoto !== $photo && str_starts_with($oldPhoto,'fuel/'.$tenant->id.'/'.$branch.'/') && !str_contains($oldPhoto,'..')) {
            try {
                if (!DB::table('fuel_items')->where('photo_path',$oldPhoto)->exists()) \Illuminate\Support\Facades\Storage::disk('public')->delete($oldPhoto);
            } catch (\Throwable $e) { report($e); }
        }
        return back()->with('success', 'Food item saved.');
    }

    public function configure(Request $request)
    {
        [$tenant] = $this->owner($request);
        $data = $request->validate([
            'key'=>'required|regex:/^rzp_(test|live)_[A-Za-z0-9]+$/D|max:100',
            'password'=>'required|string|max:255',
            'webhook_password'=>'nullable|string|min:16|max:255',
        ]);
        $live = str_starts_with($data['key'],'rzp_live_');
        abort_if($live && empty($data['webhook_password']),422,'A webhook signing secret is required for live accounts.');
        // Verify the merchant credentials via a read-only API request before saving.
        $probe = Http::timeout(15)->withBasicAuth($data['key'],$data['password'])->get('https://api.razorpay.com/v1/orders',['count'=>1]);
        abort_unless($probe->successful(),422,'Payment account verification failed.');
        DB::transaction(function () use ($tenant,$data,$live) {
            \App\Models\Tenant::withoutGlobalScopes()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('fuel_payment_accounts')->where('tenant_id',$tenant->id)->first();
            if ($existing && DB::table('fuel_orders')->where('tenant_id',$tenant->id)->whereNotNull('gateway_order_id')->exists()) {
                abort_unless($existing->key_id === $data['key'] && hash_equals(Crypt::decryptString($existing->secret_encrypted),$data['password']),409,'Contact support to migrate an existing payment account.');
            }
            DB::table('fuel_payment_accounts')->updateOrInsert(['tenant_id'=>$tenant->id], [
                'key_id'=>$data['key'],'secret_encrypted'=>Crypt::encryptString($data['password']),
                'webhook_secret_encrypted'=>!empty($data['webhook_password']) ? Crypt::encryptString($data['webhook_password']) : ($existing->webhook_secret_encrypted ?? null),
                'live_enabled'=>false,'created_at'=>now(),'updated_at'=>now()
            ]);
        });
        return back()->with('success',$live?'Live credentials verified and saved. Activation requires deployment safety checks.':'Test payment account saved.');
    }

    public function paymentWebhook(Request $request, int $tenantId)
    {
        $account = DB::table('fuel_payment_accounts')->where('tenant_id',$tenantId)->first();
        abort_unless($account && $account->webhook_secret_encrypted,404);
        $raw = $request->getContent();
        $signature = (string)$request->header('X-Razorpay-Signature');
        abort_unless(preg_match('/^[a-f0-9]{64}$/D',$signature) && hash_equals(hash_hmac('sha256',$raw,Crypt::decryptString($account->webhook_secret_encrypted)),$signature),401);
        $event = json_decode($raw,true);
        abort_unless(is_array($event),400);
        if (($event['event'] ?? null) !== 'payment.captured') return response()->json(['ok'=>true]);
        $payment = $event['payload']['payment']['entity'] ?? [];
        $order = DB::table('fuel_orders')->where('tenant_id',$tenantId)->where('gateway_order_id',$payment['order_id'] ?? '')->first();
        if (!$order) return response()->json(['ok'=>true]);
        abort_unless($this->validCaptured($order,$payment),422);
        $this->recordCaptured($order,$payment['id']);
        return response()->json(['ok'=>true]);
    }

    private function validCaptured($order, array $payment): bool
    {
        return is_string($payment['id'] ?? null) && preg_match('/^pay_[A-Za-z0-9]+$/D',$payment['id'])
            && ($payment['status'] ?? null)==='captured' && ($payment['order_id'] ?? null)===$order->gateway_order_id
            && ($payment['currency'] ?? null)==='INR' && (int)($payment['amount'] ?? -1)===(int)$order->amount_paise
            && (int)($payment['amount_refunded'] ?? -1)===0;
    }

    public function checkout(Request $request)
    {
        $member = $this->member($request);
        $tenant = $this->tenant($request);
        $data = $request->validate(['items'=>'required|array|min:1|max:20','items.*.id'=>'required|integer|distinct','items.*.qty'=>'required|integer|min:1|max:20','pickup'=>'required|in:morning,evening','pickup_date'=>'required|date_format:Y-m-d','note'=>'nullable|string|max:500']);
        $allowedDates = [$this->nextPickupDate()];
        abort_unless(in_array($data['pickup_date'], $allowedDates, true), 422, 'Booking date has changed at the 8 PM cutoff. Refresh the menu and try again.');
        abort_unless(strtoupper($tenant->currency ?? 'INR') === 'INR', 422);
        $credentials = $this->credentials($tenant);
        abort_unless($credentials, 503, 'Online food payments are not configured.');
        // Release expired sandbox reservations before attempting another checkout.
        $stale = DB::table('fuel_orders')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->where('status','pending_payment')->where(fn($q)=>$q->where('pickup_date','!=',$this->nextPickupDate())->orWhereNull('pickup_date'))->pluck('id');
        foreach ($stale as $id) $this->cancelPending($tenant,(int)$id);
        // Lock tenant to serialize credential setup and member checkout. Reserve stock before payment.
        $order = DB::transaction(function () use ($tenant, $member, $data, $credentials) {
            $lockedTenant = \App\Models\Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($data['pickup_date'] === $this->nextPickupDate(), 422, 'Booking cutoff passed. Refresh the menu.');
            abort_unless($this->credentials($lockedTenant) === $credentials, 409, 'Payment configuration changed. Refresh and retry.');
            abort_if(DB::table('fuel_orders')->where('tenant_id', $tenant->id)->where('member_id', $member->id)->where('status', 'pending_payment')->exists(), 409, 'You have a pending order. Open My orders to resume payment.');
            $rows = $this->menu($tenant->id, $member->branch_id)->whereIn('id', array_column($data['items'],'id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $total = 0; $lines = [];
            foreach ($data['items'] as $line) {
                $item = $rows->get($line['id']);
                abort_unless($item && $item->available && filled($item->portion_label) && $item->stock >= $line['qty'], 422, 'An item is unavailable or out of stock.');
                $total += $item->price_paise * $line['qty'];
                $lines[] = ['fuel_item_id'=>$item->id,'name'=>$item->name,'quantity'=>$line['qty'],'unit_price_paise'=>$item->price_paise,'portion_label'=>$item->portion_label,'serving_weight'=>$item->serving_weight,'created_at'=>now(),'updated_at'=>now()];
                $this->menu($tenant->id, $member->branch_id)->where('id',$item->id)->decrement('stock',$line['qty']);
            }
            abort_unless($total > 0 && $total <= 5000000, 422, 'Order total exceeds limit.');
            $id = DB::table('fuel_orders')->insertGetId(['tenant_id'=>$tenant->id,'branch_id'=>$member->branch_id,'member_id'=>$member->id,'reference'=>(string) Str::uuid(),'amount_paise'=>$total,'pickup_preference'=>$data['pickup'],'pickup_date'=>$data['pickup_date'],'preparation_note'=>$data['note'] ?? null,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('fuel_order_items')->insert(array_map(fn ($line) => $line + ['fuel_order_id'=>$id], $lines));
            return DB::table('fuel_orders')->where('id',$id)->first();
        });
        return $this->gatewayCheckout($tenant, $order, $credentials);
    }

    public function cancel(Request $request, string $reference)
    {
        $member = $this->member($request, false);
        $tenant = $this->tenant($request);
        $order = DB::table('fuel_orders')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->where('reference',$reference)->first();
        abort_unless($order,404);
        $result = $this->cancelPending($tenant,$order->id);
        return match($result) {
            'cancelled' => back()->with('success','Order cancelled and stock released.'),
            'paid' => back()->with('success','Payment was already captured. Your order is confirmed.'),
            default => back()->with('error','Payment status is uncertain. Please check again or contact your gym before cancelling.'),
        };
    }

    private function cancelPending($tenant, int $id): string
    {
        return DB::transaction(function () use ($tenant,$id) {
            $order = DB::table('fuel_orders')->where('tenant_id',$tenant->id)->where('id',$id)->lockForUpdate()->first();
            abort_unless($order,404);
            if ($order->status === 'cancelled') return 'cancelled';
            if ($order->status !== 'pending_payment') return $order->gateway_payment_id ? 'paid' : 'uncertain';
            if ($order->gateway_order_id) {
                $credentials = $this->credentials($tenant);
                // Issued sessions can only be released under the current sandbox-only policy.
                if (!$credentials || !str_starts_with($credentials[0],'rzp_test_')) return 'uncertain';
                try {
                    $response = Http::timeout(15)->withBasicAuth(...$credentials)->get('https://api.razorpay.com/v1/orders/'.$order->gateway_order_id.'/payments');
                } catch (\Throwable $e) { report($e); return 'uncertain'; }
                if (!$response->successful() || !is_array($response->json('items'))) return 'uncertain';
                foreach ($response->json('items') as $payment) {
                    if (($payment['status'] ?? null) === 'captured' && ($payment['order_id'] ?? null) === $order->gateway_order_id && ($payment['currency'] ?? null) === 'INR' && (int)($payment['amount'] ?? -1) === (int)$order->amount_paise && (int)($payment['amount_refunded'] ?? -1) === 0 && is_string($payment['id'] ?? null) && preg_match('/^pay_[A-Za-z0-9]+$/D',$payment['id'])) {
                        $this->recordCaptured($order,$payment['id']);
                        return 'paid';
                    }
                    // Do not release any order with an in-flight, refunded or unknown payment.
                    if (($payment['status'] ?? null) !== 'failed') return 'uncertain';
                }
            }
            foreach (DB::table('fuel_order_items')->where('fuel_order_id',$order->id)->orderBy('fuel_item_id')->get() as $line) {
                $this->menu($tenant->id,$order->branch_id)->where('id',$line->fuel_item_id)->increment('stock',$line->quantity);
            }
            DB::table('fuel_orders')->where('id',$order->id)->update(['status'=>'cancelled','updated_at'=>now()]);
            return 'cancelled';
        });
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
            abort_unless($order->pickup_date === $this->nextPickupDate(), 422, 'Booking cutoff passed. Check payment status or contact your gym to resolve this pending order.');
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
        $member = $this->member($request, false);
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
        $member = $this->member($request, false);
        $tenant = $this->tenant($request);
        $order = DB::table('fuel_orders')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->where('reference',$reference)->first();
        abort_unless($order, 404);
        if (!in_array($order->status,['pending_payment','cancelled'],true)) return back()->with('success','Order already updated.');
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
        return back()->with('success', $order->status === 'cancelled' ? 'Payment received after cancellation. Contact your gym for review.' : 'Payment verified.');
    }

    private function recordCaptured($order, string $paymentId): void
    {
        DB::transaction(function () use ($order,$paymentId) {
            $locked = DB::table('fuel_orders')->where('id',$order->id)->lockForUpdate()->first();
            if ($locked->gateway_payment_id === $paymentId) return;
            if ($locked->status === 'pending_payment' && $locked->pickup_date && $locked->pickup_date < now('Asia/Kolkata')->toDateString()) {
                foreach (DB::table('fuel_order_items')->where('fuel_order_id',$locked->id)->orderBy('fuel_item_id')->get() as $line) {
                    $this->menu($locked->tenant_id,$locked->branch_id)->where('id',$line->fuel_item_id)->increment('stock',$line->quantity);
                }
                DB::table('fuel_orders')->where('id',$locked->id)->update(['status'=>'payment_review','gateway_payment_id'=>$paymentId,'paid_at'=>now(),'updated_at'=>now()]);
                return;
            }
            if ($locked->status === 'cancelled' && !$locked->gateway_payment_id) {
                // A late sandbox capture must not re-deduct released stock or enter the kitchen.
                DB::table('fuel_orders')->where('id',$order->id)->update(['status'=>'payment_review','gateway_payment_id'=>$paymentId,'paid_at'=>now(),'updated_at'=>now()]);
                return;
            }
            abort_unless($locked->status === 'pending_payment' && !$locked->gateway_payment_id, 409);
            $pin = (string) random_int(100000,999999);
            DB::table('fuel_orders')->where('id',$order->id)->update(['status'=>'paid','gateway_payment_id'=>$paymentId,'paid_at'=>now(),'pickup_pin_hash'=>Hash::make($pin),'pickup_pin_encrypted'=>Crypt::encryptString($pin),'updated_at'=>now()]);
        });
    }

    public function recoverExpiredReservations(): void
    {
        DB::table('fuel_orders')->where('status','pending_payment')
            ->where(fn($q)=>$q->whereNull('pickup_date')->orWhere('pickup_date','<',$this->nextPickupDate()))
            ->where(fn($q)=>$q->whereNull('recovery_checked_at')->orWhere('recovery_checked_at','<',now()->subMinutes(15)))
            ->orderBy('id')->limit(30)->get()->each(function ($order) {
                try {
                    $tenant = \App\Models\Tenant::withoutGlobalScopes()->find($order->tenant_id);
                    if (!$tenant) return;
                    DB::table('fuel_orders')->where('id',$order->id)->update(['recovery_checked_at'=>now()]);
                    $this->cancelPending($tenant,(int)$order->id);
                } catch (\Throwable $e) { report($e); }
            });
    }

    public function status(Request $request, int $id)
    {
        [$tenant,$branch] = $this->owner($request);
        $data = $request->validate(['status'=>'required|in:preparing,ready,collected','pin'=>'nullable|digits:6']);
        DB::transaction(function () use ($tenant,$branch,$id,$data) {
            $order = $this->orders($tenant->id,$branch)->where('id',$id)->lockForUpdate()->first();
            abort_unless($order,404);
            abort_if($order->pickup_date && $order->pickup_date > now('Asia/Kolkata')->toDateString(), 422, 'This order is scheduled for a future date.');
            $next = ['paid'=>'preparing','preparing'=>'ready','ready'=>'collected'];
            abort_unless(($next[$order->status] ?? null) === $data['status'],409);
            if ($data['status'] === 'collected') abort_unless($order->pickup_pin_hash && Hash::check((string)($data['pin'] ?? ''),$order->pickup_pin_hash),422,'Invalid pickup code.');
            $this->orders($tenant->id,$branch)->where('id',$id)->update(['status'=>$data['status'],'updated_at'=>now()]);
        });
        return back()->with('success','Order updated.');
    }
}
