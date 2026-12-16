<x-app-layout header="Steam Room Slots">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <a href="{{ route('app.classes.index') }}" class="text-xs font-semibold text-accent hover:underline">← Back to Classes</a>
                <h2 class="text-xl sm:text-2xl font-semibold text-fg dark:text-white tracking-tight mt-1">Steam Room Slots (Armour)</h2>
                <p class="text-xs text-fg-muted mt-0.5">
                    Sunday: <span class="text-pink-400 font-semibold">Female Only</span> ·
                    Wednesday &amp; Friday: <span class="text-sky-400 font-semibold">Male Only</span> ·
                    Morning 8 AM–12 PM &amp; Evening 5 PM–10 PM (1 booking/day/member)
                </p>
            </div>
            <form action="{{ route('app.steam.settings') }}" method="POST" class="flex items-center gap-2 bg-surface border border-line rounded-xl px-3 py-2">
                @csrf
                <label class="text-xs font-semibold text-fg-muted">Max per hour:</label>
                <input type="number" name="steam_slot_capacity" min="1" max="20" value="{{ $slotCapacity }}"
                       class="w-16 px-2 py-1 rounded-lg bg-raised border border-line text-xs text-fg dark:text-white tabular-nums">
                <button type="submit" class="px-3 py-1 rounded-lg bg-accent text-accent-on text-xs font-semibold cursor-pointer">Save</button>
            </form>
        </div>

        @if(session('success'))
            <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-xs font-medium">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-400 text-xs font-medium">{{ $errors->first() }}</div>
        @endif

        <div class="flex flex-wrap items-center gap-2">
            @foreach($upcomingDays as $d)
                <a href="{{ route('app.steam.index', ['date' => $d['date']]) }}"
                   class="px-3 py-2 rounded-xl border text-xs font-semibold transition-colors {{ $d['date'] === $selectedDateStr ? 'bg-accent text-accent-on border-accent' : 'bg-surface text-fg-muted border-line hover:text-fg' }}">
                    {{ $d['label'] }} · {{ ucfirst($d['allowed_gender']) }}
                </a>
            @endforeach
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($slots as $slot)
                @php $slotBookings = $bookings->get($slot['hour'], collect()); @endphp
                <div class="p-4 rounded-xl bg-surface border border-line space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <span class="text-[11px] uppercase tracking-wider text-fg-muted">{{ $slot['session'] }}</span>
                            <h3 class="text-sm font-semibold text-fg dark:text-white">{{ $slot['label'] }}</h3>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $slot['spots_left'] === 0 ? 'bg-rose-500/15 text-rose-400 border-rose-500/30' : 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30' }}">
                            {{ $slot['booked_count'] }}/{{ $slot['capacity'] }}
                        </span>
                    </div>

                    <div class="space-y-2 border-t border-line pt-2.5">
                        @forelse($slotBookings as $b)
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0">
                                    <span class="font-semibold text-fg dark:text-white truncate block">{{ $b->member?->full_name ?? 'Member' }}</span>
                                    <span class="text-[11px] text-fg-muted">{{ $b->member?->member_code }} · {{ $b->member?->phone }}</span>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    @if($b->status === 'BOOKED')
                                        <form action="{{ route('app.steam.status', $b->id) }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="status" value="ATTENDED">
                                            <button type="submit" class="px-2 py-1 rounded-lg bg-emerald-500/15 text-emerald-400 text-[11px] font-semibold cursor-pointer">Done</button>
                                        </form>
                                        <form action="{{ route('app.steam.status', $b->id) }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="status" value="CANCELLED">
                                            <button type="submit" class="px-2 py-1 rounded-lg bg-rose-500/15 text-rose-400 text-[11px] font-semibold cursor-pointer">Cancel</button>
                                        </form>
                                    @else
                                        <span class="text-[11px] font-semibold text-emerald-400">Attended ✓</span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-fg-muted">No bookings for this hour.</p>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
