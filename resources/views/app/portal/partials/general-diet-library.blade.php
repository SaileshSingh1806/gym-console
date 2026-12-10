@php
    $generalMeta = $generalDiets->map(function ($plan) {
        $title = strtolower((string) $plan->title);
        $type = preg_match('/\bnon[\s-]*(veg(?:etarian)?)\b/i', $title) ? 'nonveg'
            : (preg_match('/\b(veg|vegetarian)\b/i', $title) ? 'veg' : 'other');
        $goal = str_contains($title, 'loss') ? 'loss'
            : (str_contains($title, 'gain') ? 'gain' : (str_contains($title, 'maint') ? 'maintenance' : 'general'));
        return ['id' => (int) $plan->id, 'type' => $type, 'goal' => $goal];
    })->values();
    $goalLabels = ['loss' => 'Weight Loss', 'gain' => 'Weight Gain', 'maintenance' => 'Maintenance', 'general' => 'General'];
    $typeLabels = ['veg' => 'Veg', 'nonveg' => 'Non-Veg', 'other' => 'General'];
@endphp

<div x-show="nutritionTab === 'general'" x-cloak class="space-y-3"
     x-data="{
        dietTypeFilter: 'all',
        goalFilter: 'all',
        openGeneralId: null,
        plans: @js($generalMeta),
        lastPlanTrigger: null,
        matches(plan) {
            return (this.dietTypeFilter === 'all' || plan.type === this.dietTypeFilter)
                && (this.goalFilter === 'all' || plan.goal === this.goalFilter);
        },
        get visibleCount() { return this.plans.filter(plan => this.matches(plan)).length; },
        openPlan(id, trigger) {
            this.lastPlanTrigger = trigger;
            this.openGeneralId = id;
            this.$nextTick(() => {
                const heading = document.getElementById('general-diet-heading-' + id);
                heading?.focus();
                heading?.scrollIntoView({ block: 'start' });
            });
        },
        closePlan() {
            this.openGeneralId = null;
            this.$nextTick(() => this.lastPlanTrigger?.focus());
        }
     }" x-effect="if (nutritionTab !== 'general') openGeneralId = null">

    {{-- LIST VIEW --}}
    <div x-show="openGeneralId === null" class="space-y-3">
        {{-- Compact Filter Bar --}}
        <div class="rounded-xl border member-border-line member-bg-surface p-3 space-y-2.5">
            <div class="grid grid-cols-3 gap-1.5">
                <button type="button" @click="dietTypeFilter = 'all'"
                        :class="dietTypeFilter === 'all' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'"
                        class="min-h-9 rounded-lg text-xs font-semibold transition-colors">All</button>
                <button type="button" @click="dietTypeFilter = 'veg'"
                        :class="dietTypeFilter === 'veg' ? 'bg-emerald-600 text-white' : 'member-bg-raised member-text-muted'"
                        class="min-h-9 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors">
                    <span class="w-2 h-2 rounded-full {{ 'bg-emerald-400' }}"></span>Veg
                </button>
                <button type="button" @click="dietTypeFilter = 'nonveg'"
                        :class="dietTypeFilter === 'nonveg' ? 'bg-rose-600 text-white' : 'member-bg-raised member-text-muted'"
                        class="min-h-9 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors">
                    <span class="w-2 h-2 rounded-full {{ 'bg-rose-400' }}"></span>Non-Veg
                </button>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @foreach(['all' => 'All Goals', 'loss' => 'Weight Loss', 'gain' => 'Weight Gain', 'maintenance' => 'Maintenance'] as $key => $label)
                    <button type="button" @click="goalFilter = '{{ $key }}'"
                            :class="goalFilter === '{{ $key }}' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-medium transition-colors">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div x-show="visibleCount === 0" class="rounded-xl border member-border-line member-bg-surface p-6 text-center space-y-2">
            <p class="text-sm member-text-muted">No diet charts match this filter.</p>
            <button type="button" @click="dietTypeFilter = 'all'; goalFilter = 'all'" class="px-4 py-2 rounded-lg member-bg-brand member-text-on-brand text-xs font-semibold">Reset</button>
        </div>

        {{-- Compact Diet Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            @foreach($generalDiets as $gDiet)
                @php
                    $meta = $generalMeta[$loop->index];
                    $mealCount = $gDiet->meals->count();
                    $shortTitle = trim((string) preg_replace('/^Indian\s+(Non-)?Vegetarian\s+Diet\s+Plan\s*[—\-–:]\s*/i', '', (string) $gDiet->title));
                    if ($shortTitle === '') {
                        $shortTitle = $gDiet->title;
                    }
                @endphp
                <button type="button"
                        x-show="matches(plans[{{ $loop->index }}])"
                        @click="openPlan({{ (int) $gDiet->id }}, $el)"
                        class="w-full text-left rounded-xl border member-border-line member-bg-surface hover:member-border-brand-30 p-3.5 flex items-center justify-between gap-3 transition-colors">
                    <div class="min-w-0 space-y-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            @if($meta['type'] !== 'other')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $meta['type'] === 'veg' ? 'bg-emerald-500/15 text-emerald-400' : 'bg-rose-500/15 text-rose-400' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $meta['type'] === 'veg' ? 'bg-emerald-400' : 'bg-rose-400' }}"></span>
                                    {{ $typeLabels[$meta['type']] }}
                                </span>
                            @endif
                            <span class="text-[11px] member-text-muted">{{ $mealCount }} {{ \Illuminate\Support\Str::plural('meal', $mealCount) }}</span>
                            @if($gDiet->daily_calories > 0)
                                <span class="text-[11px] member-text-muted">· {{ number_format($gDiet->daily_calories) }} kcal</span>
                            @endif
                        </div>
                        <h4 class="text-sm sm:text-base font-semibold member-text-fg truncate">{{ $shortTitle }}</h4>
                    </div>
                    <span class="w-8 h-8 rounded-lg member-bg-brand-10 member-text-accent flex items-center justify-center shrink-0" aria-hidden="true">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </span>
                </button>
            @endforeach
        </div>
    </div>

    {{-- DETAIL VIEW --}}
    @foreach($generalDiets as $gDiet)
        @php
            $meta = $generalMeta[$loop->index];
            $shortTitle = trim((string) preg_replace('/^Indian\s+(Non-)?Vegetarian\s+Diet\s+Plan\s*[—\-–:]\s*/i', '', (string) $gDiet->title));
            if ($shortTitle === '') {
                $shortTitle = $gDiet->title;
            }
            $metrics = array_filter([
                'Calories' => [$gDiet->daily_calories, 'kcal'],
                'Protein' => [$gDiet->protein_grams, 'g'],
                'Carbs' => [$gDiet->carbs_grams, 'g'],
                'Fat' => [$gDiet->fat_grams, 'g'],
            ], fn ($m) => $m[0] > 0);

            $rawLines = preg_split('/\r\n|\r|\n/', (string) $gDiet->guidelines, -1, PREG_SPLIT_NO_EMPTY);
            $foodChips = [];
            $extraNotes = [];
            foreach ($rawLines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || preg_match('/^recommended foods:?$/i', $trimmed)) {
                    continue;
                }
                if (preg_match('/^[•\-\*]\s*(.+)$/u', $trimmed, $m)) {
                    $foodChips[] = trim($m[1]);
                } else {
                    $extraNotes[] = $trimmed;
                }
            }
        @endphp
        <section x-show="openGeneralId === {{ (int) $gDiet->id }}" x-cloak class="space-y-3" aria-label="{{ $gDiet->title }}">
            <div class="flex items-center justify-between gap-2">
                <button type="button" @click="closePlan()" class="min-h-9 inline-flex items-center gap-1.5 text-xs font-semibold member-text-accent">
                    <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                    All Diet Plans
                </button>
                @if($meta['type'] !== 'other')
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $meta['type'] === 'veg' ? 'bg-emerald-500/15 text-emerald-400' : 'bg-rose-500/15 text-rose-400' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $meta['type'] === 'veg' ? 'bg-emerald-400' : 'bg-rose-400' }}"></span>
                        {{ $typeLabels[$meta['type']] }}
                    </span>
                @endif
            </div>

            <div class="rounded-xl border member-border-line member-bg-surface p-4 space-y-2">
                <p class="text-[11px] font-semibold member-text-accent uppercase tracking-wider">{{ $goalLabels[$meta['goal']] }}</p>
                <h3 id="general-diet-heading-{{ (int) $gDiet->id }}" tabindex="-1" class="text-base sm:text-lg font-semibold member-text-fg">{{ $shortTitle }}</h3>
                @if(count($metrics))
                    <div class="flex flex-wrap gap-2 pt-1">
                        @foreach($metrics as $label => $metric)
                            <span class="rounded-md member-bg-raised px-2.5 py-1 text-xs member-text-muted">
                                <strong class="member-text-fg tabular-nums">{{ number_format($metric[0]) }}</strong> {{ $metric[1] }} {{ $label }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Clean Meal Schedule Table --}}
            @if($gDiet->meals->isNotEmpty())
                <div class="rounded-xl border member-border-line member-bg-surface divide-y member-border-line overflow-hidden">
                    @foreach($gDiet->meals as $gMeal)
                        @php
                            $mealTitle = $gMeal->meal_name ?: ucwords(str_replace('_', ' ', (string) $gMeal->meal_type));
                        @endphp
                        <div class="p-3 sm:px-4 grid grid-cols-1 sm:grid-cols-12 gap-0.5 sm:gap-3 items-baseline">
                            <div class="sm:col-span-4 text-xs font-semibold member-text-accent">{{ $mealTitle }}</div>
                            <div class="sm:col-span-8 text-xs sm:text-sm member-text-fg leading-snug">{{ $gMeal->items_description }}</div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="rounded-xl border member-border-line member-bg-surface p-4 text-xs member-text-muted text-center">No meals added yet.</p>
            @endif

            {{-- Recommended Foods Chips --}}
            @if(count($foodChips) || count($extraNotes))
                <div class="rounded-xl border member-border-line member-bg-surface p-3.5 space-y-2">
                    <p class="text-xs font-semibold member-text-muted">Recommended Foods</p>
                    @if(count($foodChips))
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($foodChips as $chip)
                                <span class="px-2.5 py-1 rounded-lg member-bg-raised text-xs member-text-fg">{{ $chip }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if(count($extraNotes))
                        <p class="text-xs member-text-muted whitespace-pre-line leading-relaxed">{{ implode("\n", $extraNotes) }}</p>
                    @endif
                </div>
            @endif
        </section>
    @endforeach
</div>
