            <div x-show="tab === 'workouts'" x-cloak class="space-y-5">
                <h2 class="text-lg font-semibold member-text-fg tracking-tight">Workout</h2>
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
                                 class="rounded-[10px] member-bg-surface border member-border-line shadow-none overflow-hidden">

                            <!-- Luxury Champagne Stealth Hero Header -->
                            <header class="relative overflow-hidden border-b member-border-line border-t-2 member-border-top-brand member-bg-surface p-5 sm:p-6 space-y-5">
                                

                                <div class="relative flex flex-wrap items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full member-bg-brand-15 member-text-accent border member-border-brand-30 text-xs font-semibold  tracking-wide">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 "></span>
                                        Active Training Plan
                                    </span>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        @if($plan->trainer)
                                            <span class="px-2.5 py-1 rounded-[10px] member-bg-canvas-80 border member-border-line text-xs font-semibold member-text-muted">
                                                Coach: <span class="member-text-fg">{{ $plan->trainer->full_name ?? $plan->trainer->name }}</span>
                                            </span>
                                        @endif
                                        <span class="px-2.5 py-1 rounded-[10px] member-bg-canvas-80 border member-border-line text-xs font-semibold   member-text-accent">
                                            {{ ucfirst($plan->level ?? 'Custom') }}
                                        </span>
                                    </div>
                                </div>

                                <div class="relative space-y-1.5">
                                    <h3 class="text-xl sm:text-2xl font-semibold tracking-tight member-text-fg leading-tight break-words">{{ $plan->title }}</h3>
                                    <div class="flex flex-wrap items-center gap-2 text-xs member-text-muted">
                                        <span class="inline-flex items-center gap-1 member-text-muted font-semibold">
                                            {{ ucwords(str_replace('_', ' ', $plan->goal ?? 'Strength & Conditioning')) }}
                                        </span>
                                        @if($plan->start_date)
                                            <span class="member-text-muted">&bull;</span>
                                            <span>Started {{ \Carbon\Carbon::parse($plan->start_date)->format('d M Y') }}</span>
                                        @endif
                                    </div>
                                </div>

                                <!-- 4-Tile Athletic KPI Strip -->
                                <div class="relative grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    <div class="rounded-[10px] member-bg-canvas-85 border member-border-line-90 p-3">
                                        <div class="text-xs font-semibold   member-text-muted">Days / Wk</div>
                                        <div class="mt-0.5 text-xl font-semibold member-text-fg tabular-nums">{{ count($workoutDays) }}</div>
                                    </div>
                                    <div class="rounded-[10px] member-bg-canvas-85 border member-border-line-90 p-3">
                                        <div class="text-xs font-semibold   member-text-muted">Split Exercises</div>
                                        <div class="mt-0.5 text-xl font-semibold member-text-accent tabular-nums" x-text="activeDayMeta.count">0</div>
                                    </div>
                                    <div class="rounded-[10px] member-bg-canvas-85 border member-border-line-90 p-3">
                                        <div class="text-xs font-semibold   member-text-muted">Total Sets</div>
                                        <div class="mt-0.5 text-xl font-semibold member-text-fg tabular-nums" x-text="activeDayMeta.sets">0</div>
                                    </div>
                                    <div class="rounded-[10px] member-bg-canvas-85 border member-border-line-90 p-3">
                                        <div class="text-xs font-semibold   member-text-muted">Est. Session</div>
                                        <div class="mt-0.5 text-xl font-semibold member-text-fg tabular-nums" x-text="'~' + activeDayMeta.estMinutes + 'm'">~0m</div>
                                    </div>
                                </div>

                                <!-- Live Daily Workout Progress Bar -->
                                @if(count($workoutDays))
                                    <div class="relative rounded-[10px] member-bg-canvas-75 border member-border-line p-3.5 sm:p-4 space-y-2.5">
                                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <div class="flex items-center gap-2">
                                                <span class="font-semibold member-text-muted" x-text="activeDayMeta.label + ' Progress'"></span>
                                                <span class="font-semibold member-text-accent tabular-nums" x-text="activeDayDoneCount + ' / ' + activeDayMeta.count + ' (' + activeDayProgressPct + '%)'"></span>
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
                                                        class="px-2 py-1 rounded-lg member-bg-raised-80 hover:member-bg-raised text-xs font-semibold member-text-muted hover:member-text-fg cursor-pointer transition-colors">
                                                    Reset
                                                </button>
                                            </div>
                                        </div>
                                        <div class="h-2 w-full rounded-full member-bg-raised overflow-hidden">
                                            <div class="h-full rounded-full member-bg-brand transition-all duration-300"
                                                 :style="'width: ' + activeDayProgressPct + '%'"></div>
                                        </div>
                                    </div>
                                @endif
                            </header>

                            <!-- Workout Body -->
                            <div class="p-4 sm:p-6 space-y-5 member-bg-raised">

                                <!-- Coach's Instructions Callout -->
                                @if(!empty($plan->notes))
                                    <div x-data="{ expandedNotes: false }" class="rounded-[10px] member-bg-brand-5 border member-border-brand-20 p-4 space-y-1.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs font-semibold  tracking-wide member-text-accent">Coach's Notes &amp; Focus</span>
                                            @if(strlen($plan->notes) > 130)
                                                <button type="button" @click="expandedNotes = !expandedNotes" class="text-xs font-semibold member-text-accent underline cursor-pointer" x-text="expandedNotes ? 'Show less' : 'Read full'"></button>
                                            @endif
                                        </div>
                                        <p class="text-xs member-text-muted leading-relaxed" :class="expandedNotes ? '' : 'line-clamp-3'">{{ $plan->notes }}</p>
                                    </div>
                                @endif

                                <!-- Live Rest Timer Countdown Banner -->
                                <div x-show="restLeft > 0" x-cloak class="rounded-[10px] border member-border-brand-50 member-bg-surface p-4 shadow-none space-y-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <span class="text-xs font-semibold  tracking-wide member-text-accent block">⏱ Rest Timer Active</span>
                                            <p class="text-xs font-semibold member-text-muted truncate mt-0.5" x-text="restExerciseName"></p>
                                        </div>
                                        <div class="text-3xl font-semibold tabular-nums font-mono member-text-fg shrink-0" role="timer"
                                             x-text="Math.floor(restLeft / 60) + ':' + String(restLeft % 60).padStart(2, '0')"></div>
                                    </div>
                                    <div class="h-1.5 w-full rounded-full member-bg-raised overflow-hidden">
                                        <div class="h-full member-bg-brand transition-all duration-200"
                                             :style="'width: ' + (restTotal > 0 ? Math.min(100, Math.round((restLeft / restTotal) * 100)) : 0) + '%'"></div>
                                    </div>
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button" @click="adjustRest(-15)" class="px-3 py-1.5 rounded-[10px] member-bg-canvas border member-border-line text-xs font-semibold member-text-muted hover:member-border-brand-50 cursor-pointer">-15s</button>
                                        <button type="button" @click="adjustRest(15)" class="px-3 py-1.5 rounded-[10px] member-bg-canvas border member-border-line text-xs font-semibold member-text-muted hover:member-border-brand-50 cursor-pointer">+15s</button>
                                        <button type="button" @click="stopRest()" class="px-4 py-1.5 rounded-[10px] member-bg-brand member-text-on-brand text-xs font-semibold hover:member-bg-brand-hover cursor-pointer">Skip Rest</button>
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
                                                    :class="workoutDay === '{{ $day }}' ? 'member-bg-brand member-text-on-brand member-border-brand shadow-none ' : 'member-bg-surface member-text-muted member-border-line hover:member-border-line'"
                                                    class="min-w-[88px] shrink-0 rounded-[10px] border px-3.5 py-2.5 text-center transition-all cursor-pointer relative">
                                                @if($isTodayDay)
                                                    <span :class="workoutDay === '{{ $day }}' ? 'member-bg-raised member-text-accent' : 'member-bg-brand-20 member-text-accent'"
                                                          class="inline-block px-1.5 py-0.5 rounded-md text-xs font-semibold  tracking-wide mb-1">Today</span>
                                                @endif
                                                <span class="block text-xs font-semibold  ">{{ strlen($day) <= 9 ? substr(ucfirst(str_replace('_', ' ', $day)), 0, 3) : ucwords(str_replace('_', ' ', $day)) }}</span>
                                                <span :class="workoutDay === '{{ $day }}' ? 'member-text-on-brand font-semibold' : (dayDoneCount('{{ $day }}') === {{ $workoutGroups[$day]->count() }} && {{ $workoutGroups[$day]->count() }} > 0 ? 'text-emerald-400 font-semibold' : 'member-text-muted')"
                                                      class="mt-0.5 block text-xs tabular-nums"
                                                      x-text="(dayDoneCount('{{ $day }}') === {{ $workoutGroups[$day]->count() }} && {{ $workoutGroups[$day]->count() }} > 0 ? '✓ ' : '') + dayDoneCount('{{ $day }}') + '/{{ $workoutGroups[$day]->count() }}'"></span>
                                            </button>
                                        @endforeach
                                    </div>

                                    <!-- Search Inside Selected Split -->
                                    <div class="flex items-center gap-2.5 rounded-[10px] border member-border-line member-bg-canvas px-3.5 focus-within:member-border-brand-60 transition-colors">
                                        <svg aria-hidden="true" class="w-4 h-4 shrink-0 member-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="10" cy="10" r="6" stroke-width="1.8"/><path d="m15 15 5 5" stroke-width="1.8"/></svg>
                                        <input type="search" aria-label="Search exercises in this split" x-model="search" placeholder="Search exercises in this split..." class="min-w-0 w-full bg-transparent py-2.5 text-xs member-text-fg placeholder:member-text-muted focus:outline-none">
                                        <button type="button" x-show="search.trim()" x-cloak @click="search = ''" class="text-xs member-text-muted hover:member-text-fg px-1 cursor-pointer">✕</button>
                                    </div>

                                    <!-- Day Exercise Cards -->
                                    @foreach($workoutDays as $day)
                                        <div x-show="workoutDay === '{{ $day }}'" x-cloak class="space-y-3">
                                            <div class="flex items-center justify-between gap-3">
                                                <h4 class="text-xs font-semibold  tracking-wide member-text-fg">{{ ucwords(str_replace('_', ' ', $day)) }} Routine</h4>
                                                <span class="text-xs member-text-muted font-medium">Tap check to track sets</span>
                                            </div>

                                            <div x-data="{ names: {{ Js::from($workoutGroups[$day]->pluck('exercise_name')->values()) }} }"
                                                 x-show="search.trim() && !names.some(name => name.toLowerCase().includes(search.trim().toLowerCase()))"
                                                 x-cloak
                                                 class="rounded-[10px] border border-dashed member-border-line member-bg-surface-50 p-6 text-center space-y-2">
                                                <p class="text-xs member-text-muted">No matching exercises found in {{ ucwords(str_replace('_', ' ', $day)) }}.</p>
                                                <button type="button" @click="search = ''" class="px-3 py-1.5 rounded-[10px] member-bg-brand-15 member-text-accent text-xs font-semibold cursor-pointer">Clear Search</button>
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
                                                         :class="isDone({{ $exId }}) ? 'border-emerald-500/40 bg-emerald-950/15' : 'member-border-line member-bg-surface hover:member-border-line'"
                                                         class="rounded-[10px] border p-4 sm:p-5 space-y-3.5 transition-all ">

                                                    <!-- Top Row: Done Toggle + Number + Title + Badges -->
                                                    <div class="flex items-start justify-between gap-3">
                                                        <div class="flex items-start gap-3 min-w-0">
                                                            <button type="button"
                                                                    @click="toggleDone({{ $exId }})"
                                                                    :aria-pressed="isDone({{ $exId }})"
                                                                    title="Mark exercise complete"
                                                                    :class="isDone({{ $exId }}) ? 'bg-emerald-500 border-emerald-400 text-neutral-950 shadow-none shadow-emerald-500/20' : 'member-bg-canvas member-border-line member-text-muted hover:member-border-brand'"
                                                                    class="w-9 h-9 rounded-[10px] border flex items-center justify-center shrink-0 font-semibold text-sm transition-all cursor-pointer mt-0.5">
                                                                <span x-show="isDone({{ $exId }})" x-cloak>✓</span>
                                                                <span x-show="!isDone({{ $exId }})" class="font-mono text-xs member-text-accent">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                                            </button>

                                                            <div class="min-w-0 space-y-1">
                                                                <h5 :class="isDone({{ $exId }}) ? 'line-through member-text-muted' : 'member-text-fg'"
                                                                    class="text-sm sm:text-base font-semibold leading-snug break-words transition-colors">
                                                                    {{ $ex->exercise_name }}
                                                                </h5>
                                                                <div class="flex flex-wrap items-center gap-1.5">
                                                                    @if($matchedLib)
                                                                        <span class="px-2 py-0.5 rounded-md member-bg-canvas border member-border-line text-xs font-semibold member-text-muted">
                                                                            {{ $matchedLib['category'] }} &middot; {{ $matchedLib['equipment'] }}
                                                                        </span>
                                                                    @endif
                                                                    @if($ex->weight)
                                                                        <span class="px-2 py-0.5 rounded-md member-bg-brand-10 border member-border-brand-25 text-xs font-semibold member-text-accent">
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
                                                    <dl class="grid grid-cols-3 gap-2 rounded-[10px] border member-border-line-90 member-bg-canvas p-3">
                                                        <div class="text-center border-r member-border-line-80 pr-2">
                                                            <dt class="text-xs font-semibold   member-text-muted">{{ $ex->tracking_type === 'time' ? 'Rounds' : 'Sets' }}</dt>
                                                            <dd class="mt-0.5 text-base font-semibold tabular-nums font-mono member-text-accent">{{ $ex->sets }}</dd>
                                                        </div>
                                                        <div class="text-center border-r member-border-line-80 px-2">
                                                            <dt class="text-xs font-semibold   member-text-muted">{{ $ex->tracking_type === 'time' ? 'Duration' : 'Reps' }}</dt>
                                                            <dd class="mt-0.5 text-base font-semibold tabular-nums font-mono member-text-fg">{{ $volumeValue }}</dd>
                                                        </div>
                                                        <div class="text-center pl-2">
                                                            <dt class="text-xs font-semibold   member-text-muted">Rest</dt>
                                                            <dd class="mt-0.5 text-base font-semibold tabular-nums font-mono member-text-muted">{{ ($ex->rest_seconds ?? 0) > 0 ? $ex->rest_seconds . 's' : '—' }}</dd>
                                                        </div>
                                                    </dl>

                                                    <!-- Balanced Action Buttons Row -->
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        @if(($ex->rest_seconds ?? 0) > 0)
                                                            <button type="button"
                                                                    @click="startRest({{ (int) $ex->rest_seconds }}, {{ Js::from($ex->exercise_name) }})"
                                                                    class="flex-1 min-w-[120px] py-2.5 px-3 rounded-[10px] member-bg-canvas hover:member-bg-raised border member-border-brand-30 text-xs font-semibold member-text-accent flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                                                                <span>⏱</span>
                                                                <span>Start {{ $ex->rest_seconds }}s Rest</span>
                                                            </button>
                                                        @endif

                                                        @if($videoPayload)
                                                            <button type="button"
                                                                    @click="openExerciseVideo({{ Js::from($videoPayload) }})"
                                                                    class="min-h-11 flex-1 min-w-[130px] py-2.5 px-3 rounded-[10px] member-bg-brand hover:member-bg-brand-hover member-text-on-brand text-xs font-semibold shadow-none  flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                                                                <span>▶</span>
                                                                <span>Watch Form Video</span>
                                                            </button>
                                                        @endif

                                                        <button type="button"
                                                                @click="toggleDone({{ $exId }})"
                                                                :aria-pressed="isDone({{ $exId }})"
                                                                :class="isDone({{ $exId }}) ? 'bg-emerald-500 text-neutral-950 border-emerald-400 shadow-none shadow-emerald-500/20' : 'member-bg-canvas hover:bg-emerald-500/10 text-emerald-300 border-emerald-500/35'"
                                                                class="w-full sm:w-auto sm:min-w-[130px] py-2.5 px-3.5 rounded-[10px] border text-xs font-semibold flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                                                            <span x-text="isDone({{ $exId }}) ? '✓ Completed' : '○ Mark Complete'"></span>
                                                        </button>
                                                    </div>
                                                </article>
                                            @endforeach
                                        </div>
                                    @endforeach
                                @else
                                    <div class="py-8 text-center text-xs member-text-muted rounded-[10px] border border-dashed member-border-line">
                                        Your trainer has not added exercises to this plan yet.
                                    </div>
                                @endif
                            </div>
                        </section>
                    @endforeach
                @else
                    <div class="p-10 rounded-[10px] member-bg-surface border member-border-line text-center space-y-3">
                        <div class="w-12 h-12 rounded-[10px] member-bg-brand-15 member-text-accent flex items-center justify-center mx-auto text-xl border member-border-brand-30">
                            <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9v6m3-8v10m12-10v10m3-8v6M6 12h12"/></svg>
                        </div>
                        <h4 class="text-base font-semibold member-text-fg">No Workout Routine Assigned</h4>
                        <p class="text-xs member-text-muted max-w-sm mx-auto leading-relaxed">Ask your gym trainer to prescribe a custom exercise routine suited to your fitness goals.</p>
                    </div>
                @endif
            </div>

