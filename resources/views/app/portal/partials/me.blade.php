@php
    $ownProfile = auth()->user()->isMember() && (int) $member->user_id === (int) auth()->id();
    $locker = $assignedLocker?->locker_number ?? $metaLockerNumber;
    $agreement = $ownProfile ? $member->latestAgreement : null;
    $money = static fn ($amount) => $currency.number_format((float) $amount, 2);
    $pages = [
        'profile'=>'Me', 'plan'=>'Membership', 'payments'=>'Payment history',
        'receipt'=>'Receipt', 'personal'=>'Personal details', 'orders'=>'My orders',
        'health'=>'Health declaration', 'locker'=>'Locker', 'contact'=>'Contact gym', 'help'=>'Help',
    ];
    $links = [
        'personal'=>'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0M4 21v-1a8 6 0 0 1 16 0v1',
        'payments'=>'M5 3h14v18l-4-2-3 2-3-2-4 2zM9 8h6M9 12h6',
    ];
    if ($ownProfile && $member->branch_id) $links['orders'] = 'M5 7h14l2 14H3zM9 10V6a3 3 0 0 1 6 0v4';
    if ($agreement) $links['health'] = 'M5 3h14v18H5zM8 12h8m-4-4v8';
    if (filled($locker)) $links['locker'] = 'M4 3h16v18H4zM9 7h6M9 10h6M8 15v2';
    $support = [
        'contact'=>'M3 4h5l2 5-3 2a16 16 0 0 0 6 6l2-3 6 2v5C11 22 2 13 3 4z',
        'help'=>'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0M9 9a3 3 0 1 1 4 3q-1 0-1 2m0 3v.1',
    ];
    $initial = session('profile_saved') || $errors->any() ? 'personal'
        : (in_array(request('alert_kind'), ['payment','membership'], true) ? 'plan' : 'profile');
