<x-app-layout header="Book a Session">
    <div class="member-portal mx-auto max-w-2xl space-y-4 pb-24 member-text-fg">
        <h1 class="text-2xl font-semibold">Train</h1><nav class="grid grid-cols-3 gap-1 rounded-xl member-bg-surface border member-border-line p-1"><a href="{{ route('app.portal',['tab'=>'workouts']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Workout</a><a href="{{ route('app.portal',['tab'=>'diets']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Diet</a><a href="{{ route('app.portal.sessions') }}" aria-current="page" class="min-h-11 flex items-center justify-center rounded-lg member-bg-raised member-text-accent">Classes</a></nav>
        <h2 class="text-xl font-semibold">Class Schedule</h2>
        @if(session('success'))<p role="status" class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ session('success') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-lg border border-red-500/30 p-3 text-sm text-red-300">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <nav class="grid grid-cols-2 gap-1 rounded-xl border member-border-line member-bg-surface p-1">
            @foreach(['discover'=>'Schedule','bookings'=>'My Bookings'] as $key=>$label)
                <a href="{{ route('app.portal.sessions',['view'=>$key]) }}" @if($sessionView===$key) aria-current="page" @endif class="rounded-lg p-3 text-center text-sm font-semibold {{ $sessionView===$key?'member-bg-brand member-text-on-brand':'member-text-muted' }}">{{ $label }}</a>
            @endforeach
        </nav>
        @if($sessionView==='discover')
            @php
                $secondWeek = $date->gte($today->copy()->addDays(7));
                $weekStart = $today->copy()->addDays($secondWeek ? 7 : 0);
                $weekEnd = $weekStart->copy()->addDays(6);
            @endphp
            <section class="rounded-xl border member-border-line member-bg-surface p-3 space-y-3" aria-label="Choose session date">
                <div class="flex items-center justify-between gap-2">
                    @if($secondWeek)
                        <a href="{{ route('app.portal.sessions',['date'=>$today->toDateString(),'category'=>$category]) }}" class="min-h-11 flex items-center gap-1 text-xs font-semibold member-text-accent" aria-label="Previous week">← Previous</a>
                    @else
                        <a href="{{ route('app.portal.sessions',['date'=>$today->toDateString(),'category'=>$category]) }}" class="min-h-11 flex items-center text-xs font-semibold member-text-accent">Today</a>
                    @endif
                    <p class="text-sm font-semibold text-center">{{ $weekStart->format('d M') }} – {{ $weekEnd->format('d M') }}</p>
                    @if(!$secondWeek)
                        <a href="{{ route('app.portal.sessions',['date'=>$today->copy()->addDays(7)->toDateString(),'category'=>$category]) }}" class="min-h-11 flex items-center gap-1 text-xs font-semibold member-text-accent" aria-label="Next week">Next →</a>
                    @else
                        <span class="text-xs member-text-muted">Week 2</span>
                    @endif
                </div>
                <div class="grid grid-cols-7 gap-1">
                    @for($i=0;$i<7;$i++)
                        @php $day = $weekStart->copy()->addDays($i); @endphp
                        <a href="{{ route('app.portal.sessions',['date'=>$day->toDateString(),'category'=>$category]) }}" @if($date->isSameDay($day)) aria-current="date" @endif aria-label="{{ $day->format('l, d F') }}" class="min-h-14 flex flex-col gap-1 items-center justify-center rounded-lg py-2 {{ $date->isSameDay($day)?'member-bg-brand member-text-on-brand':'member-bg-raised member-text-muted' }}">
                            <span class="text-xs">{{ $day->format('D') }}</span><span class="text-base font-semibold">{{ $day->format('d') }}</span>
                        </a>
                    @endfor
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <a href="{{ route('app.portal.sessions',['date'=>$today->copy()->addDay()->toDateString(),'category'=>$category]) }}" class="min-h-11 flex items-center font-semibold member-text-accent">Tomorrow's sessions →</a>
                    <form method="GET" action="{{ route('app.portal.sessions') }}" class="flex items-center gap-1 min-w-0">
                        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                        <label for="session-category" class="sr-only">Filter by activity</label>
                        <select id="session-category" name="category" class="min-w-0 rounded-lg border member-border-line member-bg-raised member-text-fg px-2 py-2 text-sm">
                            @foreach(['all'=>'All activities','zumba'=>'Zumba','yoga'=>'Yoga','steam'=>'Steam','other'=>'Other'] as $key=>$label)
                                <option value="{{ $key }}" @selected($category===$key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="min-h-11 rounded-lg px-2 font-semibold member-text-accent">Apply</button>
                    </form>
                </div>
            </section>
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold">{{ $date->isSameDay($today) ? 'Today' : ($date->isSameDay($today->copy()->addDay()) ? 'Tomorrow' : $date->format('l')) }} <span class="text-sm font-normal member-text-muted">· {{ $date->format('d M') }}</span></h2>
                <span class="text-xs member-text-muted">{{ $schedules->count() }} {{ $schedules->count() === 1 ? 'session' : 'sessions' }}</span>
            </div>
            @if($steamSlots->isNotEmpty())
                @php $steamClass = $steamSlots->first()->gymClass; @endphp
                <section class="rounded-xl border member-border-line member-bg-surface p-3 space-y-3">
                    <div class="flex items-center gap-3">
                        @if($steamClass->thumbnail_path)
                            <img src="{{ asset('storage/'.$steamClass->thumbnail_path) }}" alt="" class="h-16 w-16 object-cover rounded-lg shrink-0">
                        @else
                            <div class="h-16 w-16 shrink-0 rounded-lg member-bg-raised member-text-accent flex items-center justify-center">
                                <svg aria-hidden="true" class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 20h12M7 16c-3-4 3-5 0-9m5 9c-3-4 3-6 0-10m5 10c-3-4 3-5 0-9"/></svg>
                            </div>
                        @endif
                        <div class="min-w-0 flex-1">
                            <h3 class="text-base font-semibold">{{ $steamClass->name }}</h3>
                            <p class="text-xs member-text-muted">Hourly slots · One reservation per day</p>
                        </div>
                        @if($category !== 'steam')
                            <a href="{{ route('app.portal.sessions', ['category'=>'steam','date'=>$date->toDateString()]) }}" class="min-h-11 flex items-center text-sm font-semibold member-text-accent">View slots →</a>
                        @endif
                    </div>
                    @if($category === 'steam')
                        <p class="text-xs member-text-muted">Select an available reservation window. Cancel at least {{ $steamClass->cancellation_hours }} hours before start.</p>
                        @foreach($steamSlots->groupBy(fn ($slot)=>substr($slot->start_time,0,2)<12?'Morning':'Evening') as $period=>$periodSlots)
                            <h4 class="text-sm font-semibold">{{ $period }}</h4>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach($periodSlots as $slot)
                                    @php
                                        $slotClass = $slot->gymClass;
                                        $slotBooking = $mine->get($slot->id);
                                        $slotLeft = max(0, $slotClass->capacity - $slot->reserved_count);
                                        $slotStarted = $date->copy()->setTimeFromTimeString($slot->start_time)->lte($now);
                                        $slotReason = $steamRestrictions->get($slot->id);
                                        $slotBooked = $slotBooking && $slotBooking->status === 'BOOKED';
                                        $slotStatus = $slotBooked ? 'Booked' : ($slotBooking && $slotBooking->status !== 'CANCELLED' ? ucfirst(strtolower(str_replace('_',' ',$slotBooking->status))) : ($slotStarted ? 'Session started' : (!$slotLeft ? 'Fully booked' : ($slotReason ?? (!$membershipEnd || $date->toDateString()>$membershipEnd ? 'Membership not valid' : ((float)$slotClass->fee>0 ? 'Contact front desk' : null))))));
                                    @endphp
                                    <article class="rounded-lg border member-border-line member-bg-raised p-2.5 space-y-2">
                                        <h5 class="text-sm font-semibold">{{ $date->copy()->setTimeFromTimeString($slot->start_time)->format('g:i A') }} – {{ $date->copy()->setTimeFromTimeString($slot->end_time)->format('g:i A') }}</h5>
                                        <p class="text-xs member-text-muted">{{ ($slot->steam_access && $slot->steam_access !== 'all') ? ucfirst($slot->steam_access).' only' : 'All members' }}</p>
                                        <p class="text-xs {{ $slotStatus ? 'member-text-muted' : 'member-text-accent' }}">{{ $slotStatus ?? $slotLeft.' spots available' }}</p>
                                        @if($slotBooked)
                                            <a href="{{ route('app.portal.sessions',['view'=>'bookings']) }}" class="min-h-11 flex items-center justify-center text-xs font-semibold member-text-accent">My Booking</a>
                                        @elseif(!$slotStatus)
                                            <form method="POST" action="{{ route('app.portal.sessions.store',$slot->id) }}" onsubmit="return confirm('Confirm this Steam reservation?')">
                                                @csrf
                                                <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                                                <input type="hidden" name="category" value="steam">
                                                <button type="submit" class="min-h-11 w-full rounded-lg member-bg-brand member-text-on-brand text-sm font-semibold">Reserve</button>
                                            </form>
                                        @endif
                                    </article>
                                @endforeach
                            </div>
                        @endforeach
                    @endif
                </section>
            @endif
            <div class="space-y-3">
            @php $ordinarySchedules = $schedules->reject(fn ($schedule)=>strtolower($schedule->gymClass->class_type)==='steam'); @endphp
            @forelse($ordinarySchedules as $schedule)
                @php
                    $class=$schedule->gymClass;
                    $booking=$mine->get($schedule->id);
                    $left=max(0,$class->capacity-$schedule->reserved_count);
                    $started=$date->copy()->setTimeFromTimeString($schedule->start_time)->lte($now);
                    $steam=strtolower($class->class_type)==='steam';
                @endphp
                <article class="rounded-xl border member-border-line member-bg-surface p-3 space-y-3">
                    <div class="flex items-start gap-3">
                        @if($class->thumbnail_path)
                            <img src="{{ asset('storage/'.$class->thumbnail_path) }}" alt="" loading="lazy" class="h-16 w-16 rounded-lg object-cover shrink-0">
                        @else
                            <div class="h-16 w-16 shrink-0 rounded-lg member-bg-raised member-text-accent flex items-center justify-center">
                                <svg aria-hidden="true" class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18m-9 3v4l2 1"/></svg>
                            </div>
                        @endif
                        <div class="min-w-0 flex-1 space-y-1">
                            <h3 class="text-base font-semibold break-words">{{ $class->name }}</h3>
                            <p class="text-xs member-text-muted">{{ $date->copy()->setTimeFromTimeString($schedule->start_time)->format('g:i A') }} – {{ $date->copy()->setTimeFromTimeString($schedule->end_time)->format('g:i A') }}</p>
                            <p class="text-xs {{ $left && !$started ? 'member-text-accent' : 'member-text-muted' }}">{{ $booking && $booking->status==='BOOKED' ? 'Booked' : ($started ? 'Session started' : ($left ? $left.($steam?' slots available':' seats available') : 'Fully booked')) }}</p>
                        </div>
                        <span class="text-xs member-text-muted text-right shrink-0">{{ (float)$class->fee>0 ? 'Paid' : 'Included' }}</span>
                    </div>
                    <details class="rounded-lg member-bg-raised px-3">
                        <summary class="cursor-pointer min-h-11 py-3 text-sm font-medium member-text-fg">Session details</summary>
                        <div class="pb-3 space-y-2 text-sm member-text-muted">
                            <p>{{ $steam?'Recovery':$class->class_type }}</p>
                            @if($coach=$schedule->trainer ?? $class->instructor)<p>Coach: {{ $coach->full_name }}</p>@endif
                            @if($class->room_location)<p>{{ $class->room_location }}</p>@endif
                            @if($class->description)<p class="whitespace-pre-line break-words">{{ $class->description }}</p>@endif
                            <p>{{ (float)$class->fee>0 ? 'Paid session · Contact front desk' : 'No additional fee' }}</p>
                        </div>
                    </details>
                    <p class="text-xs member-text-muted">Cancel at least {{ $class->cancellation_hours }} hours before start.</p>
                    @if($booking && $booking->status==='BOOKED')
                        <a href="{{ route('app.portal.sessions',['view'=>'bookings']) }}" class="flex min-h-11 items-center justify-center rounded-lg border member-border-line member-text-accent text-sm font-semibold">Booked · My Bookings</a>
                    @elseif($booking && $booking->status!=='CANCELLED')
                        <p class="text-sm member-text-muted">{{ ucfirst(strtolower(str_replace('_',' ',$booking->status))) }}</p>
                    @elseif($started || !$left || !$membershipEnd || $date->toDateString()>$membershipEnd || (float)$class->fee>0)
                        <p class="rounded-lg member-bg-raised p-3 text-center text-sm member-text-muted">{{ $started?'Session started':(!$left?'Fully booked':(!$membershipEnd || $date->toDateString()>$membershipEnd?'Membership not valid on this date':'Contact front desk to book')) }}</p>
                    @else
                        <form method="POST" action="{{ route('app.portal.sessions.store',$schedule->id) }}">@csrf<input type="hidden" name="date" value="{{ $date->toDateString() }}"><button class="min-h-11 w-full rounded-lg member-bg-brand text-sm font-semibold member-text-on-brand">{{ $steam?'Reserve Slot':'Enroll Now' }}</button></form>
                    @endif
                </article>
            @empty
                @if($steamSlots->isEmpty())
                <div class="rounded-xl border member-border-line member-bg-surface p-5 text-center space-y-2">
                    <p class="text-sm member-text-muted">No sessions scheduled for this selection.</p>
                    @if($category!=='all')
                        <a href="{{ route('app.portal.sessions',['date'=>$date->toDateString()]) }}" class="min-h-11 inline-flex items-center text-sm font-semibold member-text-accent">View all activities</a>
                    @elseif($date->lt($today->copy()->addDays(13)))
                        <a href="{{ route('app.portal.sessions',['date'=>$date->copy()->addDay()->toDateString()]) }}" class="min-h-11 inline-flex items-center text-sm font-semibold member-text-accent">Check next day →</a>
                    @endif
                </div>
                @endif
            @endforelse
            </div>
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
