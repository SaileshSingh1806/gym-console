<x-app-layout header="Steam Room">
    <div class="member-portal mx-auto max-w-2xl space-y-4 pb-24 member-text-fg">
        <h1 class="text-2xl font-semibold">Train</h1>
        <nav class="grid grid-cols-3 gap-1 rounded-xl member-bg-surface border member-border-line p-1">
            <a href="{{ route('app.portal',['tab'=>'workouts']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Workout</a>
            <a href="{{ route('app.portal',['tab'=>'diets']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Diet</a>
            <a href="{{ route('app.portal.sessions') }}" aria-current="page" class="min-h-11 flex items-center justify-center rounded-lg member-bg-raised member-text-accent">Classes</a>
        </nav>
        <h2 class="text-xl font-semibold">Classes</h2>
        <nav class="grid grid-cols-3 gap-1 rounded-xl border member-border-line member-bg-surface p-1">
            <a href="{{ route('app.portal.sessions',['view'=>'discover']) }}" class="rounded-lg p-3 text-center text-sm font-semibold member-text-muted">Schedule</a>
            <a href="{{ route('app.portal.sessions',['view'=>'bookings']) }}" class="rounded-lg p-3 text-center text-sm font-semibold member-text-muted">My Bookings</a>
            <a href="{{ route('app.portal.steam.index') }}" aria-current="page" class="rounded-lg p-3 text-center text-sm font-semibold member-bg-brand member-text-on-brand">Steam Room</a>
        </nav>
        <p class="text-sm member-text-muted">1-hour slots · Morning 8 AM – 12 PM &amp; Evening 5 PM – 10 PM · Max 1 booking per day.</p>

        <div class="rounded-xl border member-border-line member-bg-surface p-3.5 text-xs member-text-muted space-y-1">
            <div><strong class="member-text-fg">Schedule:</strong> Sunday — <span class="text-pink-400 font-semibold">Female Only</span> · Wednesday &amp; Friday — <span class="text-sky-400 font-semibold">Male Only</span></div>
            @if(!$memberGender)
                <div class="text-amber-400 font-medium">Your profile gender is not set. Ask reception to update it before booking.</div>
            @endif
        </div>

        @if(session('success'))
            <p role="status" class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ session('success') }}</p>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-lg border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-300">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <!-- Upcoming Steam Days -->
        <div class="flex gap-2 overflow-x-auto pb-2" aria-label="Choose Steam day">
            @foreach($upcomingDays as $d)
                @php
                    $isSelected = $d['date'] === $selectedDateStr;
                    $genderBadge = $d['allowed_gender'] === 'female' ? 'Female' : 'Male';
                @endphp
                <a href="{{ route('app.portal.steam.index', ['date' => $d['date']]) }}"
                   class="min-w-[96px] rounded-xl border member-border-line p-3 text-center transition-colors {{ $isSelected ? 'member-bg-brand member-text-on-brand' : 'member-bg-surface member-text-muted' }}">
                    <span class="block text-[11px] font-medium">{{ $d['day_name'] }}</span>
                    <span class="block font-semibold text-sm mt-0.5">{{ \Carbon\Carbon::parse($d['date'])->format('d M') }}</span>
                    <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $isSelected ? 'bg-black/20' : ($d['allowed_gender'] === 'female' ? 'bg-pink-500/15 text-pink-300' : 'bg-sky-500/15 text-sky-300') }}">{{ $genderBadge }}</span>
                </a>
            @endforeach
        </div>

        @php
            $dayGenderMismatch = $allowedGender && $memberGender && $allowedGender !== $memberGender;
        @endphp

        @if($dayGenderMismatch)
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-300">
                {{ $selectedDate->format('l, d M') }} Steam slots are reserved for <strong>{{ ucfirst($allowedGender) }}</strong> members only. Please select a {{ ucfirst($memberGender) }} day above.
            </div>
        @endif

        <!-- Morning & Evening Slots -->
        @foreach(['Morning' => 'Morning (08:00 AM – 12:00 PM)', 'Evening' => 'Evening (05:00 PM – 10:00 PM)'] as $sessionKey => $sessionTitle)
            <section class="space-y-2.5">
                <h2 class="text-sm font-semibold member-text-muted uppercase tracking-wider">{{ $sessionTitle }}</h2>
                <div class="space-y-2">
                    @foreach(collect($slots)->where('session', $sessionKey) as $slot)
                        <div class="rounded-xl border member-border-line member-bg-surface p-3.5 flex items-center justify-between gap-3">
                            <div>
                                <div class="font-semibold text-sm member-text-fg">{{ $slot['label'] }}</div>
                                <div class="text-xs member-text-muted mt-0.5">
                                    @if($slot['is_past'])
                                        Slot ended
                                    @elseif($slot['spots_left'] === 0)
                                        <span class="text-rose-400 font-semibold">Full ({{ $slot['booked_count'] }}/{{ $slot['capacity'] }})</span>
                                    @else
                                        <span class="text-emerald-400 font-semibold">{{ $slot['spots_left'] }} of {{ $slot['capacity'] }} spots left</span>
                                    @endif
                                </div>
                            </div>

                            <div class="shrink-0">
                                @if($slot['is_mine'])
                                    <div class="flex items-center gap-2">
                                        <span class="px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 text-xs font-semibold">Booked ✓</span>
                                        @if(!$slot['is_past'])
                                            <form action="{{ route('app.portal.steam.cancel', $slot['my_booking_id']) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="px-3 py-1.5 rounded-lg border border-rose-500/30 text-rose-400 text-xs font-semibold cursor-pointer">Cancel</button>
                                            </form>
                                        @endif
                                    </div>
                                @elseif($myDayBooking)
                                    <span class="text-xs member-text-muted">1/day limit</span>
                                @elseif($slot['is_past'] || $slot['spots_left'] === 0 || $dayGenderMismatch || !$memberGender)
                                    <button type="button" disabled class="px-3.5 py-2 rounded-lg border member-border-line member-text-muted text-xs font-semibold opacity-50 cursor-not-allowed">
                                        {{ $slot['is_past'] ? 'Closed' : ($slot['spots_left'] === 0 ? 'Full' : 'Unavailable') }}
                                    </button>
                                @else
                                    <form action="{{ route('app.portal.steam.book') }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="booking_date" value="{{ $selectedDateStr }}">
                                        <input type="hidden" name="slot_hour" value="{{ $slot['hour'] }}">
                                        <button type="submit" class="px-4 py-2 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold cursor-pointer">Book Slot</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        @if($myUpcomingBookings->isNotEmpty())
            <section class="rounded-xl border member-border-line member-bg-surface p-4 space-y-2.5">
                <h2 class="text-sm font-semibold member-text-fg">My Upcoming Steam Bookings</h2>
                @foreach($myUpcomingBookings as $b)
                    <div class="flex items-center justify-between gap-2 text-xs border-t member-border-line pt-2.5">
                        <div>
                            <span class="font-semibold member-text-fg">{{ $b->booking_date->format('D, d M Y') }}</span>
                            <span class="member-text-muted ml-1">· {{ \App\Services\SteamBookingService::slots()[$b->slot_hour]['label'] ?? '' }}</span>
                        </div>
                        @if($b->status === 'BOOKED')
                            <form action="{{ route('app.portal.steam.cancel', $b->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="text-rose-400 font-semibold cursor-pointer">Cancel</button>
                            </form>
                        @else
                            <span class="text-emerald-400 font-semibold">{{ $b->status }}</span>
                        @endif
                    </div>
                @endforeach
            </section>
        @endif
    </div>
</x-app-layout>
