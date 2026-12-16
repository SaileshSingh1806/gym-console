<div x-show="tab === 'workouts'" x-cloak class="space-y-4">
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

        $libraryItems = $rawLibrary->map(fn ($ex) => [
            'id' => $ex['id'] ?? $ex['title'],
            'title' => $ex['title'] ?? 'Exercise',
            'category' => $ex['category'] ?? 'Other',
            'equipment' => $ex['equipment'] ?? 'Gym',
            'video_url' => $ex['video_url'] ?? null,
            'thumbnail_url' => $ex['thumbnail_url'] ?? $ex['poster_url'] ?? null,
            'notes' => $ex['notes'] ?? null,
        ])->values();
    @endphp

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
        previewQueue: [],
        previewSlots: 0,
        queuePreview(start) {
            const job = { start, cancelled: false, release: null };
            this.previewQueue.push(job);
            this.pumpPreviews();
            return () => { job.cancelled = true; if (job.release) job.release(); };
        },
        pumpPreviews() {
            if (this.activeVideo) return;
            while (this.previewSlots < 2 && this.previewQueue.length) {
                const job = this.previewQueue.shift();
                if (job.cancelled) continue;
                this.previewSlots++;
                let released = false;
                job.release = () => {
                    if (released) return;
                    released = true;
                    this.previewSlots--;
                    this.pumpPreviews();
                };
                job.start(job.release);
            }
        },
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
            this.activeVideo = ex;
        },
        retryVideo() {
            const player = this.$refs.libraryPlayer;
            if (!player) return;
            this.videoLoading = true;
            this.videoError = false;
            player.load();
            player.play().catch(() => {});
        },
        closeVideo() {
            const player = this.$refs.libraryPlayer;
            if (player) {
                player.pause();
                player.removeAttribute('src');
                player.load();
            }
            this.activeVideo = null;
            this.videoLoading = false;
            this.videoError = false;
            this.pumpPreviews();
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
                    <div x-data="{
                        nearViewport: false, previewReady: false, previewFailed: false, previewAllowed: false,
                        observer: null, cancelQueued: null, releaseSlot: null, previewTimeout: null,
                        init() {
                            if (typeof IntersectionObserver === 'undefined' || ex.thumbnail_url || !ex.video_url) return;
                            this.observer = new IntersectionObserver(entries => {
                                this.nearViewport = entries.some(entry => entry.isIntersecting);
                            }, { rootMargin: '0px', threshold: 0.1 });
                            this.observer.observe(this.$el);
                        },
                        destroy() { this.stopPreview(); this.observer?.disconnect(); },
                        get eligibleForPreview() {
                            const connection = navigator.connection;
                            return this.nearViewport && tab === 'workouts' && !activeVideo && !this.previewFailed && !ex.thumbnail_url && !!ex.video_url
                                && !connection?.saveData && !/(^|-)2g$/.test(connection?.effectiveType || '');
                        },
                        get previewSource() {
                            return this.eligibleForPreview && this.previewAllowed ? ex.video_url : null;
                        },
                        syncPreview() {
                            if (!this.eligibleForPreview) { this.stopPreview(); return; }
                            if (this.cancelQueued) return;
                            this.cancelQueued = queuePreview(release => {
                                this.releaseSlot = release;
                                this.previewAllowed = true;
                                this.previewTimeout = setTimeout(() => {
                                    this.previewFailed = true;
                                    this.stopPreview();
                                }, 5000);
                            });
                        },
                        finishPreview() {
                            clearTimeout(this.previewTimeout);
                            this.previewTimeout = null;
                            if (this.releaseSlot) this.releaseSlot();
                            this.releaseSlot = null;
                        },
                        stopPreview() {
                            this.previewAllowed = false;
                            this.previewReady = false;
                            this.finishPreview();
                            if (this.cancelQueued) this.cancelQueued();
                            this.cancelQueued = null;
                        }
                    }" x-effect="syncPreview()" class="relative shrink-0 w-16 h-16 sm:w-20 sm:h-20 rounded-lg member-bg-raised overflow-hidden flex items-center justify-center">
                        <svg aria-hidden="true" class="w-6 h-6 member-text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6.5 6.5h11M6.5 17.5h11M4 9v6M20 9v6M7 4v16M17 4v16"/></svg>
                        <template x-if="ex.thumbnail_url">
                            <img :src="ex.thumbnail_url" :alt="ex.title" loading="lazy" decoding="async" x-on:error="$el.hidden = true" class="absolute inset-0 h-full w-full object-cover">
                        </template>
                        <template x-if="!ex.thumbnail_url && previewSource">
                            <video x-data="{ destroy() { this.$el.pause(); this.$el.removeAttribute('src'); this.$el.load(); } }" :src="previewSource" muted playsinline preload="metadata" aria-hidden="true"
                                x-on:loadeddata="previewReady = true; finishPreview()"
                                x-on:loadedmetadata="if ($el.readyState < 2 && Number.isFinite($el.duration) && $el.duration > 0) $el.currentTime = Math.min(0.05, $el.duration / 2)"
                                x-on:error="previewFailed = true; stopPreview()"
                                :class="previewReady ? 'opacity-100' : 'opacity-0'"
                                class="absolute inset-0 h-full w-full object-cover pointer-events-none"></video>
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
                        <video x-ref="libraryPlayer" :src="activeVideo.video_url" :poster="activeVideo.thumbnail_url || null"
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
</div>
