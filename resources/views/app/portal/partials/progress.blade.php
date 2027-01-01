<div x-show="tab === 'attendance'" x-cloak class="member-screen member-screen-progress space-y-4" x-data="{ progressSection: 'body' }" @portal-attendance.window="progressSection = 'attendance'"><h1 class="text-2xl member-text-fg font-semibold">Progress</h1><div class="member-segment grid grid-cols-2 gap-1 rounded-xl border member-border-line member-bg-surface p-1">@foreach(['body'=>'Body','attendance'=>'Attendance'] as $key=>$label)<button type="button" :aria-pressed="progressSection === @js($key)" @click="progressSection = @js($key)" :class="progressSection === @js($key) ? 'member-bg-raised member-text-accent' : 'member-text-muted'" class="min-h-11 rounded-lg">{{ $label }}</button>@endforeach</div><div x-show="progressSection === 'body'" class="space-y-3">
    <h2 class="text-xl font-semibold member-text-fg tracking-tight">Body measurements</h2>
    @if(empty($latestMeasurement))
        <section class="text-center member-text-fg px-3 py-8 space-y-4">
            <svg aria-hidden="true" class="mx-auto member-bg-raised rounded-full" width="144" height="144" viewBox="0 0 144 144" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round">
                <ellipse cx="71" cy="52" rx="43" ry="19"/>
                <ellipse cx="71" cy="52" rx="24" ry="10"/>
                <path d="M28 52v28c0 22 49 14 77 33l8-26C86 68 39 79 28 60M114 52v29l-2 6M40 65v10m9-7v6m10-4v7m10-6v6m10-6v9m10-11v9m10-11v13m9-18v14M41 79v9m10-7v6m10-4v11m11-9v7m11-4v12m10-9v7"/>
                <path class="member-text-accent" stroke-width="6" d="M112 86l-8 26"/>
            </svg>
            <h3 class="text-xl font-semibold">No measurements yet</h3>
            <p class="text-sm member-text-muted max-w-xs mx-auto">Ask a trainer at the gym to take your first measurements.</p>
            @php
                $gymNumber = preg_replace('/[^0-9+]/', '', (string) ($tenant?->phone ?? ''));
            @endphp
            @if(preg_match('/^\+?[0-9]{7,15}$/', $gymNumber))
                <a href="tel:{{ $gymNumber }}" class="inline-flex items-center justify-center min-h-12 px-6 rounded-xl member-bg-brand member-text-on-brand font-semibold">Contact Gym</a>
            @else
                <p class="text-sm member-text-muted">Visit reception for help.</p>
            @endif
        </section>
        <aside class="member-bg-surface rounded-xl p-4">
            <h3 class="font-semibold member-text-fg">Track your progress</h3>
            <p class="text-sm member-text-muted mt-1">After your second measurement, you’ll see how your measurements have changed.</p>
        </aside>
    @else
        @php
            $previous = $measurements[1] ?? null;
            $fields = [
                'weight'=>'Weight', 'height'=>'Height', 'bmi'=>'BMI', 'body_fat'=>'Body fat',
                'visceral_fat'=>'Visceral fat', 'resting_metabolism'=>'Resting metabolism', 'body_age'=>'Body age',
                'neck'=>'Neck', 'shoulders'=>'Shoulders', 'chest'=>'Chest', 'waist'=>'Waist',
                'upper_abdomen'=>'Upper abdomen', 'lower_abdomen'=>'Lower abdomen', 'hips'=>'Hips',
                'bicep'=>'Biceps', 'bicep_left'=>'Left bicep', 'bicep_right'=>'Right bicep',
                'forearm'=>'Forearm', 'wrist'=>'Wrist', 'thighs'=>'Thighs', 'thigh_left'=>'Left thigh',
                'thigh_right'=>'Right thigh', 'calves'=>'Calves', 'ankle'=>'Ankle',
            ];
            $units = ['weight'=>'kg','height'=>'cm','bmi'=>'','body_fat'=>'%','visceral_fat'=>'','resting_metabolism'=>'kcal','body_age'=>'yr'];
            $dateOf = static fn ($report) => empty($report['date']) ? null : \Carbon\CarbonImmutable::parse($report['date']);
            $latestDate = $dateOf($latestMeasurement);
            $series = [];
            foreach ($fields as $key => $label) {
                if ($latestDate && is_numeric($latestMeasurement[$key] ?? null)) {
                    $series[$key] = ['label'=>$label, 'unit'=>$units[$key] ?? 'in', 'points'=>[]];
                }
            }
            foreach (array_reverse($measurements) as $report) {
                $day = $dateOf($report);
                if (!$day || !$latestDate || $day->lt($latestDate->subYearNoOverflow()->startOfDay())) continue;
                foreach ($series as $key => $metric) {
                    if (is_numeric($report[$key] ?? null)) {
                        $series[$key]['points'][] = [$day->timestamp, (float)$report[$key], $day->format('d M Y')];
                    }
                }
            }
            $series = array_values(array_filter($series, static fn ($metric) => count($metric['points']) >= 2));
            $cutoffs = [];
            if ($latestDate) {
                foreach ([3,6,12] as $months) {
                    $cutoffs[$months] = $latestDate->subMonthsNoOverflow($months)->startOfDay()->timestamp;
                }
            }
        @endphp
        <p class="text-sm member-text-muted">Last measured {{ $latestDate?->format('d M Y') ?? '—' }}</p>
        @if($series)
            <section class="member-bg-surface rounded-xl p-4 space-y-3 member-text-fg" x-data="{
                series: {{ Js::from($series) }}, cutoffs: {{ Js::from($cutoffs) }}, selected: 0, months: 3,
                get metric() { return this.series[this.selected] },
                get recent() { return this.metric.points.filter(p => p[0] >= this.cutoffs[this.months]) },
                get last() { return this.metric.points.at(-1) },
                get change() {
                    const prev = this.metric.points.at(-2)
                    const delta = Math.round((this.last[1] - prev[1]) * 100) / 100
                    return (delta > 0 ? '+' : '') + delta + ' ' + this.metric.unit + ' since ' + prev[2]
                },
                get coordinates() {
                    const rows = this.recent
                    if (rows.length < 2) return []
                    const values = rows.map(p => p[1])
                    const low = Math.min(...values), span = Math.max(...values) - low
                    const duration = rows.at(-1)[0] - rows[0][0]
                    return rows.map(([time,value,date],i) => ({
                        x: 6 + 288 * (duration ? (time - rows[0][0]) / duration : i / (rows.length - 1)),
                        y: span ? 90 - 80 * (value - low) / span : 50, value, date
                    }))
                }
            }">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <select aria-label="Measurement" x-model.number="selected" class="rounded-lg member-bg-raised member-text-fg text-sm font-semibold p-2 max-w-full">
                        @foreach($series as $index => $metric)
                            <option value="{{ $index }}">{{ $metric['label'] }}</option>
                        @endforeach
                    </select>
                    <div class="flex gap-1">
                        @foreach([3=>'3M',6=>'6M',12=>'1Y'] as $range=>$caption)
                            <button type="button" class="rounded-lg px-3 min-h-11 text-sm font-semibold" :aria-pressed="months === {{ $range }}" :class="months === {{ $range }} ? 'member-bg-brand member-text-on-brand' : 'member-text-muted'" @click="months = {{ $range }}">{{ $caption }}</button>
                        @endforeach
                    </div>
                </div>
                <strong class="block text-3xl" x-text="last[1] + ' ' + metric.unit"></strong>
                <p class="text-sm member-text-muted" x-text="change"></p>
                <div x-show="recent.length >= 2">
                    <svg class="w-full member-text-accent" viewBox="0 0 300 100" role="img" :aria-label="metric.label + ' trend. ' + recent.map(p => p[2] + ' ' + p[1]).join(', ')">
                        <path d="M6 10H294M6 50H294M6 90H294" stroke="currentColor" opacity=".18"/>
                        <polyline fill="none" stroke="currentColor" stroke-width="2" :points="coordinates.map(p => p.x + ',' + p.y).join(' ')"/>
                        <path fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round" :d="coordinates.map(p => 'M' + p.x + ' ' + p.y + 'h0.01').join(' ')"/>
                    </svg>
                    <div class="flex justify-between text-xs member-text-muted">
                        <span x-text="recent[0]?.[2]"></span><span x-text="last[2]"></span>
                    </div>
                </div>
                <p x-show="recent.length < 2" class="text-sm member-text-muted">Only one reading in this period. Select a longer range.</p>
            </section>
        @endif
        <table class="w-full text-sm member-text-fg text-right">
            <caption class="text-left font-semibold text-base py-3">{{ $previous ? 'Measurements' : 'First measurement' }}</caption>
            <thead class="text-xs member-text-muted">
                <tr>
                    <th class="text-left py-2">Metric</th>
                    <th>{{ $latestDate?->format('d M') ?? 'Latest' }}</th>
                    @if($previous)
                        <th>{{ $dateOf($previous)?->format('d M') ?? 'Previous' }}</th>
                        <th>Change</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach($fields as $key => $label)
                    @php
                        $current = $latestMeasurement[$key] ?? null;
                        $prior = $previous[$key] ?? null;
                        $delta = is_numeric($current) && is_numeric($prior) ? round($current - $prior, 2) : null;
                    @endphp
                    @if(is_numeric($current) || is_numeric($prior))
                        <tr class="border-t member-border-line">
                            <th scope="row" class="text-left py-3 font-medium">{{ $label }} <span class="text-xs member-text-muted">{{ $units[$key] ?? 'in' }}</span></th>
                            <td class="font-semibold">{{ is_numeric($current) ? $current : '—' }}</td>
                            @if($previous)
                                <td class="member-text-muted">{{ is_numeric($prior) ? $prior : '—' }}</td>
                                <td>{{ $delta === null ? '—' : (($delta > 0 ? '+' : '').$delta) }}</td>
                            @endif
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
        @if($previous)
            <details class="member-bg-surface rounded-xl p-3 space-y-3">
                <summary class="cursor-pointer member-text-fg font-semibold py-2">Assessment History</summary>
                @include('app.portal.partials.measurement-trends')
        @else
            @include('app.portal.partials.measurement-trends')
        @endif

                                @foreach($measurements as $idx => $m)
