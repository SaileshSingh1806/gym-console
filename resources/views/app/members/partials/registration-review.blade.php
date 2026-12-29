@once
<script>
window.bindRegistrationReview = function(form, currency) {
    if (form.dataset.reviewReady) return;
    form.dataset.reviewReady = '1';
    const find = s => form.querySelector(s);
    const val = key => form.elements.namedItem(key)?.value || '';
    const money = cents => currency+(cents/100).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
    const amount = key => Math.round(Number(val(key)||0)*100);
    const dialog = find('[data-review]');
    const note = find('[data-review-error]');
    const lead = find('[data-lead]');
    const expiry = find('[data-expiry]');
    const existing = val('mode')==='existing';
    const snapshot = () => ({
        phone:val('phone'), lead_id:val('lead_id'), branch_id:val('branch_id'),
        membership_plan_id:val('membership_plan_id'), start_date:val(existing?'start_date':'join_date'),
        discount:val('discount')
    });
    let sequence=0, timer, saving=false, busy=false, checked, lastQuote, lastQuery;
    function item(parent,label,value) {
        const line = document.createElement('div');
        line.className='flex items-start justify-between gap-4 py-1.5';
        const caption = document.createElement('span');
        caption.className='text-fg-muted';
        caption.textContent=label;
        const text = document.createElement('strong');
        text.className='font-medium text-right break-words min-w-0';
        text.textContent=value;
        line.append(caption,text);
        parent.append(line);
    }
    function paid() {
        return val('is_split_payment')==='1' ? amount('split_amount_1')+amount('split_amount_2') : amount('initial_payment_amount');
    }
    function summary(target,q) {
        target.replaceChildren();
        if (!q) return;
        item(target,'Plan',q.name);
        item(target,'Start → Expiry',q.start+' → '+q.expiry);
        item(target,'Price / Discount',money(q.price)+' / '+money(q.discount));
        if (q.tax) item(target,'Tax',money(q.tax));
        item(target,'Total',money(q.total));
        if (val('is_split_payment')==='1') {
            for (const i of [1,2]) item(target,'Payment '+i,val('split_method_'+i).toUpperCase()+' · '+money(amount('split_amount_'+i)));
        } else item(target,'Pay now',val('payment_method').toUpperCase()+' · '+money(paid()));
        item(target,'Outstanding',money(Math.max(q.total-paid(),0)));
    }
    function fingerprint() {
        return JSON.stringify([...new FormData(form)].filter(([k,v])=>typeof v==='string' && !k.includes('photo_data')));
    }
    async function refresh(review=false) {
        clearTimeout(timer);
        const id=++sequence, data=snapshot();
        const before = review ? fingerprint() : null;
        note.textContent='';
        try {
            const res=await fetch('{{ route('app.members.preview') }}',{
                method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':val('_token')},
                body:JSON.stringify(data)
            });
            if (!res.ok) throw Error();
            const result=await res.json();
            if (sequence!==id || !form.isConnected) return;
            const q=result.quote;
            lastQuery=JSON.stringify(data);
            lastQuote=q;
            lead.replaceChildren();
            if (result.lead) {
                const a=document.createElement('a');
                a.href=result.lead.url;
                a.target='_blank';
                a.rel='noopener';
                a.className='underline font-medium';
                a.textContent='Matching enquiry · '+result.lead.name+' · '+result.lead.date+
                    (result.lead.quote===null?'':' · Quoted '+money(Math.round(result.lead.quote*100)));
                lead.append(a);
            } else if (result.ambiguous) lead.textContent='Multiple enquiries found. Open the correct enquiry in CRM to link it.';
            expiry.textContent=q?'Expires '+q.expiry:'';
            summary(find('[data-summary]'),q);
            if (!review) return;
            if (before!==fingerprint()) {note.textContent='Details changed. Please review again.';return}
            if (q && (paid()>q.total || q.discount>q.price || (val('is_split_payment')==='1' && paid()===0))) {
                note.textContent='Check discount and payment amounts before saving.';
                return;
            }
            const people=find('[data-people]');
            people.replaceChildren();
            item(people,'Member',existing?find('[data-existing-name]').textContent:val('first_name')+' '+val('last_name')+' · '+val('phone'));
            for (const input of form.querySelectorAll('input[name^="group_members"][name$="[first_name]"]')) {
                const prefix=input.name.slice(0,-12);
                item(people,'Additional member',input.value+' '+val(prefix+'[last_name]')+' · '+val(prefix+'[phone]'));
            }
            item(people,'Branch',form.elements.namedItem('branch_id')?.selectedOptions[0]?.textContent.trim()||'—');
            if (lead.textContent) item(people,'CRM',lead.textContent);
            if (!q) item(people,'Plan','No membership selected');
            summary(find('[data-review-bill]'),q);
            checked=before;
            dialog.showModal();
        } catch {
            if (sequence===id) note.textContent='Could not verify registration. Check the form and try again.';
        }
    }
    function schedule(e) {
        if (e && !['branch_id','phone','membership_plan_id','join_date','start_date','discount','initial_payment_amount','split_amount_1','split_amount_2','payment_method','split_method_1','split_method_2'].includes(e.target.name)) return;
        if (lastQuery===JSON.stringify(snapshot())) {
            clearTimeout(timer);
            sequence++;
            summary(find('[data-summary]'),lastQuote);
            return;
        }
        lastQuery=null;
        clearTimeout(timer);
        sequence++;
        expiry.textContent='';
        lead.replaceChildren();
        find('[data-summary]').replaceChildren();
        timer=setTimeout(()=>refresh(),280);
    }
    form.addEventListener('click',e=>{if (e.target.closest('[data-split-toggle]')) setTimeout(schedule,0)});
    form.addEventListener('input',schedule);
    form.addEventListener('change',schedule);
    form.addEventListener('submit',async e=>{
        if (form.dataset.reviewApproved === '1' && !saving) {saving=true;return}
        e.preventDefault();
        if (busy || saving || dialog.open) return;
        busy=true;
        try {await refresh(true)} finally {busy=false}
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) saving=false;
    });
    find('[data-edit]').onclick=()=>dialog.close();
    find('[data-confirm]').onclick=()=>{
        dialog.close();
        if (checked!==fingerprint()) {note.textContent='Details changed. Please review again.';return}
        form.dataset.reviewApproved='1';
        try {form.requestSubmit()} finally {delete form.dataset.reviewApproved}
    };
    schedule();
};
</script>
@endonce
<div class="space-y-2 text-sm">
    <div data-summary class="empty:hidden rounded-xl bg-raised border border-line p-4"></div>
    <p role="alert" data-review-error class="text-red-500"></p>
    <dialog data-review class="m-auto rounded-xl bg-surface text-fg border border-line p-5 backdrop:bg-black/60" style="width:min(460px,94vw);max-height:85dvh;overflow:auto">
        <h2 class="font-semibold text-lg mb-3">Review registration</h2>
        <div data-people></div>
        <div data-review-bill class="border-t border-line my-3 pt-2"></div>
        <div class="flex justify-end gap-3 mt-4">
            <button type="button" data-edit class="border border-line rounded-lg px-4 py-2">Edit</button>
            <button type="button" data-confirm class="rounded-lg px-4 py-2 bg-amber-500 text-slate-950 font-semibold">Confirm &amp; save</button>
        </div>
    </dialog>
</div>