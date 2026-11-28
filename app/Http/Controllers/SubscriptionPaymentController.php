<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Coupon;
use App\Models\Tenant;
use App\Models\SubscriptionPayment;
use App\Services\Payment\RazorpayPaymentAdapter;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubscriptionPaymentController extends Controller
{
    public function createOrder(Request $request)
    {
        abort_unless($request->user()?->isGymOwner() && $request->user()->tenant, 403);
        $data = $request->validate(['plan_id'=>'required|integer','billing_cycle'=>'required|in:monthly,yearly','coupon_code'=>'nullable|string|max:30']);
        $tenant = $request->user()->tenant;
        $plan = Plan::where('is_active', true)->findOrFail($data['plan_id']);
        $cycle = $data['billing_cycle'];
        $price = (float) ($cycle === 'yearly' ? $plan->price_yearly : $plan->price_monthly);
        $coupon = null;
        $discount = 0.0;
        if (!empty($data['coupon_code'])) {
            $coupon = Coupon::where('code', strtoupper(trim($data['coupon_code'])))->first();
            if (!$coupon || !$coupon->isValid($plan, $price)['valid']) abort(422, 'Coupon is not available.');
            $discount = min($price, (float) $coupon->calculateDiscount($price));
        }
        $amount = max(0, (int) round(($price - $discount) * 100));
        if ($amount === 0 && $price > 0) abort(422, 'Fully discounted paid plans require support review.');
        try {
            $config = $amount > 0 ? (new RazorpayPaymentAdapter())->createCheckoutSession($tenant, $plan, $cycle, ['discount_amount'=>$discount]) : ['order_id'=>'free_'.Str::random(32), 'amount_paise'=>0];
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message'=>'Payment is temporarily unavailable. Contact support.'], 503);
        }
        $request->session()->put('saas_order', ['id'=>$config['order_id'],'tenant_id'=>$tenant->id,'plan_id'=>$plan->id,'cycle'=>$cycle,'amount'=>$amount,'discount'=>$discount,'coupon_id'=>$coupon?->id,'expires'=>now()->addMinutes(30)->timestamp]);
        return response()->json($config);
    }

    public function complete(Request $request)
    {
        abort_unless($request->user()?->isGymOwner() && $request->user()->tenant, 403);
        $data = $request->validate(['razorpay_order_id'=>'required|string|max:100','razorpay_payment_id'=>'nullable|string|max:100','razorpay_signature'=>'nullable|string|max:255']);
        $tenant = $request->user()->tenant;
        $order = $request->session()->get('saas_order');
        if (!$order || (int)$order['tenant_id'] !== (int)$tenant->id || $order['id'] !== $data['razorpay_order_id'] || $order['expires'] < time()) {
            return back()->with('error','Checkout expired or invalid. Please contact support if already charged.');
        }
        $paid = $order['amount'] > 0;
        $transaction = $paid ? ($data['razorpay_payment_id'] ?? '') : $order['id'];
        if ($paid && !(new RazorpayPaymentAdapter())->verifyOrderPayment($transaction, $order['id'], $data['razorpay_signature'] ?? '', $order['amount'])) {
            return back()->with('error','Payment could not be verified. No subscription has been activated.');
        }
        DB::transaction(function () use ($tenant, $order, $transaction, $paid) {
            $locked = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            if (SubscriptionPayment::withoutGlobalScopes()->where('transaction_id', $transaction)->exists()) return;
            $plan = Plan::findOrFail($order['plan_id']);
            $coupon = $order['coupon_id'] ? Coupon::whereKey($order['coupon_id'])->lockForUpdate()->firstOrFail() : null;
            app(SubscriptionService::class)->activateSubscription($locked, $plan, $order['cycle'], $paid ? 'razorpay' : 'free', $transaction, $order['amount']/100, ['razorpay_order_id'=>$order['id']], $coupon, $order['discount']);
        });
        $request->session()->forget(['saas_order','checkout_plan_id','checkout_billing_cycle']);
        return redirect()->route('app.subscription.index')->with('success','Subscription checkout completed.');
    }

    public function verifyPayment(Request $request)
    {
        return response()->json(['success'=>false,'message'=>'Standalone payment IDs are no longer accepted. Use subscription checkout.'], 410);
    }
}