<details @if(!$previous) open @endif class="rounded-xl member-bg-canvas-70 border member-border-line p-3 space-y-2"><summary class="min-h-11 cursor-pointer text-sm font-semibold member-text-fg">{{ \Carbon\Carbon::parse($m['date'] ?? now())->format('d M Y') }} · View full report</summary>

                                        <!-- Log Header -->
                                        <div class="flex items-center justify-between gap-2 flex-wrap">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="px-2 py-0.5 rounded-lg member-bg-brand-15 member-text-accent font-semibold font-mono text-xs border member-border-brand-25">
                                                    {{ \Carbon\Carbon::parse($m['date'] ?? now())->format('d M Y') }}
                                                </span>
                                                @if(!empty($m['weight']))
                                                    <span class="font-semibold member-text-fg text-xs">⚖️ {{ $m['weight'] }} kg</span>
                                                @endif
                                                @if(!empty($m['bmi']))
                                                    <span class="member-text-accent font-semibold text-xs member-bg-brand-15 border member-border-brand-25 px-2 py-0.5 rounded-lg">BMI {{ $m['bmi'] }}</span>
                                                @endif
                                                @if(!empty($m['body_fat']))
                                                    <span class="member-text-accent font-semibold text-xs member-bg-brand-15 border member-border-brand-25 px-2 py-0.5 rounded-lg">{{ $m['body_fat'] }}% Fat</span>
                                                @endif
                                            </div>
                                            <span class="text-xs member-text-muted">
                                                By {{ $m['logged_by'] ?? 'Trainer' }}
                                            </span>
                                        </div>

                                        <!-- Body Measurement Mini-Tiles Grid -->
                                        @php
                                            $mBicep = $m['bicep'] ?? ($m['bicep_left'] ?? null);
                                            $mThigh = $m['thighs'] ?? ($m['thigh_left'] ?? null);
                                        @endphp
                                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center">
                                            @if(!empty($m['height']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Height</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['height'] }} cm</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['waist']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Waist</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['waist'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['chest']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Chest</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['chest'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($mBicep))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Arms</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $mBicep }}"</span>
                                                </div>
                                            @endif
                                            @foreach(['bicep_left' => 'Left Bicep', 'bicep_right' => 'Right Bicep', 'thigh_left' => 'Left Thigh', 'thigh_right' => 'Right Thigh'] as $metricKey => $metricLabel)
                                                @if(isset($m[$metricKey]) && $m[$metricKey] !== '')
                                                    <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                        <span class="text-xs font-semibold member-text-muted block">{{ $metricLabel }}</span>
                                                        <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m[$metricKey] }} in</span>
                                                    </div>
                                                @endif
                                            @endforeach
                                            @if(!empty($m['hips']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Hips</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['hips'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($mThigh))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Thighs</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $mThigh }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['shoulders']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Shoulders</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['shoulders'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['calves']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Calves</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['calves'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['neck']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Neck</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['neck'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['forearm']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Forearm</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['forearm'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['wrist']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Wrist</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['wrist'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['upper_abdomen']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Upper Abd.</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['upper_abdomen'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['lower_abdomen']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Lower Abd.</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['lower_abdomen'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['ankle']))
                                                <div class="p-2 rounded-[10px] member-bg-surface border member-border-line">
                                                    <span class="text-xs font-semibold   member-text-muted block">Ankle</span>
                                                    <span class="text-xs font-semibold member-text-fg block mt-0.5">{{ $m['ankle'] }}"</span>
                                                </div>
                                            @endif
                                        </div>

                                        @if(!empty($m['visceral_fat']) || !empty($m['resting_metabolism']) || !empty($m['body_age']))
                                            <div class="flex items-center gap-1.5 flex-wrap pt-1 border-t member-border-line">
                                                <span class="text-xs  font-semibold  member-text-accent">BCA:</span>
                                                @if(!empty($m['visceral_fat']))
                                                    <span class="px-2 py-0.5 rounded member-bg-brand-10 border member-border-brand-20 text-xs font-semibold member-text-muted">V.F. {{ $m['visceral_fat'] }}</span>
                                                @endif
                                                @if(!empty($m['resting_metabolism']))
                                                    <span class="px-2 py-0.5 rounded member-bg-brand-10 border member-border-brand-20 text-xs font-semibold member-text-muted">R.M. {{ $m['resting_metabolism'] }} kcal</span>
                                                @endif
                                                @if(!empty($m['body_age']))
                                                    <span class="px-2 py-0.5 rounded member-bg-brand-10 border member-border-brand-20 text-xs font-semibold member-text-muted">Body Age {{ $m['body_age'] }} yrs</span>
                                                @endif
                                            </div>
                                        @endif

                                        <!-- Custom Metrics -->
                                        @if(!empty($m['custom_metrics']) && is_array($m['custom_metrics']))
                                            <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                                                @foreach($m['custom_metrics'] as $cm)
                                                    @if(!empty($cm['name']) && !empty($cm['value']))
                                                        <span class="px-2 py-0.5 rounded-lg text-xs font-semibold member-bg-brand-10 member-text-accent border member-border-brand-20">{{ $cm['name'] }}: {{ $cm['value'] }}</span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif

                                        @if(!empty($m['notes']))
                                            <div class="p-2.5 rounded-[10px] member-bg-surface border member-border-line text-xs member-text-muted italic flex items-start gap-2">
                                                <span class="text-xs shrink-0"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11a8 8 0 0 1-8 8H5l2-4a8 8 0 1 1 14-4z"/></svg></span>
                                                <span>&ldquo;{{ $m['notes'] }}&rdquo;</span>
                                            </div>
                                        @endif
</details>
                                @endforeach
        @if($previous)
            </details>
        @endif
    @endif
</div><div x-show="progressSection === 'attendance'" class="space-y-4">
<!-- Attendance and weekly consistency -->
            <section class="rounded-[10px] member-bg-surface border member-border-line p-4 space-y-4 member-text-fg">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-lg font-semibold">Attendance</h2>
                    <span class="text-xs member-text-muted">{{ now()->format('F Y') }}</span>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-[10px] border member-border-line member-bg-canvas p-3">
                        <p class="text-xs font-medium member-text-muted">Monthly visits</p>
                        <p class="mt-2 text-3xl font-semibold tracking-tight tabular-nums member-text-accent">{{ $thisMonthCheckins }}</p>
                        <p class="mt-1 text-xs member-text-muted">{{ now()->format('F Y') }}</p>
                    </div>
                    <div class="rounded-[10px] border member-border-line member-bg-canvas p-3">
                        <p class="text-xs font-medium member-text-muted">Total visits</p>
                        <p class="mt-2 text-3xl font-semibold tracking-tight tabular-nums member-text-fg">{{ $totalCheckins }}</p>
                        <p class="mt-1 text-xs member-text-muted">All time</p>
                    </div>
                </div>
                <!-- Weekly Consistency Dots (Mon - Sun Streak) -->
                <div class="relative z-10 pt-2 border-t member-border-line-80">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-semibold   member-text-muted flex items-center gap-1">
                            <span>This week</span>
                        </span>
                        <span class="text-xs member-text-muted">
                            {{ count(array_filter($currentWeekDays, fn($d) => $d['attended'])) }} / 7 Days Active
                        </span>
                    </div>

                    <div class="grid grid-cols-7 gap-1.5 sm:gap-2 text-center">
                        @foreach($currentWeekDays as $day)
                            <div class="py-2 px-1 rounded-[10px] flex flex-col items-center justify-center gap-1 border transition-all {{ $day['attended'] ? 'bg-emerald-500/10 border-emerald-500/20 text-emerald-400' : ($day['isToday'] ? 'member-bg-brand-10 member-border-brand-30 member-text-accent ring-1 member-ring-brand-25' : 'member-bg-canvas-50 member-border-line-80 member-text-muted') }}">
                                <span class="text-xs font-semibold ">{{ $day['day'] }}</span>
                                <div class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold {{ $day['attended'] ? 'bg-emerald-500/15 text-emerald-400' : ($day['isToday'] ? 'border-2 member-border-brand member-text-accent' : 'member-bg-raised member-text-muted') }}">
                                    @if($day['attended'])
                                        ✓
                                    @else
                                        {{ $day['date'] }}
                                    @endif
                                </div>
                                <span class="text-xs font-semibold  tracking-tight">
                                    @if($day['attended'])
                                        Done
                                    @elseif($day['isToday'])
                                        Today
                                    @else
                                        —
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>


                @include('app.portal.partials.attendance-calendar')

                <!-- GYM ATTENDANCE & VISITS HISTORY LOG -->
                <div class="rounded-[10px] member-bg-surface border member-border-line p-4 sm:p-5 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="text-base font-semibold member-text-fg">Visit history</h3>
                            <p class="text-xs member-text-muted mt-1">Your recent gym visits</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-lg leading-tight font-semibold tabular-nums member-text-fg">{{ $member->attendance->count() }}</p>
                            <p class="text-xs member-text-muted">Shown</p>
                        </div>
                    </div>

                    @if($member->attendance->isNotEmpty())
                        <div class="divide-y member-divide-line">
                            @foreach($member->attendance as $att)
                                <div class="py-3.5 flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl member-bg-raised border member-border-line flex items-center justify-center member-text-accent shrink-0"><svg aria-hidden="true" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m-13 5 2 2 4-4"/></svg></div>
                                        <div>
                                            <div class="text-sm font-semibold leading-snug member-text-fg">
                                                {{ $att->date ? $att->date->format('l, d M Y') : ($att->check_in ? $att->check_in->format('l, d M Y') : 'Recent Visit') }}
                                            </div>
                                            <div class="text-xs sm:text-sm member-text-muted font-medium tabular-nums mt-1">
                                                {{ $att->check_in ? $att->check_in->format('h:i A') : '—' }}
                                            </div>
                                        </div>
                                    </div>
                                    <span class="px-2.5 py-1 rounded-md text-xs font-medium bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 shrink-0">
                                        <span aria-hidden="true">✓</span> Visited
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="py-8 text-center text-xs member-text-muted member-bg-canvas-50 rounded-[10px]">
                            No attendance visits recorded yet.
                        </div>
                    @endif
                </div>
</div></div>