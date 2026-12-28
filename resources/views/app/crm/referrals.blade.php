@if(auth()->user()->isGymOwner() || (!auth()->user()->isMember() && !auth()->user()->isTrainer() && auth()->user()->hasPermission('crm.leads.view')))
    @php
        $scope = \App\Models\Lead::whereTenantId($member->tenant_id)->where('branch_id',$member->branch_id);
        $origin = (clone $scope)->where('converted_member_id',$member->id)->with('referrer')->first();
        $referrals = $scope->where('referrer_id',$member->id)->latest('enquired_at')->get();
        \App\Services\CrmJourney::enrich($referrals);
    @endphp
    @if($origin || $referrals->count())
        <section class="text-sm space-y-2">
            @if($origin)
                <a class="underline" href="{{ route('crm.history',$origin->id) }}">Original enquiry</a>
                @if($origin->referrer)
                    <a href="{{ route('app.members.show',$origin->referrer_id) }}">Referred by {{ $origin->referrer->full_name }} · {{ $origin->referrer->member_code }}</a>
                @endif
            @endif
            @if($referrals->count())
                <details>
                    <summary class="cursor-pointer font-semibold">Referrals {{ $referrals->count() }} · Joined {{ $referrals->whereNotNull('converted_member_id')->count() }} · Pending {{ $referrals->whereNull('converted_member_id')->where('status','!=','LOST')->count() }}</summary>
                    @foreach($referrals as $referral)
                        <a class="block border-b border-line py-2" href="{{ route('crm.history',$referral->id) }}">{{ $referral->name }} · Enquiry {{ $referral->enquired_at?->format('d M Y') }} · Joined {{ $referral->journey->joined?->format('d M Y') ?? '—' }} · {{ $referral->journey->state }}</a>
                    @endforeach
                </details>
            @endif
        </section>
    @endif
@endif
