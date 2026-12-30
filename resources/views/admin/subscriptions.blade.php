@extends('layouts.admin')

@section('title', __('Subscriptions & Invoices'))

@section('content')
<div class="gdh-admin space-y-6" x-data="{ showManualPayModal: false, editSub: null }">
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
            padding: 8px 14px; font-size: 13px; font-weight: 600;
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
        .gdh-admin .ad-pill {
            display: inline-flex; align-items: center; gap: 5px;
            border: 1px solid var(--ad-line); border-radius: 999px;
            padding: 2px 9px; font-size: 11px; font-weight: 500; color: var(--ad-muted);
        }
        .gdh-admin .ad-status {
            display: inline-flex; align-items: center; gap: 5px;
            border-radius: 999px; padding: 2px 9px; font-size: 11px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.03em;
        }
        .gdh-admin .ad-status.is-good { background: rgba(16, 185, 129, 0.12); color: #047857; }
        .dark .gdh-admin .ad-status.is-good { color: #34d399; }
        .gdh-admin .ad-status.is-warn { background: rgba(245, 158, 11, 0.14); color: #b45309; }
        .dark .gdh-admin .ad-status.is-warn { color: #fbbf24; }
        .gdh-admin .ad-status.is-bad { background: rgba(239, 68, 68, 0.12); color: #b91c1c; }
        .dark .gdh-admin .ad-status.is-bad { color: #f87171; }
        .gdh-admin .ad-th {
            padding: 12px 16px; text-align: left; font-size: 11px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.06em; color: var(--ad-muted);
        }
        .gdh-admin .ad-td { padding: 14px 16px; vertical-align: middle; }
        .gdh-admin .ad-row:hover { background: var(--ad-hover); }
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
        .gdh-admin .ad-dialog {
            background: var(--ad-surface); border: 1px solid var(--ad-line);
            border-radius: 16px; box-shadow: 0 24px 60px rgba(0, 0, 0, 0.25);
        }
    </style>

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight" style="color: var(--ad-text);">{{ __('Subscriptions & Invoices') }}</h1>
            <p class="text-sm mt-0.5" style="color: var(--ad-muted);">{{ __('Manage gym tenant subscriptions, billing cycles, and platform invoices.') }}</p>
        </div>
        <button type="button" @click="showManualPayModal = true" class="ad-primary self-start sm:self-auto">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            {{ __('Record Manual Payment') }}
        </button>
    </div>

    <!-- Section 1: Subscriptions -->
    <div class="ad-panel overflow-hidden">
        <div class="px-5 py-4 border-b flex items-center justify-between" style="border-color: var(--ad-line);">
            <div class="flex items-center gap-2.5">
                <h2 class="text-sm font-semibold" style="color: var(--ad-text);">{{ __('Subscription history') }}</h2>
                <span class="ad-pill tabular-nums">{{ $subscriptions->total() }}</span>
            </div>
        </div>

        <!-- Mobile Cards -->
        <div class="md:hidden divide-y" style="border-color: var(--ad-line);">
            @forelse($subscriptions as $sub)
                @php
                    $owner = $sub->tenant?->users?->firstWhere('role', 'gym_owner') ?? $sub->tenant?->users?->first();
                    $latestInvoice = $sub->invoices->first() ?? ($sub->tenant_id ? \App\Models\PlatformInvoice::where('tenant_id', $sub->tenant_id)->latest('invoice_date')->first() : null);
                    $daysLeft = $sub->ends_at
                        ? (int) now()->startOfDay()->diffInDays($sub->ends_at->startOfDay(), false)
                        : ($sub->trial_ends_at ? (int) now()->startOfDay()->diffInDays($sub->trial_ends_at->startOfDay(), false) : null);
                    $statusClass = match(strtoupper((string)$sub->status)) {
                        'ACTIVE' => 'is-good',
                        'TRIAL' => 'is-warn',
                        default => 'is-bad',
                    };
                @endphp
                <div class="p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-sm font-semibold" style="color: var(--ad-text);">{{ $sub->tenant?->name ?? 'Unknown Gym' }}</div>
                            <div class="text-xs mt-0.5" style="color: var(--ad-muted);">{{ $owner?->name ?? '—' }} · {{ $sub->tenant?->email ?? $owner?->email ?? '—' }}</div>
                        </div>
                        <span class="ad-status {{ $statusClass }}">{{ strtoupper($sub->status) }}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="ad-pill">{{ $sub->plan?->name ?? 'No Plan' }}</span>
                        <span class="ad-pill uppercase">{{ $sub->billing_cycle }}</span>
                        @if($sub->gateway_name)
                            <span class="ad-pill">{{ $sub->gateway_name }}</span>
                        @endif
                        @if($latestInvoice)
                            <span class="ad-pill font-mono">{{ $latestInvoice->invoice_number }}</span>
                        @endif
                    </div>
                    <div class="flex items-center justify-between pt-2 border-t text-xs" style="border-color: var(--ad-line);">
                        <span style="color: var(--ad-muted);">
                            @if($sub->ends_at)
                                {{ __('Ends') }} {{ $sub->ends_at->format('d M Y') }}
                                @if($daysLeft !== null) ({{ $daysLeft >= 0 ? $daysLeft . 'd left' : abs($daysLeft) . 'd ago' }}) @endif
                            @elseif($sub->trial_ends_at)
                                {{ __('Trial ends') }} {{ $sub->trial_ends_at->format('d M Y') }}
                            @else
                                {{ __('No expiry set') }}
                            @endif
                        </span>
                        <button type="button"
                            @click="editSub = {{ json_encode([
                                'id' => $sub->id,
                                'tenant_name' => $sub->tenant->name ?? '',
                                'plan_id' => $sub->plan_id,
                                'billing_cycle' => $sub->billing_cycle,
                                'status' => $sub->status,
                                'ends_at' => $sub->ends_at?->toDateString(),
                                'trial_ends_at' => $sub->trial_ends_at?->toDateString(),
                            ]) }}"
                            class="ad-secondary">
                            {{ __('Edit') }}
                        </button>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-sm" style="color: var(--ad-muted);">{{ __('No subscriptions found.') }}</div>
            @endforelse
        </div>

        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto ad-scroll" role="region" aria-label="Subscriptions" tabindex="0" style="--table-min:970px">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b" style="border-color: var(--ad-line);">
                        <th scope="col" class="ad-th">{{ __('Gym & Owner') }}</th>
                        <th scope="col" class="ad-th">{{ __('Plan & Limits') }}</th>
                        <th scope="col" class="ad-th">{{ __('Billing & Gateway') }}</th>
                        <th scope="col" class="ad-th">{{ __('Status') }}</th>
                        <th scope="col" class="ad-th">{{ __('Validity') }}</th>
                        <th scope="col" class="ad-th text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--ad-line);">
                    @forelse($subscriptions as $sub)
                        @php
                            $owner = $sub->tenant?->users?->firstWhere('role', 'gym_owner') ?? $sub->tenant?->users?->first();
                            $latestInvoice = $sub->invoices->first() ?? ($sub->tenant_id ? \App\Models\PlatformInvoice::where('tenant_id', $sub->tenant_id)->latest('invoice_date')->first() : null);
                            $daysLeft = $sub->ends_at
                                ? (int) now()->startOfDay()->diffInDays($sub->ends_at->startOfDay(), false)
                                : ($sub->trial_ends_at ? (int) now()->startOfDay()->diffInDays($sub->trial_ends_at->startOfDay(), false) : null);
                            $statusClass = match(strtoupper((string)$sub->status)) {
                                'ACTIVE' => 'is-good',
                                'TRIAL' => 'is-warn',
                                default => 'is-bad',
                            };
                        @endphp
                        <tr class="ad-row transition-colors">
                            <td class="ad-td">
                                <div class="text-sm font-semibold" style="color: var(--ad-text);">{{ $sub->tenant?->name ?? 'Unknown Gym' }}</div>
                                <div class="text-xs mt-0.5" style="color: var(--ad-muted);">
                                    {{ $owner?->name ?? '—' }} · {{ $sub->tenant?->email ?? $owner?->email ?? '—' }}
                                </div>
                                @if($sub->tenant?->phone)
                                    <div class="text-[11px] font-mono mt-0.5" style="color: var(--ad-muted);">{{ $sub->tenant->phone }}</div>
                                @endif
                            </td>
                            <td class="ad-td">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-semibold" style="color: var(--ad-text);">{{ $sub->plan?->name ?? 'No Plan' }}</span>
                                    @if($sub->plan?->is_popular)
                                        <span class="ad-pill">{{ __('Popular') }}</span>
                                    @endif
                                </div>
                                @if($sub->plan)
                                    <div class="text-[11px] mt-1 tabular-nums" style="color: var(--ad-muted);">
                                        ₹{{ number_format($sub->billing_cycle === 'yearly' ? $sub->plan->price_yearly : $sub->plan->price_monthly, 0) }}/{{ $sub->billing_cycle === 'yearly' ? 'yr' : 'mo' }}
                                        · {{ $sub->plan->member_limit == -1 ? '∞' : $sub->plan->member_limit }} {{ __('members') }}
                                    </div>
                                @endif
                            </td>
                            <td class="ad-td">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="ad-pill uppercase">{{ $sub->billing_cycle }}</span>
                                    @if($sub->gateway_name)
                                        <span class="ad-pill">{{ $sub->gateway_name }}</span>
                                    @endif
                                </div>
                                @if($latestInvoice)
                                    <div class="text-[11px] font-mono mt-1" style="color: var(--ad-muted);">{{ $latestInvoice->invoice_number }}</div>
                                @endif
                            </td>
                            <td class="ad-td">
                                <span class="ad-status {{ $statusClass }}">{{ strtoupper($sub->status) }}</span>
                            </td>
                            <td class="ad-td">
                                @if($sub->ends_at)
                                    <div class="text-xs font-medium tabular-nums" style="color: var(--ad-text);">{{ $sub->ends_at->format('d M Y') }}</div>
                                    @if($daysLeft !== null)
                                        <div class="text-[11px] tabular-nums" style="color: {{ $daysLeft < 0 ? '#ef4444' : 'var(--ad-muted)' }};">
                                            {{ $daysLeft >= 0 ? $daysLeft . ' ' . __('days remaining') : abs($daysLeft) . ' ' . __('days expired') }}
                                        </div>
                                    @endif
                                @elseif($sub->trial_ends_at)
                                    <div class="text-xs font-medium tabular-nums" style="color: var(--ad-text);">{{ $sub->trial_ends_at->format('d M Y') }}</div>
                                    <div class="text-[11px]" style="color: var(--ad-muted);">{{ __('Trial end') }}</div>
                                @else
                                    <span class="text-xs" style="color: var(--ad-muted);">—</span>
                                @endif
                            </td>
                            <td class="ad-td text-right">
                                <button type="button"
                                    @click="editSub = {{ json_encode([
                                        'id' => $sub->id,
                                        'tenant_name' => $sub->tenant->name ?? '',
                                        'plan_id' => $sub->plan_id,
                                        'billing_cycle' => $sub->billing_cycle,
                                        'status' => $sub->status,
                                        'ends_at' => $sub->ends_at?->toDateString(),
                                        'trial_ends_at' => $sub->trial_ends_at?->toDateString(),
                                    ]) }}"
                                    class="ad-secondary">
                                    {{ __('Edit') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-10 text-center text-sm" style="color: var(--ad-muted);">{{ __('No subscriptions found.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($subscriptions->hasPages())
            <div class="px-5 py-3.5 border-t" style="border-color: var(--ad-line);">
                {{ $subscriptions->links() }}
            </div>
        @endif
    </div>

    <!-- Section 2: Invoices -->
    <div class="ad-panel overflow-hidden">
        <div class="px-5 py-4 border-b flex items-center justify-between" style="border-color: var(--ad-line);">
            <div class="flex items-center gap-2.5">
                <h2 class="text-sm font-semibold" style="color: var(--ad-text);">{{ __('Platform Invoices') }}</h2>
                <span class="ad-pill tabular-nums">{{ $invoices->total() }}</span>
            </div>
        </div>

        <!-- Mobile Cards -->
        <div class="md:hidden divide-y" style="border-color: var(--ad-line);">
            @forelse($invoices as $inv)
                @php
                    $invOwner = $inv->tenant?->users?->firstWhere('role', 'gym_owner') ?? $inv->tenant?->users?->first();
                    $invStatusClass = match(strtoupper((string)$inv->status)) {
                        'PAID' => 'is-good',
                        'PENDING' => 'is-warn',
                        default => 'is-bad',
                    };
                @endphp
                <div class="p-4 space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-xs font-mono font-semibold" style="color: var(--ad-text);">{{ $inv->invoice_number }}</div>
                            <div class="text-sm font-medium mt-0.5" style="color: var(--ad-text);">{{ $inv->tenant?->name ?? '—' }}</div>
                            <div class="text-xs" style="color: var(--ad-muted);">{{ $invOwner?->name ?? '—' }}</div>
                        </div>
                        <div class="text-right">
                            <div class="text-sm font-semibold tabular-nums" style="color: var(--ad-text);">{{ $inv->currency ?? 'INR' }} {{ number_format((float)$inv->total, 2) }}</div>
                            <span class="ad-status {{ $invStatusClass }} mt-1">{{ strtoupper($inv->status) }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-[11px]" style="color: var(--ad-muted);">
                        <span>{{ $inv->subscription?->plan?->name ?? '—' }}</span>
                        @if($inv->invoice_date)
                            <span>· {{ \Carbon\Carbon::parse($inv->invoice_date)->format('d M Y') }}</span>
                        @endif
                        <span>· {{ $inv->payment?->gateway ?? $inv->subscription?->gateway_name ?? 'Manual' }}</span>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-sm" style="color: var(--ad-muted);">{{ __('No invoices recorded yet.') }}</div>
            @endforelse
        </div>

        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto ad-scroll" role="region" aria-label="Invoices" tabindex="0" style="--table-min:970px">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b" style="border-color: var(--ad-line);">
                        <th scope="col" class="ad-th">{{ __('Invoice #') }}</th>
                        <th scope="col" class="ad-th">{{ __('Gym & Owner') }}</th>
                        <th scope="col" class="ad-th">{{ __('Plan & Cycle') }}</th>
                        <th scope="col" class="ad-th">{{ __('Gateway / Ref') }}</th>
                        <th scope="col" class="ad-th">{{ __('Dates') }}</th>
                        <th scope="col" class="ad-th text-right">{{ __('Amount & Status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--ad-line);">
                    @forelse($invoices as $inv)
                        @php
                            $invOwner = $inv->tenant?->users?->firstWhere('role', 'gym_owner') ?? $inv->tenant?->users?->first();
                            $gateway = $inv->payment?->gateway ?? $inv->subscription?->gateway_name ?? 'Manual';
                            $gatewayRef = $inv->payment?->gateway_payment_id ?? $inv->subscription?->gateway_subscription_id;
                            $invStatusClass = match(strtoupper((string)$inv->status)) {
                                'PAID' => 'is-good',
                                'PENDING' => 'is-warn',
                                default => 'is-bad',
                            };
                        @endphp
                        <tr class="ad-row transition-colors">
                            <td class="ad-td">
                                <span class="text-xs font-mono font-semibold" style="color: var(--ad-text);">{{ $inv->invoice_number }}</span>
                            </td>
                            <td class="ad-td">
                                <div class="text-sm font-medium" style="color: var(--ad-text);">{{ $inv->tenant?->name ?? '—' }}</div>
                                <div class="text-xs" style="color: var(--ad-muted);">{{ $invOwner?->name ?? '—' }}</div>
                            </td>
                            <td class="ad-td">
                                <div class="text-xs font-medium" style="color: var(--ad-text);">{{ $inv->subscription?->plan?->name ?? '—' }}</div>
                                @if($inv->subscription?->billing_cycle)
                                    <span class="ad-pill uppercase mt-1">{{ $inv->subscription->billing_cycle }}</span>
                                @endif
                            </td>
                            <td class="ad-td">
                                <div class="text-xs font-medium" style="color: var(--ad-text);">{{ ucfirst($gateway) }}</div>
                                @if($gatewayRef)
                                    <div class="text-[11px] font-mono mt-0.5" style="color: var(--ad-muted);">{{ $gatewayRef }}</div>
                                @endif
                            </td>
                            <td class="ad-td">
                                <div class="text-xs tabular-nums" style="color: var(--ad-text);">
                                    {{ $inv->invoice_date ? \Carbon\Carbon::parse($inv->invoice_date)->format('d M Y') : '—' }}
                                </div>
                                @if($inv->paid_at)
                                    <div class="text-[11px] tabular-nums" style="color: var(--ad-muted);">
                                        {{ __('Paid') }} {{ \Carbon\Carbon::parse($inv->paid_at)->format('d M Y') }}
                                    </div>
                                @endif
                            </td>
                            <td class="ad-td text-right">
                                <div class="text-sm font-semibold tabular-nums" style="color: var(--ad-text);">
                                    {{ $inv->currency ?? 'INR' }} {{ number_format((float)$inv->total, 2) }}
                                </div>
                                <span class="ad-status {{ $invStatusClass }} mt-1">{{ strtoupper($inv->status) }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-10 text-center text-sm" style="color: var(--ad-muted);">{{ __('No invoices recorded yet.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($invoices->hasPages())
            <div class="px-5 py-3.5 border-t" style="border-color: var(--ad-line);">
                {{ $invoices->links() }}
            </div>
        @endif
    </div>

    <!-- Edit Subscription Modal -->
    <div x-show="editSub" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="editSub = null" class="ad-dialog w-full max-w-md p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <div>
                    <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Edit Subscription') }}</h3>
                    <p class="text-xs mt-0.5" style="color: var(--ad-muted);" x-text="editSub?.tenant_name"></p>
                </div>
                <button type="button" @click="editSub = null" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <template x-if="editSub">
                <form :action="'/admin/subscriptions/' + editSub.id" method="POST" class="mt-5 space-y-4">
                    @csrf
                    <div>
                        <label class="ad-label">{{ __('Status') }}</label>
                        <select name="status" x-model="editSub.status" class="ad-input">
                            <option value="active">ACTIVE</option>
                            <option value="trial">TRIAL</option>
                            <option value="past_due">PAST DUE</option>
                            <option value="cancelled">CANCELLED</option>
                            <option value="expired">EXPIRED</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Plan') }}</label>
                        <select name="plan_id" x-model="editSub.plan_id" class="ad-input">
                            @foreach($plans as $p)
                                <option value="{{ $p->id }}">{{ $p->name }} (₹{{ number_format($p->price_yearly, 0) }}/yr)</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Billing Cycle') }}</label>
                        <select name="billing_cycle" x-model="editSub.billing_cycle" class="ad-input">
                            <option value="monthly">{{ __('Monthly') }}</option>
                            <option value="yearly">{{ __('Yearly') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Ends At') }}</label>
                        <input type="date" name="ends_at" x-model="editSub.ends_at" class="ad-input">
                    </div>

                    <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                        <button type="button" @click="editSub = null" class="ad-secondary">{{ __('Cancel') }}</button>
                        <button type="submit" class="ad-primary">{{ __('Save Changes') }}</button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <!-- Record Offline Payment Modal -->
    <div x-show="showManualPayModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="showManualPayModal = false" class="ad-dialog w-full max-w-md p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Record Offline Payment') }}</h3>
                <button type="button" @click="showManualPayModal = false" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form action="{{ route('admin.subscriptions.manual-payment') }}" method="POST" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label class="ad-label">{{ __('Select Gym') }}</label>
                    <select name="tenant_id" required class="ad-input">
                        <option value="">{{ __('Choose a gym...') }}</option>
                        @foreach($gyms as $g)
                            <option value="{{ $g->id }}">{{ $g->name }} ({{ $g->slug }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="ad-label">{{ __('Subscription Plan') }}</label>
                    <select name="plan_id" required class="ad-input">
                        @foreach($plans as $p)
                            <option value="{{ $p->id }}">{{ $p->name }} — ₹{{ number_format($p->price_yearly, 0) }}/yr</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="ad-label">{{ __('Amount (₹)') }}</label>
                        <input type="number" step="0.01" name="amount" required placeholder="12000" class="ad-input tabular-nums">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Billing Cycle') }}</label>
                        <select name="billing_cycle" class="ad-input">
                            <option value="yearly">{{ __('Yearly') }}</option>
                            <option value="monthly">{{ __('Monthly') }}</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="ad-label">{{ __('Payment Method') }}</label>
                    <select name="payment_method" class="ad-input">
                        <option value="upi">{{ __('UPI') }}</option>
                        <option value="bank_transfer">{{ __('Bank Transfer / NEFT') }}</option>
                        <option value="cash">{{ __('Cash') }}</option>
                        <option value="cheque">{{ __('Cheque') }}</option>
                    </select>
                </div>
                <div>
                    <label class="ad-label">{{ __('Notes / Reference ID') }}</label>
                    <textarea name="notes" rows="2" placeholder="{{ __('Transaction ID or remarks...') }}" class="ad-input"></textarea>
                </div>

                <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                    <button type="button" @click="showManualPayModal = false" class="ad-secondary">{{ __('Cancel') }}</button>
                    <button type="submit" class="ad-primary">{{ __('Record & Activate') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
