@php
    $ptCoach = $activePt?->trainer ?? $member->assignedTrainer;
    $photo = $ptCoach?->photo_path;
    $coachImage = $photo && !\Illuminate\Support\Str::startsWith($photo, ['https://', 'http://', '/'])
        ? asset('storage/'.ltrim($photo, '/')) : $photo;
    $reception = preg_replace('/[^\d+]/', '', (string) $tenant?->phone);
    $international = preg_match('/^\+[1-9]\d{6,14}$/D', $reception);
    $inquiry = 'Hi, I would like to know more about personal training packages at your gym.';
@endphp
<div x-show="tab === 'pt'" x-cloak class="member-screen member-screen-coach member-text-fg space-y-4">
    <h1><span class="sr-only">Coach · </span>Personal Training</h1>

    @if($ptCoach)
        <div class="pt-identity">
            <div class="pt-portrait member-bg-raised">
                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($ptCoach->full_name, 0, 1)) }}
                @if($coachImage)
                    <img src="{{ $coachImage }}" alt="" onerror="this.remove()">
                @endif
            </div>
            <div>
                <h2>{{ $ptCoach->full_name }}</h2>
                <p class="member-text-muted">Your coach</p>
            </div>
        </div>
    @endif

    @if(!$activePt)
        <section class="pt-intro{{ $ptCoach ? '' : ' pt-offer' }}">
            @if($ptCoach)
            <img src="{{ asset('images/marketing/gym-invite-1086.webp') }}" alt="" decoding="async">
            <h2>Train one-on-one</h2>
            <p class="member-text-muted">Get a plan built around your goals and one-on-one guidance in the gym.</p>
            @else
                <img src="{{ asset('images/marketing/pt-coaching.webp') }}" alt="" width="1080" height="540" decoding="async">
                <h2><span class="member-text-accent">3</span> ways to train smarter</h2>
                <ul class="pt-benefits">
                    @foreach([
                        ['Personalised workouts', 'Exercises and weights matched to your level.', 'M2 10v4m3-8v12m3-10v8m0-4h8m0-4v8m3-10v12m3-8v4'],
                        ['Personalised diet plan', 'Meals that fit your goals and routine.', 'M4 2v6q0 3 3 3t3-3V2M7 2v20M19 22V2q-5 4-5 12h5'],
                        ['One-on-one coaching', 'Get form tips and track your progress.', 'M14 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M11 21H3a7 7 0 0 1 11-6m0 3 2 2 6-7'],
                    ] as [$title, $description, $iconPath])
                        <li>
                            <svg class="member-text-accent" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="{{ $iconPath }}"/>
                            </svg>
                            <div>
                                <strong>{{ $title }}</strong>
                                <p class="member-text-muted">{{ $description }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @php
                $ptAction = $ptCoach ? 'Enquire about personal training' : 'Enquire now';
            @endphp
            @if($international)
                <a class="pt-primary member-bg-brand member-text-on-brand" target="_blank" rel="noopener noreferrer"
                   href="https://wa.me/{{ substr($reception, 1) }}?text={{ rawurlencode($inquiry) }}">{{ $ptAction }}</a>
            @else
                <button type="button" class="pt-primary member-bg-brand member-text-on-brand"
                        @click="setPortalTab('memberships', 'member-contact')">{{ $ptAction }}</button>
            @endif
            <div class="pt-help member-bg-surface">
                <strong>Already have a PT package?</strong>
                <button type="button" class="member-text-accent" @click="setPortalTab('memberships', 'member-contact')">Contact reception ›</button>
            </div>
        </section>
    @else
        @php
            $ptUsed = max(0, (int) $activePt->used_sessions);
            $ptTotal = max(0, (int) $activePt->total_sessions);
            $ptRemaining = max(0, (int) ($activePt->remaining_sessions ?? ($ptTotal - $ptUsed)));
            $ptPct = min(100, round(100 * $ptUsed / max(1, $ptTotal)));
        @endphp
        @unless($ptCoach)
            <section class="pt-help member-bg-surface">
                <h2>Your personal training package is active.</h2>
                <p class="member-text-muted">Your gym will assign a trainer shortly.</p>
                <button type="button" class="member-text-accent" @click="setPortalTab('memberships', 'member-contact')">Contact reception ›</button>
            </section>
        @endunless

        @forelse($upcomingPtSessions as $upSess)
            @php
                $date = $upSess->session_date;
                $time = $upSess->start_time ? \Carbon\Carbon::parse($upSess->start_time) : null;
            @endphp
            <article class="{{ $loop->first ? 'm-plan-cover pt-next' : 'pt-later member-bg-surface' }}">
                @if($loop->first)
                    <img src="{{ asset('images/marketing/gym-invite-1086.webp') }}" alt="">
                    <p class="pt-kicker">Next session</p>
                @endif
                <h2>{{ $date->isToday() ? 'Today' : ($date->isTomorrow() ? 'Tomorrow' : $date->format('D, j M')) }}</h2>
                <p class="pt-time">
                    @if($time)
                        {{ $time->format('g:i A') }} – {{ $time->copy()->addMinutes($upSess->duration_minutes ?? 60)->format('g:i A') }}
                    @else
                        Time to be confirmed
                    @endif
                </p>
                <p>{{ $upSess->focus_area ?: 'Personal training' }}@if($upSess->trainer) · {{ $upSess->trainer->full_name }}@endif</p>
            </article>
        @empty
            @if($ptCoach)
                <section class="pt-help member-bg-surface">
                    <h2>No upcoming sessions</h2>
                    <p class="member-text-muted">Contact your gym to schedule your next session.</p>
                    <button type="button" class="member-text-accent" @click="setPortalTab('memberships', 'member-contact')">Contact reception ›</button>
                </section>
            @endif
        @endforelse

        <section class="pt-balance member-bg-surface">
            <div class="pt-count">
                <h2><strong>{{ $ptRemaining }}</strong> {{ $ptRemaining === 1 ? 'session' : 'sessions' }} left</h2>
                <span>{{ $ptUsed }} of {{ $ptTotal }} used</span>
            </div>
            <div role="progressbar" aria-label="PT sessions used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $ptPct }}"
                 class="pt-track member-bg-raised" style="--pt-parts: {{ min(30, max(1, $ptTotal)) }}">
                <div class="member-bg-brand m-pt-meter" style="width: {{ $ptPct }}%"></div>
            </div>
            <p class="member-text-muted">{{ $activePt->package_name ?: 'Personal Training' }}@if($activePt->end_date) · Valid until {{ $activePt->end_date->format('j M Y') }}@endif</p>
            @if($canConfirmPt)
                <button type="button" x-show="!activePendingPt" @click="startPortalScanner('code')"
                        class="pt-primary member-bg-brand member-text-on-brand">Verify session</button>
            @elseif($user->isMember())
                <p class="member-text-muted">Ask reception to link your member login for PT session confirmation.</p>
            @endif
        </section>
    @endif

    @if($activePt || $ptSessionsHistory->isNotEmpty())
        <section class="pt-history" x-data="{ allSessions: false }">
            <div class="pt-count">
                <h2>Session history</h2>
                @if($ptSessionsHistory->count() > 3)
                    <button type="button" class="member-text-accent" @click="allSessions = !allSessions"
                            :aria-expanded="allSessions" x-text="allSessions ? 'Show less' : 'See all ({{ $ptSessionsHistory->count() }})'">See all</button>
                @endif
            </div>
            @forelse($ptSessionsHistory as $session)
                <details @if($loop->index >= 3) x-show="allSessions" x-cloak @endif>
                    <summary>
                        <span>{{ ($session->session_date ?? $session->created_at)?->format('j M') }}</span>
                        <strong>{{ $session->focus_area ?: 'Personal training' }}</strong>
                        <span class="pt-check" aria-label="Confirmed">✓</span>
                    </summary>
                    <div class="member-text-muted">
                        <p>{{ ($session->session_date ?? $session->created_at)?->format('D, j M Y') }}
                            @if($session->start_time) · {{ \Carbon\Carbon::parse($session->start_time)->format('g:i A') }}@endif
                            · {{ $session->duration_minutes ?? 60 }} min</p>
                        <p>{{ $session->trainer?->full_name ?? 'Coach' }} · {{ $session->memberPtPackage?->package_name ?? 'Personal Training' }}</p>
                        @if($session->confirmed_at)<p>Confirmed {{ $session->confirmed_at->format('j M, g:i A') }}</p>@endif
                        @if($session->rating)<p>Rating {{ $session->rating }}/5</p>@endif
                        @if($session->member_feedback)<p>{{ $session->member_feedback }}</p>@endif
                    </div>
                </details>
            @empty
                <p class="member-text-muted">Your confirmed sessions will appear here.</p>
            @endforelse
        </section>
    @endif
</div>
