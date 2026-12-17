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
                            @php
                                $accessRules = $steamSlots->map(fn ($slot) => $slot->steam_access ?? 'all')->unique();
                                $steamAccessLabel = $accessRules->count() === 1 && $accessRules->first() !== 'all' ? ucfirst($accessRules->first()).' only' : null;
                                $slotWindows = $steamSlots->groupBy(fn ($slot) => substr($slot->start_time, 0, 2) < 12 ? 'Morning' : 'Evening');
                            @endphp
                            <p class="text-xs member-text-muted">Hourly slots · {{ $slotWindows->keys()->implode(' & ') }}</p>
                            @if($steamAccessLabel)<p class="text-xs member-text-accent">{{ $steamAccessLabel }}</p>@endif
                        </div>
                        @if(!$showSteamSlots)
                            <a href="{{ route('app.portal.sessions', ['category'=>'steam','date'=>$date->toDateString()]) }}" class="min-h-11 shrink-0 flex items-center rounded-lg px-2.5 member-bg-brand member-text-on-brand text-xs font-semibold">View Slots</a>
                        @endif
                    </div>
                    @if($showSteamSlots)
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
                                        $slotCompleted = $date->copy()->setTimeFromTimeString($slot->end_time)->lte($now);
                                        $slotReason = $steamRestrictions->get($slot->id);
                                        $slotBooked = $slotBooking && $slotBooking->status === 'BOOKED';
                                        $slotStatus = $slotBooked ? 'Booked' : null;
                                        if (!$slotBooked && $slotBooking && $slotBooking->status !== 'CANCELLED') {
                                            $slotStatus = ucfirst(strtolower(str_replace('_', ' ', $slotBooking->status)));
                                        } elseif ($slotCompleted) {
                                            $slotStatus = 'Session completed';
                                        } elseif ($slotStarted) {
                                            $slotStatus = 'Session started';
                                        } elseif (!$slotBooked && !$slotLeft) {
                                            $slotStatus = 'Fully booked';
                                        } elseif (!$slotBooked && $slotReason) {
                                            $slotStatus = $slotReason;
                                        } elseif (!$slotBooked && (!$membershipEnd || $date->toDateString()>$membershipEnd)) {
                                            $slotStatus = 'Membership not valid';
                                        } elseif (!$slotBooked && (float) $slotClass->fee > 0) {
                                            $slotStatus = 'Contact front desk';
                                        }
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
            @php $ordinarySchedules = $schedules->reject(fn ($schedule) => strtolower($schedule->gymClass->class_type) === 'steam'); @endphp
            @foreach($ordinarySchedules as $schedule)
                @php
                    $class = $schedule->gymClass;
                    $booking = $mine->get($schedule->id);
                    $left = max(0, $class->capacity - $schedule->reserved_count);
                    $started = $date->copy()->setTimeFromTimeString($schedule->start_time)->lte($now);
                    $completed = $date->copy()->setTimeFromTimeString($schedule->end_time)->lte($now);
                    $booked = $booking && $booking->status === 'BOOKED';
                    $status = $booked ? 'Booked' : null;
                    if (!$booked && $booking && $booking->status !== 'CANCELLED') {
                        $status = ucfirst(strtolower(str_replace('_', ' ', $booking->status)));
                    } elseif ($completed) {
                        $status = 'Session completed';
                    } elseif ($started) {
                        $status = 'Session started';
                    } elseif (!$booked && $schedule->steam_blocked_date?->toDateString() === $date->toDateString()) {
                        $status = 'Unavailable · Maintenance';
                    } elseif (!$booked && !$left) {
                        $status = 'Fully booked';
                    } elseif (!$booked && (!$membershipEnd || $date->toDateString() > $membershipEnd)) {
                        $status = 'Membership not valid on this date';
                    } elseif (!$booked && (float) $class->fee > 0) {
                        $status = 'Contact front desk to book';
                    }
                @endphp
                <article data-session-key="{{ $date->toDateString() }}:{{ $schedule->id }}" class="rounded-xl border member-border-line member-bg-surface p-3 space-y-2">
                    <div class="flex items-center gap-2 sm:gap-3">
                        @if($class->thumbnail_path)
                            <img src="{{ asset('storage/'.$class->thumbnail_path) }}" alt="" loading="lazy" class="h-14 w-14 shrink-0 rounded-lg object-cover">
                        @else
                            <div class="h-14 w-14 shrink-0 rounded-lg member-bg-raised member-text-accent flex items-center justify-center">
                                <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18m-9 3v4l2 1"/></svg>
                            </div>
                        @endif
                        <div class="min-w-0 flex-1 space-y-1">
                            <h3 class="text-sm font-semibold break-words">{{ $class->name }}</h3>
                            <p class="text-xs member-text-muted">{{ $date->copy()->setTimeFromTimeString($schedule->start_time)->format('g:i A') }} – {{ $date->copy()->setTimeFromTimeString($schedule->end_time)->format('g:i A') }}</p>
                            <p class="text-xs {{ !$status || ($booked && !$started) ? 'member-text-accent' : 'member-text-muted' }}">{{ $status ?? $left.' seats available' }}</p>
                        </div>
                        @if($booked)
                            <a href="{{ route('app.portal.sessions',['view'=>'bookings']) }}" class="min-h-11 shrink-0 flex items-center justify-center rounded-lg border member-border-line px-2.5 text-xs font-semibold member-text-accent">My Booking</a>
                        @elseif(!$status)
                            <form method="POST" action="{{ route('app.portal.sessions.store',$schedule->id) }}" class="shrink-0">
                                @csrf
                                <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                                <button type="submit" class="min-h-11 rounded-lg member-bg-brand member-text-on-brand px-3 text-xs font-semibold">Enroll</button>
                            </form>
                        @endif
                    </div>
                    <details class="border-t member-border-line">
                        <summary class="cursor-pointer min-h-10 py-2.5 text-xs font-medium member-text-muted">Session details & cancellation</summary>
                        <div class="pb-2 space-y-2 text-xs member-text-muted">
                            <p>{{ $class->class_type }} · {{ (float)$class->fee>0 ? 'Paid session · Contact front desk' : 'No additional fee' }}</p>
                            @if($coach = $schedule->trainer ?? $class->instructor)<p>Coach: {{ $coach->full_name }}</p>@endif
                            @if($class->room_location)<p>{{ $class->room_location }}</p>@endif
                            @if($class->description)<p class="whitespace-pre-line break-words">{{ $class->description }}</p>@endif
                            <p>Cancel at least {{ $class->cancellation_hours }} hours before start.</p>
                        </div>
                    </details>
                </article>
            @endforeach
            @if($schedules->isEmpty())
                <div class="rounded-xl border member-border-line member-bg-surface p-5 text-sm text-center member-text-muted">No sessions scheduled for this day.</div>
            @endif
