<div x-show="tab === 'overview'" x-cloak class="member-screen member-screen-home space-y-4">
                <div class="flex items-center justify-between gap-3 px-0.5">
                    <div class="flex items-center gap-3 min-w-0">
                        @if($member->avatar_url)
                            <img src="{{ $member->avatar_url }}" alt="" class="w-11 h-11 rounded-full object-cover border border-neutral-700 shrink-0">
                        @else
                            <div class="w-11 h-11 rounded-full bg-[#1B1D21] border border-neutral-700 flex items-center justify-center text-sm font-semibold text-[#F5A524] shrink-0">{{ strtoupper(substr($member->first_name ?: 'M', 0, 1)) }}</div>
                        @endif
                        <div class="min-w-0">
                            <p class="text-xs text-slate-300">Welcome back</p>
                            <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-white break-words">{{ $member->full_name }}</h1>
                        </div>
                    </div>
<span class="text-xs text-slate-300">{{ ucfirst(strtolower($member->status)) }}</span></div>
<section class="rounded-xl border border-[#26282D] bg-[#141518] p-4 space-y-3"><h2 class="text-base font-semibold text-white">{{ $activeMembership?->plan?->name ?? 'No active plan' }}</h2><div class="grid grid-cols-2 gap-3"><div><p class="text-xs text-slate-300">Days left</p><p class="text-2xl text-white font-semibold">{{ $daysLeft ?? '—' }}</p></div><div class="text-right"><p class="text-xs text-slate-300">Amount due</p><p class="text-xl font-semibold {{ $remainingAmt > 0 ? 'text-amber-300' : 'text-emerald-400' }}">{{ $currency }}{{ number_format($remainingAmt,2) }}</p></div></div>
@if($remainingAmt > 0 || ($daysLeft !== null && $daysLeft <= 7))<button type="button" @click="setPortalTab('memberships'); $nextTick(() => document.getElementById('member-contact')?.scrollIntoView({block:'start'}))" class="min-h-11 w-full rounded-[10px] bg-[#F5A524] text-neutral-950 font-semibold">{{ $remainingAmt > 0 ? 'Pay at desk' : 'Renew membership' }}</button>@endif</section>
<section class="rounded-xl border border-[#26282D] bg-[#141518] p-4 space-y-3"><h2 class="text-base font-semibold text-white flex items-center gap-2"><svg aria-hidden="true" class="w-5 h-5 text-[#F5A524]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18m-13 5 2 2 4-4"/></svg>Attendance · This week</h2><div class="grid grid-cols-7 gap-1 text-center">@foreach($currentWeekDays as $day)<div class="space-y-1"><span class="text-xs text-slate-300">{{ $day['day'] }}</span><span class="mx-auto flex items-center justify-center w-8 h-8 rounded-full border {{ $day['attended'] ? 'text-emerald-400 border-emerald-500/30' : 'text-slate-300 border-[#26282D]' }}">{{ $day['attended'] ? '✓' : $day['date'] }}</span></div>@endforeach</div><div class="flex justify-between items-center text-sm"><span class="text-white">{{ $thisMonthCheckins }} visits this month</span><button type="button" @click="setPortalTab('attendance'); window.dispatchEvent(new CustomEvent('portal-attendance'))" class="min-h-11 text-[#F5A524]">View attendance →</button></div></section>
                @if($activeWorkout || $activeDiet || $publishedDietDocuments->isNotEmpty())
                    <section class="space-y-2">
                        <h2 class="text-lg font-semibold text-white">Today's Plan</h2>
                        <div class="grid {{ $activeWorkout && ($activeDiet || $publishedDietDocuments->isNotEmpty()) ? 'grid-cols-2' : 'grid-cols-1' }} gap-3">
                            @if($activeWorkout)
                                <button type="button" @click="setPortalTab('workouts')" class="rounded-xl border border-[#26282D] bg-[#141518] p-3 text-left space-y-2">
                                    <svg aria-hidden="true" class="w-6 h-6 text-[#F5A524]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 9v6m3-8v10m12-10v10m3-8v6M6 12h12"/></svg>
                                    <span class="block text-sm font-semibold text-white">Workout</span><span class="block text-xs text-slate-300 break-words">{{ $activeWorkout->title }}</span>
                                </button>
                            @endif
                            @if($activeDiet || $publishedDietDocuments->isNotEmpty())
                                <button type="button" @click="setPortalTab('diets')" class="rounded-xl border border-[#26282D] bg-[#141518] p-3 text-left space-y-2">
                                    <svg aria-hidden="true" class="w-6 h-6 text-[#F5A524]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 12h18a9 9 0 0 1-18 0zm9-2V3m0 6 5-5M12 9 7 4"/></svg>
                                    <span class="block text-sm font-semibold text-white">Nutrition</span><span class="block text-xs text-slate-300">View diet plan</span>
                                </button>
                            @endif
                        </div>
                    </section>
                @endif
            @if($canBookSessions)
                @if($upcomingGroupSessions->isNotEmpty())
                    <section class="space-y-2">
                        <div class="flex items-center justify-between gap-2"><h2 class="text-lg font-semibold text-white">Upcoming Sessions</h2><a class="min-h-10 flex items-center text-sm font-medium text-[#F5A524]" href="{{ route('app.portal.sessions') }}">View all →</a></div>
                        <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory pb-2" aria-label="Upcoming sessions">
                            @foreach($upcomingGroupSessions as $occurrence)
                                @php
                                    $sessionClass = $occurrence['schedule']->gymClass;
                                    $sessionDate = $occurrence['start'];
                                    $sessionEnd = $sessionDate->copy()->setTimeFromTimeString($occurrence['schedule']->end_time);
                                    $sessionUrl = route('app.portal.sessions', ['date'=>$occurrence['date'],'category'=>$occurrence['category']]);
                                @endphp
                                <article class="snap-start shrink-0 {{ $upcomingGroupSessions->count() === 1 ? 'w-full' : 'w-[85%] sm:w-[310px]' }} rounded-xl border border-[#26282D] bg-[#141518] p-3 space-y-3">
                                    <div class="flex items-center gap-3">
                                        @if($sessionClass->thumbnail_path)
                                            <img src="{{ asset('storage/'.$sessionClass->thumbnail_path) }}" alt="" loading="lazy" class="h-20 w-20 shrink-0 rounded-lg object-cover">
                                        @else
                                            <div class="h-20 w-20 shrink-0 flex flex-col items-center justify-center rounded-lg border border-[#F5A524]/20 bg-[#F5A524]/10 text-[#F5A524]">
                                                <span class="text-xs font-medium uppercase">{{ $sessionDate->format('M') }}</span><span class="text-2xl font-semibold">{{ $sessionDate->format('d') }}</span><span class="text-xs">{{ $sessionDate->format('D') }}</span>
                                            </div>
                                        @endif
                                        <div class="min-w-0 flex-1 space-y-1">
                                            <p class="text-xs font-medium text-[#F5A524]">{{ $sessionDate->format('D, d M') }}</p>
                                            <h3 class="text-base font-semibold text-white break-words">{{ $sessionClass->name }}</h3>
                                            <p class="text-xs text-slate-300">{{ $sessionDate->format('g:i A') }} – {{ $sessionEnd->format('g:i A') }}</p>
                                            <p class="text-xs {{ $occurrence['booked'] || $occurrence['left']>0 ? 'text-emerald-400' : 'text-slate-300' }}">{{ $occurrence['booked'] ? '✓ Booked' : ($occurrence['left'] ? $occurrence['left'].($occurrence['category']==='steam'?' slots available':' seats available') : 'Fully booked') }}</p>
                                        </div>
                                    </div>
                                    <a href="{{ $occurrence['booked'] ? route('app.portal.sessions',['view'=>'bookings']) : $sessionUrl }}" class="min-h-10 flex items-center justify-center rounded-lg text-sm font-semibold {{ $occurrence['booked'] || !$occurrence['left'] || (float)$sessionClass->fee>0 ? 'border border-[#373A41] text-slate-200' : 'bg-[#F5A524] text-neutral-950' }}">{{ $occurrence['booked'] ? 'My Booking' : (!$occurrence['left'] || (float)$sessionClass->fee>0 ? 'View Session' : ($occurrence['category']==='steam' ? 'Reserve Slot' : 'View & Enroll')) }}</a>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @else
                    <a href="{{ route('app.portal.sessions') }}" class="flex items-center justify-between rounded-lg border border-[#26282D] bg-[#141518] p-3 text-sm font-medium text-white"><span>Book a Session</span><span class="text-[#F5A524]">View schedule →</span></a>
                @endif
            @endif
@if(isset($upcomingPtSessions) && $upcomingPtSessions->isNotEmpty())
@php $nextPt = $upcomingPtSessions->first(); @endphp
<button type="button" @click="setPortalTab('pt')" class="w-full text-left rounded-xl border border-[#26282D] bg-[#141518] p-3"><span class="block text-white font-semibold">Upcoming personal training</span><span class="block text-sm text-slate-300">{{ $nextPt->session_date?->format('D, d M') }} · {{ \Carbon\Carbon::parse($nextPt->start_time)->format('g:i A') }} · {{ $nextPt->trainer?->full_name ?? 'Coach' }}</span></button>
@endif
</div>