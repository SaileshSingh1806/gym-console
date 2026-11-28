<x-guest-layout title="Subscription checkout | GymDeskHub" :noindex="true">
<div class="max-w-xl mx-auto px-5 py-12 text-white">
<h1 class="text-2xl font-semibold mb-6">Subscription checkout</h1>
<div class="rounded-xl border border-slate-700 bg-[#141518] p-6 space-y-5">
<h2 class="text-xl font-semibold">{{ $plan->name }}</h2>
<p class="text-slate-400 capitalize">{{ $billingCycle }} subscription</p>
<p class="text-3xl font-semibold">₹{{ number_format($price,2) }}</p>
@if(session('error'))<p role="alert" class="text-red-400">{{ session('error') }}</p>@endif
<p id="checkout-error" role="alert" class="text-red-400"></p>
<form id="checkout-form" method="POST" action="{{ route('auth.checkout.process') }}">@csrf
<input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_signature">
<button id="checkout-button" type="button" class="w-full rounded-lg bg-amber-500 text-black font-semibold py-3" @disabled($price > 0 && !$razorpayEnabled)>{{ $price > 0 ? 'Pay with Razorpay' : 'Activate free plan' }}</button>
</form>
@if($price > 0 && !$razorpayEnabled)<p class="text-slate-400">Online payments are temporarily unavailable. Contact support.</p>@endif
<p class="text-sm text-slate-400">Review our <a class="underline" href="{{ route('terms') }}">Terms</a> and <a class="underline" href="{{ route('refund-policy') }}">Refund policy</a> before continuing.</p>
</div></div>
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
