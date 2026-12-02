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
    public function edit(Request $request,int $id){
        $plan=$this->plans($request,'diets.edit')->findOrFail($id);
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
        $plan=CustomDietPlan::create($this->data($request)+['tenant_id'=>$member->tenant_id,'member_id'=>$member->id,'created_by'=>$request->user()->id]);
        return redirect()->route('custom-diets.document',$plan->id)->with('success','Custom diet plan saved.');
    }
    public function update(Request $request,int $id){
        $data=$this->data($request);
        DB::transaction(function()use($request,$id,$data){$plan=$this->plans($request,'diets.edit')->lockForUpdate()->findOrFail($id);$plan->update($data);});
        return redirect()->route('custom-diets.document',$id)->with('success','Custom diet plan updated.');
    }
    public function duplicate(Request $request,int $id){
        $source=$this->plans($request)->findOrFail($id);
        $this->members($request,'diets.create')->findOrFail($source->member_id);
        $plan=$source->replicate();$plan->title=mb_substr($source->title.' (copy)',0,160);$plan->published_at=null;$plan->created_by=$request->user()->id;$plan->save();
        return redirect()->route('custom-diets.edit',$plan->id);
    }
    public function destroy(Request $request,int $id){
        $this->plans($request,'diets.delete')->findOrFail($id)->delete();
        return redirect()->route('custom-diets.index')->with('success','Plan deleted.');
    }
    private function ownPlans(Request $request){
        $tenant=$this->tenant($request);abort_unless($request->user()->isMember(),403);
        return CustomDietPlan::where('tenant_id',$tenant->id)->whereNotNull('published_at')->whereIn('member_id',Member::withoutGlobalScope(BranchScope::class)->where('tenant_id',$tenant->id)->where('user_id',$request->user()->id)->select('id'));
    }
    public function mine(Request $request){
        $plans=$this->ownPlans($request)->latest('plan_date')->paginate(20);
        return response()->view('app.custom-diets.mine',compact('plans'))->header('Cache-Control','private, no-store');
    }
    public function document(Request $request,int $id){
        $tenant=$this->tenant($request);$isMember=$request->user()->isMember();
        $plan=($isMember?$this->ownPlans($request):$this->plans($request))->with(['member','author'])->findOrFail($id);
        $branch=\App\Models\Branch::where('tenant_id',$tenant->id)->find($plan->member->branch_id);
        $content=CustomDietHtml::clean($plan->content_html);
        return response()->view('app.custom-diets.document',compact('tenant','plan','branch','content','isMember'))->header('Cache-Control','private, no-store, max-age=0');
    }
}
