<x-app-layout header="Upload Diet Plan">
<div class="max-w-3xl mx-auto space-y-5 pb-24">
<a href="{{ route('custom-diets.index') }}" class="text-sm text-fg-muted">← Custom Diet Plans</a>
<h1 class="text-2xl font-semibold text-fg">Upload Diet Plan</h1>
<p class="text-sm text-fg-muted">Upload a PDF to add your gym header, footer and watermark. Word documents must first be exported as PDF.</p>
@if($errors->any())<div class="text-sm text-red-500">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form id="upload-diet" class="space-y-4" method="POST" action="{{ route('custom-diets.upload.store') }}" enctype="multipart/form-data">
@csrf
<label class="block text-sm text-fg-muted">Member<select required name="member_id" class="mt-1 w-full rounded-lg border border-line bg-surface text-fg p-3"><option value="">Select member</option>@foreach($members as $member)<option value="{{ $member->id }}" data-branch="{{ $member->branch_id }}">{{ $member->full_name }} · {{ $member->member_code }}</option>@endforeach</select></label>
<label class="block text-sm text-fg-muted">Title<input required maxlength="160" name="title" value="Personalized Diet Plan" class="mt-1 w-full rounded-lg border border-line bg-surface text-fg p-3"></label>
<label class="block text-sm text-fg-muted">Plan date<input required type="date" name="plan_date" value="{{ now()->toDateString() }}" class="mt-1 w-full rounded-lg border border-line bg-surface text-fg p-3"></label>
<label class="block border border-dashed border-line rounded-lg p-5 text-sm text-fg">PDF document (up to 20 MB)<input id="source-pdf" type="file" accept="application/pdf,.pdf" required class="block w-full mt-3 text-sm"></label>
<div class="border border-line rounded-lg bg-surface p-4 space-y-3 text-sm text-fg"><h2 class="font-semibold">Document branding</h2><label class="flex gap-2"><input id="brand-header" type="checkbox" checked> Gym header</label><label class="flex gap-2"><input id="brand-footer" type="checkbox" checked> Gym footer and page number</label><label class="flex gap-2"><input id="brand-watermark" type="checkbox" checked> Large gym logo watermark</label><label class="block">Watermark opacity <output id="opacity-value">6%</output><input id="brand-opacity" type="range" min="3" max="15" value="6" class="block w-full"></label></div>
<div class="border border-line rounded-lg bg-surface p-4 space-y-2 text-sm text-fg"><label for="source-trim" class="block font-medium">Remove blank space above original content</label><div class="flex items-center gap-3"><input id="source-trim" type="range" min="0" max="35" step="1" value="0" class="flex-1"><output id="trim-value">0 mm</output></div><p class="text-xs text-fg-muted">Optional: trim the top margin of each source page. Check every page in Preview before saving; trimming can remove content near the top.</p></div>
<p id="upload-status" role="status" class="text-sm text-fg-muted"></p>
<div class="flex flex-wrap justify-end gap-2"><button type="button" id="preview-pdf" class="border border-line rounded-lg px-4 py-3 text-fg text-sm">Preview PDF</button><button name="action" value="draft" class="border border-line rounded-lg px-4 py-3 text-fg text-sm">Save draft</button><button name="action" value="publish" class="rounded-lg px-4 py-3 text-sm font-semibold" style="background:#F5A524;color:#16130B">Save &amp; publish</button></div>
</form>
<iframe id="pdf-preview" title="Branded PDF preview" hidden class="w-full border border-line rounded-lg" style="height:75vh"></iframe>
</div>
<script src="{{ asset('build/pdf-lib-1.17.1.min.js') }}?v=2"></script>
<script type="module">
const form=document.getElementById('upload-diet'),status=document.getElementById('upload-status'),source=document.getElementById('source-pdf'),preview=document.getElementById('pdf-preview');
const gym={{ \Illuminate\Support\Js::from(['name'=>$tenant->name,'address'=>$tenant->address,'phone'=>$tenant->phone,'email'=>$tenant->email,'logo'=>$tenant->logo_url]) }};
const branches={{ \Illuminate\Support\Js::from($branches) }};
let previewUrl;
const { PDFDocument, StandardFonts, rgb } = window.PDFLib || {};
const opacity=document.getElementById('brand-opacity');opacity.oninput=()=>document.getElementById('opacity-value').textContent=opacity.value+'%';
const trim=document.getElementById('source-trim');trim.oninput=()=>document.getElementById('trim-value').textContent=trim.value+' mm';
function cleanText(v){return String(v??'').replace(/[^\x20-\x7E]/g,' ').replace(/\s+/g,' ').trim()}
async function logoImage(doc){
 if(!gym.logo)return null;
 const candidates=[{{ \Illuminate\Support\Js::from(route('custom-diets.branding-logo',[],false)) }}];
 try{
   const url=new URL(gym.logo.startsWith('http')||gym.logo.startsWith('/')?gym.logo:'/storage/'+gym.logo,location.origin);
   if(['http:','https:'].includes(url.protocol))candidates.push(url.href);
 }catch{}
 for(const candidate of candidates){
   try{
     const url=new URL(candidate,location.origin);
     const response=await fetch(url,{credentials:url.origin===location.origin?'same-origin':'omit',cache:'no-store'});
     if(!response.ok)continue;
     const blob=await response.blob();
     if(!blob.type.startsWith('image/')||blob.size>10485760)continue;
     const objectUrl=URL.createObjectURL(blob);
     try{
       const image=new Image();
       await new Promise((resolve,reject)=>{image.onload=resolve;image.onerror=reject;image.src=objectUrl;});
       const canvas=document.createElement('canvas');canvas.width=800;canvas.height=800;
       const ctx=canvas.getContext('2d');const scale=Math.min(800/image.naturalWidth,800/image.naturalHeight);
       ctx.drawImage(image,(800-image.naturalWidth*scale)/2,(800-image.naturalHeight*scale)/2,image.naturalWidth*scale,image.naturalHeight*scale);
       return await doc.embedPng(canvas.toDataURL('image/png'));
     }finally{URL.revokeObjectURL(objectUrl);}
   }catch{}
 }
 return null;
}
async function generate(){
 if(!PDFDocument)throw Error('PDF library not installed. Run npm run pdf:setup in your local project, or check the deployed build asset.');
 if(!form.reportValidity())throw Error('Complete the required fields.');
 const file=source.files[0];if(!file||file.size>20*1024*1024)throw Error('Select a PDF of up to 20 MB.');
 const original=await PDFDocument.load(await file.arrayBuffer());
 if(original.getPageCount()>50)throw Error('Maximum 50 pages per document.');
 const doc=await PDFDocument.create(),font=await doc.embedFont(StandardFonts.Helvetica),bold=await doc.embedFont(StandardFonts.HelveticaBold),logo=await logoImage(doc);
 if(gym.logo && !logo && (document.getElementById('brand-header').checked || document.getElementById('brand-watermark').checked))throw Error('The configured gym logo could not be decoded. Upload a PNG, JPEG or WebP logo in Gym Settings, or disable the header and watermark.');
 const branch=branches[form.elements.member_id.selectedOptions[0].dataset.branch]||{};
 const name=cleanText(gym.name),branchName=cleanText(branch.name||'Main Branch'),label=/\bbranch\b/i.test(branchName)?branchName:branchName+' Branch';
 const W=595.28,H=841.89,M=34,header=document.getElementById('brand-header').checked,footer=document.getElementById('brand-footer').checked,mark=document.getElementById('brand-watermark').checked;
 const black=rgb(.1,.1,.1),gray=rgb(.35,.35,.35);
 function line(page,text,x,y,size=9,f=font,max=W-2*M){let s=cleanText(text);while(s.length&&f.widthOfTextAtSize(s,size)>max)s=s.slice(0,-1);page.drawText(s,{x,y,size,font:f,color:gray});}
 for(let i=0;i<original.getPageCount();i++){
   const src=original.getPage(i),box=src.getCropBox(),rotation=((src.getRotation().angle%360)+360)%360;
   if(rotation!==0)throw Error('Rotate the source PDF upright before uploading.');
   const embedded=await doc.embedPage(src,{left:box.x,bottom:box.y,right:box.x+box.width,top:box.y+box.height-Math.min(Number(trim.value)*72/25.4,box.height*.2)});
   const page=doc.addPage([W,H]),top=header?H-91:H-M,bottom=footer?49:M;
   const scale=Math.min((W-2*M)/embedded.width,(top-bottom)/embedded.height),w=embedded.width*scale,h=embedded.height*scale;
   page.drawPage(embedded,{x:(W-w)/2,y:top-h,width:w,height:h});
   if(mark && logo){const a=Number(opacity.value)/100;page.drawImage(logo,{x:(W-340)/2,y:(H-340)/2,width:340,height:340,opacity:a});}
   if(header){if(logo)page.drawImage(logo,{x:M,y:H-73,width:52,height:52});const x=logo?M+65:M;line(page,name,x,H-30,19,bold,W-M-x);line(page,label,x,H-44,11,bold,W-M-x);line(page,branch.address||gym.address,x,H-57,9,font,W-M-x);line(page,[branch.phone||gym.phone,branch.email||gym.email].filter(Boolean).join(' | '),x,H-69,9,font,W-M-x);page.drawLine({start:{x:M,y:H-81},end:{x:W-M,y:H-81},thickness:.7,color:gray});}
   if(footer){page.drawLine({start:{x:M,y:43},end:{x:W-M,y:43},thickness:.5,color:gray});line(page,name+' | Nutrition & Fitness',M,29,9,font,W-2*M-75);line(page,'Page '+(i+1)+' of '+original.getPageCount(),W-M-65,29,9,font,65);}
 }
 doc.setTitle(form.elements.title.value);
 return new Blob([await doc.save()],{type:'application/pdf'});
}
document.getElementById('preview-pdf').onclick=async()=>{try{status.textContent='Preparing PDF…';const blob=await generate();if(previewUrl)URL.revokeObjectURL(previewUrl);previewUrl=URL.createObjectURL(blob);preview.src=previewUrl;preview.hidden=false;status.textContent='Preview ready.';}catch(e){status.textContent=e.message;}};
form.addEventListener('submit',async e=>{e.preventDefault();const action=e.submitter?.value||'draft';const buttons=form.querySelectorAll('button');buttons.forEach(x=>x.disabled=true);try{status.textContent='Generating and saving PDF…';const blob=await generate();if(blob.size>20*1024*1024)throw Error('Generated PDF exceeds 20 MB.');const data=new FormData(form);data.set('action',action);data.set('pdf',blob,'diet-plan.pdf');const res=await fetch(form.getAttribute('action'),{method:'POST',body:data,headers:{Accept:'application/json'},credentials:'same-origin'});if(!res.ok){const err=await res.json().catch(()=>({}));throw Error(err.message||'Unable to save PDF.');}const result=await res.json();if(result.redirect){location.assign(result.redirect);return;}throw Error('Unexpected server response.');}catch(e){status.textContent=e.message;}finally{buttons.forEach(x=>x.disabled=false);}});
</script></x-app-layout>