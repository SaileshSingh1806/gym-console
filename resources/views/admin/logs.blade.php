<x-admin-layout header="Activity logs">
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
        .gdh-admin .ad-secondary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: var(--ad-text);
            border: 1px solid var(--ad-line); border-radius: 10px;
            padding: 8px 13px; font-size: 12px; font-weight: 500;
            transition: background-color 0.15s ease;
        }
        .gdh-admin .ad-secondary:hover { background: var(--ad-hover); }
        .gdh-admin .ad-danger-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: #dc2626;
            border: 1px solid rgba(220, 38, 38, 0.3); border-radius: 10px;
            padding: 8px 13px; font-size: 12px; font-weight: 600;
            transition: background-color 0.15s ease;
        }
        .dark .gdh-admin .ad-danger-btn { color: #f87171; border-color: rgba(248, 113, 113, 0.3); }
        .gdh-admin .ad-danger-btn:hover { background: rgba(220, 38, 38, 0.08); }
        .gdh-admin .ad-pill {
            display: inline-flex; align-items: center; gap: 5px;
            border: 1px solid var(--ad-line); border-radius: 999px;
            padding: 2px 9px; font-size: 11px; font-weight: 500; color: var(--ad-text);
        }
        .gdh-admin .ad-th {
            padding: 12px 16px; text-align: left; font-size: 11px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.06em; color: var(--ad-muted);
        }
        .gdh-admin .ad-td { padding: 13px 16px; vertical-align: middle; }
        .gdh-admin .ad-row:hover { background: var(--ad-hover); }
        .gdh-admin .ad-input {
            width: 100%; background: var(--ad-surface); color: var(--ad-text);
            border: 1px solid var(--ad-line); border-radius: 10px;
            padding: 8px 12px; font-size: 13px; outline: none;
        }
        .gdh-admin .ad-input:focus { border-color: var(--ad-text); }
    </style>

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight" style="color: var(--ad-text);">{{ __('System Telemetry & Audit Logs') }}</h1>
            <p class="text-sm mt-0.5" style="color: var(--ad-muted);">{{ __('Track platform-wide actions, tenant events, and security audit trails.') }}</p>
        </div>

        <form action="{{ route('admin.logs.clear') }}" method="POST"
              data-confirm="Are you sure you want to permanently purge all system activity logs? This cannot be undone."
              data-confirm-title="Purge Activity Logs"
              data-confirm-btn="Purge Logs"
              data-confirm-type="danger">
            @csrf
            <button type="submit" class="ad-danger-btn w-full sm:w-auto">
                {{ __('Purge All Logs') }}
            </button>
        </form>
    </div>

    <!-- Filter Toolbar -->
    <form action="{{ route('admin.logs') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
        <div class="flex-1">
            <input type="text" name="action" value="{{ request('action') }}" placeholder="{{ __('Filter by action (e.g. member_created)...') }}" class="ad-input">
        </div>
        <div class="w-full sm:w-52">
            <select name="tenant_id" class="ad-input cursor-pointer" onchange="this.form.submit()">
                <option value="">{{ __('All Gyms') }}</option>
                @foreach($gyms as $g)
                    <option value="{{ $g->id }}" {{ request('tenant_id') == $g->id ? 'selected' : '' }}>{{ $g->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="ad-secondary">{{ __('Filter') }}</button>
            @if(request('action') || request('tenant_id'))
                <a href="{{ route('admin.logs') }}" class="ad-secondary">{{ __('Clear') }}</a>
            @endif
        </div>
    </form>

    <!-- Logs Table -->
    <div class="ad-panel overflow-hidden">
        <div class="overflow-x-auto ad-scroll" role="region" aria-label="Activity logs" tabindex="0" style="--table-min:780px">
            <table class="w-full text-left border-collapse min-w-[700px]">
                <thead>
                    <tr class="border-b" style="border-color: var(--ad-line);">
                        <th scope="col" class="ad-th">{{ __('Timestamp') }}</th>
                        <th scope="col" class="ad-th">{{ __('Gym Tenant') }}</th>
                        <th scope="col" class="ad-th">{{ __('User') }}</th>
                        <th scope="col" class="ad-th">{{ __('Action') }}</th>
                        <th scope="col" class="ad-th">{{ __('Description') }}</th>
                        <th scope="col" class="ad-th">{{ __('IP Address') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--ad-line);">
                    @forelse($logs as $log)
                        <tr class="ad-row transition-colors">
                            <td class="ad-td font-mono text-xs whitespace-nowrap tabular-nums" style="color: var(--ad-muted);">
                                {{ $log->created_at->format('M d, H:i:s') }}
                            </td>
                            <td class="ad-td text-sm font-medium" style="color: var(--ad-text);">
                                {{ $log->tenant->name ?? __('Global Platform') }}
                            </td>
                            <td class="ad-td text-xs" style="color: var(--ad-muted);">
                                {{ $log->user->name ?? __('System / IoT') }}
                            </td>
                            <td class="ad-td">
                                <span class="ad-pill font-mono">{{ $log->action }}</span>
                            </td>
                            <td class="ad-td text-xs max-w-sm truncate" style="color: var(--ad-text);">
                                {{ $log->description }}
                            </td>
                            <td class="ad-td font-mono text-xs whitespace-nowrap tabular-nums" style="color: var(--ad-muted);">
                                {{ $log->ip_address ?? '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-10 text-center text-sm" style="color: var(--ad-muted);">{{ __('No audit telemetry logs recorded.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="px-5 py-3.5 border-t" style="border-color: var(--ad-line);">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>
</x-admin-layout>
