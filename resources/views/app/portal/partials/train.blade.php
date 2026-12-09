<div x-show="['workouts','diets'].includes(tab)" x-cloak class="member-screen member-screen-train space-y-4"><h1 class="text-2xl font-semibold text-white">Train</h1><nav class="member-segment grid {{ $canBookSessions ? 'grid-cols-3' : 'grid-cols-2' }} gap-1 rounded-xl border border-[#26282D] bg-[#141518] p-1"><button type="button" @click="setPortalTab('workouts')" :class="tab === 'workouts' ? 'bg-[#26282D] text-[#F5A524]' : 'text-slate-300'" class="min-h-11 rounded-lg">Workout</button><button type="button" @click="setPortalTab('diets')" :class="tab === 'diets' ? 'bg-[#26282D] text-[#F5A524]' : 'text-slate-300'" class="min-h-11 rounded-lg">Diet</button>@if($canBookSessions)<a href="{{ route('app.portal.sessions') }}" class="min-h-11 flex items-center justify-center text-slate-300">Classes</a>@endif</nav>
            <div x-show="tab === 'workouts'" x-cloak class="space-y-5">
                <h2 class="text-lg font-semibold text-white tracking-tight">Workout</h2>
                @if($member->workoutPlans->isNotEmpty())
                    @foreach($member->workoutPlans as $plan)
                        @php
                            $weekdayNames = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
                            $workoutGroups = $plan->exercises->sortBy('sort_order')->groupBy(function ($exercise) use ($weekdayNames) {
                                $rawDay = trim((string) ($exercise->day ?? ''));
                                if ($rawDay === '') {
                                    return 'monday';
                                }
                                if (preg_match('/^day_([1-7])$/i', $rawDay, $matches)) {
                                    return $weekdayNames[(int) $matches[1] - 1];
                                }
                                return strtolower($rawDay);
                            });
                            $orderedWeekdays = array_values(array_filter($weekdayNames, static fn ($day) => $workoutGroups->has($day)));
                            $customDays = array_values(array_diff($workoutGroups->keys()->all(), $orderedWeekdays));
                            $workoutDays = array_values(array_merge($orderedWeekdays, $customDays));
                            $today = strtolower(now()->format('l'));
                            $firstDay = in_array($today, $workoutDays, true) ? $today : ($workoutDays[0] ?? 'monday');

                            $dayMeta = [];
                            foreach ($workoutDays as $dKey) {
                                $dList = $workoutGroups->get($dKey, collect());
                                $dSets = (int) $dList->sum('sets');
                                $dSeconds = 0;
                                foreach ($dList as $dEx) {
                                    $sets = max(1, (int) ($dEx->sets ?? 3));
                                    $workPerSet = $dEx->tracking_type === 'time' ? max(20, (int) ($dEx->duration_seconds ?? 45)) : 45;
                                    $restPerSet = max(15, (int) ($dEx->rest_seconds ?? 45));
                                    $dSeconds += $sets * ($workPerSet + $restPerSet);
                                }
                                $dayMeta[$dKey] = [
                                    'label' => ucwords(str_replace('_', ' ', $dKey)),
                                    'count' => $dList->count(),
                                    'sets' => $dSets,
                                    'estMinutes' => max(5, (int) ceil($dSeconds / 60)),
                                    'ids' => $dList->pluck('id')->map(static fn ($id) => (int) $id)->values()->all(),
                                ];
                            }
                            $storageKey = 'gym_workout_done_' . ($member->id ?? 0) . '_p' . $plan->id . '_' . now()->format('Y-m-d');
                        @endphp

                        <section x-data="{
                                    workoutDay: {{ Js::from($firstDay) }},
                                    todayKey: {{ Js::from($today) }},
                                    search: '',
                                    storageKey: {{ Js::from($storageKey) }},
                                    dayMeta: {{ Js::from($dayMeta) }},
                                    doneMap: {},
                                    restLeft: 0,
                                    restTotal: 0,
                                    restEnd: 0,
                                    restExerciseName: '',
                                    restInterval: null,
                                    init() {
                                        try {
                                            const saved = localStorage.getItem(this.storageKey);
                                            if (saved) {
                                                const parsed = JSON.parse(saved);
                                                if (parsed && typeof parsed === 'object') {
                                                    this.doneMap = parsed;
                                                }
                                            }
                                        } catch (e) {}
                                    },
                                    saveDone() {
                                        try {
                                            localStorage.setItem(this.storageKey, JSON.stringify(this.doneMap));
                                        } catch (e) {}
                                    },
                                    toggleDone(id) {
                                        const next = Object.assign({}, this.doneMap);
                                        if (next[id]) {
                                            delete next[id];
                                        } else {
                                            next[id] = true;
                                        }
                                        this.doneMap = next;
                                        this.saveDone();
                                    },
                                    isDone(id) {
                                        return !!this.doneMap[id];
                                    },
                                    completeAllDayDone() {
                                        const meta = this.dayMeta[this.workoutDay];
                                        if (!meta) return;
                                        const next = Object.assign({}, this.doneMap);
                                        (meta.ids || []).forEach((id) => { next[id] = true; });
                                        this.doneMap = next;
                                        this.saveDone();
                                    },
                                    clearDayDone() {
                                        const meta = this.dayMeta[this.workoutDay];
                                        if (!meta) return;
                                        const next = Object.assign({}, this.doneMap);
                                        (meta.ids || []).forEach((id) => { delete next[id]; });
                                        this.doneMap = next;
                                        this.saveDone();
                                    },
                                    dayDoneCount(dayKey) {
                                        const meta = this.dayMeta[dayKey];
                                        if (!meta || !meta.ids) return 0;
                                        return meta.ids.filter((id) => !!this.doneMap[id]).length;
                                    },
                                    get activeDayMeta() {
                                        return this.dayMeta[this.workoutDay] || { label: 'Workout', count: 0, sets: 0, estMinutes: 0, ids: [] };
                                    },
                                    get activeDayDoneCount() {
                                        return this.dayDoneCount(this.workoutDay);
                                    },
                                    get activeDayProgressPct() {
                                        const total = this.activeDayMeta.count || 0;
                                        return total > 0 ? Math.round((this.activeDayDoneCount / total) * 100) : 0;
                                    },
                                    startRest(seconds, exerciseTitle) {
                                        const sec = Number(seconds) || 0;
                                        if (sec <= 0) return;
                                        this.stopRest();
                                        this.restLeft = sec;
                                        this.restTotal = sec;
                                        this.restExerciseName = exerciseTitle || 'Rest Period';
                                        this.restEnd = Date.now() + sec * 1000;
                                        this.restInterval = setInterval(() => {
                                            this.restLeft = Math.max(0, Math.ceil((this.restEnd - Date.now()) / 1000));
                                            if (!this.restLeft) {
                                                if (navigator.vibrate) {
                                                    try { navigator.vibrate([120, 60, 120]); } catch (e) {}
                                                }
                                                this.stopRest();
                                            }
                                        }, 250);
                                    },
                                    adjustRest(delta) {
                                        if (this.restLeft <= 0) return;
                                        this.restEnd += delta * 1000;
                                        this.restTotal = Math.max(1, this.restTotal + delta);
                                        this.restLeft = Math.max(0, Math.ceil((this.restEnd - Date.now()) / 1000));
                                        if (!this.restLeft) this.stopRest();
                                    },
                                    stopRest() {
                                        if (this.restInterval) clearInterval(this.restInterval);
                                        this.restInterval = null;
                                        this.restLeft = 0;
                                        this.restTotal = 0;
                                        this.restExerciseName = '';
                                    },
                                    destroy() { this.stopRest(); }
                                }"
                                 x-effect="if (tab !== 'workouts') stopRest()"
                                 class="rounded-[10px] bg-[#141518] border border-[#26282D] shadow-none overflow-hidden">

                            <!-- Luxury Champagne Stealth Hero Header -->
                            <header class="relative overflow-hidden border-b border-[#26282D] border-t-2 border-t-[#F5A524] bg-[#141518] p-5 sm:p-6 space-y-5">
                                

                                <div class="relative flex flex-wrap items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#F5A524]/15 text-[#F5A524] border border-[#F5A524]/30 text-xs font-semibold uppercase tracking-wide">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 "></span>
                                        Active Training Plan
                                    </span>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        @if($plan->trainer)
                                            <span class="px-2.5 py-1 rounded-[10px] bg-[#0D0E10]/80 border border-[#26282D] text-xs font-semibold text-slate-300">
                                                Coach: <span class="text-white">{{ $plan->trainer->full_name ?? $plan->trainer->name }}</span>
                                            </span>
                                        @endif
                                        <span class="px-2.5 py-1 rounded-[10px] bg-[#0D0E10]/80 border border-neutral-700 text-xs font-semibold uppercase tracking-wider text-[#F5A524]">
                                            {{ ucfirst($plan->level ?? 'Custom') }}
                                        </span>
                                    </div>
                                </div>

                                <div class="relative space-y-1.5">
                                    <h3 class="text-xl sm:text-2xl font-semibold tracking-tight text-white leading-tight break-words">{{ $plan->title }}</h3>
                                    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-300">
                                        <span class="inline-flex items-center gap-1 text-slate-300 font-semibold">
                                            {{ ucwords(str_replace('_', ' ', $plan->goal ?? 'Strength & Conditioning')) }}
                                        </span>
                                        @if($plan->start_date)
                                            <span class="text-neutral-600">&bull;</span>
                                            <span>Started {{ \Carbon\Carbon::parse($plan->start_date)->format('d M Y') }}</span>
                                        @endif
                                    </div>
                                </div>

                                <!-- 4-Tile Athletic KPI Strip -->
                                <div class="relative grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    <div class="rounded-[10px] bg-[#0D0E10]/85 border border-[#26282D]/90 p-3">
                                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-300">Days / Wk</div>
                                        <div class="mt-0.5 text-xl font-semibold text-white tabular-nums">{{ count($workoutDays) }}</div>
                                    </div>
                                    <div class="rounded-[10px] bg-[#0D0E10]/85 border border-[#26282D]/90 p-3">
                                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-300">Split Exercises</div>
                                        <div class="mt-0.5 text-xl font-semibold text-[#F5A524] tabular-nums" x-text="activeDayMeta.count">0</div>
                                    </div>
                                    <div class="rounded-[10px] bg-[#0D0E10]/85 border border-[#26282D]/90 p-3">
                                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-300">Total Sets</div>
                                        <div class="mt-0.5 text-xl font-semibold text-white tabular-nums" x-text="activeDayMeta.sets">0</div>
                                    </div>
                                    <div class="rounded-[10px] bg-[#0D0E10]/85 border border-[#26282D]/90 p-3">
                                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-300">Est. Session</div>
                                        <div class="mt-0.5 text-xl font-semibold text-white tabular-nums" x-text="'~' + activeDayMeta.estMinutes + 'm'">~0m</div>
                                    </div>
                                </div>

                                <!-- Live Daily Workout Progress Bar -->
                                @if(count($workoutDays))
                                    <div class="relative rounded-[10px] bg-[#0D0E10]/75 border border-[#26282D] p-3.5 sm:p-4 space-y-2.5">
                                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <div class="flex items-center gap-2">
                                                <span class="font-semibold text-slate-200" x-text="activeDayMeta.label + ' Progress'"></span>
                                                <span class="font-semibold text-[#F5A524] tabular-nums" x-text="activeDayDoneCount + ' / ' + activeDayMeta.count + ' (' + activeDayProgressPct + '%)'"></span>
                                                <span x-show="activeDayProgressPct === 100" x-cloak class="px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-xs font-semibold">
                                                    ✓ All Done!
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <button type="button"
                                                        x-show="activeDayMeta.count > 0 && activeDayDoneCount < activeDayMeta.count"
                                                        x-cloak
                                                        @click="completeAllDayDone()"
                                                        class="px-2.5 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500 text-emerald-300 hover:text-neutral-950 border border-emerald-500/30 text-xs font-semibold transition-colors cursor-pointer">
                                                    ✓ Complete All
                                                </button>
                                                <button type="button"
                                                        x-show="activeDayDoneCount > 0"
                                                        x-cloak
                                                        @click="clearDayDone()"
                                                        class="px-2 py-1 rounded-lg bg-neutral-800/80 hover:bg-neutral-700 text-xs font-semibold text-slate-300 hover:text-white cursor-pointer transition-colors">
                                                    Reset
                                                </button>
                                            </div>
                                        </div>
                                        <div class="h-2 w-full rounded-full bg-neutral-800 overflow-hidden">
                                            <div class="h-full rounded-full bg-[#F5A524] transition-all duration-300"
                                                 :style="'width: ' + activeDayProgressPct + '%'"></div>
                                        </div>
                                    </div>
                                @endif
                            </header>

                            <!-- Workout Body -->
                            <div class="p-4 sm:p-6 space-y-5 bg-[#12151C]">

                                <!-- Coach's Instructions Callout -->
                                @if(!empty($plan->notes))
                                    <div x-data="{ expandedNotes: false }" class="rounded-[10px] bg-[#F5A524]/5 border border-[#F5A524]/20 p-4 space-y-1.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs font-semibold uppercase tracking-wide text-[#F5A524]">Coach's Notes &amp; Focus</span>
                                            @if(strlen($plan->notes) > 130)
                                                <button type="button" @click="expandedNotes = !expandedNotes" class="text-xs font-semibold text-[#F5A524] underline cursor-pointer" x-text="expandedNotes ? 'Show less' : 'Read full'"></button>
                                            @endif
                                        </div>
                                        <p class="text-xs text-slate-300 leading-relaxed" :class="expandedNotes ? '' : 'line-clamp-3'">{{ $plan->notes }}</p>
                                    </div>
                                @endif

                                <!-- Live Rest Timer Countdown Banner -->
                                <div x-show="restLeft > 0" x-cloak class="rounded-[10px] border border-[#F5A524]/50 bg-[#141518] p-4 shadow-none space-y-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <span class="text-xs font-semibold uppercase tracking-wide text-[#F5A524] block">⏱ Rest Timer Active</span>
                                            <p class="text-xs font-semibold text-slate-300 truncate mt-0.5" x-text="restExerciseName"></p>
                                        </div>
                                        <div class="text-3xl font-semibold tabular-nums font-mono text-white shrink-0" role="timer"
                                             x-text="Math.floor(restLeft / 60) + ':' + String(restLeft % 60).padStart(2, '0')"></div>
                                    </div>
                                    <div class="h-1.5 w-full rounded-full bg-neutral-800 overflow-hidden">
                                        <div class="h-full bg-[#F5A524] transition-all duration-200"
                                             :style="'width: ' + (restTotal > 0 ? Math.min(100, Math.round((restLeft / restTotal) * 100)) : 0) + '%'"></div>
                                    </div>
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button" @click="adjustRest(-15)" class="px-3 py-1.5 rounded-[10px] bg-[#0D0E10] border border-neutral-700 text-xs font-semibold text-slate-200 hover:border-[#F5A524]/50 cursor-pointer">-15s</button>
                                        <button type="button" @click="adjustRest(15)" class="px-3 py-1.5 rounded-[10px] bg-[#0D0E10] border border-neutral-700 text-xs font-semibold text-slate-200 hover:border-[#F5A524]/50 cursor-pointer">+15s</button>
                                        <button type="button" @click="stopRest()" class="px-4 py-1.5 rounded-[10px] bg-[#F5A524] text-neutral-950 text-xs font-semibold hover:bg-[#E09414] cursor-pointer">Skip Rest</button>
                                    </div>
                                </div>

                                @if(count($workoutDays))
                                    <!-- Interactive Split Day Selector -->
                                    <div class="flex gap-2 overflow-x-auto pb-1 no-scrollbar" aria-label="Workout split day">
                                        @foreach($workoutDays as $day)
                                            @php $isTodayDay = ($day === $today); @endphp
                                            <button type="button"
                                                    @click="workoutDay = '{{ $day }}'; search = ''; stopRest()"
                                                    :aria-pressed="workoutDay === '{{ $day }}'"
                                                    :class="workoutDay === '{{ $day }}' ? 'bg-[#F5A524] text-neutral-950 border-[#F5A524] shadow-none ' : 'bg-[#141518] text-slate-300 border-[#26282D] hover:border-neutral-700'"
                                                    class="min-w-[88px] shrink-0 rounded-[10px] border px-3.5 py-2.5 text-center transition-all cursor-pointer relative">
                                                @if($isTodayDay)
                                                    <span :class="workoutDay === '{{ $day }}' ? 'bg-neutral-950 text-[#F5A524]' : 'bg-[#F5A524]/20 text-[#F5A524]'"
                                                          class="inline-block px-1.5 py-0.5 rounded-md text-xs font-semibold uppercase tracking-wide mb-1">Today</span>
                                                @endif
                                                <span class="block text-xs font-semibold uppercase tracking-wider">{{ strlen($day) <= 9 ? substr(ucfirst(str_replace('_', ' ', $day)), 0, 3) : ucwords(str_replace('_', ' ', $day)) }}</span>
                                                <span :class="workoutDay === '{{ $day }}' ? 'text-neutral-900/85 font-semibold' : (dayDoneCount('{{ $day }}') === {{ $workoutGroups[$day]->count() }} && {{ $workoutGroups[$day]->count() }} > 0 ? 'text-emerald-400 font-semibold' : 'text-slate-300')"
                                                      class="mt-0.5 block text-xs tabular-nums"
                                                      x-text="(dayDoneCount('{{ $day }}') === {{ $workoutGroups[$day]->count() }} && {{ $workoutGroups[$day]->count() }} > 0 ? '✓ ' : '') + dayDoneCount('{{ $day }}') + '/{{ $workoutGroups[$day]->count() }}'"></span>
                                            </button>
                                        @endforeach
                                    </div>

                                    <!-- Search Inside Selected Split -->
                                    <div class="flex items-center gap-2.5 rounded-[10px] border border-[#26282D] bg-[#0D0E10] px-3.5 focus-within:border-[#F5A524]/60 transition-colors">
                                        <svg aria-hidden="true" class="w-4 h-4 shrink-0 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="10" cy="10" r="6" stroke-width="1.8"/><path d="m15 15 5 5" stroke-width="1.8"/></svg>
                                        <input type="search" aria-label="Search exercises in this split" x-model="search" placeholder="Search exercises in this split..." class="min-w-0 w-full bg-transparent py-2.5 text-xs text-white placeholder:text-slate-300 focus:outline-none">
                                        <button type="button" x-show="search.trim()" x-cloak @click="search = ''" class="text-xs text-slate-300 hover:text-white px-1 cursor-pointer">✕</button>
                                    </div>

                                    <!-- Day Exercise Cards -->
                                    @foreach($workoutDays as $day)
                                        <div x-show="workoutDay === '{{ $day }}'" x-cloak class="space-y-3">
                                            <div class="flex items-center justify-between gap-3">
                                                <h4 class="text-xs font-semibold uppercase tracking-wide text-white">{{ ucwords(str_replace('_', ' ', $day)) }} Routine</h4>
                                                <span class="text-xs text-slate-300 font-medium">Tap check to track sets</span>
                                            </div>

                                            <div x-data="{ names: {{ Js::from($workoutGroups[$day]->pluck('exercise_name')->values()) }} }"
                                                 x-show="search.trim() && !names.some(name => name.toLowerCase().includes(search.trim().toLowerCase()))"
                                                 x-cloak
                                                 class="rounded-[10px] border border-dashed border-neutral-700 bg-[#141518]/50 p-6 text-center space-y-2">
                                                <p class="text-xs text-slate-300">No matching exercises found in {{ ucwords(str_replace('_', ' ', $day)) }}.</p>
                                                <button type="button" @click="search = ''" class="px-3 py-1.5 rounded-[10px] bg-[#F5A524]/15 text-[#F5A524] text-xs font-semibold cursor-pointer">Clear Search</button>
                                            </div>

                                            @foreach($workoutGroups[$day]->values() as $index => $ex)
                                                @php
                                                    $exId = (int) $ex->id;
                                                    $matchedLib = $exerciseVideoMatches[$exId] ?? null;
                                                    $resolvedVideo = $ex->video_url ?: ($matchedLib['video_url'] ?? null);
                                                    $resolvedNotes = $ex->notes ?: ($matchedLib['notes'] ?? null);
                                                    $dur = (int) ($ex->duration_seconds ?? 0);
                                                    $volumeValue = $ex->tracking_type === 'time'
                                                        ? ($dur > 0 ? (($dur >= 60 && $dur % 60 === 0) ? ($dur / 60) . ' min' : $dur . ' sec') : 'Timed')
                                                        : $ex->reps;
                                                    $videoPayload = $resolvedVideo ? [
                                                        'title' => $ex->exercise_name,
                                                        'url' => $resolvedVideo,
                                                        'category' => $matchedLib['category'] ?? ucwords(str_replace('_', ' ', $day)),
                                                        'equipment' => $matchedLib['equipment'] ?? ($ex->weight ? 'Load: ' . $ex->weight : 'Gym Exercise'),
                                                        'notes' => $resolvedNotes ?? '',
                                                        'sets' => (string) ($ex->sets ?: '3'),
                                                        'reps' => (string) ($volumeValue ?: '10-12'),
                                                        'trackingType' => $ex->tracking_type,
                                                        'rest' => ($ex->rest_seconds ?? 0) > 0 ? $ex->rest_seconds . 's' : '',
                                                        'weight' => $ex->weight ?: '',
                                                        'setsReps' => $ex->sets . ' Sets × ' . $volumeValue,
                                                        'source' => $ex->video_url ? 'Assigned Video' : 'Video Library',
                                                    ] : null;
                                                @endphp

                                                <article x-data="{ exerciseName: {{ Js::from($ex->exercise_name) }} }"
                                                         x-show="exerciseName.toLowerCase().includes(search.trim().toLowerCase())"
                                                         :class="isDone({{ $exId }}) ? 'border-emerald-500/40 bg-emerald-950/15' : 'border-[#26282D] bg-[#141518] hover:border-neutral-700'"
                                                         class="rounded-[10px] border p-4 sm:p-5 space-y-3.5 transition-all ">

                                                    <!-- Top Row: Done Toggle + Number + Title + Badges -->
                                                    <div class="flex items-start justify-between gap-3">
                                                        <div class="flex items-start gap-3 min-w-0">
                                                            <button type="button"
                                                                    @click="toggleDone({{ $exId }})"
                                                                    :aria-pressed="isDone({{ $exId }})"
                                                                    title="Mark exercise complete"
                                                                    :class="isDone({{ $exId }}) ? 'bg-emerald-500 border-emerald-400 text-neutral-950 shadow-none shadow-emerald-500/20' : 'bg-[#0D0E10] border-neutral-700 text-slate-300 hover:border-[#F5A524]'"
                                                                    class="w-9 h-9 rounded-[10px] border flex items-center justify-center shrink-0 font-semibold text-sm transition-all cursor-pointer mt-0.5">
                                                                <span x-show="isDone({{ $exId }})" x-cloak>✓</span>
                                                                <span x-show="!isDone({{ $exId }})" class="font-mono text-xs text-[#F5A524]">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                                            </button>

                                                            <div class="min-w-0 space-y-1">
                                                                <h5 :class="isDone({{ $exId }}) ? 'line-through text-slate-300' : 'text-white'"
                                                                    class="text-sm sm:text-base font-semibold leading-snug break-words transition-colors">
                                                                    {{ $ex->exercise_name }}
                                                                </h5>
                                                                <div class="flex flex-wrap items-center gap-1.5">
                                                                    @if($matchedLib)
                                                                        <span class="px-2 py-0.5 rounded-md bg-[#0D0E10] border border-[#26282D] text-xs font-semibold text-slate-300">
                                                                            {{ $matchedLib['category'] }} &middot; {{ $matchedLib['equipment'] }}
                                                                        </span>
                                                                    @endif
                                                                    @if($ex->weight)
                                                                        <span class="px-2 py-0.5 rounded-md bg-[#F5A524]/10 border border-[#F5A524]/25 text-xs font-semibold text-[#F5A524]">
                                                                            {{ $ex->weight }}
                                                                        </span>
                                                                    @endif
                                                                    @if($resolvedVideo)
                                                                        <span class="px-2 py-0.5 rounded-md bg-emerald-500/10 border border-emerald-500/25 text-xs font-semibold text-emerald-300">
                                                                            Form video
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- 3-Column Athletic Prescription Grid -->
                                                    <dl class="grid grid-cols-3 gap-2 rounded-[10px] border border-[#26282D]/90 bg-[#0D0E10] p-3">
                                                        <div class="text-center border-r border-[#26282D]/80 pr-2">
                                                            <dt class="text-xs font-semibold uppercase tracking-wider text-slate-300">{{ $ex->tracking_type === 'time' ? 'Rounds' : 'Sets' }}</dt>
                                                            <dd class="mt-0.5 text-base font-semibold tabular-nums font-mono text-[#F5A524]">{{ $ex->sets }}</dd>
                                                        </div>
                                                        <div class="text-center border-r border-[#26282D]/80 px-2">
                                                            <dt class="text-xs font-semibold uppercase tracking-wider text-slate-300">{{ $ex->tracking_type === 'time' ? 'Duration' : 'Reps' }}</dt>
                                                            <dd class="mt-0.5 text-base font-semibold tabular-nums font-mono text-white">{{ $volumeValue }}</dd>
                                                        </div>
                                                        <div class="text-center pl-2">
                                                            <dt class="text-xs font-semibold uppercase tracking-wider text-slate-300">Rest</dt>
                                                            <dd class="mt-0.5 text-base font-semibold tabular-nums font-mono text-slate-200">{{ ($ex->rest_seconds ?? 0) > 0 ? $ex->rest_seconds . 's' : '—' }}</dd>
                                                        </div>
                                                    </dl>

                                                    <!-- Balanced Action Buttons Row -->
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        @if(($ex->rest_seconds ?? 0) > 0)
                                                            <button type="button"
                                                                    @click="startRest({{ (int) $ex->rest_seconds }}, {{ Js::from($ex->exercise_name) }})"
                                                                    class="flex-1 min-w-[120px] py-2.5 px-3 rounded-[10px] bg-[#0D0E10] hover:bg-neutral-900 border border-[#F5A524]/30 text-xs font-semibold text-[#F5A524] flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                                                                <span>⏱</span>
                                                                <span>Start {{ $ex->rest_seconds }}s Rest</span>
                                                            </button>
                                                        @endif

                                                        @if($videoPayload)
                                                            <button type="button"
                                                                    @click="openExerciseVideo({{ Js::from($videoPayload) }})"
                                                                    class="min-h-11 flex-1 min-w-[130px] py-2.5 px-3 rounded-[10px] bg-[#F5A524] hover:bg-[#E09414] text-neutral-950 text-xs font-semibold shadow-none  flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                                                                <span>▶</span>
                                                                <span>Watch Form Video</span>
                                                            </button>
                                                        @endif

                                                        <button type="button"
                                                                @click="toggleDone({{ $exId }})"
                                                                :aria-pressed="isDone({{ $exId }})"
                                                                :class="isDone({{ $exId }}) ? 'bg-emerald-500 text-neutral-950 border-emerald-400 shadow-none shadow-emerald-500/20' : 'bg-[#0D0E10] hover:bg-emerald-500/10 text-emerald-300 border-emerald-500/35'"
                                                                class="w-full sm:w-auto sm:min-w-[130px] py-2.5 px-3.5 rounded-[10px] border text-xs font-semibold flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                                                            <span x-text="isDone({{ $exId }}) ? '✓ Completed' : '○ Mark Complete'"></span>
                                                        </button>
                                                    </div>
                                                </article>
                                            @endforeach
                                        </div>
                                    @endforeach
                                @else
                                    <div class="py-8 text-center text-xs text-slate-300 rounded-[10px] border border-dashed border-[#26282D]">
                                        Your trainer has not added exercises to this plan yet.
                                    </div>
                                @endif
                            </div>
                        </section>
                    @endforeach
                @else
                    <div class="p-10 rounded-[10px] bg-[#141518] border border-[#26282D] text-center space-y-3">
                        <div class="w-12 h-12 rounded-[10px] bg-[#F5A524]/15 text-[#F5A524] flex items-center justify-center mx-auto text-xl border border-[#F5A524]/30">
                            <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9v6m3-8v10m12-10v10m3-8v6M6 12h12"/></svg>
                        </div>
                        <h4 class="text-base font-semibold text-white">No Workout Routine Assigned</h4>
                        <p class="text-xs text-slate-300 max-w-sm mx-auto leading-relaxed">Ask your gym trainer to prescribe a custom exercise routine suited to your fitness goals.</p>
                    </div>
                @endif
            </div>

            <!-- TAB 3: DIET & MEAL PLAN (REFINED PROFESSIONAL MEMBER INTERFACE) -->
            <div x-show="tab === 'diets'" x-cloak class="space-y-4" x-data="{ nutritionTab: 'current' }">
                @php
                    $dietDocuments = $publishedDietDocuments ?? collect();
                    $orderedMealPlans = $member->dietPlans->sortByDesc('id')->values();
                    $currentMealPlan = $orderedMealPlans->first();
                    $previousPlanCount = max(0, $orderedMealPlans->count() - 1) + max(0, $dietDocuments->count() - 1);
                @endphp
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-white tracking-tight">Nutrition</h2>
                    <p class="text-sm text-slate-300">Your personalized nutrition plans</p>
                </div>
                <div class="grid grid-cols-2 gap-1 rounded-[10px] border border-[#26282D] bg-[#141518] p-1">
                    <button type="button" @click="nutritionTab = 'current'" :aria-pressed="nutritionTab === 'current'" :class="nutritionTab === 'current' ? 'bg-[#F5A524] text-neutral-950' : 'text-slate-300'" class="min-h-11 rounded-lg px-2 text-sm font-semibold">My Plans</button>
                    <button type="button" @click="nutritionTab = 'previous'" :aria-pressed="nutritionTab === 'previous'" :class="nutritionTab === 'previous' ? 'bg-[#F5A524] text-neutral-950' : 'text-slate-300'" class="min-h-11 rounded-lg px-2 text-sm font-semibold">Previous Plans</button>
                </div>
                @foreach($dietDocuments as $document)
                    <section x-show="nutritionTab === '{{ $loop->first ? 'current' : 'previous' }}'" class="rounded-[10px] border border-[#26282D] bg-[#141518] p-4 space-y-4">
                        <div class="flex items-center gap-3">
                            <div class="w-11 h-11 rounded-lg bg-[#F5A524]/10 text-[#F5A524] flex items-center justify-center shrink-0">
                                <svg aria-hidden="true" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h6"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-medium text-slate-300">{{ $document->pdf_path ? 'PDF Plan' : 'Nutrition Plan' }}</p>
                                <h2 class="text-base font-semibold text-white break-words">{{ $document->title }}</h2>
                            </div>
                            @if($loop->first)<span class="text-xs font-medium text-emerald-400 shrink-0">Latest Plan</span>@endif
                        </div>
                        <p class="text-xs text-slate-300">Plan date: {{ $document->plan_date?->format('d M Y') ?? 'Not specified' }}</p>
                        <div class="flex gap-2">
                            <a href="{{ route('custom-diets.document', $document->id) }}" class="min-h-11 flex-1 flex items-center justify-center rounded-lg bg-[#F5A524] px-3 text-sm font-semibold text-neutral-950">View Diet Plan</a>
                            @if($document->pdf_path)
                                <a href="{{ route('custom-diets.pdf', $document->id) }}" aria-label="Download diet PDF" class="min-h-11 flex items-center justify-center gap-1 rounded-lg border border-[#373A41] px-3 text-xs font-medium text-white">
                                    <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/></svg>
                                    PDF
                                </a>
                            @endif
                        </div>
                    </section>
                @endforeach
                @if($previousPlanCount === 0)
                    <div x-show="nutritionTab === 'previous'" class="rounded-[10px] border border-[#26282D] bg-[#141518] p-6 text-center text-sm text-slate-300">No previous plans yet.</div>
                @endif
                @if($orderedMealPlans->isNotEmpty())
                    @foreach($orderedMealPlans as $diet)
                        @php
                            $targetCals = (int) ($diet->daily_calories ?? 2000);
                            $pGrams = (int) ($diet->protein_grams ?? 0);
                            $cGrams = (int) ($diet->carbs_grams ?? 0);
                            $fGrams = (int) ($diet->fat_grams ?? 0);

                            // Curated dish thumbnail lookup function for fitness meals
                            $resolveMealThumb = function($type, $name, $items) {
                                $haystack = strtolower($type . ' ' . $name . ' ' . $items);
                                if (str_contains($haystack, 'egg') || str_contains($haystack, 'omelet') || str_contains($haystack, 'breakfast') || str_contains($haystack, 'oat')) {
                                    return 'https://images.unsplash.com/photo-1525351484163-7529414344d8?w=240&auto=format&fit=crop&q=80';
                                }
                                if (str_contains($haystack, 'snack') || str_contains($haystack, 'fruit') || str_contains($haystack, 'apple') || str_contains($haystack, 'chana') || str_contains($haystack, 'nut')) {
                                    return 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=240&auto=format&fit=crop&q=80';
                                }
                                if (str_contains($haystack, 'chicken') || str_contains($haystack, 'fish') || str_contains($haystack, 'meat') || str_contains($haystack, 'lunch') || str_contains($haystack, 'rice')) {
                                    return 'https://images.unsplash.com/photo-1546793665-c74683f339c1?w=240&auto=format&fit=crop&q=80';
                                }
                                if (str_contains($haystack, 'shake') || str_contains($haystack, 'whey') || str_contains($haystack, 'protein') || str_contains($haystack, 'post') || str_contains($haystack, 'smoothie')) {
                                    return 'https://images.unsplash.com/photo-1553530666-ba11a7da3888?w=240&auto=format&fit=crop&q=80';
                                }
                                if (str_contains($haystack, 'dinner') || str_contains($haystack, 'paneer') || str_contains($haystack, 'roti') || str_contains($haystack, 'dal') || str_contains($haystack, 'tofu')) {
                                    return 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?w=240&auto=format&fit=crop&q=80';
                                }
                                return 'https://images.unsplash.com/photo-1498837167922-ddd27525d352?w=240&auto=format&fit=crop&q=80';
                            };

                            // Prepare meal collection with parsed items
                            $preparedMeals = [];
                            foreach ($diet->meals as $meal) {
                                $rawItems = $meal->items_description ?: ($meal->items ?: '');
                                $normalized = str_replace(["\r\n", "\r"], "\n", $rawItems);
                                if (!str_contains($normalized, "\n")) {
                                    $withBreaks = preg_replace('/(\d(?:\.\d+)?g\s*[PCF]|\bkcal)\s*(?=[A-Z0-9•\-\*])/u', "$1\n", $normalized);
                                    if (str_contains($withBreaks, "\n")) {
                                        $normalized = $withBreaks;
                                    } elseif (!preg_match('/kcal|\bg\s*[PCF]\b/ui', $normalized)) {
                                        $normalized = str_replace(',', "\n", $normalized);
                                    }
                                }
                                $parsedItems = [];
                                foreach (explode("\n", $normalized) as $line) {
                                    $clean = trim((string) preg_replace('/^[•\-\*]\s*/u', '', trim($line)));
                                    if ($clean !== '') {
                                        $parts = explode(' — ', $clean, 2);
                                        $fullTitle = trim($parts[0]);
                                        $macros = isset($parts[1]) ? trim($parts[1]) : null;

                                        // Split primary name and portion if parenthesis exist
                                        if (preg_match('/^([^\(]+)\s*(\(.+\))$/u', $fullTitle, $matches)) {
                                            $foodName = trim($matches[1]);
                                            $portionDesc = trim($matches[2]);
                                        } else {
                                            $foodName = $fullTitle;
                                            $portionDesc = '';
                                        }

                                        $parsedItems[] = [
                                            'name' => $foodName,
                                            'portion' => $portionDesc,
                                            'full_title' => $fullTitle,
                                            'macros' => $macros,
                                        ];
                                    }
                                }

                                $mealTimeFormatted = null;
                                if (!empty($meal->recommended_time)) {
                                    try {
                                        $mealTimeFormatted = \Carbon\Carbon::parse($meal->recommended_time)->format('h:i A');
                                    } catch (\Throwable $e) {
                                        $mealTimeFormatted = substr((string)$meal->recommended_time, 0, 5);
                                    }
                                } elseif (!empty($meal->meal_time)) {
                                    $mealTimeFormatted = $meal->meal_time;
                                }

                                $mealTypeRaw = strtolower((string) ($meal->meal_type ?? ''));
                                $typeLabel = match(true) {
                                    str_contains($mealTypeRaw, 'breakfast') => 'Breakfast',
                                    str_contains($mealTypeRaw, 'morning') || str_contains($mealTypeRaw, 'snack_1') => 'Mid-Morning Snack',
                                    str_contains($mealTypeRaw, 'lunch') => 'Lunch',
                                    str_contains($mealTypeRaw, 'evening') || str_contains($mealTypeRaw, 'pre') => 'Evening Snack',
                                    str_contains($mealTypeRaw, 'post') => 'Post-Workout Fuel',
                                    str_contains($mealTypeRaw, 'dinner') => 'Dinner',
                                    str_contains($mealTypeRaw, 'bed') || str_contains($mealTypeRaw, 'night') => 'Bedtime Recovery',
                                    default => ucwords(str_replace('_', ' ', $meal->meal_type ?: 'Meal')),
                                };

                                // Single clean display title (avoids duplicate breakfast/breakfast)
                                $displayTitle = (!empty($meal->meal_name) && strtolower(trim($meal->meal_name)) !== strtolower(trim($typeLabel)))
                                    ? $meal->meal_name
                                    : $typeLabel;

                                $thumb = $resolveMealThumb($mealTypeRaw, (string)$meal->meal_name, $rawItems);

                                $preparedMeals[] = [
                                    'id' => $meal->id,
                                    'name' => $displayTitle,
                                    'type' => $typeLabel,
                                    'time' => $mealTimeFormatted,
                                    'calories' => (int) ($meal->calories ?? 0),
                                    'protein' => (int) ($meal->protein_grams ?? 0),
                                    'carbs' => (int) ($meal->carbs_grams ?? 0),
                                    'fat' => (int) ($meal->fat_grams ?? 0),
                                    'image' => $thumb,
                                    'items' => $parsedItems,
                                    'items_count' => count($parsedItems),
                                    'guidelines' => $diet->guidelines ?? '',
                                ];
                            }
                        @endphp

                        <div x-show="nutritionTab === '{{ $loop->first ? 'current' : 'previous' }}'" class="rounded-[10px] bg-[#141518] border border-[#26282D] p-4 sm:p-6 shadow-none space-y-6"
                             x-data="{
                                dateOffset: 0,
                                eatenMap: {},
                                activeMealModal: null,
                                planTargetCals: {{ $targetCals }},
                                planTargetP: {{ $pGrams }},
                                planTargetC: {{ $cGrams }},
                                planTargetF: {{ $fGrams }},
                                mealsList: {{ Js::from($preparedMeals) }},

                                init() {
                                    this.loadEatenState();
                                },

                                get currentDisplayDate() {
                                    const d = new Date();
                                    d.setDate(d.getDate() + this.dateOffset);
                                    if (this.dateOffset === 0) return 'Today, ' + d.toLocaleDateString('en-US', { day: 'numeric', month: 'short' });
                                    if (this.dateOffset === -1) return 'Yesterday, ' + d.toLocaleDateString('en-US', { day: 'numeric', month: 'short' });
                                    if (this.dateOffset === 1) return 'Tomorrow, ' + d.toLocaleDateString('en-US', { day: 'numeric', month: 'short' });
                                    return d.toLocaleDateString('en-US', { weekday: 'short', day: 'numeric', month: 'short' });
                                },

                                get storageKey() {
                                    const d = new Date();
                                    d.setDate(d.getDate() + this.dateOffset);
                                    const dateKey = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                                    return 'gym_portal_eaten_{{ $member->id }}_' + dateKey;
                                },

                                loadEatenState() {
                                    try {
                                        const raw = localStorage.getItem(this.storageKey);
                                        this.eatenMap = raw ? JSON.parse(raw) : {};
                                    } catch (e) {
                                        this.eatenMap = {};
                                    }
                                },

                                saveEatenState() {
                                    try {
                                        localStorage.setItem(this.storageKey, JSON.stringify(this.eatenMap));
                                    } catch (e) {}
                                },

                                changeDay(delta) {
                                    this.dateOffset += delta;
                                    this.loadEatenState();
                                },

                                isEaten(mealId) {
                                    return !!this.eatenMap[mealId];
                                },

                                toggleEaten(mealId) {
                                    if (this.eatenMap[mealId]) {
                                        delete this.eatenMap[mealId];
                                    } else {
                                        this.eatenMap[mealId] = true;
                                    }
                                    this.saveEatenState();
                                },

                                get loggedTotals() {
                                    let cals = 0, p = 0, c = 0, f = 0, count = 0;
                                    this.mealsList.forEach(m => {
                                        if (this.isEaten(m.id)) {
                                            cals += m.calories || 0;
                                            p += m.protein || 0;
                                            c += m.carbs || 0;
                                            f += m.fat || 0;
                                            count++;
                                        }
                                    });
                                    const calsPct = this.planTargetCals > 0 ? Math.min(100, Math.round((cals / this.planTargetCals) * 100)) : 0;
                                    return { cals, p, c, f, count, calsPct };
                                },

                                openDetail(meal) {
                                    this.activeMealModal = meal;
                                },

                                closeDetail() {
                                    this.activeMealModal = null;
                                }
                             }">

                            <!-- 1. Header with Plan Title & Prescribed Badge -->
                            <div class="flex items-center justify-between gap-3 border-b border-[#26282D] pb-3 flex-wrap">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2.5 flex-wrap">
                                        <h3 class="text-xl sm:text-2xl font-semibold text-white tracking-tight truncate">{{ $diet->title }}</h3>
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase tracking-wider bg-[#F5A524]/15 text-[#F5A524] border border-[#F5A524]/30 shrink-0">
                                            {{ $loop->first ? 'Latest Plan' : 'Previous Plan' }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-300 mt-1 flex items-center gap-2">
                                        <span>Daily Meal Schedule &amp; Target Nutrition</span>
                                        @if($diet->start_date)
                                            <span class="text-slate-300">•</span>
                                            <span>Since {{ \Carbon\Carbon::parse($diet->start_date)->format('d M') }}</span>
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <!-- 2. Daily Nutrition Summary Card (Full Width, Balanced & Responsive) -->
                            <div class="p-4 sm:p-5 rounded-[10px] bg-[#0D0E10] border border-[#26282D] space-y-4 ">
                                <!-- Top row: Big Calories & Date Selector -->
                                <div class="flex items-start justify-between gap-3 flex-wrap">
                                    <div>
                                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block mb-1">Daily Target Consumption</span>
                                        <div class="flex items-baseline gap-2">
                                            <span class="text-2xl sm:text-3xl font-semibold text-white font-mono leading-none tracking-tight">
                                                <span x-text="loggedTotals.cals.toLocaleString()"></span>
                                            </span>
                                            <span class="text-sm sm:text-base font-semibold text-slate-300 font-mono">
                                                / {{ number_format($targetCals) }} kcal
                                            </span>
                                        </div>
                                        <span class="text-xs text-[#F5A524] font-medium block mt-1" 
                                              x-text="loggedTotals.count === 0 ? '0 of ' + mealsList.length + ' meals logged today' : (loggedTotals.count + ' of ' + mealsList.length + ' meals logged (' + loggedTotals.calsPct + '% completed)')">
                                        </span>
                                    </div>

                                    <!-- Date Switcher Pill -->
                                    <div class="flex items-center gap-1 p-1 rounded-[10px] bg-[#141518] border border-[#26282D]  shrink-0">
                                        <button type="button" @click="changeDay(-1)" class="w-8 h-8 rounded-lg hover:bg-neutral-800 text-slate-300 hover:text-white flex items-center justify-center transition-colors cursor-pointer" title="Previous Day">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                                        </button>
                                        <span class="px-3 py-1 text-xs font-semibold font-mono text-white tracking-tight cursor-default" x-text="currentDisplayDate"></span>
                                        <button type="button" @click="changeDay(1)" class="w-8 h-8 rounded-lg hover:bg-neutral-800 text-slate-300 hover:text-white flex items-center justify-center transition-colors cursor-pointer" title="Next Day">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <!-- Subtle Progress Bar -->
                                <div class="w-full bg-neutral-900 rounded-full h-2.5 overflow-hidden border border-[#26282D]">
                                    <div class="h-full rounded-full bg-[#F5A524] transition-all duration-300 "
                                         :style="'width: ' + loggedTotals.calsPct + '%'"></div>
                                </div>

                                <!-- Macro Grid: Equal Symmetrical 3-Column Responsive Fill -->
                                <div class="grid grid-cols-3 gap-2.5 sm:gap-3.5 pt-1">
                                    <!-- Protein -->
                                    <div class="p-3 sm:p-3.5 rounded-[10px] bg-blue-500/10 border border-blue-500/20 text-center">
                                        <span class="text-xs sm:text-xs font-semibold uppercase text-blue-400 tracking-wider block">Protein</span>
                                        <div class="text-base sm:text-xl font-semibold text-white font-mono mt-0.5">
                                            <span x-text="loggedTotals.p"></span><span class="text-xs text-blue-300/80 font-normal"> / {{ $pGrams }}g</span>
                                        </div>
                                        <span class="text-xs text-blue-300/70 block mt-0.5 font-medium">Muscle Growth</span>
                                    </div>

                                    <!-- Carbs -->
                                    <div class="p-3 sm:p-3.5 rounded-[10px] bg-emerald-500/10 border border-emerald-500/20 text-center">
                                        <span class="text-xs sm:text-xs font-semibold uppercase text-emerald-400 tracking-wider block">Carbs</span>
                                        <div class="text-base sm:text-xl font-semibold text-white font-mono mt-0.5">
                                            <span x-text="loggedTotals.c"></span><span class="text-xs text-emerald-300/80 font-normal"> / {{ $cGrams }}g</span>
                                        </div>
                                        <span class="text-xs text-emerald-300/70 block mt-0.5 font-medium">Energy Fuel</span>
                                    </div>

                                    <!-- Fats -->
                                    <div class="p-3 sm:p-3.5 rounded-[10px] bg-rose-500/10 border border-rose-500/20 text-center">
                                        <span class="text-xs sm:text-xs font-semibold uppercase text-rose-400 tracking-wider block">Fats</span>
                                        <div class="text-base sm:text-xl font-semibold text-white font-mono mt-0.5">
                                            <span x-text="loggedTotals.f"></span><span class="text-xs text-rose-300/80 font-normal"> / {{ $fGrams }}g</span>
                                        </div>
                                        <span class="text-xs text-rose-300/70 block mt-0.5 font-medium">Healthy Joints</span>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. Refined Meal List (Clean, Bold, Perfectly Aligned) -->
                            <div class="space-y-3.5 pt-1">
                                <div class="flex items-center justify-between">
                                    <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-300 flex items-center gap-2">
                                        <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 3v7a3 3 0 0 0 6 0V3M7 3v18m13-18c-3 2-4 6-4 10h4m0-10v18"/></svg></span>
                                        <span>Today's Meal Schedule</span>
                                    </h4>
                                    <span class="text-xs font-mono font-semibold text-slate-300">
                                        {{ count($preparedMeals) }} {{ count($preparedMeals) === 1 ? 'Meal' : 'Meals' }}
                                    </span>
                                </div>

                                @if(!empty($preparedMeals))
                                    <div class="space-y-3">
                                        @foreach($preparedMeals as $meal)
                                            <!-- Meal Card: Thumbnail + Clean Title & Time + Nutrition Strip + 44px Checkmark -->
                                            <div class="group rounded-[10px] bg-[#0D0E10] border border-[#26282D] hover:border-[#F5A524]/40 p-3.5 sm:p-4 transition-all  space-y-3 cursor-pointer"
                                                 :class="isEaten({{ $meal['id'] }}) ? 'border-emerald-500/50 bg-emerald-500/[0.03]' : ''"
                                                 @click="openDetail(mealsList.find(m => m.id === {{ $meal['id'] }}))">

                                                <!-- Top Row: Thumbnail + Single Title with Time + Checkmark Button -->
                                                <div class="flex items-center gap-3.5 sm:gap-4">
                                                    <!-- Food Thumbnail (56px) with rounded corners & fallback -->
                                                    <div class="relative w-14 h-14 sm:w-16 sm:h-16 rounded-[10px] sm:rounded-[10px] overflow-hidden bg-[#141518] border border-[#26282D] shrink-0 ">
                                                        <img src="{{ $meal['image'] }}" 
                                                             alt="{{ $meal['name'] }}" 
                                                             loading="lazy"
                                                             class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105"
                                                             onerror="this.onerror=null; this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');">
                                                        <div class="hidden w-full h-full flex items-center justify-center text-xl bg-[#141518]">
                                                            <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 3v7a3 3 0 0 0 6 0V3M7 3v18m13-18c-3 2-4 6-4 10h4m0-10v18"/></svg>
                                                        </div>

                                                        <!-- Eaten Checkmark Overlay Badge -->
                                                        <div x-show="isEaten({{ $meal['id'] }})" x-cloak
                                                             class="absolute inset-0 bg-emerald-950/80 flex items-center justify-center text-white transition-opacity">
                                                            <div class="w-6 h-6 rounded-full bg-emerald-500 text-neutral-950 flex items-center justify-center text-xs font-semibold shadow-none">✓</div>
                                                        </div>
                                                    </div>

                                                    <!-- Center Column: Single Title + Inline Time + Food Items Preview -->
                                                    <div class="min-w-0 flex-1">
                                                        <!-- Single Meal Name with Time right next to it -->
                                                        <div class="flex items-center gap-2 flex-wrap">
                                                            <h5 class="text-base sm:text-lg font-semibold text-white tracking-tight group-hover:text-[#F5A524] transition-colors leading-tight">
                                                                {{ $meal['name'] }}
                                                            </h5>
                                                            @if(!empty($meal['time']))
                                                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-[#141518] border border-neutral-700/80 text-xs font-semibold font-mono text-[#F5A524] shrink-0">
                                                                    <svg class="w-3 h-3 text-[#F5A524]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                                    {{ $meal['time'] }}
                                                                </span>
                                                            @endif
                                                        </div>

                                                        <!-- Food Items Portion Preview -->
                                                        <p class="text-xs text-slate-300 mt-1 line-clamp-1 leading-relaxed">
                                                            {{ implode(' • ', array_map(fn($it) => $it['name'], array_slice($meal['items'], 0, 3))) }}
                                                            @if(count($meal['items']) > 3)
                                                                <span class="text-slate-300">+{{ count($meal['items']) - 3 }} more</span>
                                                            @endif
                                                        </p>
                                                    </div>

                                                    <!-- Separate 'Mark as eaten' action button (>=44px touch target) -->
                                                    <button type="button" 
                                                            @click.stop="toggleEaten({{ $meal['id'] }})"
                                                            :class="isEaten({{ $meal['id'] }}) 
                                                                ? 'bg-emerald-500 text-neutral-950 shadow-none shadow-emerald-500/25 ring-2 ring-emerald-400' 
                                                                : 'bg-[#141518] text-slate-300 hover:text-white border border-neutral-700/80 hover:border-neutral-500'"
                                                            class="w-11 h-11 rounded-[10px] flex items-center justify-center transition-all cursor-pointer shrink-0 ml-auto"
                                                            :title="isEaten({{ $meal['id'] }}) ? 'Marked as eaten (click to undo)' : 'Mark as eaten'">
                                                        <svg class="w-5 h-5 transition-transform" :class="isEaten({{ $meal['id'] }}) ? 'scale-110' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                                        </svg>
                                                    </button>
                                                </div>

                                                <!-- Bottom Nutrition Strip: BIG, PROMINENT, CLEARLY ALIGNED -->
                                                <div class="pt-2.5 border-t border-[#26282D]/80 flex items-center justify-between gap-3 text-xs flex-wrap">
                                                    <div class="flex items-center gap-3 sm:gap-4 font-mono flex-wrap">
                                                        <!-- Calories -->
                                                        <div class="flex items-center gap-1.5 text-white font-semibold text-sm sm:text-base">
                                                            <span class="text-amber-400 text-sm"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c1 5 6 6 6 12a6 6 0 1 1-12 0c0-3 2-5 4-7 0 3 1 4 2 4 2-3 1-6 0-9z"/></svg></span>
                                                            <span>{{ number_format($meal['calories']) }}</span>
                                                            <span class="text-xs text-amber-400 font-semibold">kcal</span>
                                                        </div>

                                                        <span class="text-neutral-700 hidden sm:inline">•</span>

                                                        <!-- Protein -->
                                                        <div class="flex items-center gap-1 text-xs sm:text-sm font-semibold">
                                                            <span class="text-slate-300 text-xs">Prot:</span>
                                                            <span class="text-blue-400 font-mono font-semibold">{{ $meal['protein'] }}g</span>
                                                        </div>

                                                        <span class="text-neutral-700 hidden sm:inline">•</span>

                                                        <!-- Carbs -->
                                                        <div class="flex items-center gap-1 text-xs sm:text-sm font-semibold">
                                                            <span class="text-slate-300 text-xs">Carb:</span>
                                                            <span class="text-emerald-400 font-mono font-semibold">{{ $meal['carbs'] }}g</span>
                                                        </div>

                                                        <span class="text-neutral-700 hidden sm:inline">•</span>

                                                        <!-- Fats -->
                                                        <div class="flex items-center gap-1 text-xs sm:text-sm font-semibold">
                                                            <span class="text-slate-300 text-xs">Fat:</span>
                                                            <span class="text-rose-400 font-mono font-semibold">{{ $meal['fat'] }}g</span>
                                                        </div>
                                                    </div>

                                                    <span class="text-xs text-[#F5A524] font-semibold group-hover:underline flex items-center gap-1">
                                                        <span>Details</span>
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                                    </span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <div class="py-8 text-center text-xs text-slate-300 bg-[#0D0E10]/50 rounded-[10px] border border-dashed border-[#26282D]">
                                        No meals scheduled in this plan yet.
                                    </div>
                                @endif
                            </div>

                            <!-- 4. Guidelines / Advice from Trainer or Nutritionist -->
                            @if(!empty($diet->guidelines))
                                <div class="p-4 sm:p-5 rounded-[10px] bg-[#F5A524]/5 border border-[#F5A524]/20 space-y-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-base"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18h6m-5 3h4M8 14a6 6 0 1 1 8 0l-1 2H9z"/></svg></span>
                                        <span class="font-semibold uppercase tracking-wider text-xs text-[#F5A524]">Notes from Trainer / Nutritionist:</span>
                                    </div>
                                    <p class="text-xs text-slate-300 leading-relaxed pl-6">
                                        {{ $diet->guidelines }}
                                    </p>
                                </div>
                            @endif

                            <!-- 5. Accessible Meal Details Bottom Sheet / Modal (Refined Professional UI/UX) -->
                            <div x-show="activeMealModal" x-cloak 
                                 class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/85 transition-opacity"
                                 @keydown.escape.window="closeDetail()">
                                
                                <div class="w-full max-w-lg rounded-t-3xl sm:rounded-[10px] bg-[#13161C] border border-[#26282D]/90 shadow-none flex flex-col max-h-[92vh] overflow-hidden"
                                     @click.away="closeDetail()">
                                    
                                    <!-- Mobile Drag Handle Indicator -->
                                    <div class="pt-3 pb-1 flex justify-center sm:hidden shrink-0">
                                        <div class="w-10 h-1 rounded-full bg-neutral-700/80"></div>
                                    </div>

                                    <!-- Scrollable Modal Content -->
                                    <div class="p-5 sm:p-6 overflow-y-auto space-y-5">
                                        
                                        <!-- Header: Photo Thumbnail, Title & Timing -->
                                        <div class="flex items-start justify-between gap-3 pb-4 border-b border-[#26282D]/80">
                                            <div class="flex items-center gap-3.5 min-w-0">
                                                <div class="w-16 h-16 sm:w-18 sm:h-18 rounded-[10px] overflow-hidden bg-[#0D0E10] border border-[#26282D] shrink-0 shadow-none relative">
                                                    <img :src="activeMealModal?.image" 
                                                         :alt="activeMealModal?.name" 
                                                         class="w-full h-full object-cover">
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <h3 class="text-lg sm:text-xl font-semibold text-white tracking-tight leading-tight truncate" x-text="activeMealModal?.name"></h3>
                                                        <template x-if="activeMealModal?.time">
                                                            <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold font-mono bg-[#1A1E26] text-[#F5A524] border border-neutral-700/80 shrink-0 flex items-center gap-1">
                                                                <svg class="w-3 h-3 text-[#F5A524]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                                <span x-text="activeMealModal?.time"></span>
                                                            </span>
                                                        </template>
                                                    </div>
                                                    <span class="text-xs text-slate-300 mt-1 block font-medium" x-text="activeMealModal?.type"></span>
                                                </div>
                                            </div>

                                            <button type="button" @click="closeDetail()" class="w-9 h-9 rounded-[10px] text-slate-300 hover:text-white hover:bg-neutral-800 flex items-center justify-center transition-colors cursor-pointer shrink-0" title="Close">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        </div>

                                        <!-- Total Nutrition Cards (Balanced 4-column responsive grid) -->
                                        <div class="grid grid-cols-4 gap-2 text-center">
                                            <div class="p-3 rounded-[10px] bg-[#0D0E10] border border-[#26282D]">
                                                <span class="text-xs font-semibold text-amber-400 block uppercase tracking-wider">Calories</span>
                                                <span class="text-base sm:text-lg font-semibold text-white font-mono block mt-1" x-text="activeMealModal?.calories ? activeMealModal.calories + ' kcal' : '—'"></span>
                                            </div>
                                            <div class="p-3 rounded-[10px] bg-[#0D0E10] border border-[#26282D]">
                                                <span class="text-xs font-semibold text-blue-400 block uppercase tracking-wider">Protein</span>
                                                <span class="text-base sm:text-lg font-semibold text-white font-mono block mt-1" x-text="activeMealModal?.protein ? activeMealModal.protein + 'g' : '—'"></span>
                                            </div>
                                            <div class="p-3 rounded-[10px] bg-[#0D0E10] border border-[#26282D]">
                                                <span class="text-xs font-semibold text-emerald-400 block uppercase tracking-wider">Carbs</span>
                                                <span class="text-base sm:text-lg font-semibold text-white font-mono block mt-1" x-text="activeMealModal?.carbs ? activeMealModal.carbs + 'g' : '—'"></span>
                                            </div>
                                            <div class="p-3 rounded-[10px] bg-[#0D0E10] border border-[#26282D]">
                                                <span class="text-xs font-semibold text-rose-400 block uppercase tracking-wider">Fats</span>
                                                <span class="text-base sm:text-lg font-semibold text-white font-mono block mt-1" x-text="activeMealModal?.fat ? activeMealModal.fat + 'g' : '—'"></span>
                                            </div>
                                        </div>

                                        <!-- Food Items & Portions Section -->
                                        <div class="space-y-3 pt-1">
                                            <div class="flex items-center justify-between">
                                                <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-300 flex items-center gap-2">
                                                    <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h18a9 9 0 0 1-18 0zm9-2V3m0 6 5-5M12 9 7 4"/></svg></span>
                                                    <span>Food Items &amp; Portions</span>
                                                </h4>
                                                <span class="text-xs font-mono font-semibold text-[#F5A524]" x-text="(activeMealModal?.items?.length || 0) + ' items'"></span>
                                            </div>

                                            <!-- Item Cards with High-End Layout -->
                                            <div class="space-y-2">
                                                <template x-for="(food, fIdx) in (activeMealModal?.items || [])" :key="fIdx">
                                                    <div class="p-3 sm:p-3.5 rounded-[10px] bg-[#0D0E10] border border-[#26282D]/90 hover:border-neutral-700 transition-all flex items-center justify-between gap-3 ">
                                                        <div class="flex items-start gap-3 min-w-0 flex-1">
                                                            <span class="w-5 h-5 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-xs font-semibold shrink-0 mt-0.5 ">✓</span>
                                                            <div class="min-w-0 flex-1">
                                                                <span class="font-semibold text-sm text-white block leading-snug" x-text="food.name"></span>
                                                                <template x-if="food.portion">
                                                                    <span class="text-xs text-slate-300 block mt-0.5 font-medium leading-relaxed" x-text="food.portion"></span>
                                                                </template>
                                                            </div>
                                                        </div>
                                                        
                                                        <template x-if="food.macros">
                                                            <div class="px-2.5 py-1 rounded-[10px] bg-[#1A1E26] border border-[#26282D] text-right shrink-0">
                                                                <span class="text-xs font-mono font-semibold text-[#F5A524] block" x-text="food.macros"></span>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>
                                                <template x-if="!activeMealModal?.items || activeMealModal?.items.length === 0">
                                                    <div class="text-xs text-slate-300 italic py-4 text-center bg-[#0D0E10] rounded-[10px] border border-[#26282D]">
                                                        No specific ingredients listed.
                                                    </div>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- Content Beneath Food Items: Preparation Notes & Trainer Advice -->
                                        <div class="space-y-3 pt-2 border-t border-[#26282D]/80">
                                            <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-300 flex items-center gap-2">
                                                <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18h6m-5 3h4M8 14a6 6 0 1 1 8 0l-1 2H9z"/></svg></span>
                                                <span>Preparation &amp; Trainer Advice</span>
                                            </h4>

                                            <div class="p-4 rounded-[10px] bg-[#0D0E10] border border-[#F5A524]/20 space-y-2.5">
                                                <div class="flex items-start gap-3">
                                                    <span class="w-8 h-8 rounded-[10px] bg-[#F5A524]/15 text-[#F5A524] flex items-center justify-center text-sm shrink-0 border border-[#F5A524]/30 font-semibold">
                                                        PT
                                                    </span>
                                                    <div class="min-w-0 flex-1">
                                                        <span class="text-xs font-semibold text-white block">Certified Coach Guidance</span>
                                                        <p class="text-xs text-slate-300 mt-1 leading-relaxed" 
                                                           x-text="activeMealModal?.guidelines ? activeMealModal.guidelines : 'Cook with minimal processed oils. Ensure proper hydration with 400–500ml water before or after eating to maximize nutrient absorption and lean muscle recovery.'">
                                                        </p>
                                                    </div>
                                                </div>

                                                <!-- Hydration Pill Strip -->
                                                <div class="pt-2 border-t border-[#26282D]/80 flex items-center gap-2 text-xs text-sky-300">
                                                    <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c4 5 6 8 6 11a6 6 0 0 1-12 0c0-3 2-6 6-11z"/></svg></span>
                                                    <span>Keep at least 20 minutes gap between meal and cold water intake.</span>
                                                </div>
                                            </div>
                                        </div>

                                    </div>

                                    <!-- Sticky Bottom Action Footer -->
                                    <div class="p-4 sm:p-5 bg-[#0D0E10] border-t border-[#26282D] flex items-center gap-3 shrink-0">
                                        <button type="button" 
                                                @click="toggleEaten(activeMealModal.id)"
                                                :class="isEaten(activeMealModal?.id) 
                                                    ? 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-emerald-500/25 ring-2 ring-emerald-400' 
                                                    : 'bg-[#F5A524] hover:bg-[#d6ba93] text-neutral-950 '"
                                                class="flex-1 py-3.5 px-5 rounded-[10px] text-xs sm:text-sm font-semibold transition-all flex items-center justify-center gap-2 cursor-pointer shadow-none">
                                            <template x-if="isEaten(activeMealModal?.id)">
                                                <span class="flex items-center gap-2">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                    <span>✓ Completed Today (Tap to Undo)</span>
                                                </span>
                                            </template>
                                            <template x-if="!isEaten(activeMealModal?.id)">
                                                <span class="flex items-center gap-2">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                    <span>Mark as Eaten Today</span>
                                                </span>
                                            </template>
                                        </button>
                                        <button type="button" @click="closeDetail()" class="min-h-11 py-3.5 px-5 rounded-[10px] bg-neutral-800 hover:bg-neutral-700 text-white text-xs sm:text-sm font-semibold transition-colors cursor-pointer shrink-0">
                                            Close
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                @elseif($dietDocuments->isEmpty())
                    <div x-show="nutritionTab === 'current'" class="p-12 rounded-[10px] bg-[#141518] border border-[#26282D] text-center space-y-3">
                        <div class="w-14 h-14 rounded-[10px] bg-[#F5A524]/15 text-[#F5A524] flex items-center justify-center mx-auto text-2xl border border-[#F5A524]/30 shadow-none">
                            <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h18a9 9 0 0 1-18 0zm9-2V3m0 6 5-5M12 9 7 4"/></svg>
                        </div>
                        <h4 class="text-lg font-semibold text-white">No Diet Plan Assigned</h4>
                        <p class="text-xs text-slate-300 max-w-sm mx-auto leading-relaxed">
                            Ask your gym trainer or certified nutritionist to create and assign a tailored meal schedule suited to your transformation goals.
                        </p>
                    </div>
                @endif
            </div>
</div>