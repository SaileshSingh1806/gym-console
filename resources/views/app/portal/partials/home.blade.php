<div x-show="tab === 'overview'" x-cloak class="member-screen member-screen-home space-y-4">
    <div class="m-welcome">
        <div class="min-w-0">
            <h1>Hi, {{ $member->first_name ?: $member->full_name }}</h1>
            <p class="member-text-muted">{{ now()->format('l, j F') }}</p>
        </div>
                    @if(auth()->id() == $member->user_id)
                        @php
                            $alertCount = \App\Services\MemberAlerts::scoped('member_alerts',$tenant->id,auth()->id())
                                ->where('member_id',$member->id)->where('inbox',true)->whereNull('read_at')->count();
                        @endphp
                        <a href="{{ route('member.alerts') }}" class="relative member-text-fg p-3" aria-label="Notifications, {{ $alertCount }} unread">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M5 11a7 7 0 0 1 14 0v3l2 4H3l2-4zM10 20a2 2 0 0 0 4 0M12 2v2"/></svg>
                            @if($alertCount)<span class="absolute top-0 right-0 member-bg-brand member-text-on-brand text-xs font-semibold px-1 rounded-full">{{ $alertCount > 99 ? '99+' : $alertCount }}</span>@endif
                        </a>
                    @endif
    </div>
    @php
        $monthVisits = $attendanceStats['month'] ?? 0;
        $visitDays = count($attendanceStats['month_dates'] ?? []);
        $monthLength = now()->daysInMonth;
        $dayPercent = min(100, round(100 * $visitDays / $monthLength));
        $lastVisitRecord = $attendanceStats['last_visit'] ?? null;
        $lastVisitDate = $lastVisitRecord?->date ?? $lastVisitRecord?->check_in;
    @endphp
    <section class="m-attendance member-bg-surface" aria-labelledby="weekly-attendance-heading">
        <div class="m-summary">
            <div>
                <h2 id="weekly-attendance-heading">Attendance</h2>
                <strong>{{ $monthVisits }}</strong>
                <p class="member-text-muted">{{ $monthVisits === 1 ? 'visit' : 'visits' }} this month</p>
            </div>
            <button type="button" class="m-ring" @click="setPortalTab('attendance', 'attendance-history')"
                    aria-label="Open calendar, attended {{ $visitDays }} of {{ $monthLength }} calendar days">
                <svg viewBox="0 0 100 100" fill="none" stroke-width="11" aria-hidden="true">
                    <circle cx="50" cy="50" r="43" stroke="currentColor" opacity=".12"/>
                    @if($dayPercent)
                        <circle cx="50" cy="50" r="43" pathLength="100" stroke-dasharray="{{ $dayPercent }} 100"
                            stroke="rgb(var(--member-brand))" stroke-linecap="round" transform="rotate(-90 50 50)"/>
                    @endif
                    <path d="M36 39h28v26H36z M36 46h28 M43 35v8 M57 35v8 M42 52h3m4 0h3m4 0h3M42 58h3m4 0h3m4 0h3" stroke="currentColor" stroke-width="2.6" stroke-linejoin="round"/>
                </svg>
            </button>
        </div>
        <div class="m-week" aria-label="Weekly Attendance">
            @foreach($currentWeekDays as $day)
                <div role="img" aria-label="{{ $day['day'].' '.$day['date'].($day['isToday'] ? ', today' : '').($day['attended'] ? ', attended' : '') }}">
                    {{ substr($day['day'], 0, 1) }}
                    <span @if($day['isToday']) aria-current="date" @endif>{{ $day['date'] }}</span>
                    @if($day['attended'])<i aria-hidden="true"></i>@endif
                </div>
            @endforeach
        </div>
                    <div class="flex items-center justify-between gap-2 pt-1 border-t member-border-line">
                        <p class="text-xs member-text-muted">{{ $lastVisitDate ? 'Last visit: '.($lastVisitDate->isToday() ? 'Today' : ($lastVisitDate->isYesterday() ? 'Yesterday' : $lastVisitDate->format('d M Y'))) : 'No visits yet' }}</p>
                        <button type="button" @click="setPortalTab('attendance', 'attendance-history')" class="min-h-11 shrink-0 text-sm font-semibold member-text-accent">View history →</button>
                    </div>
    </section>
    <section class="m-training">
        <h2>Workout</h2>
        <button type="button" class="m-workout" @click="setPortalTab('workouts')">
            <img src="{{ asset('images/marketing/gym-invite-1086.webp') }}" alt="" decoding="async">
            <span>
                <strong>{{ $overviewWorkout?->title ?? 'Explore workouts' }}</strong>
                <small>{{ $overviewWorkout ? 'View workout plan' : 'Open Train' }}</small>
            </span>
            <b aria-hidden="true">→</b>
        </button>
    </section>
                @if(isset($upcomingPtSessions) && $upcomingPtSessions->isNotEmpty())
                    @php $nextPt = $upcomingPtSessions->first(); @endphp
                    <button type="button" @click="setPortalTab('pt')" class="m-next w-full text-left rounded-xl border member-border-line member-bg-surface p-4 flex items-center justify-between gap-3">
                        <span class="min-w-0">
                            <span class="block text-xs member-text-muted">Next PT session</span>
                            <span class="block member-text-fg font-semibold">{{ $nextPt->session_date?->format('D, d M') }} · {{ \Carbon\Carbon::parse($nextPt->start_time)->format('g:i A') }}</span>
                            <span class="block text-xs member-text-muted">{{ $nextPt->trainer?->full_name ?? 'Coach' }}</span>
                        </span>
                        <span class="text-xs member-text-accent font-semibold shrink-0">View <span aria-hidden="true">→</span></span>
                    </button>
                @endif
                <section class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3" aria-label="Membership overview">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs member-text-muted">Membership</p>
                            <h2 class="text-lg font-semibold member-text-fg break-words">{{ $activeMembership?->plan?->name ?? 'No active plan' }}</h2>
                        </div>
                        <button type="button" @click="setPortalTab('memberships')" class="min-h-11 shrink-0 text-sm font-semibold member-text-accent">Details <span aria-hidden="true">→</span></button>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div class="rounded-lg border member-border-line member-bg-canvas p-3">
                            <p class="text-xs member-text-muted">Days left</p>
                            <p class="text-2xl tabular-nums member-text-fg font-semibold">{{ $daysLeft ?? '—' }}</p>
                            @if($activeMembership?->end_date)<p class="text-xs member-text-muted">Until {{ $activeMembership->end_date->format('d M Y') }}</p>@endif
                        </div>
                        <div class="rounded-lg border member-border-line member-bg-canvas p-3">
                            <p class="text-xs member-text-muted">Amount due</p>
                            <p class="text-xl tabular-nums font-semibold break-words {{ $remainingAmt > 0 ? 'text-amber-300' : 'member-text-fg' }}">{{ $currency }}{{ number_format($remainingAmt,2) }}</p>
                            @if($activeMembership && $remainingAmt <= 0)<p class="text-xs text-emerald-400">Paid</p>@endif
                        </div>
                    </div>
                    @if($remainingAmt > 0 || ($daysLeft !== null && $daysLeft <= 7))
                        <button type="button" @click="setPortalTab('memberships', 'member-contact')" class="min-h-11 w-full rounded-lg member-bg-brand member-text-on-brand font-semibold">{{ $remainingAmt > 0 ? 'Pay at desk' : 'Renew membership' }}</button>
                    @endif
                </section>
                @if($activeDiet || $publishedDietDocuments->isNotEmpty())
                    <section class="space-y-2">
                        <h2 class="text-lg font-semibold member-text-fg">Nutrition</h2>
                        <button type="button" @click="setPortalTab('diets')" class="w-full rounded-xl border member-border-line member-bg-surface p-3 text-left flex items-center gap-3">
                            <svg aria-hidden="true" class="w-6 h-6 shrink-0 member-text-accent" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 12h18a9 9 0 0 1-18 0zm9-2V3m0 6 5-5M12 9 7 4"/></svg>
                            <span class="flex-1 min-w-0"><span class="block text-sm font-semibold member-text-fg">Diet plan</span><span class="block text-xs member-text-muted">View diet plan</span></span>
                            <svg aria-hidden="true" class="w-4 h-4 shrink-0 member-text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    </section>
                @endif
                @if($canBookSessions)
                    <section class="space-y-2" aria-labelledby="upcoming-sessions-heading">
                        <div class="flex items-center justify-between gap-2">
                            <h2 id="upcoming-sessions-heading" class="text-lg font-semibold member-text-fg">Upcoming Sessions</h2>
                            <a class="min-h-11 flex items-center text-sm font-medium member-text-accent shrink-0" href="{{ route('app.portal.sessions') }}">View all →</a>
                        </div>
                        @if($upcomingGroupSessions->isNotEmpty())
                            @php
                                $sessionToday = now($upcomingGroupSessions->first()['start']->timezone)->startOfDay();
                                $sessionTomorrow = $sessionToday->copy()->addDay();
                                $sessionsByDate = $upcomingGroupSessions->groupBy('date');
                                $previewDates = collect([$sessionToday->toDateString(), $sessionTomorrow->toDateString()])
                                    ->merge($sessionsByDate->keys())->unique();
                            @endphp
                            <div class="rounded-xl border member-border-line member-bg-surface px-3">
                                @foreach($previewDates as $previewDate)
                                    @php
                                        $daySessions = $sessionsByDate->get($previewDate, collect());
                                        $headingDate = \Carbon\Carbon::parse($previewDate, $sessionToday->timezone);
                                        $dayLabel = $headingDate->isSameDay($sessionToday) ? 'Today' : ($headingDate->isSameDay($sessionTomorrow) ? 'Tomorrow' : $headingDate->format('l'));
                                    @endphp
                                    <div class="py-3 {{ !$loop->first ? 'border-t member-border-line' : '' }}">
                                        <h3 class="text-xs font-semibold member-text-fg">{{ $dayLabel }} <span class="font-normal member-text-muted">· {{ $headingDate->format('d M') }}</span></h3>
                                        @forelse($daySessions as $occurrence)
                                            @php
                                                $sessionClass = $occurrence['schedule']->gymClass;
                                                $sessionDate = $occurrence['start'];
                                                $sessionEnd = $sessionDate->copy()->setTimeFromTimeString($occurrence['schedule']->end_time);
                                                $sessionUrl = route('app.portal.sessions', ['date'=>$occurrence['date'],'category'=>$occurrence['category']]);
                                            @endphp
                                            <article class="flex flex-wrap items-center gap-2 py-2 {{ !$loop->first ? 'border-t member-border-line' : '' }}">
                                                <div class="flex flex-1 min-w-0 items-center gap-3">
                                                    @if($sessionClass->thumbnail_path)
                                                        <img src="{{ asset('storage/'.$sessionClass->thumbnail_path) }}" alt="" loading="lazy" class="h-12 w-12 shrink-0 rounded-lg object-cover">
                                                    @else
                                                        <div class="h-12 w-12 shrink-0 rounded-lg member-bg-raised member-text-accent flex items-center justify-center">
                                                            <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18m-9 3v4l2 1"/></svg>
                                                        </div>
                                                    @endif
                                                    <div class="min-w-0 space-y-0.5">
                                                        <h4 class="text-sm font-semibold member-text-fg break-words">{{ $sessionClass->name }}</h4>
                                                        <p class="text-xs member-text-muted">{{ $occurrence['category']==='steam' ? 'Hourly reservations' : $sessionDate->format('g:i A').' – '.$sessionEnd->format('g:i A') }}</p>
                                                        <p class="text-xs {{ $occurrence['booked'] || $occurrence['left']>0 ? 'member-text-accent' : 'member-text-muted' }}">{{ $occurrence['category']==='steam' ? 'Check available slots' : ($occurrence['booked'] ? 'Booked' : ($occurrence['left'] ? $occurrence['left'].' seats available' : 'Fully booked')) }}</p>
                                                    </div>
                                                </div>
                                                <a href="{{ $occurrence['booked'] && $occurrence['category']!=='steam' ? route('app.portal.sessions',['view'=>'bookings']) : $sessionUrl }}" class="min-h-11 w-[104px] shrink-0 inline-flex items-center justify-center rounded-lg px-2 text-xs font-semibold leading-tight text-center {{ $occurrence['booked'] || !$occurrence['left'] || (float)$sessionClass->fee>0 ? 'border member-border-line member-text-fg' : 'member-bg-brand member-text-on-brand' }}">{{ $occurrence['category']==='steam' ? 'View Slots' : ($occurrence['booked'] ? 'My Booking' : (!$occurrence['left'] || (float)$sessionClass->fee>0 ? 'View Session' : 'View & Enroll')) }}</a>
                                            </article>
                                        @empty
                                            <p class="mt-1 text-xs member-text-muted">No upcoming sessions {{ $dayLabel === 'Today' ? 'today' : 'tomorrow' }}.</p>
                                        @endforelse
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="rounded-xl border member-border-line member-bg-surface p-3 text-sm member-text-muted">No upcoming sessions scheduled.</p>
                        @endif
                    </section>
                @endif
                @if(auth()->user()->role === 'member' && (int) $member->user_id === (int) auth()->id() && $member->branch_id)
                    <a href="{{ route('app.portal.fuel.index') }}" class="flex items-center gap-3 rounded-xl member-bg-surface border member-border-line p-4 min-h-20">
                        <span class="w-11 h-11 shrink-0 flex items-center justify-center rounded-lg member-bg-raised member-text-accent">
                            <svg aria-hidden="true" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M4 3v7a3 3 0 0 0 6 0V3M7 3v18M17 3c-2 3-3 5-3 8h5V3m0 8v10"/></svg>
                        </span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-base font-semibold member-text-fg">Fuel Bar</span>
                            <span class="block text-xs member-text-muted">Order food for gym pickup</span>
                        </span>
                        <span class="shrink-0 text-sm font-semibold member-text-accent">Menu <span aria-hidden="true">→</span></span>
                    </a>
                    <a href="{{ route('app.portal.supplements.index') }}" class="flex items-center gap-3 rounded-xl member-bg-surface border member-border-line p-4 min-h-20">
                        <span class="w-11 h-11 shrink-0 flex items-center justify-center rounded-lg member-bg-raised member-text-accent">
                            <svg aria-hidden="true" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6v3l2 2v11a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V8l2-2V3z"/><path d="M9 12h6"/></svg>
                        </span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-base font-semibold member-text-fg">Supplements Store</span>
                            <span class="block text-xs member-text-muted">Whey, creatine &amp; gym supplements</span>
                        </span>
                        <span class="shrink-0 text-sm font-semibold member-text-accent">Browse <span aria-hidden="true">→</span></span>
                    </a>
                @endif
</div>
