<x-app-layout header="Staff & Trainer Attendance">
    <div class="space-y-6" x-data="{ showManualModal: false, showImportModal: false, showSetupModal: false }">
        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-between text-xs font-semibold">
                <span>{{ session('success') }}</span>
                <button type="button" onclick="this.parentElement.remove()" class="p-1 cursor-pointer">✕</button>
            </div>
        @endif

        @if(session('error'))
            <div class="p-4 rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-between text-xs font-semibold">
                <span>{{ session('error') }}</span>
                <button type="button" onclick="this.parentElement.remove()" class="p-1 cursor-pointer">✕</button>
            </div>
        @endif

        <!-- Header & Actions -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h2 class="text-xl sm:text-2xl font-semibold text-fg dark:text-white tracking-tight">Staff &amp; Trainer Attendance</h2>
                <p class="text-xs sm:text-sm text-fg-muted mt-0.5">Multi-shift (2-punch &amp; 4-punch) attendance from TeamOffice Z305 · Separate from Member Hikvision</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="showSetupModal = true" class="px-3.5 py-2 rounded-xl bg-surface border border-line text-fg-muted hover:text-fg text-xs font-semibold cursor-pointer">
                    Z305 API Info
                </button>
                <button type="button" @click="showImportModal = true" class="px-3.5 py-2 rounded-xl bg-surface border border-line text-fg-muted hover:text-fg text-xs font-semibold cursor-pointer">
                    Import CSV
                </button>
                <button type="button" @click="showManualModal = true" class="px-4 py-2 rounded-xl bg-accent text-accent-on text-xs font-semibold cursor-pointer ops-primary">
                    + Add Punch
                </button>
            </div>
        </div>

        @if(auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin())
            <nav class="flex flex-wrap items-center gap-2" aria-label="Attendance reports">
                <a href="{{ route('app.staff-attendance.index') }}" aria-current="page" class="px-4 py-2 rounded-lg bg-accent text-accent-on font-semibold text-sm">Daily Attendance</a>
                <a href="{{ route('app.staff-attendance.monthly', ['period' => \Carbon\Carbon::parse($selectedDate)->format('Y-m')]) }}" class="px-4 py-2 rounded-lg bg-surface border border-line text-fg font-semibold text-sm">Monthly Summary</a>
            </nav>
        @endif

        <!-- Summary KPIs -->
        @php
            $doubleShiftCount = $dailyRows->filter(fn($r) => count($r['shifts']) >= 2)->count();
            $totalPunchesToday = $dailyRows->sum('punch_count');
        @endphp
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="p-4 rounded-xl bg-surface border border-line">
                <p class="text-xs text-fg-muted font-medium">Present ({{ \Carbon\Carbon::parse($selectedDate)->format('d M') }})</p>
                <p class="text-2xl font-semibold text-fg dark:text-white mt-1 tabular-nums">{{ $dailyRows->count() }}</p>
            </div>
            <div class="p-4 rounded-xl bg-surface border border-line">
                <p class="text-xs text-fg-muted font-medium">Total Punches</p>
                <p class="text-2xl font-semibold text-fg dark:text-white mt-1 tabular-nums">{{ $totalPunchesToday }}</p>
            </div>
            <div class="p-4 rounded-xl bg-surface border border-line">
                <p class="text-xs text-fg-muted font-medium">Double Shift (2+ Shifts)</p>
                <p class="text-2xl font-semibold text-emerald-500 mt-1 tabular-nums">{{ $doubleShiftCount }}</p>
            </div>
            <div class="p-4 rounded-xl bg-surface border border-line">
                <p class="text-xs text-fg-muted font-medium">Unmapped Z305 IDs</p>
                <p class="text-2xl font-semibold {{ $unmappedMachines->isNotEmpty() ? 'text-amber-500' : 'text-fg dark:text-white' }} mt-1 tabular-nums">{{ $unmappedMachines->count() }}</p>
            </div>
        </div>

        <!-- Unmapped Z305 IDs Mapper -->
        @if($unmappedMachines->isNotEmpty())
            <div class="p-4 sm:p-5 rounded-xl bg-amber-500/10 border border-amber-500/30 space-y-3">
                <div>
                    <h3 class="text-sm font-semibold text-amber-700 dark:text-amber-300">Unmapped Z305 Machine IDs</h3>
                    <p class="text-xs text-fg-muted mt-0.5">Map each Z305 User ID once to a Trainer or Staff member. Past punches will link automatically.</p>
                </div>
                <div class="space-y-2">
                    @foreach($unmappedMachines as $u)
                        <form action="{{ route('app.staff-attendance.map') }}" method="POST" class="flex flex-col sm:flex-row sm:items-center gap-2 p-3 rounded-xl bg-surface border border-line">
                            @csrf
                            <input type="hidden" name="machine_user_id" value="{{ $u->machine_user_id }}">
                            <div class="flex-1 min-w-0 text-xs">
                                <span class="font-mono font-semibold text-fg dark:text-white">ID: {{ $u->machine_user_id }}</span>
                                @if($u->machine_user_name)
                                    <span class="text-fg-muted">· {{ $u->machine_user_name }}</span>
                                @endif
                                <span class="text-fg-muted">· {{ $u->total_punches }} punch(es)</span>
                            </div>
                            <select name="target" required class="px-3 py-2 rounded-lg bg-raised border border-line text-xs text-fg dark:text-white">
                                <option value="">Select Trainer or Staff...</option>
                                <optgroup label="Trainers">
                                    @foreach($trainers as $t)
                                        <option value="trainer:{{ $t->id }}">{{ $t->full_name }} ({{ $t->phone }})</option>
                                    @endforeach
                                </optgroup>
                                <optgroup label="Staff">
                                    @foreach($staffUsers as $su)
                                        <option value="user:{{ $su->id }}">{{ $su->name }} ({{ ucfirst(str_replace('_', ' ', $su->role)) }})</option>
                                    @endforeach
                                </optgroup>
                            </select>
                            <button type="submit" class="px-4 py-2 rounded-lg bg-accent text-accent-on text-xs font-semibold cursor-pointer">Map ID</button>
                        </form>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Filters -->
        <form method="GET" action="{{ route('app.staff-attendance.index') }}" class="flex flex-wrap items-center gap-3 p-4 rounded-xl bg-surface border border-line">
            <div>
                <label class="block text-[11px] font-semibold text-fg-muted mb-1">Date</label>
                <input type="date" name="date" value="{{ $selectedDate }}" onchange="this.form.submit()" class="px-3 py-2 rounded-lg bg-raised border border-line text-xs text-fg dark:text-white">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-fg-muted mb-1">Filter</label>
                <select name="person" onchange="this.form.submit()" class="px-3 py-2 rounded-lg bg-raised border border-line text-xs text-fg dark:text-white">
                    <option value="all" @selected($personFilter === 'all')>All Staff &amp; Trainers</option>
                    <option value="trainers" @selected($personFilter === 'trainers')>Trainers Only</option>
                    <option value="staff" @selected($personFilter === 'staff')>Reception &amp; Staff Only</option>
                    <option value="unmapped" @selected($personFilter === 'unmapped')>Unmapped Only</option>
                </select>
            </div>
            <div class="pt-4">
                <a href="{{ route('app.staff-attendance.index', ['date' => now()->toDateString()]) }}" class="px-3 py-2 rounded-lg bg-raised border border-line text-xs text-fg-muted hover:text-fg">Today</a>
            </div>
        </form>

        <!-- Daily Multi-Shift Attendance Table -->
        <div class="rounded-xl bg-surface border border-line overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-raised border-b border-line text-fg-muted">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Staff / Trainer</th>
                            <th class="px-4 py-3 font-semibold">Shift 1 (In → Out)</th>
                            <th class="px-4 py-3 font-semibold">Shift 2 (In → Out)</th>
                            <th class="px-4 py-3 font-semibold">All Punches</th>
                            <th class="px-4 py-3 font-semibold text-right">Total Hours</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse($dailyRows as $row)
                            @php
                                $s1 = $row['shifts'][0] ?? null;
                                $s2 = $row['shifts'][1] ?? null;
                                $extraShifts = array_slice($row['shifts'], 2);
                            @endphp
                            <tr class="hover:bg-raised/40">
                                <td class="px-4 py-3.5 align-top">
                                    <div class="font-semibold text-fg dark:text-white">{{ $row['name'] }}</div>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-medium bg-raised border border-line text-fg-muted">{{ $row['role'] }}</span>
                                        <span class="text-[11px] font-mono text-fg-muted">Z305: {{ $row['machine_user_id'] }}</span>
                                        @if(!empty($row['target']))
                                            <form action="{{ route('app.staff-attendance.night-shift') }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="target" value="{{ $row['target'] }}">
                                                <button type="submit" title="Click to toggle Night Shift (10 PM → 7 AM overnight pairing)"
                                                        class="px-2 py-0.5 rounded-md text-[11px] font-semibold border cursor-pointer transition-colors {{ $row['is_night_shift'] ? 'bg-indigo-500/15 text-indigo-400 border-indigo-500/30' : 'bg-raised text-fg-muted border-line hover:text-fg' }}">
                                                    {{ $row['is_night_shift'] ? '🌙 Night Shift: ON' : '🌙 Night Shift' }}
                                                </button>
                                            </form>
                                            <form action="{{ route('app.staff-attendance.shift-hours') }}" method="POST" class="inline-flex items-center gap-1">
                                                @csrf
                                                <input type="hidden" name="target" value="{{ $row['target'] }}">
                                                <input type="number" name="shift_hours" step="0.5" min="0.5" max="24"
                                                       value="{{ $row['shift_hours'] !== null ? rtrim(rtrim(number_format((float) $row['shift_hours'], 2, '.', ''), '0'), '.') : '' }}"
                                                       placeholder="Shift h"
                                                       title="Required daily shift hours (e.g. 8)"
                                                       class="w-16 px-1.5 py-0.5 rounded-md bg-raised border border-line text-[11px] text-fg dark:text-white tabular-nums focus:outline-none focus:border-accent">
                                                <button type="submit" class="px-1.5 py-0.5 rounded-md bg-raised border border-line text-[10px] font-semibold text-fg-muted hover:text-fg cursor-pointer">Save</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 align-top">
                                    @if($s1)
                                        <div class="font-semibold text-fg dark:text-white tabular-nums">
                                            {{ $s1['in']->format('h:i A') }} → {{ $s1['out'] ? $s1['out']->format('h:i A') : 'In Shift' }}@if(!empty($s1['overnight'])) <span class="text-[10px] font-medium text-indigo-400">(+1d)</span>@endif
                                        </div>
                                        @if($s1['out'])
                                            <div class="text-[11px] text-emerald-500 mt-0.5 tabular-nums">{{ intdiv($s1['minutes'], 60) }}h {{ sprintf('%02d', $s1['minutes'] % 60) }}m</div>
                                        @else
                                            <div class="text-[11px] text-amber-500 mt-0.5">Waiting OUT punch</div>
                                        @endif
                                    @else
                                        <span class="text-fg-muted">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 align-top">
                                    @if($s2)
                                        <div class="font-semibold text-fg dark:text-white tabular-nums">
                                            {{ $s2['in']->format('h:i A') }} → {{ $s2['out'] ? $s2['out']->format('h:i A') : 'In Shift' }}@if(!empty($s2['overnight'])) <span class="text-[10px] font-medium text-indigo-400">(+1d)</span>@endif
                                        </div>
                                        @if($s2['out'])
                                            <div class="text-[11px] text-emerald-500 mt-0.5 tabular-nums">{{ intdiv($s2['minutes'], 60) }}h {{ sprintf('%02d', $s2['minutes'] % 60) }}m</div>
                                        @else
                                            <div class="text-[11px] text-amber-500 mt-0.5">Waiting OUT punch</div>
                                        @endif
                                        @foreach($extraShifts as $es)
                                            <div class="text-[11px] text-fg-muted mt-1 tabular-nums">
                                                Shift {{ $es['shift'] }}: {{ $es['in']->format('h:i A') }} → {{ $es['out'] ? $es['out']->format('h:i A') : 'Active' }}
                                            </div>
                                        @endforeach
                                    @else
                                        <span class="text-fg-muted">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 align-top">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($row['punches'] as $idx => $p)
                                            <span class="px-2 py-0.5 rounded-md bg-raised border border-line font-mono text-[11px] text-fg dark:text-white">
                                                {{ $idx + 1 }}. {{ \Carbon\Carbon::parse($p->punch_time)->format('h:i A') }}
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                @php $eval = $row['target_eval'] ?? ['has_target' => false, 'is_short' => false]; @endphp
                                <td class="px-4 py-3.5 align-top text-right tabular-nums">
                                    <div class="font-semibold {{ $eval['is_short'] ? 'text-rose-500' : ($eval['has_target'] && empty($row['has_active_shift']) ? 'text-emerald-500' : 'text-fg dark:text-white') }}">
                                        {{ $row['formatted_total'] }}
                                    </div>
                                    @if($eval['is_short'])
                                        <span class="inline-block mt-1 px-2 py-0.5 rounded-md bg-rose-500/15 text-rose-400 border border-rose-500/30 text-[10px] font-semibold">
                                            -{{ $eval['formatted_short'] }} short (Target {{ $eval['formatted_target'] }})
                                        </span>
                                    @elseif($eval['has_target'] && empty($row['has_active_shift']))
                                        <span class="inline-block mt-1 text-[10px] font-medium text-emerald-500">
                                            ✓ Full ({{ $eval['formatted_target'] }})
                                        </span>
                                    @elseif($eval['has_target'])
                                        <span class="inline-block mt-1 text-[10px] font-medium text-fg-muted">
                                            Target {{ $eval['formatted_target'] }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-fg-muted">
                                    No staff or trainer punches recorded for {{ \Carbon\Carbon::parse($selectedDate)->format('d M Y') }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal: Manual Punch -->
        <div x-show="showManualModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
            <div @click.away="showManualModal = false" class="w-full max-w-md rounded-xl bg-surface border border-line p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-line pb-3">
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Add Staff / Trainer Punch</h3>
                    <button type="button" @click="showManualModal = false" class="text-fg-muted">✕</button>
                </div>
                <form action="{{ route('app.staff-attendance.manual') }}" method="POST" class="space-y-3 text-xs">
                    @csrf
                    <div>
                        <label class="block font-semibold text-fg-muted mb-1">Staff / Trainer *</label>
                        <select name="target" required class="w-full px-3 py-2.5 rounded-xl bg-raised border border-line text-fg dark:text-white">
                            <option value="">Select...</option>
                            <optgroup label="Trainers">
                                @foreach($trainers as $t)
                                    <option value="trainer:{{ $t->id }}">{{ $t->full_name }}</option>
                                @endforeach
                            </optgroup>
                            <optgroup label="Staff">
                                @foreach($staffUsers as $su)
                                    <option value="user:{{ $su->id }}">{{ $su->name }} ({{ ucfirst(str_replace('_', ' ', $su->role)) }})</option>
                                @endforeach
                            </optgroup>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Date *</label>
                            <input type="date" name="punch_date" value="{{ $selectedDate }}" required class="w-full px-3 py-2.5 rounded-xl bg-raised border border-line text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Time *</label>
                            <input type="time" name="punch_time" value="{{ now()->format('H:i') }}" required class="w-full px-3 py-2.5 rounded-xl bg-raised border border-line text-fg dark:text-white">
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showManualModal = false" class="px-4 py-2 rounded-xl bg-raised border border-line text-fg-muted">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-accent text-accent-on font-semibold">Save Punch</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: CSV Import -->
        <div x-show="showImportModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
            <div @click.away="showImportModal = false" class="w-full max-w-md rounded-xl bg-surface border border-line p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-line pb-3">
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Import TeamOffice Punches (CSV)</h3>
                    <button type="button" @click="showImportModal = false" class="text-fg-muted">✕</button>
                </div>
                <form action="{{ route('app.staff-attendance.import') }}" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                    @csrf
                    <p class="text-fg-muted">Upload a CSV exported from TeamOffice with columns: <code class="text-fg">machine_user_id, punch_time, [name]</code></p>
                    <input type="file" name="file" accept=".csv,.txt" required class="w-full text-fg">
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showImportModal = false" class="px-4 py-2 rounded-xl bg-raised border border-line text-fg-muted">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-accent text-accent-on font-semibold">Import</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: Z305 API Info -->
        <div x-show="showSetupModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
            <div @click.away="showSetupModal = false" class="w-full max-w-lg rounded-xl bg-surface border border-line p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between border-b border-line pb-3">
                    <h3 class="text-sm font-semibold text-fg dark:text-white">TeamOffice Z305 Push Endpoint</h3>
                    <button type="button" @click="showSetupModal = false" class="text-fg-muted">✕</button>
                </div>
                <p class="text-fg-muted">Configured for your tenant. Send Z305 punch batches (`machine_user_id`, `punch_time`) from your local TeamOffice PC or Mac Mini to:</p>
                <div class="p-3 rounded-xl bg-raised border border-line font-mono text-[11px] space-y-1">
                    <div><span class="text-fg-muted">POST</span> {{ url('/api/v1/devices/bridge/staff-punches') }}</div>
                    <div><span class="text-fg-muted">X-Bridge-Secret:</span> {{ $bridgeSecret }}</div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
