<div x-show="tab === 'attendance'" x-cloak class="member-screen member-screen-progress space-y-4" x-data="{ progressSection: 'body' }" @portal-attendance.window="progressSection = 'attendance'"><h1 class="text-2xl text-white font-semibold">Progress</h1><div class="member-segment grid grid-cols-2 gap-1 rounded-xl border border-[#26282D] bg-[#141518] p-1">@foreach(['body'=>'Body','attendance'=>'Attendance'] as $key=>$label)<button type="button" @click="progressSection = @js($key)" :class="progressSection === @js($key) ? 'bg-[#26282D] text-[#F5A524]' : 'text-slate-300'" class="min-h-11 rounded-lg">{{ $label }}</button>@endforeach</div><div x-show="progressSection === 'body'" class="space-y-3">
                <details open class="rounded-xl bg-[#141518] border border-[#26282D] p-3 space-y-3" x-data="{ showAllMeasurements: true }">
                    <summary class="flex items-center justify-between gap-3 cursor-pointer list-none">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-[10px] bg-[#F5A524]/15 text-[#F5A524] flex items-center justify-center font-semibold text-lg shrink-0 border border-[#F5A524]/30">
                                ⚖️
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm sm:text-base font-semibold text-white tracking-tight truncate">Body measurements</h3>
                                <p class="text-xs font-medium text-slate-300 truncate">
                                    @if(!empty($latestMeasurement))
                                        Latest check-in: {{ \Carbon\Carbon::parse($latestMeasurement['date'] ?? now())->format('d M Y') }}
                                    @else
                                        Tracked date-wise by your gym trainer
                                    @endif
                                </p>
                            </div>
                        </div>

                        @if(!empty($measurements))
                            <span class="px-2.5 py-1 rounded-[10px] text-xs font-semibold uppercase tracking-wider bg-[#F5A524]/15 text-[#F5A524] border border-[#F5A524]/30 shrink-0">
                                {{ count($measurements) }} {{ count($measurements) === 1 ? 'Check-in' : 'Check-ins' }}
                            </span>
                        @endif
                    </summary>

                    @if(!empty($latestMeasurement))
                        @php
                            $prevMeasurement = count($measurements) > 1 ? $measurements[1] : null;
                            $weightDiff = (!empty($latestMeasurement['weight']) && $prevMeasurement && !empty($prevMeasurement['weight'])) ? round((float)$latestMeasurement['weight'] - (float)$prevMeasurement['weight'], 1) : null;
                            $waistDiff = (!empty($latestMeasurement['waist']) && $prevMeasurement && !empty($prevMeasurement['waist'])) ? round((float)$latestMeasurement['waist'] - (float)$prevMeasurement['waist'], 1) : null;
                            $fatDiff = (!empty($latestMeasurement['body_fat']) && $prevMeasurement && !empty($prevMeasurement['body_fat'])) ? round((float)$latestMeasurement['body_fat'] - (float)$prevMeasurement['body_fat'], 1) : null;
                        @endphp

                        <!-- Latest Stats Primary Highlight Card (Athletic Stealth) -->
                        <div class="p-4 sm:p-5 rounded-[10px] bg-[#141518] border border-[#F5A524]/25 text-white space-y-4 shadow-none">
                            
                            <!-- Header of Latest Check-in -->
                            <div class="flex items-center justify-between text-xs pb-3 border-b border-white/10 flex-wrap gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="px-2.5 py-1 rounded-lg bg-[#F5A524]/15 text-[#F5A524] border border-[#F5A524]/30 font-mono text-xs font-semibold">
                                        {{ \Carbon\Carbon::parse($latestMeasurement['date'])->format('d M Y') }}
                                    </span>
                                    <span class="text-xs text-slate-300">Latest Assessment</span>
                                </div>
                                <span class="text-xs text-slate-300 font-medium">
                                    Coach: <strong class="text-white">{{ $latestMeasurement['logged_by'] ?? 'Trainer' }}</strong>
                                </span>
                            </div>

                            @php
                                $latestBicep = $latestMeasurement['bicep'] ?? ($latestMeasurement['bicep_left'] ?? null);
                                $latestThigh = $latestMeasurement['thighs'] ?? ($latestMeasurement['thigh_left'] ?? null);
                                $hasBcaMetrics = !empty($latestMeasurement['bmi']) || !empty($latestMeasurement['body_fat']) || !empty($latestMeasurement['visceral_fat']) || !empty($latestMeasurement['resting_metabolism']) || !empty($latestMeasurement['body_age']);
                            @endphp

                            <!-- Section 1: Body Measurements (Key Metrics) -->
                            <div class="space-y-1.5">
                                <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Body Measurements</span>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-center">
                                    <!-- 1. Weight -->
                                    @if(!empty($latestMeasurement['weight']))
                                        <div class="p-3 rounded-[10px] bg-white/5 border border-white/10 hover:border-[#F5A524]/40 transition-colors">
                                            <span class="text-xs uppercase font-semibold text-[#F5A524] tracking-wider block">Weight</span>
                                            <div class="text-lg sm:text-xl font-semibold text-white mt-0.5 font-mono">{{ $latestMeasurement['weight'] }} <span class="text-xs text-slate-300">kg</span></div>
                                            @if($weightDiff !== null)
                                                <span class="inline-block px-1.5 py-0.2 rounded text-xs font-semibold mt-1 {{ $weightDiff <= 0 ? 'bg-emerald-500/20 text-emerald-300' : 'bg-[#F5A524]/20 text-[#F5A524]' }}">
                                                    {{ $weightDiff <= 0 ? ($weightDiff . ' kg') : ('+' . $weightDiff . ' kg') }}
                                                </span>
                                            @else
                                                <span class="text-xs text-slate-300 block mt-1 font-semibold">Bodyweight</span>
                                            @endif
                                        </div>
                                    @endif

                                    <!-- 2. Height -->
                                    @if(!empty($latestMeasurement['height']))
                                        <div class="p-3 rounded-[10px] bg-white/5 border border-white/10 hover:border-[#F5A524]/40 transition-colors">
                                            <span class="text-xs uppercase font-semibold text-[#F5A524] tracking-wider block">Height</span>
                                            <div class="text-lg sm:text-xl font-semibold text-white mt-0.5 font-mono">{{ $latestMeasurement['height'] }} <span class="text-xs text-slate-300">cm</span></div>
                                            <span class="text-xs text-slate-300 block mt-1 font-semibold">Stature</span>
                                        </div>
                                    @endif

                                    <!-- 3. Waist -->
                                    @if(!empty($latestMeasurement['waist']))
                                        <div class="p-3 rounded-[10px] bg-white/5 border border-white/10 hover:border-emerald-500/30 transition-colors">
                                            <span class="text-xs uppercase font-semibold text-emerald-400 tracking-wider block">Waist</span>
                                            <div class="text-lg sm:text-xl font-semibold text-white mt-0.5 font-mono">{{ $latestMeasurement['waist'] }} <span class="text-xs text-slate-300">in</span></div>
                                            @if($waistDiff !== null)
                                                <span class="inline-block px-1.5 py-0.2 rounded text-xs font-semibold mt-1 {{ $waistDiff <= 0 ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">
                                                    {{ $waistDiff <= 0 ? ($waistDiff . ' in') : ('+' . $waistDiff . ' in') }}
                                                </span>
                                            @else
                                                <span class="text-xs text-slate-300 block mt-1 font-semibold">Midsection</span>
                                            @endif
                                        </div>
                                    @endif

                                    <!-- 4. Arms / Bicep -->
                                    @if(!empty($latestBicep))
                                        <div class="p-3 rounded-[10px] bg-white/5 border border-white/10 hover:border-[#F5A524]/30 transition-colors">
                                            <span class="text-xs uppercase font-semibold text-[#F5A524] tracking-wider block">Arms</span>
                                            <div class="text-lg sm:text-xl font-semibold text-white mt-0.5 font-mono">{{ $latestBicep }} <span class="text-xs text-slate-300">in</span></div>
                                            <span class="text-xs text-slate-300 block mt-1 font-semibold">Bicep Peak</span>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <!-- Secondary Tape Measurements Grid -->
                            @php
                                $tapeMetrics = [];
                                if (!empty($latestMeasurement['neck'])) $tapeMetrics[] = ['label' => 'Neck', 'val' => $latestMeasurement['neck'] . ' in'];
                                if (!empty($latestMeasurement['shoulders'])) $tapeMetrics[] = ['label' => 'Shoulder', 'val' => $latestMeasurement['shoulders'] . ' in'];
                                if (!empty($latestMeasurement['chest'])) $tapeMetrics[] = ['label' => 'Normal Chest', 'val' => $latestMeasurement['chest'] . ' in'];
                                if (!empty($latestMeasurement['bicep_left'])) $tapeMetrics[] = ['label' => 'Left Bicep', 'val' => $latestMeasurement['bicep_left'] . ' in'];
                                if (!empty($latestMeasurement['bicep_right'])) $tapeMetrics[] = ['label' => 'Right Bicep', 'val' => $latestMeasurement['bicep_right'] . ' in'];
                                if (!empty($latestMeasurement['forearm'])) $tapeMetrics[] = ['label' => 'Forearm', 'val' => $latestMeasurement['forearm'] . ' in'];
                                if (!empty($latestMeasurement['wrist'])) $tapeMetrics[] = ['label' => 'Wrist', 'val' => $latestMeasurement['wrist'] . ' in'];
                                if (!empty($latestMeasurement['upper_abdomen'])) $tapeMetrics[] = ['label' => 'Upper Abd.', 'val' => $latestMeasurement['upper_abdomen'] . ' in'];
                                if (!empty($latestMeasurement['lower_abdomen'])) $tapeMetrics[] = ['label' => 'Lower Abd.', 'val' => $latestMeasurement['lower_abdomen'] . ' in'];
                                if (!empty($latestMeasurement['hips'])) $tapeMetrics[] = ['label' => 'Hips', 'val' => $latestMeasurement['hips'] . ' in'];
                                if (!empty($latestThigh)) $tapeMetrics[] = ['label' => 'Thigh', 'val' => $latestThigh . ' in'];
                                if (!empty($latestMeasurement['calves'])) $tapeMetrics[] = ['label' => 'Calf', 'val' => $latestMeasurement['calves'] . ' in'];
                                if (!empty($latestMeasurement['ankle'])) $tapeMetrics[] = ['label' => 'Ankle', 'val' => $latestMeasurement['ankle'] . ' in'];
                            @endphp

                            @if(!empty($tapeMetrics))
                                <div class="space-y-1.5 pt-2 border-t border-white/10">
                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Tape Measurements</span>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-6 gap-2 text-center">
                                        @foreach($tapeMetrics as $tm)
                                            <div class="p-2 rounded-[10px] bg-white/5 border border-white/10">
                                                <span class="text-xs text-slate-300 uppercase font-semibold block">{{ $tm['label'] }}</span>
                                                <span class="text-xs font-semibold text-white font-mono block mt-0.5">{{ $tm['val'] }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <!-- Section 2: BCA & BMI Report -->
                            @if($hasBcaMetrics)
                                <div class="space-y-2 pt-3 border-t border-white/10">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold uppercase tracking-wider text-[#F5A524] flex items-center gap-1.5">
                                            <span class="px-1.5 py-0.5 rounded bg-[#F5A524]/15 border border-[#F5A524]/30 text-xs">BCA</span>
                                            <span>BCA &amp; BMI Report</span>
                                        </span>
                                        <span class="text-xs text-slate-300">Body Composition Analysis</span>
                                    </div>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2 text-center">
                                        @if(!empty($latestMeasurement['bmi']))
                                            <div class="p-2.5 rounded-[10px] bg-[#F5A524]/10 border border-[#F5A524]/25">
                                                <span class="text-xs uppercase font-semibold text-[#F5A524] block">B.M.I.</span>
                                                <div class="text-base font-semibold text-white mt-0.5 font-mono">{{ $latestMeasurement['bmi'] }}</div>
                                            </div>
                                        @endif
                                        @if(!empty($latestMeasurement['body_fat']))
                                            <div class="p-2.5 rounded-[10px] bg-[#F5A524]/10 border border-[#F5A524]/25">
                                                <span class="text-xs uppercase font-semibold text-[#F5A524] block">Body Fat</span>
                                                <div class="text-base font-semibold text-white mt-0.5 font-mono">{{ $latestMeasurement['body_fat'] }}%</div>
                                                @if($fatDiff !== null)
                                                    <span class="inline-block px-1.5 py-0.2 rounded text-xs font-semibold mt-0.5 {{ $fatDiff <= 0 ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">
                                                        {{ $fatDiff <= 0 ? ($fatDiff . '%') : ('+' . $fatDiff . '%') }}
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                        @if(!empty($latestMeasurement['visceral_fat']))
                                            <div class="p-2.5 rounded-[10px] bg-[#F5A524]/10 border border-[#F5A524]/25">
                                                <span class="text-xs uppercase font-semibold text-[#F5A524] block">Visceral Fat</span>
                                                <div class="text-base font-semibold text-white mt-0.5 font-mono">{{ $latestMeasurement['visceral_fat'] }}</div>
                                            </div>
                                        @endif
                                        @if(!empty($latestMeasurement['resting_metabolism']))
                                            <div class="p-2.5 rounded-[10px] bg-[#F5A524]/10 border border-[#F5A524]/25">
                                                <span class="text-xs uppercase font-semibold text-[#F5A524] block">Resting Metab.</span>
                                                <div class="text-base font-semibold text-white mt-0.5 font-mono">{{ $latestMeasurement['resting_metabolism'] }} <span class="text-xs text-slate-300">kcal</span></div>
                                            </div>
                                        @endif
                                        @if(!empty($latestMeasurement['body_age']))
                                            <div class="p-2.5 rounded-[10px] bg-[#F5A524]/10 border border-[#F5A524]/25">
                                                <span class="text-xs uppercase font-semibold text-[#F5A524] block">Body Age</span>
                                                <div class="text-base font-semibold text-white mt-0.5 font-mono">{{ $latestMeasurement['body_age'] }} <span class="text-xs text-slate-300">yrs</span></div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            <!-- Custom Metrics Chips -->
                            @if(!empty($latestMeasurement['custom_metrics']) && is_array($latestMeasurement['custom_metrics']))
                                @php
                                    $validCustom = array_filter($latestMeasurement['custom_metrics'], fn($c) => !empty($c['name']) && !empty($c['value']));
                                @endphp
                                @if(!empty($validCustom))
                                    <div class="flex items-center gap-1.5 flex-wrap pt-1">
                                        @foreach($validCustom as $cm)
                                            <span class="px-2.5 py-1 rounded-[10px] bg-[#F5A524]/10 text-[#F5A524] border border-[#F5A524]/20 text-xs font-semibold">
                                                <span class="text-slate-300">{{ $cm['name'] }}:</span> <strong class="text-white">{{ $cm['value'] }}</strong>
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            @endif

                            <!-- Coach's Observation / Advice Quote -->
                            @if(!empty($latestMeasurement['notes']))
                                <div class="p-3 rounded-[10px] bg-[#F5A524]/10 border border-[#F5A524]/25 text-xs text-[#F5A524] leading-relaxed space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-sm"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11a8 8 0 0 1-8 8H5l2-4a8 8 0 1 1 14-4z"/></svg></span>
                                        <span class="font-semibold uppercase tracking-wider text-xs text-[#F5A524]">Coach's Observation &amp; Feedback</span>
                                    </div>
                                    <p class="font-medium text-slate-200 pl-5 text-xs">{{ $latestMeasurement['notes'] }}</p>
                                </div>
                            @endif
                        </div>

                        <!-- Date-Wise Historical Logs Section -->
                        <div class="pt-1 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold text-white uppercase tracking-wider">Assessment History</span>
                                @if(count($measurements) > 0)
                                    <button type="button" 
                                            @click="showAllMeasurements = !showAllMeasurements" 
                                            class="text-xs font-semibold text-[#F5A524] hover:underline cursor-pointer flex items-center gap-1">
                                        <span x-text="showAllMeasurements ? 'Hide History &uarr;' : 'View All ({{ count($measurements) }} Logs) &rarr;'"></span>
                                    </button>
                                @endif
                            </div>

                            <!-- List of Measurements by Date -->
                            <div class="space-y-2" x-show="showAllMeasurements" x-cloak style="display: none;">
                                @foreach($measurements as $idx => $m)
<details class="rounded-xl bg-[#0D0E10]/70 border border-[#26282D] p-3 space-y-2"><summary class="min-h-11 cursor-pointer text-sm font-semibold text-white">{{ \Carbon\Carbon::parse($m['date'] ?? now())->format('d M Y') }} · View full report</summary>
                                        
                                        <!-- Log Header -->
                                        <div class="flex items-center justify-between gap-2 flex-wrap">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="px-2 py-0.5 rounded-lg bg-[#F5A524]/15 text-[#F5A524] font-semibold font-mono text-xs border border-[#F5A524]/25">
                                                    {{ \Carbon\Carbon::parse($m['date'] ?? now())->format('d M Y') }}
                                                </span>
                                                @if(!empty($m['weight']))
                                                    <span class="font-semibold text-white text-xs">⚖️ {{ $m['weight'] }} kg</span>
                                                @endif
                                                @if(!empty($m['bmi']))
                                                    <span class="text-[#F5A524] font-semibold text-xs bg-[#F5A524]/15 border border-[#F5A524]/25 px-2 py-0.5 rounded-lg">BMI {{ $m['bmi'] }}</span>
                                                @endif
                                                @if(!empty($m['body_fat']))
                                                    <span class="text-[#F5A524] font-semibold text-xs bg-[#F5A524]/15 border border-[#F5A524]/25 px-2 py-0.5 rounded-lg">{{ $m['body_fat'] }}% Fat</span>
                                                @endif
                                            </div>
                                            <span class="text-xs text-slate-300">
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
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Height</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['height'] }} cm</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['waist']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Waist</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['waist'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['chest']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Chest</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['chest'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($mBicep))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Arms</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $mBicep }}"</span>
                                                </div>
                                            @endif
                                            @foreach(['bicep_left' => 'Left Bicep', 'bicep_right' => 'Right Bicep', 'thigh_left' => 'Left Thigh', 'thigh_right' => 'Right Thigh'] as $metricKey => $metricLabel)
                                                @if(isset($m[$metricKey]) && $m[$metricKey] !== '')
                                                    <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                        <span class="text-xs font-semibold text-slate-300 block">{{ $metricLabel }}</span>
                                                        <span class="text-xs font-semibold text-white block mt-0.5">{{ $m[$metricKey] }} in</span>
                                                    </div>
                                                @endif
                                            @endforeach
                                            @if(!empty($m['hips']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Hips</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['hips'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($mThigh))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Thighs</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $mThigh }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['shoulders']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Shoulders</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['shoulders'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['calves']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Calves</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['calves'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['neck']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Neck</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['neck'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['forearm']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Forearm</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['forearm'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['wrist']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Wrist</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['wrist'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['upper_abdomen']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Upper Abd.</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['upper_abdomen'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['lower_abdomen']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Lower Abd.</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['lower_abdomen'] }}"</span>
                                                </div>
                                            @endif
                                            @if(!empty($m['ankle']))
                                                <div class="p-2 rounded-[10px] bg-[#141518] border border-[#26282D]">
                                                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 block">Ankle</span>
                                                    <span class="text-xs font-semibold text-white block mt-0.5">{{ $m['ankle'] }}"</span>
                                                </div>
                                            @endif
                                        </div>

                                        @if(!empty($m['visceral_fat']) || !empty($m['resting_metabolism']) || !empty($m['body_age']))
                                            <div class="flex items-center gap-1.5 flex-wrap pt-1 border-t border-[#26282D]">
                                                <span class="text-xs uppercase font-semibold tracking-wider text-[#F5A524]">BCA:</span>
                                                @if(!empty($m['visceral_fat']))
                                                    <span class="px-2 py-0.5 rounded bg-[#F5A524]/10 border border-[#F5A524]/20 text-xs font-semibold text-slate-200">V.F. {{ $m['visceral_fat'] }}</span>
                                                @endif
                                                @if(!empty($m['resting_metabolism']))
                                                    <span class="px-2 py-0.5 rounded bg-[#F5A524]/10 border border-[#F5A524]/20 text-xs font-semibold text-slate-200">R.M. {{ $m['resting_metabolism'] }} kcal</span>
                                                @endif
                                                @if(!empty($m['body_age']))
                                                    <span class="px-2 py-0.5 rounded bg-[#F5A524]/10 border border-[#F5A524]/20 text-xs font-semibold text-slate-200">Body Age {{ $m['body_age'] }} yrs</span>
                                                @endif
                                            </div>
                                        @endif

                                        <!-- Custom Metrics -->
                                        @if(!empty($m['custom_metrics']) && is_array($m['custom_metrics']))
                                            <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                                                @foreach($m['custom_metrics'] as $cm)
                                                    @if(!empty($cm['name']) && !empty($cm['value']))
                                                        <span class="px-2 py-0.5 rounded-lg text-xs font-semibold bg-[#F5A524]/10 text-[#F5A524] border border-[#F5A524]/20">{{ $cm['name'] }}: {{ $cm['value'] }}</span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif

                                        @if(!empty($m['notes']))
                                            <div class="p-2.5 rounded-[10px] bg-[#141518] border border-[#26282D] text-xs text-slate-300 italic flex items-start gap-2">
                                                <span class="text-xs shrink-0"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11a8 8 0 0 1-8 8H5l2-4a8 8 0 1 1 14-4z"/></svg></span>
                                                <span>&ldquo;{{ $m['notes'] }}&rdquo;</span>
                                            </div>
                                        @endif
</details>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <div class="py-6 px-4 text-center rounded-[10px] bg-[#0D0E10]/50 border border-dashed border-[#26282D] space-y-1.5">
                            <div class="text-xs font-semibold text-slate-300">No body measurements recorded yet</div>
                            <p class="text-xs text-slate-300 max-w-sm mx-auto leading-relaxed">
                                Your personal trainer will record your weight, body fat %, and tape measurements date-wise during your coaching sessions.
                            </p>
                        </div>
                    @endif
                </details>
</div><div x-show="progressSection === 'attendance'" class="space-y-4">
<!-- Attendance and weekly consistency -->
            <section class="rounded-[10px] bg-[#141518] border border-[#26282D] p-4 space-y-4 text-white">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-lg font-semibold">Attendance</h2>
                    <span class="text-xs text-slate-300">{{ now()->format('F Y') }}</span>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-[10px] border border-[#26282D] bg-[#0D0E10] p-3">
                        <p class="text-xs font-medium text-slate-300">Monthly visits</p>
                        <p class="mt-2 text-3xl font-semibold tracking-tight tabular-nums text-[#F5A524]">{{ $thisMonthCheckins }}</p>
                        <p class="mt-1 text-xs text-slate-300">{{ now()->format('F Y') }}</p>
                    </div>
                    <div class="rounded-[10px] border border-[#26282D] bg-[#0D0E10] p-3">
                        <p class="text-xs font-medium text-slate-300">Total visits</p>
                        <p class="mt-2 text-3xl font-semibold tracking-tight tabular-nums text-white">{{ $totalCheckins }}</p>
                        <p class="mt-1 text-xs text-slate-300">All time</p>
                    </div>
                </div>
                <!-- Weekly Consistency Dots (Mon - Sun Streak) -->
                <div class="relative z-10 pt-2 border-t border-[#26282D]/80">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-300 flex items-center gap-1">
                            <span>This week</span>
                        </span>
                        <span class="text-xs text-slate-300">
                            {{ count(array_filter($currentWeekDays, fn($d) => $d['attended'])) }} / 7 Days Active
                        </span>
                    </div>

                    <div class="grid grid-cols-7 gap-1.5 sm:gap-2 text-center">
                        @foreach($currentWeekDays as $day)
                            <div class="py-2 px-1 rounded-[10px] flex flex-col items-center justify-center gap-1 border transition-all {{ $day['attended'] ? 'bg-emerald-500/10 border-emerald-500/20 text-emerald-400' : ($day['isToday'] ? 'bg-[#F5A524]/10 border-[#F5A524]/30 text-[#F5A524] ring-1 ring-[#F5A524]/25' : 'bg-[#0D0E10]/50 border-[#26282D]/80 text-slate-300') }}">
                                <span class="text-xs font-semibold uppercase">{{ $day['day'] }}</span>
                                <div class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold {{ $day['attended'] ? 'bg-emerald-500/15 text-emerald-400' : ($day['isToday'] ? 'border-2 border-[#F5A524] text-[#F5A524]' : 'bg-[#1B1D21] text-slate-300') }}">
                                    @if($day['attended'])
                                        ✓
                                    @else
                                        {{ $day['date'] }}
                                    @endif
                                </div>
                                <span class="text-xs font-semibold uppercase tracking-tight">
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
                <div class="rounded-[10px] bg-[#141518] border border-[#26282D] p-4 sm:p-5 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="text-base font-semibold text-white">Visit history</h3>
                            <p class="text-xs text-slate-300 mt-1">Your recent gym visits</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-lg leading-tight font-semibold tabular-nums text-white">{{ $member->attendance->count() }}</p>
                            <p class="text-xs text-slate-300">Shown</p>
                        </div>
                    </div>

                    @if($member->attendance->isNotEmpty())
                        <div class="divide-y divide-neutral-800">
                            @foreach($member->attendance as $att)
                                <div class="py-3.5 flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-[#1B1D21] border border-[#26282D] flex items-center justify-center text-[#F5A524] shrink-0"><svg aria-hidden="true" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m-13 5 2 2 4-4"/></svg></div>
                                        <div>
                                            <div class="text-sm font-semibold leading-snug text-white">
                                                {{ $att->date ? $att->date->format('l, d M Y') : ($att->check_in ? $att->check_in->format('l, d M Y') : 'Recent Visit') }}
                                            </div>
                                            <div class="text-xs sm:text-sm text-slate-300 font-medium tabular-nums mt-1">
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
                        <div class="py-8 text-center text-xs text-slate-300 bg-[#0D0E10]/50 rounded-[10px]">
                            No attendance visits recorded yet.
                        </div>
                    @endif
                </div>
</div></div>