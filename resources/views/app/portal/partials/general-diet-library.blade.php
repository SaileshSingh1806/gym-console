@php
    // Classify only explicit title labels; unknown diet types are not assumed vegetarian.
    $generalMeta = $generalDiets->map(function ($plan) {
        $title = strtolower((string) $plan->title);
        $type = preg_match('/\bnon[\s-]*(veg(?:etarian)?)\b/i', $title) ? 'nonveg'
            : (preg_match('/\b(veg|vegetarian)\b/i', $title) ? 'veg' : 'other');
        $goal = preg_match('/\b(?:loss|lose|cutting|slimming|reduction)\b/', $title) ? 'loss'
            : (preg_match('/\b(?:gain|bulking|bulk)\b/', $title) ? 'gain' : (str_contains($title, 'maint') ? 'maintenance' : 'general'));
        return ['id' => (int) $plan->id, 'type' => $type, 'goal' => $goal];
    })->values();
    $goalLabels = ['loss' => 'Weight Loss', 'gain' => 'Weight Gain', 'maintenance' => 'Maintenance', 'general' => 'General Fitness'];
    $goalOrder = ['loss', 'gain', 'maintenance', 'general'];
    $slotLabels = ['early_morning' => 'Early morning', 'breakfast' => 'Breakfast', 'mid_morning' => 'Mid-morning', 'lunch' => 'Lunch', 'evening_snack' => 'Evening snack', 'dinner' => 'Dinner', 'snack' => 'Snack', 'pre_workout' => 'Pre-workout', 'post_workout' => 'Post-workout'];
    $typeLabels = ['veg' => 'Vegetarian', 'nonveg' => 'Non-Vegetarian', 'other' => 'Diet type not specified'];
    $mealIcons = [
        'morning' => 'M3 18h18M5 14h14M12 2v3M4.9 6.9l2.1 2.1m12.1-2.1L17 9M8 14a4 4 0 0 1 8 0',
        'breakfast' => 'M4 8h13v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V8zm13 1h2a2 2 0 0 1 0 4h-2M3 21h16M8 3v2m5-2v2',
        'snack' => 'M12 6c-3-4-9-1-9 5 0 5 3 9 6 9 1 0 2-1 3-1s2 1 3 1c3 0 6-4 6-9 0-6-6-9-9-5zm0 0c0-3 2-4 4-4',
        'main' => 'M4 3v7a3 3 0 0 0 6 0V3M7 3v18M18 3c-3 3-3 7-3 10h4M19 3v18',
        'dinner' => 'M20 15A8 8 0 0 1 9 4a8 8 0 1 0 11 11zM16 3v4m-2-2h4',
    ];
