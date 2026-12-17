<div x-show="tab === 'workouts'" x-cloak class="space-y-4">
    @php
        $assignedWorkouts = $member->workoutPlans;
        if ($member->activeWorkoutPlan && ! $assignedWorkouts->contains('id', $member->activeWorkoutPlan->id)) {
            $assignedWorkouts = $assignedWorkouts->prepend($member->activeWorkoutPlan);
        }
        $isGeneralWorkout = $assignedWorkouts->isEmpty();
        $portalWorkouts = $isGeneralWorkout ? ($generalWorkoutPlans ?? collect()) : $assignedWorkouts;
        $goalLabels = ['muscle_gain' => 'Weight Gain', 'weight_loss' => 'Weight Loss', 'general_fitness' => 'Stay Fit'];
        $workoutChoices = $portalWorkouts->map(static fn ($plan) => ['id' => (int) $plan->id, 'goal' => $plan->goal])->values();
        $initialWorkoutId = $isGeneralWorkout ? null : (int) ($member->activeWorkoutPlan?->id ?? $portalWorkouts->first()?->id);
        $goalStorageKey = 'gym_workout_goal_' . $tenant->id . '_' . $member->id;
    @endphp
    <div x-data="{
        general: {{ Js::from($isGeneralWorkout) }}, choices: {{ Js::from($workoutChoices) }},
        selectedWorkoutId: {{ Js::from($initialWorkoutId) }}, selectedGoal: null,
        goalStorageKey: {{ Js::from($goalStorageKey) }},
        init() {
            if (!this.general) return;
            try {
                const saved = Number(localStorage.getItem(this.goalStorageKey));
                const plan = this.choices.find(item => item.id === saved);
                if (plan) { this.selectedGoal = plan.goal; this.selectedWorkoutId = plan.id; }
            } catch (e) {}
        },
        chooseGoal(goal) {
            const plan = this.choices.find(item => item.goal === goal);
            if (!plan) return;
            this.selectedGoal = goal;
            this.choosePlan(plan.id);
        },
        choosePlan(id) {
            this.selectedWorkoutId = Number(id);
            if (this.general) { try { localStorage.setItem(this.goalStorageKey, String(id)); } catch (e) {} }
        },
        changeGoal() {
            this.selectedWorkoutId = null; this.selectedGoal = null;
            try { localStorage.removeItem(this.goalStorageKey); } catch (e) {}
        }
    }" class="space-y-3">
        <h2 class="text-lg font-semibold member-text-fg">Workout Plan</h2>
        @if($isGeneralWorkout)
            <div x-show="selectedWorkoutId === null" class="space-y-3">
                <h3 class="text-base font-semibold member-text-fg">Choose your fitness goal</h3>
                @foreach(['weight_loss' => ['Weight Loss', 'Strength and fitness'], 'muscle_gain' => ['Weight Gain', 'Build muscle and strength'], 'general_fitness' => ['Stay Fit', 'Stay active and healthy']] as $goalKey => [$goalTitle, $goalDescription])
                    @if($portalWorkouts->contains('goal', $goalKey))
                        <button type="button" @click="chooseGoal('{{ $goalKey }}')" class="w-full min-h-16 flex items-center gap-3 text-left rounded-xl border member-border-line member-bg-surface p-4 hover:member-border-brand">
                            <span class="min-w-0 flex-1"><span class="block font-semibold member-text-fg">{{ $goalTitle }}</span><span class="block text-xs member-text-muted mt-1">{{ $goalDescription }}</span></span>
                            <svg aria-hidden="true" class="w-5 h-5 member-text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="m9 5 7 7-7 7"/></svg>
                        </button>
                    @endif
                @endforeach
            </div>
            <div x-show="selectedWorkoutId !== null" class="space-y-2">
                <button type="button" @click="changeGoal()" class="min-h-11 w-full flex items-center justify-between gap-2 rounded-xl border member-border-line member-bg-surface p-3 text-left">
                    <span><span class="block text-xs member-text-muted">Your goal</span><span class="block font-semibold member-text-fg" x-text="({ 'muscle_gain': 'Weight Gain', 'weight_loss': 'Weight Loss', 'general_fitness': 'Stay Fit' })[selectedGoal] || ''"></span></span>
                    <span class="text-xs font-semibold member-text-accent">Change Goal</span>
                </button>
            </div>
        @endif
        @php
            $workoutCardGroups = $isGeneralWorkout
                ? $portalWorkouts->groupBy('goal')->filter(static fn ($plans) => $plans->count() > 1)
                : collect(['assigned' => $portalWorkouts])->filter(static fn ($plans) => $plans->count() > 1);
        @endphp
        @foreach($workoutCardGroups as $choiceGroup => $choices)
            <section x-show="!general || (selectedWorkoutId !== null && selectedGoal === {{ Js::from($choiceGroup) }})" x-cloak class="space-y-2" aria-label="{{ $isGeneralWorkout ? 'Workout plans' : 'My workout plans' }}">
                <h3 class="text-sm font-semibold member-text-fg">{{ $isGeneralWorkout ? 'Workout Plans' : 'My Workout Plans' }}</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @foreach($choices as $choice)
                        <button type="button"
                                @click="choosePlan({{ (int) $choice->id }})"
                                :aria-pressed="selectedWorkoutId === {{ (int) $choice->id }}"
                                :class="selectedWorkoutId === {{ (int) $choice->id }} ? 'member-border-brand member-bg-brand-5' : 'member-border-line member-bg-surface'"
                                class="w-full min-h-20 rounded-xl border p-3 flex items-center gap-3 text-left focus-visible:outline-2 focus-visible:outline-offset-2">
                            <span class="min-w-0 flex-1 space-y-1">
                                <span class="block text-sm font-semibold member-text-fg break-words">{{ $choice->title }}</span>
                                <span class="block text-xs member-text-muted">{{ $goalLabels[$choice->goal] ?? ucwords(str_replace('_', ' ', (string) ($choice->goal ?? 'general fitness'))) }} · {{ $choice->exercises->count() }} {{ $choice->exercises->count() === 1 ? 'exercise' : 'exercises' }}</span>
                                @if(!$isGeneralWorkout && $choice->trainer)
                                    <span class="block text-xs member-text-muted">Trainer: {{ $choice->trainer->full_name ?? $choice->trainer->name }}</span>
                                @endif
                            </span>
                            <span x-show="selectedWorkoutId === {{ (int) $choice->id }}" class="shrink-0 text-xs font-semibold member-text-accent">Selected</span>
                            <span x-show="selectedWorkoutId !== {{ (int) $choice->id }}" class="shrink-0 text-xs font-semibold member-text-muted">View Plan</span>
                        </button>
                    @endforeach
                </div>
            </section>
        @endforeach
        @foreach($portalWorkouts as $plan)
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
                            $workoutDays = array_values(array_merge($weekdayNames, $customDays));
                            $today = strtolower(now()->format('l'));
                            $firstDay = $today;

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
                                    'estMinutes' => $dList->isEmpty() ? 0 : max(5, (int) ceil($dSeconds / 60)),
                                    'ids' => $dList->pluck('id')->map(static fn ($id) => (int) $id)->values()->all(),
                                ];
                            }
                            $splitNames = $plan->id < 0
                                ? ($plan->goal === 'muscle_gain'
                                    ? ['Chest, Shoulders & Triceps', 'Back & Biceps', 'Legs & Core', 'Chest, Shoulders & Triceps', 'Back & Biceps', 'Legs & Core']
                                    : ['Upper Body', 'Cardio & Core', 'Lower Body', 'Upper Body', 'Cardio & Core', 'Full Body'])
                                : [];
                            foreach ($weekdayNames as $dayIndex => $weekdayName) {
                                $dayMeta[$weekdayName]['title'] = $dayMeta[$weekdayName]['count'] > 0
                                    ? ($splitNames[$dayIndex] ?? $dayMeta[$weekdayName]['label'] . ' Workout')
                                    : 'Rest Day';
                            }
                            $storageKey = 'gym_workout_done_' . ($member->id ?? 0) . '_p' . $plan->id . '_' . now()->format('Y-m-d');
                        @endphp

                        <section x-data="{
                                    showWorkout: false,
                                    workoutDay: {{ Js::from($firstDay) }},
                                    todayKey: {{ Js::from($today) }},
                                    search: '',
                                    storageKey: {{ Js::from($storageKey) }},
                                    dayMeta: {{ Js::from($dayMeta) }},
                                    doneMap: {},
                                    setTargets: {{ Js::from($plan->exercises->mapWithKeys(fn ($exercise) => [(int) $exercise->id => max(1, min(30, (int) $exercise->sets))])->all()) }},
                                    restLeft: 0,
                                    restTotal: 0,
                                    restEnd: 0,
                                    restExerciseName: '',
                                    restInterval: null,
                                    init() {
                                        if (this.canTrack) return;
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
                                        if (this.canTrack) return this.workoutSetCount({{ (int) $plan->id }}, id, this.setTargets[id]) >= this.setTargets[id];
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
                                        return meta.ids.filter((id) => this.isDone(id)).length;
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
                                 x-show="selectedWorkoutId === {{ (int) $plan->id }}"
                                 x-cloak
                                 x-effect="if (tab !== 'workouts' || selectedWorkoutId !== {{ (int) $plan->id }}) stopRest()"
                                 class="space-y-3 min-w-0">

                            <header class="rounded-xl border member-border-line member-bg-surface p-3 space-y-3">
                                @if(!$isGeneralWorkout)
                                    <div><p class="text-xs member-text-accent font-semibold">My Workout Plan</p><h3 class="text-lg font-semibold member-text-fg break-words">{{ $plan->title }}</h3>
                                        @if($plan->trainer)<p class="text-xs member-text-muted">Trainer: {{ $plan->trainer->full_name ?? $plan->trainer->name }}</p>@endif
                                    </div>
                                @endif
                                <div class="flex items-center justify-between"><h4 class="font-semibold text-sm member-text-fg">Weekly Schedule</h4><span class="text-xs member-text-muted">{{ now()->startOfWeek()->format('d M') }} – {{ now()->endOfWeek()->format('d M') }}</span></div>
                                <div class="grid grid-cols-7 gap-1" aria-label="Workout days">
                                    @foreach($weekdayNames as $dayIndex => $day)
                                        <button type="button" @click="workoutDay = '{{ $day }}'; search = ''; showWorkout = false; stopRest()" :aria-pressed="workoutDay === '{{ $day }}'"
                                                :class="workoutDay === '{{ $day }}' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'"
                                                class="min-h-12 rounded-lg min-w-0 text-center py-2 border border-transparent">
                                            <span class="block text-xs font-medium">{{ ucfirst(substr($day, 0, 3)) }}</span>
                                            <span class="block text-sm font-semibold">{{ now()->startOfWeek()->addDays($dayIndex)->format('d') }}</span>
                                        </button>
                                    @endforeach
                                </div>
                                @if(count($customDays))
                                    <div class="flex flex-wrap gap-2">
                                        @foreach($customDays as $day)
                                            <button type="button" @click="workoutDay = {{ Js::from($day) }}; search = ''; showWorkout = false; stopRest()" :aria-pressed="workoutDay === {{ Js::from($day) }}" :class="workoutDay === {{ Js::from($day) }} ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'" class="min-h-11 rounded-lg px-3 text-xs font-semibold">{{ ucwords(str_replace('_', ' ', $day)) }}</button>
                                        @endforeach
                                    </div>
                                @endif
                            </header>
                            <div class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3">
                                <p class="text-xs member-text-muted" x-text="workoutDay === todayKey ? 'Today’s Workout' : activeDayMeta.label + ' Workout'"></p>
                                <h3 class="text-xl font-semibold member-text-fg" x-text="activeDayMeta.title || activeDayMeta.label + ' Workout'"></h3>
                                <div x-show="activeDayMeta.count > 0" class="flex items-center justify-between text-xs member-text-muted">
                                    <span x-text="activeDayMeta.count + ' exercises · ~' + activeDayMeta.estMinutes + ' min'"></span>
                                    <span class="member-text-accent font-semibold" x-text="activeDayDoneCount + '/' + activeDayMeta.count + ' completed'"></span>
                                </div>
                                <div x-show="activeDayMeta.count > 0" class="h-1.5 rounded-full member-bg-raised overflow-hidden"><div class="h-full member-bg-brand" :style="'width: ' + activeDayProgressPct + '%'"></div></div>
                                <button type="button" x-show="activeDayMeta.count > 0" @click="showWorkout = !showWorkout; if (!showWorkout) stopRest()" :aria-expanded="showWorkout" class="w-full min-h-11 rounded-lg member-bg-brand member-text-on-brand font-semibold text-sm"><span x-text="showWorkout ? 'Hide Workout' : 'View Workout'"></span></button>
                                <p x-show="activeDayMeta.count === 0" class="text-sm member-text-muted">No exercises scheduled for this day.</p>
                                @if($canTrackWorkouts ?? false)
                                    <p class="text-xs member-text-muted" x-show="trackerReady" x-text="'Logs are saved for ' + trackerDate + ' · select any training day to log today.'"></p>
                                @endif
                            </div>
                            @if($plan->notes)
                                <details class="rounded-xl border member-border-line member-bg-surface p-3 text-xs member-text-muted"><summary class="font-semibold member-text-fg cursor-pointer">Workout Notes</summary><p class="mt-2 whitespace-pre-line">{{ $plan->notes }}</p></details>
                            @endif
                                <!-- Live Rest Timer Countdown Banner -->
                                <div x-show="restLeft > 0" x-cloak role="timer" aria-label="Rest timer" class="rounded-xl border member-border-brand-50 member-bg-surface p-4 space-y-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <span class="text-xs font-semibold  tracking-wide member-text-accent block">Rest Timer</span>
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
                                        <button type="button" @click="adjustRest(-15)" class="min-h-11 px-3 rounded-lg member-bg-canvas border member-border-line text-xs font-semibold member-text-muted hover:member-border-brand-50 cursor-pointer">-15s</button>
                                        <button type="button" @click="adjustRest(15)" class="px-3 py-1.5 rounded-[10px] member-bg-canvas border member-border-line text-xs font-semibold member-text-muted hover:member-border-brand-50 cursor-pointer">+15s</button>
                                        <button type="button" @click="stopRest()" class="min-h-11 px-4 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold hover:member-bg-brand-hover cursor-pointer">Skip Rest</button>
                                    </div>
                                </div>


                            <div x-show="showWorkout" x-cloak class="space-y-3">
                                <h4 class="text-base font-semibold member-text-fg">Exercises</h4>
                                <div class="flex items-center justify-between gap-2">
                                    <input type="search" x-model="search" aria-label="Search exercises" placeholder="Search exercises" class="min-w-0 flex-1 min-h-11 rounded-lg border member-border-line member-bg-surface px-3 text-xs member-text-fg">
                                    @if(!($canTrackWorkouts ?? false))
                                    <button type="button" x-show="activeDayDoneCount > 0" @click="clearDayDone()" class="min-h-11 px-2 text-xs member-text-muted">Reset</button>
                                    <button type="button" x-show="activeDayProgressPct < 100 && activeDayMeta.count > 0" @click="completeAllDayDone()" class="min-h-11 px-2 text-xs font-semibold member-text-accent">Complete All</button>
                                    @endif
                                </div>
                                @foreach($workoutDays as $day)
                                    <div x-show="workoutDay === {{ Js::from($day) }}" class="space-y-3">
                                        @php $dayExercises = $workoutGroups->get($day, collect()); @endphp
                                        @foreach($dayExercises->values() as $index => $ex)
                                                @php
                                                    $exId = (int) $ex->id;
                                                    $matchedLib = $exerciseVideoMatches[$exId] ?? null;
                                                    $resolvedVideo = $ex->video_url ?: ($matchedLib['video_url'] ?? null);
                                                    $resolvedNotes = $ex->notes ?: ($matchedLib['notes'] ?? null);
                                                    $posterName = $resolvedVideo ? substr(hash('sha256', "v1\n" . $resolvedVideo), 0, 24) . '.webp' : null;
                                                    $posterUrl = $posterName && isset($availablePosters[$posterName]) ? asset('build/workout-posters/' . $posterName) : null;
                                                    if (!$posterUrl && !$ex->video_url) {
                                                        $posterUrl = $matchedLib['thumbnail_url'] ?? null;
                                                    }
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


                                            <article x-data="{
                                                    exerciseName: {{ Js::from($ex->exercise_name) }}, guideOpen: false,
                                                    logOpen: false, drafts: Object.fromEntries(Array.from({length: {{ max(1, min(30, (int) $ex->sets)) }}}, (_, index) => [index + 1, {reps: '', duration_seconds: '', weight_kg: ''}])), previous: [], previousDate: null, previousLoading: false, previousError: '',
                                                    setLimit: {{ max(1, min(30, (int) $ex->sets)) }},
                                                    async openSetLog() {
                                                        this.logOpen = !this.logOpen;
                                                        if (!this.logOpen) return;
                                                        for (let set = 1; set <= this.setLimit; set++) {
                                                            const row = this.workoutSet({{ (int) $plan->id }}, {{ $exId }}, set);
                                                            this.drafts[set] = {reps: row?.reps ?? '', duration_seconds: row?.duration_seconds ?? '', weight_kg: row?.weight_kg ?? ''};
                                                        }
                                                        if (this.previousLoading) return;
                                                        this.previousLoading = true; this.previousError = '';
                                                        try {
                                                            const data = await this.trackerRequest({mode: 'previous', plan_id: {{ (int) $plan->id }}, exercise_id: {{ $exId }}});
                                                            this.previous = data.logs || []; this.previousDate = data.date;
                                                        } catch (error) { this.previousError = 'Previous workout could not load.'; }
                                                        finally { this.previousLoading = false; }
                                                    },
                                                    async saveSet(set) {
                                                        const alreadySaved = !!this.workoutSet({{ (int) $plan->id }}, {{ $exId }}, set);
                                                        const saved = await this.writeWorkoutSet({{ (int) $plan->id }}, {{ $exId }}, set, this.drafts[set]);
                                                        if (saved && !alreadySaved && set < this.setLimit && this.tab === 'workouts' && this.workoutView === 'plans' && this.selectedWorkoutId === {{ (int) $plan->id }}) {
                                                            this.startRest({{ max(0, (int) $ex->rest_seconds) }}, this.exerciseName);
                                                        }
                                                    },
                                                    async deleteSet(set) {
                                                        const row = this.workoutSet({{ (int) $plan->id }}, {{ $exId }}, set);
                                                        if (row && confirm('Remove this saved set?') && await this.removeWorkoutSet(row)) {
                                                            this.drafts[set] = {reps: '', duration_seconds: '', weight_kg: ''};
                                                        }
                                                    }
                                                }"
                                                    x-show="exerciseName.toLowerCase().includes(search.trim().toLowerCase())"
                                                    class="rounded-xl border member-border-line member-bg-surface p-3 space-y-3">
                                                <div class="flex items-center gap-3">
                                                    <div class="relative w-20 h-20 shrink-0 rounded-lg overflow-hidden member-bg-raised flex items-center justify-center">
                                                        <svg aria-hidden="true" class="w-7 h-7 member-text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M3 9v6m3-8v10m12-10v10m3-8v6M6 12h12"/></svg>
                                                        @if($posterUrl)
                                                            <template x-if="tab === 'workouts' && showWorkout && selectedWorkoutId === {{ (int) $plan->id }} && workoutDay === {{ Js::from($day) }}">
                                                                <img src="{{ $posterUrl }}" alt="" loading="lazy" decoding="async" fetchpriority="low" class="absolute inset-0 w-full h-full object-cover opacity-0" x-on:load="$el.classList.remove('opacity-0')" x-on:error="$el.classList.add('opacity-0')">
                                                            </template>
                                                        @endif
                                                    </div>
                                                    <div class="min-w-0 flex-1 space-y-1">
                                                        <h5 class="font-semibold text-sm member-text-fg break-words">{{ $ex->exercise_name }}</h5>
                                                        @if($matchedLib)<p class="text-xs member-text-muted">{{ $matchedLib['category'] }} · {{ $matchedLib['equipment'] }}</p>@endif
                                                        @if($ex->weight)<p class="text-xs member-text-accent">Weight: {{ $ex->weight }}</p>@endif
                                                    </div>
                                                </div>
                                                <dl class="grid grid-cols-3 rounded-lg member-bg-canvas border member-border-line py-3 text-center">
                                                    <div class="border-r member-border-line px-1"><dt class="text-xs member-text-muted">{{ $ex->tracking_type === 'time' ? 'Rounds' : 'Sets' }}</dt><dd class="font-semibold text-base member-text-fg">{{ $ex->sets }}</dd></div>
                                                    <div class="border-r member-border-line px-1"><dt class="text-xs member-text-muted">{{ $ex->tracking_type === 'time' ? 'Duration' : 'Reps' }}</dt><dd class="font-semibold text-base member-text-fg">{{ $volumeValue ?: '—' }}</dd></div>
                                                    <div class="px-1"><dt class="text-xs member-text-muted">Rest</dt><dd class="font-semibold text-base member-text-fg">{{ ($ex->rest_seconds ?? 0) > 0 ? $ex->rest_seconds . 's' : '—' }}</dd></div>
                                                </dl>
                                                <div class="grid grid-cols-2 gap-2">
                                                    @if(($ex->rest_seconds ?? 0) > 0)
                                                        <button type="button" @click="startRest({{ (int) $ex->rest_seconds }}, {{ Js::from($ex->exercise_name) }})" class="min-h-11 border member-border-brand-30 rounded-lg member-bg-canvas member-text-accent text-xs font-semibold px-1">Start {{ $ex->rest_seconds }}s Rest</button>
                                                    @endif
                                                    @if($videoPayload)
                                                        <button type="button" @click="openExerciseVideo({{ Js::from($videoPayload) }})" class="min-h-11 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold px-1 flex items-center justify-center gap-1 {{ ($ex->rest_seconds ?? 0) > 0 ? '' : 'col-span-2' }}"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>Watch Video</button>
                                                    @else
                                                        <button type="button" @click="guideOpen = !guideOpen" :aria-expanded="guideOpen" class="min-h-11 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold px-1 {{ ($ex->rest_seconds ?? 0) > 0 ? '' : 'col-span-2' }}">Exercise Guide</button>
                                                    @endif
                                                </div>
                                                @unless($videoPayload)
                                                    <p x-show="guideOpen" class="text-xs member-text-muted whitespace-pre-line">{{ $resolvedNotes ?: 'Ask your trainer to demonstrate this exercise and recommend a suitable resistance.' }}</p>
                                                @endunless
                                                @if($canTrackWorkouts ?? false)
                                                    <button type="button" @click="openSetLog()" :aria-expanded="logOpen" :disabled="!trackerReady || trackerLoading" class="w-full min-h-11 rounded-lg border member-border-brand-30 member-bg-canvas member-text-accent text-sm font-semibold disabled:opacity-50">
                                                        <span x-text="isDone({{ $exId }}) ? 'Completed · Edit Sets' : 'Log Sets · ' + workoutSetCount({{ (int) $plan->id }}, {{ $exId }}, setLimit) + '/' + setLimit"></span>
                                                    </button>
                                                    <div x-show="logOpen" x-cloak class="space-y-2 border-t member-border-line pt-3">
                                                        <p class="text-xs member-text-muted" x-show="previousLoading">Loading previous workout…</p>
                                                        <p class="text-xs member-text-muted" x-show="previousError" x-text="previousError"></p>
                                                        <div x-show="previous.length" class="rounded-lg member-bg-raised p-2 text-xs member-text-muted">
                                                            <p class="font-semibold member-text-fg" x-text="'Previous workout · ' + previousDate"></p>
                                                            <template x-for="row in previous" :key="row.id">
                                                                <p x-text="'Set ' + row.set_number + ': ' + (row.tracking_type === 'time' ? row.duration_seconds + ' sec' : row.reps + ' reps') + (row.weight_kg === null ? '' : ' · ' + Number(row.weight_kg) + ' kg')"></p>
                                                            </template>
                                                        </div>
                                                        <template x-if="logOpen">
                                                        <div class="space-y-2">
                                                        <template x-for="set in setLimit" :key="set">
                                                            <form x-show="drafts[set]" @submit.prevent="saveSet(set)" class="rounded-lg border member-border-line member-bg-raised p-3 space-y-2">
                                                                <div class="flex justify-between items-center gap-2"><span class="text-xs font-semibold member-text-fg" x-text="'Set ' + set"></span><span class="text-xs member-text-accent" x-show="workoutSet({{ (int) $plan->id }}, {{ $exId }}, set)">Saved</span></div>
                                                                <div class="grid grid-cols-2 gap-2">
                                                                    @if($ex->tracking_type === 'time')
                                                                        <label class="text-xs member-text-muted">Duration (sec)<input aria-label="Actual duration in seconds" required type="number" min="1" max="86400" step="1" inputmode="numeric" x-model="drafts[set].duration_seconds" class="mt-1 w-full min-h-11 rounded-lg member-bg-canvas border member-border-line px-2 member-text-fg"></label>
                                                                    @else
                                                                        <label class="text-xs member-text-muted">Actual reps<input aria-label="Actual repetitions" required type="number" min="1" max="1000" step="1" inputmode="numeric" x-model="drafts[set].reps" class="mt-1 w-full min-h-11 rounded-lg member-bg-canvas border member-border-line px-2 member-text-fg"></label>
                                                                    @endif
                                                                    <label class="text-xs member-text-muted">Weight (kg)<input aria-label="Actual weight in kilograms, optional" type="number" min="0" max="1000" step="0.01" inputmode="decimal" placeholder="Optional" x-model="drafts[set].weight_kg" class="mt-1 w-full min-h-11 rounded-lg member-bg-canvas border member-border-line px-2 member-text-fg"></label>
                                                                </div>
                                                                <div class="flex gap-2">
                                                                    <button type="submit" :disabled="trackerBusy || trackerLoading" class="flex-1 min-h-11 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold disabled:opacity-50" x-text="trackerBusy ? 'Saving…' : (workoutSet({{ (int) $plan->id }}, {{ $exId }}, set) ? 'Update Set' : 'Save Set')"></button>
                                                                    <button type="button" x-show="workoutSet({{ (int) $plan->id }}, {{ $exId }}, set)" :disabled="trackerBusy || trackerLoading" @click="deleteSet(set)" class="min-h-11 px-2 text-xs member-text-muted">Remove</button>
                                                                </div>
                                                            </form>
                                                        </template>
                                                        </div>
                                                        </template>
                                                        <p x-show="restLeft > 0 && restExerciseName === exerciseName" class="text-sm font-semibold member-text-accent" x-text="'Rest: ' + Math.floor(restLeft / 60) + ':' + String(restLeft % 60).padStart(2, '0')"></p>
                                                        <p x-show="trackerError" role="alert" class="text-xs member-text-muted" x-text="trackerError"></p>
                                                    </div>
                                                @else
                                                <button type="button" @click="toggleDone({{ $exId }})" :aria-pressed="isDone({{ $exId }})" :class="isDone({{ $exId }}) ? 'bg-emerald-600 text-white border-emerald-600' : 'member-bg-canvas member-text-accent member-border-brand-30'" class="w-full min-h-11 rounded-lg border text-xs font-semibold px-2">
                                                    <span x-text="isDone({{ $exId }}) ? 'Completed' : 'Mark as Complete'"></span>
                                                </button>
                                                @endif
                                            </article>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        </section>
        @endforeach
    </div>
</div>
