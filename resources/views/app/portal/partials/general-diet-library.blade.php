@php
    // Classify only explicit title labels; unknown diet types are not assumed vegetarian.
    $generalMeta = $generalDiets->map(function ($plan) {
        $title = strtolower((string) $plan->title);
        $type = preg_match('/\bnon[\s-]*(veg(?:etarian)?)\b/i', $title) ? 'nonveg'
            : (preg_match('/\b(veg|vegetarian)\b/i', $title) ? 'veg' : 'other');
        $goal = str_contains($title, 'loss') ? 'loss'
            : (str_contains($title, 'gain') ? 'gain' : (str_contains($title, 'maint') ? 'maintenance' : 'general'));
        return ['id' => (int) $plan->id, 'type' => $type, 'goal' => $goal];
    })->values();
    $goalLabels = ['loss' => 'Weight Loss', 'gain' => 'Weight Gain', 'maintenance' => 'Maintenance', 'general' => 'General Fitness'];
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
        <section class="relative overflow-hidden rounded-xl border member-border-line member-bg-surface p-5">
            <div class="flex items-start gap-4">
                <div class="flex-1 min-w-0 space-y-2">
                    <p class="text-xs font-semibold member-text-accent">Gym nutrition library</p>
                    <h3 class="text-xl font-semibold member-text-fg tracking-tight">Eat well. Train better.</h3>
                    <p class="text-sm member-text-muted leading-relaxed">Explore meal plans curated by your gym and find one that fits your routine.</p>
                </div>
                <div class="w-16 h-16 rounded-2xl member-bg-brand-10 member-text-accent shrink-0 flex items-center justify-center" aria-hidden="true">
                    <svg viewBox="0 0 64 64" class="w-12 h-12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="32" cy="32" r="21"/><circle cx="32" cy="32" r="14"/><path d="M20 33c10-1 16-7 19-15 3 11-2 21-13 24M25 40l12-15M5 12v15m-3-15v9a3 3 0 0 0 6 0v-9M5 27v25M58 12c-5 5-6 13-6 18h6m0-18v40"/></svg>
                </div>
            </div>
            <div class="mt-4 pt-3 border-t member-border-line flex items-center gap-2 text-xs member-text-muted">
                <svg aria-hidden="true" class="w-4 h-4 member-text-accent" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                {{ $generalDiets->count() }} {{ \Illuminate\Support\Str::plural('plan', $generalDiets->count()) }} available
            </div>
        </section>

        <section aria-label="Filter diet plans" class="space-y-3">
            <div class="space-y-2">
                <p class="text-xs font-semibold member-text-muted">Your goal</p>
                <div class="flex flex-wrap gap-2">
                    @foreach(['all' => 'All goals', 'loss' => 'Weight loss', 'gain' => 'Weight gain', 'maintenance' => 'Maintenance', 'general' => 'General fitness'] as $key => $label)
                        <button type="button" @click="goalFilter = '{{ $key }}'" :aria-pressed="goalFilter === '{{ $key }}'"
                                :class="goalFilter === '{{ $key }}' ? 'member-bg-brand member-text-on-brand' : 'member-bg-surface member-text-muted'"
                                class="min-h-11 px-3 rounded-lg border member-border-line text-xs font-semibold">{{ $label }}</button>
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
        <div class="flex items-center justify-between">
            <h3 class="text-base font-semibold member-text-fg">Explore plans</h3>
            <p class="text-xs member-text-muted" role="status" x-text="visibleCount + (visibleCount === 1 ? ' plan' : ' plans')"></p>
        </div>
        <div x-show="visibleCount === 0" class="rounded-xl border member-border-line member-bg-surface p-6 text-center space-y-3">
            <p class="text-sm member-text-muted">No plans match these filters.</p>
            <button type="button" @click="dietTypeFilter = 'all'; goalFilter = 'all'" class="min-h-11 px-4 rounded-lg member-bg-brand member-text-on-brand text-sm font-semibold">Clear filters</button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach($generalDiets as $gDiet)
                @php
                    $meta = $generalMeta[$loop->index];
                    $mealCount = $gDiet->meals->count();
                @endphp
                <article x-show="matches(plans[{{ $loop->index }}])" class="rounded-xl border member-border-line member-bg-surface p-4 space-y-4 flex flex-col">
                    <div class="flex items-start gap-3">
                        <div class="w-12 h-12 shrink-0 rounded-xl member-bg-brand-10 member-text-accent flex items-center justify-center">
                            <svg aria-hidden="true" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                <path d="{{ $meta['goal'] === 'loss' ? 'M12 3v16m-6-6 6 6 6-6' : ($meta['goal'] === 'gain' ? 'M12 21V5m-6 6 6-6 6 6' : 'M4 12h16M12 4v16M8 8l8 8m0-8-8 8') }}"/>
                            </svg>
                        </div>
                        <div class="min-w-0 flex-1 space-y-1">
                            <p class="text-xs font-semibold member-text-accent">{{ $goalLabels[$meta['goal']] }}</p>
                            <h4 class="text-base font-semibold member-text-fg break-words leading-snug">{{ $gDiet->title }}</h4>
                            @if($meta['type'] !== 'other')<p class="text-xs member-text-muted">{{ $typeLabels[$meta['type']] }}</p>@endif
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-x-4 gap-y-2 py-3 border-y member-border-line text-xs member-text-muted">
                        <span class="flex items-center gap-1.5"><svg aria-hidden="true" class="w-4 h-4 member-text-accent" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 3v7a3 3 0 0 0 6 0V3M7 3v18M18 3c-3 3-3 7-3 10h4M19 3v18"/></svg>{{ $mealCount }} {{ \Illuminate\Support\Str::plural('meal', $mealCount) }}</span>
                        @if($gDiet->daily_calories > 0)<span><strong class="member-text-fg">{{ number_format($gDiet->daily_calories) }}</strong> kcal/day</span>@endif
                    </div>
                    <button type="button" @click="openPlan({{ (int) $gDiet->id }}, $el)" class="mt-auto min-h-11 w-full rounded-lg member-bg-brand member-text-on-brand font-semibold text-sm flex items-center justify-center gap-2">
                        View Diet Plan <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 12h15m-6-6 6 6-6 6"/></svg>
                    </button>
                </article>
            @endforeach
        </div>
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
            <header class="rounded-xl border member-border-line member-bg-surface p-5 space-y-3">
                <p class="text-xs font-semibold member-text-accent">{{ $goalLabels[$meta['goal']] }} · Gym general diet</p>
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
            <h4 class="text-base font-semibold member-text-fg">Daily meal schedule</h4>
            @forelse($gDiet->meals as $gMeal)
                @php
                    $name = $gMeal->meal_name ?: ucwords(str_replace('_', ' ', (string) $gMeal->meal_type));
                    $kind = strtolower((string) $gMeal->meal_type . ' ' . $name);
                    $icon = str_contains($kind, 'breakfast') ? 'breakfast' : (str_contains($kind, 'dinner') ? 'dinner' : (str_contains($kind, 'snack') || str_contains($kind, 'mid') ? 'snack' : (str_contains($kind, 'morning') ? 'morning' : 'main')));
                    $items = preg_split('/\r\n|\r|\n/', (string) $gMeal->items_description, -1, PREG_SPLIT_NO_EMPTY);
                    $items = array_values(array_filter(array_map('trim', $items), fn ($item) => $item !== ''));
                    $mealMetrics = ['kcal' => $gMeal->calories, 'g protein' => $gMeal->protein_grams, 'g carbs' => $gMeal->carbs_grams, 'g fat' => $gMeal->fat_grams];
                    $mealMetrics = array_filter($mealMetrics, fn ($value) => $value > 0);
                @endphp
                <article class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl member-bg-brand-10 member-text-accent flex items-center justify-center shrink-0">
                            <svg aria-hidden="true" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $mealIcons[$icon] }}"/></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs member-text-accent font-medium">Meal {{ $loop->iteration }}</p>
                            <h5 class="text-base font-semibold member-text-fg break-words">{{ $name ?: 'Meal' }}</h5>
                        </div>
                        @if($gMeal->meal_time)<span class="text-xs member-text-muted shrink-0 tabular-nums">{{ $gMeal->meal_time }}</span>@endif
                    </div>
                    @if(count($items))
                        <div class="rounded-lg member-bg-raised p-3">
                            <ul class="space-y-2">
                                @foreach($items as $item)
                                    <li class="flex gap-2 text-sm member-text-fg leading-relaxed"><span class="member-text-accent shrink-0" aria-hidden="true">•</span><span class="min-w-0 break-words">{{ $item }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <p class="text-sm member-text-muted">Food details not specified.</p>
                    @endif
                    @if(count($mealMetrics))
                        <div class="flex flex-wrap gap-2">
                            @foreach($mealMetrics as $unit => $value)
                                <span class="rounded-md border member-border-line px-2 py-1 text-xs member-text-muted"><strong class="member-text-fg">{{ $value }}</strong> {{ $unit }}</span>
                            @endforeach
                        </div>
                    @endif
                </article>
            @empty
                <p class="rounded-xl border member-border-line member-bg-surface p-4 text-sm member-text-muted">No meals have been added to this plan yet.</p>
            @endforelse
            @if(filled($gDiet->guidelines))
                <aside class="rounded-xl border member-border-brand-30 member-bg-brand-5 p-4 space-y-2">
                    <h4 class="text-sm font-semibold member-text-accent">Recommended foods &amp; notes</h4>
                    <p class="text-sm member-text-fg whitespace-pre-line leading-relaxed break-words">{{ $gDiet->guidelines }}</p>
                </aside>
            @endif
        </section>
    @endforeach
</div>
