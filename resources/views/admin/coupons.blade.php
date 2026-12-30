@extends('layouts.admin')

@section('title', __('Coupons and discounts'))

@section('content')
<div class="gdh-admin space-y-6" x-data="{
    showCreateModal: false,
    showEditModal: false,
    editCoupon: {
        id: null, code: '', name: '', description: '', discount_type: 'percentage',
        discount_value: '', plan_id: '', min_amount: '', max_discount_amount: '',
        usage_limit: '', starts_at: '', expires_at: '', is_active: true
    },
    openEdit(coupon) {
        this.editCoupon = {
            id: coupon.id,
            code: coupon.code || '',
            name: coupon.name || '',
            description: coupon.description || '',
            discount_type: coupon.discount_type || 'percentage',
            discount_value: coupon.discount_value ?? '',
            plan_id: coupon.plan_id ?? '',
            min_amount: coupon.min_amount ?? '',
            max_discount_amount: coupon.max_discount_amount ?? '',
            usage_limit: coupon.usage_limit ?? '',
            starts_at: coupon.starts_at ? String(coupon.starts_at).slice(0, 10) : '',
            expires_at: coupon.expires_at ? String(coupon.expires_at).slice(0, 10) : '',
            is_active: Boolean(coupon.is_active)
        };
        this.showEditModal = true;
    }
}">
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
            padding: 18px 20px;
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
        .gdh-admin .ad-danger-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: #dc2626;
            border: 1px solid rgba(220, 38, 38, 0.3); border-radius: 10px;
            padding: 7px 11px; font-size: 12px; font-weight: 500;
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
            border-radius: 999px; padding: 2px 9px; font-size: 11px; font-weight: 600;
            text-transform: uppercase; letter-spacing: 0.03em;
        }
        .gdh-admin .ad-status.is-good { background: rgba(16, 185, 129, 0.12); color: #047857; }
        .dark .gdh-admin .ad-status.is-good { color: #34d399; }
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
            <h1 class="text-xl font-semibold tracking-tight" style="color: var(--ad-text);">{{ __('Coupons & Discounts') }}</h1>
            <p class="text-sm mt-0.5" style="color: var(--ad-muted);">{{ __('Create promotional discount codes, usage caps, and plan-specific offers.') }}</p>
        </div>
        <button type="button" @click="showCreateModal = true" class="ad-primary self-start sm:self-auto">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            {{ __('Create Promo Coupon') }}
        </button>
    </div>

    <!-- 4 Stat Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="ad-metric-card">
            <div class="text-xs font-medium" style="color: var(--ad-muted);">{{ __('Total Coupons') }}</div>
            <div class="text-2xl font-semibold mt-1.5 tracking-tight tabular-nums" style="color: var(--ad-text);">{{ number_format($stats['total_coupons'] ?? 0) }}</div>
        </div>
        <div class="ad-metric-card">
            <div class="text-xs font-medium" style="color: var(--ad-muted);">{{ __('Active Coupons') }}</div>
            <div class="text-2xl font-semibold mt-1.5 tracking-tight tabular-nums text-emerald-600 dark:text-emerald-400">{{ number_format($stats['active_coupons'] ?? 0) }}</div>
        </div>
        <div class="ad-metric-card">
            <div class="text-xs font-medium" style="color: var(--ad-muted);">{{ __('Total Redemptions') }}</div>
            <div class="text-2xl font-semibold mt-1.5 tracking-tight tabular-nums" style="color: var(--ad-text);">{{ number_format($stats['total_used'] ?? 0) }}</div>
        </div>
        <div class="ad-metric-card">
            <div class="text-xs font-medium" style="color: var(--ad-muted);">{{ __('Total Discount Given') }}</div>
            <div class="text-2xl font-semibold mt-1.5 tracking-tight tabular-nums" style="color: var(--ad-text);">₹{{ number_format((float)($stats['total_discount_given'] ?? 0), 0) }}</div>
        </div>
    </div>

    <!-- Filter Bar -->
    <form action="{{ route('admin.coupons') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
        <div class="flex-1">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('Search by coupon code or name...') }}" class="ad-input">
        </div>
        <div class="w-full sm:w-44">
            <select name="status" class="ad-input">
                <option value="">{{ __('All Statuses') }}</option>
                <option value="active" @selected(request('status') === 'active')>{{ __('Active') }}</option>
                <option value="inactive" @selected(request('status') === 'inactive')>{{ __('Inactive') }}</option>
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="ad-secondary">{{ __('Filter') }}</button>
            @if(request('search') || request('status'))
                <a href="{{ route('admin.coupons') }}" class="ad-secondary">{{ __('Clear') }}</a>
            @endif
        </div>
    </form>

    <!-- Coupons Table -->
    <div class="ad-panel overflow-hidden">
        <div class="overflow-x-auto ad-scroll" role="region" aria-label="Coupons" tabindex="0" style="--table-min:850px">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b" style="border-color: var(--ad-line);">
                        <th scope="col" class="ad-th">{{ __('Code & Name') }}</th>
                        <th scope="col" class="ad-th">{{ __('Discount') }}</th>
                        <th scope="col" class="ad-th">{{ __('Scope & Rules') }}</th>
                        <th scope="col" class="ad-th">{{ __('Usage') }}</th>
                        <th scope="col" class="ad-th">{{ __('Validity') }}</th>
                        <th scope="col" class="ad-th">{{ __('Status') }}</th>
                        <th scope="col" class="ad-th text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y" style="border-color: var(--ad-line);">
                    @forelse($coupons as $coupon)
                        <tr class="ad-row transition-colors">
                            <td class="ad-td">
                                <div class="inline-flex items-center px-2.5 py-0.5 rounded-md font-mono text-xs font-semibold border" style="border-color: var(--ad-line); color: var(--ad-text);">
                                    {{ $coupon->code }}
                                </div>
                                <div class="text-sm font-medium mt-1" style="color: var(--ad-text);">{{ $coupon->name }}</div>
                                @if($coupon->description)
                                    <div class="text-xs mt-0.5 line-clamp-1" style="color: var(--ad-muted);">{{ $coupon->description }}</div>
                                @endif
                            </td>
                            <td class="ad-td">
                                <div class="text-sm font-semibold tabular-nums" style="color: var(--ad-text);">
                                    @if($coupon->discount_type === 'percentage')
                                        {{ rtrim(rtrim(number_format((float)$coupon->discount_value, 2), '0'), '.') }}% OFF
                                    @else
                                        ₹{{ number_format((float)$coupon->discount_value, 0) }} OFF
                                    @endif
                                </div>
                                @if($coupon->max_discount_amount)
                                    <div class="text-[11px] tabular-nums mt-0.5" style="color: var(--ad-muted);">{{ __('Max') }} ₹{{ number_format((float)$coupon->max_discount_amount, 0) }}</div>
                                @endif
                            </td>
                            <td class="ad-td">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="ad-pill">{{ $coupon->plan?->name ?? __('All Plans') }}</span>
                                    @if($coupon->min_amount)
                                        <span class="ad-pill tabular-nums">{{ __('Min') }} ₹{{ number_format((float)$coupon->min_amount, 0) }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="ad-td">
                                <div class="text-xs font-medium tabular-nums" style="color: var(--ad-text);">
                                    {{ number_format($coupon->used_count ?? 0) }} / {{ $coupon->usage_limit ? number_format($coupon->usage_limit) : '∞' }}
                                </div>
                            </td>
                            <td class="ad-td">
                                <div class="text-xs tabular-nums" style="color: var(--ad-text);">
                                    {{ $coupon->starts_at ? \Carbon\Carbon::parse($coupon->starts_at)->format('d M Y') : __('Immediate') }}
                                </div>
                                <div class="text-[11px] tabular-nums mt-0.5" style="color: var(--ad-muted);">
                                    {{ __('to') }} {{ $coupon->expires_at ? \Carbon\Carbon::parse($coupon->expires_at)->format('d M Y') : __('No expiry') }}
                                </div>
                            </td>
                            <td class="ad-td">
                                <form action="{{ route('admin.coupons.toggle', $coupon->id) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="ad-status {{ $coupon->is_active ? 'is-good' : 'is-bad' }} cursor-pointer" title="{{ __('Click to toggle status') }}">
                                        {{ $coupon->is_active ? __('Active') : __('Inactive') }}
                                    </button>
                                </form>
                            </td>
                            <td class="ad-td text-right">
                                <div class="inline-flex items-center gap-2">
                                    <button type="button" @click='openEdit(@json($coupon))' class="ad-secondary">
                                        {{ __('Edit') }}
                                    </button>
                                    <form action="{{ route('admin.coupons.delete', $coupon->id) }}" method="POST"
                                          data-confirm="{{ __('Delete this coupon?') }}"
                                          data-confirm-text="{{ __('This action cannot be undone.') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="ad-danger-btn" title="{{ __('Delete') }}">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-10 text-center text-sm" style="color: var(--ad-muted);">{{ __('No coupons found.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($coupons->hasPages())
            <div class="px-5 py-3.5 border-t" style="border-color: var(--ad-line);">
                {{ $coupons->links() }}
            </div>
        @endif
    </div>

    <!-- Create Coupon Modal -->
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="showCreateModal = false" class="ad-dialog w-full max-w-xl max-h-[90vh] overflow-y-auto p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Create Promo Coupon') }}</h3>
                <button type="button" @click="showCreateModal = false" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form action="{{ route('admin.coupons.store') }}" method="POST" class="mt-5 space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">{{ __('Coupon Code') }}</label>
                        <input type="text" name="code" required placeholder="LAUNCH25" class="ad-input font-mono uppercase">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Display Name') }}</label>
                        <input type="text" name="name" required placeholder="Launch Offer" class="ad-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">{{ __('Discount Type') }}</label>
                        <select name="discount_type" class="ad-input">
                            <option value="percentage">{{ __('Percentage (%)') }}</option>
                            <option value="fixed">{{ __('Fixed Amount (₹)') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Discount Value') }}</label>
                        <input type="number" step="0.01" name="discount_value" required placeholder="25" class="ad-input tabular-nums">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="ad-label">{{ __('Applicable Plan') }}</label>
                        <select name="plan_id" class="ad-input">
                            <option value="">{{ __('All Plans') }}</option>
                            @foreach($plans as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Min Order (₹)') }}</label>
                        <input type="number" step="0.01" name="min_amount" placeholder="0" class="ad-input tabular-nums">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Max Discount (₹)') }}</label>
                        <input type="number" step="0.01" name="max_discount_amount" placeholder="Optional" class="ad-input tabular-nums">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="ad-label">{{ __('Usage Limit') }}</label>
                        <input type="number" name="usage_limit" placeholder="Unlimited" class="ad-input tabular-nums">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Starts At') }}</label>
                        <input type="date" name="starts_at" class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Expires At') }}</label>
                        <input type="date" name="expires_at" class="ad-input">
                    </div>
                </div>

                <div>
                    <label class="ad-label">{{ __('Description') }}</label>
                    <textarea name="description" rows="2" class="ad-input"></textarea>
                </div>

                <label class="flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--ad-text);">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-zinc-400">
                    <span>{{ __('Active immediately') }}</span>
                </label>

                <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                    <button type="button" @click="showCreateModal = false" class="ad-secondary">{{ __('Cancel') }}</button>
                    <button type="submit" class="ad-primary">{{ __('Create Coupon') }}</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Coupon Modal -->
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="showEditModal = false" class="ad-dialog w-full max-w-xl max-h-[90vh] overflow-y-auto p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Edit Promo Coupon') }}</h3>
                <button type="button" @click="showEditModal = false" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form :action="'{{ url('admin/coupons') }}/' + editCoupon.id" method="POST" class="mt-5 space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">{{ __('Coupon Code') }}</label>
                        <input type="text" name="code" x-model="editCoupon.code" required class="ad-input font-mono uppercase">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Display Name') }}</label>
                        <input type="text" name="name" x-model="editCoupon.name" required class="ad-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">{{ __('Discount Type') }}</label>
                        <select name="discount_type" x-model="editCoupon.discount_type" class="ad-input">
                            <option value="percentage">{{ __('Percentage (%)') }}</option>
                            <option value="fixed">{{ __('Fixed Amount (₹)') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Discount Value') }}</label>
                        <input type="number" step="0.01" name="discount_value" x-model="editCoupon.discount_value" required class="ad-input tabular-nums">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="ad-label">{{ __('Applicable Plan') }}</label>
                        <select name="plan_id" x-model="editCoupon.plan_id" class="ad-input">
                            <option value="">{{ __('All Plans') }}</option>
                            @foreach($plans as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Min Order (₹)') }}</label>
                        <input type="number" step="0.01" name="min_amount" x-model="editCoupon.min_amount" class="ad-input tabular-nums">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Max Discount (₹)') }}</label>
                        <input type="number" step="0.01" name="max_discount_amount" x-model="editCoupon.max_discount_amount" class="ad-input tabular-nums">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="ad-label">{{ __('Usage Limit') }}</label>
                        <input type="number" name="usage_limit" x-model="editCoupon.usage_limit" class="ad-input tabular-nums">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Starts At') }}</label>
                        <input type="date" name="starts_at" x-model="editCoupon.starts_at" class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Expires At') }}</label>
                        <input type="date" name="expires_at" x-model="editCoupon.expires_at" class="ad-input">
                    </div>
                </div>

                <div>
                    <label class="ad-label">{{ __('Description') }}</label>
                    <textarea name="description" x-model="editCoupon.description" rows="2" class="ad-input"></textarea>
                </div>

                <label class="flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--ad-text);">
                    <input type="checkbox" name="is_active" value="1" x-model="editCoupon.is_active" class="rounded border-zinc-400">
                    <span>{{ __('Active') }}</span>
                </label>

                <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                    <button type="button" @click="showEditModal = false" class="ad-secondary">{{ __('Cancel') }}</button>
                    <button type="submit" class="ad-primary">{{ __('Save Changes') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