@endphp
<div x-show="tab === 'memberships'" x-cloak class="member-screen member-screen-me member-text-fg space-y-5"
    x-data="{
        titles: @js($pages), panel: @js($initial), trail: @js($initial === 'profile' ? [] : ['profile']),
        category: 'All', receiptId: null,
        go(page) {
            if (page === this.panel) return;
            this.trail.push(this.panel);
            this.panel = page;
            this.focusTitle();
        },
        focusTitle() {
            this.$nextTick(() => {
                this.$refs.heading.focus({preventScroll:true});
                this.$refs.heading.scrollIntoView({block:'start'});
            });
        }
    }"
    @portal-tab-changed.window="panel = 'profile'; trail = []; category = 'All'"
    @portal-contact.window="if (tab === 'memberships') go('contact')">
    <header x-ref="heading" tabindex="-1" class="scroll-mt-24">
        <button type="button" x-show="trail.length" @click="panel = trail.pop(); focusTitle()" class="min-h-11 text-sm member-text-muted">
            ‹ <span x-text="titles[trail[trail.length - 1]]"></span>
        </button>
        <h1 class="text-3xl font-bold tracking-tight" x-text="titles[panel]">Me</h1>
    </header>

    <section x-show="panel === 'profile'" class="space-y-5">
        <button type="button" class="flex w-full items-center gap-4 text-left" @click="go('personal')">
            @if($member->avatar_url)
                <img src="{{ $member->avatar_url }}" alt="" class="h-16 w-16 shrink-0 rounded-full object-cover">
            @else
                <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full member-bg-raised text-xl font-bold">{{ mb_strtoupper(mb_substr($member->first_name ?? '',0,1).mb_substr($member->last_name ?? '',0,1)) }}</span>
            @endif
            <span class="flex-1 min-w-0 break-words">
                <strong class="block text-xl">{{ $member->full_name }}</strong>
                @if(filled($member->member_code))
                    <span class="mt-2 inline-flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-xl member-bg-raised px-3 py-2">
                        <span class="inline-flex items-center gap-1 text-xs font-medium member-text-muted">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" class="member-text-accent" aria-hidden="true">
                                <rect x="2" y="4" width="20" height="16" rx="3"/>
                                <circle cx="8" cy="10" r="2"/>
                                <path d="M5 16a3 3 0 0 1 6 0m3-6h5m-5 4h3"/>
                            </svg>
                            Member ID
                        </span>
                        <strong class="min-w-0 text-base font-semibold tracking-wide tabular-nums member-text-fg" style="overflow-wrap:anywhere">{{ $member->member_code }}</strong>
                    </span>
                @endif
            </span>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M4 16 17 3l4 4L8 20l-5 1zM14 6l4 4"/></svg>
        </button>
        <button type="button" class="block w-full text-left rounded-2xl member-bg-surface p-4" @click="go('plan')">
            <span class="flex items-center justify-between gap-2">
                <strong>{{ $activeMembership?->plan?->name ?? ($activeMembership ? 'Membership' : 'No current plan') }}</strong>
                @if($activeMembership)
                    <span class="text-xs font-semibold {{ strtoupper($activeMembership->status) === 'ACTIVE' ? 'text-emerald-400' : 'member-text-muted' }}">{{ ucfirst(strtolower($activeMembership->status)) }}</span>
                @endif
            </span>
            @if($activeMembership?->end_date)
                <span class="block mt-1 text-sm member-text-muted">Valid until {{ $activeMembership->end_date->format('d M Y') }}</span>
            @endif
            @if($remainingAmt > 0)
                <span class="block mt-2 member-text-accent">Balance due {{ $money($remainingAmt) }}</span>
            @endif
            <span class="flex justify-between border-t member-border-line mt-4 pt-3 font-semibold">View membership <span class="member-text-accent">→</span></span>
        </button>
        @foreach(['Account'=>$links, 'Support'=>$support] as $group=>$rows)
            <div class="m-settings">
                <h2 class="text-xs member-text-muted uppercase tracking-wider font-semibold mb-1">{{ $group }}</h2>
                @foreach($rows as $key=>$path)
                    <button type="button" class="w-full flex gap-3 items-center py-4 border-b member-border-line font-medium" @click="go(@js($key))">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                        {{ $pages[$key] }} <span class="ml-auto member-text-muted text-xl">›</span>
                    </button>
                @endforeach
            </div>
        @endforeach
        @if($ownProfile)
            <div class="m-settings">
                @if($member->branch_id)
                    <a href="{{ route('app.portal.fuel.index') }}">Fuel Bar <span aria-hidden="true">›</span></a>
                    <a href="{{ route('app.portal.supplements.index') }}">Supplement Store <span aria-hidden="true">›</span></a>
                @endif
                <a href="{{ route('member.alerts') }}">Notifications <span aria-hidden="true">›</span></a>
                <a href="{{ route('app.feedback.index') }}">Feedback <span aria-hidden="true">›</span></a>
            </div>
        @endif
        <form action="{{ route('logout') }}" method="POST" onsubmit="return confirm('Log out of your account?')">
            @csrf
            <button class="min-h-11 member-text-accent font-semibold" type="submit">Log out</button>
        </form>
        <a href="https://instagram.com/_ankushsingh18" target="_blank" rel="noopener noreferrer"
           class="flex min-h-11 items-center justify-center text-center text-xs member-text-muted"
           aria-label="Developed with love by Ankush Singh. Open Instagram profile">
            <span>Developed with <span aria-hidden="true" style="color: #ff3b30">♥</span> by Ankush Singh</span>
        </a>
    </section>

    <section x-show="panel === 'plan'" class="space-y-4">
        @if($activeMembership)
            <div class="rounded-xl member-bg-surface p-4 space-y-2">
                <strong>{{ $activeMembership->plan?->name ?? 'Membership' }}</strong>
                <span class="text-xs member-text-muted">{{ $activeMembership->status }}</span>
                <p>{{ $activeMembership->start_date?->format('d M Y') }} – {{ $activeMembership->end_date?->format('d M Y') }}</p>
                <p class="text-sm member-text-muted">{{ $gymName }} · {{ $member->branch?->name }}</p>
            </div>
            <h2 class="text-xl font-semibold">Payment summary</h2>
            <dl class="member-bg-surface rounded-xl px-4">
                @foreach(['Plan price'=>$activeMembership->price, 'Discount'=>-$activeMembership->discount, 'Tax'=>$activeMembership->tax, 'Total billed'=>$activeMembership->final_amount, 'Total paid'=>$activeMembership->paid_amount, 'Balance due'=>$remainingAmt] as $label=>$amount)
                    @continue($label === 'Tax' && !$amount)
                    <div class="flex flex-wrap gap-2 justify-between py-3 border-b member-border-line">
                        <dt>{{ $label }}</dt><dd class="font-semibold">{{ $money($amount) }}</dd>
                    </div>
                @endforeach
            </dl>
        @else
            <p>No current membership.</p>
        @endif
        <button type="button" @click="category = 'Membership'; go('payments')" class="flex justify-between w-full p-4 rounded-xl member-bg-surface font-semibold">Payment history <span>›</span></button>
        <button type="button" @click="go('contact')" class="w-full p-3 rounded-xl member-bg-brand member-text-on-brand font-semibold">{{ $activeMembership ? 'Enquire about renewal' : 'Contact gym' }}</button>
        @foreach($member->memberships->reject(fn ($plan) => $plan->id === $activeMembership?->id) as $oldPlan)
            @if($loop->first)<h2 class="font-semibold">Other memberships</h2>@endif
            <div class="border-b member-border-line pb-3">
                <strong>{{ $oldPlan->plan?->name ?? 'Membership' }}</strong> · {{ $oldPlan->status }}
                <p class="text-sm member-text-muted">{{ $oldPlan->start_date?->format('d M Y') }} – {{ $oldPlan->end_date?->format('d M Y') }}</p>
            </div>
        @endforeach
    </section>
    @php
        $entries = $member->payments->map(function ($payment) use ($paymentKinds) {
            $supplement = $paymentKinds['supplements']->has($payment->id) || str_starts_with((string) $payment->invoice_number, 'SUP-');
            $kind = match (true) {
                $supplement => 'Supplements',
                $paymentKinds['pt']->has($payment->id) => 'PT',
                (bool) $payment->membership_id => 'Membership',
                default => 'Other',
            };
            $title = match ($kind) {
                'Membership' => $payment->membership?->plan?->name ?? 'Membership',
                'PT' => 'Personal training',
                'Other' => 'Gym payment',
                default => $kind,
            };
            $received = $paymentKinds['collected']->has($payment->id) && $payment->amount > 0;
            return compact('payment', 'kind', 'title', 'received');
        });
    @endphp
    <section x-show="panel === 'payments'" class="space-y-3">
        <div class="flex gap-2">
            @foreach(['All','Membership','PT'] as $filter)
                <button type="button" class="min-h-11 flex-1 rounded-xl text-sm font-semibold px-2"
                    @click="category = @js($filter)" :aria-pressed="category === @js($filter)"
                    :class="category === @js($filter) ? 'member-bg-brand member-text-on-brand' : 'member-bg-surface'">{{ $filter }}</button>
            @endforeach
        </div>
        @foreach($entries as ['payment'=>$payment, 'kind'=>$kind, 'title'=>$title, 'received'=>$received])
            <article x-show="category === 'All' || category === @js($kind)" class="member-bg-surface rounded-xl p-4">
                <div class="flex flex-wrap justify-between gap-2 font-semibold">
                    <h2>{{ $title }}</h2><span>{{ $money($payment->amount) }}</span>
                </div>
                <div class="flex flex-wrap items-center justify-between text-sm gap-2">
                    <span class="member-text-muted">{{ $payment->payment_date?->format('d M Y') }} · {{ $payment->payment_method }}</span>
                    @if($received)
                        <button type="button" class="min-h-11 member-text-accent font-semibold" @click="receiptId = {{ (int) $payment->id }}; go('receipt')">View receipt</button>
                    @else
                        <span class="member-text-muted">{{ \Illuminate\Support\Str::of(strtoupper((string) $payment->notes))->contains('[REFUNDED]') ? 'Refunded' : 'Not collected' }}</span>
                    @endif
                </div>
            </article>
        @endforeach
        <p class="member-text-muted py-6 text-center" x-show="category === 'All' ? @js($entries->isEmpty()) : !(@js($entries->pluck('kind')->unique()->values())).includes(category)">No payments in this category.</p>
    </section>
    <section x-show="panel === 'receipt'">
        @foreach($entries as ['payment'=>$payment, 'title'=>$title, 'received'=>$received])
            @continue(!$received)
            <div x-show="receiptId === {{ (int) $payment->id }}" class="space-y-4">
                <div class="rounded-2xl member-bg-surface text-center p-5 space-y-3">
                    <svg width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="mx-auto text-emerald-400" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m7 12 3 3 7-7"/></svg>
                    <h2 class="font-semibold">Payment received</h2>
                    <p class="text-3xl font-bold">{{ $money($payment->amount) }}</p>
                    <p class="member-text-muted">{{ $payment->payment_date?->format('d M Y') }}</p>
                    <p class="border-t member-border-line pt-4 font-semibold">{{ $gymName }}</p>
                    <p>{{ $member->full_name }}</p>
                    <p>{{ $title }}</p>
                    <p>Paid via {{ $payment->payment_method }}</p>
                    <p class="break-words text-sm member-text-muted">Receipt {{ $payment->receipt_number }}</p>
                </div>
                <a class="block p-3 text-center font-semibold member-bg-brand member-text-on-brand rounded-xl" target="_blank" rel="noopener noreferrer" href="{{ route('app.invoices.show', ['id'=>$payment->id, 'print'=>1]) }}">Print / Save as PDF</a>
                <a class="block py-3 text-center member-text-accent" target="_blank" rel="noopener noreferrer" href="{{ route('app.invoices.show', $payment->id) }}">View invoice</a>
            </div>
        @endforeach
    </section>

    <section x-show="panel === 'personal'" class="space-y-4">
        @if(session('profile_saved'))<p role="status" class="text-emerald-400">Changes saved.</p>@endif
        @foreach(['Full name'=>$member->full_name, 'Phone'=>$member->phone, 'Email'=>$member->email, 'Branch'=>$member->branch?->name] as $label=>$value)
            @if(filled($value))
                <div class="border-b member-border-line pb-2 break-words"><p class="text-sm member-text-muted">{{ $label }}</p>{{ $value }}</div>
            @endif
        @endforeach
        <button type="button" class="text-sm member-text-accent min-h-11" @click="go('contact')">Contact gym to update these details</button>
        @if($ownProfile)
            <form action="{{ route('app.portal.contact.update') }}" method="POST" class="space-y-4">
                @csrf
                @foreach(['address'=>'Address','emergency_contact_name'=>'Emergency contact name','emergency_contact_phone'=>'Emergency phone'] as $field=>$label)
                    <label class="block text-sm">{{ $label }}
                        <input class="block mt-1 w-full rounded-xl border member-border-line member-bg-surface member-text-fg p-3" type="{{ $field === 'emergency_contact_phone' ? 'tel' : 'text' }}" name="{{ $field }}" value="{{ old($field, $member->$field) }}">
                        @error($field)<span class="text-red-400">{{ $message }}</span>@enderror
                    </label>
                @endforeach
                <button type="submit" class="w-full min-h-12 rounded-xl font-semibold member-bg-brand member-text-on-brand">Save changes</button>
            </form>
        @endif
    </section>
    @if($ownProfile && $member->branch_id)
        <section x-show="panel === 'orders'" class="space-y-3">
            <a class="block rounded-xl p-4 member-bg-surface" href="{{ route('app.portal.fuel.orders') }}">Fuel Bar orders &amp; receipts →</a>
            <a class="block rounded-xl p-4 member-bg-surface" href="{{ route('app.portal.supplements.index') }}#my-supplement-orders">Supplement orders →</a>
        </section>
    @endif
    @if($agreement)
        <section x-show="panel === 'health'" class="space-y-3">
            <p>{{ $agreement->isCompleted() ? 'Signed' : 'Not signed' }} {{ $agreement->signed_at?->format('d M Y') }}</p>
            @if($agreement->isCompleted() && $agreement->token && !$agreement->token_expires_at?->isPast() && !in_array($agreement->status, ['EXPIRED','DECLINED'], true))
                <a class="block member-text-accent py-3" target="_blank" rel="noopener noreferrer" href="{{ route('public.agreement.download', $agreement->token) }}">View signed declaration</a>
            @else
                <button type="button" @click="go('contact')" class="member-text-accent min-h-11">Contact gym for your declaration</button>
            @endif
        </section>
    @endif
    @if(filled($locker))
        <section x-show="panel === 'locker'" class="p-4 member-bg-surface rounded-xl">
            <strong>Locker number {{ $locker }}</strong>
            @if($assignedLocker?->booking_date)<p>Booked {{ $assignedLocker->booking_date->format('d M Y') }}</p>@endif
            <p>Contact reception to confirm locker validity.</p>
        </section>
    @endif
    <section x-show="panel === 'contact'" id="member-contact" class="space-y-4">
        <h2 class="font-semibold">{{ $gymName }}</h2>
        @include('app.portal.partials.contact')
        @if(filled($member->branch?->address ?? $tenant->address))
            <a class="block py-3 member-text-accent" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($member->branch?->address ?? $tenant->address) }}" target="_blank" rel="noopener noreferrer">Get directions →</a>
        @endif
    </section>
    <section x-show="panel === 'help'" class="space-y-3">
        @foreach(['How do I renew?'=>'Open Membership and select Enquire about renewal.', 'How do I confirm a PT session?'=>'Open Coach and follow the session instructions.', 'How do I book a class?'=>'Open Train, then Classes to choose a session.', 'Where are my invoices?'=>'Open Payment history, then View receipt and View invoice.'] as $question=>$answer)
            <details class="member-bg-surface p-4 rounded-xl"><summary class="cursor-pointer font-semibold">{{ $question }}</summary><p class="text-sm member-text-muted mt-2">{{ $answer }}</p></details>
        @endforeach
    </section>
</div>
