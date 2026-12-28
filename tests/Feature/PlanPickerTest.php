<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;

class PlanPickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_compact_picker_keeps_selection_and_fees_in_sync(): void
    {
        $plans = collect(range(1,9))->mapWithKeys(fn ($id)=>[$id=>(object)[
            'id'=>$id, 'name'=>[1=>'Trial Pack',2=>'Couple Offer',3=>'Christmas Group Offer'][$id] ?? 'Standard '.$id,
            'price'=>[1=>500,2=>15000,3=>25000][$id] ?? 9999, 'max_members'=>$id<=3 ? $id : 1,
            'duration_value'=>1,'duration_type'=>$id===1?'days':'years','plan_type'=>'single',
        ]]);
        $picker = view('app.members.partials.plan-picker',[
            'membershipPlans'=>$plans,'key'=>'selectedPlanId','existing'=>false,'currency'=>'₹',
        ])->render();
        $this->assertStringContainsString('name="membership_plan_id"',$picker);
        if (!getenv('PICKER_ALPINE')) return;

        $dir = sys_get_temp_dir().'/plan-'.bin2hex(random_bytes(6));
        mkdir($dir,0700);
        try {
            copy(getenv('PICKER_ALPINE'),$dir.'/alpine.js');
            $html = <<<'HTML'
<!doctype html><meta charset="utf-8"><style>*{box-sizing:border-box}body{margin:10px}button{border:0;background:none}form{max-width:480px}input:focus{outline:2px solid orange!important;box-shadow:0 0 0 3px orange!important}</style>
<script defer src="alpine.js"></script>
<script>window.testPlans = PLANS;</script>
<form x-data="{plans:window.testPlans,selectedPlanId:'2',onPlanChange(){window.fee=this.plans[this.selectedPlanId]?.price || 0}}">
PICKER
</form>
<script>
window.onerror = message=>{document.body.dataset.error=message};
const check = (v,msg)=>{if(!v)parent.postMessage(msg+' '+(document.body.dataset.error||''),'*'); if(!v)throw Error(msg)};
const find = s=>document.querySelector(s);
window.onload=()=>setTimeout(()=>{
    const trigger=find('.gp-trigger'), panel=find('.gp-panel'), search=find('input');
    const key=k=>search.dispatchEvent(new KeyboardEvent('keydown',{key:k,bubbles:true,cancelable:true}));
    check(trigger.innerText.includes('Couple Offer'),'preselection');
    if(innerWidth>500) find('form').style.marginTop=(innerHeight-130)+'px';
    trigger.click();
    const box=panel.getBoundingClientRect();
    const field=trigger.getBoundingClientRect();
    check(Math.abs(field.width-box.width)<1 && Math.abs(field.left-box.left)<1,'aligned edges');
    check(box.height<=300,'compact panel');
    check(document.activeElement===search && getComputedStyle(search).outlineStyle==='none' && getComputedStyle(search).boxShadow==='none','single focus indicator');
    check(find('.gp-price').getBoundingClientRect().left-find('.gp-caption').getBoundingClientRect().right>=10,'price spacing');
    check(box.width>0 && box.height>100 && box.bottom<=innerHeight && box.top>=0 && box.left>=0 && box.right<=innerWidth,'placement');
    check(find('.gp-list').scrollHeight>find('.gp-list').clientHeight,'bounded list');
    search.value='25,000';search.dispatchEvent(new Event('input'));
    check(document.querySelectorAll('.gp-row').length===1,'filter');
    key('ArrowDown');key('Enter');
    setTimeout(()=>{
        check(window.fee===25000 && new FormData(find('form')).get('membership_plan_id')==='3','fee and plan');
        trigger.click();find('.gp-clear').click();
        setTimeout(()=>{
            check(window.fee===0 && panel.hidden,'clear');
            trigger.click();key('Escape');check(panel.hidden,'escape');
            parent.postMessage('yes','*');
        },50);
    },50);
},100);
</script>
HTML;
            file_put_contents($dir.'/test.html',strtr($html,['PLANS'=>$plans->toJson(),'PICKER'=>$picker]));
            foreach (['320,568','375,667','430,800','768,1024','844,390','1440,900'] as $size) {
                [$width,$height] = explode(',',$size);
                file_put_contents($dir.'/frame.html', '<!doctype html><body style="margin:0"><iframe style="border:none" width="'.$width.'" height="'.$height.'" src="test.html"></iframe><script>window.addEventListener("message",e=>{document.body.dataset.result=e.data})</script>');
                $chrome = new Process(['google-chrome','--headless','--disable-gpu','--no-first-run',
                    '--user-data-dir='.$dir.'/profile','--window-size=1500,1100','--virtual-time-budget=2000',
                    '--dump-dom','file://'.$dir.'/frame.html']);
                $chrome->mustRun();
                preg_match('/<body[^>]*>/',$chrome->getOutput(),$body);
                $this->assertStringContainsString('data-result="yes"',$body[0] ?? '',$size.' '.$chrome->getErrorOutput());
            }
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }

    public function test_review_requires_confirmation_and_preserves_split_and_group_details(): void
    {
        $view = view('app.members.partials.registration-review')->render();
        $this->assertStringContainsString('Confirm &amp; save',$view);
        if (!getenv('PICKER_ALPINE')) return;

        $dir = sys_get_temp_dir().'/review-'.bin2hex(random_bytes(6));
        mkdir($dir,0700);
        try {
            copy(getenv('PICKER_ALPINE'),$dir.'/alpine.js');
            $html = <<<'HTML'
<!doctype html><meta charset="utf-8">
<script defer src="alpine.js"></script>
<form x-data="{}" x-init="$nextTick(() => window.bindRegistrationReview($el,'₹'))">
<input name="mode" value="new"><input name="first_name" value="First">
<input name="phone" value="9876543210"><input name="membership_plan_id" value="1">
<input name="group_members[0][first_name]" value="Second"><input name="group_members[0][phone]" value="9876543211">
<input name="is_split_payment" value="1"><input name="split_amount_1" value="4000"><input name="split_amount_2" value="5000">
<input name="split_method_1" value="cash"><input name="split_method_2" value="upi">
<div data-expiry></div><div data-lead></div>
REVIEW
</form>
<script>
const form = document.querySelector('form');
const dialog = document.querySelector('dialog');
let saved = 0;
window.fetch = async () => ({ok:true,json:async()=>({
    quote:{name:'Couple',price:1500000,total:1500000,tax:0,discount:0,start:'01 Jan 2026',expiry:'01 Jan 2027'},
    lead:{name:'First',date:'12 Dec',quote:15000,url:'#'}
})});
window.onload=()=>setTimeout(()=>{
    form.addEventListener('submit',e=>{if(!e.defaultPrevented) saved++; e.preventDefault()});
    form.requestSubmit();
    setTimeout(()=>{
        if(!dialog.open || saved || !['Second','6,000.00','01 Jan 2027','Matching enquiry'].every(s=>dialog.textContent.includes(s))) return;
        document.querySelector('[data-edit]').click();
        if(dialog.open || saved) return;
        form.requestSubmit();
        setTimeout(()=>{
            document.querySelector('[data-confirm]').click();
            if(saved===1 && !dialog.open) document.body.dataset.result='yes';
        },50);
    },50);
},100);
</script>
HTML;
            file_put_contents($dir.'/test.html',str_replace('REVIEW',$view,$html));
            $chrome = new Process(['google-chrome','--headless','--disable-gpu','--no-first-run','--user-data-dir='.$dir.'/profile',
                '--virtual-time-budget=2000','--dump-dom','file://'.$dir.'/test.html']);
            $chrome->mustRun();
            $this->assertStringContainsString('<body data-result="yes"',$chrome->getOutput());
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }
}
