{{-- Public examples only. Keep this independent of tenant and member records. --}}
@php
    $tour = [
        'Manage' => [
            'description' => 'See whose plan expires next, check payment status and renew memberships in a few clicks.',
            'title' => 'Memberships', 'action' => '+ Add member',
            'tabs' => ['All members', 'Expiring soon', 'Expired'],
            'columns' => ['Member', 'Plan', 'Expires', 'Dues'],
            'rows' => [
                ['Aarav Shah', 'Annual', '02 Jan', '₹0'],
                ['Diya Mehta', 'Quarterly', '03 Jan', '₹1,500'],
                ['Kabir Patel', 'Annual', '05 Jan', '₹0'],
                ['Riya Desai', 'Monthly', '06 Jan', '₹500'],
            ],
        ],
        'Automate' => [
            'description' => 'Track check-ins as they happen and schedule reminders before memberships expire.',
            'title' => 'Attendance', 'action' => 'Mark attendance',
            'tabs' => ['All records', 'Today', 'Yesterday'],
            'columns' => ['Member', 'Check-in', 'Access method', 'Status'],
            'rows' => [
                ['Diya Mehta', '09:15 AM', 'Biometric', 'In'],
                ['Riya Desai', '09:04 AM', 'Biometric', 'In'],
                ['Aarav Shah', '08:52 AM', 'Front desk', 'In'],
                ['Kabir Patel', '08:30 AM', 'Biometric', 'In'],
            ],
        ],
        'Grow' => [
            'description' => 'Compare monthly collections, spot changes in revenue and see how close you are to your target.',
            'title' => 'Revenue breakdown', 'action' => 'View reports',
            'tabs' => ['Overview', 'Monthly', 'Yearly'],
            'columns' => ['Month', 'Collected', 'Target', 'Progress'],
            'rows' => [
                ['September', '₹3,60,000', '₹5,00,000', 72],
                ['October', '₹4,00,000', '₹5,00,000', 80],
                ['November', '₹4,40,000', '₹5,00,000', 88],
                ['December', '₹4,80,000', '₹5,00,000', 96],
            ],
        ],
    ];
@endphp
<section class="hub-tour" aria-labelledby="tour-title" x-data="{ active: 0, expanded: true }">
    <div class="tour-intro">
        <div>
            <span>The platform</span>
            <h2 id="tour-title">Less administration.<br><span>More room to grow.</span></h2>
        </div>
        <div>
            Manage memberships, payments and attendance from one workspace.
            <a href="{{ route('features') }}">Discover the platform ↗</a>
        </div>
    </div>
    <div class="tour-body">
        <div class="tour-options">
            @foreach ($tour as $name => $panel)
                <div>
                    <button type="button" id="tour-trigger-{{ $loop->index }}"
                            aria-controls="tour-copy-{{ $loop->index }}"
                            :aria-expanded="expanded && active === {{ $loop->index }} ? 'true' : 'false'"
                            @click="expanded = active !== {{ $loop->index }} || !expanded; active = {{ $loop->index }}">
                        <small aria-hidden="true">0{{ $loop->iteration }}</small>{{ $name }}.
                        <span aria-hidden="true" x-text="expanded && active === {{ $loop->index }} ? '−' : '+'">{{ $loop->first ? '−' : '+' }}</span>
                    </button>
                    <div id="tour-copy-{{ $loop->index }}" x-show="expanded && active === {{ $loop->index }}" @if(!$loop->first) style="display:none" @endif>
                        {{ $panel['description'] }}
                    </div>
                </div>
            @endforeach
        </div>
        <div class="tour-stage" aria-live="polite">
            @foreach ($tour as $name => $panel)
                <div class="tour-window" id="tour-panel-{{ $loop->index }}"
                     x-show="active === {{ $loop->index }}" @if(!$loop->first) style="display:none" @endif>
                    <div class="tour-brand">GymDesk <span>Hub</span></div>
                    <div class="tour-data">
                        <div class="tour-title">{{ $panel['title'] }} <span>{{ $panel['action'] }}</span></div>
                        <div class="tour-tabs">
                            @foreach ($panel['tabs'] as $tab)
                                <span>{{ $tab }}</span>
                            @endforeach
                        </div>
                        <table aria-label="{{ $panel['title'] }} sample data">
                            <thead><tr>
                                @foreach ($panel['columns'] as $column)
                                    <th scope="col">{{ $column }}</th>
                                @endforeach
                            </tr></thead>
                            <tbody>
                                @foreach ($panel['rows'] as $row)
                                    <tr>
                                        <th scope="row">
                                            @if ($name !== 'Grow')
                                                <span class="tour-avatar" aria-hidden="true">{{ $row[0][0] }}</span>
                                            @endif
                                            {{ $row[0] }}
                                        </th>
                                        <td>{{ $row[1] }}</td><td>{{ $row[2] }}</td>
                                        <td>
                                            @if ($name === 'Grow')
                                                <progress max="100" value="{{ $row[3] }}" aria-label="{{ $row[0] }} target"></progress> {{ $row[3] }}%
                                            @else
                                                {{ $row[3] }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
