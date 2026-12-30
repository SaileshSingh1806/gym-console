<x-admin-layout header="Gyms and tenants">
    <style>
        .gdh-admin { --ad-gap:clamp(14px,1.25vw,22px); --ad-pad:clamp(16px,1.4vw,24px);
            --ad-surface:#fff; --ad-muted:#596371; --ad-text:#18181b; --ad-line:#e4e4e7; --ad-hover:#f7f8fa; font-family:inherit; font-size:14px; line-height:1.5; color:var(--ad-text); }
        .dark .gdh-admin { --ad-surface:#151618; --ad-muted:#b2b8c1; --ad-text:#f1f3f5; --ad-line:#34373c; --ad-hover:#1c1e21; }
        .gdh-admin .ad-panel { background:var(--ad-surface); border:1px solid var(--ad-line); border-radius:14px; color:var(--ad-text); overflow:hidden; }
        .gdh-admin .ad-metrics { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:clamp(10px,1vw,18px); }
        .gdh-admin .ad-metric-card { min-width:0; padding:18px var(--ad-pad); display:flex; flex-direction:column; border:1px solid var(--ad-line); border-top:2px solid #87919c; border-radius:14px; background:var(--ad-surface); color:var(--ad-text); }
        .gdh-admin .ad-metric-card:nth-child(1) { border-top-color:#87919c; }
        .gdh-admin .ad-metric-card:nth-child(2) { border-top-color:#34b88a; }
        .gdh-admin .ad-metric-card:nth-child(2) .ad-value { color:#16865d; }
        .dark .gdh-admin .ad-metric-card:nth-child(2) .ad-value { color:#34b88a; }
        .gdh-admin .ad-label { color:var(--ad-muted); font-size:13px; font-weight:500; }
        .gdh-admin .ad-value { font-size:clamp(24px,1.8vw,32px); font-weight:650; line-height:1.16; letter-spacing:-.035em; font-variant-numeric:tabular-nums; margin:6px 0; }
        .gdh-admin .ad-meta { font-size:13px; color:var(--ad-muted); }
        .gdh-admin .ad-heading h2 { font-size:clamp(21px,1.5vw,26px); font-weight:650; line-height:1.2; letter-spacing:-.035em; }
        .gdh-admin .ad-toolbar { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; }
        .gdh-admin .ad-input,.gdh-admin .ad-select { min-height:40px; border-radius:10px; border:1px solid var(--ad-line); background:var(--ad-surface); color:var(--ad-text); padding:8px 12px; font-size:13px; }
        .gdh-admin .ad-input:focus,.gdh-admin .ad-select:focus { outline:2px solid var(--theme-accent,#f59e0b); outline-offset:1px; }
        .gdh-admin .ad-primary,.gdh-admin .ad-secondary,.gdh-admin .ad-danger-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:36px; border-radius:10px; padding:7px 14px; white-space:nowrap; font-size:13px; font-weight:500; cursor:pointer; transition:background .15s ease,filter .15s ease; }
        .gdh-admin .ad-primary { background:var(--theme-accent,#f59e0b); color:#10151c; border:0; font-weight:600; }
        .gdh-admin .ad-primary:hover { filter:brightness(.94); }
        .gdh-admin .ad-secondary { border:1px solid var(--ad-line); color:var(--ad-text); background:var(--ad-surface); }
        .gdh-admin .ad-secondary:hover { background:var(--ad-hover); }
        .gdh-admin .ad-danger-btn { border:1px solid rgba(224,91,91,.35); color:#b42318; background:rgba(224,91,91,.08); }
        .dark .gdh-admin .ad-danger-btn { color:#fda4a4; background:rgba(224,91,91,.12); }
        .gdh-admin .ad-danger-btn:hover { background:#dc2626; color:#fff; border-color:#dc2626; }
        .gdh-admin .ad-panel table { width:100%; font-size:13px; font-variant-numeric:tabular-nums; border-collapse:collapse; }
        .gdh-admin .ad-panel thead { background:var(--ad-hover); color:var(--ad-muted); border-bottom:1px solid var(--ad-line); }
        .gdh-admin .ad-panel th { font-size:12px; font-weight:600; white-space:nowrap; padding:12px 14px; text-align:left; }
        .gdh-admin .ad-panel td { padding:14px; vertical-align:middle; border-bottom:1px solid var(--ad-line); }
        .gdh-admin .ad-panel tbody tr:last-child td { border-bottom:0; }
        .gdh-admin .ad-panel tbody tr:hover { background:var(--ad-hover); }
        .gdh-admin .ad-panel :is(th,td):first-child { padding-left:var(--ad-pad); }
        .gdh-admin .ad-panel :is(th,td):last-child { padding-right:var(--ad-pad); }
        .gdh-admin .ad-pill { display:inline-flex; align-items:center; gap:4px; border:1px solid var(--ad-line); border-radius:6px; padding:2px 8px; font-size:11px; color:var(--ad-muted); background:var(--ad-hover); }
        .gdh-admin .ad-status { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:500; color:var(--ad-muted); white-space:nowrap; }
        .gdh-admin .ad-status:before { content:''; width:6px; height:6px; border-radius:50%; background:currentColor; }
        .gdh-admin .ad-status.is-good { color:#24734d; } .dark .gdh-admin .ad-status.is-good { color:#8bcba8; }
        .gdh-admin .ad-status.is-warn { color:#b45309; } .dark .gdh-admin .ad-status.is-warn { color:#fcd34d; }
        .gdh-admin .ad-status.is-bad { color:#b42318; } .dark .gdh-admin .ad-status.is-bad { color:#fda4a4; }
        .gdh-admin .ad-avatar { width:38px; height:38px; border-radius:10px; border:1px solid var(--ad-line); background:var(--ad-hover); display:flex; align-items:center; justify-content:center; font-weight:650; font-size:13px; color:var(--ad-text); shrink:0; overflow:hidden; }
        .gdh-admin .ad-dialog { background:var(--ad-surface); border:1px solid var(--ad-line); border-radius:16px; color:var(--ad-text); }
        .gdh-admin .ad-dialog input:not([type=hidden]),.gdh-admin .ad-dialog select { min-height:40px; font-size:13px; border-radius:10px; border:1px solid var(--ad-line); background:var(--ad-hover); color:var(--ad-text); padding:8px 12px; width:100%; }
        @media(max-width:720px) { .gdh-admin .ad-metrics { grid-template-columns:minmax(0,1fr); } }
    </style>

    <div class="gdh-admin space-y-5" x-data="{ showNewModal: false, editGym: null, deleteGymModal: null, getTrialDate(days) { const d = new Date(); d.setDate(d.getDate() + days); return d.toISOString().split('T')[0]; } }">
        <!-- Page Heading -->
        <div class="ad-heading flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2>Gyms &amp; tenants</h2>
                <p class="ad-meta mt-1">Manage onboarded gym businesses, active plans, quotas, and owner access.</p>
            </div>
            <button type="button" @click="showNewModal = true" class="ad-primary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg>
                <span>Register gym</span>
            </button>
        </div>

        <!-- Overview Metrics -->
        <section class="ad-metrics" aria-label="Tenant metrics">
            <div class="ad-metric-card">
                <div class="ad-label">Total platform members</div>
                <div class="ad-value">{{ number_format($gymStats['totalPlatformMembersCount'] ?? 0) }}</div>
                <div class="ad-meta">Across all onboarded gyms</div>
            </div>
            <div class="ad-metric-card">
                <div class="ad-label">Contracted value</div>
                <div class="ad-value">₹{{ number_format($gymStats['totalPlatformRevenue'] ?? 0, 2) }}</div>
                <div class="ad-meta">Active recurring subscriptions</div>
            </div>
        </section>

        <!-- Search & Filters -->
        <form action="{{ route('admin.gyms') }}" method="GET" class="ad-toolbar">
            <div class="flex flex-wrap items-center gap-2.5 flex-1">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search gym name, slug, email, phone..." class="ad-input flex-1 min-w-[220px] max-w-md">
                <select name="status" class="ad-select cursor-pointer" onchange="this.form.submit()">
                    <option value="">All statuses</option>
                    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>Active</option>
                    <option value="TRIAL" {{ request('status') === 'TRIAL' ? 'selected' : '' }}>Trial</option>
                    <option value="SUSPENDED" {{ request('status') === 'SUSPENDED' ? 'selected' : '' }}>Suspended</option>
                    <option value="CANCELLED" {{ request('status') === 'CANCELLED' ? 'selected' : '' }}>Cancelled</option>
                </select>
                <select name="plan_id" class="ad-select cursor-pointer" onchange="this.form.submit()">
                    <option value="">All plans</option>
                    @foreach($plans as $p)
                        <option value="{{ $p->id }}" {{ request('plan_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="ad-secondary">Apply</button>
            </div>
        </form>

        <!-- Gyms Table -->
        <div class="ad-panel">
            <div class="overflow-x-auto ad-scroll" role="region" aria-label="Gyms and tenants" tabindex="0" style="--table-min:1060px">
                <table class="min-w-[820px]">
                    <thead>
                        <tr>
                            <th scope="col">Gym business</th>
                            <th scope="col">Owner &amp; contact</th>
                            <th scope="col">Plan &amp; usage</th>
                            <th scope="col">Status</th>
                            <th scope="col">Validity</th>
                            <th scope="col" style="text-align:right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($gyms as $gym)
                            @php
                                $ownerUser = $gym->users->where('role', 'gym_owner')->first() ?? $gym->users->first();
                                $sub = $gym->activeSubscription;
                                $plan = $sub?->plan;
                                $daysRemaining = $sub?->ends_at ? (int) now()->diffInDays($sub->ends_at, false) : null;
                                $planPrice = (float) ($sub?->billing_cycle === 'yearly' ? ($plan?->price_yearly ?? 0) : ($plan?->price_monthly ?? 0));
                                $statusClass = match($gym->status) {
                                    'ACTIVE' => 'is-good',
                                    'TRIAL' => 'is-warn',
                                    'SUSPENDED', 'CANCELLED' => 'is-bad',
                                    default => '',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="ad-avatar shrink-0">
                                            @if(!empty($gym->logo_url))
                                                <img src="{{ $gym->logo_url }}" alt="{{ $gym->name }}" class="w-full h-full object-contain p-1 bg-white">
                                            @else
                                                {{ strtoupper(substr($gym->name, 0, 2)) }}
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-semibold text-[14px] leading-snug">{{ $gym->name }}</div>
                                            <div class="flex flex-wrap items-center gap-1.5 mt-1 text-[11px] ad-meta">
                                                <span class="font-mono">/{{ $gym->slug }}</span>
                                                <span>&middot;</span>
                                                <span>{{ $gym->branches->count() }} branch</span>
                                                <span>&middot;</span>
                                                <span>{{ $gym->currency }} ({{ $gym->currency_symbol ?? '₹' }})</span>
                                                <span>&middot;</span>
                                                <span>Joined {{ $gym->created_at->format('d M Y') }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="font-medium">{{ $ownerUser?->name ?? 'Gym Owner' }}</div>
                                    <div class="ad-meta text-[12px] mt-0.5">{{ $gym->email }}</div>
                                    <div class="ad-meta text-[11px] font-mono">{{ $gym->phone ?? ($ownerUser?->phone ?? 'No phone') }}</div>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2 mb-1.5">
                                        <span class="font-semibold">{{ $plan?->name ?? 'Free Trial' }}</span>
                                        @if($planPrice > 0)
                                            <span class="ad-meta text-[12px] tabular-nums">{{ $gym->currency_symbol ?? '₹' }}{{ number_format($planPrice, 0) }}/{{ $sub?->billing_cycle === 'monthly' ? 'mo' : 'yr' }}</span>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="ad-pill">Members <strong style="color:var(--ad-text)">{{ $gym->members_count }}</strong>/{{ $plan && $plan->member_limit > 0 ? number_format($plan->member_limit) : '∞' }}</span>
                                        <span class="ad-pill">Branches <strong style="color:var(--ad-text)">{{ $gym->branches->count() }}</strong>/{{ $plan && $plan->branch_limit > 0 ? $plan->branch_limit : '∞' }}</span>
                                        <span class="ad-pill">Staff <strong style="color:var(--ad-text)">{{ $gym->users_count }}</strong>/{{ $plan && $plan->staff_limit > 0 ? $plan->staff_limit : '∞' }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="ad-status {{ $statusClass }}">{{ ucfirst(strtolower($gym->status)) }}</span>
                                </td>
                                <td>
                                    @if($sub && $sub->ends_at)
                                        <div class="font-medium">{{ $sub->ends_at->format('M d, Y') }}</div>
                                        <div class="text-[11px] mt-0.5 {{ $daysRemaining !== null && $daysRemaining < 15 ? 'text-rose-500 font-semibold' : 'ad-meta' }}">
                                            {{ $daysRemaining !== null ? max(0, $daysRemaining) . ' days remaining' : '' }}
                                        </div>
                                    @elseif($gym->trial_ends_at)
                                        <div class="font-medium">{{ $gym->trial_ends_at->format('M d, Y') }}</div>
                                        <div class="ad-meta text-[11px] mt-0.5">Trial period</div>
                                    @else
                                        <span class="ad-meta">No active cycle</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex items-center justify-end gap-2">
                                        <form action="{{ route('admin.gyms.impersonate', $gym->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" title="Login as Gym Owner" class="ad-secondary">Impersonate</button>
                                        </form>

                                        <button type="button" @click="editGym = {{ json_encode([
                                            'id' => $gym->id,
                                            'name' => $gym->name,
                                            'slug' => $gym->slug,
                                            'email' => $gym->email,
                                            'phone' => $gym->phone,
                                            'currency' => $gym->currency,
                                            'timezone' => $gym->timezone,
                                            'status' => $gym->status,
                                            'trial_ends_at' => $gym->trial_ends_at?->toDateString(),
                                            'plan_id' => $gym->activeSubscription?->plan_id,
                                            'billing_cycle' => $gym->activeSubscription?->billing_cycle ?? 'yearly',
                                        ]) }}" class="ad-secondary">
                                            Edit
                                        </button>

                                        <button type="button" @click="deleteGymModal = { id: {{ $gym->id }}, name: {{ Js::from($gym->name) }}, slug: {{ Js::from($gym->slug) }}, typedName: '' }" class="ad-danger-btn">
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-12 text-center ad-meta">
                                    <p class="font-semibold" style="color:var(--ad-text)">No gym businesses found</p>
                                    <p class="mt-1">Try adjusting your search criteria or register a new gym business.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($gyms->hasPages())
                <div class="px-5 py-3 border-t" style="border-color:var(--ad-line)">
                    {{ $gyms->links() }}
                </div>
            @endif
        </div>

        <!-- Edit Gym Modal -->
        <div x-show="editGym !== null" class="fixed inset-0 z-50 overflow-y-auto bg-black/65 backdrop-blur-sm flex items-center justify-center p-4" x-cloak>
            <div class="ad-dialog max-w-xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl" @click.away="editGym = null">
                <div class="flex justify-between items-center mb-4 pb-3 border-b" style="border-color:var(--ad-line)">
                    <h3 class="text-base font-semibold">Edit gym tenant</h3>
                    <button type="button" @click="editGym = null" class="ad-meta hover:opacity-80 cursor-pointer p-1">✕</button>
                </div>

                <template x-if="editGym !== null">
                    <form :action="'/admin/gyms/' + editGym.id" method="POST" class="space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-medium ad-meta mb-1">Gym Name *</label>
                                <input type="text" name="name" x-model="editGym.name" required>
                            </div>
                            <div>
                                <label class="block text-xs font-medium ad-meta mb-1">Slug (Identifier) *</label>
                                <input type="text" name="slug" x-model="editGym.slug" required>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-medium ad-meta mb-1">Email</label>
                                <input type="email" name="email" x-model="editGym.email">
                            </div>
                            <div>
                                <label class="block text-xs font-medium ad-meta mb-1">Phone</label>
                                <input type="text" name="phone" x-model="editGym.phone">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-medium ad-meta mb-1">Status</label>
                                <select name="status" x-model="editGym.status" class="cursor-pointer">
                                    <option value="TRIAL">TRIAL (Free Trial)</option>
                                    <option value="ACTIVE">ACTIVE (Paid Subscription)</option>
                                    <option value="PAST_DUE">PAST DUE</option>
                                    <option value="SUSPENDED">SUSPENDED</option>
                                    <option value="CANCELLED">CANCELLED</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium ad-meta mb-1">Assigned Plan</label>
                                <select name="plan_id" x-model="editGym.plan_id" required class="cursor-pointer">
                                    @foreach($plans as $p)
                                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium ad-meta mb-1">Billing Cycle</label>
                                <select name="billing_cycle" x-model="editGym.billing_cycle" class="cursor-pointer">
                                    <option value="yearly">Yearly (Annual)</option>
                                    <option value="monthly">Monthly</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium ad-meta mb-1">Currency</label>
                                <select name="currency" x-model="editGym.currency" class="cursor-pointer">
                                    <option value="INR">INR (₹) - Indian Rupee</option>
                                    <option value="USD">USD ($) - US Dollar</option>
                                    <option value="EUR">EUR (€) - Euro</option>
                                    <option value="GBP">GBP (£) - British Pound</option>
                                    <option value="AED">AED (د.إ) - UAE Dirham</option>
                                    <option value="CAD">CAD ($) - Canadian Dollar</option>
                                    <option value="AUD">AUD ($) - Australian Dollar</option>
                                    <option value="SGD">SGD ($) - Singapore Dollar</option>
                                    <option value="SAR">SAR (﷼) - Saudi Riyal</option>
                                </select>
                                <input type="hidden" name="timezone" x-model="editGym.timezone">
                            </div>
                        </div>

                        <div class="p-3.5 rounded-xl border space-y-2" style="border-color:var(--ad-line); background:var(--ad-hover)">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-medium">Custom Trial Expiry</span>
                                <span class="text-[11px] ad-meta">Overrides plan default</span>
                            </div>
                            <input type="date" name="trial_ends_at" x-model="editGym.trial_ends_at">
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row justify-end gap-2.5 pt-3 border-t" style="border-color:var(--ad-line)">
                            <button type="button" @click="editGym = null" class="ad-secondary">Cancel</button>
                            <button type="submit" class="ad-primary">Save changes</button>
                        </div>
                    </form>
                </template>
            </div>
        </div>

        <!-- Add New Gym Modal -->
        <div x-show="showNewModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/65 backdrop-blur-sm flex items-center justify-center p-4" x-cloak>
            <div class="ad-dialog max-w-xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl" @click.away="showNewModal = false">
                <div class="flex justify-between items-center mb-4 pb-3 border-b" style="border-color:var(--ad-line)">
                    <h3 class="text-base font-semibold">Register new gym tenant</h3>
                    <button type="button" @click="showNewModal = false" class="ad-meta hover:opacity-80 cursor-pointer p-1">✕</button>
                </div>

                <form action="{{ route('admin.gyms.store') }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Gym Name *</label>
                            <input type="text" name="gym_name" required placeholder="Olympus Gym">
                        </div>
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Primary Branch Name</label>
                            <input type="text" name="branch_name" placeholder="Central Branch">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Owner Name *</label>
                            <input type="text" name="owner_name" required placeholder="Alex Turner">
                        </div>
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Owner Email *</label>
                            <input type="email" name="email" required placeholder="alex@olympus.com">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Phone</label>
                            <input type="text" name="phone" placeholder="+91 98765 43210">
                        </div>
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Owner Password *</label>
                            <input type="password" name="password" required value="password">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Subscription Plan *</label>
                            <select name="plan_id" required class="cursor-pointer">
                                @foreach($plans as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Billing Cycle *</label>
                            <select name="billing_cycle" class="cursor-pointer">
                                <option value="yearly" selected>Yearly (Annual)</option>
                                <option value="monthly">Monthly</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Status</label>
                            <select name="status" class="cursor-pointer">
                                <option value="TRIAL">TRIAL (Free Trial)</option>
                                <option value="ACTIVE" selected>ACTIVE (Paid Activation)</option>
                                <option value="SUSPENDED">SUSPENDED</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1">Currency</label>
                            <select name="currency" class="cursor-pointer">
                                <option value="INR" selected>INR (₹) - Indian Rupee</option>
                                <option value="USD">USD ($) - US Dollar</option>
                                <option value="EUR">EUR (€) - Euro</option>
                                <option value="GBP">GBP (£) - British Pound</option>
                                <option value="AED">AED (د.إ) - UAE Dirham</option>
                                <option value="CAD">CAD ($) - Canadian Dollar</option>
                                <option value="AUD">AUD ($) - Australian Dollar</option>
                                <option value="SGD">SGD ($) - Singapore Dollar</option>
                                <option value="SAR">SAR (﷼) - Saudi Riyal</option>
                            </select>
                            <input type="hidden" name="timezone" value="Asia/Kolkata">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium ad-meta mb-1">Trial Ends At (Leave empty for default plan trial)</label>
                        <input type="date" name="trial_ends_at">
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row justify-end gap-2.5 pt-3 border-t" style="border-color:var(--ad-line)">
                        <button type="button" @click="showNewModal = false" class="ad-secondary">Cancel</button>
                        <button type="submit" class="ad-primary">Create gym tenant</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Delete Gym Confirmation Modal -->
        <div x-show="deleteGymModal !== null" class="fixed inset-0 z-50 overflow-y-auto bg-black/65 backdrop-blur-sm flex items-center justify-center p-4" x-cloak>
            <div class="ad-dialog max-w-md w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl" style="border-color:rgba(224,91,91,.4)" @click.away="deleteGymModal = null">
                <div class="mb-4 pb-3 border-b" style="border-color:var(--ad-line)">
                    <h3 class="text-base font-semibold">Permanently delete gym</h3>
                    <p class="text-xs text-rose-500 mt-0.5">Irreversible action &amp; complete data wipe</p>
                </div>

                <template x-if="deleteGymModal !== null">
                    <form :action="'/admin/gyms/' + deleteGymModal.id" method="POST" class="space-y-4">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="confirm_gym_name" :value="deleteGymModal.typedName">

                        <div class="p-3.5 rounded-xl border text-xs space-y-2" style="border-color:rgba(224,91,91,.3); background:rgba(224,91,91,.07)">
                            <p class="leading-relaxed">
                                You are about to permanently delete <strong x-text="deleteGymModal.name"></strong> and all associated records:
                            </p>
                            <ul class="list-disc list-inside text-[11px] ad-meta space-y-0.5">
                                <li>All enrolled members &amp; payment receipts</li>
                                <li>Attendance logs, biometric records &amp; access logs</li>
                                <li>Staff accounts, roles &amp; trainer assignments</li>
                                <li>Invoices, expenses, inventory &amp; equipment logs</li>
                            </ul>
                        </div>

                        <div>
                            <label class="block text-xs font-medium ad-meta mb-1.5">
                                Type <span class="font-mono font-semibold select-all" style="color:var(--ad-text)" x-text="deleteGymModal.name"></span> to confirm:
                            </label>
                            <input type="text" x-model="deleteGymModal.typedName" :placeholder="deleteGymModal.name" required autofocus>
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row items-center justify-end gap-2.5 pt-3 border-t" style="border-color:var(--ad-line)">
                            <button type="button" @click="deleteGymModal = null" class="ad-secondary">Cancel</button>
                            <button type="submit"
                                    :disabled="deleteGymModal.typedName.trim().toLowerCase() !== deleteGymModal.name.trim().toLowerCase() && deleteGymModal.typedName.trim().toLowerCase() !== deleteGymModal.slug.trim().toLowerCase()"
                                    class="ad-danger-btn disabled:opacity-40 disabled:cursor-not-allowed">
                                Permanently delete gym
                            </button>
                        </div>
                    </form>
                </template>
            </div>
        </div>
    </div>
</x-admin-layout>