<x-app-layout header="Custom Diet Plan">
<div class="max-w-5xl mx-auto pb-24 space-y-4">
<a href="{{ route('custom-diets.index') }}" class="text-sm text-fg-muted">← Custom diet plans</a>
<h1 class="text-2xl font-semibold text-fg">{{ $plan?'Edit custom diet plan':'Create custom diet plan' }}</h1>
<p class="text-sm text-fg-muted">Paste formatted content from Word, Excel or ChatGPT. Gym branding is added automatically.</p>
@if($errors->any())<div class="text-sm text-red-500">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form method="POST" action="{{ $plan?route('custom-diets.update',$plan->id):route('custom-diets.store') }}" id="custom-diet-form" class="space-y-4">
@csrf @if($plan) @method('PUT') @endif
<div class="grid sm:grid-cols-2 gap-3">
<label class="block text-sm text-fg-muted">Plan title<input required name="title" maxlength="160" value="{{ old('title',$plan?->title??'Personalized Diet Plan') }}" class="mt-1 w-full rounded-lg border border-line bg-surface text-fg p-3"></label>
<label class="block text-sm text-fg-muted">Member<select name="member_id" required class="mt-1 w-full rounded-lg border border-line bg-surface text-fg p-3"><option value="">Select member</option>@foreach($members as $member)<option value="{{ $member->id }}" @selected((int)old('member_id',$plan?->member_id)===$member->id)>{{ $member->full_name }} · {{ $member->member_code }}</option>@endforeach</select></label>
<label class="block text-sm text-fg-muted">Plan date<input type="date" required name="plan_date" value="{{ old('plan_date',$plan?->plan_date?->toDateString()??now()->toDateString()) }}" class="mt-1 w-full rounded-lg border border-line bg-surface text-fg p-3"></label>
</div>
<div class="border border-line rounded-lg overflow-hidden">
<div id="diet-toolbar" class="flex flex-wrap gap-1 p-2 bg-raised border-b border-line text-fg text-sm">
@foreach(['bold'=>'Bold','italic'=>'Italic','underline'=>'Underline','insertUnorderedList'=>'Bullets','insertOrderedList'=>'Numbering','justifyLeft'=>'Left','justifyCenter'=>'Center','undo'=>'Undo','redo'=>'Redo'] as $cmd=>$label)<button type="button" data-command="{{ $cmd }}" class="px-3 py-2 rounded border border-line">{{ $label }}</button>@endforeach
<button type="button" data-heading="h2" class="px-3 py-2 rounded border border-line">Heading</button><button type="button" data-heading="p" class="px-3 py-2 rounded border border-line">Paragraph</button><button type="button" id="diet-insert-table" class="px-3 py-2 rounded border border-line">Insert table</button>
</div>
<div id="diet-content" contenteditable="true" role="textbox" aria-label="Diet plan content" aria-multiline="true" class="diet-content" style="min-height:270mm;max-width:210mm;margin:auto;background:white;color:#171717;padding:12mm;overflow-x:auto"></div>
</div>
<input type="hidden" name="content_html" id="diet-content-input">
<dialog id="diet-preview-dialog" style="width:min(95vw,850px);max-height:90vh;padding:0;border:1px solid #ccc;background:white;color:#171717"><div style="padding:12px;display:flex;justify-content:flex-end"><button type="button" id="diet-preview-close">Close preview</button></div><iframe id="diet-preview-frame" sandbox style="width:100%;height:75vh;border:0" title="Diet document preview"></iframe></dialog>
<div class="flex flex-wrap justify-end gap-2"><button type="button" id="diet-preview" class="px-4 py-3 rounded-lg border border-line text-fg text-sm">Preview document</button><button name="action" value="draft" class="px-4 py-3 rounded-lg border border-line text-fg text-sm">Save draft</button><button name="action" value="publish" class="px-4 py-3 rounded-lg text-sm font-semibold" style="background:#F5A524;color:#16130B">Save &amp; publish</button></div>
<p class="text-xs text-fg-muted">Publishing makes this document visible to the selected member. Saving as draft hides it. Word table widths, colors and safe text formatting are retained where available. Floating objects and images are not imported; scripts and unsupported formatting are removed.</p>
</form></div>
<style>.diet-content{font:14px/1.6 Inter,Arial,sans-serif}.diet-content h2{font-size:20px;font-weight:600;margin:14px 0 8px}.diet-content h3{font-size:16px;font-weight:600;margin:12px 0 6px}.diet-content p{margin:5px 0}.diet-content table{width:100%;border-collapse:collapse;margin:10px 0}.diet-content th,.diet-content td{border:1px solid #ccc;padding:7px;min-width:30px}.diet-content th{background:#eee;font-weight:600}.diet-content ul{list-style:disc;padding-left:24px}.diet-content ol{list-style:decimal;padding-left:24px}</style>
<script>
(()=>{const editor=document.getElementById('diet-content'),input=document.getElementById('diet-content-input');
const allowed=new Set('P DIV SPAN BR H1 H2 H3 H4 H5 H6 STRONG B EM I U S UL OL LI TABLE THEAD TBODY TFOOT TR TH TD BLOCKQUOTE HR SUB SUP PRE CODE CAPTION COLGROUP COL'.split(' '));
const drop=new Set('SCRIPT STYLE IFRAME OBJECT EMBED SVG MATH TEMPLATE FORM INPUT BUTTON TEXTAREA SELECT LINK META BASE IMG VIDEO AUDIO NOSCRIPT HEAD'.split(' '));
function clean(html){const doc=new DOMParser().parseFromString(html,'text/html'),out=document.createElement('div');function copy(n,p){if(n.nodeType===3){p.append(document.createTextNode(n.textContent));return}if(n.nodeType!==1||drop.has(n.tagName))return;let t=p;if(allowed.has(n.tagName)){t=document.createElement(n.tagName);if(['TD','TH'].includes(n.tagName))for(const a of ['colspan','rowspan']){const v=n.getAttribute(a);if(/^\\d+$/.test(v||'')&&Number(v)>=1&&Number(v)<=20)t.setAttribute(a,v)}for(const k of ['textAlign','fontWeight','fontStyle','textDecoration']){const v=n.style?.[k];if(v&&/^(left|center|right|justify|bold|normal|400|500|600|700|italic|underline|line-through)$/.test(v))t.style[k]=v}for(const k of ['color','backgroundColor','width','maxWidth','fontSize','padding','paddingLeft','paddingRight','paddingTop','paddingBottom','marginTop','marginBottom','textIndent','verticalAlign','borderCollapse','lineHeight']){
const v=n.style?.[k];if(!v)continue;
if(['color','backgroundColor'].includes(k)){if(/^(#[0-9a-f]{3,6}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)|black|white|red|green|blue|gray|grey|transparent)$/i.test(v))t.style[k]=v;continue}
if(/^(0|\d{1,4}(\.\d{1,3})?(px|pt|%|em|rem|cm|mm|in)|top|middle|bottom|baseline|collapse|separate|[1-2](\.\d{1,2})?)$/.test(v))t.style[k]=v;
}if(['TD','TH','COL','TABLE'].includes(n.tagName)&&!t.style.width&&/^\d{1,3}%$/.test(n.getAttribute('width')||''))t.style.width=n.getAttribute('width');p.append(t)}for(const ch of n.childNodes)copy(ch,t)}for(const n of doc.body.childNodes)copy(n,out);return out.innerHTML}
editor.innerHTML=clean({{ \Illuminate\Support\Js::from(old('content_html',$plan?->content_html??'')) }});
editor.addEventListener('paste',e=>{e.preventDefault();const html=e.clipboardData.getData('text/html');if(html)document.execCommand('insertHTML',false,clean(html));else document.execCommand('insertText',false,e.clipboardData.getData('text/plain'))});
document.querySelectorAll('#diet-toolbar button').forEach(btn=>btn.addEventListener('mousedown',e=>e.preventDefault()));
document.querySelectorAll('[data-command]').forEach(btn=>btn.onclick=()=>{editor.focus();document.execCommand(btn.dataset.command)});
document.querySelectorAll('[data-heading]').forEach(btn=>btn.onclick=()=>{editor.focus();document.execCommand('formatBlock',false,btn.dataset.heading)});
document.getElementById('diet-insert-table').onclick=()=>{editor.focus();document.execCommand('insertHTML',false,'<table><thead><tr><th>Food item</th><th>Quantity</th><th>Kcal</th><th>Protein</th><th>Carbs</th><th>Fat</th></tr></thead><tbody><tr><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr></tbody></table><p><br></p>')};
document.getElementById('diet-preview').onclick=()=>{
const dialog=document.getElementById('diet-preview-dialog'), frame=document.getElementById('diet-preview-frame');
const escape=s=>{const el=document.createElement('span');el.textContent=s||'';return el.innerHTML};
const form=document.getElementById('custom-diet-form'), member=form.elements.member_id;
const gym={{ \Illuminate\Support\Js::from(auth()->user()->tenant?->name ?? '') }};
const logo={{ \Illuminate\Support\Js::from(auth()->user()->tenant?->logo_url ?? '') }};
const logoUrl=logo && (/^https?:\/\//i.test(logo)||logo.startsWith('/')) ? logo : (logo?'/storage/'+logo:'');
frame.srcdoc='<html><head><meta charset="utf-8"><style>body{font:13px/1.5 Arial,sans-serif;color:#171717;margin:35px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #ccc;padding:6px}h2{font-size:18px}.mark{position:fixed;top:48%;left:50%;transform:translate(-50%,-50%) rotate(-25deg);opacity:.045;font-size:48px;text-align:center;width:94%;z-index:-1}header{display:flex;align-items:center;gap:14px;border-bottom:1px solid #333;padding-bottom:12px}footer{border-top:1px solid #aaa;margin-top:20px;padding-top:8px;font-size:11px;color:#666}</style></head><body><div class="mark">'+(logoUrl?'<img style="width:65%;max-width:420px;height:auto" src="'+escape(logoUrl).replace(/"/g,'&quot;')+'"><br>':'')+escape(gym)+'</div><header>'+(logoUrl?'<img width="90" src="'+escape(logoUrl).replace(/"/g,'&quot;')+'">':'')+'<h1>'+escape(gym)+'</h1></header><h2>'+escape(form.elements.title.value)+'</h2><p>'+escape(member.options[member.selectedIndex]?.text||'')+' · '+escape(form.elements.plan_date.value)+'</p>'+clean(editor.innerHTML)+'<footer>'+escape(gym)+' · Nutrition &amp; Fitness</footer></body></html>';dialog.showModal();};
document.getElementById('diet-preview-close').onclick=()=>document.getElementById('diet-preview-dialog').close();
document.getElementById('custom-diet-form').addEventListener('submit',()=>{input.value=clean(editor.innerHTML)});
})();
</script></x-app-layout>