            <div x-show="tab === 'profile'" x-cloak class="space-y-4">
                <h1 class="text-2xl font-semibold tracking-tight trainer-text-fg">Profile</h1>
                @if($user->role === 'trainer' && $user->hasFeature('diet_nutrition'))<a href="{{ route('custom-diets.index') }}" class="block p-4 rounded-lg border trainer-border-line trainer-bg-surface trainer-text-fg text-sm font-semibold">Custom Diet Plans →</a>@endif
                @if($user->role === 'trainer')
                    <a href="{{ route('trainer.schedule-requests.index') }}" class="flex items-center justify-between gap-3 p-4 rounded-lg border trainer-border-line trainer-bg-surface trainer-text-fg">
                        <div><span class="text-sm font-semibold">Leave &amp; weekly offs</span><p class="text-xs trainer-text-muted mt-1">Submit requests and track approvals</p></div><span class="trainer-text-accent text-sm">Open →</span>
                    </a>
                    @if($user->canReviewStaffScheduleRequests())
                    <a href="{{ route('app.schedule-requests.index') }}" class="flex items-center justify-between gap-3 p-4 rounded-lg border trainer-border-line trainer-bg-surface trainer-text-fg"><div><span class="text-sm font-semibold">Manage staff requests</span><p class="text-xs trainer-text-muted mt-1">Approve or reject requests in your assigned branches</p></div><span class="trainer-text-accent text-sm">Open →</span></a>
                    @endif
                @endif
                
                <!-- Trainer Identity Card -->
                <div class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3">
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-[10px] trainer-bg-brand trainer-text-on-brand font-semibold text-base flex items-center justify-center shrink-0  ">
                            {{ $initialsOf($trainer?->full_name ?? $user->name) }}
                        </div>
                        <div class="min-w-0">
                            <h2 class="text-sm font-semibold trainer-text-fg truncate">{{ $trainer?->full_name ?? $user->name }}</h2>
                            <p class="text-xs trainer-text-muted">{{ $trainer?->branch?->name ?? 'Main Branch' }} &bull; {{ $trainer?->specialization ?? 'Personal Trainer' }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-2 border-t trainer-border-line text-xs">
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-center">
                            <span class="text-xs trainer-text-muted  font-semibold block">Completed</span>
                            <span class="text-base font-semibold trainer-text-fg block mt-0.5">{{ $completedTotalCount }}</span>
                        </div>
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-center">
                            <span class="text-xs trainer-text-muted  font-semibold block">Clients</span>
                            <span class="text-base font-semibold trainer-text-accent block mt-0.5">{{ $assignedCount }}</span>
                        </div>
                    </div>
                </div>

                <!-- Monthly Coaching Performance Card (#4) -->
                @php
                    $monthDelta = $thisMonthCompletedCount - $lastMonthCompletedCount;
                @endphp
                <div class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-semibold trainer-text-fg  ">Monthly Coaching Performance</h3>
                            <p class="text-xs trainer-text-muted mt-0.5">{{ now()->format('F Y') }} summary</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg trainer-bg-brand-15 trainer-text-accent border trainer-border-brand-30 text-xs font-semibold shrink-0">
                            {{ $totalRatingsCount ? '★ ' . number_format($averageRating, 1) . ' (' . $totalRatingsCount . ')' : 'Not rated yet' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                            <span class="text-xs trainer-text-muted  font-semibold block">This Month</span>
                            <span class="text-lg font-semibold text-emerald-400 block mt-0.5">{{ $thisMonthCompletedCount }}</span>
                            <span class="text-xs font-semibold block mt-0.5 {{ $monthDelta >= 0 ? 'text-emerald-400/90' : 'text-amber-400' }}">
                                {{ $monthDelta >= 0 ? '+' . $monthDelta : $monthDelta }} vs last mo ({{ $lastMonthCompletedCount }})
                            </span>
                        </div>
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                            <span class="text-xs trainer-text-muted  font-semibold block">Month Hours</span>
                            <span class="text-lg font-semibold trainer-text-accent block mt-0.5">{{ number_format($thisMonthHours, 1) }}h</span>
                            <span class="text-xs trainer-text-muted block mt-0.5">Logged coaching</span>
                        </div>
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                            <span class="text-xs trainer-text-muted  font-semibold block">All-Time Hours</span>
                            <span class="text-lg font-semibold trainer-text-fg block mt-0.5">{{ number_format($totalCoachingHours, 1) }}h</span>
                            <span class="text-xs trainer-text-muted block mt-0.5">{{ $completedTotalCount }} sessions total</span>
                        </div>
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                            <span class="text-xs trainer-text-muted  font-semibold block">Saved Plans</span>
                            <span class="text-lg font-semibold text-violet-300 block mt-0.5" x-text="(workoutTemplates.length + dietTemplates.length)"></span>
                            <span class="text-xs trainer-text-muted block mt-0.5">Reusable templates</span>
                        </div>
                    </div>
                </div>

                <!-- Recent Client Feedback & Ratings (#4) -->
                <div class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-semibold trainer-text-fg  ">Recent Client Feedback</h3>
                        <span class="text-xs trainer-text-muted">Latest {{ $recentFeedbackSessions->count() }} reviews</span>
                    </div>

                    @if($recentFeedbackSessions->isNotEmpty())
                        <div class="space-y-2">
                            @foreach($recentFeedbackSessions as $fb)
                                <div class="p-3 rounded-[10px] trainer-bg-canvas border trainer-border-line space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <div class="w-7 h-7 rounded-lg trainer-bg-brand-15 trainer-text-accent font-semibold text-xs flex items-center justify-center shrink-0">
                                                {{ $initialsOf($fb->member?->first_name ?? 'M', $fb->member?->last_name ?? '') }}
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-xs font-semibold trainer-text-fg truncate">{{ $fb->member?->full_name ?? 'Client' }}</p>
                                                <p class="text-xs trainer-text-muted truncate">{{ $fb->session_date?->format('d M Y') }}{{ $fb->focus_area ? ' • ' . $fb->focus_area : '' }}</p>
                                            </div>
                                        </div>
                                        @if($fb->rating)
                                            <span class="px-2 py-0.5 rounded-md trainer-bg-brand-15 trainer-text-accent border trainer-border-brand-30 text-xs font-semibold shrink-0">
                                                ★ {{ $fb->rating }}/5
                                            </span>
                                        @endif
                                    </div>
                                    @if(! empty($fb->member_feedback))
                                        <p class="text-xs trainer-text-muted italic leading-relaxed pl-9">&ldquo;{{ $fb->member_feedback }}&rdquo;</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="p-4 rounded-[10px] trainer-bg-canvas border border-dashed trainer-border-line text-center">
                            <p class="text-xs trainer-text-muted">No client ratings or feedback submitted yet.</p>
                            <p class="text-xs trainer-text-muted mt-0.5">Ratings appear here automatically once members confirm &amp; rate their PT sessions.</p>
                        </div>
                    @endif
                </div>

                <!-- Change Password Form -->
                <div class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3">
                    <h3 class="text-xs font-semibold trainer-text-fg">Change Password</h3>

                    <form action="{{ route('trainer.profile.update-password') }}" method="POST" class="space-y-2.5">
                        @csrf
                        <div>
                            <label class="block text-xs font-medium trainer-text-muted mb-1">Current Password</label>
                            <input type="password" name="current_password" required class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium trainer-text-muted mb-1">New Password</label>
                                <input type="password" name="password" required minlength="6" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-medium trainer-text-muted mb-1">Confirm</label>
                                <input type="password" name="password_confirmation" required minlength="6" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            </div>
                        </div>
                        <button type="submit" class="min-h-11 w-full py-2.5 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer">
                            Update password
                        </button>
                    </form>
                </div>

                <!-- Sign Out -->
                <div>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="min-h-11 w-full py-3 rounded-[10px] text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-500/10 font-semibold text-xs border border-rose-500/20 transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            <span>Sign out</span>
                        </button>
                    </form>
                </div>

            </div>
