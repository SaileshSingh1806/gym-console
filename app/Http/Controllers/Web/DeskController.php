<?php

namespace App\Http\Controllers\Web;

use App\Models\{Attendance, Branch, Lead, Member, Membership, MembershipPlan};
use App\Services\{FinanceRegister, MembershipService, TenantContext};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeskController
{
    private function gym()
    {
        $user = auth()->user();
        abort_if($user->isMember() || ($user->isTrainer() && !$user->isGymOwner()), 403);
        $gym = TenantContext::getTenant() ?? $user->tenant;
        abort_unless($gym,403);
        return $gym;
    }

    public function preview(Request $request)
    {
        $gym = $this->gym();
        $data = $request->validate([
            'phone'=>'nullable|string|max:30', 'branch_id'=>'nullable|integer',
            'lead_id'=>'nullable|integer', 'membership_plan_id'=>'nullable|integer',
            'start_date'=>'nullable|date_format:Y-m-d', 'discount'=>'nullable|numeric|min:0',
        ]);
        $branch = $data['branch_id'] ?? TenantContext::branchId();
        if ($branch) {
            abort_unless(Branch::whereTenantId($gym->id)->whereKey($branch)->exists()
                && (!TenantContext::branchId() || $branch == TenantContext::branchId()),403);
        }
        $lead = null;
        $ambiguous = false;
        $digits = Lead::digits($data['phone'] ?? null);
        $user = $request->user();
        if ($branch && strlen((string)$digits)>=10 && $user->hasFeature('crm_leads')
            && ($user->isGymOwner() || $user->hasPermission('crm.view') || $user->hasPermission('crm.leads.view'))) {
            $query = Lead::whereTenantId($gym->id)->where('branch_id',$branch)->whereNull('converted_member_id');
            if (!empty($data['lead_id'])) {
                $query->whereKey($data['lead_id']);
            } else {
                $query->where('status','!=','LOST');
            }
            $matches = $query->where('crm_phone',$digits)->limit(2)->get();
            $ambiguous = $matches->count()>1;
            if ($matches->count()===1) {
                $match = $matches->first();
                $lead = ['name'=>$match->name,'date'=>$match->enquired_at?->copy()->tz($gym->timezone ?: config('app.timezone'))->format('d M Y'),
                    'quote'=>$match->estimated_value,'url'=>route('crm.history',$match->id)];
            }
        }
        $quote = null;
        if (!empty($data['membership_plan_id'])) {
            $plan = MembershipPlan::whereTenantId($gym->id)->where('is_active',true)->findOrFail($data['membership_plan_id']);
            $q = MembershipService::quote($plan,$data);
            $quote = ['name'=>$plan->name,'start'=>$q['startDate']->format('d M Y'),'expiry'=>$q['endDate']->format('d M Y'),
                'price'=>round($q['price']*100),'discount'=>round($q['discount']*100),'tax'=>round($q['tax']*100),
                'total'=>round($q['finalAmount']*100)];
        }
        return response()->json(compact('lead','ambiguous','quote'))->header('Cache-Control','no-store');
    }

    public function inactive(Request $request)
    {
        $gym = $this->gym();
        $request->validate(['days'=>'in:7,15,30','search'=>'nullable|string|max:80']);
        $days = (int)$request->input('days',7);
        $today = today($gym->timezone ?: config('app.timezone'));
        $visits = Attendance::whereTenantId($gym->id)->whereNotNull('check_in')->where('date','<=',$today->toDateString())
            ->selectRaw('member_id, MAX(date) as last_visit')->groupBy('member_id');
        $active = Membership::whereTenantId($gym->id)->where('status','ACTIVE')
            ->where('start_date','<=',$today->toDateString())->where('end_date','>=',$today->toDateString())
            ->selectRaw('member_id, MAX(start_date) as active_since')->groupBy('member_id');
        $members = Member::where('members.tenant_id',$gym->id)->where('members.status','ACTIVE')
            ->joinSub($active,'coverage','coverage.member_id','=','members.id')
            ->leftJoinSub($visits,'visits','visits.member_id','=','members.id')
            ->select('members.*','visits.last_visit','coverage.active_since')
            ->where('coverage.active_since','<=',$today->copy()->subDays($days)->toDateString())
            ->where(fn ($q)=>$q->whereNull('visits.last_visit')->orWhere('visits.last_visit','<=',$today->copy()->subDays($days)->toDateString()))
            ->when($request->filled('search'),function ($q) use ($request) {
                $like = '%'.$request->input('search').'%';
                $q->where(fn ($sub)=>$sub->where('phone','like',$like)->orWhere('member_code','like',$like)
                    ->orWhereRaw("concat_ws(' ',first_name,last_name) like ?",[$like]));
            })->orderByRaw('COALESCE(visits.last_visit,coverage.active_since)')->orderBy('members.id')->paginate(25)->withQueryString();
        return view('app.members.inactive',compact('members','days','today'));
    }

    public function closing(Request $request, FinanceRegister $finance)
    {
        $gym = $this->gym();
        abort_unless($request->user()->isGymOwner(),403);
        $today = now($gym->timezone ?: config('app.timezone'))->toDateString();
        $save = $request->isMethod('post');
        $data = $request->validate([
            'date'=>($save?'required':'sometimes').'|date_format:Y-m-d|before_or_equal:'.$today,
            'branch'=>($save?'required':'sometimes').'|integer',
        ] + ($save ? ['opening'=>'required|numeric|decimal:0,2|min:0|max:999999999',
            'counted'=>'required|numeric|decimal:0,2|min:0|max:999999999','notes'=>'nullable|string|max:500'] : []));
        $branches = Branch::whereTenantId($gym->id)->when(TenantContext::branchId(),fn ($q,$id)=>$q->whereKey($id))->get();
        $branch = $data['branch'] ?? $branches->first()?->id;
        abort_unless($branch && $branches->contains('id',$branch),403);
        $date = $data['date'] ?? $today;
        $register = $finance->build($gym->id,(int)$branch,$date,$date);
        $receipts = $refunds = $expenses = 0;
        $unknown = false;
        foreach ($register['Payment modes'][1] as [$method,$in,$out]) {
            $mode = strtoupper(trim($method));
            if ($mode==='CASH') {
                $receipts += (int)round($in*100);
                $refunds += (int)round($out*100);
            } elseif (in_array($mode,['SPLIT','UNKNOWN','']) && ($in || $out)) {
                $unknown = true;
            }
        }
        foreach ($register['Expenses'][1] as $row) {
            $mode = strtoupper(trim((string)$row[4]));
            if ($mode==='CASH') $expenses += (int)round($row[5]*100);
            if (in_array($mode,['SPLIT','UNKNOWN',''])) $unknown = true;
        }
        $key = ['tenant_id'=>$gym->id,'branch_id'=>$branch,'business_date'=>$date];
        $records = DB::table('desk_cash_closings')->where('tenant_id',$gym->id)->where('branch_id',$branch);
        $closed = (clone $records)->where('business_date',$date)->first();
        $net = $receipts-$refunds-$expenses;
        if ($save) {
            if ($closed || $unknown) return back()->withErrors(['closing'=>'Check existing closing or unresolved payment modes.']);
            if ($request->input('register_snapshot') !== "$receipts:$refunds:$expenses") {
                return back()->withInput()->withErrors(['closing'=>'The register changed. Check the refreshed amounts before closing.']);
            }
            $opening = (int)round($data['opening']*100);
            $counted = (int)round($data['counted']*100);
            $expected = $opening+$net;
            $variance = $counted-$expected;
            if ($variance && blank($data['notes'] ?? null)) {
                return back()->withInput()->withErrors(['notes'=>'Explain the cash difference before closing.']);
            }
            $saved = DB::table('desk_cash_closings')->insertOrIgnore($key + compact('opening','receipts','refunds','expenses','expected','counted','variance')
                + ['notes'=>$data['notes'] ?? null,'closed_by'=>$request->user()->id,'closed_at'=>now()]);
            if (!$saved) return back()->withErrors(['closing'=>'This branch and day have already been closed.']);
            return redirect()->route('app.finance.closing',compact('branch','date'))->with('success','Cash closing saved.');
        }
        $history = $records->orderByDesc('business_date')->limit(15)->get();
        return view('app.finance.closing',compact('branches','branch','date','today','closed','history','receipts','refunds','expenses','net','gym','unknown'));
    }
}
