<x-app-layout header="Enquiry history">
    @php
        $a = $lead->acquisition ?? [];
        $zone = $tenant->timezone ?: config('app.timezone');
        $today = today($zone);
        $first = $lead->enquired_at?->copy()->tz($zone);
        $joined = $lead->journey->joined;
        $lost = $lead->status === 'LOST';
        $converted = (bool)$lead->converted_member_id;
        $canLog = !$converted && auth()->user()->hasPermission('crm.leads.edit');
        $due = !$converted && !$lost ? $lead->follow_up_date : null;
        $day = $due?->toDateString();
        $relative = !$due ? null : ($day===$today->toDateString() ? 'Today' : ($day<$today->toDateString() ? 'Overdue' : 'Upcoming'));
        $elapsed = $first ? (int)$first->copy()->startOfDay()->diffInDays($joined ? \Carbon\Carbon::parse($joined->toDateString(),$zone) : $today) : null;
        $money = fn ($n)=>($tenant->currency_symbol ?: '₹').number_format((float)$n,round((float)$n,2)==(int)$n ? 0 : 2);
        $source = $directory->get(str_replace('custom_','',$lead->source ?? ''))?->name ?? ucwords(str_replace('_',' ',$lead->source ?? 'Unknown'));
        $plan = $lead->membershipPlan;
        $capacity = $plan?->plan_type==='duo' ? 2 : ($plan?->max_members ?: 1);
        $initials = collect(preg_split('/\s+/',trim($lead->name)))->take(2)->map(fn($s)=>mb_strtoupper(mb_substr($s,0,1)))->implode('');
        $facts = [
            'Enquiry received'=>$first?->format('d M Y, g:i A'),
            'Assigned to'=>$lead->assignedTo?->name ?? 'Unassigned',
            'Source'=>$source, 'Enquiry mode'=>$a['mode'] ?? null,
            'Source details'=>implode(' · ',array_filter([$a['detail'] ?? null,$a['context'] ?? null])),
            'Referred by'=>$lead->referrer ? $lead->referrer->full_name.' · '.$lead->referrer->member_code : null,
            'Campaign'=>$directory->get($a['campaign'] ?? null)?->name,
            'Influencer'=>$directory->get($a['influencer'] ?? null)?->name,
            'Area'=>$lead->city, 'Priority'=>$a['priority'] ?? null,
            'People interested'=>$lead->member_count, 'Fitness goal'=>$a['goal'] ?? null,
            'Trial required'=>$a['trial'] ?? null, 'Trial date'=>$lead->trial_date?->format('d M Y'),
            'Last contact'=>$lead->last_contact_at?->copy()->tz($zone)->format('d M Y, g:i A'),
            'Expected joining'=>!$converted && !empty($a['expected']) && preg_match('/^\d{4}-\d{2}-\d{2}$/',$a['expected']) ? \Carbon\Carbon::parse($a['expected'])->format('d M Y') : null,
            'First payment'=>$lead->journey->receipts->first()?->payment_date?->format('d M Y'),
            'Paid in full'=>$lead->journey->settled?->format('d M Y'),
            'Lost reason'=>$lost ? ($a['reason'] ?? null) : null,
        ];
        $timeline = $events->map(fn($e)=>[\Carbon\Carbon::parse($e->occurred_at)->tz($zone)->format('Y-m-d H:i'),$e->kind,$e->details,$e->actor]);
        if ($first) $timeline->push([$first->format('Y-m-d H:i'),'Enquiry received',implode(' · ',array_filter([$source,$a['mode'] ?? null])),null]);
        if ($joined) $timeline->push([$joined->toDateString(),'Member joined',$lead->journey->plan?->plan?->name,null]);
        foreach ($lead->journey->receipts as $receipt) {
            $timeline->push([$receipt->payment_date?->toDateString(),'Payment received',implode(' · ',array_filter([$money($receipt->amount),strtoupper($receipt->payment_method ?? ''),$receipt->invoice_number])),$receipt->received_by_user_id ? 'Staff #'.$receipt->received_by_user_id : null]);
        }
        $kinds = $lost ? ['Reopen'=>'Reopen enquiry'] : ['Call'=>'Call','WhatsApp'=>'WhatsApp','Visit'=>'Gym visit','Offer'=>'Update offer','Follow-up'=>'Follow-up','Lost'=>'Mark as lost'];
        $kind = array_key_exists(old('kind',''),$kinds) ? old('kind') : array_key_first($kinds);
        $field = 'block w-full bg-raised text-fg border border-line rounded-lg';
    @endphp
    <style>
        .enq-page{max-width:1150px;margin:auto;font-size:14px;line-height:1.5;overflow-wrap:anywhere}
        .enq-page *{box-sizing:border-box;min-width:0}
        .enq-page .box{padding:22px;border-radius:14px}
        .enq-page .row{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
        .enq-page .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:9px 15px;border-radius:9px;min-height:40px;font-size:13px;font-weight:600}
        .enq-page .stats,.enq-page .facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
        .enq-page .stats{grid-template-columns:repeat(4,minmax(0,1fr));margin-top:20px;padding-top:19px}
        .enq-page dt,.enq-page time,.enq-page .hint{font-size:12px}
        .enq-page dd{font-weight:500;margin:4px 0 0}
        .enq-page .stats dd{font-size:16px;line-height:1.35;font-weight:650}
        .enq-page h2{font-size:16px;font-weight:650;margin:0 0 16px}
        .enq-page .columns{display:grid;grid-template-columns:minmax(0,1.45fr) minmax(330px,1fr);gap:16px;align-items:start;margin-top:16px}
        .enq-page .log{grid-column:2;grid-row:1}
        .enq-page .left{grid-column:1;grid-row:1;display:grid;gap:16px}
        .enq-page label{display:block;font-weight:500;font-size:13px}
        .enq-page form :is(input,select,textarea){padding:10px 12px!important;min-height:44px!important;font-size:14px!important;margin-top:6px;border-width:1px!important;font-weight:400}
        .enq-page form textarea{min-height:96px!important;resize:vertical}
        .enq-page .event{position:relative;padding:0 0 20px 22px}
        .enq-page .event:before{content:'';position:absolute;left:0;top:6px;border:2px solid currentColor;border-radius:50%;width:9px;height:9px;opacity:.55}
        .enq-page .event:not(:last-child):after{content:'';position:absolute;left:4px;top:18px;bottom:-3px;border-left:1px solid currentColor;opacity:.18}
        .enq-page .event:last-child{padding-bottom:0}
        .enq-page summary{cursor:pointer;font-size:12px;margin-top:5px}
        @media(max-width:850px){.enq-page .columns{display:flex;flex-direction:column;align-items:stretch}.enq-page .stats{grid-template-columns:repeat(2,minmax(0,1fr))}.enq-page .box{padding:16px}.enq-page form :is(input,select,textarea){font-size:16px!important}}
        @media(max-width:420px){.enq-page .schedule{grid-template-columns:1fr}.enq-page .stats dd{font-size:14px}.enq-page .row{gap:9px}}
    </style>
    <main class="enq-page text-fg">
        <nav class="row text-fg-muted text-sm mb-4">
            <a class="hover:underline" href="{{ route('app.crm.enquiries') }}">← Enquiries</a>
            <span aria-hidden="true">/</span><span>Enquiry #{{ $lead->id }}</span>
            <a class="ml-auto hover:underline" href="{{ route('crm.insights') }}">Follow-ups →</a>
        </nav>
        <section class="box bg-surface border border-line">
            <div class="row justify-between">
                <div class="row">
                    <span class="bg-raised border border-line rounded-full w-12 h-12 grid place-items-center font-semibold">{{ $initials }}</span>
                    <div>
                        <div class="row">
                            <h1 class="text-xl font-semibold tracking-tight">{{ $lead->name }}</h1>
                            <span class="rounded-full bg-raised border border-line px-2.5 py-1 text-xs font-medium">{{ $lead->journey->state }}</span>
                        </div>
                        <div class="row mt-1 text-fg-muted text-sm">
                            @if($lead->phone)
                                <a class="underline underline-offset-4" href="tel:{{ preg_replace('/[^0-9+]/','',$lead->phone) }}">{{ $lead->phone }}</a>
                            @endif
                            @if($elapsed!==null && $elapsed>=0 && !$lost)
                                <span>{{ $joined ? 'Joined in' : 'Open for' }} {{ $elapsed }} {{ $elapsed===1 ? 'day' : 'days' }}</span>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="row">
                    @if(auth()->user()->hasPermission('crm.leads.edit'))
                        <a class="btn border border-line" href="{{ route('app.leads.edit',$lead->id) }}">Edit enquiry</a>
                    @endif
                    @if($converted)
                        <a class="btn bg-fg text-surface" href="{{ route('app.members.show',$lead->converted_member_id) }}">Member profile →</a>
                    @elseif(!$lost && auth()->user()->hasPermission('members.create'))
                        <a class="btn bg-fg text-surface" href="{{ route('app.members.create',['lead_id'=>$lead->id]) }}">Join member →</a>
                    @endif
                </div>
            </div>
            <dl class="stats border-t border-line">
                <div><dt class="text-fg-muted">Interested plan</dt><dd>{{ $plan?->name ?? 'Undecided' }}</dd>
                    @if($capacity>1)<span class="hint text-fg-muted">Covers {{ $capacity }} members</span>@endif
                </div>
                <div><dt class="text-fg-muted">Quoted price</dt><dd>{{ $lead->estimated_value===null ? 'Not quoted' : $money($lead->estimated_value) }}</dd>
                    @if(isset($a['list_price']))<span class="hint text-fg-muted">List price {{ $money($a['list_price']) }}</span>@endif
                </div>
                <div><dt class="text-fg-muted">Net collected</dt><dd>{{ $money($lead->net_collection) }}</dd></div>
                <div>
                    @if($converted)
                        <dt class="text-fg-muted">Joined on</dt><dd>{{ $joined?->format('d M Y') ?? 'Date unavailable' }}</dd>
                    @elseif($lost)
                        <dt class="text-fg-muted">Lost reason</dt><dd>{{ $a['reason'] ?? 'Not recorded' }}</dd>
                    @else
                        <dt class="text-fg-muted">Next follow-up</dt>
                        <dd @class(['text-amber-700 dark:text-amber-400'=>$relative==='Today','text-red-600 dark:text-red-400'=>$relative==='Overdue'])>{{ $relative ?? 'Not scheduled' }}</dd>
                        @if($due)
                            <span class="hint">{{ $due->format('d M Y') }}{{ !empty($a['time']) ? ' · '.\Carbon\Carbon::parse($a['time'])->format('g:i A') : '' }}</span>
                        @endif
                    @endif
                </div>
            </dl>
        </section>
        <div class="columns">
            @if($canLog)
                <form class="log box border border-line bg-surface space-y-4" action="{{ route('crm.contact',$lead->id) }}" method="post" x-data="{ kind: {{ Js::from($kind) }}, date: {{ Js::from(old('follow_up_date',$day ?? '')) }} }">
                    @csrf
                    <h2>{{ $lost ? 'Reopen enquiry' : 'Log activity' }}</h2>
                    @foreach($errors->all() as $error)
                        <p role="alert" class="text-red-500">{{ $error }}</p>
                    @endforeach
                    <label>Activity type
                        <select class="{{ $field }}" name="kind" x-model="kind">
                            @foreach($kinds as $value=>$label)
                                <option value="{{ $value }}" @selected($kind===$value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label x-show="kind==='Offer'" x-cloak>New offer ({{ $tenant->currency_symbol ?: '₹' }})
                        <input class="{{ $field }}" type="number" min="0" step=".01" name="offer" :disabled="kind!=='Offer'" :required="kind==='Offer'" value="{{ old('offer') }}">
                    </label>
                    <label x-show="kind==='Lost'" x-cloak>Reason for closing
                        <input class="{{ $field }}" name="reason" maxlength="100" :disabled="kind!=='Lost'" :required="kind==='Lost'" value="{{ old('reason') }}" placeholder="Price, timing or another reason">
                    </label>
                    <label>Activity notes
                        <textarea class="{{ $field }}" name="details" required maxlength="1000" rows="3" placeholder="What did you discuss? What happens next?">{{ old('details') }}</textarea>
                    </label>
                    <div class="facts schedule" x-show="kind!=='Lost'">
                        <label>Next follow-up
                            <input class="{{ $field }}" type="date" name="follow_up_date" x-model="date" :disabled="kind==='Lost'">
                        </label>
                        <label>Time
                            <input class="{{ $field }}" type="time" name="time" :disabled="kind==='Lost' || !date" :required="kind!=='Lost' && !!date" value="{{ old('time',$a['time'] ?? '10:00') }}">
                        </label>
                    </div>
                    <button class="btn w-full bg-amber-500 text-slate-950" x-text="kind==='Lost' ? 'Mark as lost' : kind==='Reopen' ? 'Reopen enquiry' : 'Save activity'">Save activity</button>
                </form>
            @endif
            <div class="left" @if(!$canLog) style="grid-column:1/-1" @endif>
                <section class="box bg-surface border border-line">
                    <h2>Enquiry details</h2>
                    <dl class="facts">
                        @foreach($facts as $label=>$value)
                            @if(filled($value))
                                <div><dt class="text-fg-muted">{{ $label }}</dt><dd>{{ $value }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                    @if($lead->remarks || $lead->notes)
                        <div class="mt-4 pt-4 border-t border-line">
                            <div class="hint text-fg-muted">Notes</div>
                            @foreach(array_unique(array_filter([$lead->remarks,$lead->notes])) as $note)
                                <p class="mt-1 whitespace-pre-line">{{ $note }}</p>
                            @endforeach
                        </div>
                    @endif
                </section>
                <section class="box bg-surface border border-line">
                    <h2>Activity timeline</h2>
                    @forelse($timeline->sortByDesc(0) as [$when,$title,$body,$actor])
                        <article class="event">
                            <div class="row justify-between">
                                <strong class="font-semibold">{{ $title }}</strong>
                                <time class="text-fg-muted">{{ $when ? \Carbon\Carbon::parse($when)->format(strlen($when)>10 ? 'd M Y, g:i A' : 'd M Y') : '' }}</time>
                            </div>
                            @if(in_array($title,['Lead updated','Enquiry recorded']))
                                <details><summary class="text-fg-muted">View recorded changes</summary><p class="mt-2">{{ $body }}</p></details>
                            @else
                                <p class="mt-1 whitespace-pre-line">{{ $body }}</p>
                            @endif
                            @if($actor)<span class="hint text-fg-muted">By {{ $actor }}</span>@endif
                        </article>
                    @empty
                        <p class="text-fg-muted">No activity recorded.</p>
                    @endforelse
                </section>
            </div>
        </div>
    </main>
</x-app-layout>
