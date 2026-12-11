            <div x-show="tab === 'members'" x-cloak class="space-y-4">
                <div class="flex items-baseline justify-between gap-2">
                    <h1 class="text-2xl font-semibold trainer-text-fg">Members</h1>
                    <span class="text-sm trainer-text-muted">{{ $assignedCount }} assigned</span>
                </div>
                <div class="flex flex-wrap gap-2" role="group" aria-label="Member filters">
                    @foreach(['all' => 'All members', 'pt' => 'Active PT', 'renewal' => 'Renewal due'] as $filterKey => $filterLabel)
                        <button type="button" @click="memberFilter = '{{ $filterKey }}'" :aria-pressed="memberFilter === '{{ $filterKey }}'" :class="memberFilter === '{{ $filterKey }}' ? 'trainer-bg-raised trainer-text-fg' : 'trainer-text-muted'" class="min-h-11 px-3 rounded-[10px] border trainer-border-line text-sm">{{ $filterLabel }}</button>
                    @endforeach
                </div>
                
                <!-- Search & Filter Bar -->
                <div class="relative">
                    <svg class="w-4 h-4 trainer-text-muted absolute left-3.5 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" 
                           x-model="memberSearch" 
                           placeholder="Search members by name or code..." 
                           class="w-full pl-10 pr-4 py-3 rounded-[10px] trainer-bg-surface border trainer-border-line text-sm trainer-text-fg placeholder:trainer-text-muted focus:outline-none focus:trainer-border-brand transition-colors">
                </div>

                <!-- Members List -->
                <div class="space-y-2.5">
                    @forelse($assignedMembers as $member)
                        @php
                            $activePkg = $member->memberPtPackages->first();
                            $hasRemaining = $activePkg && $activePkg->remaining_sessions > 0;
                            $hasRenewalDue = $activePkg && $activePkg->remaining_sessions <= 2;
                            $used = $activePkg?->used_sessions ?? 0;
                            $total = max(1, $activePkg?->total_sessions ?? 1);
                            $pkgPct = min(100, round(($used / $total) * 100));

                            $memberPayload = $memberPayloads[$member->id] ?? [];
                            $latestWeight = $memberPayload['latest_weight'] ?? null;
                            $healthDecl = $memberPayload['health_declaration'] ?? [];
                        @endphp
                        <div x-show="(!memberSearch || {{ Js::from(mb_strtolower($member->full_name . ' ' . $member->member_code)) }}.includes(memberSearch.toLowerCase().trim())) && (memberFilter === 'all' || (memberFilter === 'pt' && @js((bool) $activePkg)) || (memberFilter === 'renewal' && @js((bool) $hasRenewalDue)))" 
                             class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3 hover:trainer-border-brand-40 transition-all cursor-pointer"
                             @click="openMemberDetail(assignedMembersList.find(m => m.id === {{ $member->id }}) || {{ Js::from($memberPayload) }})">
                            
                            <!-- Member Header Row -->
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-[10px] trainer-bg-canvas trainer-text-muted font-semibold text-xs sm:text-sm flex items-center justify-center shrink-0 border trainer-border-line">
                                        {{ $initialsOf($member->first_name, $member->last_name ?? '') }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <h3 class="font-semibold trainer-text-fg text-sm sm:text-base truncate leading-snug">{{ $member->full_name }}</h3>
                                            <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-mono trainer-bg-canvas trainer-text-muted">{{ $member->member_code }}</span>
                                            @if($hasRenewalDue)
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-amber-500/15 text-amber-500 border border-amber-500/30">Renewal Due</span>
                                            @endif
                                            @if($latestWeight)
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold trainer-bg-canvas trainer-text-muted">{{ $latestWeight }}kg</span>
                                            @endif
                                            @if(!empty($healthDecl['has_medical_conditions']))
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-rose-500/15 text-rose-400 border border-rose-500/30">
                                                    Medical Alert{{ !empty($healthDecl['flagged_count']) ? ' (' . $healthDecl['flagged_count'] . ')' : '' }}
                                                </span>
                                            @elseif(!empty($healthDecl['medical_history']))
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-amber-500/15 text-amber-400 border border-amber-500/30">Medical Note</span>
                                            @elseif(!empty($healthDecl['accepted_at']))
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">Health Clear</span>
                                            @endif
                                        </div>
                                        <p class="text-xs sm:text-[13px] trainer-text-muted mt-0.5 truncate">
                                            @if(!empty($member->phone))
                                                <span>{{ substr($member->phone, 0, 3) . ' •••• ' . substr($member->phone, -3) }}</span>
                                            @endif
                                            @if($member->branch)
                                                <span>&bull; {{ $member->branch->name }}</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <!-- Actions -->
                                <div class="flex items-center gap-2 shrink-0" @click.stop>
                                    @if($hasRemaining)
                                        <button type="button" 
                                                @click="openLogger({{ $member->id }}, {{ $activePkg->id }})" 
                                                class="min-h-11 px-3 sm:px-3.5 py-1.5 sm:py-2 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs sm:text-sm transition-all cursor-pointer flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                            <span>Log</span>
                                        </button>
                                    @endif
                                    <button type="button" @click="openMemberDetail({{ Js::from($memberPayload) }})" aria-label="Open member details" class="min-h-11 min-w-11 flex items-center justify-center trainer-text-muted hover:trainer-text-muted">
                                        <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Package Progress Bar -->
                            @if($activePkg)
                                <div class="pt-3 border-t trainer-border-line space-y-1.5">
                                    <div class="flex items-center justify-between gap-2 text-xs sm:text-sm">
                                        <span class="font-semibold trainer-text-muted truncate">{{ $activePkg->package_name }}</span>
                                        <span class="font-semibold trainer-text-accent text-xs sm:text-[13px] shrink-0">{{ $activePkg->remaining_sessions }} left</span>
                                    </div>
                                    <div class="w-full h-1.5 rounded-full trainer-bg-raised overflow-hidden">
                                        <div class="h-full rounded-full trainer-bg-brand transition-all duration-300" style="width: {{ $pkgPct }}%"></div>
                                    </div>
                                    <div class="flex items-center justify-between text-xs sm:text-xs trainer-text-muted">
                                        <span>Used: {{ $activePkg->used_sessions }}/{{ $activePkg->total_sessions }}</span>
                                        <span>Expires {{ $activePkg->end_date->format('d M Y') }}</span>
                                    </div>
                                </div>
                            @else
                                <div class="p-2.5 rounded-[10px] trainer-bg-canvas-70 text-center text-xs trainer-text-muted italic">
                                    No active PT package currently assigned.
                                </div>
                            @endif

                            @if($member->activeWorkoutPlan || $member->activeDietPlan)
                                <div class="flex items-center gap-1.5 pt-1 text-xs sm:text-xs font-medium trainer-text-muted flex-wrap">
                                    @if($member->activeWorkoutPlan)
                                        <span class="px-2.5 py-1 rounded-lg trainer-bg-raised trainer-text-muted border trainer-border-line truncate max-w-[165px] sm:max-w-[230px]">{{ $member->activeWorkoutPlan->title }}</span>
                                    @endif
                                    @if($member->activeDietPlan)
                                        <span class="px-2.5 py-1 rounded-lg trainer-bg-raised trainer-text-muted border trainer-border-line truncate max-w-[165px] sm:max-w-[230px]">{{ $member->activeDietPlan->title }}</span>
                                    @endif
                                </div>
                            @endif

                            @if(!empty($healthDecl['flagged_summary']) || !empty($healthDecl['medical_history']))
                                <div class="px-2.5 py-1.5 rounded-lg bg-rose-500/10 border border-rose-500/25 text-xs text-rose-300 flex items-center gap-1.5 truncate">
                                    <svg class="w-3.5 h-3.5 text-rose-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                                    <span class="truncate">{{ $healthDecl['flagged_summary'] ?? $healthDecl['medical_history'] }}</span>
                                </div>
                            @endif

                        </div>
                    @empty
                        <div class="p-8 text-center trainer-bg-surface border trainer-border-line rounded-[10px] trainer-text-muted space-y-2">
                            <div class="w-10 h-10 rounded-[10px] trainer-bg-canvas trainer-text-muted flex items-center justify-center mx-auto text-lg">
                                <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2m2-15a3 3 0 0 1 0 6m4 9v-2a6 6 0 0 0-4-5"/></svg>
                            </div>
                            <h4 class="text-sm font-semibold trainer-text-muted">No members assigned yet</h4>
                            <p class="text-xs sm:text-[13px] trainer-text-muted max-w-xs mx-auto">
                                Once the gym assigns members or PT packages to your coaching profile, they will appear here automatically.
                            </p>
                        </div>
                    @endforelse
                </div>

            </div>

