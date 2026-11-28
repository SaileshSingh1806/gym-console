<x-app-layout header="Subscription & Billing">
    @php
        $currency = $tenant->currency_symbol ?? '₹';
        $isExpired = $tenant->isSubscriptionExpired();
        $isTrial = $tenant->status === 'TRIAL';
        $daysLeft = ($subscription?->trial_ends_at && $subscription->trial_ends_at->isFuture()) 
            ? (int) ceil(now()->diffInDays($subscription->trial_ends_at, false)) 
            : 0;
    @endphp

    <div class="space-y-6 sm:space-y-8" x-data="{ 
        billingCycle: '{{ $subscription?->billing_cycle === 'monthly' ? 'monthly' : 'yearly' }}', 
        couponCode: '',
        appliedCoupon: null,
        couponMessage: '',
        couponError: '',
        isApplying: false,
        async applyCoupon() {
            if (!this.couponCode.trim()) {
                this.couponError = 'Please enter a coupon code.';
                this.appliedCoupon = null;
                return;
            }
            this.isApplying = true;
            this.couponError = '';
            this.couponMessage = '';

            try {
                let response = await fetch('{{ route('app.coupon.validate') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        code: this.couponCode
                    })
                });

                let data = await response.json();
                if (response.ok && data.valid) {
                    this.appliedCoupon = data;
                    this.couponMessage = data.message;
                    this.couponError = '';
                } else {
                    this.appliedCoupon = null;
                    this.couponError = data.message || 'Invalid coupon code.';
                }
            } catch (err) {
                this.appliedCoupon = null;
                this.couponError = 'Failed to validate coupon. Please try again.';
            } finally {
                this.isApplying = false;
            }
        },
        removeCoupon() {
            this.appliedCoupon = null;
            this.couponCode = '';
            this.couponMessage = '';
            this.couponError = '';
        },
        razorpayConfig: {{ Js::from($razorpayConfig ?? []) }},
        isProcessingPayment: false,
        paymentError: '',
        async initiateUpgrade(planId, planName, priceMonthly, priceYearly) {
            if(this.isProcessingPayment) return;
            this.isProcessingPayment=true; this.paymentError='';
            try {
                const res=await fetch('{{ route('auth.checkout.order') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({plan_id:planId,billing_cycle:this.billingCycle,coupon_code:this.getPlanPricing(planId,priceMonthly,priceYearly).hasDiscount ? this.appliedCoupon.code : null})});
                const data=await res.json();
                if(!res.ok) throw new Error(data.message || 'Unable to start checkout.');
                if(data.amount_paise===0){this.submitPayment(planId,'',data.order_id,'');return;}
                const gateway=new Razorpay({key:data.key_id,order_id:data.order_id,amount:data.amount_paise,currency:data.currency,name:data.name,description:data.description,prefill:data.prefill,theme:data.theme,handler:(r)=>this.submitPayment(planId,r.razorpay_payment_id,r.razorpay_order_id,r.razorpay_signature),modal:{ondismiss:()=>this.isProcessingPayment=false}});
                gateway.on('payment.failed',()=>{this.paymentError='Payment failed. Please retry.';this.isProcessingPayment=false;}); gateway.open();
            } catch(e){this.paymentError=e.message;this.isProcessingPayment=false;}
        },
        submitPayment(planId, paymentId, orderId, signature) {
            document.getElementById('hidden-plan-id').value = planId;
            document.getElementById('hidden-billing-cycle').value = this.billingCycle;
            document.getElementById('hidden-coupon-code').value = this.couponCode;
            document.getElementById('hidden-razorpay-payment-id').value = paymentId;
            document.getElementById('hidden-razorpay-order-id').value = orderId;
            document.getElementById('hidden-razorpay-signature').value = signature;
            document.getElementById('upgrade-submit-form').submit();
        },
        getPlanPricing(planId, priceMonthly, priceYearly) {
            let basePrice = this.billingCycle === 'yearly' ? parseFloat(priceYearly) : parseFloat(priceMonthly);
            
            if (!this.appliedCoupon) {
                return {
                    basePrice: basePrice,
                    finalPrice: basePrice,
                    discountAmount: 0,
                    hasDiscount: false,
                    reason: ''
                };
            }

            let c = this.appliedCoupon;
            
            // Plan restriction check
            if (c.plan_id && c.plan_id != planId) {
                return {
                    basePrice: basePrice,
                    finalPrice: basePrice,
                    discountAmount: 0,
                    hasDiscount: false,
                    reason: 'Coupon only applicable to ' + (c.plan_name || 'selected') + ' plan'
                };
            }

            // Min order amount check
            if (c.min_amount > 0 && basePrice < c.min_amount) {
                return {
                    basePrice: basePrice,
                    finalPrice: basePrice,
                    discountAmount: 0,
                    hasDiscount: false,
                    reason: 'Min. order ₹' + Number(c.min_amount).toLocaleString('en-IN') + ' required'
                };
            }

            // Calculate discount
            let discount = 0;
            if (c.discount_type === 'percentage') {
                discount = (basePrice * c.discount_value) / 100;
                if (c.max_discount_amount && c.max_discount_amount > 0) {
                    discount = Math.min(discount, c.max_discount_amount);
                }
            } else {
                discount = Math.min(c.discount_value, basePrice);
            }

            discount = Math.round(discount * 100) / 100;
            let finalPrice = Math.max(0, Math.round((basePrice - discount) * 100) / 100);

            return {
                basePrice: basePrice,
                finalPrice: finalPrice,
                discountAmount: discount,
                hasDiscount: discount > 0,
                discountType: c.discount_type,
                discountValue: c.discount_value,
                reason: ''
            };
        }
    }">


        <style>
        .gdh-billing{font-size:14px}.gdh-billing .bill-card{border:1px solid var(--bill-line,#26282D);border-radius:12px;padding:22px;min-width:0}.gdh-billing .bill-number{font-size:28px;font-weight:600;letter-spacing:-.035em;font-variant-numeric:tabular-nums}.gdh-billing .bill-btn{min-height:42px;border-radius:8px;padding:10px 16px;font-weight:600;display:inline-flex;justify-content:center;align-items:center;cursor:pointer}.gdh-billing .bill-primary{background:#F5A524;color:#16130B}.gdh-billing .bill-primary:hover{background:#E09414}.gdh-billing button:disabled{opacity:.55;cursor:not-allowed}.gdh-billing :focus-visible{outline:2px solid #F5A524;outline-offset:3px}.gdh-billing .bill-plan{display:flex;flex-direction:column}.gdh-billing .bill-plan ul{list-style:none;padding:0;margin:0}.gdh-billing .bill-plan li{overflow-wrap:anywhere}.gdh-billing [x-cloak]{display:none!important}.gdh-billing .bill-card{border-color:var(--color-line,#E4E4DF)}.dark .gdh-billing .bill-card{border-color:#26282D}.gdh-billing .bill-card.bill-current{border-color:#F5A524}.gdh-billing input{min-height:42px;font-size:16px}@media(max-width:640px){.gdh-billing .bill-card{padding:16px}.gdh-billing .bill-number{font-size:24px}}
        </style>
        <div class="gdh-billing space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-semibold text-fg tracking-tight">Subscription &amp; billing</h1><p class="text-sm text-fg-muted mt-1">Manage your GymDeskHub plan, usage and invoices.</p></div><a href="{{ route('contact') }}" class="bill-btn border border-line text-fg">Billing support</a></div>
            @if(session('error'))<div class="bill-card bg-surface text-red-600 dark:text-red-400" role="alert">{{ session('error') }}</div>@endif
            @if(session('success'))<div class="bill-card bg-surface text-emerald-600 dark:text-emerald-400" role="status">{{ session('success') }}</div>@endif
            @if($errors->any())<div class="bill-card bg-surface text-red-600 dark:text-red-400" role="alert">{{ $errors->first() }}</div>@endif
            @php($endDate = $isTrial ? $subscription?->trial_ends_at : $subscription?->ends_at)
            @php($isFree = $subscription?->plan && (float)$subscription->plan->price_monthly <= 0 && (float)$subscription->plan->price_yearly <= 0)
            <section class="bill-card bg-surface">
                <div class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-xs text-fg-muted">Current subscription</p><div class="flex flex-wrap items-center gap-3 mt-2"><h2 class="text-xl font-semibold text-fg">{{ $subscription?->plan?->name ?? 'No plan' }}</h2><span class="text-xs font-medium px-2 py-1 rounded-md {{ $isExpired ? 'text-red-600 dark:text-red-400 bg-red-500/10' : ($isTrial ? 'text-amber-700 dark:text-amber-400 bg-amber-500/10' : 'text-emerald-700 dark:text-emerald-400 bg-emerald-500/10') }}">{{ $isExpired ? 'Expired' : ($isTrial ? 'Trial' : ($subscription ? 'Active' : 'Not subscribed')) }}</span></div><p class="text-sm text-fg-muted mt-2">{{ $tenant->name }}</p></div><a href="#available-plans" class="bill-btn bill-primary">{{ $isExpired ? 'Renew subscription' : 'View plans' }}</a></div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 border-t border-line mt-5 pt-5"><div><p class="text-xs text-fg-muted">Billing cycle</p><p class="font-semibold text-fg mt-1">{{ $isFree ? 'Free' : ucfirst($subscription?->billing_cycle ?? 'Not set') }}</p></div><div><p class="text-xs text-fg-muted">{{ $isExpired ? 'Expired on' : ($isTrial ? 'Trial ends' : 'Current term ends') }}</p><p class="font-semibold text-fg mt-1">{{ $endDate?->format('d M Y') ?? '—' }}</p></div><div><p class="text-xs text-fg-muted">Payment provider</p><p class="font-semibold text-fg mt-1">Razorpay</p></div></div>
                @if($isExpired)<p class="mt-4 text-sm text-red-600 dark:text-red-400" role="alert">Your subscription has expired. Select an available plan to restore access.</p>@elseif($isTrial)<p class="mt-4 text-sm text-amber-700 dark:text-amber-400">{{ $daysLeft }} days remaining in your trial.</p>@endif
            </section>
            <section class="space-y-3"><h2 class="text-base font-semibold text-fg">Workspace usage</h2><div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                @foreach(['members'=>'Members','branches'=>'Branches','staff'=>'Staff accounts'] as $key=>$label)
                    @php($used = (int)($quotas[$key]['current'] ?? 0))
                    @php($limit = (int)($quotas[$key]['limit'] ?? 0))
                    <div class="bill-card bg-surface"><p class="text-sm text-fg-muted">{{ $label }}</p><p class="bill-number text-fg mt-1">{{ number_format($used) }} <span class="text-xs font-normal text-fg-muted">/ {{ $limit === -1 ? 'Unlimited' : number_format($limit) }}</span></p>@if($limit > 0)<div class="h-1.5 rounded-full bg-raised overflow-hidden mt-3" role="progressbar" aria-label="{{ $label }} used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100,round($used/$limit*100)) }}"><div class="h-full {{ $used >= $limit ? 'bg-red-500' : 'bg-amber-500' }}" style="width:{{ min(100,round($used/$limit*100)) }}%"></div></div>@endif</div>
                @endforeach
            </div></section>
            <section id="available-plans" class="space-y-4 scroll-mt-24">
                <div class="flex flex-wrap justify-between items-center gap-3"><div><h2 class="text-lg font-semibold text-fg">Available plans</h2><p class="text-sm text-fg-muted">Compare limits and features before changing your plan.</p></div><div class="flex rounded-lg border border-line bg-surface p-1"><button type="button" class="px-4 py-2 rounded-md text-sm" @click="billingCycle='monthly'" :class="billingCycle==='monthly'?'bg-raised text-fg font-semibold':'text-fg-muted'" :aria-pressed="billingCycle==='monthly'">Monthly</button><button type="button" class="px-4 py-2 rounded-md text-sm" @click="billingCycle='yearly'" :class="billingCycle==='yearly'?'bg-raised text-fg font-semibold':'text-fg-muted'" :aria-pressed="billingCycle==='yearly'">Yearly</button></div></div>
                <div class="bill-card bg-surface flex flex-wrap items-center justify-between gap-4"><div><label for="billing-coupon" class="font-semibold text-fg">Promo code</label><p class="text-xs text-fg-muted mt-1">Apply a code to see eligible discounts.</p></div><div class="flex flex-wrap gap-2 items-center"><input id="billing-coupon" type="text" x-model="couponCode" @keydown.enter.prevent="applyCoupon()" placeholder="Enter code" class="rounded-lg border border-line bg-raised text-fg px-3 w-40 max-w-full"><button type="button" @click="applyCoupon()" :disabled="isApplying" class="bill-btn border border-line text-fg" x-text="isApplying?'Checking…':'Apply'"></button><button type="button" x-show="appliedCoupon" x-cloak @click="removeCoupon()" class="bill-btn text-fg-muted">Remove</button></div><p x-show="couponMessage" x-cloak x-text="couponMessage" class="w-full text-emerald-600 dark:text-emerald-400 text-sm" role="status"></p><p x-show="couponError" x-cloak x-text="couponError" class="w-full text-red-600 dark:text-red-400 text-sm" role="alert"></p></div>
                <p x-show="paymentError" x-cloak x-text="paymentError" class="text-sm text-red-600 dark:text-red-400" role="alert"></p>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                @foreach($plans as $p)
                    @php($current = $subscription?->plan_id == $p->id)
                    <article class="bill-card bill-plan bg-surface {{ $current ? 'bill-current' : '' }}" x-data="{ get pricing(){return getPlanPricing({{ $p->id }},{{ (float)$p->price_monthly }},{{ (float)$p->price_yearly }})} }">
                        <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-lg font-semibold text-fg">{{ $p->name }}</h3>@if($current)<span class="text-xs text-amber-700 dark:text-amber-400">Current plan</span>@elseif($p->is_popular)<span class="text-xs text-fg-muted">Popular</span>@endif</div>
                        <p class="text-sm text-fg-muted mt-2">{{ $p->description }}</p>
                        <div class="mt-5 mb-5"><del x-show="pricing.hasDiscount" x-cloak class="text-sm text-fg-muted" x-text="'{{ $currency }}'+pricing.basePrice.toLocaleString('en-IN')"></del><div class="flex flex-wrap items-baseline gap-1"><span class="bill-number text-fg" x-text="'{{ $currency }}'+pricing.finalPrice.toLocaleString('en-IN')"></span><span class="text-xs text-fg-muted" x-text="billingCycle==='yearly'?'/ year':'/ month'"></span></div><p class="text-xs text-emerald-600 dark:text-emerald-400" x-show="pricing.hasDiscount" x-cloak x-text="'You save {{ $currency }}'+pricing.discountAmount.toLocaleString('en-IN')"></p><p class="text-xs text-fg-muted" x-show="pricing.reason" x-cloak x-text="pricing.reason"></p></div>
                        <ul class="space-y-2 text-sm text-fg border-t border-line pt-4 mb-5">
                            @foreach(['member_limit'=>'Members','branch_limit'=>'Branches','staff_limit'=>'Staff accounts'] as $field=>$label)<li class="flex justify-between gap-2"><span class="text-fg-muted">{{ $label }}</span><strong class="font-medium">{{ (int)$p->$field === -1 ? 'Unlimited' : number_format($p->$field) }}</strong></li>@endforeach
                        </ul>
                        <div class="border-t border-line pt-4 mb-5 flex-1"><p class="text-xs font-medium text-fg-muted mb-3">Included features</p><ul class="space-y-2 text-sm text-fg">@foreach($p->features as $feature)<li class="flex gap-2"><span aria-hidden="true" class="text-emerald-600 dark:text-emerald-400">✓</span><span>{{ $feature->name }}</span></li>@endforeach</ul></div>
                        @if($current && !$isExpired && !$isTrial)<div class="bill-btn border border-line text-fg-muted">Current active plan</div>@else<button type="button" @click="initiateUpgrade({{ $p->id }}, '', {{ (float)$p->price_monthly }}, {{ (float)$p->price_yearly }})" :disabled="isProcessingPayment" class="bill-btn bill-primary w-full" x-text="isProcessingPayment?'Processing…':(pricing.finalPrice===0?'Activate free plan': '{{ $current ? 'Renew plan' : 'Select plan' }}')"></button>@endif
                    </article>
                @endforeach
                </div>
                <p class="text-xs text-fg-muted">Paid plans use Razorpay checkout. Review the <a href="{{ route('refund-policy') }}" class="underline">refund policy</a> before payment.</p>
            </section>
            <form id="upgrade-submit-form" action="{{ route('app.subscription.upgrade') }}" method="POST" class="hidden">@csrf
            @foreach(['plan-id','billing-cycle','coupon-code','razorpay-payment-id','razorpay-order-id','razorpay-signature'] as $field)<input type="hidden" name="{{ str_replace('-','_',$field) }}" id="hidden-{{ $field }}">@endforeach
            </form>
            <section class="bill-card bg-surface"><div class="flex items-center justify-between gap-3 mb-4"><div><h2 class="text-lg font-semibold text-fg">Billing history</h2><p class="text-sm text-fg-muted">Platform subscription invoices</p></div><span class="text-xs text-fg-muted">{{ count($invoices) }} invoices</span></div><div class="overflow-x-auto"><table class="w-full text-sm text-left min-w-[580px]"><thead class="border-b border-line text-fg-muted text-xs"><tr>@foreach(['Invoice','Date','Subtotal','Discount','Total','Status'] as $heading)<th scope="col" class="py-3 px-2 font-medium">{{ $heading }}</th>@endforeach</tr></thead><tbody class="divide-y divide-line">@forelse($invoices as $inv)<tr class="text-fg"><td class="py-3 px-2 font-medium">{{ $inv->invoice_number }}</td><td class="py-3 px-2">{{ $inv->invoice_date?->format('d M Y') }}</td><td class="py-3 px-2">{{ $currency }}{{ number_format($inv->subtotal,2) }}</td><td class="py-3 px-2">{{ $currency }}{{ number_format($inv->discount,2) }}</td><td class="py-3 px-2 font-semibold">{{ $currency }}{{ number_format($inv->total,2) }}</td><td class="py-3 px-2">{{ ucfirst(strtolower($inv->status)) }}</td></tr>@empty<tr><td colspan="6" class="py-8 text-center text-fg-muted">No subscription invoices yet.</td></tr>@endforelse</tbody></table></div></section>
        </div>
    </div>
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
</x-app-layout>
