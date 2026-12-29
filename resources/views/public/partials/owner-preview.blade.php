{{-- Static sample only. Never resolve a tenant or query the authenticated dashboard here. --}}
<div class="hub-screen" role="img" aria-label="GymDesk Hub owner dashboard with sample membership, personal training and sales metrics">
    <div class="hub-workspace" aria-hidden="true">
        <div class="hub-side">
            <strong>Summit Fitness</strong>
            @foreach ([
                ['home', 'Dashboard'], ['bell', 'Member notifications'], ['chat', 'Enquiries'],
                ['users', 'Members'], ['document', 'Agreements & health'], ['ticket', 'Memberships'],
                ['clock', 'Attendance'], ['wallet', 'Payments'], ['trending-up', 'CRM & leads'],
            ] as [$icon, $label])
                <div><x-icon :name="$icon" />{{ $label }}</div>
            @endforeach
        </div>
        <div class="hub-content">
            <div class="hub-bar">Dashboard <span>Alex Patel</span></div>
            <div class="hub-tenant">Summit Fitness <small>Active</small><span>Branch: Main branch</span></div>
            Good morning, Alex Patel
            <div class="hub-shortcuts">
                <span>+ Add member</span><span>Mark attendance</span><span>Cash closing</span>
                <span>Inactive members</span><span>Record payment</span>
            </div>
            @foreach ([
                'Members' => [
                    ["Active members", "check", "success", "1,248", "Membership active"],
                    ["Expired members", "x", "danger", "86", "Renewal required"],
                    ["Churn risk", "alert", "danger", "24", "Needs attention"],
                    ["Expiring soon", "calendar", "warning", "32", "Upcoming renewals"],
                    ["Dormant members", "user", "neutral", "18", "Inactive attendance"],
                    ["Birthdays today", "calendar", "info", "3", "Member engagement"],
                ],
                'Personal training' => [
                    ["Active packages", "check", "success", "94", "Currently active"],
                    ["Expired packages", "x", "danger", "12", "Renewal required"],
                    ["Exhausted packages", "clock", "warning", "8", "Sessions exhausted"],
                ],
                'Sales & CRM' => [
                    ["Active leads", "users", "success", "67", "Open leads"],
                    ["Today's enquiries", "message", "neutral", "14", "New enquiries"],
                    ["Follow-ups today", "clock", "warning", "9", "Scheduled today"],
                    ["Overdue follow-ups", "alert", "danger", "4", "Needs attention"],
                    ["Upcoming trials", "calendar", "info", "6", "Scheduled trials"],
                ],
            ] as $group => $cards)
                <strong>{{ $group }}</strong>
                <div class="hub-metrics">
                    @foreach ($cards as [$label, $icon, $tone, $value, $hint])
                        <div class="hub-{{ $tone }}">
                            <span>{{ $label }}<x-icon :name="$icon" /></span>
                            <b>{{ $value }}</b>{{ $hint }}
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</div>
