<?php

namespace App\Http\Controllers\Web;

use App\Models\{Lead, Member, Expense};
use App\Services\{CrmJourney, TenantContext};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JourneyController
{
    private function tenant()
    {
        $user = auth()->user();
        abort_if($user->isMember() || $user->isTrainer(),403);
        return TenantContext::getTenant() ?? $user->tenant;
    }

    public function duplicate(Request $request)
    {
        $tenant = $this->tenant();
        $phone = Lead::digits($request->validate(['phone'=>'required|string|max:50'])['phone']);
        $lead = strlen((string)$phone) >= 10 ? Lead::whereTenantId($tenant->id)->where('crm_phone',$phone)->latest('enquired_at')->first() : null;
        return response()->json(['url'=>$lead ? route('crm.history',$lead->id) : null]);
    }

    public function members(Request $request)
    {
        $tenant = $this->tenant();
        $term = trim($request->validate(['q'=>'required|string|min:2|max:80'])['q']);
        $like = '%'.addcslashes($term,'_%').'%';
        return response()->json(Member::whereTenantId($tenant->id)->where(function ($q) use ($like) {
            $q->where('member_code','like',$like)->orWhere('phone','like',$like)
                ->orWhereRaw("concat_ws(' ',first_name,last_name) like ?",[$like]);
        })->limit(10)->get()->map(fn ($m)=>[
            'id'=>$m->id, 'label'=>$m->full_name.' · '.$m->member_code.' · '.substr($m->phone,-4), 'photo'=>$m->avatar_url,
        ]));
    }

    public function history($id)
    {
        $tenant = $this->tenant();
        $lead = Lead::whereTenantId($tenant->id)->with(['referrer','assignedTo','trials'])->findOrFail($id);
        CrmJourney::enrich([$lead]);
        $events = DB::table('crm_events as e')->leftJoin('users as u','u.id','=','e.actor_id')
            ->where('e.tenant_id',$tenant->id)->where('e.lead_id',$id)
            ->orderBy('e.id')->get(['e.*','u.name as actor']);
        $directory = CrmJourney::directory($tenant->id)->flatten(1)->keyBy('id');
        return view('app.crm.history', compact('lead','events','tenant','directory'));
    }

    public function contact(Request $r,$id)
    {
        $tenant = $this->tenant();
        $v = $r->validate([
            'kind'=>'required|in:Call,WhatsApp,Visit,Offer,Lost,Reopen,Follow-up',
            'details'=>'required|string|max:1000','reason'=>'required_if:kind,Lost|nullable|string|max:100',
            'follow_up_date'=>'nullable|date_format:Y-m-d','time'=>'nullable|date_format:H:i|required_with:follow_up_date',
            'offer'=>'nullable|numeric|min:0|required_if:kind,Offer',
        ]);
        DB::transaction(function () use ($tenant,$v,$id) {
            $lead = Lead::whereTenantId($tenant->id)->lockForUpdate()->findOrFail($id);
            abort_if($lead->converted_member_id,409);
            if ($lead->status === 'LOST' && $v['kind'] !== 'Reopen') {
                throw \Illuminate\Validation\ValidationException::withMessages(['kind'=>'Reopen this enquiry before logging new activity.']);
            }
            $lost = $v['kind'] === 'Lost';
            $meta = $lead->acquisition ?? [];
            $meta['time'] = $lost ? null : ($v['time'] ?? null);
            $meta['reason'] = $lost ? $v['reason'] : null;
            $lead->update([
                'status'=>$lost ? 'LOST' : 'CONTACTED',
                'stage'=>$lost ? 'LOST' : ($v['kind']==='Offer' ? 'PROPOSAL_SENT' : (!empty($v['follow_up_date']) ? 'FOLLOW_UP' : 'CONTACTED')),
                'acquisition'=>$meta,'last_contact_at'=>now(),
                'follow_up_date'=>$lost ? null : ($v['follow_up_date'] ?? null),
                'estimated_value'=>$v['offer'] ?? $lead->estimated_value,
            ]);
            $lead->recordEvent($v['kind'],$v['details']);
        });
        return back()->with('success','Activity saved.');
    }

    public function settings(Request $r)
    {
        $tenant = $this->tenant();
        abort_unless(auth()->user()->isGymOwner(),403);
        $v = $r->validate(['kind'=>'required|in:source,influencer,campaign,expense','name'=>'required_unless:kind,expense|nullable|string|max:100',
            'expense'=>'required_if:kind,expense|integer','campaign'=>'nullable|integer']);
        if ($v['kind'] === 'expense') {
            $campaign = $v['campaign'] ?? null;
            if ($campaign) {
                abort_unless(DB::table('crm_directory')->where('tenant_id',$tenant->id)->where('kind','campaign')->where('id',$campaign)->exists(),403);
            }
            Expense::whereTenantId($tenant->id)->findOrFail($v['expense'])->forceFill(['crm_campaign_id'=>$campaign])->save();
        } else {
            DB::table('crm_directory')->insertOrIgnore(['tenant_id'=>$tenant->id,'kind'=>$v['kind'],'name'=>trim($v['name'])]);
        }
        return back()->with('success','Marketing settings saved.');
    }

    public function index(Request $r)
    {
        $tenant = $this->tenant();
        $owner = auth()->user()->isGymOwner();
        $today = now($tenant->timezone ?: config('app.timezone'))->toDateString();
        $period = $r->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $from = $period['from'] ?? now()->startOfMonth()->toDateString();
        $to = $period['to'] ?? $today;
        $open = Lead::whereTenantId($tenant->id)->whereNull('converted_member_id')->whereNotIn('status',['LOST','CONVERTED']);
        $tasks = (clone $open)->with('assignedTo')->whereDate('follow_up_date','<=',$today)->orderBy('follow_up_date')->orderBy('acquisition->time')->paginate(30)->withQueryString();
        $pending = (clone $open)->whereNotNull('follow_up_date')->count();
        $overdue = (clone $open)->whereDate('follow_up_date','<',$today)->count();
        $groups = [];
        $expenses = collect();
        $directory = CrmJourney::directory($tenant->id)->flatten(1)->keyBy('id');
        if ($owner) {
            $bounds = [\Carbon\Carbon::parse($from,$tenant->timezone)->startOfDay()->tz(config('app.timezone')),
                \Carbon\Carbon::parse($to,$tenant->timezone)->endOfDay()->tz(config('app.timezone'))];
            $leads = Lead::whereTenantId($tenant->id)->whereBetween('enquired_at',$bounds)->with('assignedTo','referrer')->get();
            CrmJourney::enrich($leads);
            $expenses = Expense::whereTenantId($tenant->id)->whereBetween('expense_date',[$from,$to])->latest('expense_date')->get();
            $cost = $expenses->whereNotNull('crm_campaign_id')->groupBy('crm_campaign_id')->map->sum('amount');
            $groups = [
                'Overview'=>collect(['All enquiries'=>$leads]),
                'Source'=>$leads->groupBy(fn ($l)=>($directory->get(str_replace('custom_','',$l->source ?? ''))?->name ?? $l->source).' · '.($l->acquisition['detail'] ?? 'General')),
                'Assigned staff'=>$leads->groupBy(fn ($l)=>$l->assignedTo ? $l->assignedTo->name.' #'.$l->assigned_to_user_id : 'Unassigned'),
                'Member referrals'=>$leads->whereNotNull('referrer_id')->groupBy(fn ($l)=>($l->referrer?->full_name ?? 'Former member').' · '.($l->referrer?->member_code ?? $l->referrer_id)),
            ];
            foreach (['campaign','influencer'] as $kind) {
                foreach ($directory->where('kind',$kind) as $item) {
                    $group = $leads->filter(fn ($l)=>($l->acquisition[$kind] ?? null) == $item->id);
                    $groups[ucfirst($kind)][$item->name] = $group;
                    if ($kind === 'campaign') $spend[$item->name] = $cost->get($item->id,0);
                }
            }
        }
        return view('app.crm.insights',compact('owner','tasks','pending','overdue','directory','expenses','groups','from','to','today','tenant')+['spend'=>$spend ?? []]);
    }
}
