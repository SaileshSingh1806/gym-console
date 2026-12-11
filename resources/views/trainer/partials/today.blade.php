            <div x-show="tab === 'today'" x-cloak class="space-y-4">
                
                <!-- 1. Coach Daily Briefing & Progress Card -->
                <div class="p-4 sm:p-5 rounded-[10px] trainer-bg-surface trainer-text-fg border trainer-border-line relative overflow-hidden">
                    
                    <div class="relative z-10 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <span class="text-xs sm:text-xs font-semibold   trainer-text-accent block">
                                    {{ \Carbon\Carbon::now()->format('l, d F') }}
                                </span>
                                <h2 class="text-lg sm:text-xl font-semibold trainer-text-fg mt-0.5 truncate">
                                    @php
                                        $hour = (int) now()->format('H');
                                        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
                                        $firstName = explode(' ', trim($trainer?->full_name ?? $user->name))[0];
                                    @endphp
                                    {{ $greeting }}, {{ $firstName }}
                                </h2>
                            </div>
                            <div class="text-right">
                                <span class="text-xl sm:text-2xl font-semibold trainer-text-accent font-mono leading-none block">{{ $todayCompletedCount }}/{{ $todayCount }}</span>
                                <span class="text-xs trainer-text-muted">Sessions done</span>
                            </div>
                        </div>

                        <!-- Progress Bar -->
                        @php
                            $todayPct = $todayCount > 0 ? min(100, round(($todayCompletedCount / $todayCount) * 100)) : 0;
                        @endphp
                        <div class="w-full h-1.5 rounded-full trainer-bg-canvas border trainer-border-line overflow-hidden">
                            <div class="h-full rounded-full trainer-bg-brand transition-all duration-500" style="width: {{ $todayPct }}%"></div>
                        </div>

                        <!-- 4 Daily Metric Chips -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-3 border-t trainer-border-line text-left">
                            <div class="p-3 rounded-[10px] trainer-bg-raised border trainer-border-line">
                                <span class="text-xs trainer-text-muted block truncate">Completed</span>
                                <span class="text-xl font-semibold text-emerald-400 mt-1 block tabular-nums">{{ $todayCompletedCount }}</span>
                            </div>
                            <div class="p-3 rounded-[10px] trainer-bg-raised border trainer-border-line">
                                <span class="text-xs trainer-text-muted block truncate">Booked</span>
                                <span class="text-xl mt-1 block tabular-nums {{ $todayScheduledCount > 0 ? 'text-emerald-300 font-semibold' : 'text-emerald-400 font-semibold' }}">{{ $todayScheduledCount }}</span>
                            </div>
                            <div class="p-3 rounded-[10px] trainer-bg-raised border trainer-border-line">
                                <span class="text-xs trainer-text-muted block truncate">Pending</span>
                                <span class="text-xl font-semibold mt-1 block tabular-nums {{ $pendingCount > 0 ? 'trainer-text-accent ' : 'trainer-text-muted' }}">{{ $pendingCount }}</span>
                            </div>
                            <div class="p-3 rounded-[10px] trainer-bg-raised border trainer-border-line">
                                <span class="text-xs trainer-text-muted block truncate">Rating</span>
                                <span class="text-xl font-semibold trainer-text-fg mt-1 block tabular-nums">{{ $totalRatingsCount ? '★ ' . $averageRating : 'Not rated' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. Primary Action Strip: Log Session & Book Future Slot -->
                <div class="grid grid-cols-2 gap-2.5">
                    <button type="button" 
                            @click="openLogger()" 
                            class="min-h-11 py-3.5 px-3 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand  trainer-text-on-brand font-semibold text-xs sm:text-sm   transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5 trainer-text-fg shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        <span class="truncate">Log PT &amp; QR</span>
                    </button>
                    <button type="button" 
                            @click="openScheduleModal()" 
                            class="min-h-11 py-3.5 px-3 rounded-[10px] trainer-bg-surface hover:trainer-bg-raised-80  trainer-text-accent border trainer-border-brand-40 font-semibold text-xs sm:text-sm  transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                        <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg></span>
                        <span class="truncate">Book Slot</span>
                    </button>
                </div>

                <!-- Upcoming Scheduled Slots (Today & Future) -->
                @if(isset($upcomingScheduledSessions) && $upcomingScheduledSessions->isNotEmpty())
                    <div class="p-3.5 rounded-[10px] trainer-bg-surface border trainer-border-line space-y-2.5">
                        <div class="flex items-center justify-between text-xs font-semibold trainer-text-accent">
                            <span class="flex items-center gap-1.5">
                                <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg></span>
                                <span>Upcoming Booked Slots ({{ $upcomingScheduledSessions->count() }})</span>
                            </span>
                            <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'scheduled']) }}" class="text-xs trainer-text-muted hover:trainer-text-accent font-semibold">View all &rarr;</a>
                        </div>
                        <div class="space-y-2">
                            @foreach($upcomingScheduledSessions->take(4) as $upSlot)
                                <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <h4 class="font-semibold text-xs trainer-text-fg truncate">{{ $upSlot->member?->full_name }}</h4>
                                            <span class="px-1.5 py-0.5 rounded trainer-bg-brand-15 trainer-text-accent border trainer-border-brand-25 text-xs font-semibold">
                                                {{ $upSlot->session_date->isToday() ? 'Today' : ($upSlot->session_date->isTomorrow() ? 'Tomorrow' : $upSlot->session_date->format('d M')) }}
                                            </span>
                                        </div>
                                        <p class="text-xs trainer-text-muted mt-0.5 truncate">
                                            {{ \Carbon\Carbon::parse($upSlot->start_time)->format('g:i A') }} &bull; {{ $upSlot->duration_minutes }}m &bull; {{ $upSlot->focus_area ?? 'PT Workout' }}
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button"
                                                @click="openLogger({{ $upSlot->member_id }}, {{ $upSlot->member_pt_package_id }})"
                                                class="px-2.5 py-1 rounded-lg trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs cursor-pointer transition-all">
                                            Start
                                        </button>
                                        <button type="button"
                                                @click="cancelScheduledSession({{ $upSlot->id }})"
                                                title="Cancel Slot"
                                                class="p-1 rounded-lg trainer-text-muted hover:text-rose-400 hover:bg-rose-500/10 transition-colors cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- PT Package Renewal Alert Banner (Client Retention Booster) -->
                @if(isset($renewalAlerts) && $renewalAlerts->isNotEmpty())
                    <div class="p-3.5 rounded-[10px] bg-amber-500/10 border border-amber-500/30 space-y-2">
                        <div class="flex items-center justify-between text-xs font-semibold text-amber-500">
                            <span class="flex items-center gap-1.5">
                                <span class="text-sm">⚠️</span>
                                <span>PT Renewal Due ({{ $renewalAlerts->count() }})</span>
                            </span>
                            <span class="text-xs trainer-text-muted font-normal">&le; 2 sessions left</span>
                        </div>
                        <div class="space-y-1.5">
                            @foreach($renewalAlerts as $alertMember)
                                @php
                                    $alertPkg = $alertMember->memberPtPackages->first();
                                    $rem = $alertPkg?->remaining_sessions ?? 0;
                                    $cleanPhone = preg_replace('/[^0-9]/', '', (string)$alertMember->phone);
                                    $waMsg = urlencode("Hi {$alertMember->first_name}, you have only {$rem} PT session(s) left in your package. Please connect with the front desk to renew your package so we keep your training streak uninterrupted!");
                                @endphp
                                <div class="p-2.5 rounded-[10px] trainer-bg-surface border border-amber-500/20  flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <h4 class="font-semibold text-xs trainer-text-fg truncate">{{ $alertMember->full_name }}</h4>
                                        <span class="text-xs text-amber-500 font-semibold block">
                                            {{ $rem == 0 ? 'Exhausted (0 sessions left)' : "{$rem} session(s) remaining" }}
                                        </span>
                                    </div>
                                    @if(!empty($cleanPhone))
                                        <a href="https://wa.me/{{ $cleanPhone }}?text={{ $waMsg }}" 
                                           target="_blank"
                                           class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 trainer-text-fg font-semibold text-xs flex items-center gap-1  transition-all shrink-0">
                                            <span>Remind</span>
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- 3. Pending Confirmation Alert Card (If any awaiting member scan) -->
                @if($pendingSessions->isNotEmpty())
                    <div class="p-3.5 rounded-[10px] bg-amber-500/10 border border-amber-500/30 space-y-2.5">
                        <div class="flex items-center justify-between text-xs font-semibold trainer-text-accent">
                            <span class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                                <span>Awaiting Member Scan ({{ $pendingSessions->count() }})</span>
                            </span>
                            <span class="text-xs trainer-text-muted">Auto-expires in 30m</span>
                        </div>

                        <div class="space-y-2">
                            @foreach($pendingSessions as $pending)
                                <div class="p-3 rounded-[10px] trainer-bg-surface border border-amber-500/20  flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <h4 class="font-semibold trainer-text-fg text-xs truncate">{{ $pending->member?->full_name }}</h4>
                                            <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-amber-500/15 trainer-text-accent">Pending</span>
                                        </div>
                                        <p class="text-xs trainer-text-muted truncate mt-0.5">
                                            {{ $pending->memberPtPackage?->package_name }} &bull; {{ $pending->duration_minutes }}m &bull; Logged {{ $pending->created_at?->diffForHumans() }}
                                        </p>
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button" 
                                                @click="showExistingQr({{ $pending->id }}, '{{ $pending->confirmation_token }}', '{{ route('pt-session.confirm', ['token' => $pending->confirmation_token]) }}', '{{ addslashes($pending->member?->full_name ?? '') }}', '{{ addslashes($pending->memberPtPackage?->package_name ?? '') }}', {{ $pending->duration_minutes }}, '{{ $pending->otp_code }}', 'PENDING')"
                                                class="px-3 py-1.5 rounded-lg trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs  transition-all flex items-center gap-1 cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                                            <span>Show QR</span>
                                        </button>
                                        <button type="button" @click="cancelSession({{ $pending->id }})" title="Cancel session" class="p-1.5 rounded-lg trainer-text-muted hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition-colors cursor-pointer">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- 4. Quick-Start 1-Tap Client Strip ("Quick Train Client") -->
                @if($assignedMembers->isNotEmpty())
                    <div class="space-y-2">
                        <div class="flex items-center justify-between text-xs font-semibold trainer-text-muted">
                            <span>Quick Train Client</span>
                            <button type="button" @click="setTab('members')" class="trainer-text-accent font-semibold hover:underline">
                                View all ({{ $assignedCount }})
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            @foreach($assignedMembers->take(4) as $m)
                                @php
                                    $pkg = $m->memberPtPackages->first();
                                    $hasRem = $pkg && $pkg->remaining_sessions > 0;
                                @endphp
                                <div class="p-3 rounded-[10px] trainer-bg-surface border trainer-border-line  flex items-center justify-between gap-2.5">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-9 h-9 rounded-lg trainer-bg-canvas trainer-text-muted font-semibold text-xs flex items-center justify-center shrink-0 border trainer-border-line">
                                            {{ $initialsOf($m->first_name, $m->last_name ?? '') }}
                                        </div>
                                        <div class="min-w-0">
                                            <h4 class="font-semibold trainer-text-fg text-xs truncate">{{ $m->full_name }}</h4>
                                            <span class="text-xs trainer-text-accent font-semibold block truncate">
                                                @if($hasRem)
                                                    {{ $pkg->remaining_sessions }} sessions left
                                                @else
                                                    No sessions left
                                                @endif
                                            </span>
                                        </div>
                                    </div>

                                    @if($hasRem)
                                        <button type="button" 
                                                @click="openLogger({{ $m->id }}, {{ $pkg->id }})" 
                                                class="px-2.5 py-1.5 rounded-lg trainer-bg-brand-15 hover:trainer-bg-brand hover:trainer-text-on-brand trainer-text-accent font-semibold text-xs border border-amber-500/20 transition-all shrink-0 cursor-pointer flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                            <span>Train</span>
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- 5. Today's Appointment Schedule / Timeline -->
                <div class="space-y-2 pt-1">
                    <div class="flex items-center justify-between text-xs font-semibold trainer-text-muted">
                        <span>Today's Appointments &bull; {{ \Carbon\Carbon::today()->format('d M') }}</span>
                        <span class="text-xs font-normal trainer-text-muted">{{ $todaySessions->count() }} booked</span>
                    </div>

                    <div class="space-y-2">
                        @forelse($todaySessions as $session)
                            @php
                                $isDone = in_array($session->status, ['CONFIRMED', 'COMPLETED']);
                                $isScheduled = $session->status === 'SCHEDULED';
                            @endphp
                            <div class="p-3.5 rounded-[10px] trainer-bg-surface border {{ $isScheduled ? 'border-amber-500/40 bg-amber-500/5' : 'trainer-border-line' }}  flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-12 text-center shrink-0">
                                        <span class="text-xs font-semibold {{ $isScheduled ? 'text-amber-500' : 'trainer-text-muted' }} block">
                                            {{ \Carbon\Carbon::parse($session->start_time)->format('g:i') }}
                                        </span>
                                        <span class="text-xs   trainer-text-muted font-semibold block">
                                            {{ \Carbon\Carbon::parse($session->start_time)->format('A') }}
                                        </span>
                                    </div>

                                    <div class="w-px h-8 trainer-bg-raised shrink-0"></div>

                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <h4 class="font-semibold trainer-text-fg text-xs truncate">{{ $session->member?->full_name }}</h4>
                                            @if($isDone)
                                                <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">Done</span>
                                            @elseif($isScheduled)
                                                <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-sky-500/10 text-sky-600 dark:text-sky-400 border border-sky-500/20">Up Next</span>
                                            @endif
                                        </div>
                                        <p class="text-xs trainer-text-muted truncate mt-0.5">
                                            {{ $session->duration_minutes }}m &bull; {{ $session->focus_area ?? 'PT Workout' }}
                                        </p>
                                    </div>
                                </div>

                                <div class="shrink-0 text-right">
                                    @if($isScheduled)
                                        <button type="button" 
                                                @click="openLogger({{ $session->member_id }}, {{ $session->member_pt_package_id }})" 
                                                class="px-3 py-1.5 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer">
                                            Start PT
                                        </button>
                                    @else
                                        <span class="text-xs text-emerald-600 dark:text-emerald-400 font-semibold flex items-center gap-1">
                                            <span>✓</span>
                                            <span>{{ $session->completed_at?->format('g:i A') ?? 'Finished' }}</span>
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="p-6 text-center trainer-bg-surface border border-dashed trainer-border-line rounded-[10px] trainer-text-muted space-y-1.5">
                                <span class="text-lg"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                                <h4 class="text-xs font-semibold trainer-text-muted">No scheduled appointments for today</h4>
                                <p class="text-xs trainer-text-muted max-w-xs mx-auto">
                                    Tap <strong>Train</strong> on any client above or <strong>Log PT Session</strong> whenever a client arrives at the gym.
                                </p>
                            </div>
                        @endforelse
                    </div>
                </div>

            </div>

