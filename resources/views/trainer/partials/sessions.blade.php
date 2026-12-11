            <div x-show="tab === 'sessions'" x-cloak class="space-y-4">
                <h1 class="text-2xl font-semibold trainer-text-fg">PT sessions</h1>
                
                <!-- Filter Pills -->
                <div class="flex items-center gap-1.5 overflow-x-auto pb-1 text-xs no-scrollbar">
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'all']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ !request('session_status') || request('session_status') === 'all' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-muted' }}">
                        All
                    </a>
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'pending']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ request('session_status') === 'pending' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-accent' }}">
                        Pending @if($pendingCount > 0)({{ $pendingCount }})@endif
                    </a>
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'confirmed']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ request('session_status') === 'confirmed' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-muted' }}">
                        Confirmed
                    </a>
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'issue_reported']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ request('session_status') === 'issue_reported' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-muted' }}">
                        Issue reported @if($issueReportedCount > 0)({{ $issueReportedCount }})@endif
                    </a>
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'scheduled']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ request('session_status') === 'scheduled' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-muted' }}">
                        Scheduled
                    </a>
                </div>

                <!-- Sessions List -->
                <div class="space-y-2">
                    @forelse($allSessions as $sess)
                        <div x-data="{ openDetail: false }" class="p-3.5 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-2">
                            
                            <!-- Main Row -->
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <h4 class="font-semibold trainer-text-fg text-xs truncate">{{ $sess->member?->full_name }}</h4>
                                    <p class="text-xs trainer-text-muted mt-0.5 truncate">
                                        {{ $sess->session_date->format('d M Y') }} &bull; {{ $sess->duration_minutes }}m &bull; {{ $sess->memberPtPackage?->package_name ?? 'PT Session' }}
                                    </p>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <!-- Status Badges -->
                                    @if($sess->status === 'PENDING')
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-500/10 trainer-text-accent border border-amber-500/20">
                                            Pending
                                        </span>
                                    @elseif(in_array($sess->status, ['CONFIRMED', 'COMPLETED']))
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                                            Confirmed
                                        </span>
                                    @elseif($sess->status === 'ISSUE_REPORTED')
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20">
                                            Issue reported
                                        </span>
                                    @elseif($sess->status === 'SCHEDULED')
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-sky-500/10 text-sky-600 dark:text-sky-400 border border-sky-500/20">
                                            Scheduled
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold trainer-bg-canvas trainer-text-muted">
                                            {{ $sess->status }}
                                        </span>
                                    @endif

                                    <!-- Quick Show QR on Pending -->
                                    @if($sess->status === 'PENDING')
                                        <button type="button" 
                                                @click="showExistingQr({{ $sess->id }}, '{{ $sess->confirmation_token }}', '{{ route('pt-session.confirm', ['token' => $sess->confirmation_token]) }}', '{{ addslashes($sess->member?->full_name ?? '') }}', '{{ addslashes($sess->memberPtPackage?->package_name ?? '') }}', {{ $sess->duration_minutes }}, '{{ $sess->otp_code }}', 'PENDING')"
                                                class="px-2.5 py-1 rounded-lg trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer">
                                            Show QR
                                        </button>
                                    @elseif($sess->status === 'SCHEDULED')
                                        <button type="button" 
                                                @click="openLogger({{ $sess->member_id }}, {{ $sess->member_pt_package_id }})"
                                                class="px-2.5 py-1 rounded-lg trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer">
                                            Start PT
                                        </button>
                                        <button type="button" 
                                                @click="cancelScheduledSession({{ $sess->id }})"
                                                title="Cancel Scheduled Slot"
                                                class="p-1 rounded-lg trainer-text-muted hover:text-rose-400 hover:bg-rose-500/10 transition-colors cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    @endif

                                    <!-- Toggle Details Button -->
                                    <button type="button" @click="openDetail = !openDetail" class="p-1 trainer-text-muted hover:trainer-text-muted dark:hover:trainer-text-muted">
                                        <svg class="w-4 h-4 transition-transform duration-150" :class="{ 'rotate-180': openDetail }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Expandable Audit Trail -->
                            <div x-show="openDetail" x-cloak class="pt-2 border-t trainer-border-line text-xs trainer-text-muted space-y-1">
                                <div class="flex items-center justify-between">
                                    <span>Session Time:</span>
                                    <span class="font-medium trainer-text-muted">{{ \Carbon\Carbon::parse($sess->start_time)->format('g:i A') }}</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span>Logged By:</span>
                                    <span class="font-medium trainer-text-muted">{{ $sess->loggedByUser?->name ?? 'Trainer' }} &bull; {{ $sess->created_at?->format('d M, g:i A') }}</span>
                                </div>
                                @if($sess->confirmed_at)
                                    <div class="flex items-center justify-between">
                                        <span>Confirmed At:</span>
                                        <span class="font-medium text-emerald-600 dark:text-emerald-400">{{ $sess->confirmed_at->format('d M, g:i A') }}</span>
                                    </div>
                                @endif
                                @if($sess->focus_area)
                                    <div class="flex items-center justify-between">
                                        <span>Focus Area:</span>
                                        <span class="font-medium trainer-text-muted">{{ $sess->focus_area }}</span>
                                    </div>
                                @endif
                                @if($sess->rating)
                                    <div class="flex items-center justify-between">
                                        <span>Client Rating:</span>
                                        <span class="font-semibold text-amber-500 flex items-center gap-1">
                                            <span>{{ str_repeat('★', $sess->rating) }}{{ str_repeat('☆', 5 - $sess->rating) }}</span>
                                            <span class="text-xs">({{ $sess->rating }}/5)</span>
                                        </span>
                                    </div>
                                @endif
                                @if($sess->member_feedback)
                                    <div class="flex items-center justify-between">
                                        <span>Client Feedback:</span>
                                        <span class="px-2 py-0.5 rounded-md bg-amber-500/10 text-amber-500 font-semibold text-xs">{{ $sess->member_feedback }}</span>
                                    </div>
                                @endif
                                @if($sess->issue_notes)
                                    <div class="p-2 rounded-lg bg-rose-500/10 border border-rose-500/20 text-rose-500 text-xs mt-1">
                                        <strong>Member Issue Note:</strong> {{ $sess->issue_notes }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-8 text-center trainer-bg-surface border trainer-border-line rounded-[10px] trainer-text-muted">
                            No PT sessions found matching this filter.
                        </div>
                    @endforelse

                    @if($allSessions->hasPages())
                        <div class="pt-2">
                            {{ $allSessions->links() }}
                        </div>
                    @endif
                </div>

            </div>

