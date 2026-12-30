@extends('layouts.admin')

@section('title', __('Subscription Plans'))

@section('content')
<div class="gdh-admin space-y-6" x-data="{ showNewPlanModal: false, showNewFeatureModal: false, editPlan: null }">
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
            padding: 8px 13px; font-size: 13px; font-weight: 500;
            transition: background-color 0.15s ease;
        }
        .gdh-admin .ad-secondary:hover { background: var(--ad-hover); }
        .gdh-admin .ad-danger-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: #dc2626;
            border: 1px solid rgba(220, 38, 38, 0.3); border-radius: 10px;
            padding: 8px 13px; font-size: 13px; font-weight: 500;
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
        }
        .gdh-admin .ad-status.is-good { background: rgba(16, 185, 129, 0.12); color: #047857; }
        .dark .gdh-admin .ad-status.is-good { color: #34d399; }
        .gdh-admin .ad-status.is-bad { background: rgba(239, 68, 68, 0.12); color: #b91c1c; }
        .dark .gdh-admin .ad-status.is-bad { color: #f87171; }
        .gdh-admin .ad-status.is-pop { background: rgba(245, 158, 11, 0.14); color: #b45309; }
        .dark .gdh-admin .ad-status.is-pop { color: #fbbf24; }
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
            <h1 class="text-xl font-semibold tracking-tight" style="color: var(--ad-text);">{{ __('Subscription Plans') }}</h1>
            <p class="text-sm mt-0.5" style="color: var(--ad-muted);">{{ __('Configure SaaS pricing tiers, resource limits, and feature entitlements.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <button type="button" @click="showNewFeatureModal = true" class="ad-secondary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16m8-8H4"/></svg>
                {{ __('Add Feature Code') }}
            </button>
            <button type="button" @click="showNewPlanModal = true" class="ad-primary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                {{ __('Create Plan') }}
            </button>
        </div>
    </div>

    <!-- Plans Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse($plans as $plan)
            <div class="ad-panel p-6 flex flex-col justify-between transition-colors"
                 style="{{ $plan->is_popular ? 'border-color: var(--ad-text);' : '' }}">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-base font-semibold truncate" style="color: var(--ad-text);">{{ $plan->name }}</h2>
                                @if($plan->is_popular)
                                    <span class="ad-status is-pop">{{ __('Popular') }}</span>
                                @endif
                            </div>
                            <p class="text-xs font-mono mt-0.5" style="color: var(--ad-muted);">/{{ $plan->slug }}</p>
                        </div>
                        <span class="ad-status {{ $plan->is_active ? 'is-good' : 'is-bad' }} shrink-0">
                            {{ $plan->is_active ? __('Active') : __('Inactive') }}
                        </span>
                    </div>

                    @if($plan->description)
                        <p class="text-xs mt-3 leading-relaxed" style="color: var(--ad-muted);">{{ $plan->description }}</p>
                    @endif

                    <!-- Pricing -->
                    <div class="mt-5 pb-5 border-b" style="border-color: var(--ad-line);">
                        <div class="flex items-baseline gap-1.5">
                            <span class="text-3xl font-semibold tracking-tight tabular-nums" style="color: var(--ad-text);">₹{{ number_format($plan->price_yearly, 0) }}</span>
                            <span class="text-xs" style="color: var(--ad-muted);">/ {{ __('year') }}</span>
                        </div>
                        <div class="flex items-center gap-2 mt-2 flex-wrap">
                            @if($plan->price_monthly > 0)
                                <span class="ad-pill tabular-nums">₹{{ number_format($plan->price_monthly, 0) }}/mo</span>
                            @endif
                            <span class="ad-pill tabular-nums">
                                {{ $plan->trial_days > 0 ? $plan->trial_days . ' ' . __('days trial') : __('No trial') }}
                            </span>
                        </div>
                    </div>

                    <!-- Resource Limits -->
                    <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-lg p-2.5 border" style="border-color: var(--ad-line);">
                            <div class="text-[11px]" style="color: var(--ad-muted);">{{ __('Members') }}</div>
                            <div class="text-sm font-semibold mt-0.5 tabular-nums" style="color: var(--ad-text);">
                                {{ $plan->member_limit == -1 ? '∞' : number_format($plan->member_limit) }}
                            </div>
                        </div>
                        <div class="rounded-lg p-2.5 border" style="border-color: var(--ad-line);">
                            <div class="text-[11px]" style="color: var(--ad-muted);">{{ __('Branches') }}</div>
                            <div class="text-sm font-semibold mt-0.5 tabular-nums" style="color: var(--ad-text);">
                                {{ $plan->branch_limit == -1 ? '∞' : number_format($plan->branch_limit) }}
                            </div>
                        </div>
                        <div class="rounded-lg p-2.5 border" style="border-color: var(--ad-line);">
                            <div class="text-[11px]" style="color: var(--ad-muted);">{{ __('Staff') }}</div>
                            <div class="text-sm font-semibold mt-0.5 tabular-nums" style="color: var(--ad-text);">
                                {{ $plan->staff_limit == -1 ? '∞' : number_format($plan->staff_limit) }}
                            </div>
                        </div>
                    </div>

                    <!-- Features -->
                    <div class="mt-5">
                        <div class="text-[11px] font-semibold uppercase tracking-wider mb-2.5" style="color: var(--ad-muted);">{{ __('Included Features') }}</div>
                        <ul class="space-y-1.5">
                            @forelse($plan->features as $feature)
                                <li class="flex items-center gap-2 text-xs" style="color: var(--ad-text);">
                                    <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                                    <span class="truncate">{{ $feature->name }}</span>
                                </li>
                            @empty
                                <li class="text-xs italic" style="color: var(--ad-muted);">{{ __('No features assigned') }}</li>
                            @endforelse
                        </ul>
                    </div>
                </div>

                <!-- Actions -->
                <div class="mt-6 pt-4 border-t flex items-center gap-2" style="border-color: var(--ad-line);">
                    <button type="button"
                        @click="editPlan = {{ json_encode([
                            'id' => $plan->id,
                            'name' => $plan->name,
                            'slug' => $plan->slug,
                            'description' => $plan->description,
                            'price_yearly' => $plan->price_yearly,
                            'trial_days' => $plan->trial_days,
                            'member_limit' => $plan->member_limit,
                            'branch_limit' => $plan->branch_limit,
                            'staff_limit' => $plan->staff_limit,
                            'is_active' => (bool)$plan->is_active,
                            'is_popular' => (bool)$plan->is_popular,
                            'features' => $plan->features->pluck('id')->toArray(),
                        ]) }}"
                        class="ad-secondary flex-1">
                        {{ __('Edit Plan') }}
                    </button>

                    <form action="{{ route('admin.plans.delete', $plan->id) }}" method="POST"
                          data-confirm="{{ __('Delete this plan?') }}"
                          data-confirm-text="{{ __('Gyms currently assigned to this plan may be affected.') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="ad-danger-btn" title="{{ __('Delete Plan') }}">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <div class="col-span-full ad-panel p-12 text-center">
                <p class="text-sm font-medium" style="color: var(--ad-text);">{{ __('No subscription plans configured yet') }}</p>
                <p class="text-xs mt-1" style="color: var(--ad-muted);">{{ __('Create your first plan to start onboarding gyms.') }}</p>
            </div>
        @endforelse
    </div>

    <!-- Edit Plan Modal -->
    <div x-show="editPlan" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="editPlan = null" class="ad-dialog w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Edit Subscription Plan') }}</h3>
                <button type="button" @click="editPlan = null" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <template x-if="editPlan">
                <form :action="'/admin/plans/' + editPlan.id" method="POST" class="mt-5 space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="ad-label">{{ __('Plan Name') }}</label>
                            <input type="text" name="name" x-model="editPlan.name" required class="ad-input">
                        </div>
                        <div>
                            <label class="ad-label">{{ __('Slug') }}</label>
                            <input type="text" name="slug" x-model="editPlan.slug" required class="ad-input font-mono">
                        </div>
                    </div>

                    <div>
                        <label class="ad-label">{{ __('Description') }}</label>
                        <textarea name="description" x-model="editPlan.description" rows="2" class="ad-input"></textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="ad-label">{{ __('Annual Price (₹)') }}</label>
                            <input type="number" step="0.01" name="price_yearly" x-model="editPlan.price_yearly" required class="ad-input tabular-nums">
                        </div>
                        <div>
                            <label class="ad-label">{{ __('Trial Days') }}</label>
                            <input type="number" name="trial_days" x-model="editPlan.trial_days" required class="ad-input tabular-nums">
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="ad-label">{{ __('Member Limit (-1 = ∞)') }}</label>
                            <input type="number" name="member_limit" x-model="editPlan.member_limit" required class="ad-input tabular-nums">
                        </div>
                        <div>
                            <label class="ad-label">{{ __('Branch Limit (-1 = ∞)') }}</label>
                            <input type="number" name="branch_limit" x-model="editPlan.branch_limit" required class="ad-input tabular-nums">
                        </div>
                        <div>
                            <label class="ad-label">{{ __('Staff Limit (-1 = ∞)') }}</label>
                            <input type="number" name="staff_limit" x-model="editPlan.staff_limit" required class="ad-input tabular-nums">
                        </div>
                    </div>

                    <div>
                        <label class="ad-label">{{ __('Included Features') }}</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto p-3 rounded-xl border" style="border-color: var(--ad-line);">
                            @foreach($features as $f)
                                <label class="flex items-center gap-2 text-xs cursor-pointer" style="color: var(--ad-text);">
                                    <input type="checkbox" name="features[]" value="{{ $f->id }}"
                                           :checked="editPlan && editPlan.features && editPlan.features.includes({{ $f->id }})"
                                           class="rounded border-zinc-400">
                                    <span>{{ $f->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex items-center gap-6 pt-1">
                        <label class="flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--ad-text);">
                            <input type="checkbox" name="is_active" value="1" x-model="editPlan.is_active" class="rounded border-zinc-400">
                            <span>{{ __('Active Plan') }}</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--ad-text);">
                            <input type="checkbox" name="is_popular" value="1" x-model="editPlan.is_popular" class="rounded border-zinc-400">
                            <span>{{ __('Mark as Popular') }}</span>
                        </label>
                    </div>

                    <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                        <button type="button" @click="editPlan = null" class="ad-secondary">{{ __('Cancel') }}</button>
                        <button type="submit" class="ad-primary">{{ __('Save Changes') }}</button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <!-- Create Plan Modal -->
    <div x-show="showNewPlanModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="showNewPlanModal = false" class="ad-dialog w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Create Subscription Plan') }}</h3>
                <button type="button" @click="showNewPlanModal = false" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form action="{{ route('admin.plans.store') }}" method="POST" class="mt-5 space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">{{ __('Plan Name') }}</label>
                        <input type="text" name="name" required placeholder="e.g. Pro & Enterprise" class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Slug') }}</label>
                        <input type="text" name="slug" required placeholder="e.g. pro-enterprise" class="ad-input font-mono">
                    </div>
                </div>

                <div>
                    <label class="ad-label">{{ __('Description') }}</label>
                    <textarea name="description" rows="2" placeholder="{{ __('Short summary of who this plan is for...') }}" class="ad-input"></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">{{ __('Annual Price (₹)') }}</label>
                        <input type="number" step="0.01" name="price_yearly" required placeholder="12000" class="ad-input tabular-nums">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Trial Days') }}</label>
                        <input type="number" name="trial_days" value="14" required class="ad-input tabular-nums">
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="ad-label">{{ __('Member Limit (-1 = ∞)') }}</label>
                        <input type="number" name="member_limit" value="-1" required class="ad-input tabular-nums">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Branch Limit (-1 = ∞)') }}</label>
                        <input type="number" name="branch_limit" value="1" required class="ad-input tabular-nums">
                    </div>
                    <div>
                        <label class="ad-label">{{ __('Staff Limit (-1 = ∞)') }}</label>
                        <input type="number" name="staff_limit" value="10" required class="ad-input tabular-nums">
                    </div>
                </div>

                <div>
                    <label class="ad-label">{{ __('Included Features') }}</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto p-3 rounded-xl border" style="border-color: var(--ad-line);">
                        @foreach($features as $f)
                            <label class="flex items-center gap-2 text-xs cursor-pointer" style="color: var(--ad-text);">
                                <input type="checkbox" name="features[]" value="{{ $f->id }}" checked class="rounded border-zinc-400">
                                <span>{{ $f->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="flex items-center gap-6 pt-1">
                    <label class="flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--ad-text);">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-zinc-400">
                        <span>{{ __('Active Plan') }}</span>
                    </label>
                    <label class="flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--ad-text);">
                        <input type="checkbox" name="is_popular" value="1" class="rounded border-zinc-400">
                        <span>{{ __('Mark as Popular') }}</span>
                    </label>
                </div>

                <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                    <button type="button" @click="showNewPlanModal = false" class="ad-secondary">{{ __('Cancel') }}</button>
                    <button type="submit" class="ad-primary">{{ __('Create Plan') }}</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Feature Code Modal -->
    <div x-show="showNewFeatureModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div @click.away="showNewFeatureModal = false" class="ad-dialog w-full max-w-md p-6">
            <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                <h3 class="text-base font-semibold" style="color: var(--ad-text);">{{ __('Add Feature Code') }}</h3>
                <button type="button" @click="showNewFeatureModal = false" class="p-1 rounded-lg hover:opacity-70" style="color: var(--ad-muted);">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form action="{{ route('admin.features.store') }}" method="POST" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label class="ad-label">{{ __('Feature Name') }}</label>
                    <input type="text" name="name" required placeholder="e.g. WhatsApp Automation" class="ad-input">
                </div>
                <div>
                    <label class="ad-label">{{ __('Feature Code') }}</label>
                    <input type="text" name="code" required placeholder="e.g. whatsapp_automation" class="ad-input font-mono">
                </div>
                <div>
                    <label class="ad-label">{{ __('Type') }}</label>
                    <select name="type" class="ad-input">
                        <option value="boolean">{{ __('Boolean (On / Off)') }}</option>
                        <option value="limit">{{ __('Limit (Numeric)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="ad-label">{{ __('Description') }}</label>
                    <textarea name="description" rows="2" class="ad-input"></textarea>
                </div>

                <div class="flex justify-end gap-2.5 pt-4 border-t" style="border-color: var(--ad-line);">
                    <button type="button" @click="showNewFeatureModal = false" class="ad-secondary">{{ __('Cancel') }}</button>
                    <button type="submit" class="ad-primary">{{ __('Add Feature') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
