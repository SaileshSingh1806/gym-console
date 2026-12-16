<x-app-layout header="Staff & Trainer Attendance">
    <div class="space-y-5">
        <div class="flex flex-wrap justify-between items-start gap-3">
            <div>
                <h2 class="text-xl sm:text-2xl font-semibold tracking-tight text-fg">Staff &amp; Trainer Attendance</h2>
                <p class="text-sm text-fg-muted mt-1">Monthly working hours, leave and payroll review.</p>
            </div>
            <a href="{{ route('app.staff-attendance.monthly', ['period' => $period, 'type' => $type, 'search' => $search, 'export' => 'csv']) }}"
               class="rounded-xl border border-line bg-surface text-fg px-4 py-2.5 text-sm font-semibold">Export CSV</a>
        </div>

        <nav class="flex flex-wrap items-center gap-2" aria-label="Attendance reports">
            <a href="{{ route('app.staff-attendance.index') }}" class="px-4 py-2 rounded-lg bg-surface border border-line text-fg font-semibold text-sm">Daily Attendance</a>
            <a href="{{ route('app.staff-attendance.monthly', ['period' => $period]) }}" aria-current="page" class="px-4 py-2 rounded-lg bg-accent text-accent-on font-semibold text-sm">Monthly Summary</a>
        </nav>

        <form method="GET" action="{{ route('app.staff-attendance.monthly') }}" class="p-4 rounded-xl bg-surface border border-line flex flex-wrap items-end gap-3">
            <label class="text-xs font-semibold text-fg-muted">Month
                <input type="month" name="period" value="{{ $period }}" min="2020-01" max="2035-12" required class="block mt-1 rounded-lg bg-raised border-line text-fg text-sm px-3 py-2">
            </label>
            <label class="text-xs font-semibold text-fg-muted">Employee type
                <select name="type" class="block mt-1 rounded-lg bg-raised border-line text-fg text-sm px-3 py-2">
                    <option value="all" @selected($type==='all')>All employees</option>
                    <option value="trainers" @selected($type==='trainers')>Trainers</option>
                    <option value="staff" @selected($type==='staff')>Staff</option>
                </select>
            </label>
            <label class="text-xs font-semibold text-fg-muted flex-1 min-w-40">Search by name
                <input name="search" value="{{ $search }}" maxlength="100" placeholder="Employee name" class="block mt-1 w-full rounded-lg bg-raised border-line text-fg text-sm px-3 py-2">
            </label>
            <button type="submit" class="rounded-lg bg-accent text-accent-on px-4 py-2 font-semibold text-sm">Apply</button>
            <a href="{{ route('app.staff-attendance.monthly') }}" class="px-3 py-2 text-sm text-fg-muted">Reset</a>
        </form>

        @php
            $shortCount = $rows->filter(fn ($row) => ($row['summary']['net_minutes'] ?? 0) < 0)->count();
            $extraCount = $rows->filter(fn ($row) => ($row['summary']['net_minutes'] ?? 0) > 0)->count();
            $reviewCount = $rows->filter(fn ($row) => $row['summary']['missing_days'] > 0 || !$row['summary']['has_target'])->count();
        @endphp
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach([['Employees', $rows->count(), 'text-fg'], ['Net shortfall', $shortCount, 'text-rose-500'], ['Net overtime', $extraCount, 'text-emerald-500'], ['Needs review', $reviewCount, 'text-amber-500']] as [$label, $value, $color])
                <div class="bg-surface border border-line rounded-xl p-4">
                    <p class="text-xs text-fg-muted font-medium">{{ $label }}</p>
                    <p class="text-2xl font-semibold tabular-nums mt-1 {{ $color }}">{{ $value }}</p>
                </div>
            @endforeach
        </div>

        <div class="bg-surface border border-line rounded-xl overflow-hidden">
            <div class="p-4 border-b border-line">
                <h3 class="text-base font-semibold text-fg">{{ $month->format('F Y') }} — attendance summary</h3>
                <p class="text-xs text-fg-muted mt-1">Present counts days with punches. Missing punches and incomplete shifts require review; they are not counted as confirmed short hours.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm whitespace-nowrap text-left">
                    <thead class="bg-raised text-xs text-fg-muted border-b border-line">
                        <tr>
                            <th class="p-3">Employee</th>
                            <th class="p-3 text-right">Present</th>
                            <th class="p-3 text-right">Required / worked</th>
                            <th class="p-3 text-right">Short hours</th>
                            <th class="p-3 text-right">Overtime</th>
                            <th class="p-3">Net balance</th>
                            <th class="p-3">Leave / weekly off</th>
                            <th class="p-3">Review</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse($rows as $row)
                            @php
                                $s = $row['summary'];
                            @endphp
                            <tr class="hover:bg-raised">
                                <td class="p-3">
                                    <a class="font-semibold text-fg hover:underline" href="{{ route('app.staff-attendance.monthly', ['period'=>$period, 'type'=>$type, 'search'=>$search, 'person'=>$row['key']]) }}#employee-detail">{{ $row['name'] }}</a>
                                    <div class="text-xs text-fg-muted mt-1">{{ $row['role'] }} · {{ $s['shift_target'] ?? 'Hours not set' }}</div>
                                </td>
                                <td class="p-3 text-right font-semibold tabular-nums text-fg">{{ $s['present_days'] }}</td>
                                <td class="p-3 text-right tabular-nums"><div class="font-semibold text-fg">{{ $s['worked'] }}</div><div class="text-xs text-fg-muted">Required: {{ $s['required'] ?? '—' }}</div></td>
                                <td class="p-3 text-right tabular-nums {{ $s['short_days'] ? 'text-rose-500' : 'text-fg-muted' }}">{{ $s['short'] ?? '—' }}<div class="text-xs text-fg-muted">{{ $s['short_days'] }} short days</div></td>
                                <td class="p-3 text-right tabular-nums text-emerald-500">{{ $s['overtime'] ?? '—' }}</td>
                                <td class="p-3 font-semibold tabular-nums">
                                    @if(!$s['has_target']) <span class="text-fg-muted">Not set</span>
                                    @elseif($s['net_minutes'] < 0) <span class="text-rose-500">−{{ $s['net_short'] }}</span>
                                    @elseif($s['net_minutes'] > 0) <span class="text-emerald-500">+{{ $s['net_overtime'] }}</span>
                                    @else <span class="text-fg-muted">Balanced</span>
                                    @endif
                                </td>
                                <td class="p-3 text-xs text-fg">
                                    <div>{{ $s['unpaid_leaves'] }} unpaid · {{ $s['paid_leaves'] }} paid</div>
                                    <div class="text-fg-muted mt-1">{{ $s['half_days'] }} half · {{ $s['weekly_offs'] }} off</div>
                                </td>
                                <td class="p-3 text-xs">
                                    @if($s['missing_days'])<div class="text-amber-500 font-semibold">{{ $s['missing_out'] }} missing OUT · {{ $s['no_punch'] }} no punch</div>@endif
                                    @if($s['in_progress'])<div class="text-amber-500">{{ $s['in_progress'] }} in progress</div>@endif
                                    @if(!$s['has_target'])<div class="text-amber-500">Set working hours</div>@endif
                                    @if($s['off_work'] !== '0h 00m')<div class="text-fg-muted">Off/leave work: {{ $s['off_work'] }}</div>@endif
                                    @if(!$s['missing_days'] && !$s['in_progress'] && $s['has_target'] && $s['off_work'] === '0h 00m')<span class="text-fg-muted">—</span>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="p-10 text-center text-fg-muted">No employees match the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3 text-xs text-fg-muted border-t border-line">Short and overtime are shown before netting. Work on weekly offs or full leave days is shown separately for review. Current-month hours can change as new punches arrive. Salary adjustments remain manual.</div>
        </div>

        @if($selected)
            <section id="employee-detail" class="scroll-mt-24 bg-surface border border-line rounded-xl overflow-hidden">
                <div class="p-4 flex flex-wrap justify-between items-center gap-3 border-b border-line">
                    <div>
                        <h3 class="text-base font-semibold text-fg">{{ $selected['name'] }}</h3>
                        <p class="text-xs text-fg-muted mt-1">{{ $selected['role'] }} · {{ $month->format('F Y') }}</p>
                    </div>
                    <a class="text-sm font-semibold text-fg-muted" href="{{ route('app.staff-attendance.monthly', ['period'=>$period, 'type'=>$type, 'search'=>$search]) }}">Close details</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left whitespace-nowrap">
                        <thead class="bg-raised text-xs text-fg-muted border-b border-line">
                            <tr><th class="p-3">Date</th><th class="p-3">Shifts (IN – OUT)</th><th class="p-3 text-right">Required</th><th class="p-3 text-right">Worked</th><th class="p-3 text-right">Short</th><th class="p-3 text-right">Overtime</th><th class="p-3">Status</th></tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @forelse($selected['days'] as $day)
                                @php
                                    $status = match($day['status']) {
                                        'Shift completed', 'Checked out' => 'Present',
                                        'Short shift' => 'Short shift',
                                        'Missing check-out' => 'Missing OUT',
                                        'Approved leave' => $day['leave_kind'] === 'PAID' ? 'Paid leave' : 'Unpaid leave',
                                        default => $day['status'],
                                    };
                                    $statusColor = match($status) {
                                        'Present' => 'text-emerald-500',
                                        'Short shift' => 'text-rose-500',
                                        'Missing OUT', 'In progress' => 'text-amber-500',
                                        'Weekly off' => 'text-sky-500',
                                        'Unpaid leave', 'Paid leave' => 'text-violet-500',
                                        default => 'text-fg-muted',
                                    };
                                @endphp
                                <tr>
                                    <td class="p-3 font-medium text-fg">{{ $day['label'] }}</td>
                                    <td class="p-3 text-xs tabular-nums text-fg">
                                        @forelse($day['shifts'] as $shift)
                                            <div>{{ $shift['in']->format('h:i A') }} – {{ $shift['out']?->format('h:i A') ?? 'Pending OUT' }}{{ $shift['overnight'] ? ' (+1 day)' : '' }}</div>
                                        @empty
                                            <span class="text-fg-muted">—</span>
                                        @endforelse
                                    </td>
                                    <td class="p-3 text-right text-fg-muted tabular-nums">{{ $selected['summary']['has_target'] ? $day['formatted_required'] : '—' }}</td>
                                    <td class="p-3 text-right font-semibold text-fg tabular-nums">{{ $day['formatted_total'] }}</td>
                                    <td class="p-3 text-right tabular-nums {{ $day['short_minutes'] ? 'text-rose-500' : 'text-fg-muted' }}">{{ $day['short_minutes'] ? \App\Services\TrainerAttendanceOverview::formatMinutes($day['short_minutes']) : '—' }}</td>
                                    <td class="p-3 text-right tabular-nums {{ $day['extra_minutes'] ? 'text-emerald-500' : 'text-fg-muted' }}">{{ $day['extra_minutes'] ? \App\Services\TrainerAttendanceOverview::formatMinutes($day['extra_minutes']) : '—' }}</td>
                                    <td class="p-3 text-xs font-semibold {{ $statusColor }}">{{ $status }} @if($day['approved_leave'] && $day['leave_kind'] === 'HALF_DAY')<span class="text-violet-500">· Half day</span>@endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="p-8 text-center text-fg-muted">No elapsed work dates for this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-app-layout>
