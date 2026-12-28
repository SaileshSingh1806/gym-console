<x-app-layout header="Follow-ups & marketing">
    @php $input = 'rounded-lg border-line bg-raised text-sm'; @endphp
    <div class="space-y-5 text-sm text-fg">
        <a class="underline" href="{{ route('app.crm.enquiries') }}">← Enquiries</a>
        @foreach($errors->all() as $error)
            <p class="text-red-500">{{ $error }}</p>
        @endforeach
        <section class="rounded-xl border border-line p-4 bg-surface">
            <h2 class="font-semibold">Follow-ups · {{ $pending }} scheduled · {{ $tasks->total()-$overdue }} today · {{ $overdue }} overdue</h2>
            @forelse($tasks as $task)
                <a href="{{ route('crm.history',$task->id) }}" class="block py-3 border-b border-line">
                    {{ $task->follow_up_date->format('d M') }} {{ $task->acquisition['time'] ?? '' }} · {{ $task->name }} · {{ $task->assignedTo?->name ?? 'Unassigned' }} · {{ $task->acquisition['priority'] ?? '' }}
                </a>
            @empty
                <p class="mt-2 text-fg-muted">No follow-ups due today.</p>
            @endforelse
            {{ $tasks->links() }}
        </section>
        @if($owner)
            <form class="flex flex-wrap gap-3 items-center">
                <label>Enquiries from <input required type="date" name="from" value="{{ $from }}" class="{{ $input }}"></label>
                <label>To <input required type="date" name="to" value="{{ $to }}" class="{{ $input }}"></label>
                <button class="font-semibold underline">Apply</button>
            </form>
            <p class="text-xs text-fg-muted">Outcomes to date for enquiries in this period. Collection includes first membership receipts less recorded refunds. Campaign costs use expenses dated in the selected period. Return excludes other operating costs.</p>
            @foreach($groups as $title=>$sets)
                <section class="rounded-xl border border-line p-4 bg-surface overflow-x-auto">
                    <h2 class="font-semibold mb-3">{{ $title }}</h2>
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead><tr>
                            @foreach(['Name','Enquiries','Joined','Lost','Conversion','Avg days','Net collection',...($title==='Campaign' ? ['Cost','Cost / joining','Return on spend'] : [])] as $heading)
                                <th class="py-2 pr-4">{{ $heading }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                        @foreach($sets as $name=>$set)
                            @php
                                $won = $set->whereNotNull('converted_member_id');
                                $n = $won->count();
                                $net = $set->sum('net_collection');
                                $cost = $spend[$name] ?? 0;
                                $avg = $won->avg(function ($lead) use ($tenant) {
                                    $zone = $tenant->timezone ?: config('app.timezone');
                                    if (!$lead->journey->joined || !$lead->enquired_at) return null;
                                    $days = $lead->enquired_at->copy()->tz($zone)->startOfDay()->diffInDays(\Carbon\Carbon::parse($lead->journey->joined->toDateString(),$zone));
                                    return $days >= 0 ? $days : null;
                                });
                            @endphp
                            <tr class="border-t border-line">
                                <td class="pr-4 py-3">{{ $name }}</td><td>{{ $set->count() }}</td><td>{{ $n }}</td><td>{{ $set->where('status','LOST')->count() }}</td>
                                <td>{{ round(100*$n/max(1,$set->count()),1) }}%</td><td>{{ $avg===null ? '—' : round($avg,1) }}</td><td>{{ number_format($net,2) }}</td>
                                @if($title==='Campaign')
                                    <td>{{ number_format($cost,2) }}</td><td>{{ $n ? number_format($cost/$n,2) : '—' }}</td><td>{{ $cost ? round(100*($net-$cost)/$cost,1).'%' : '—' }}</td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </section>
            @endforeach
            <section class="space-y-4 rounded-xl border border-line p-4">
                <h2 class="font-semibold">Marketing settings</h2>
                <form method="post" action="{{ route('crm.settings') }}" class="flex gap-2 flex-wrap">
                    @csrf
                    <select class="{{ $input }}" name="kind"><option value="campaign">Campaign</option><option value="influencer">Influencer</option><option value="source">Source</option></select>
                    <input name="name" required maxlength="100" placeholder="Name" class="{{ $input }}"><button>Add</button>
                </form>
                <form method="post" action="{{ route('crm.settings') }}" class="flex gap-2 flex-wrap">
                    @csrf
                    <input type="hidden" name="kind" value="expense">
                    <select class="{{ $input }} max-w-full" name="expense" required>
                        <option value="">Choose an existing expense</option>
                        @foreach($expenses as $expense)
                            <option value="{{ $expense->id }}">{{ $expense->expense_date->format('d M') }} · {{ $expense->title }} · {{ $expense->amount }} · {{ $directory->get($expense->crm_campaign_id)?->name ?? 'Unlinked' }}</option>
                        @endforeach
                    </select>
                    <select class="{{ $input }}" name="campaign">
                        <option value="">Unlink campaign</option>
                        @foreach($directory->where('kind','campaign') as $campaign)
                            <option value="{{ $campaign->id }}">{{ $campaign->name }}</option>
                        @endforeach
                    </select>
                    <button>Update expense link</button>
                </form>
            </section>
        @endif
    </div>
</x-app-layout>