@endphp
<div x-show="nutritionTab === 'general'" x-cloak class="space-y-4"
     x-data="{
        dietTypeFilter: 'all', goalFilter: 'all', openGeneralId: null,
        plans: @js($generalMeta), lastPlanTrigger: null,
        matches(plan) { return (this.dietTypeFilter === 'all' || plan.type === this.dietTypeFilter) && (this.goalFilter === 'all' || plan.goal === this.goalFilter); },
        get visibleCount() { return this.plans.filter(plan => this.matches(plan)).length; },
        openPlan(id, trigger) { this.lastPlanTrigger = trigger; this.openGeneralId = id; this.$nextTick(() => { const heading = document.getElementById('general-diet-heading-' + id); heading?.focus(); heading?.scrollIntoView({block: 'start'}); }); },
        closePlan() { this.openGeneralId = null; this.$nextTick(() => this.lastPlanTrigger?.focus()); }
     }" x-effect="if (nutritionTab !== 'general') openGeneralId = null">
    <div x-show="openGeneralId === null" class="space-y-4">
        <header class="flex items-end justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs font-semibold member-text-accent">Nutrition library</p>
                <h3 class="text-xl font-semibold member-text-fg tracking-tight">Find your diet</h3>
            </div>
            <span class="text-xs member-text-muted shrink-0" role="status" x-text="visibleCount + (visibleCount === 1 ? ' plan' : ' plans')"></span>
        </header>

        <section aria-label="Filter diet plans" class="space-y-3">
            <div class="space-y-2">
                <p class="text-xs font-semibold member-text-muted">Your goal</p>
                <div class="flex gap-2 overflow-x-auto pb-1">
                    @foreach(['all' => 'All goals', 'loss' => 'Weight loss', 'gain' => 'Weight gain', 'maintenance' => 'Maintenance', 'general' => 'General fitness'] as $key => $label)
                        <button type="button" @click="goalFilter = '{{ $key }}'" :aria-pressed="goalFilter === '{{ $key }}'"
                                :class="goalFilter === '{{ $key }}' ? 'member-bg-brand member-text-on-brand' : 'member-bg-surface member-text-muted'"
                                class="min-h-11 shrink-0 px-3 rounded-lg border member-border-line text-xs font-semibold">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <div class="flex items-center gap-2">
                <label for="general-diet-type" class="text-xs font-semibold member-text-muted shrink-0">Diet type</label>
                <select id="general-diet-type" x-model="dietTypeFilter" class="min-h-11 flex-1 min-w-0 rounded-lg border member-border-line member-bg-surface member-text-fg text-sm px-3">
                    <option value="all">All types</option>
                    <option value="veg">Vegetarian</option>
                    <option value="nonveg">Non-Vegetarian</option>
                    <option value="other">Not specified</option>
                </select>
            </div>
        </section>
        <div x-show="visibleCount === 0" class="rounded-xl border member-border-line member-bg-surface p-6 text-center space-y-3">
            <p class="text-sm member-text-muted">No plans match these filters.</p>
            <button type="button" @click="dietTypeFilter = 'all'; goalFilter = 'all'" class="min-h-11 px-4 rounded-lg member-bg-brand member-text-on-brand text-sm font-semibold">Clear filters</button>
        </div>
        @foreach($goalOrder as $group)
            @php $groupPlans = $generalDiets->filter(fn ($plan, $index) => $generalMeta[$index]['goal'] === $group); @endphp
            @if($groupPlans->isNotEmpty())
                <section x-show="plans.some(plan => plan.goal === '{{ $group }}' && matches(plan))" class="space-y-2">
                    <div class="flex items-center gap-2">
                        <h3 class="text-base font-semibold member-text-fg">{{ $goalLabels[$group] }}</h3>
                        <span class="text-xs member-text-muted" x-text="plans.filter(plan => plan.goal === '{{ $group }}' && matches(plan)).length"></span>
                        <div class="flex-1 border-t member-border-line"></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($groupPlans as $index => $gDiet)
                            @php $meta = $generalMeta[$index]; @endphp
                            <button type="button" x-show="matches(plans[{{ $index }}])" @click="openPlan({{ (int) $gDiet->id }}, $el)"
                                    aria-label="View Diet Plan: {{ $gDiet->title }} — {{ $goalLabels[$group] }}"
                                    class="w-full text-left rounded-xl border member-border-line member-bg-surface p-3.5 flex items-center gap-3 hover:member-border-brand-40">
                                <span class="w-12 h-12 rounded-xl member-bg-brand-10 member-text-accent flex items-center justify-center shrink-0" aria-hidden="true">
                                    <svg class="w-8 h-8" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="16" cy="16" r="11"/><circle cx="16" cy="16" r="7"/><path d="M11 18c5 0 8-4 10-7 1 5-2 10-7 10m-2 0 6-7"/></svg>
                                </span>
                                <span class="min-w-0 flex-1 space-y-1">
                                    <span class="block text-xs font-semibold member-text-accent">{{ $goalLabels[$group] }}</span>
                                    <span class="block text-sm font-semibold member-text-fg leading-snug break-words">{{ $gDiet->title }}</span>
                                    <span class="block text-xs member-text-muted leading-relaxed">@if($meta['type'] !== 'other'){{ $typeLabels[$meta['type']] }} · @endif{{ $gDiet->meals->count() }} meals @if($gDiet->daily_calories > 0) · {{ number_format($gDiet->daily_calories) }} kcal/day @endif</span>
                                </span>
                                <svg aria-hidden="true" class="w-5 h-5 member-text-muted shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m9 5 7 7-7 7"/></svg>
                            </button>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
    </div>
    @foreach($generalDiets as $gDiet)
        @php
            $meta = $generalMeta[$loop->index];
            $metrics = ['Calories' => [$gDiet->daily_calories, 'kcal'], 'Protein' => [$gDiet->protein_grams, 'g'], 'Carbs' => [$gDiet->carbs_grams, 'g'], 'Fat' => [$gDiet->fat_grams, 'g']];
            $metrics = array_filter($metrics, fn ($metric) => $metric[0] > 0);
        @endphp
        <section x-show="openGeneralId === {{ (int) $gDiet->id }}" x-cloak class="space-y-4" aria-label="{{ $gDiet->title }}">
            <button type="button" @click="closePlan()" class="min-h-11 inline-flex items-center gap-2 text-sm font-semibold member-text-accent">
                <svg aria-hidden="true" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 12H5m6-6-6 6 6 6"/></svg> All diet plans
            </button>
            <header class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3">
                <p class="text-sm font-semibold member-text-accent">{{ $goalLabels[$meta['goal']] }}</p>
                <h3 id="general-diet-heading-{{ (int) $gDiet->id }}" tabindex="-1" class="text-xl font-semibold member-text-fg break-words tracking-tight">{{ $gDiet->title }}</h3>
                <p class="text-sm member-text-muted">{{ $gDiet->meals->count() }} daily meal slots @if($meta['type'] !== 'other') · {{ $typeLabels[$meta['type']] }} @endif</p>
                @if(count($metrics))
                    <div class="grid grid-cols-2 gap-2 pt-2" aria-label="Daily nutrition targets">
                        @foreach($metrics as $label => $metric)
                            <div class="rounded-lg member-bg-raised p-3">
                                <p class="text-xs member-text-muted">{{ $label }}</p>
                                <p class="text-lg font-semibold member-text-fg tabular-nums">{{ number_format($metric[0]) }} <span class="text-xs font-normal member-text-muted">{{ $metric[1] }}</span></p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </header>
            <div class="flex items-center justify-between gap-2"><h4 class="text-base font-semibold member-text-fg">Your daily menu</h4><span class="text-xs member-text-muted">{{ $gDiet->meals->count() }} meals</span></div>
            <div class="relative space-y-3">
            @forelse($gDiet->meals as $gMeal)
                @php
                    $rawName = trim((string) $gMeal->meal_name);
                    $slot = strtolower(str_replace([' ', '-'], '_', trim((string) $gMeal->meal_type)));
                    $slotName = $slotLabels[$slot] ?? ucwords(str_replace('_', ' ', $slot));
                    if (preg_match('/^meal\s*\d*$/i', $slotName)) $slotName = '';
                    $name = $rawName !== '' && !preg_match('/^meal\s*\d*$/i', $rawName) ? $rawName : ($slotName ?: 'Meal');
                    $timeLabel = $gMeal->meal_time;
                    if ($timeLabel && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $timeLabel)) {
                        $timeLabel = \Carbon\Carbon::createFromFormat('H:i', $timeLabel)->format('g:i A');
                    }
                    $kind = strtolower((string) $gMeal->meal_type . ' ' . $name);
                    $icon = str_contains($kind, 'breakfast') ? 'breakfast' : (str_contains($kind, 'dinner') ? 'dinner' : (str_contains($kind, 'snack') || str_contains($kind, 'mid') ? 'snack' : (str_contains($kind, 'morning') ? 'morning' : 'main')));
                    $items = preg_split('/\r\n|\r|\n/', (string) $gMeal->items_description, -1, PREG_SPLIT_NO_EMPTY);
                    $items = array_values(array_filter(array_map('trim', $items), fn ($item) => $item !== ''));
                    $items = array_map(function ($item) {
                        $item = trim(preg_replace('/^[•*]\s*|^-\s+/u', '', $item));
                        if (preg_match('/^(.+?)\s+(\([^()]+\))$/u', $item, $parts)) return ['food' => $parts[1], 'portion' => $parts[2]];
                        return ['food' => $item, 'portion' => null];
                    }, $items);
                    $mealMetrics = ['kcal' => $gMeal->calories, 'g protein' => $gMeal->protein_grams, 'g carbs' => $gMeal->carbs_grams, 'g fat' => $gMeal->fat_grams];
                    $mealMetrics = array_filter($mealMetrics, fn ($value) => $value > 0);
                @endphp
                <article class="relative flex gap-3">
                    <div class="relative w-10 shrink-0 flex flex-col items-center" aria-hidden="true">
                        <div class="w-10 h-10 rounded-full member-bg-brand-10 member-text-accent flex items-center justify-center">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $mealIcons[$icon] }}"/></svg>
                        </div>
                        @unless($loop->last)<div class="flex-1 border-l member-border-line mt-2 -mb-1"></div>@endunless
                    </div>
                    <div class="min-w-0 flex-1 rounded-xl border member-border-line member-bg-surface overflow-hidden">
                        <header class="px-4 pt-3 pb-2 flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h5 class="text-base font-semibold member-text-fg break-words">{{ $name }}</h5>
                                @if($slotName && strcasecmp($slotName, $name) !== 0)<p class="text-xs member-text-muted">{{ $slotName }}</p>@endif
                            </div>
                            @if($timeLabel)<span class="text-xs font-medium member-text-accent shrink-0 tabular-nums">{{ $timeLabel }}</span>@endif
                        </header>
                        @if(count($items))
                            <ul class="px-4 pb-3">
                                @foreach($items as $item)
                                    <li class="py-2.5 flex items-start gap-2 {{ !$loop->first ? 'border-t member-border-line' : '' }}">
                                        <span class="w-1.5 h-1.5 rounded-full member-bg-brand mt-2 shrink-0" aria-hidden="true"></span>
                                        <div class="min-w-0 flex-1 text-sm member-text-fg leading-relaxed break-words">{{ $item['food'] }}@if($item['portion'])<span class="block text-xs member-text-muted mt-0.5">{{ $item['portion'] }}</span>@endif</div>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="px-4 pb-3 text-sm member-text-muted">Food details not specified.</p>
                        @endif
                        @if(count($mealMetrics))
                            <div class="px-4 py-2.5 border-t member-border-line member-bg-raised flex flex-wrap gap-x-3 gap-y-1">
                                @foreach($mealMetrics as $unit => $value)
                                    <span class="text-xs member-text-muted"><strong class="member-text-fg tabular-nums">{{ $value }}</strong> {{ $unit }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </article>
            @empty
                <p class="rounded-xl border member-border-line member-bg-surface p-4 text-sm member-text-muted">No meals have been added to this plan yet.</p>
            @endforelse
            </div>
            @if(filled($gDiet->guidelines))
                <aside class="rounded-xl border member-border-brand-30 member-bg-brand-5 p-4 space-y-2">
                    <h4 class="text-sm font-semibold member-text-accent">Recommended foods &amp; notes</h4>
                    <p class="text-sm member-text-fg whitespace-pre-line leading-relaxed break-words">{{ $gDiet->guidelines }}</p>
                </aside>
            @endif
        </section>
    @endforeach
</div>
