<x-app-layout header="Book a Session">
    <div class="member-portal mx-auto max-w-2xl space-y-4 pb-24 member-text-fg">
        <h1 class="text-2xl font-semibold">Train</h1><nav class="grid grid-cols-3 gap-1 rounded-xl member-bg-surface border member-border-line p-1"><a href="{{ route('app.portal',['tab'=>'workouts']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Workout</a><a href="{{ route('app.portal',['tab'=>'diets']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Diet</a><a href="{{ route('app.portal.sessions') }}" aria-current="page" class="min-h-11 flex items-center justify-center rounded-lg member-bg-raised member-text-accent">Classes</a></nav>
        <h2 class="text-xl font-semibold">Classes</h2>
        @if(session('success'))<p role="status" class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ session('success') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-lg border border-red-500/30 p-3 text-sm text-red-300">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        @php $steamEnabled = \App\Services\SteamBookingService::isEnabledForTenant($tenant ?? auth()->user()?->tenant); @endphp
        <nav class="grid {{ $steamEnabled ? 'grid-cols-3' : 'grid-cols-2' }} gap-1 rounded-xl border member-border-line member-bg-surface p-1">
            @foreach(['discover'=>'Schedule','bookings'=>'My Bookings'] as $key=>$label)
                <a href="{{ route('app.portal.sessions',['view'=>$key]) }}" @if($sessionView===$key) aria-current="page" @endif class="rounded-lg p-3 text-center text-sm font-semibold {{ $sessionView===$key?'member-bg-brand member-text-on-brand':'member-text-muted' }}">{{ $label }}</a>
            @endforeach
            @if($steamEnabled)
                <a href="{{ route('app.portal.steam.index') }}" class="rounded-lg p-3 text-center text-sm font-semibold member-text-muted">Steam Room</a>
            @endif
        </nav>
        @if($sessionView==='discover')
            <nav class="grid grid-cols-3 gap-2" aria-label="Schedule date">
                @foreach(['today'=>'Today','tomorrow'=>'Tomorrow','upcoming'=>'Upcoming'] as $key=>$label)
                    <a href="{{ route('app.portal.sessions',['period'=>$key]) }}" @if($period===$key) aria-current="page" @endif class="min-h-11 flex items-center justify-center rounded-lg text-sm font-semibold {{ $period===$key?'member-bg-brand member-text-on-brand':'member-bg-surface border member-border-line member-text-muted' }}">{{ $label }}</a>
                @endforeach
            </nav>
            @if($category !== 'all' || ($period === 'upcoming' && !$rangeView))
                <a href="{{ route('app.portal.sessions',['period'=>$period]) }}" class="inline-flex min-h-11 items-center text-sm font-medium member-text-accent">← {{ $period === 'upcoming' ? 'All upcoming classes' : 'All classes' }}</a>
            @endif
            @forelse($dayGroups as $group)
                <section class="space-y-2" id="sessions-{{ $group['date']->toDateString() }}">
                    <h2 class="text-sm font-semibold member-text-muted">{{ $group['date']->format('l, d F') }}</h2>
                    @include('app.portal.partials.session-day', [
                        'date'=>$group['date'],
                        'schedules'=>$group['schedules'],
                        'mine'=>$group['mine'],
                        'steamSlots'=>$group['steamSlots'],
                        'steamRestrictions'=>$group['steamRestrictions'],
                        'showSteamSlots'=>$group['showSteamSlots'],
                    ])
                </section>
            @empty
                <div class="rounded-xl border member-border-line member-bg-surface p-5 text-center space-y-1">
                    <p class="text-sm member-text-muted">No sessions scheduled in this period.</p>
                    <p class="text-xs member-text-muted">Schedule available through {{ $lastDate->format('d M') }}.</p>
                </div>
            @endforelse
        @else
            <h2 class="text-base font-semibold">Your reservations</h2>
            @forelse($history as $booking)
                @php
                    $schedule=$booking->schedule;
                    $class=$schedule?->gymClass;
                    $starts=$schedule ? \Carbon\Carbon::parse($booking->booking_date->toDateString().' '.$schedule->start_time,$today->timezone) : null;
                    $canCancel=$booking->status==='BOOKED' && $starts && $class && $starts->gt($now) && $now->lte($starts->copy()->subHours(max(0,$class->cancellation_hours)));
                @endphp
                <article class="rounded-xl border member-border-line member-bg-surface p-3 space-y-2">
                    <div class="flex justify-between gap-2"><h3 class="font-semibold">{{ $class?->name ?? 'Session' }}</h3><span class="text-xs {{ $booking->status==='BOOKED'?'member-text-accent':'member-text-muted' }}">{{ $booking->status==='BOOKED'?'Confirmed':ucfirst(strtolower(str_replace('_',' ',$booking->status))) }}</span></div>
                    <p class="text-sm member-text-muted">{{ $booking->booking_date->format('D, d M Y') }} @if($starts) · {{ $starts->format('g:i A') }} @endif</p>
                    @if($canCancel)<form method="POST" action="{{ route('app.portal.sessions.cancel',$booking->id) }}">@csrf<button class="min-h-11 w-full rounded-lg border member-border-line text-sm member-text-muted">Cancel Booking</button></form>@elseif($booking->status==='BOOKED' && $starts?->gt($now))<p class="text-xs member-text-muted">Cancellation window closed. Contact your gym.</p>@endif
                </article>
            @empty
                <p class="rounded-xl border member-border-line member-bg-surface p-6 text-center text-sm member-text-muted">No bookings yet.</p>
            @endforelse
            {{ $history->links() }}
        @endif
    </div>
    <script>
        // A browser back/forward snapshot can restore pre-cancellation HTML.
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) window.location.reload();
        });
    </script>
</x-app-layout>
