<?php
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CustomDietPlan;
use App\Models\Member;
use App\Models\Scopes\BranchScope;
use App\Services\CustomDietHtml;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomDietPlanController extends Controller
{
    private function tenant(Request $request) {
        $tenant=TenantContext::getTenant();
        $user=$request->user();
        abort_unless($tenant && $user && (int)$user->tenant_id===(int)$tenant->id && strtoupper((string)$user->status)==='ACTIVE',403);
        return $tenant;
    }
    private function members(Request $request,string $permission='diets.view') {
        $tenant=$this->tenant($request);
        $user=$request->user();
        abort_if($user->isMember() || $user->isSuperAdmin(),403);
        $q=Member::where('tenant_id',$tenant->id);
        if($user->isGymOwner()) return $q->withoutGlobalScope(BranchScope::class);
        if($user->role==='trainer'){
            $trainer=$user->trainerProfile()->where('tenant_id',$tenant->id)->firstOrFail();
            return $q->where(fn($m)=>$m->where('trainer_id',$trainer->id)->orWhereHas('memberPtPackages',fn($p)=>$p->where('tenant_id',$tenant->id)->where('trainer_id',$trainer->id)->where('status','ACTIVE')->where('end_date','>=',now()->toDateString())));
        }
        abort_unless($user->hasPermission($permission),403);
        return $q->whereIn('branch_id',$user->branches()->where('branches.tenant_id',$tenant->id)->select('branches.id'));
    }
    private function plans(Request $request,string $permission='diets.view'){
        return CustomDietPlan::where('tenant_id',$this->tenant($request)->id)->whereIn('member_id',$this->members($request,$permission)->select('members.id'));
    }
    public function index(Request $request){
        $plans=$this->plans($request)->with('member')->latest()->paginate(20);
        return response()->view('app.custom-diets.index',compact('plans'))->header('Cache-Control','private, no-store');
    }
    public function create(Request $request){
        $members=$this->members($request,'diets.create')->orderBy('first_name')->get(['id','first_name','last_name','member_code']);
        $plan=null;
        return response()->view('app.custom-diets.editor',compact('members','plan'))->header('Cache-Control','private, no-store');
    }
    public function upload(Request $request){
        $members=$this->members($request,'diets.create')->orderBy('first_name')->get(['id','first_name','last_name','member_code','branch_id']);
        $tenant=$this->tenant($request);
        $branches=\App\Models\Branch::where('tenant_id',$tenant->id)->get(['id','name','address','phone','email'])->keyBy('id');
        return response()->view('app.custom-diets.upload',compact('members','tenant','branches'))->header('Cache-Control','private, no-store');
    }
    public function brandingLogo(Request $request){
        $this->members($request,'diets.create');
        $tenant=$this->tenant($request);
        $url=(string)$tenant->logo_url;
        $path=parse_url($url,PHP_URL_PATH);
        abort_unless(is_string($path),404);
        $path=ltrim(rawurldecode($path),'/');
        if(str_starts_with($path,'storage/'))$path=substr($path,8);
        // Only resolve the authenticated tenant's configured uploaded logo.
        // Never make a server-side request to a user-controlled URL.
        abort_unless(preg_match('~^logos/[a-zA-Z0-9_./-]+$~D',$path) && !str_contains($path,'..'),404);
        $disk=\Illuminate\Support\Facades\Storage::disk('public');
        abort_unless($disk->exists($path) && $disk->size($path)<=10485760,404);
        $bytes=$disk->get($path);
        $info=is_string($bytes)?@getimagesizefromstring($bytes):false;
        abort_unless($info && $info[0]*$info[1]<=16777216 && in_array($info['mime'],['image/png','image/jpeg','image/webp','image/gif'],true),422);
        return response($bytes,200,['Content-Type'=>$info['mime'],'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function storeUpload(Request $request){
        $member=$this->members($request,'diets.create')->findOrFail($request->validate(['member_id'=>'required|integer'])['member_id']);
        $data=$request->validate(['title'=>'required|string|max:160','plan_date'=>'required|date_format:Y-m-d','action'=>'required|in:draft,publish','pdf'=>'required|file|mimes:pdf|max:20480']);
        if ($data['action'] === 'publish') \App\Services\NutritionAccess::requirePersonalized($member);
        $file=$request->file('pdf');
        abort_unless(file_get_contents($file->getRealPath(),false,null,0,5)==='%PDF-',422,'Invalid PDF.');
        $path=$file->store('custom-diets/'.$member->tenant_id,'local');
        abort_unless($path,500,'Could not save PDF.');
        try {
            $plan=CustomDietPlan::create(['tenant_id'=>$member->tenant_id,'member_id'=>$member->id,'created_by'=>$request->user()->id,'title'=>$data['title'],'plan_date'=>$data['plan_date'],'content_html'=>'','pdf_path'=>$path,'published_at'=>$data['action']==='publish'?now():null]);
        } catch (\Throwable $e) { \Illuminate\Support\Facades\Storage::disk('local')->delete($path); throw $e; }
        return $request->expectsJson()?response()->json(['redirect'=>route('custom-diets.document',$plan->id)],201):redirect()->route('custom-diets.document',$plan->id);
    }
    private function redirectIfExpiredMember(Request $request): ?\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isMember()) {
            return null;
        }

        $tenant = $this->tenant($request);
        $member = Member::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();

        if ($member && $member->hasExpiredMembership()) {
            return redirect()->route('app.portal');
        }

        return null;
    }

    public function pdf(Request $request,int $id){
        if ($redirect = $this->redirectIfExpiredMember($request)) {
            return $redirect;
        }
        $plan=($request->user()->isMember()?$this->ownPlans($request):$this->plans($request))->findOrFail($id);
        abort_unless($plan->pdf_path && str_starts_with($plan->pdf_path,'custom-diets/'.$plan->tenant_id.'/'),404);
        $disk=\Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($disk->exists($plan->pdf_path),404);
        $headers=['Content-Type'=>'application/pdf','Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff'];
        return $request->boolean('inline') ? $disk->response($plan->pdf_path,'diet-plan-'.$plan->id.'.pdf',$headers,'inline') : $disk->download($plan->pdf_path,'diet-plan-'.$plan->id.'.pdf',$headers);
    }
    public function publishUpload(Request $request,int $id){
        $plan=$this->plans($request,'diets.edit')->findOrFail($id);
        abort_unless($plan->pdf_path,404);
        if ($request->boolean('publish')) \App\Services\NutritionAccess::requirePersonalized($plan->member);
        $plan->update(['published_at'=>$request->boolean('publish')?now():null]);
        return back();
    }
    public function edit(Request $request,int $id){
        $plan=$this->plans($request,'diets.edit')->findOrFail($id);
        abort_if($plan->pdf_path,409,'Uploaded PDF cannot be edited as HTML.');
        $members=collect([$plan->member]);
        return response()->view('app.custom-diets.editor',compact('members','plan'))->header('Cache-Control','private, no-store');
    }
    private function data(Request $request):array {
        $data=$request->validate(['title'=>'required|string|max:160','plan_date'=>'required|date_format:Y-m-d','content_html'=>'required|string|max:200000','action'=>'required|in:draft,publish']);
        $html=CustomDietHtml::clean($data['content_html']);
        if(trim(html_entity_decode(strip_tags($html)))==='')throw ValidationException::withMessages(['content_html'=>'Enter diet plan content.']);
        return ['title'=>$data['title'],'plan_date'=>$data['plan_date'],'content_html'=>$html,'published_at'=>$data['action']==='publish'?now():null];
    }
    public function store(Request $request){
        $member=$this->members($request,'diets.create')->findOrFail($request->validate(['member_id'=>'required|integer'])['member_id']);
        $data=$this->data($request);
        if ($data['published_at']) \App\Services\NutritionAccess::requirePersonalized($member);
        $plan=CustomDietPlan::create($data+['tenant_id'=>$member->tenant_id,'member_id'=>$member->id,'created_by'=>$request->user()->id]);
        return redirect()->route('custom-diets.document',$plan->id)->with('success','Custom diet plan saved.');
    }
    public function update(Request $request,int $id){
        $data=$this->data($request);
        DB::transaction(function()use($request,$id,$data){$plan=$this->plans($request,'diets.edit')->lockForUpdate()->findOrFail($id);abort_if($plan->pdf_path,409);if($data['published_at'])\App\Services\NutritionAccess::requirePersonalized($plan->member);$plan->update($data);});
        return redirect()->route('custom-diets.document',$id)->with('success','Custom diet plan updated.');
    }
    public function duplicate(Request $request,int $id){
        $source=$this->plans($request)->findOrFail($id);
        $this->members($request,'diets.create')->findOrFail($source->member_id);
        abort_if($source->pdf_path,409,'Upload a new document to create a copy.');
        $plan=$source->replicate();$plan->title=mb_substr($source->title.' (copy)',0,160);$plan->published_at=null;$plan->created_by=$request->user()->id;$plan->save();
        return redirect()->route('custom-diets.edit',$plan->id);
    }
    public function destroy(Request $request,int $id){
        $plan=$this->plans($request,'diets.delete')->findOrFail($id);
        $path=$plan->pdf_path;$plan->delete();if($path)\Illuminate\Support\Facades\Storage::disk('local')->delete($path);
        return redirect()->route('custom-diets.index')->with('success','Plan deleted.');
    }
    private function ownPlans(Request $request){
        $tenant=$this->tenant($request);abort_unless($request->user()->isMember(),403);
        return CustomDietPlan::where('tenant_id',$tenant->id)->whereNotNull('published_at')->whereIn('member_id',Member::withoutGlobalScope(BranchScope::class)->where('tenant_id',$tenant->id)->where('user_id',$request->user()->id)->select('id'));
    }
    public function mine(Request $request){
        if ($redirect = $this->redirectIfExpiredMember($request)) {
            return $redirect;
        }
        $plans=$this->ownPlans($request)->latest('plan_date')->paginate(20);
        return response()->view('app.custom-diets.mine',compact('plans'))->header('Cache-Control','private, no-store');
    }
    public function document(Request $request,int $id){
        if ($redirect = $this->redirectIfExpiredMember($request)) {
            return $redirect;
        }
        $tenant=$this->tenant($request);$isMember=$request->user()->isMember();
        $plan=($isMember?$this->ownPlans($request):$this->plans($request))->with(['member','author'])->findOrFail($id);
        if($plan->pdf_path)return response()->view('app.custom-diets.uploaded',compact('plan','isMember'))->header('Cache-Control','private, no-store');
        $branch=\App\Models\Branch::where('tenant_id',$tenant->id)->find($plan->member->branch_id);
        $content=CustomDietHtml::clean($plan->content_html);
        return response()->view('app.custom-diets.document',compact('tenant','plan','branch','content','isMember'))->header('Cache-Control','private, no-store, max-age=0');
    }
}
