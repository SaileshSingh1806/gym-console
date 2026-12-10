            <!-- TAB 3: DIET & MEAL PLAN (REFINED PROFESSIONAL MEMBER INTERFACE) -->
            <div x-show="tab === 'diets'" x-cloak class="space-y-4" x-data="{ nutritionTab: 'current' }">
                @php
                    $dietDocuments = $publishedDietDocuments ?? collect();
                    $generalDiets = ($generalDietPlans ?? collect())->values();
                    $orderedMealPlans = $member->dietPlans->sortByDesc('id')->values();
                    $currentMealPlan = $orderedMealPlans->first();
                    $previousPlanCount = max(0, $orderedMealPlans->count() - 1) + max(0, $dietDocuments->count() - 1);
                @endphp
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold member-text-fg tracking-tight">Nutrition</h2>
                    <p class="text-sm member-text-muted">Your personalized nutrition plans{{ $generalDiets->isNotEmpty() ? ' & gym general diets' : '' }}</p>
                </div>
                <div class="grid {{ $generalDiets->isNotEmpty() ? 'grid-cols-3' : 'grid-cols-2' }} gap-1 rounded-[10px] border member-border-line member-bg-surface p-1">
                    <button type="button" @click="nutritionTab = 'current'" :aria-pressed="nutritionTab === 'current'" :class="nutritionTab === 'current' ? 'member-bg-brand member-text-on-brand' : 'member-text-muted'" class="min-h-11 rounded-lg px-2 text-xs sm:text-sm font-semibold">My Plans</button>
                    @if($generalDiets->isNotEmpty())
                        <button type="button" @click="nutritionTab = 'general'" :aria-pressed="nutritionTab === 'general'" :class="nutritionTab === 'general' ? 'member-bg-brand member-text-on-brand' : 'member-text-muted'" class="min-h-11 rounded-lg px-2 text-xs sm:text-sm font-semibold">General Diets</button>
                    @endif
                    <button type="button" @click="nutritionTab = 'previous'" :aria-pressed="nutritionTab === 'previous'" :class="nutritionTab === 'previous' ? 'member-bg-brand member-text-on-brand' : 'member-text-muted'" class="min-h-11 rounded-lg px-2 text-xs sm:text-sm font-semibold">Previous</button>
                </div>
                @if($generalDiets->isNotEmpty())
                    <div x-show="nutritionTab === 'general'" x-cloak class="space-y-3" x-data="{ dietTypeFilter: 'all', goalFilter: 'all', openGeneralId: {{ $generalDiets->first()->id }} }">
                        <div class="rounded-[10px] border member-border-line member-bg-surface p-3 space-y-2.5">
                            <div class="flex flex-wrap gap-1.5">
                                <button type="button" @click="dietTypeFilter = 'all'" :class="dietTypeFilter === 'all' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'" class="px-3 py-1.5 rounded-lg text-xs font-semibold">All Types</button>
                                <button type="button" @click="dietTypeFilter = 'veg'" :class="dietTypeFilter === 'veg' ? 'bg-emerald-600 text-white' : 'member-bg-raised member-text-muted'" class="px-3 py-1.5 rounded-lg text-xs font-semibold">Vegetarian</button>
                                <button type="button" @click="dietTypeFilter = 'nonveg'" :class="dietTypeFilter === 'nonveg' ? 'bg-rose-600 text-white' : 'member-bg-raised member-text-muted'" class="px-3 py-1.5 rounded-lg text-xs font-semibold">Non-Vegetarian</button>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button type="button" @click="goalFilter = 'all'" :class="goalFilter === 'all' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'" class="px-2.5 py-1 rounded-lg text-xs font-medium">All Goals</button>
                                <button type="button" @click="goalFilter = 'loss'" :class="goalFilter === 'loss' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'" class="px-2.5 py-1 rounded-lg text-xs font-medium">Weight Loss</button>
                                <button type="button" @click="goalFilter = 'gain'" :class="goalFilter === 'gain' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'" class="px-2.5 py-1 rounded-lg text-xs font-medium">Weight Gain</button>
                                <button type="button" @click="goalFilter = 'maintenance'" :class="goalFilter === 'maintenance' ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-muted'" class="px-2.5 py-1 rounded-lg text-xs font-medium">Maintenance</button>
                            </div>
                        </div>

                        @foreach($generalDiets as $gDiet)
                            @php
                                $gTitleLower = strtolower($gDiet->title);
                                $gType = (str_contains($gTitleLower, 'non-veg') || str_contains($gTitleLower, 'non veg')) ? 'nonveg' : 'veg';
                                $gGoal = str_contains($gTitleLower, 'loss') ? 'loss' : (str_contains($gTitleLower, 'gain') ? 'gain' : (str_contains($gTitleLower, 'maint') ? 'maintenance' : 'general'));
                                $gGoalLabel = match ($gGoal) {
                                    'loss' => 'Weight Loss',
                                    'gain' => 'Weight Gain',
                                    'maintenance' => 'Weight Maintenance',
                                    default => 'General Fitness',
                                };
                            @endphp
                            <section x-show="(dietTypeFilter === 'all' || dietTypeFilter === '{{ $gType }}') && (goalFilter === 'all' || goalFilter === '{{ $gGoal }}')"
                                     class="rounded-[10px] border member-border-line member-bg-surface overflow-hidden">
                                <button type="button"
                                        @click="openGeneralId = openGeneralId === {{ $gDiet->id }} ? null : {{ $gDiet->id }}"
                                        class="w-full p-4 flex items-center justify-between gap-3 text-left">
                                    <div class="min-w-0 space-y-1.5">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $gType === 'veg' ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30' : 'bg-rose-500/15 text-rose-400 border border-rose-500/30' }}">
                                                {{ $gType === 'veg' ? 'Veg' : 'Non-Veg' }}
                                            </span>
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold member-bg-brand-15 member-text-accent border member-border-brand-30">
                                                {{ $gGoalLabel }}
                                            </span>
                                        </div>
                                        <h3 class="text-sm sm:text-base font-semibold member-text-fg">{{ $gDiet->title }}</h3>
                                    </div>
                                    <svg :class="openGeneralId === {{ $gDiet->id }} ? 'rotate-180' : ''" class="w-5 h-5 member-text-muted shrink-0 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                                </button>

                                <div x-show="openGeneralId === {{ $gDiet->id }}" x-cloak class="border-t member-border-line px-4 pb-4 pt-3 space-y-3">
                                    @if($gDiet->meals->isNotEmpty())
                                        <div class="divide-y member-border-line rounded-[10px] border member-border-line member-bg-canvas">
                                            @foreach($gDiet->meals as $gMeal)
                                                <div class="p-3 grid grid-cols-1 sm:grid-cols-12 gap-1 sm:gap-3">
                                                    <div class="sm:col-span-4 text-xs font-semibold member-text-accent">
                                                        {{ $gMeal->meal_name ?: ucwords(str_replace('_', ' ', $gMeal->meal_type)) }}
                                                    </div>
                                                    <div class="sm:col-span-8 text-xs sm:text-sm member-text-fg leading-relaxed">
                                                        {{ $gMeal->items_description }}
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    @if(!empty($gDiet->guidelines))
                                        <div class="p-3 rounded-[10px] member-bg-canvas border member-border-line space-y-1.5">
                                            <p class="text-xs font-semibold member-text-fg">Recommended Foods &amp; Notes</p>
                                            <p class="text-xs member-text-muted whitespace-pre-line leading-relaxed">{{ $gDiet->guidelines }}</p>
                                        </div>
                                    @endif
                                </div>
                            </section>
                        @endforeach
                    </div>
                @endif
                @foreach($dietDocuments as $document)
                    <section x-show="nutritionTab === '{{ $loop->first ? 'current' : 'previous' }}'" class="rounded-[10px] border member-border-line member-bg-surface p-4 space-y-4">
                        <div class="flex items-center gap-3">
                            <div class="w-11 h-11 rounded-lg member-bg-brand-10 member-text-accent flex items-center justify-center shrink-0">
                                <svg aria-hidden="true" class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h6"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-medium member-text-muted">{{ $document->pdf_path ? 'PDF Plan' : 'Nutrition Plan' }}</p>
                                <h2 class="text-base font-semibold member-text-fg break-words">{{ $document->title }}</h2>
                            </div>
                            @if($loop->first)<span class="text-xs font-medium text-emerald-400 shrink-0">Latest Plan</span>@endif
                        </div>
                        <p class="text-xs member-text-muted">Plan date: {{ $document->plan_date?->format('d M Y') ?? 'Not specified' }}</p>
                        <div class="flex gap-2">
                            <a href="{{ route('custom-diets.document', $document->id) }}" class="min-h-11 flex-1 flex items-center justify-center rounded-lg member-bg-brand px-3 text-sm font-semibold member-text-on-brand">View Diet Plan</a>
                            @if($document->pdf_path)
                                <a href="{{ route('custom-diets.pdf', $document->id) }}" aria-label="Download diet PDF" class="min-h-11 flex items-center justify-center gap-1 rounded-lg border member-border-line px-3 text-xs font-medium member-text-fg">
                                    <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/></svg>
                                    PDF
                                </a>
                            @endif
                        </div>
                    </section>
                @endforeach
                @if($previousPlanCount === 0)
                    <div x-show="nutritionTab === 'previous'" class="rounded-[10px] border member-border-line member-bg-surface p-6 text-center text-sm member-text-muted">No previous plans yet.</div>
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

                        <div x-show="nutritionTab === '{{ $loop->first ? 'current' : 'previous' }}'" class="rounded-[10px] member-bg-surface border member-border-line p-4 sm:p-6 shadow-none space-y-6"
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
                            <div class="flex items-center justify-between gap-3 border-b member-border-line pb-3 flex-wrap">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2.5 flex-wrap">
                                        <h3 class="text-xl sm:text-2xl font-semibold member-text-fg tracking-tight truncate">{{ $diet->title }}</h3>
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold   member-bg-brand-15 member-text-accent border member-border-brand-30 shrink-0">
                                            {{ $loop->first ? 'Latest Plan' : 'Previous Plan' }}
                                        </span>
                                    </div>
                                    <p class="text-xs member-text-muted mt-1 flex items-center gap-2">
                                        <span>Daily Meal Schedule &amp; Target Nutrition</span>
                                        @if($diet->start_date)
                                            <span class="member-text-muted">•</span>
                                            <span>Since {{ \Carbon\Carbon::parse($diet->start_date)->format('d M') }}</span>
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <!-- 2. Daily Nutrition Summary Card (Full Width, Balanced & Responsive) -->
                            <div class="p-4 sm:p-5 rounded-[10px] member-bg-canvas border member-border-line space-y-4 ">
                                <!-- Top row: Big Calories & Date Selector -->
                                <div class="flex items-start justify-between gap-3 flex-wrap">
                                    <div>
                                        <span class="text-xs font-semibold   member-text-muted block mb-1">Daily Target Consumption</span>
                                        <div class="flex items-baseline gap-2">
                                            <span class="text-2xl sm:text-3xl font-semibold member-text-fg font-mono leading-none tracking-tight">
                                                <span x-text="loggedTotals.cals.toLocaleString()"></span>
                                            </span>
                                            <span class="text-sm sm:text-base font-semibold member-text-muted font-mono">
                                                / {{ number_format($targetCals) }} kcal
                                            </span>
                                        </div>
                                        <span class="text-xs member-text-accent font-medium block mt-1" 
                                              x-text="loggedTotals.count === 0 ? '0 of ' + mealsList.length + ' meals logged today' : (loggedTotals.count + ' of ' + mealsList.length + ' meals logged (' + loggedTotals.calsPct + '% completed)')">
                                        </span>
                                    </div>

                                    <!-- Date Switcher Pill -->
                                    <div class="flex items-center gap-1 p-1 rounded-[10px] member-bg-surface border member-border-line  shrink-0">
                                        <button type="button" @click="changeDay(-1)" class="w-8 h-8 rounded-lg hover:member-bg-raised member-text-muted hover:member-text-fg flex items-center justify-center transition-colors cursor-pointer" title="Previous Day">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                                        </button>
                                        <span class="px-3 py-1 text-xs font-semibold font-mono member-text-fg tracking-tight cursor-default" x-text="currentDisplayDate"></span>
                                        <button type="button" @click="changeDay(1)" class="w-8 h-8 rounded-lg hover:member-bg-raised member-text-muted hover:member-text-fg flex items-center justify-center transition-colors cursor-pointer" title="Next Day">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <!-- Subtle Progress Bar -->
                                <div class="w-full member-bg-raised rounded-full h-2.5 overflow-hidden border member-border-line">
                                    <div class="h-full rounded-full member-bg-brand transition-all duration-300 "
                                         :style="'width: ' + loggedTotals.calsPct + '%'"></div>
                                </div>

                                <!-- Macro Grid: Equal Symmetrical 3-Column Responsive Fill -->
                                <div class="grid grid-cols-3 gap-2.5 sm:gap-3.5 pt-1">
                                    <!-- Protein -->
                                    <div class="p-3 sm:p-3.5 rounded-[10px] bg-blue-500/10 border border-blue-500/20 text-center">
                                        <span class="text-xs sm:text-xs font-semibold  text-blue-400  block">Protein</span>
                                        <div class="text-base sm:text-xl font-semibold member-text-fg font-mono mt-0.5">
                                            <span x-text="loggedTotals.p"></span><span class="text-xs text-blue-300/80 font-normal"> / {{ $pGrams }}g</span>
                                        </div>
                                        <span class="text-xs text-blue-300/70 block mt-0.5 font-medium">Muscle Growth</span>
                                    </div>

                                    <!-- Carbs -->
                                    <div class="p-3 sm:p-3.5 rounded-[10px] bg-emerald-500/10 border border-emerald-500/20 text-center">
                                        <span class="text-xs sm:text-xs font-semibold  text-emerald-400  block">Carbs</span>
                                        <div class="text-base sm:text-xl font-semibold member-text-fg font-mono mt-0.5">
                                            <span x-text="loggedTotals.c"></span><span class="text-xs text-emerald-300/80 font-normal"> / {{ $cGrams }}g</span>
                                        </div>
                                        <span class="text-xs text-emerald-300/70 block mt-0.5 font-medium">Energy Fuel</span>
                                    </div>

                                    <!-- Fats -->
                                    <div class="p-3 sm:p-3.5 rounded-[10px] bg-rose-500/10 border border-rose-500/20 text-center">
                                        <span class="text-xs sm:text-xs font-semibold  text-rose-400  block">Fats</span>
                                        <div class="text-base sm:text-xl font-semibold member-text-fg font-mono mt-0.5">
                                            <span x-text="loggedTotals.f"></span><span class="text-xs text-rose-300/80 font-normal"> / {{ $fGrams }}g</span>
                                        </div>
                                        <span class="text-xs text-rose-300/70 block mt-0.5 font-medium">Healthy Joints</span>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. Refined Meal List (Clean, Bold, Perfectly Aligned) -->
                            <div class="space-y-3.5 pt-1">
                                <div class="flex items-center justify-between">
                                    <h4 class="text-xs font-semibold   member-text-muted flex items-center gap-2">
                                        <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 3v7a3 3 0 0 0 6 0V3M7 3v18m13-18c-3 2-4 6-4 10h4m0-10v18"/></svg></span>
                                        <span>Today's Meal Schedule</span>
                                    </h4>
                                    <span class="text-xs font-mono font-semibold member-text-muted">
                                        {{ count($preparedMeals) }} {{ count($preparedMeals) === 1 ? 'Meal' : 'Meals' }}
                                    </span>
                                </div>

                                @if(!empty($preparedMeals))
                                    <div class="space-y-3">
                                        @foreach($preparedMeals as $meal)
                                            <!-- Meal Card: Thumbnail + Clean Title & Time + Nutrition Strip + 44px Checkmark -->
                                            <div class="group rounded-[10px] member-bg-canvas border member-border-line hover:member-border-brand-40 p-3.5 sm:p-4 transition-all  space-y-3 cursor-pointer"
                                                 :class="isEaten({{ $meal['id'] }}) ? 'border-emerald-500/50 bg-emerald-500/[0.03]' : ''"
                                                 @click="openDetail(mealsList.find(m => m.id === {{ $meal['id'] }}))">

                                                <!-- Top Row: Thumbnail + Single Title with Time + Checkmark Button -->
                                                <div class="flex items-center gap-3.5 sm:gap-4">
                                                    <!-- Food Thumbnail (56px) with rounded corners & fallback -->
                                                    <div class="relative w-14 h-14 sm:w-16 sm:h-16 rounded-[10px] sm:rounded-[10px] overflow-hidden member-bg-surface border member-border-line shrink-0 ">
                                                        <img src="{{ $meal['image'] }}" 
                                                             alt="{{ $meal['name'] }}" 
                                                             loading="lazy"
                                                             class="w-full h-full object-cover transition-transform duration-300 "
                                                             onerror="this.onerror=null; this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');">
                                                        <div class="hidden w-full h-full flex items-center justify-center text-xl member-bg-surface">
                                                            <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 3v7a3 3 0 0 0 6 0V3M7 3v18m13-18c-3 2-4 6-4 10h4m0-10v18"/></svg>
                                                        </div>

                                                        <!-- Eaten Checkmark Overlay Badge -->
                                                        <div x-show="isEaten({{ $meal['id'] }})" x-cloak
                                                             class="absolute inset-0 bg-emerald-950/80 flex items-center justify-center member-text-fg transition-opacity">
                                                            <div class="w-6 h-6 rounded-full bg-emerald-500 text-neutral-950 flex items-center justify-center text-xs font-semibold shadow-none">✓</div>
                                                        </div>
                                                    </div>

                                                    <!-- Center Column: Single Title + Inline Time + Food Items Preview -->
                                                    <div class="min-w-0 flex-1">
                                                        <!-- Single Meal Name with Time right next to it -->
                                                        <div class="flex items-center gap-2 flex-wrap">
                                                            <h5 class="text-base sm:text-lg font-semibold member-text-fg tracking-tight group-hover:member-text-accent transition-colors leading-tight">
                                                                {{ $meal['name'] }}
                                                            </h5>
                                                            @if(!empty($meal['time']))
                                                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg member-bg-surface border member-border-line-80 text-xs font-semibold font-mono member-text-accent shrink-0">
                                                                    <svg class="w-3 h-3 member-text-accent" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                                    {{ $meal['time'] }}
                                                                </span>
                                                            @endif
                                                        </div>

                                                        <!-- Food Items Portion Preview -->
                                                        <p class="text-xs member-text-muted mt-1 line-clamp-1 leading-relaxed">
                                                            {{ implode(' • ', array_map(fn($it) => $it['name'], array_slice($meal['items'], 0, 3))) }}
                                                            @if(count($meal['items']) > 3)
                                                                <span class="member-text-muted">+{{ count($meal['items']) - 3 }} more</span>
                                                            @endif
                                                        </p>
                                                    </div>

                                                    <!-- Separate 'Mark as eaten' action button (>=44px touch target) -->
                                                    <button type="button" 
                                                            @click.stop="toggleEaten({{ $meal['id'] }})"
                                                            :class="isEaten({{ $meal['id'] }}) 
                                                                ? 'bg-emerald-500 text-neutral-950 shadow-none shadow-emerald-500/25 ring-2 ring-emerald-400' 
                                                                : 'member-bg-surface member-text-muted hover:member-text-fg border member-border-line-80 hover:member-border-line'"
                                                            class="w-11 h-11 rounded-[10px] flex items-center justify-center transition-all cursor-pointer shrink-0 ml-auto"
                                                            :title="isEaten({{ $meal['id'] }}) ? 'Marked as eaten (click to undo)' : 'Mark as eaten'">
                                                        <svg class="w-5 h-5 transition-transform" :class="isEaten({{ $meal['id'] }}) ? 'scale-110' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                                        </svg>
                                                    </button>
                                                </div>

                                                <!-- Bottom Nutrition Strip: BIG, PROMINENT, CLEARLY ALIGNED -->
                                                <div class="pt-2.5 border-t member-border-line-80 flex items-center justify-between gap-3 text-xs flex-wrap">
                                                    <div class="flex items-center gap-3 sm:gap-4 font-mono flex-wrap">
                                                        <!-- Calories -->
                                                        <div class="flex items-center gap-1.5 member-text-fg font-semibold text-sm sm:text-base">
                                                            <span class="text-amber-400 text-sm"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c1 5 6 6 6 12a6 6 0 1 1-12 0c0-3 2-5 4-7 0 3 1 4 2 4 2-3 1-6 0-9z"/></svg></span>
                                                            <span>{{ number_format($meal['calories']) }}</span>
                                                            <span class="text-xs text-amber-400 font-semibold">kcal</span>
                                                        </div>

                                                        <span class="member-text-muted hidden sm:inline">•</span>

                                                        <!-- Protein -->
                                                        <div class="flex items-center gap-1 text-xs sm:text-sm font-semibold">
                                                            <span class="member-text-muted text-xs">Prot:</span>
                                                            <span class="text-blue-400 font-mono font-semibold">{{ $meal['protein'] }}g</span>
                                                        </div>

                                                        <span class="member-text-muted hidden sm:inline">•</span>

                                                        <!-- Carbs -->
                                                        <div class="flex items-center gap-1 text-xs sm:text-sm font-semibold">
                                                            <span class="member-text-muted text-xs">Carb:</span>
                                                            <span class="text-emerald-400 font-mono font-semibold">{{ $meal['carbs'] }}g</span>
                                                        </div>

                                                        <span class="member-text-muted hidden sm:inline">•</span>

                                                        <!-- Fats -->
                                                        <div class="flex items-center gap-1 text-xs sm:text-sm font-semibold">
                                                            <span class="member-text-muted text-xs">Fat:</span>
                                                            <span class="text-rose-400 font-mono font-semibold">{{ $meal['fat'] }}g</span>
                                                        </div>
                                                    </div>

                                                    <span class="text-xs member-text-accent font-semibold group-hover:underline flex items-center gap-1">
                                                        <span>Details</span>
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                                    </span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <div class="py-8 text-center text-xs member-text-muted member-bg-canvas-50 rounded-[10px] border border-dashed member-border-line">
                                        No meals scheduled in this plan yet.
                                    </div>
                                @endif
                            </div>

                            <!-- 4. Guidelines / Advice from Trainer or Nutritionist -->
                            @if(!empty($diet->guidelines))
                                <div class="p-4 sm:p-5 rounded-[10px] member-bg-brand-5 border member-border-brand-20 space-y-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-base"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18h6m-5 3h4M8 14a6 6 0 1 1 8 0l-1 2H9z"/></svg></span>
                                        <span class="font-semibold   text-xs member-text-accent">Notes from Trainer / Nutritionist:</span>
                                    </div>
                                    <p class="text-xs member-text-muted leading-relaxed pl-6">
                                        {{ $diet->guidelines }}
                                    </p>
                                </div>
                            @endif

                            <!-- 5. Accessible Meal Details Bottom Sheet / Modal (Refined Professional UI/UX) -->
                            <div x-show="activeMealModal" x-cloak x-trap.inert.noscroll="!!activeMealModal" role="dialog" aria-modal="true" :aria-label="activeMealModal?.name || 'Meal details'" 
                                 class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/85 transition-opacity"
                                 @keydown.escape.stop="closeDetail()">
                                
                                <div class="w-full max-w-lg rounded-t-3xl sm:rounded-[10px] member-bg-raised border member-border-line-90 shadow-none flex flex-col max-h-[92vh] overflow-hidden"
                                     @click.away="closeDetail()">
                                    
                                    <!-- Mobile Drag Handle Indicator -->
                                    <div class="pt-3 pb-1 flex justify-center sm:hidden shrink-0">
                                        <div class="w-10 h-1 rounded-full member-bg-raised-80"></div>
                                    </div>

                                    <!-- Scrollable Modal Content -->
                                    <div class="p-5 sm:p-6 overflow-y-auto space-y-5">
                                        
                                        <!-- Header: Photo Thumbnail, Title & Timing -->
                                        <div class="flex items-start justify-between gap-3 pb-4 border-b member-border-line-80">
                                            <div class="flex items-center gap-3.5 min-w-0">
                                                <div class="w-16 h-16 sm:w-18 sm:h-18 rounded-[10px] overflow-hidden member-bg-canvas border member-border-line shrink-0 shadow-none relative">
                                                    <img :src="activeMealModal?.image" 
                                                         :alt="activeMealModal?.name" 
                                                         class="w-full h-full object-cover">
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <h3 class="text-lg sm:text-xl font-semibold member-text-fg tracking-tight leading-tight truncate" x-text="activeMealModal?.name"></h3>
                                                        <template x-if="activeMealModal?.time">
                                                            <span class="px-2.5 py-0.5 rounded-md text-xs font-semibold font-mono member-bg-raised member-text-accent border member-border-line-80 shrink-0 flex items-center gap-1">
                                                                <svg class="w-3 h-3 member-text-accent" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                                <span x-text="activeMealModal?.time"></span>
                                                            </span>
                                                        </template>
                                                    </div>
                                                    <span class="text-xs member-text-muted mt-1 block font-medium" x-text="activeMealModal?.type"></span>
                                                </div>
                                            </div>

                                            <button type="button" @click="closeDetail()" aria-label="Close meal details" class="min-w-11 min-h-11 rounded-[10px] member-text-muted hover:member-text-fg hover:member-bg-raised flex items-center justify-center transition-colors cursor-pointer shrink-0" title="Close">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        </div>

                                        <!-- Total Nutrition Cards (Balanced 4-column responsive grid) -->
                                        <div class="grid grid-cols-4 gap-2 text-center">
                                            <div class="p-3 rounded-[10px] member-bg-canvas border member-border-line">
                                                <span class="text-xs font-semibold text-amber-400 block  ">Calories</span>
                                                <span class="text-base sm:text-lg font-semibold member-text-fg font-mono block mt-1" x-text="activeMealModal?.calories ? activeMealModal.calories + ' kcal' : '—'"></span>
                                            </div>
                                            <div class="p-3 rounded-[10px] member-bg-canvas border member-border-line">
                                                <span class="text-xs font-semibold text-blue-400 block  ">Protein</span>
                                                <span class="text-base sm:text-lg font-semibold member-text-fg font-mono block mt-1" x-text="activeMealModal?.protein ? activeMealModal.protein + 'g' : '—'"></span>
                                            </div>
                                            <div class="p-3 rounded-[10px] member-bg-canvas border member-border-line">
                                                <span class="text-xs font-semibold text-emerald-400 block  ">Carbs</span>
                                                <span class="text-base sm:text-lg font-semibold member-text-fg font-mono block mt-1" x-text="activeMealModal?.carbs ? activeMealModal.carbs + 'g' : '—'"></span>
                                            </div>
                                            <div class="p-3 rounded-[10px] member-bg-canvas border member-border-line">
                                                <span class="text-xs font-semibold text-rose-400 block  ">Fats</span>
                                                <span class="text-base sm:text-lg font-semibold member-text-fg font-mono block mt-1" x-text="activeMealModal?.fat ? activeMealModal.fat + 'g' : '—'"></span>
                                            </div>
                                        </div>

                                        <!-- Food Items & Portions Section -->
                                        <div class="space-y-3 pt-1">
                                            <div class="flex items-center justify-between">
                                                <h4 class="text-xs font-semibold   member-text-muted flex items-center gap-2">
                                                    <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h18a9 9 0 0 1-18 0zm9-2V3m0 6 5-5M12 9 7 4"/></svg></span>
                                                    <span>Food Items &amp; Portions</span>
                                                </h4>
                                                <span class="text-xs font-mono font-semibold member-text-accent" x-text="(activeMealModal?.items?.length || 0) + ' items'"></span>
                                            </div>

                                            <!-- Item Cards with High-End Layout -->
                                            <div class="space-y-2">
                                                <template x-for="(food, fIdx) in (activeMealModal?.items || [])" :key="fIdx">
                                                    <div class="p-3 sm:p-3.5 rounded-[10px] member-bg-canvas border member-border-line-90 hover:member-border-line transition-all flex items-center justify-between gap-3 ">
                                                        <div class="flex items-start gap-3 min-w-0 flex-1">
                                                            <span class="w-5 h-5 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-xs font-semibold shrink-0 mt-0.5 ">✓</span>
                                                            <div class="min-w-0 flex-1">
                                                                <span class="font-semibold text-sm member-text-fg block leading-snug" x-text="food.name"></span>
                                                                <template x-if="food.portion">
                                                                    <span class="text-xs member-text-muted block mt-0.5 font-medium leading-relaxed" x-text="food.portion"></span>
                                                                </template>
                                                            </div>
                                                        </div>
                                                        
                                                        <template x-if="food.macros">
                                                            <div class="px-2.5 py-1 rounded-[10px] member-bg-raised border member-border-line text-right shrink-0">
                                                                <span class="text-xs font-mono font-semibold member-text-accent block" x-text="food.macros"></span>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>
                                                <template x-if="!activeMealModal?.items || activeMealModal?.items.length === 0">
                                                    <div class="text-xs member-text-muted italic py-4 text-center member-bg-canvas rounded-[10px] border member-border-line">
                                                        No specific ingredients listed.
                                                    </div>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- Content Beneath Food Items: Preparation Notes & Trainer Advice -->
                                        <div class="space-y-3 pt-2 border-t member-border-line-80">
                                            <h4 class="text-xs font-semibold   member-text-muted flex items-center gap-2">
                                                <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18h6m-5 3h4M8 14a6 6 0 1 1 8 0l-1 2H9z"/></svg></span>
                                                <span>Preparation &amp; Trainer Advice</span>
                                            </h4>

                                            <div class="p-4 rounded-[10px] member-bg-canvas border member-border-brand-20 space-y-2.5">
                                                <div class="flex items-start gap-3">
                                                    <span class="w-8 h-8 rounded-[10px] member-bg-brand-15 member-text-accent flex items-center justify-center text-sm shrink-0 border member-border-brand-30 font-semibold">
                                                        PT
                                                    </span>
                                                    <div class="min-w-0 flex-1">
                                                        <span class="text-xs font-semibold member-text-fg block">Certified Coach Guidance</span>
                                                        <p class="text-xs member-text-muted mt-1 leading-relaxed" 
                                                           x-text="activeMealModal?.guidelines ? activeMealModal.guidelines : 'Cook with minimal processed oils. Ensure proper hydration with 400–500ml water before or after eating to maximize nutrient absorption and lean muscle recovery.'">
                                                        </p>
                                                    </div>
                                                </div>

                                                <!-- Hydration Pill Strip -->
                                                <div class="pt-2 border-t member-border-line-80 flex items-center gap-2 text-xs text-sky-300">
                                                    <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c4 5 6 8 6 11a6 6 0 0 1-12 0c0-3 2-6 6-11z"/></svg></span>
                                                    <span>Keep at least 20 minutes gap between meal and cold water intake.</span>
                                                </div>
                                            </div>
                                        </div>

                                    </div>

                                    <!-- Sticky Bottom Action Footer -->
                                    <div class="p-4 sm:p-5 member-bg-canvas border-t member-border-line flex items-center gap-3 shrink-0">
                                        <button type="button" 
                                                @click="toggleEaten(activeMealModal.id)"
                                                :class="isEaten(activeMealModal?.id) 
                                                    ? 'bg-emerald-600 hover:bg-emerald-500 member-text-fg shadow-emerald-500/25 ring-2 ring-emerald-400' 
                                                    : 'member-bg-brand hover:member-bg-brand-hover member-text-on-brand '"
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
                                        <button type="button" @click="closeDetail()" class="min-h-11 py-3.5 px-5 rounded-[10px] member-bg-raised hover:member-bg-raised member-text-fg text-xs sm:text-sm font-semibold transition-colors cursor-pointer shrink-0">
                                            Close
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                @elseif($dietDocuments->isEmpty())
                    <div x-show="nutritionTab === 'current'" class="p-12 rounded-[10px] member-bg-surface border member-border-line text-center space-y-3">
                        <div class="w-14 h-14 rounded-[10px] member-bg-brand-15 member-text-accent flex items-center justify-center mx-auto text-2xl border member-border-brand-30 shadow-none">
                            <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h18a9 9 0 0 1-18 0zm9-2V3m0 6 5-5M12 9 7 4"/></svg>
                        </div>
                        <h4 class="text-lg font-semibold member-text-fg">No Personal Diet Plan Assigned</h4>
                        <p class="text-xs member-text-muted max-w-sm mx-auto leading-relaxed">
                            Ask your gym trainer or certified nutritionist to create a tailored meal schedule{{ $generalDiets->isNotEmpty() ? ', or browse the gym General Diets.' : ' suited to your transformation goals.' }}
                        </p>
                        @if($generalDiets->isNotEmpty())
                            <div class="pt-1">
                                <button type="button" @click="nutritionTab = 'general'" class="min-h-11 px-5 py-2.5 rounded-[10px] member-bg-brand member-text-on-brand text-xs font-semibold">
                                    View General Diets ({{ $generalDiets->count() }})
                                </button>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
