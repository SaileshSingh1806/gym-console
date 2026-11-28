<x-guest-layout :hide-nav="true" :hide-footer="true" :noindex="true" title="Subscription checkout — GymDeskHub">
<style>
.gdh-pay{background:#0D0E10;color:#ECEDEF;min-height:100vh;min-height:100dvh;font:14px/1.6 Inter,system-ui,sans-serif;padding:0 clamp(20px,5vw,72px);display:grid;grid-template-rows:auto 1fr auto;color-scheme:dark}.gdh-pay *{box-sizing:border-box}.gdh-pay a{color:#F5A524;text-decoration:none}.gdh-pay a:hover{text-decoration:underline}.gdh-pay :focus-visible{outline:2px solid #F5A524;outline-offset:3px}.gdh-pay-head,.gdh-pay-foot{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:72px;border-bottom:1px solid #26282D;font-size:13px}.gdh-pay-head img{height:32px;max-width:180px;width:auto;object-fit:contain}.gdh-pay-foot{border-bottom:0;border-top:1px solid #26282D;color:#A0A4AB;flex-wrap:wrap;padding:16px 0}.gdh-pay-main{width:100%;max-width:960px;margin:auto;padding:48px 0}.gdh-pay-main h1{font-size:clamp(28px,4vw,40px);font-weight:600;letter-spacing:-.04em;line-height:1.2;margin:12px 0}.gdh-pay-kicker{font-size:13px;font-weight:600;color:#F5A524}.gdh-pay p{color:#A0A4AB}.gdh-pay-grid{display:grid;grid-template-columns:1.15fr 1fr;gap:24px;margin-top:28px;align-items:start}.gdh-pay-card{padding:28px;border:1px solid #26282D;border-radius:12px;background:#141518;min-width:0}.gdh-pay-card h2{font-size:20px;font-weight:600;letter-spacing:-.02em;margin:0 0 12px}.gdh-pay-summary{display:grid;gap:12px;margin:24px 0}.gdh-pay-row{display:flex;justify-content:space-between;gap:12px;border-bottom:1px solid #26282D;padding-bottom:12px;color:#A0A4AB}.gdh-pay-row strong{color:#ECEDEF;font-weight:600;text-align:right}.gdh-pay-total{display:flex;justify-content:space-between;align-items:baseline;gap:12px}.gdh-pay-total strong{font-size:30px;letter-spacing:-.03em;font-weight:600;font-variant-numeric:tabular-nums}.gdh-pay-button{width:100%;min-height:48px;border:0;border-radius:8px;background:#F5A524;color:#16130B;font-weight:600;cursor:pointer;margin-top:20px}.gdh-pay-button:hover{background:#E09414}.gdh-pay-button:disabled{opacity:.55;cursor:not-allowed}.gdh-pay-alert{color:#F9A3A3!important;overflow-wrap:anywhere;font-size:13px;margin-top:12px}.gdh-pay-note{font-size:12px;margin-top:16px}.gdh-pay-status{border:1px solid #373A41;padding:12px;border-radius:8px;margin-bottom:16px;font-size:13px}
@media(max-width:720px){.gdh-pay-grid{grid-template-columns:1fr;gap:16px}.gdh-pay-main{padding:28px 0}.gdh-pay-card{padding:22px}.gdh-pay-head img{height:28px;max-width:145px}.gdh-pay-foot{justify-content:center;text-align:center}}
</style>
<div class="gdh-pay">
<header class="gdh-pay-head"><a href="{{ route('home') }}"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="GymDeskHub"></a><a href="{{ route('contact') }}">Contact support</a></header>
<main class="gdh-pay-main"><span class="gdh-pay-kicker">Step 3 of 3 · Activate workspace</span><h1>Complete your subscription</h1><p>Review your selected plan before continuing.</p>
<div class="gdh-pay-grid">
<section class="gdh-pay-card" aria-labelledby="order-summary"><h2 id="order-summary">Order summary</h2><div class="gdh-pay-summary"><div class="gdh-pay-row"><span>Selected plan</span><strong>{{ $plan->name }}</strong></div><div class="gdh-pay-row"><span>Billing period</span><strong>{{ ucfirst($billingCycle === 'yearly' ? 'annual' : $billingCycle) }}</strong></div><div class="gdh-pay-row"><span>Workspace</span><strong>{{ $tenant->name }}</strong></div><div class="gdh-pay-row"><span>Subscription amount</span><strong>₹{{ number_format($price,2) }}</strong></div></div><div class="gdh-pay-total"><span>Total payable</span><strong>₹{{ number_format($price,2) }}</strong></div><p class="gdh-pay-note">Digital software access. No physical delivery.</p></section>
<section class="gdh-pay-card" aria-labelledby="payment-title"><h2 id="payment-title">{{ $price > 0 ? 'Payment details' : 'Activate free plan' }}</h2>
<p>{{ $price > 0 ? 'Continue to Razorpay to choose your available payment method.' : 'No payment is required to activate this plan.' }}</p>
@if(session('success'))<div class="gdh-pay-status" role="status">{{ session('success') }}</div>@endif
@if(session('error'))<p role="alert" class="gdh-pay-alert">{{ session('error') }}</p>@endif
@if($errors->any())<p role="alert" class="gdh-pay-alert">{{ $errors->first() }}</p>@endif
<p id="checkout-error" role="alert" class="gdh-pay-alert"></p>
<form id="checkout-form" method="POST" action="{{ route('auth.checkout.process') }}">@csrf
<input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_signature">
<button id="checkout-button" type="button" class="gdh-pay-button" @disabled($price > 0 && !$razorpayEnabled)>{{ $price > 0 ? 'Pay ₹'.number_format($price,2).' with Razorpay' : 'Activate free plan' }}</button>
</form>
@if($price > 0 && !$razorpayEnabled)<p class="gdh-pay-note">Online payments are temporarily unavailable. Contact support.</p>@endif
<p class="gdh-pay-note">By continuing, review our <a href="{{ route('terms') }}">Terms</a>, <a href="{{ route('refund-policy') }}">Refund policy</a>, <a href="{{ route('privacy') }}">Privacy policy</a> and <a href="{{ route('shipping-policy') }}">Digital delivery policy</a>.</p></section>
</div></main><footer class="gdh-pay-foot"><span>© {{ date('Y') }} GymDeskHub</span><span>Questions about billing? <a href="{{ route('contact') }}">Contact support</a></span></footer></div>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.getElementById('checkout-button').addEventListener('click', async function(){
 const button=this, error=document.getElementById('checkout-error'), form=document.getElementById('checkout-form');
 button.disabled=true;error.textContent='';
 function complete(result){for(const name of ['razorpay_payment_id','razorpay_order_id','razorpay_signature'])form.elements[name].value=result[name]||'';form.submit();}
 try{
 const res=await fetch(@json(route('auth.checkout.order')),{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({plan_id:@json($plan->id),billing_cycle:@json($billingCycle)})});
 const data=await res.json();if(!res.ok)throw new Error(data.message||'Unable to start checkout.');
 if(data.amount_paise===0){complete({razorpay_order_id:data.order_id});return;}
 const gateway=new Razorpay({key:data.key_id,order_id:data.order_id,amount:data.amount_paise,currency:data.currency,name:data.name,description:data.description,prefill:data.prefill,theme:data.theme,handler:complete,modal:{ondismiss:()=>button.disabled=false}});
 gateway.on('payment.failed',()=>{error.textContent='Payment failed. Please retry.';button.disabled=false;});gateway.open();
 }catch(e){error.textContent=e.message;button.disabled=false;}
});
</script>
</x-guest-layout>
