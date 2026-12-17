<div x-show="tab === 'workouts'" x-cloak x-data="{
        workoutView: 'plans',
        canTrack: @js($canTrackWorkouts ?? false),
        trackerUrl: @js(route('app.portal.workout-logs.index')),
        trackerDate: '', trackerLogs: [], trackerReady: false, trackerLoading: false, trackerError: '',
        trackerBusy: false, historyRows: [], historyPage: 0, historyMore: false, historyLoading: false, historyError: '',
        init() { if (this.canTrack) this.loadWorkoutLogs(); },
        async trackerRequest(params = {}, method = 'GET', body = null, id = null) {
            if (!navigator.onLine) throw new Error('You are offline. Reconnect to continue.');
            const url = new URL(this.trackerUrl, window.location.origin);
            if (id !== null) url.pathname += '/' + id;
            Object.entries(params).forEach(([key,value]) => url.searchParams.set(key, value));
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 15000);
            try {
                const response = await fetch(url, {
                    method, credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                    headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''},
                    body: body === null ? null : JSON.stringify(body)
                });
                if (response.redirected || [401,403,419].includes(response.status)) throw new Error('Your session has changed. Reload the app to continue.');
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || 'Unable to update workout. Please try again.');
                return data;
            } catch (error) {
                if (error.name === 'AbortError') throw new Error('Connection timed out. Refresh your workout before retrying.');
                throw error;
            } finally { clearTimeout(timer); }
        },
        async loadWorkoutLogs() {
            if (!this.canTrack || this.trackerLoading || this.trackerBusy) return;
            this.trackerLoading = true; this.trackerError = '';
            try {
                const data = await this.trackerRequest();
                if (!Array.isArray(data.logs) || !data.date) throw new Error('Unexpected workout response.');
                this.trackerDate = data.date; this.trackerLogs = data.logs; this.trackerReady = true;
            } catch (error) { this.trackerError = error.message || 'Could not load workout logs.'; }
            finally { this.trackerLoading = false; }
        },
        workoutSet(plan, exercise, set) {
            return this.trackerLogs.find(log => Number(log.plan_id) === plan && Number(log.exercise_id) === exercise && Number(log.set_number) === set);
        },
        workoutSetCount(plan, exercise, target) {
            return this.trackerLogs.filter(log => Number(log.plan_id) === plan && Number(log.exercise_id) === exercise && Number(log.set_number) <= target).length;
        },
        async writeWorkoutSet(plan, exercise, set, draft) {
            if (this.trackerBusy || this.trackerLoading || !this.trackerReady) return false;
            this.trackerBusy = true; this.trackerError = '';
            try {
                const payload = {plan_id: plan, exercise_id: exercise, set_number: set, logged_on: this.trackerDate,
                    reps: draft.reps === '' ? null : draft.reps,
                    duration_seconds: draft.duration_seconds === '' ? null : draft.duration_seconds,
                    weight_kg: draft.weight_kg === '' ? null : draft.weight_kg};
                const data = await this.trackerRequest({}, 'POST', payload);
                if (!data.log) throw new Error('Could not confirm the saved set.');
                this.trackerLogs = this.trackerLogs.filter(log => Number(log.id) !== Number(data.log.id));
                this.trackerLogs.push(data.log);
                return true;
            } catch (error) { this.trackerError = error.message || 'Could not save this set.'; return false; }
            finally { this.trackerBusy = false; }
        },
        async removeWorkoutSet(log) {
            if (!log || this.trackerBusy || this.trackerLoading) return false;
            this.trackerBusy = true; this.trackerError = '';
            try {
                await this.trackerRequest({}, 'DELETE', null, log.id);
                this.trackerLogs = this.trackerLogs.filter(item => Number(item.id) !== Number(log.id));
                return true;
            } catch (error) { this.trackerError = error.message || 'Could not remove this set.'; return false; }
            finally { this.trackerBusy = false; }
        },
        get historyGroups() {
            const groups = new Map();
            for (const row of this.historyRows) {
                const key = [row.logged_on, row.plan_id, row.exercise_id].join(':');
                if (!groups.has(key)) groups.set(key, {key, date: row.logged_on, title: row.exercise_name, plan: row.plan_title, sets: []});
                groups.get(key).sets.push(row);
            }
            return Array.from(groups.values()).map(group => ({...group, sets: group.sets.slice().sort((a,b) => Number(a.set_number) - Number(b.set_number))}));
        },
        async loadWorkoutHistory(reset = false) {
            if (this.historyLoading) return;
            this.historyLoading = true; this.historyError = '';
            const page = reset ? 1 : this.historyPage + 1;
            try {
                const data = await this.trackerRequest({mode: 'history', page});
                if (!Array.isArray(data.logs)) throw new Error('Unexpected history response.');
                this.historyRows = reset ? data.logs : this.historyRows.concat(data.logs);
                this.historyPage = page; this.historyMore = !!data.has_more;
            } catch (error) { this.historyError = error.message || 'Could not load workout history.'; }
            finally { this.historyLoading = false; }
        }
    }" class="space-y-4">
    @php
        $rawLibrary = collect($exerciseLibrary ?? \App\Services\ExerciseDatabase::all());
        $preferredOrder = [
            'Chest', 'Back', 'Shoulders', 'Biceps', 'Triceps',
            'Legs', 'Quads', 'Hamstrings', 'Glutes', 'Calves',
            'Abs', 'Core', 'Full Body', 'Bodyweight', 'Kettlebell',
            'Forearms', 'Smith Machine',
        ];

        $groupedExercises = $rawLibrary->groupBy(fn ($ex) => $ex['category'] ?? 'Other');
        $orderedCategories = collect($preferredOrder)
            ->filter(fn ($cat) => $groupedExercises->has($cat))
            ->merge($groupedExercises->keys()->diff($preferredOrder))
            ->values();

        $muscleCards = $orderedCategories->map(function ($cat) use ($groupedExercises) {
            $items = $groupedExercises->get($cat, collect());
            return [
                'name' => $cat,
                'count' => $items->count(),
                'equipments' => $items->pluck('equipment')->filter()->unique()->values()->all(),
            ];
        })->values();

        // The build manifest lists only actual, small generated WebP images.
        $posterManifestPath = public_path('build/workout-posters/manifest.json');
        $posterNames = is_readable($posterManifestPath)
            ? json_decode(file_get_contents($posterManifestPath) ?: '[]', true)
            : [];
        $posterNames = is_array($posterNames) ? array_filter($posterNames, static fn ($name) => is_string($name) && preg_match('/^[a-f0-9]{24}\.webp$/D', $name)) : [];
        $availablePosters = array_fill_keys($posterNames, true);

        $libraryItems = $rawLibrary->map(function ($ex) use ($availablePosters) {
            $videoUrl = $ex['video_url'] ?? null;
            $posterName = $videoUrl ? substr(hash('sha256', "v1\n" . $videoUrl), 0, 24) . '.webp' : null;
            return [
                'id' => $ex['id'] ?? $ex['title'],
                'title' => $ex['title'] ?? 'Exercise',
                'category' => $ex['category'] ?? 'Other',
                'equipment' => $ex['equipment'] ?? 'Gym',
                'video_url' => $videoUrl,
                'thumbnail_url' => $posterName && isset($availablePosters[$posterName])
                    ? asset('build/workout-posters/' . $posterName)
                    : ($ex['thumbnail_url'] ?? $ex['poster_url'] ?? null),
                'notes' => $ex['notes'] ?? null,
            ];
        })->values();
    @endphp

    <nav class="grid {{ ($canTrackWorkouts ?? false) ? 'grid-cols-3' : 'grid-cols-2' }} gap-2" aria-label="Workout sections">
        <button type="button" @click="workoutView = 'plans'" :aria-pressed="workoutView === 'plans'" :class="workoutView === 'plans' ? 'member-border-brand-30 member-bg-brand-10 member-text-accent' : 'member-border-line member-bg-surface member-text-muted'" class="min-h-11 rounded-lg border text-sm font-semibold">Workout Plans</button>
        <button type="button" @click="workoutView = 'library'" :aria-pressed="workoutView === 'library'" :class="workoutView === 'library' ? 'member-border-brand-30 member-bg-brand-10 member-text-accent' : 'member-border-line member-bg-surface member-text-muted'" class="min-h-11 rounded-lg border text-sm font-semibold">Exercise Library</button>
        @if($canTrackWorkouts ?? false)
            <button type="button" @click="workoutView = 'history'; loadWorkoutHistory(true)" :aria-pressed="workoutView === 'history'" :class="workoutView === 'history' ? 'member-border-brand-30 member-bg-brand-10 member-text-accent' : 'member-border-line member-bg-surface member-text-muted'" class="min-h-11 rounded-lg border text-sm font-semibold">History</button>
        @endif
    </nav>
    @if($canTrackWorkouts ?? false)
        <div x-show="workoutView === 'plans' && (trackerLoading || trackerError)" x-cloak class="rounded-lg border member-border-line member-bg-surface p-3 text-sm member-text-muted space-y-2">
            <p x-show="trackerLoading" role="status">Loading workout records…</p>
            <p x-show="trackerError" role="alert" x-text="trackerError"></p>
            <button type="button" x-show="trackerError && !trackerLoading" @click="loadWorkoutLogs()" class="min-h-11 font-semibold member-text-accent">Refresh records</button>
        </div>
        <section x-show="workoutView === 'history'" x-cloak class="space-y-3">
            <div><h2 class="text-lg font-semibold member-text-fg">Workout History</h2><p class="text-sm member-text-muted">Your saved sets, repetitions, duration and load.</p></div>
            <p x-show="historyLoading" role="status" class="text-sm member-text-muted">Loading history…</p>
            <div x-show="historyError" role="alert" class="rounded-lg member-bg-surface border member-border-line p-3 text-sm member-text-muted"><p x-text="historyError"></p><button type="button" @click="loadWorkoutHistory(true)" class="min-h-11 member-text-accent font-semibold">Try again</button></div>
            <p x-show="!historyLoading && !historyError && !historyRows.length" class="rounded-xl border member-border-line member-bg-surface p-4 text-sm member-text-muted">No sets logged yet. Save your first workout set to see it here.</p>
            <template x-for="group in historyGroups" :key="group.key">
                <article class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="text-base font-semibold member-text-fg" x-text="group.title"></h3>
                            <p class="text-xs member-text-muted" x-text="group.plan"></p>
                        </div>
                        <span class="text-xs member-text-muted shrink-0 tabular-nums" x-text="group.date"></span>
                    </div>
                    <div class="rounded-lg border member-border-line member-bg-canvas divide-y member-divide-line">
                        <template x-for="row in group.sets" :key="row.id">
                            <div class="grid grid-cols-[1fr_1fr_1fr] gap-2 items-center px-3 py-2.5 text-sm">
                                <span class="member-text-muted text-xs" x-text="'Set ' + row.set_number"></span>
                                <span class="member-text-fg font-semibold tabular-nums" x-text="row.tracking_type === 'time' ? row.duration_seconds + ' sec' : row.reps + ' reps'"></span>
                                <span class="member-text-fg text-right tabular-nums" x-text="row.weight_kg === null ? '—' : Number(row.weight_kg) + ' kg'"></span>
                            </div>
                        </template>
                    </div>
                </article>
            </template>
            <button type="button" x-show="historyMore" :disabled="historyLoading" @click="loadWorkoutHistory()" class="w-full min-h-11 rounded-lg border member-border-line member-text-accent font-semibold text-sm">Load more</button>
        </section>
    @endif
    <template x-if="tab === 'workouts' && workoutView === 'plans'">
        @include('app.portal.partials.workout-plans')
    </template>
    <template x-if="tab === 'workouts' && workoutView === 'library'">
    <div x-data="{
        categories: {{ Js::from($muscleCards) }},
        exercises: {{ Js::from($libraryItems) }},
        selectedCategory: null,
        searchQuery: '',
        equipmentFilter: 'all',
        activeVideo: null,
        pageSize: 16,
        visibleLimit: 16,
        videoLoading: false,
        videoError: false,
        init() {
            this.$watch('searchQuery', () => { this.visibleLimit = this.pageSize; });
            this.$watch('equipmentFilter', () => { this.visibleLimit = this.pageSize; });
        },
        openCategory(name) {
            this.selectedCategory = name;
            this.visibleLimit = this.pageSize;
            this.equipmentFilter = 'all';
            this.searchQuery = '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
        backToGrid() {
            this.selectedCategory = null;
            this.visibleLimit = this.pageSize;
            this.equipmentFilter = 'all';
            this.searchQuery = '';
            this.closeVideo();
        },
        get availableEquipments() {
            if (!this.selectedCategory) return [];
            const cat = this.categories.find(c => c.name === this.selectedCategory);
            return cat ? cat.equipments : [];
        },
        get filteredExercises() {
            const q = this.searchQuery.trim().toLowerCase();
            return this.exercises.filter(ex => {
                if (this.selectedCategory && ex.category !== this.selectedCategory) return false;
                if (!this.selectedCategory && q.length < 2) return false;
                if (this.equipmentFilter !== 'all' && ex.equipment !== this.equipmentFilter) return false;
                if (q && !ex.title.toLowerCase().includes(q) && !ex.equipment.toLowerCase().includes(q) && !ex.category.toLowerCase().includes(q)) return false;
                return true;
            });
        },
        get visibleExercises() {
            return this.filteredExercises.slice(0, this.visibleLimit);
        },
        showMore() {
            this.visibleLimit += this.pageSize;
        },
        openVideo(ex) {
            if (!ex.video_url) return;
            this.videoLoading = true;
            this.videoError = false;
            // Keep playback state separate from the exercise card and its image.
            this.activeVideo = { ...ex };
        },
        retryVideo() {
            const player = this.$refs.libraryPlayer;
            if (!player) return;
            this.videoLoading = true;
            this.videoError = false;
            player.load();
            player.play().catch(() => {});
        },
        retryPoster(image, source) {
            if (!source || !image.isConnected || (image.complete && image.naturalWidth > 0)) return;
            image.dataset.posterRetried = '1';
            // Retry only the failed image, never the entire list or the MP4.
            let retrySource = source;
            const url = new URL(source, window.location.href);
            if (url.origin === window.location.origin && /^\/build\/workout-posters\/[a-f0-9]{24}\.webp$/.test(url.pathname)) {
                url.searchParams.set('retry', String(Date.now()));
                retrySource = url.href;
            }
            image.removeAttribute('src');
            this.$nextTick(() => {
                if (image.isConnected) image.src = retrySource;
            });
        },
        closeVideo() {
            const closedId = this.activeVideo?.id;
            const player = this.$refs.libraryPlayer;
            if (player) {
                player.pause();
                player.removeAttribute('src');
                player.load();
            }
            this.activeVideo = null;
            this.videoLoading = false;
            this.videoError = false;
            if (closedId != null) this.$dispatch('workout-video-closed', { id: closedId });
        }
    }" x-effect="if (tab !== 'workouts' && activeVideo) closeVideo()" class="space-y-4">

        <!-- Header & Search -->
        <div class="flex flex-col gap-3">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-lg font-semibold member-text-fg" x-text="selectedCategory ? selectedCategory + ' Workouts' : 'Workouts'"></h2>
                    <p class="text-xs member-text-muted" x-text="selectedCategory ? filteredExercises.length + ' exercises with video demos' : 'Choose a muscle group to explore exercises'"></p>
                </div>
                <button type="button" x-show="selectedCategory !== null" x-cloak @click="backToGrid()"
                    class="min-h-10 px-3 rounded-lg border member-border-line member-bg-surface text-xs font-semibold member-text-accent inline-flex items-center gap-1.5 shrink-0">
                    <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
                    <span>All Muscles</span>
                </button>
            </div>

            <div class="relative">
                <svg aria-hidden="true" class="w-4 h-4 member-text-muted absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                <input type="search" x-model.debounce.200ms="searchQuery"
                    :placeholder="selectedCategory ? 'Search in ' + selectedCategory + '...' : 'Search exercises'"
                    class="w-full min-h-11 pl-10 pr-4 rounded-xl border member-border-line member-bg-surface text-sm member-text-fg placeholder:member-text-muted focus:outline-none focus:member-border-brand">
            </div>
        </div>

        <!-- Muscle Group Grid (shown when no category is selected and search is empty) -->
        <div x-show="selectedCategory === null && searchQuery.trim().length < 2" class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
            <template x-for="cat in categories" :key="cat.name">
                <button type="button" @click="openCategory(cat.name)"
                    class="group rounded-xl border member-border-line member-bg-surface p-3.5 text-left hover:member-border-brand transition-colors flex flex-col justify-between gap-3 min-h-28">
                    <div class="flex items-center justify-between gap-2">
                        <div class="w-10 h-10 rounded-xl member-bg-raised member-text-accent flex items-center justify-center shrink-0">
                            <svg aria-hidden="true" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6.5 6.5h11M6.5 17.5h11M4 9v6M20 9v6M7 4v16M17 4v16"/>
                            </svg>
                        </div>
                        <svg aria-hidden="true" class="w-4 h-4 member-text-muted group-hover:member-text-accent transition-colors" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold member-text-fg" x-text="cat.name"></h3>
                        <p class="text-xs member-text-muted mt-0.5" x-text="cat.count + ' exercises'"></p>
                    </div>
                </button>
            </template>
        </div>

        <!-- Equipment Filter Pills (inside selected category) -->
        <div x-show="selectedCategory !== null && availableEquipments.length > 1" x-cloak class="flex items-center gap-2 overflow-x-auto pb-1">
            <button type="button" @click="equipmentFilter = 'all'"
                :class="equipmentFilter === 'all' ? 'member-bg-brand member-text-on-brand' : 'member-bg-surface border member-border-line member-text-muted'"
                class="min-h-9 px-3 rounded-full text-xs font-semibold shrink-0">
                All
            </button>
            <template x-for="eq in availableEquipments" :key="eq">
                <button type="button" @click="equipmentFilter = eq"
                    :class="equipmentFilter === eq ? 'member-bg-brand member-text-on-brand' : 'member-bg-surface border member-border-line member-text-muted'"
                    class="min-h-9 px-3 rounded-full text-xs font-semibold shrink-0" x-text="eq">
                </button>
            </template>
        </div>

        <!-- Exercise List (when category selected OR searching) -->
        <div x-show="selectedCategory !== null || searchQuery.trim().length >= 2" x-cloak class="space-y-2.5">
            <template x-for="ex in visibleExercises" :key="ex.id">
                <article class="rounded-xl border member-border-line member-bg-surface p-3 flex items-center gap-3">
                    <div class="relative shrink-0 w-16 h-16 sm:w-20 sm:h-20 rounded-lg member-bg-raised overflow-hidden flex items-center justify-center">
                        <svg aria-hidden="true" class="w-6 h-6 member-text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6.5 6.5h11M6.5 17.5h11M4 9v6M20 9v6M7 4v16M17 4v16"/></svg>
                        <template x-if="tab === 'workouts' && ex.thumbnail_url">
                            <img :src="ex.thumbnail_url" alt="" width="144" height="144"
                                loading="lazy" decoding="async" fetchpriority="low"
                                x-on:load="$el.classList.remove('opacity-0'); delete $el.dataset.posterRetried"
                                x-on:error="$el.classList.add('opacity-0'); if (!$el.dataset.posterRetried) retryPoster($el, ex.thumbnail_url)"
                                x-on:workout-video-closed.window="if ($event.detail.id === ex.id && $el.complete && !$el.naturalWidth) retryPoster($el, ex.thumbnail_url)"
                                class="absolute inset-0 h-full w-full object-cover">
                        </template>
                    </div>
                    <div class="min-w-0 flex-1 space-y-1">
                        <h3 class="text-sm font-semibold member-text-fg break-words" x-text="ex.title"></h3>
                        <p class="text-xs leading-relaxed member-text-muted break-words" x-text="ex.category + ' · ' + ex.equipment"></p>
                    </div>
                    <template x-if="ex.video_url">
                        <button type="button" @click="openVideo(ex)" :aria-label="'Watch video: ' + ex.title"
                            class="min-h-11 w-[96px] px-2 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold inline-flex items-center justify-center text-center gap-1 shrink-0">
                            <svg aria-hidden="true" class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                            <span>Watch Video</span>
                        </button>
                    </template>
                </article>
            </template>

            <button type="button" x-show="visibleLimit < filteredExercises.length" @click="showMore()"
                class="w-full min-h-11 rounded-lg border member-border-line member-bg-surface member-text-accent text-sm font-semibold">
                Show more exercises
            </button>

            <div x-show="filteredExercises.length === 0" class="rounded-xl border member-border-line member-bg-surface p-6 text-center">
                <p class="text-sm member-text-muted">No matching exercises found.</p>
            </div>
        </div>

        <!-- Video Demo Modal: load only after the member taps Watch Video -->
        <template x-if="activeVideo">
            <div role="dialog" aria-modal="true" aria-label="Exercise video"
                class="fixed inset-0 z-[90] flex items-center justify-center bg-black/85 p-3"
                @click.self="closeVideo()" @keydown.escape.stop="closeVideo()" x-trap.inert.noscroll="!!activeVideo">
                <div class="w-full max-w-lg rounded-xl border member-border-line member-bg-surface overflow-hidden">
                    <div class="flex items-center justify-between gap-3 p-4 border-b member-border-line">
                        <div class="min-w-0">
                            <h3 class="text-base font-semibold member-text-fg break-words" x-text="activeVideo?.title"></h3>
                            <p class="text-xs member-text-muted" x-text="(activeVideo?.category || '') + (activeVideo?.equipment ? ' · ' + activeVideo.equipment : '')"></p>
                        </div>
                        <button type="button" @click="closeVideo()" aria-label="Close video"
                            class="min-h-11 min-w-11 rounded-lg member-bg-raised member-text-muted flex items-center justify-center text-sm font-semibold shrink-0">✕</button>
                    </div>
                    <div class="relative bg-black aspect-video w-full flex items-center justify-center">
                        <video x-ref="libraryPlayer" :src="activeVideo.video_url"
                            controls autoplay muted playsinline loop preload="auto"
                            x-on:loadstart="videoLoading = true; videoError = false"
                            x-on:waiting="videoLoading = true"
                            x-on:canplay="videoLoading = false"
                            x-on:playing="videoLoading = false"
                            x-on:error="videoLoading = false; videoError = true"
                            class="w-full h-full object-contain"></video>
                        <div x-show="videoLoading && !videoError" role="status" class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-black/50 text-white pointer-events-none">
                            <span class="w-6 h-6 rounded-full border-2 border-white/30 border-t-white animate-spin motion-reduce:animate-none"></span>
                            <span class="text-xs font-medium">Loading video…</span>
                        </div>
                        <div x-show="videoError" role="alert" class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-black/90 text-white p-4 text-center">
                            <p class="text-sm">Video could not load. Check your connection and try again.</p>
                            <button type="button" @click="retryVideo()" class="min-h-11 px-4 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold">Retry Video</button>
                        </div>
                    </div>
                    <template x-if="activeVideo.notes">
                        <div class="p-4 text-xs leading-relaxed member-text-muted" x-text="activeVideo.notes"></div>
                    </template>
                </div>
            </div>
        </template>

    </div>
    </template>
</div>
