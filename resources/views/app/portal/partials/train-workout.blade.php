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
        openCategory(name) {
            this.selectedCategory = name;
            this.equipmentFilter = 'all';
            this.searchQuery = '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
        backToGrid() {
            this.selectedCategory = null;
            this.equipmentFilter = 'all';
            this.searchQuery = '';
            this.activeVideo = null;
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
        openVideo(ex) {
            this.activeVideo = ex;
        },
        closeVideo() {
            this.activeVideo = null;
        }
    }" class="space-y-4">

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
                <input type="search" x-model="searchQuery"
                    :placeholder="selectedCategory ? 'Search in ' + selectedCategory + '...' : 'Search any exercise (e.g. Bench Press, Squat, Plank)...'"
                    class="w-full min-h-11 pl-10 pr-4 rounded-xl border member-border-line member-bg-surface text-sm member-text-fg placeholder:member-text-muted focus:outline-none focus:member-border-brand">
            </div>
        </div>

        <!-- Muscle Group Grid (shown when no category is selected and search is empty) -->
        <div x-show="selectedCategory === null && searchQuery.trim().length < 2" class="grid grid-cols-2 sm:grid-cols-3 gap-3">
            <template x-for="cat in categories" :key="cat.name">
                <button type="button" @click="openCategory(cat.name)"
                    class="group rounded-xl border member-border-line member-bg-surface p-4 text-left hover:member-border-brand transition-all flex flex-col justify-between gap-3 min-h-28">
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
            <template x-for="ex in filteredExercises" :key="ex.id">
                <article class="rounded-xl border member-border-line member-bg-surface p-3.5 flex items-center justify-between gap-3">
                    <div class="min-w-0 flex-1 space-y-1">
                        <h3 class="text-sm font-semibold member-text-fg break-words" x-text="ex.title"></h3>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium member-bg-raised member-text-accent" x-text="ex.category"></span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium member-bg-raised member-text-muted" x-text="ex.equipment"></span>
                        </div>
                    </div>
                    <template x-if="ex.video_url">
                        <button type="button" @click="openVideo(ex)"
                            class="min-h-10 px-3 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold inline-flex items-center gap-1.5 shrink-0">
                            <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                            <span>Demo</span>
                        </button>
                    </template>
                </article>
            </template>

            <div x-show="filteredExercises.length === 0" class="rounded-xl border member-border-line member-bg-surface p-6 text-center">
                <p class="text-sm member-text-muted">No matching exercises found.</p>
            </div>
        </div>

        <!-- Video Demo Modal -->
        <div x-show="activeVideo !== null" x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-sm p-4"
            @click.self="closeVideo()" @keydown.escape.window="closeVideo()">
            <div class="w-full max-w-lg rounded-2xl border member-border-line member-bg-surface overflow-hidden shadow-2xl">
                <div class="flex items-center justify-between gap-3 p-4 border-b member-border-line">
                    <div class="min-w-0">
                        <h3 class="text-sm font-semibold member-text-fg truncate" x-text="activeVideo?.title"></h3>
                        <p class="text-xs member-text-muted" x-text="(activeVideo?.category || '') + (activeVideo?.equipment ? ' · ' + activeVideo.equipment : '')"></p>
                    </div>
                    <button type="button" @click="closeVideo()"
                        class="w-9 h-9 rounded-lg member-bg-raised member-text-muted flex items-center justify-center text-sm font-bold shrink-0">
                        ✕
                    </button>
                </div>
                <div class="bg-black">
                    <template x-if="activeVideo && activeVideo.video_url">
                        <video :src="activeVideo.video_url" controls autoplay playsinline loop class="w-full max-h-[65vh] object-contain"></video>
                    </template>
                </div>
                <template x-if="activeVideo && activeVideo.notes">
                    <div class="p-4 text-xs member-text-muted border-t member-border-line" x-text="activeVideo.notes"></div>
                </template>
            </div>
        </div>

    </div>
</div>
