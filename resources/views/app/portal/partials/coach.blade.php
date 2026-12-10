            <div x-show="tab === 'pt'" x-cloak class="member-screen member-screen-coach space-y-4">
                <h1 class="text-2xl font-semibold member-text-fg tracking-tight">Coach</h1>
                @if($activePt)
                    @php
                        $ptUsed = (int) ($activePt->used_sessions ?? 0);
                        $ptTotal = (int) ($activePt->total_sessions ?? 1);
                        $ptRemaining = max(0, (int) ($activePt->remaining_sessions ?? ($ptTotal - $ptUsed)));
                        $ptPct = min(100, round(($ptUsed / max(1, $ptTotal)) * 100));
                        $coachName = $activePt->trainer?->full_name ?? ($member->assignedTrainer?->full_name ?? 'Personal Fitness Coach');

                        // Dynamic 100% Ratio Color System for PT Sessions (Green >= 75%, Yellow 40-74%, Red < 40%)
                        if ($ptPct >= 75) {
                            $ptBarGrad = 'from-emerald-500 via-green-400 to-teal-400';
                            $ptBarShadow = 'shadow-emerald-500/25 shadow-none';
                            $ptTextColor = 'text-emerald-400';
                        } elseif ($ptPct >= 40) {
                            $ptBarGrad = 'from-amber-500 via-yellow-400 to-amber-300';
                            $ptBarShadow = 'shadow-amber-500/25 shadow-none';
                            $ptTextColor = 'text-yellow-400';
                        } else {
                            $ptBarGrad = 'from-rose-600 via-rose-500 to-red-400';
                            $ptBarShadow = 'shadow-rose-500/25 shadow-none';
                            $ptTextColor = 'text-rose-400';
                        }
                    @endphp

                    <!-- Coach Spotlight Card -->
                    <div class="rounded-2xl member-bg-surface border member-border-brand-35 p-4 sm:p-6 shadow-none space-y-5 member-text-fg relative overflow-hidden">
                        

                        <!-- Top Row: Badge & Expiry -->
                        <div class="relative z-10 flex items-center justify-between gap-3 flex-wrap">
                            <span class="px-3 py-1 rounded-full text-xs font-semibold   member-bg-brand-15 member-text-accent border member-border-brand-30 flex items-center gap-1.5 ">
                                <span class="w-2 h-2 rounded-full member-bg-brand "></span>
                                <span>Personal Training</span>
                            </span>
                            @if($activePt->end_date)
                                <span class="text-xs member-text-muted">Package Valid till <strong class="member-text-fg">{{ $activePt->end_date->format('d M, Y') }}</strong></span>
                            @endif
                        </div>

                        <!-- Coach Profile & Remaining Sessions -->
                        <div class="relative z-10 flex items-center justify-between gap-4 pt-1 flex-wrap sm:flex-nowrap">
                            <div class="flex items-center gap-3.5 min-w-0">
                                @php
                                    $coachPhotoRaw = $activePt->trainer?->photo_path ?? ($member->assignedTrainer?->photo_path ?? null);
                                    $coachPhotoUrl = $coachPhotoRaw ? (\Illuminate\Support\Str::startsWith($coachPhotoRaw, ['https://', 'http://', '/']) ? $coachPhotoRaw : '/storage/' . ltrim($coachPhotoRaw, '/')) : null;
                                @endphp
                                <div class="relative shrink-0">
                                    <div class="relative w-14 h-14 rounded-[10px] member-bg-brand member-text-on-brand font-semibold text-xl flex items-center justify-center shadow-none border member-border-line-10 overflow-hidden">
                                        <span>{{ strtoupper(substr($coachName, 0, 1)) }}</span>
                                        @if($coachPhotoUrl)
                                            <img src="{{ $coachPhotoUrl }}" alt="{{ $coachName }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover object-top" onerror="this.remove()">
                                        @endif
                                    </div>
                                    <span class="absolute -bottom-1 -right-1 w-4 h-4 rounded-full bg-emerald-500 ring-2 member-ring-surface flex items-center justify-center text-xs text-neutral-950 font-semibold">✓</span>
                                </div>
                                <div class="min-w-0 space-y-0.5">
                                    <h3 class="text-lg sm:text-xl font-semibold member-text-fg tracking-tight break-words">{{ $coachName }}</h3>
                                    <p class="text-xs member-text-accent font-semibold">{{ $activePt->package_name ?? 'Personal Training Package' }}</p>
                                    <p class="text-xs member-text-muted">Personal trainer</p>
                                </div>
                            </div>

                            <!-- Sessions Available Dial -->
                            <div class="text-right shrink-0 p-3.5 rounded-[10px] member-bg-canvas-90 border member-border-line min-w-[120px]">
                                <div class="text-3xl sm:text-4xl font-semibold member-text-accent font-mono leading-none">{{ $ptRemaining }}</div>
                                <div class="text-xs member-text-muted font-semibold   mt-1">Sessions Available</div>
                            </div>
                        </div>

                        <!-- Progress Bar & Breakdown with 100% Ratio Zones -->
                        <div class="relative z-10 space-y-2 pt-2 border-t member-border-line">
                            <div class="relative w-full member-bg-raised rounded-full h-3.5 p-0.5 overflow-hidden border member-border-line ">
                                <!-- 100% Ratio Track Zone Marks (0-40% Red, 40-75% Yellow, 75-100% Green) -->
                                <div class="absolute inset-0 flex pointer-events-none opacity-30">
                                    <div class="w-[40%] h-full border-r border-rose-500/30 bg-rose-500/5"></div>
                                    <div class="w-[35%] h-full border-r border-amber-500/30 bg-amber-500/5"></div>
                                    <div class="w-[25%] h-full bg-emerald-500/5"></div>
                                </div>
                                <div class="relative z-10 h-full rounded-full member-bg-brand transition-all duration-500" style="width: {{ $ptPct }}%"></div>
                            </div>
                            <div class="flex items-center justify-between text-xs member-text-muted">
                                <span>Used: <strong class="member-text-fg font-mono">{{ $ptUsed }}</strong> of {{ $ptTotal }} Sessions (<span class="{{ $ptTextColor }} font-semibold font-mono">{{ $ptPct }}%</span>)</span>
                                <span class="{{ $ptTextColor }} font-semibold">{{ $ptRemaining }} Sessions Available</span>
                            </div>
                        </div>

                        <!-- Instant Session Verify Button CTA -->
                        <div class="relative z-10 pt-1">
                            @if($canConfirmPt)
                                <button type="button" 
                                        @click="startPortalScanner('code')" 
                                        class="min-h-11 w-full py-3.5 px-4 rounded-[10px] member-bg-brand hover:member-bg-brand-hover  member-text-on-brand font-semibold text-xs sm:text-sm transition-all flex items-center justify-center gap-2 shadow-none  cursor-pointer">
                                    <span>Verify session</span>
                                    <span>&rarr;</span>
                                </button>
                            @elseif($user->isMember())
                                <div class="p-3 rounded-[10px] bg-amber-500/10 border border-amber-500/25 text-xs text-amber-300 text-center">
                                    Your member login isn&rsquo;t linked yet for PT session confirmation. Ask the front desk to link or reset your portal access.
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Upcoming Scheduled PT Sessions (Booked by Coach) -->
                    @if(isset($upcomingPtSessions) && $upcomingPtSessions->isNotEmpty())
                        <div class="rounded-[10px] member-bg-surface border member-border-brand-30 p-5 sm:p-6  space-y-4">
                            <div class="flex items-center justify-between border-b member-border-line pb-3.5">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-10 h-10 rounded-[10px] member-bg-brand-15 member-text-accent flex items-center justify-center text-lg font-semibold shrink-0 border member-border-brand-30">
                                        <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg>
                                    </div>
                                    <div>
                                        <h4 class="text-base font-semibold member-text-fg">Upcoming Scheduled Sessions</h4>
                                        <p class="text-xs member-text-muted mt-0.5">PT training slots booked by your coach</p>
                                    </div>
                                </div>
                                <span class="px-2.5 py-1 rounded-[10px] text-xs font-semibold member-bg-brand-15 member-text-accent border member-border-brand-30">
                                    {{ $upcomingPtSessions->count() }} Upcoming
                                </span>
                            </div>

                            <div class="space-y-2.5">
                                @foreach($upcomingPtSessions as $upSess)
                                    <div class="p-3.5 rounded-[10px] member-bg-canvas-80 border member-border-line flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <div class="w-11 h-11 rounded-[10px] member-bg-brand-15 member-text-accent border member-border-brand-30 flex flex-col items-center justify-center shrink-0">
                                                <span class="text-xs font-semibold  leading-none">{{ $upSess->session_date->format('M') }}</span>
                                                <span class="text-sm font-semibold leading-none mt-0.5">{{ $upSess->session_date->format('d') }}</span>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span class="text-xs font-semibold member-text-fg truncate">
                                                        {{ $upSess->session_date->isToday() ? 'Today' : ($upSess->session_date->isTomorrow() ? 'Tomorrow' : $upSess->session_date->format('l, d M')) }}
                                                    </span>
                                                    <span class="px-1.5 py-0.5 rounded bg-sky-500/15 text-sky-400 border border-sky-500/30 text-xs font-semibold ">Booked</span>
                                                </div>
                                                <p class="text-xs member-text-muted mt-0.5 truncate">
                                                    {{ \Carbon\Carbon::parse($upSess->start_time)->format('h:i A') }} &bull; {{ $upSess->duration_minutes ?? 60 }} mins &bull; {{ $upSess->focus_area ?? 'PT Workout' }}
                                                </p>
                                            </div>
                                        </div>
                                        <span class="text-xs font-semibold member-text-accent shrink-0">{{ $upSess->trainer?->full_name ?? 'Coach' }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <!-- Verified PT Sessions Timeline -->
                    <div class="rounded-[10px] member-bg-surface border member-border-line p-5 sm:p-6  space-y-4">
                        <div class="flex items-center justify-between border-b member-border-line pb-3.5">
                            <div class="flex items-center gap-2.5">
                                <div class="w-10 h-10 rounded-[10px] member-bg-brand-15 member-text-accent flex items-center justify-center text-lg font-semibold shrink-0 border member-border-brand-30">
                                    <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6m-6 4h6m-6 4h4"/></svg>
                                </div>
                                <div>
                                    <h4 class="text-base font-semibold member-text-fg">Verified Sessions History</h4>
                                    <p class="text-xs member-text-muted mt-0.5">Date-wise coaching workouts logged and confirmed with your trainer</p>
                                </div>
                            </div>
                            <span class="px-2.5 py-1 rounded-[10px] text-xs font-semibold member-bg-brand-15 member-text-accent border member-border-brand-30">
                                {{ $ptSessionsHistory->count() }} {{ Str::plural('Session', $ptSessionsHistory->count()) }}
                            </span>
                        </div>

                        @if($ptSessionsHistory->isNotEmpty())
                            <div class="space-y-3">
                                @foreach($ptSessionsHistory as $session)
                                    <div class="p-4 rounded-[10px] member-bg-canvas-70 border member-border-line hover:member-border-brand-40 transition-all space-y-3">
                                        <!-- Top Row: Date, Time & Verified Badge -->
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="flex items-center gap-2.5">
                                                <div class="w-10 h-10 rounded-[10px] member-bg-brand-15 member-text-accent border member-border-brand-30 flex flex-col items-center justify-center shrink-0">
                                                    <span class="text-xs font-semibold  leading-none">{{ $session->session_date ? $session->session_date->format('M') : $session->created_at->format('M') }}</span>
                                                    <span class="text-sm font-semibold leading-none mt-0.5">{{ $session->session_date ? $session->session_date->format('d') : $session->created_at->format('d') }}</span>
                                                </div>
                                                <div>
                                                    <div class="text-xs font-semibold member-text-fg">
                                                        {{ $session->session_date ? $session->session_date->format('l, d M Y') : $session->created_at->format('l, d M Y') }}
                                                    </div>
                                                    <div class="text-xs member-text-muted font-mono mt-0.5 flex items-center gap-1.5 flex-wrap">
                                                        <span>{{ $session->confirmed_at ? $session->confirmed_at->format('h:i A') : ($session->start_time ? \Carbon\Carbon::parse($session->start_time)->format('h:i A') : 'Recorded') }}</span>
                                                        <span class="member-text-muted">•</span>
                                                        <span class="px-2 py-0.5 rounded member-bg-raised member-text-muted font-sans text-xs font-medium">{{ $session->duration_minutes ?? 60 }} mins</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold  member-bg-brand-15 member-text-accent border member-border-brand-30 flex items-center gap-1 shrink-0">
                                                <span>✓</span>
                                                <span>Confirmed</span>
                                            </span>
                                        </div>

                                        <!-- Middle Row: Coach & Workout Focus -->
                                        <div class="grid grid-cols-2 gap-2 pt-2 border-t member-border-line text-xs">
                                            <div class="space-y-0.5">
                                                <span class="text-xs member-text-muted   font-semibold">Coach</span>
                                                <div class="font-semibold member-text-accent flex items-center gap-1.5 truncate">
                                                    <div class="w-4 h-4 rounded-full member-bg-brand-20 member-text-accent text-xs font-semibold flex items-center justify-center shrink-0">
                                                        {{ substr($session->trainer?->first_name ?? 'C', 0, 1) }}
                                                    </div>
                                                    <span class="truncate">{{ $session->trainer?->full_name ?? 'Assigned Coach' }}</span>
                                                </div>
                                            </div>
                                            <div class="space-y-0.5">
                                                <span class="text-xs member-text-muted   font-semibold">Focus Area</span>
                                                <div class="font-semibold member-text-muted truncate">
                                                    {{ $session->focus_area ?? 'Strength Training' }}
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Bottom Row: Package & Star Rating -->
                                        <div class="flex items-center justify-between text-xs pt-2 border-t member-border-line flex-wrap gap-2">
                                            <div class="text-xs member-text-muted truncate max-w-[200px]">
                                                <span class="member-text-muted">Plan:</span>
                                                <span class="font-semibold member-text-muted">{{ $session->memberPtPackage?->package_name ?? 'Personal Training' }}</span>
                                            </div>
                                            @if($session->rating)
                                                <div class="flex items-center gap-1 shrink-0">
                                                    <div class="flex member-text-accent text-xs">
                                                        @for($i = 1; $i <= 5; $i++)
                                                            <span>{{ $i <= $session->rating ? '★' : '☆' }}</span>
                                                        @endfor
                                                    </div>
                                                    <span class="text-xs font-semibold member-text-accent ml-0.5">{{ $session->rating }}/5</span>
                                                </div>
                                            @endif
                                        </div>

                                        <!-- Member Feedback Quote (if present) -->
                                        @if(!empty($session->member_feedback))
                                            <div class="p-2.5 rounded-[10px] member-bg-surface border member-border-line text-xs member-text-muted italic flex items-start gap-1.5">
                                                <span class="member-text-accent text-xs shrink-0">“</span>
                                                <span class="flex-1">{{ $session->member_feedback }}</span>
                                                <span class="member-text-accent text-xs shrink-0">”</span>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="py-8 text-center text-xs member-text-muted member-bg-canvas-50 rounded-[10px] space-y-2">
                                <div class="text-3xl"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="m13 2-9 12h7l-1 8 10-12h-7z"/></svg></div>
                                <p class="font-semibold member-text-fg text-sm">No PT sessions confirmed yet</p>
                                <p class="text-xs member-text-muted max-w-xs mx-auto leading-relaxed">When your coach logs a workout and you confirm via PIN or QR, your complete history will show here.</p>
                            </div>
                        @endif
                    </div>
                @else
                    <!-- No Active PT Upgrade Screen -->
                    <div class="p-8 sm:p-12 rounded-[10px] member-bg-surface border member-border-line text-center space-y-4 shadow-none">
                        <div class="w-16 h-16 rounded-[10px] member-bg-brand-15 member-text-accent flex items-center justify-center mx-auto text-3xl border member-border-brand-30 shadow-none">
                            <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9v6m3-8v10m12-10v10m3-8v6M6 12h12"/></svg>
                        </div>
                        <div class="space-y-1.5 max-w-md mx-auto">
                            <h3 class="text-2xl font-semibold member-text-fg tracking-tight">Personal Training</h3>
                            <p class="text-xs member-text-muted leading-relaxed">
                                Get dedicated coach guidance, custom workout programming, and personalized technique feedback.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 max-w-lg mx-auto pt-2 text-left">
                            <div class="p-3.5 rounded-[10px] member-bg-canvas-80 border member-border-line space-y-1">
                                <div class="text-lg"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></svg></div>
                                <div class="text-xs font-semibold member-text-fg">Custom Workouts</div>
                                <p class="text-xs member-text-muted leading-snug">Personalized progressive overload suited to your target.</p>
                            </div>
                            <div class="p-3.5 rounded-[10px] member-bg-canvas-80 border member-border-line space-y-1">
                                <div class="text-lg"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6z"/></svg></div>
                                <div class="text-xs font-semibold member-text-fg">Form Correction</div>
                                <p class="text-xs member-text-muted leading-snug">100% injury prevention with dedicated rep supervision.</p>
                            </div>
                            <div class="p-3.5 rounded-[10px] member-bg-canvas-80 border member-border-line space-y-1">
                                <div class="text-lg"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18M6 15l5-5 4 3 6-7"/></svg></div>
                                <div class="text-xs font-semibold member-text-fg">3x Faster Results</div>
                                <p class="text-xs member-text-muted leading-snug">Strict accountability with date-wise measurement tracking.</p>
                            </div>
                        </div>

                        <div class="pt-3">
                            <div class="inline-block px-5 py-2.5 rounded-[10px] member-bg-brand-15 member-text-accent border member-border-brand-30 font-semibold text-xs">
                                Contact the front desk to get started
                            </div>
                        </div>
                    </div>
                @endif
            </div>