<x-admin-layout header="Ticket #{{ $ticket->ticket_number }}">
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
        .gdh-admin .ad-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: var(--ad-text); color: var(--ad-surface);
            border: 1px solid var(--ad-text); border-radius: 10px;
            padding: 8px 16px; font-size: 13px; font-weight: 600;
            transition: opacity 0.15s ease;
        }
        .gdh-admin .ad-primary:hover { opacity: 0.88; }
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
            padding: 8px 13px; font-size: 12px; font-weight: 500;
            transition: background-color 0.15s ease;
        }
        .dark .gdh-admin .ad-danger-btn { color: #f87171; border-color: rgba(248, 113, 113, 0.3); }
        .gdh-admin .ad-danger-btn:hover { background: rgba(220, 38, 38, 0.08); }
        .gdh-admin .ad-pill {
            display: inline-flex; align-items: center; gap: 5px;
            border: 1px solid var(--ad-line); border-radius: 999px;
            padding: 2px 9px; font-size: 11px; font-weight: 500; color: var(--ad-muted);
        }
        .gdh-admin .ad-input {
            width: 100%; background: var(--ad-surface); color: var(--ad-text);
            border: 1px solid var(--ad-line); border-radius: 10px;
            padding: 8px 12px; font-size: 13px; outline: none;
        }
        .gdh-admin .ad-input:focus { border-color: var(--ad-text); }
        .gdh-admin .ad-label {
            display: block; font-size: 12px; font-weight: 500;
            color: var(--ad-muted); margin-bottom: 5px;
        }
    </style>

    <!-- Header & Breadcrumbs -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b" style="border-color: var(--ad-line);">
        <div class="flex items-start sm:items-center gap-3">
            <a href="{{ route('admin.tickets.index') }}" class="ad-secondary shrink-0" title="{{ __('Back to tickets') }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            </a>
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="ad-pill font-mono">{{ $ticket->ticket_number }}</span>
                    <h1 class="text-lg sm:text-xl font-semibold tracking-tight break-words" style="color: var(--ad-text);">{{ $ticket->subject }}</h1>
                </div>
                <div class="flex items-center flex-wrap gap-1.5 text-xs mt-1" style="color: var(--ad-muted);">
                    <span>{{ __('From') }} <strong style="color: var(--ad-text);">{{ $ticket->tenant->name ?? 'Gym Tenant' }}</strong></span>
                    <span>·</span>
                    <span>{{ $ticket->user->name ?? 'User' }} ({{ $ticket->user->email ?? '' }})</span>
                    <span>·</span>
                    <span class="tabular-nums">{{ $ticket->created_at->format('d M Y, h:i A') }}</span>
                </div>
            </div>
        </div>

        <form action="{{ route('admin.tickets.delete', $ticket->id) }}" method="POST"
              data-confirm="Are you sure you want to delete ticket #{{ $ticket->ticket_number }} ({{ $ticket->subject }})? All conversation history will be permanently removed."
              data-confirm-title="Delete Support Ticket"
              data-confirm-btn="Delete Ticket"
              data-confirm-type="danger">
            @csrf
            @method('DELETE')
            <button type="submit" class="ad-danger-btn w-full sm:w-auto">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                <span>{{ __('Delete Ticket') }}</span>
            </button>
        </form>
    </div>

    <!-- Main Content Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-5">
        <!-- Left 3 Cols: Conversation Thread & Reply -->
        <div class="lg:col-span-3 space-y-5">
            <div class="space-y-3">
                @foreach($ticket->replies as $reply)
                    <div class="ad-panel p-5 space-y-3" style="{{ $reply->is_admin_reply ? 'border-color: var(--ad-text);' : '' }}">
                        <div class="flex items-center justify-between gap-3 pb-3 border-b" style="border-color: var(--ad-line);">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full border flex items-center justify-center font-semibold text-xs shrink-0"
                                     style="border-color: var(--ad-line); color: var(--ad-text);">
                                    {{ substr($reply->user->name ?? ($reply->is_admin_reply ? 'A' : 'U'), 0, 1) }}
                                </div>
                                <div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-sm font-semibold" style="color: var(--ad-text);">{{ $reply->user->name ?? ($reply->is_admin_reply ? 'Super Admin' : 'User') }}</span>
                                        <span class="ad-pill">{{ $reply->is_admin_reply ? __('Super Admin') : __('Gym Owner') }}</span>
                                    </div>
                                    <span class="text-[11px] tabular-nums" style="color: var(--ad-muted);">
                                        {{ $reply->created_at->format('d M Y, h:i A') }} ({{ $reply->created_at->diffForHumans() }})
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="text-sm leading-relaxed whitespace-pre-line break-words" style="color: var(--ad-text);">
                            {{ $reply->message }}
                        </div>

                        @if($reply->attachment_path)
                            <div class="pt-3 border-t" style="border-color: var(--ad-line);">
                                <a href="{{ asset('storage/'.$reply->attachment_path) }}" target="_blank" class="ad-secondary max-w-full truncate">
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                    <span class="truncate">{{ $reply->attachment_name ?? 'Download Attachment' }}</span>
                                </a>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <!-- Official Response -->
            <div class="ad-panel p-5 sm:p-6 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1 pb-3 border-b" style="border-color: var(--ad-line);">
                    <h3 class="text-sm font-semibold" style="color: var(--ad-text);">{{ __('Post Official Response') }}</h3>
                    <span class="text-xs" style="color: var(--ad-muted);">{{ __('An email notification will be sent to the gym owner.') }}</span>
                </div>

                <form action="{{ route('admin.tickets.reply', $ticket->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label class="ad-label">{{ __('Response Message') }} *</label>
                        <textarea name="message" rows="5" required placeholder="{{ __('Type the official support response to the gym owner...') }}" class="ad-input"></textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="ad-label">{{ __('Update Ticket Status To') }}</label>
                            <select name="status" class="ad-input cursor-pointer">
                                <option value="answered" selected>Answered (Waiting for Gym Owner)</option>
                                <option value="in_progress">In Progress (Investigating)</option>
                                <option value="resolved">Resolved (Problem Solved)</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                        <div>
                            <label class="ad-label">{{ __('Attachment (Optional)') }}</label>
                            <input type="file" name="attachment" class="ad-input text-xs file:mr-3 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-medium">
                        </div>
                    </div>

                    <div class="flex justify-end pt-2">
                        <button type="submit" class="ad-primary w-full sm:w-auto">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                            <span>{{ __('Send Response & Notify Gym') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Col: Controls & Tenant Meta -->
        <div class="space-y-5">
            <div class="ad-panel p-5 space-y-4">
                <h4 class="text-xs font-semibold uppercase tracking-wider pb-2.5 border-b" style="color: var(--ad-muted); border-color: var(--ad-line);">
                    {{ __('Ticket Controls') }}
                </h4>

                <form action="{{ route('admin.tickets.status', $ticket->id) }}" method="POST" class="space-y-3">
                    @csrf
                    <div>
                        <label class="ad-label">{{ __('Status') }}</label>
                        <select name="status" class="ad-input cursor-pointer">
                            <option value="open" {{ $ticket->status === 'open' ? 'selected' : '' }}>Open</option>
                            <option value="in_progress" {{ $ticket->status === 'in_progress' ? 'selected' : '' }}>In Progress</option>
                            <option value="answered" {{ $ticket->status === 'answered' ? 'selected' : '' }}>Answered</option>
                            <option value="resolved" {{ $ticket->status === 'resolved' ? 'selected' : '' }}>Resolved</option>
                            <option value="closed" {{ $ticket->status === 'closed' ? 'selected' : '' }}>Closed</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Priority') }}</label>
                        <select name="priority" class="ad-input cursor-pointer">
                            <option value="low" {{ $ticket->priority === 'low' ? 'selected' : '' }}>Low</option>
                            <option value="medium" {{ $ticket->priority === 'medium' ? 'selected' : '' }}>Medium</option>
                            <option value="high" {{ $ticket->priority === 'high' ? 'selected' : '' }}>High</option>
                            <option value="urgent" {{ $ticket->priority === 'urgent' ? 'selected' : '' }}>Urgent</option>
                        </select>
                    </div>
                    <button type="submit" class="ad-secondary w-full">{{ __('Update Status & Priority') }}</button>
                </form>
            </div>

            <div class="ad-panel p-5 space-y-4">
                <h4 class="text-xs font-semibold uppercase tracking-wider pb-2.5 border-b" style="color: var(--ad-muted); border-color: var(--ad-line);">
                    {{ __('Tenant Information') }}
                </h4>

                <div class="space-y-3 text-xs">
                    <div>
                        <span class="text-[11px] block" style="color: var(--ad-muted);">{{ __('Gym / Tenant') }}</span>
                        <p class="font-semibold text-sm mt-0.5" style="color: var(--ad-text);">{{ $ticket->tenant->name ?? 'N/A' }}</p>
                        @if($ticket->tenant?->slug)
                            <p class="text-[11px] font-mono" style="color: var(--ad-muted);">/{{ $ticket->tenant->slug }}</p>
                        @endif
                    </div>

                    <div>
                        <span class="text-[11px] block" style="color: var(--ad-muted);">{{ __('Active Plan') }}</span>
                        <span class="ad-pill mt-1">{{ $ticket->tenant->activeSubscription?->plan?->name ?? 'No Active Plan' }}</span>
                    </div>

                    <div>
                        <span class="text-[11px] block" style="color: var(--ad-muted);">{{ __('Ticket Creator') }}</span>
                        <p class="font-medium mt-0.5" style="color: var(--ad-text);">{{ $ticket->user->name ?? 'N/A' }}</p>
                        <p style="color: var(--ad-muted);">{{ $ticket->user->email ?? 'N/A' }}</p>
                        @if($ticket->user?->phone)
                            <p class="font-mono mt-0.5" style="color: var(--ad-muted);">{{ $ticket->user->phone }}</p>
                        @endif
                    </div>

                    <div class="pt-3 border-t" style="border-color: var(--ad-line);">
                        <form action="{{ route('admin.gyms.impersonate', $ticket->tenant_id) }}" method="POST">
                            @csrf
                            <button type="submit" class="ad-secondary w-full">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
                                <span>{{ __('Impersonate Gym Portal') }}</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</x-admin-layout>
