<x-app-layout header="Book a Session">
    <div class="member-portal mx-auto max-w-2xl space-y-5 pb-24 member-text-fg">
        <h1 class="text-2xl font-semibold">Train</h1><nav class="grid grid-cols-3 gap-1 rounded-xl member-bg-surface border member-border-line p-1"><a href="{{ route('app.portal',['tab'=>'workouts']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Workout</a><a href="{{ route('app.portal',['tab'=>'diets']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Diet</a><a href="{{ route('app.portal.sessions') }}" aria-current="page" class="min-h-11 flex items-center justify-center rounded-lg member-bg-raised member-text-accent">Classes</a></nav>
        <div><h1 class="text-2xl font-semibold">Book a Session</h1><p class="mt-1 text-sm member-text-muted">Group classes and recovery sessions at your gym.</p></div>
        @if(session('success'))<p role="status" class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ session('success') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-lg border border-red-500/30 p-3 text-sm text-red-300">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <nav class="grid grid-cols-2 gap-1 rounded-xl border member-border-line member-bg-surface p-1">
            @foreach(['discover'=>'Explore Sessions','bookings'=>'My Bookings'] as $key=>$label)
                <a href="{{ route('app.portal.sessions',['view'=>$key]) }}" @if($sessionView===$key) aria-current="page" @endif class="rounded-lg p-3 text-center text-sm font-semibold {{ $sessionView===$key?'member-bg-brand member-text-on-brand':'member-text-muted' }}">{{ $label }}</a>
            @endforeach
        </nav>
        @if($sessionView==='discover')
            <div class="flex gap-2 overflow-x-auto pb-2" aria-label="Choose date">
                @for($i=0;$i<14;$i++)
                    @php
                        $day = $today->copy()->addDays($i);
                    @endphp
                    <a href="{{ route('app.portal.sessions',['date'=>$day->toDateString(),'category'=>$category]) }}" @if($date->isSameDay($day)) aria-current="date" @endif class="min-w-[64px] rounded-lg border member-border-line p-3 text-center {{ $date->isSameDay($day)?'member-bg-brand member-text-on-brand':'member-bg-surface member-text-muted' }}"><span class="block text-xs">{{ $i===0?'Today':$day->format('D') }}</span><span class="block font-semibold">{{ $day->format('d M') }}</span></a>
                @endfor
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach(['all'=>'All','zumba'=>'Zumba','yoga'=>'Yoga','steam'=>'Steam','other'=>'Other'] as $key=>$label)
                    <a href="{{ route('app.portal.sessions',['date'=>$date->toDateString(),'category'=>$key]) }}" class="rounded-lg border member-border-line px-4 py-2 text-sm {{ $category===$key?'member-bg-brand member-text-on-brand font-semibold':'member-bg-surface member-text-muted' }}">{{ $label }}</a>
                @endforeach
            </div>
            <h2 class="text-base font-semibold">{{ $date->format('l, d M Y') }}</h2>
            @forelse($schedules as $schedule)
                @php
                    $class=$schedule->gymClass;
                    $booking=$mine->get($schedule->id);
                    $left=max(0,$class->capacity-$schedule->reserved_count);
                    $started=$date->copy()->setTimeFromTimeString($schedule->start_time)->lte($now);
                    $steam=strtolower($class->class_type)==='steam';
                @endphp
                <article class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3">
                    <div class="flex items-start justify-between gap-3"><div><p class="text-xs member-text-accent">{{ $steam?'Recovery':$class->class_type }}</p><h3 class="mt-1 text-lg font-semibold">{{ $class->name }}</h3></div><span class="text-xs member-text-muted">{{ $left }} {{ $steam?'slots':'seats' }} left</span></div>
                    <p class="text-sm member-text-muted">{{ $date->copy()->setTimeFromTimeString($schedule->start_time)->format('g:i A') }} – {{ $date->copy()->setTimeFromTimeString($schedule->end_time)->format('g:i A') }}</p>
                    @if($coach=$schedule->trainer ?? $class->instructor)<p class="text-sm member-text-muted">Coach: {{ $coach->full_name }}</p>@endif
                    @if($class->room_location)<p class="text-sm member-text-muted">{{ $class->room_location }}</p>@endif
                    @if($class->description)<p class="text-sm member-text-muted whitespace-pre-line">{{ $class->description }}</p>@endif
                    <p class="text-xs member-text-muted">{{ (float)$class->fee>0 ? 'Paid session · Contact front desk' : 'No additional fee' }} · Cancel at least {{ $class->cancellation_hours }} hours before start</p>
                    @if($booking && $booking->status==='BOOKED')
                        <a href="{{ route('app.portal.sessions',['view'=>'bookings']) }}" class="flex min-h-11 items-center justify-center rounded-lg bg-emerald-500/10 text-sm font-semibold text-emerald-300">✓ Booked · My Bookings</a>
                    @elseif($booking && $booking->status!=='CANCELLED')
                        <p class="text-sm member-text-muted">{{ ucfirst(strtolower(str_replace('_',' ',$booking->status))) }}</p>
                    @elseif($started || !$left || !$membershipEnd || $date->toDateString()>$membershipEnd || (float)$class->fee>0)
                        <p class="rounded-lg member-bg-raised p-3 text-center text-sm member-text-muted">{{ $started?'Session started':(!$left?'Fully booked':(!$membershipEnd || $date->toDateString()>$membershipEnd?'Membership not valid on this date':'Contact front desk to book')) }}</p>
                    @else
                        <form method="POST" action="{{ route('app.portal.sessions.store',$schedule->id) }}">@csrf<input type="hidden" name="date" value="{{ $date->toDateString() }}"><button class="min-h-11 w-full rounded-lg member-bg-brand text-sm font-semibold member-text-on-brand">{{ $steam?'Reserve Slot':'Enroll Now' }}</button></form>
                    @endif
                </article>
            @empty
                <div class="rounded-xl border member-border-line member-bg-surface p-6 text-center text-sm member-text-muted">No sessions scheduled for this selection. Try another date or activity.</div>
            @endforelse
        @else
            <h2 class="text-lg font-semibold">Your reservations</h2>
            @forelse($history as $booking)
                @php
                    $schedule=$booking->schedule;
                    $class=$schedule?->gymClass;
                    $starts=$schedule ? \Carbon\Carbon::parse($booking->booking_date->toDateString().' '.$schedule->start_time,$today->timezone) : null;
                    $canCancel=$booking->status==='BOOKED' && $starts && $class && $starts->gt($now) && $now->lte($starts->copy()->subHours(max(0,$class->cancellation_hours)));
                @endphp
                <article class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3">
                    <div class="flex justify-between gap-2"><h3 class="font-semibold">{{ $class?->name ?? 'Session' }}</h3><span class="text-xs {{ $booking->status==='BOOKED'?'text-emerald-400':'member-text-muted' }}">{{ $booking->status==='BOOKED'?'Confirmed':ucfirst(strtolower(str_replace('_',' ',$booking->status))) }}</span></div>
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
