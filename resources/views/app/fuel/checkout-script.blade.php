<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
window.fuelCheckout = async function(url, payload = {}) {
    const csrf=document.querySelector('meta[name="csrf-token"]').content;
    const post=async (endpoint,data)=>{
        const res=await fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(data)});
        const json=await res.json().catch(()=>({}));
        if(!res.ok) throw new Error(json.message||'Unable to complete request. Open My orders.');
        return json;
    };
    if(typeof Razorpay!=='function') throw new Error('Payment service could not load.');
    const order=await post(url,payload);
    const verifyTemplate=@js(route('app.portal.fuel.verify',['reference'=>'__REF__']));
    const historyUrl=@js(route('app.portal.fuel.orders'));
    await new Promise((resolve,reject)=>{
        const checkout=new Razorpay({key:order.key,order_id:order.order_id,amount:order.amount,currency:order.currency,name:order.name,description:'Fuel Bar order (test)',handler:async response=>{
            try { await post(verifyTemplate.replace('__REF__',encodeURIComponent(order.reference)),response);window.location.assign(historyUrl);resolve(); }
            catch(e){reject(new Error('Payment verification incomplete. If charged, do not pay again. Open My orders or contact your gym.'));}
        },modal:{ondismiss:()=>{window.location.assign(historyUrl);resolve();}}});
        checkout.on('payment.failed',()=>reject(new Error('Payment failed. Open My orders to resume.')));
        checkout.open();
    });
};
</script>
