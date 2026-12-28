<?php

namespace App\Services;

use App\Models\{Lead, Member, Membership, MemberPayment, MembershipPlan, Branch, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CrmJourney
{
    public static function today($tenant): array
    {
        $local = now($tenant->timezone ?: config('app.timezone'));
        return [$local->copy()->startOfDay()->tz(config('app.timezone')), $local->endOfDay()->tz(config('app.timezone'))];
    }

    public static function directory($tenant)
    {
        return DB::table('crm_directory')->where('tenant_id', $tenant)->orderBy('name')->get()->groupBy('kind');
    }

    public static function fields(Request $r, $tenant, $branch, ?Lead $lead = null): array
    {
        $v = $r->validate([
            'enquired_at'=>'nullable|date',
            'referrer_id'=>'nullable|integer',
            'acq'=>'nullable|array:mode,detail,campaign,influencer,priority,expected,goal,people,time,trial,reason,context',
            'acq.*'=>'nullable|string|max:150',
            'acq.expected'=>'nullable|date_format:Y-m-d',
            'acq.time'=>'nullable|date_format:H:i',
            'acq.priority'=>'nullable|in:Hot,Warm,Cold',
            'acq.people'=>'nullable|integer|min:1|max:100',
            'acq.trial'=>'nullable|in:Yes,No',
            'acq.campaign'=>'nullable|integer',
            'acq.influencer'=>'nullable|integer',
        ]);
        if ($branch && (!Branch::whereTenantId($tenant->id)->whereKey($branch)->exists()
            || (TenantContext::branchId() && TenantContext::branchId() != $branch))) {
            abort(403);
        }
        if ($r->filled('assigned_to_user_id')) {
            abort_unless(User::whereTenantId($tenant->id)->whereKey($r->assigned_to_user_id)->where('role','!=','member')->exists(), 403);
        }
        $plan = $r->filled('membership_plan_id') ? MembershipPlan::whereTenantId($tenant->id)->findOrFail($r->membership_plan_id) : null;
        $phone = Lead::digits($r->phone);
        if ($phone && (!$lead || $lead->crm_phone !== $phone)) {
            $prior = Lead::whereTenantId($tenant->id)->where('branch_id',$branch)->where('crm_phone',$phone)->first();
            if ($prior) {
                throw ValidationException::withMessages(['phone'=>'Existing enquiry #'.$prior->id.'. Search this phone in Enquiries and open History to follow up or reopen.']);
            }
        }
        $data = $v['acq'] ?? $lead?->acquisition ?? [];
        foreach (['campaign','influencer'] as $kind) {
            if (!empty($data[$kind])) {
                abort_unless(DB::table('crm_directory')->where('tenant_id',$tenant->id)->where('kind',$kind)->where('id',$data[$kind])->exists(),403);
            }
        }
        if (strtoupper((string)$r->stage)==='LOST' && empty($data['reason'])) {
            throw ValidationException::withMessages(['acq.reason'=>'Enter a lost reason or record it from History.']);
        }
        $data['list_price'] = $lead && $lead->membership_plan_id == $plan?->id
            ? ($lead->acquisition['list_price'] ?? $plan?->price) : $plan?->price;
        $source = $r->input('source', $lead?->source);
        if (str_starts_with((string) $source,'custom_')) {
            abort_unless(DB::table('crm_directory')->where('tenant_id',$tenant->id)->where('kind','source')->where('id',substr($source,7))->exists(),403);
        }
        $ref = null;
        if ($source === 'member_referral') {
            $ref = Member::whereTenantId($tenant->id)->where('branch_id',$branch)->find($v['referrer_id'] ?? $lead?->referrer_id);
            if (!$ref || ($phone && Lead::digits($ref->phone) === $phone) || $ref->id == $lead?->converted_member_id) {
                throw ValidationException::withMessages(['referrer_id'=>'Select another member from this branch.']);
            }
        }
        $when = isset($v['enquired_at']) ? \Carbon\Carbon::parse($v['enquired_at'], $tenant->timezone ?: config('app.timezone'))->setTimezone(config('app.timezone')) : ($lead?->enquired_at ?? now());
        if ($when->isFuture() || ($lead?->crm_joined_on && $when->copy()->tz($tenant->timezone ?: config('app.timezone'))->toDateString() > $lead->crm_joined_on->toDateString())) {
            throw ValidationException::withMessages(['enquired_at'=>'Check the enquiry date and time.']);
        }
        if (in_array(strtoupper((string)$r->stage),['PAID','CONVERTED','JOINED']) && !$lead?->converted_member_id) {
            throw ValidationException::withMessages(['stage'=>'Use Join member to register and collect a payment.']);
        }
        return ['enquired_at'=>$when,'referrer_id'=>$ref?->id,'acquisition'=>$data];
    }

    public static function link(Member $member, ?Membership $membership, ?int $id = null): void
    {
        if (!$id && (!$member->phone || $member->lead_id || $member->memberships()->count() > 1)) {
            return;
        }
        $query = Lead::whereTenantId($member->tenant_id)->where('branch_id',$member->branch_id)->whereNull('converted_member_id');
        if ($id) {
            $lead = $query->lockForUpdate()->findOrFail($id);
        } else {
            $digits = Lead::digits($member->phone);
            if (!$digits || strlen($digits) < 10) return;
            $matches = $query->where('crm_phone',$digits)->where('status','!=','LOST')->lockForUpdate()->limit(2)->get();
            if ($matches->count() !== 1) return;
            $lead = $matches->first();
        }
        if ($lead->referrer_id == $member->id || ($lead->crm_phone && $lead->crm_phone !== Lead::digits($member->phone))) {
            throw new \RuntimeException('Check the enquiry mobile and referring member before joining.');
        }
        $member->update(['lead_id'=>$lead->id]);
        $lead->update(['converted_member_id'=>$member->id,'crm_membership_id'=>$membership?->id,
            'crm_joined_on'=>$member->join_date ?? today(),'status'=>'CONVERTED','stage'=>'CONVERTED','follow_up_date'=>null]);
    }

    // Attribute only the first enrolment. No renewals, PT or unlinked estimates.
    public static function enrich($rows): void
    {
        $rows = collect($rows instanceof \Illuminate\Contracts\Pagination\Paginator ? $rows->items() : $rows);
        if ($rows->isEmpty()) return;
        $tenant = $rows->first()->tenant_id;
        $sources = self::directory($tenant)->get('source',collect())->keyBy('id');
        $members = Member::whereTenantId($tenant)->whereIn('id',$rows->pluck('converted_member_id')->filter())->get()->keyBy('id');
        $plans = Membership::whereTenantId($tenant)->whereIn('member_id',$members->keys())->orderBy('id')->get()->groupBy('member_id');
        $payments = MemberPayment::whereTenantId($tenant)->collected()->whereNull('member_pt_package_id')
            ->whereIn('membership_id',$plans->flatten(1)->pluck('id'))->where('amount','>',0)->orderBy('payment_date')->orderBy('id')->get();
        $refunds = DB::table('recorded_refunds')->where('tenant_id',$tenant)->whereIn('payment_id',$payments->modelKeys())
            ->selectRaw('payment_id, sum(amount_paise) as amount')->groupBy('payment_id')->pluck('amount','payment_id');
        $payments = $payments->groupBy('membership_id');
        foreach ($rows as $lead) {
            $lead->setAttribute('discovery_label',str_starts_with((string)$lead->source,'custom_')
                ? ($sources->get(substr($lead->source,7))?->name ?? 'Other')
                : ucwords(str_replace('_',' ',$lead->source ?: 'Other')));
            $member = $members->get($lead->converted_member_id);
            $all = $plans->get($member?->id,collect());
            $plan = $lead->crm_membership_id ? $all->firstWhere('id',$lead->crm_membership_id)
                : ($member && $member->lead_id == $lead->id ? $all->first() : null);
            $joined = $lead->crm_joined_on ?? $member?->join_date;
            $receipts = $payments->get($plan?->id,collect())->filter(fn ($p)=>$p->member_id == $member?->id && $p->branch_id == $lead->branch_id);
            $net = $receipts->sum(fn ($p)=>(int)round($p->amount*100) - (int)$refunds->get($p->id,0));
            $due = (int)round(($plan?->final_amount ?? 0)*100);
            $state = !$joined ? $lead->formatted_stage : (!$plan ? 'Joined · No linked bill' : ($due === 0 ? 'No charge' :
                ($net <= 0 ? 'Payment pending' : ($net < $due ? 'Partially paid' : 'Fully paid'))));
            $settled = null;
            $balance = 0;
            foreach ($receipts as $receipt) {
                $balance += (int)round($receipt->amount*100) - (int)$refunds->get($receipt->id,0);
                if ($balance >= $due && $due > 0 && $net >= $due) {
                    $settled = $receipt->payment_date;
                    break;
                }
            }
            $lead->setAttribute('net_collection',$net/100);
            $lead->setRelation('journey',(object)compact('joined','state','receipts','plan','settled'));
        }
    }
}
