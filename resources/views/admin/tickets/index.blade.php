<x-admin-layout header="Support tickets">
<div class="gdh-admin space-y-6">
    <style>
        .gdh-admin {
            --ad-surface: #ffffff;
            --ad-muted: #596371;
            --ad-text: #18181b;
            --ad-line: #e4e4e7;
            --ad-hover: #f7f8fa;
        }
        .dark .gdh-admin {
            --ad-surface: #151618;
            --ad-muted: #b2b8c1;
            --ad-text: #f1f3f5;
            --ad-line: #34373c;
            --ad-hover: #1c1e21;
        }
        .gdh-admin .ad-panel {
            background: var(--ad-surface);
            border: 1px solid var(--ad-line);
            border-radius: 14px;
        }
        .gdh-admin .ad-metric-card {
            background: var(--ad-surface);
            border: 1px solid var(--ad-line);
            border-radius: 14px;
            padding: 14px 16px;
        }
        .gdh-admin .ad-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: var(--ad-text); color: var(--ad-surface);
            border: 1px solid var(--ad-text); border-radius: 10px;
            padding: 7px 13px; font-size: 12px; font-weight: 600;
            transition: opacity 0.15s ease;
        }
        .gdh-admin .ad-primary:hover { opacity: 0.88; }
        .gdh-admin .ad-secondary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: var(--ad-text);
            border: 1px solid var(--ad-line); border-radius: 10px;
            padding: 7px 12px; font-size: 12px; font-weight: 500;
            transition: background-color 0.15s ease;
        }
        .gdh-admin .ad-secondary:hover { background: var(--ad-hover); }
        .gdh-admin .ad-danger-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: #dc2626;
            border: 1px solid rgba(220, 38, 38, 0.3); border-radius: 10px;
            padding: 7px 10px; font-size: 12px; font-weight: 500;
            transition: background-color 0.15s ease;
        }
        .dark .gdh-admin .ad-danger-btn { color: #f87171; border-color: rgba(248, 113, 113, 0.3); }
        .gdh-admin .ad-danger-btn:hover { background: rgba(220, 38, 38, 0.08); }
        .gdh-admin .ad-pill {
            display: inline-flex; align-items: center; gap: 5px;
            border: 1px solid var(--ad-line); border-radius: 999px;
            padding: 2px 9px; font-size: 11px; font-weight: 500; color: var(--ad-muted);
        }
        .gdh-admin .ad-status {
            display: inline-flex; align-items: center; gap: 5px;
            border-radius: 999px; padding: 2px 9px; font-size: 10px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.03em;
        }
        .gdh-admin .ad-th {
            padding: 12px 16px; text-align: left; font-size: 11px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.06em; color: var(--ad-muted);
        }
        .gdh-admin .ad-td { padding: 14px 16px; vertical-align: middle; }
        .gdh-admin .ad-row:hover { background: var(--ad-hover); }
        .gdh-admin .ad-input {
            background: var(--ad-surface); color: var(--ad-text);
            border: 1px solid var(--ad-line); border-radius: 10px;
            padding: 7px 12px; font-size: 12px; outline: none;
        }
        .gdh-admin .ad-input:focus { border-color: var(--ad-text); }
        .gdh-admin .ad-tab {
            padding: 6px 12px; border-radius: 9px; font-size: 12px; font-weight: 500;
            white-space: nowrap; transition: all 0.15s ease; color: var(--ad-muted);
        }
        .gdh-admin .ad-tab:hover { background: var(--ad-hover); color: var(--ad-text); }
        .gdh-admin .ad-tab.is-active {
            background: var(--ad-text); color: var(--ad-surface); font-weight: 600;
        }
    </style>

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-xl font-semibold tracking-tight" style="color: var(--ad-text);">{{ __('Support Tickets & Helpdesk') }}</h1>
                @if($counts['open'] > 0)
                    <span class="ad-status bg-red-500/10 text-red-600 dark:text-red-400">
                        {{ $counts['open'] }} {{ __('Action Required') }}
                    </span>
                @endif
            </div>
            <p class="text-sm mt-0.5" style="color: var(--ad-muted);">{{ __('Manage and respond to support tickets submitted by gym owners and tenants.') }}</p>
        </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="ad-metric-card">
            <span class="text-[11px] font-medium" style="color: var(--ad-muted);">{{ __('Total') }}</span>
            <div class="text-2xl font-semibold mt-1 tabular-nums" style="color: var(--ad-text);">{{ $counts['total'] }}</div>
        </div>
        <div class="ad-metric-card">
            <span class="text-[11px] font-medium text-red-600 dark:text-red-400">{{ __('Open') }}</span>
            <div class="text-2xl font-semibold mt-1 tabular-nums text-red-600 dark:text-red-400">{{ $counts['open'] }}</div>
        </div>
        <div class="ad-metric-card">
            <span class="text-[11px] font-medium text-amber-600 dark:text-amber-400">{{ __('In Progress') }}</span>
            <div class="text-2xl font-semibold mt-1 tabular-nums text-amber-600 dark:text-amber-400">{{ $counts['in_progress'] }}</div>
        </div>
        <div class="ad-metric-card">
            <span class="text-[11px] font-medium text-indigo-600 dark:text-indigo-400">{{ __('Answered') }}</span>
            <div class="text-2xl font-semibold mt-1 tabular-nums text-indigo-600 dark:text-indigo-400">{{ $counts['answered'] }}</div>
        </div>
        <div class="ad-metric-card">
            <span class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400">{{ __('Resolved') }}</span>
            <div class="text-2xl font-semibold mt-1 tabular-nums text-emerald-600 dark:text-emerald-400">{{ $counts['resolved'] }}</div>
        </div>
        <div class="ad-metric-card">
            <span class="text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ __('Urgent') }}</span>
            <div class="text-2xl font-semibold mt-1 tabular-nums text-rose-600 dark:text-rose-400">{{ $counts['urgent'] }}</div>
        </div>
    </div>

    <!-- Filter Bar & Search Toolbar -->
    <div class="ad-panel p-3.5 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex items-center gap-1 overflow-x-auto pb-1 lg:pb-0">
            <a href="{{ route('admin.tickets.index') }}" class="ad-tab {{ !request('status') || request('status') === 'all' ? 'is-active' : '' }}">
                All ({{ $counts['total'] }})
            </a>
            <a href="{{ route('admin.tickets.index', ['status' => 'open']) }}" class="ad-tab {{ request('status') === 'open' ? 'is-active' : '' }}">
                Open ({{ $counts['open'] }})
            </a>
            <a href="{{ route('admin.tickets.index', ['status' => 'in_progress']) }}" class="ad-tab {{ request('status') === 'in_progress' ? 'is-active' : '' }}">
                In Progress ({{ $counts['in_progress'] }})
            </a>
            <a href="{{ route('admin.tickets.index', ['status' => 'answered']) }}" class="ad-tab {{ request('status') === 'answered' ? 'is-active' : '' }}">
                Answered ({{ $counts['answered'] }})
            </a>
            <a href="{{ route('admin.tickets.index', ['status' => 'resolved']) }}" class="ad-tab {{ request('status') === 'resolved' ? 'is-active' : '' }}">
                Resolved ({{ $counts['resolved'] }})
            </a>
        </div>

        <form method="GET" action="{{ route('admin.tickets.index') }}" class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2">
            @if(request('status'))
                <input type="hidden" name="status" value="{{ request('status') }}">
            @endif

            <select name="tenant_id" onchange="this.form.submit()" class="ad-input cursor-pointer">
                <option value="">{{ __('All Gyms / Tenants') }}</option>
                @foreach($gyms as $g)
                    <option value="{{ $g->id }}" {{ request('tenant_id') == $g->id ? 'selected' : '' }}>{{ $g->name }}</option>
                @endforeach
            </select>

            <select name="priority" onchange="this.form.submit()" class="ad-input cursor-pointer">
                <option value="all">{{ __('All Priorities') }}</option>
                <option value="urgent" {{ request('priority') === 'urgent' ? 'selected' : '' }}>Urgent</option>
                <option value="high" {{ request('priority') === 'high' ? 'selected' : '' }}>High</option>
                <option value="medium" {{ request('priority') === 'medium' ? 'selected' : '' }}>Medium</option>
                <option value="low" {{ request('priority') === 'low' ? 'selected' : '' }}>Low</option>
            </select>

            <div class="relative flex-1 sm:flex-initial">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('Search ticket #, subject...') }}" class="ad-input w-full sm:w-52 pl-8">
                <svg class="w-3.5 h-3.5 absolute left-2.5 top-2.5" style="color: var(--ad-muted);" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>

            <button type="submit" class="ad-secondary">{{ __('Search') }}</button>
        </form>
    </div>

    <!-- Tickets List -->
    <div class="ad-panel overflow-hidden">
        <!-- Mobile Cards -->
        <div class="md:hidden divide-y" style="border-color: var(--ad-line);">
            @forelse($tickets as $t)
                <div class="p-4 space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <a href="{{ route('admin.tickets.show', $t->id) }}" class="text-sm font-semibold hover:underline line-clamp-2" style="color: var(--ad-text);">
                                {{ $t->subject }}
                            </a>
                            <div class="flex items-center gap-1.5 mt-1 flex-wrap text-xs" style="color: var(--ad-muted);">
                                <span class="font-medium" style="color: var(--ad-text);">{{ $t->tenant->name ?? 'Gym Tenant' }}</span>
                                <span>·</span>
                                <span class="font-mono">{{ $t->ticket_number }}</span>
                            </div>
                        </div>
                        <span class="ad-status border shrink-0 {{ $t->status_badge_color }}">
                            {{ str_replace('_', ' ', $t->status) }}
                        </span>
                    </div>
                    <p class="text-xs line-clamp-2" style="color: var(--ad-muted);">{{ $t->latestReply->message ?? 'No messages' }}</p>
                    <div class="flex items-center justify-between pt-2 border-t gap-2" style="border-color: var(--ad-line);">
                        <div class="flex items-center gap-1.5">
                            <span class="ad-pill uppercase">{{ str_replace('_', ' ', $t->category) }}</span>
                            <span class="ad-status border {{ $t->priority_badge_color }}">{{ $t->priority }}</span>
                        </div>
                        <a href="{{ route('admin.tickets.show', $t->id) }}" class="ad-primary">
                            <span>{{ __('Manage') }}</span>
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </a>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-sm" style="color: var(--ad-muted);">{{ __('No support tickets matching the filter criteria.') }}</div>
            @endforelse
        </div>

        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto ad-scroll" role="region" aria-label="Support tickets" tabindex="0" style="--table-min:940px">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b" style="border-color: var(--ad-line);">
                        <th scope="col" class="ad-th">{{ __('Ticket') }}</th>
                        <th scope="col" class="ad-th">{{ __('Gym / Tenant') }}</th>
                        <th scope="col" class="ad-th">{{ __('Subject & Details') }}</th>
                        <th scope="col" class="ad-th">{{ __('Category') }}</th>
                        <th scope="col" class="ad-th">{{ __('Priority') }}</th>
                        <th scope="col" class="ad-th">{{ __('Status') }}</th>
                        <th scope="col" class="ad-th">{{ __('Last Activity') }}</th>
                        <th scope="col" class="ad-th text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--ad-line);">
                    @forelse($tickets as $t)
                        <tr class="ad-row transition-colors">
                            <td class="ad-td">
                                <a href="{{ route('admin.tickets.show', $t->id) }}" class="font-mono text-xs font-semibold hover:underline" style="color: var(--ad-text);">
                                    {{ $t->ticket_number }}
                                </a>
                                <div class="text-[11px] mt-0.5 tabular-nums" style="color: var(--ad-muted);">{{ $t->created_at->format('d M, Y') }}</div>
                            </td>
                            <td class="ad-td">
                                <div class="text-sm font-medium" style="color: var(--ad-text);">{{ $t->tenant->name ?? 'Deleted Gym' }}</div>
                                <div class="text-xs mt-0.5" style="color: var(--ad-muted);">{{ $t->user->name ?? 'User' }} ({{ $t->user->email ?? '' }})</div>
                            </td>
                            <td class="ad-td max-w-xs">
                                <a href="{{ route('admin.tickets.show', $t->id) }}" class="text-sm font-medium hover:underline truncate block" style="color: var(--ad-text);">
                                    {{ $t->subject }}
                                </a>
                                <p class="text-xs truncate mt-0.5" style="color: var(--ad-muted);">{{ $t->latestReply->message ?? 'No messages' }}</p>
                            </td>
                            <td class="ad-td">
                                <span class="ad-pill font-mono uppercase">{{ str_replace('_', ' ', $t->category) }}</span>
                            </td>
                            <td class="ad-td">
                                <span class="ad-status border {{ $t->priority_badge_color }}">{{ $t->priority }}</span>
                            </td>
                            <td class="ad-td">
                                <span class="ad-status border {{ $t->status_badge_color }}">{{ str_replace('_', ' ', $t->status) }}</span>
                            </td>
                            <td class="ad-td text-xs" style="color: var(--ad-muted);">
                                <div>{{ $t->last_reply_at ? $t->last_reply_at->diffForHumans() : $t->created_at->diffForHumans() }}</div>
                                @if($t->lastReplyBy)
                                    <div class="text-[11px] mt-0.5">by {{ $t->lastReplyBy->name }}</div>
                                @endif
                            </td>
                            <td class="ad-td text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('admin.tickets.show', $t->id) }}" class="ad-secondary">
                                        <span>{{ __('Manage') }}</span>
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    </a>
                                    <form action="{{ route('admin.tickets.delete', $t->id) }}" method="POST"
                                          data-confirm="Are you sure you want to permanently delete ticket #{{ $t->ticket_number }} ({{ $t->subject }})?"
                                          data-confirm-title="Delete Ticket"
                                          data-confirm-btn="Delete Ticket"
                                          data-confirm-type="danger"
                                          class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="Delete Ticket" class="ad-danger-btn">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-10 text-center text-sm" style="color: var(--ad-muted);">{{ __('No support tickets matching the filter criteria.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($tickets->hasPages())
            <div class="px-5 py-3.5 border-t" style="border-color: var(--ad-line);">
                {{ $tickets->links() }}
            </div>
        @endif
    </div>
</div>
</x-admin-layout>
