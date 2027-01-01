<x-app-layout header="Settings">
    @php
        $tenantSettings = $tenant->settings ?? [];
        $activeTab = session('active_tab', request('tab', 'business_info'));
        $gymLogo = $tenant->logo_url;
        $operatingHours = $tenantSettings['operating_hours'] ?? [
            'monday' => ['is_open' => true, 'open' => '06:00', 'close' => '22:00'],
            'tuesday' => ['is_open' => true, 'open' => '06:00', 'close' => '22:00'],
            'wednesday' => ['is_open' => true, 'open' => '06:00', 'close' => '22:00'],
            'thursday' => ['is_open' => true, 'open' => '06:00', 'close' => '22:00'],
            'friday' => ['is_open' => true, 'open' => '06:00', 'close' => '22:00'],
            'saturday' => ['is_open' => true, 'open' => '06:00', 'close' => '22:00'],
            'sunday' => ['is_open' => false, 'open' => '07:00', 'close' => '13:00'],
        ];
        $currentYearShort = now()->format('y');
        $memberCount = $tenant->members()->count() + 1;
        $branchQuota = $branchQuota ?? app(\App\Services\FeatureGateService::class)->checkQuota($tenant, 'branches');
    @endphp

    <div x-data="{
        tab: '{{ $activeTab }}',
        logoPreview: '{{ $gymLogo ?? '' }}',
        idFormat: '{{ $tenant->member_id_format ?? 'coded' }}',
        idPrefix: '{{ $tenant->member_id_prefix ?? 'GYM' }}',
        idPadding: {{ (int) ($tenant->member_id_padding ?? 4) }},
        yearShort: '{{ $currentYearShort }}',
        memberSeq: '{{ str_pad($memberCount, (int) ($tenant->member_id_padding ?? 4), '0', STR_PAD_LEFT) }}',
        showAddBranchModal: false,
        showEditBranchModal: false,
        showAddDeviceModal: false,
        copiedEndpoint: false,
        copiedToken: null,
        editBranchData: { id: '', name: '', code: '', phone: '', email: '', address: '', city: '', state: '', postal_code: '', status: 'ACTIVE', is_main: false },
        openEditBranch(b) {
            this.editBranchData = { ...b, is_main: Boolean(b.is_main) };
            this.showEditBranchModal = true;
        },
        copyText(text, key) {
            navigator.clipboard.writeText(text);
            if (key === 'endpoint') {
                this.copiedEndpoint = true;
                setTimeout(() => this.copiedEndpoint = false, 2000);
            } else {
                this.copiedToken = key;
                setTimeout(() => this.copiedToken = null, 2000);
            }
        },
        get formattedSeq() {
            let num = {{ $memberCount }};
            return String(num).padStart(this.idPadding, '0');
        },
        get fullPreview() {
            if (this.idFormat === 'numeric') {
                return String(1000 + {{ $memberCount }});
            }
            let p = (this.idPrefix || 'GYM').toUpperCase().trim();
            return p + this.formattedSeq;
        },
        previewImage(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    this.logoPreview = e.target.result;
                };
                reader.readAsDataURL(file);
            }
        }
    }" class="space-y-6 w-full">

        <!-- ==================== TOP HORIZONTAL NAVIGATION TABS ==================== -->
        <style>
            .no-scrollbar::-webkit-scrollbar {
                display: none !important;
                width: 0 !important;
                height: 0 !important;
            }
            .no-scrollbar {
                -ms-overflow-style: none !important;
                scrollbar-width: none !important;
            }
        </style>
        <div class="flex items-center gap-2 pb-1 border-b border-line dark:border-line">
            <button type="button"
                    @click="$refs.settingsTabs.scrollBy({ left: -240, behavior: 'smooth' })"
                    title="Scroll tabs left"
                    class="shrink-0 w-8 h-9 rounded-xl bg-raised border border-line text-fg-muted hover:text-fg flex items-center justify-center cursor-pointer transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </button>
            <div x-ref="settingsTabs"
                 @wheel.prevent="$el.scrollLeft += $event.deltaY * 1.5"
                 class="flex-1 min-w-0 flex items-center gap-2 overflow-x-auto no-scrollbar flex-nowrap text-xs font-semibold"
                 style="scrollbar-width: none !important; -ms-overflow-style: none !important;">
            <!-- 1. Business Info -->
            <button type="button" @click="tab = 'business_info'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'business_info' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span>Business Info</span>
            </button>

            <!-- 2. Operating Hours -->
            <button type="button" @click="tab = 'operating_hours'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'operating_hours' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Operating Hours</span>
            </button>

            <!-- 3. General & GST -->
            <button type="button" @click="tab = 'general_gst'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'general_gst' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>General &amp; GST</span>
            </button>

            <!-- 4. Member App -->
            <button type="button" @click="tab = 'member_app'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'member_app' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/></svg>
                <span>Member App</span>
            </button>

            <!-- 5. Member ID -->
            <button type="button" @click="tab = 'member_id'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'member_id' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                <span>Member ID</span>
            </button>

            <!-- 6. Branches & Locations -->
            <button type="button" @click="tab = 'branches'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'branches' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>Branches &amp; Locations</span>
                <span class="px-1.5 py-0.5 rounded-full bg-raised dark:bg-raised text-xs text-fg-muted dark:text-fg-muted font-mono">{{ $branches->count() }}/{{ $branchQuota['limit'] == -1 ? '∞' : $branchQuota['limit'] }}</span>
            </button>

            <!-- 7. Biometric & IoT Devices -->
            <button type="button" @click="tab = 'devices'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'devices' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"/></svg>
                <span>Biometric &amp; IoT Devices</span>
                <span class="px-1.5 py-0.5 rounded-full bg-raised dark:bg-raised text-xs text-fg-muted dark:text-fg-muted font-mono">{{ $devices->count() }}</span>
            </button>

            <!-- 8. Email & SMTP Settings -->
            <button type="button" @click="tab = 'email_smtp'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'email_smtp' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                <span>Email &amp; SMTP</span>
                @if(!empty($tenantSettings['smtp']['enabled']))
                    <span class="px-1.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 text-xs font-semibold">ACTIVE</span>
                @endif
            </button>

            @if(auth()->user()->isGymOwner())
            <button type="button" @click="tab = 'welcome_kit'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'welcome_kit' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Welcome Kit</span>
            </button>
            @endif
            <!-- 9. Invoice & Receipt Template -->
            <button type="button" @click="tab = 'invoice_settings'; $el.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });"
                    :class="tab === 'invoice_settings' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/25' : 'bg-white dark:bg-slate-900/80 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800'"
                    class="px-4 py-2.5 rounded-xl flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Invoice &amp; Print Template</span>
            </button>
            </div>
            <button type="button"
                    @click="$refs.settingsTabs.scrollBy({ left: 240, behavior: 'smooth' })"
                    title="Scroll tabs right"
                    class="shrink-0 w-8 h-9 rounded-xl bg-raised border border-line text-fg-muted hover:text-fg flex items-center justify-center cursor-pointer transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 1: BUSINESS INFO -->
        <!-- ========================================================================= -->
        @if(auth()->user()->isGymOwner())
            @include('app.settings.welcome-kit')
            @endif
            <div x-show="tab === 'business_info'" x-cloak class="space-y-6">
            <form action="{{ route('app.settings.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                @csrf
                <input type="hidden" name="active_tab" value="business_info">

                <!-- Business Details Card -->
                <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-5">
                    <div class="flex items-center gap-2.5 border-b border-line dark:border-line pb-3.5">
                        <div class="w-8 h-8 rounded-xl bg-indigo-500/10 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        </div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white">Business Details</h3>
                    </div>

                    <!-- 3 Grid: Gym Name, Email, Phone -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Gym Name *</label>
                            <input type="text" name="name" value="{{ old('name', $tenant->name) }}" required
                                   placeholder="e.g. PowerFit Gym"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none transition-colors">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Email Address</label>
                            <input type="email" name="email" value="{{ old('email', $tenant->email) }}"
                                   placeholder="info@powerfitgym.com"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none transition-colors">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Phone Number</label>
                            <input type="text" name="phone" value="{{ old('phone', $tenant->phone) }}"
                                   placeholder="080 6940 9814"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none transition-colors">
                        </div>
                    </div>

                    <!-- Address -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Address</label>
                        <textarea name="address" rows="2"
                                  placeholder="123 Fitness Street, Health City"
                                  class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none transition-colors font-mono">{{ old('address', $tenant->settings['address'] ?? $tenant->mainBranch?->address ?? $tenant->address) }}</textarea>
                    </div>

                    <!-- Business Logo Upload Section -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted">Business Logo</label>
                        
                        <div class="p-4 rounded-xl bg-raised dark:bg-slate-950/80 border border-line dark:border-line flex flex-col sm:flex-row items-center justify-between gap-4">
                            <div class="flex items-center gap-4">
                                <!-- Logo Thumbnail Box -->
                                <div class="w-16 h-16 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line flex items-center justify-center p-1.5 overflow-hidden shrink-0">
                                    <template x-if="logoPreview">
                                        <img :src="logoPreview" alt="Business Logo" class="max-w-full max-h-full object-contain rounded-lg">
                                    </template>
                                    <template x-if="!logoPreview">
                                        <div class="text-2xl text-fg-muted dark:text-fg-muted">🏢</div>
                                    </template>
                                </div>

                                <div>
                                    <h4 class="text-xs font-semibold text-fg dark:text-white">Upload new business logo</h4>
                                    <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Supports PNG, JPG, or JPEG. Max size 2MB.</p>
                                    <p class="text-xs text-indigo-600 dark:text-indigo-400 mt-0.5">This logo is displayed on your sidebar, reports, invoices, and receipts.</p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <input type="file" id="logo_file_input" name="logo" accept="image/png, image/jpeg, image/jpg, image/webp" @change="previewImage($event)" class="hidden">
                                <button type="button" onclick="document.getElementById('logo_file_input').click()" class="px-4 py-2 rounded-xl bg-surface hover:bg-raised text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg dark:hover:text-fg text-xs font-semibold flex items-center gap-1.5 dark:border-line transition-all cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    <span>Select Image</span>
                                </button>
                            </div>
                            @error('logo')
                                <p class="text-rose-500 font-semibold text-xs mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="flex items-center justify-end pt-2 border-t border-line dark:border-line">
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all cursor-pointer ops-primary">
                            Save Business Details
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 2: OPERATING HOURS -->
        <!-- ========================================================================= -->
        <div x-show="tab === 'operating_hours'" x-cloak class="space-y-6">
            <form action="{{ route('app.settings.update') }}" method="POST" class="space-y-6">
                @csrf
                <input type="hidden" name="active_tab" value="operating_hours">

                <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-5">
                    <div class="flex items-center gap-2.5 border-b border-line dark:border-line pb-3.5">
                        <div class="w-8 h-8 rounded-xl bg-indigo-500/10 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-fg dark:text-white">Operating Hours &amp; Schedule</h3>
                            <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Configure weekly opening and closing schedules for your facility</p>
                        </div>
                    </div>

                    <div class="divide-y divide-line dark:divide-line text-xs">
                        @foreach(['monday' => 'Monday', 'tuesday' => 'Tuesday', 'wednesday' => 'Wednesday', 'thursday' => 'Thursday', 'friday' => 'Friday', 'saturday' => 'Saturday', 'sunday' => 'Sunday'] as $key => $dayName)
                            @php
                                $dayConfig = $operatingHours[$key] ?? ['is_open' => true, 'open' => '06:00', 'close' => '22:00'];
                            @endphp
                            <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="flex items-center gap-3 w-40">
                                    <input type="checkbox" name="operating_hours[{{ $key }}][is_open]" value="1" {{ !empty($dayConfig['is_open']) ? 'checked' : '' }} class="w-4 h-4 rounded text-indigo-600 focus:ring-0 focus:outline-none bg-raised dark:bg-surface border-line dark:border-line">
                                    <span class="font-semibold text-fg dark:text-white">{{ $dayName }}</span>
                                </div>

                                <div class="flex items-center gap-3">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-fg-muted dark:text-fg-muted text-xs">Opens:</span>
                                        <input type="time" name="operating_hours[{{ $key }}][open]" value="{{ $dayConfig['open'] ?? '06:00' }}" class="px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                    </div>
                                    <span class="text-fg-muted dark:text-fg-muted">&mdash;</span>
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-fg-muted dark:text-fg-muted text-xs">Closes:</span>
                                        <input type="time" name="operating_hours[{{ $key }}][close]" value="{{ $dayConfig['close'] ?? '22:00' }}" class="px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex items-center justify-end pt-2 border-t border-line dark:border-line">
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all cursor-pointer ops-primary">
                            Save Operating Hours
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 3: GENERAL & GST -->
        <!-- ========================================================================= -->
        <div x-show="tab === 'general_gst'" x-cloak class="space-y-6">
            <form action="{{ route('app.settings.update') }}" method="POST" class="space-y-6">
                @csrf
                <input type="hidden" name="active_tab" value="general_gst">

                <!-- GST Configuration -->
                <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-5">
                    <div class="flex items-center gap-2.5 border-b border-line dark:border-line pb-3.5">
                        <div class="w-8 h-8 rounded-xl bg-indigo-500/10 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-fg dark:text-white">GST &amp; Tax Configuration</h3>
                            <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Configure your tax identification number and tax invoicing rates</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 p-3.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line">
                        <input type="checkbox" id="gst_reg_toggle" name="gst_registered" value="1" {{ $tenant->is_gst_registered ? 'checked' : '' }} class="w-4 h-4 rounded text-indigo-600 focus:ring-0 focus:outline-none bg-surface dark:bg-surface border-line dark:border-line">
                        <label for="gst_reg_toggle" class="text-xs font-semibold text-fg dark:text-white cursor-pointer">
                            Gym is GST Registered
                            <span class="block text-xs font-normal text-fg-muted dark:text-fg-muted mt-0.5">Enable to print GSTIN and tax breakup on invoices and statements</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">GST Number (GSTIN)</label>
                            <input type="text" name="gst_number" value="{{ old('gst_number', $tenant->gst_number) }}"
                                   placeholder="Leave blank if not registered"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-mono focus:border-accent focus:outline-none transition-colors">
                            <p class="text-xs text-fg-muted mt-1">If left blank, reports and statements will not display a dummy GSTIN.</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Default GST Rate (%)</label>
                            <input type="number" step="0.01" name="gst_rate" value="{{ old('gst_rate', $tenant->gst_rate) }}"
                                   placeholder="18.00"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none transition-colors">
                        </div>
                    </div>

                    <!-- Currency & Regional Defaults -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Default Currency</label>
                            <select name="currency" class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none cursor-pointer">
                                <option value="INR" {{ $tenant->currency === 'INR' ? 'selected' : '' }}>INR (₹) &mdash; Indian Rupee</option>
                                <option value="USD" {{ $tenant->currency === 'USD' ? 'selected' : '' }}>USD ($) &mdash; US Dollar</option>
                                <option value="EUR" {{ $tenant->currency === 'EUR' ? 'selected' : '' }}>EUR (€) &mdash; Euro</option>
                                <option value="GBP" {{ $tenant->currency === 'GBP' ? 'selected' : '' }}>GBP (£) &mdash; British Pound</option>
                                <option value="AED" {{ $tenant->currency === 'AED' ? 'selected' : '' }}>AED (د.إ) &mdash; UAE Dirham</option>
                                <option value="CAD" {{ $tenant->currency === 'CAD' ? 'selected' : '' }}>CAD (CA$) &mdash; Canadian Dollar</option>
                                <option value="AUD" {{ $tenant->currency === 'AUD' ? 'selected' : '' }}>AUD (AU$) &mdash; Australian Dollar</option>
                                <option value="SGD" {{ $tenant->currency === 'SGD' ? 'selected' : '' }}>SGD (SG$) &mdash; Singapore Dollar</option>
                                <option value="SAR" {{ $tenant->currency === 'SAR' ? 'selected' : '' }}>SAR (﷼) &mdash; Saudi Riyal</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Timezone</label>
                            <input type="text" name="timezone" value="{{ old('timezone', $tenant->timezone ?? 'Asia/Kolkata') }}"
                                   placeholder="Asia/Kolkata"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none transition-colors">
                        </div>
                    </div>

                    <div class="flex items-center justify-end pt-2 border-t border-line dark:border-line">
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all cursor-pointer ops-primary">
                            Save Tax &amp; Regional Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 4: MEMBER APP -->
        <!-- ========================================================================= -->
        <div x-show="tab === 'member_app'" x-cloak class="space-y-6">
            @if(auth()->user()->isGymOwner() && (int) auth()->user()->tenant_id === (int) $tenant->id)
                <form action="{{ route('pwa.branding.save') }}" method="POST" enctype="multipart/form-data" class="p-5 sm:p-6 rounded-xl bg-surface border border-line space-y-5">
                    @csrf
                    <div>
                        <h3 class="text-base font-semibold text-fg">App branding</h3>
                        <p class="text-sm text-fg-muted mt-1">Your gym name and logo appear on the installed Member and Trainer apps. Invoices and receipts are not affected.</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <label class="block text-sm text-fg">App display name
                            <input name="pwa_name" maxlength="80" value="{{ old('pwa_name', $tenantSettings['pwa_name'] ?? $tenant->name) }}" class="mt-1 w-full px-3 py-2.5 rounded-lg bg-raised border border-line text-fg">
                        </label>
                        <label class="block text-sm text-fg">Short app name
                            <input name="pwa_short_name" maxlength="24" value="{{ old('pwa_short_name', $tenantSettings['pwa_short_name'] ?? \Illuminate\Support\Str::limit($tenant->name, 24, '')) }}" class="mt-1 w-full px-3 py-2.5 rounded-lg bg-raised border border-line text-fg">
                        </label>
                    </div>
                    <fieldset id="member-palette" class="space-y-4 min-w-0">
                        <legend class="font-semibold text-fg">Member app colours</legend>
                        <div class="grid gap-4 sm:grid-cols-3">
                            <label class="text-sm text-fg">Member app brand colour
                                <span class="flex items-center gap-3 mt-2">
                                    <input type="color" name="member_accent_color" value="{{ old('member_accent_color', $tenant->memberAccentColor()) }}" class="h-11 w-16 rounded-lg border border-line bg-raised cursor-pointer">
                                    <output class="text-xs font-mono"></output>
                                </span>
                                @error('member_accent_color')<span class="text-sm text-red-500">{{ $message }}</span>@enderror
                            </label>
                            <label class="text-sm text-fg">Light mode font colour
                                <span class="flex items-center gap-3 mt-2">
                                    <input type="color" name="member_font_light" value="{{ old('member_font_light', $tenant->memberFontColor(false)) }}" class="h-11 w-16 rounded-lg border border-line bg-raised cursor-pointer">
                                    <output class="text-xs font-mono"></output>
                                </span>
                                @error('member_font_light')<span class="text-sm text-red-500">{{ $message }}</span>@enderror
                            </label>
                            <label class="text-sm text-fg">Dark mode font colour
                                <span class="flex items-center gap-3 mt-2">
                                    <input type="color" name="member_font_dark" value="{{ old('member_font_dark', $tenant->memberFontColor(true)) }}" class="h-11 w-16 rounded-lg border border-line bg-raised cursor-pointer">
                                    <output class="text-xs font-mono"></output>
                                </span>
                                @error('member_font_dark')<span class="text-sm text-red-500">{{ $message }}</span>@enderror
                            </label>
                        </div>
                        <div class="flex items-center justify-between gap-3 flex-wrap">
                            <h3 class="text-sm font-semibold text-fg">Live preview</h3>
                            <button type="button" class="text-sm underline text-fg" data-red>Use red, black &amp; white</button>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div data-preview="light" class="p-4 rounded-2xl border border-line" style="background:#fff;color:black">
                                <p class="text-xs font-semibold mb-3">Light mode</p>
                                <div class="flex items-center justify-between gap-2 p-4 rounded-xl" style="background:#f2f2f7">
                                    <div><strong>Attendance</strong><p class="text-sm">18 visits this month</p></div>
                                    <svg width="50" height="50" viewBox="0 0 50 50" class="shrink-0" aria-hidden="true">
                                        <circle cx="25" cy="25" r="20" fill="none" stroke="currentColor" stroke-opacity=".15" stroke-width="6"/>
                                        <circle cx="25" cy="25" r="20" fill="none" stroke="var(--preview-brand)" stroke-width="6" stroke-linecap="round" stroke-dasharray="92 126" transform="rotate(-90 25 25)"/>
                                    </svg>
                                </div>
                                <div class="text-center font-semibold text-sm rounded-full py-2 mt-3" style="background:var(--preview-brand);color:var(--preview-ink)">Start workout</div>
                            </div>
                            <div data-preview="dark" class="p-4 rounded-2xl border border-line" style="background:#000;color:white">
                                <p class="text-xs font-semibold mb-3">Dark mode</p>
                                <div class="flex items-center justify-between gap-2 p-4 rounded-xl" style="background:#1c1c1e">
                                    <div><strong>Attendance</strong><p class="text-sm">18 visits this month</p></div>
                                    <svg width="50" height="50" viewBox="0 0 50 50" class="shrink-0" aria-hidden="true">
                                        <circle cx="25" cy="25" r="20" fill="none" stroke="currentColor" stroke-opacity=".15" stroke-width="6"/>
                                        <circle cx="25" cy="25" r="20" fill="none" stroke="var(--preview-brand)" stroke-width="6" stroke-linecap="round" stroke-dasharray="92 126" transform="rotate(-90 25 25)"/>
                                    </svg>
                                </div>
                                <div class="text-center font-semibold text-sm rounded-full py-2 mt-3" style="background:var(--preview-brand);color:var(--preview-ink)">Start workout</div>
                            </div>
                        </div>
                        <p class="text-xs text-fg-muted">The app follows the member’s device. Text colours adjust automatically for readability. Save app branding to apply changes.</p>
                    </fieldset>
                    <script>
                    (() => {
                        const panel = document.getElementById('member-palette');
                        const inputs = [...panel.querySelectorAll('input[type=color]')];
                        const rgb = hex => hex.slice(1).match(/../g).map(pair => parseInt(pair, 16));
                        const luminance = channels => channels.reduce((total, channel, index) => {
                            const v = channel / 255;
                            return total + [0.2126, 0.7152, 0.0722][index] * (v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4);
                        }, 0);
                        // Match the portal's five-percent contrast adjustments against raised cards.
                        function readable(hex, dark) {
                            const base = rgb(hex);
                            const bg = luminance(dark ? [44,44,46] : [235,238,242]);
                            for (let i = 0; i <= 20; i++) {
                                const mix = base.map(v => Math.round(v + ((dark ? 255 : 0) - v) * i / 20));
                                const lum = luminance(mix);
                                if ((Math.max(lum, bg) + .05) / (Math.min(lum, bg) + .05) >= 4.5) return 'rgb(' + mix.join(',') + ')';
                            }
                            return dark ? 'white' : 'black';
                        }
                        function preview() {
                            inputs.forEach(input => input.nextElementSibling.value = input.value.toUpperCase());
                            const [brand, light, dark] = inputs.map(input => input.value);
                            panel.style.setProperty('--preview-brand', brand);
                            panel.style.setProperty('--preview-ink', luminance(rgb(brand)) > .179 ? 'black' : 'white');
                            panel.querySelector('[data-preview=light]').style.color = readable(light, false);
                            panel.querySelector('[data-preview=dark]').style.color = readable(dark, true);
                        }
                        panel.addEventListener('input', preview);
                        panel.querySelector('[data-red]').addEventListener('click', () => {
                            inputs.forEach((input, i) => input.value = ['#ff0000','#000000','#ffffff'][i]);
                            preview();
                        });
                        preview();
                    })();
                    </script>
                    <div class="flex flex-wrap gap-5 items-start">
                        @foreach(['member', 'trainer'] as $brandRole)
                            <div class="text-center space-y-2">
                                @php
                                    $uploadedPwaPath = $tenantSettings['pwa_icon_path'] ?? null;
                                    $previewLogo = $uploadedPwaPath ? asset('storage/'.$uploadedPwaPath) : $tenant->logo_url;
                                    if ($previewLogo && !\Illuminate\Support\Str::startsWith($previewLogo, ['https://', 'http://', '/'])) $previewLogo = asset('storage/'.$previewLogo);
                                    $fallbackPwaIcon = asset('pwa/icons/'.$brandRole.'-192.png');
                                @endphp
                                <img src="{{ $previewLogo ?: $fallbackPwaIcon }}" data-fallback="{{ $fallbackPwaIcon }}" onerror="this.onerror=null;this.src=this.dataset.fallback" alt="{{ ucfirst($brandRole) }} app logo preview" width="88" height="88" class="rounded-xl mx-auto border border-line object-contain bg-[#0D0E10]">
                                <p class="text-xs font-medium text-fg">{{ ucfirst($brandRole) }} app</p>
                                <a href="{{ route('pwa.launch', [$tenant->slug, $brandRole]) }}" target="_blank" rel="noopener" class="text-xs text-accent" onclick="event.preventDefault(); navigator.clipboard.writeText(this.href).then(()=>{this.textContent='Link copied';}).catch(()=>{window.prompt('Copy installation link',this.href);});">Copy launch link</a>
                            </div>
                        @endforeach
                        <div class="flex-1 min-w-[200px]">
                            <label class="block text-sm font-medium text-fg">Dedicated HD app logo (optional)
                                <input type="file" name="pwa_icon" accept="image/png,image/jpeg,image/webp" class="mt-2 block w-full text-sm text-fg-muted">
                            </label>
                            <p class="mt-2 text-xs text-fg-muted">Recommended: 1024 × 1024 transparent PNG. Minimum 512 × 512, maximum 4096 × 4096, 10 MB. Original quality is retained. Without an upload, the existing gym logo is used when available locally.</p>
                            @if(!empty($tenantSettings['pwa_icon_path']))
                                <label class="flex items-center gap-2 text-sm text-fg mt-3"><input type="checkbox" name="remove_pwa_icon" value="1"> Use existing gym logo instead</label>
                            @endif
                        </div>
                    </div>
                    <button type="submit" class="min-h-11 px-4 rounded-lg bg-accent text-accent-on font-semibold text-sm">Save app branding</button>
                </form>
            @endif

            <form action="{{ route('app.settings.update') }}" method="POST" class="space-y-6">
                @csrf
                <input type="hidden" name="active_tab" value="member_app">

                <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-5">
                    <div class="flex items-center gap-2.5 border-b border-line dark:border-line pb-3.5">
                        <div class="w-8 h-8 rounded-xl bg-indigo-500/10 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-fg dark:text-white">Member App &amp; Self-Service Portal</h3>
                            <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Customize what your gym members see on their mobile portal</p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Welcome Banner Message</label>
                        <input type="text" name="app_welcome_message" value="{{ old('app_welcome_message', $tenantSettings['app_welcome_message'] ?? 'Welcome to ' . $tenant->name . '!') }}"
                               placeholder="Welcome to our fitness community!"
                               class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none transition-colors">
                    </div>

                    <div class="flex items-center gap-3 p-3.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line">
                        <input type="checkbox" id="allow_checkin_toggle" name="allow_member_portal_checkin" value="1" {{ !empty($tenantSettings['allow_member_portal_checkin']) ? 'checked' : '' }} class="w-4 h-4 rounded text-indigo-600 focus:ring-0 focus:outline-none bg-surface dark:bg-surface border-line dark:border-line">
                        <label for="allow_checkin_toggle" class="text-xs font-semibold text-fg dark:text-white cursor-pointer">
                            Allow QR Code Self Check-in
                            <span class="block text-xs font-normal text-fg-muted dark:text-fg-muted mt-0.5">Members can scan door turnstiles / entrance QR directly from mobile</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end pt-2 border-t border-line dark:border-line">
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all cursor-pointer ops-primary">
                            Save Member App Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 5: MEMBER ID -->
        <!-- ========================================================================= -->
        <div x-show="tab === 'member_id'" x-cloak class="space-y-6">
            <form action="{{ route('app.settings.update') }}" method="POST" class="space-y-6">
                @csrf
                <input type="hidden" name="active_tab" value="member_id">

                <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-6">
                    <!-- Title & Header -->
                    <div class="flex items-center gap-2.5 border-b border-line dark:border-line pb-3.5">
                        <div class="w-8 h-8 rounded-xl bg-indigo-500/10 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-fg dark:text-white">Member ID Format</h3>
                            <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Configure how new member IDs are generated. Existing member IDs are never changed.</p>
                        </div>
                    </div>

                    <!-- ID FORMAT: 2 Selectable Cards -->
                    <div class="space-y-2">
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted">ID FORMAT</label>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            
                            <!-- Card 1: Coded -->
                            <div @click="idFormat = 'coded'"
                                 :class="idFormat === 'coded' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-950/20 ring-1 ring-indigo-500' : 'border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/60 hover:border-slate-300 dark:hover:border-slate-700'"
                                 class="p-4 rounded-xl border flex items-center justify-between cursor-pointer transition-all">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-indigo-500/15 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                                    </div>
                                    <div>
                                        <div class="text-sm font-semibold text-fg dark:text-white">Coded</div>
                                        <div class="text-xs text-fg-muted dark:text-fg-muted">Prefix + Sequence</div>
                                        <div class="text-xs text-fg-muted font-mono mt-0.5">e.g. GYM0001</div>
                                    </div>
                                </div>
                                <div class="w-5 h-5 rounded-full flex items-center justify-center"
                                     :class="idFormat === 'coded' ? 'bg-indigo-600 text-white' : 'border border-slate-300 dark:border-slate-700'">
                                    <svg x-show="idFormat === 'coded'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                </div>
                            </div>

                            <!-- Card 2: Numeric -->
                            <div @click="idFormat = 'numeric'"
                                 :class="idFormat === 'numeric' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-950/20 ring-1 ring-indigo-500' : 'border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/60 hover:border-slate-300 dark:hover:border-slate-700'"
                                 class="p-4 rounded-xl border flex items-center justify-between cursor-pointer transition-all">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted flex items-center justify-center font-semibold text-base">
                                        #
                                    </div>
                                    <div>
                                        <div class="text-sm font-semibold text-fg dark:text-white">Numeric</div>
                                        <div class="text-xs text-fg-muted dark:text-fg-muted">Simple sequential number</div>
                                        <div class="text-xs text-fg-muted font-mono mt-0.5">e.g. 1001, 1002, 1003 ...</div>
                                    </div>
                                </div>
                                <div class="w-5 h-5 rounded-full flex items-center justify-center"
                                     :class="idFormat === 'numeric' ? 'bg-indigo-600 text-white' : 'border border-slate-300 dark:border-slate-700'">
                                    <svg x-show="idFormat === 'numeric'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                </div>
                            </div>

                        </div>
                        <input type="hidden" name="member_id_format" :value="idFormat">
                    </div>

                    <!-- Prefix & Padding Controls -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">ID PREFIX</label>
                            <input type="text" name="member_id_prefix" x-model="idPrefix" maxlength="10"
                                   :disabled="idFormat === 'numeric'"
                                   placeholder="GYM"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-mono focus:border-accent focus:outline-none transition-colors disabled:opacity-50">
                            <p class="text-xs text-fg-muted mt-1">Alphanumeric, max 10 characters. Example: BF, GYM, FIT</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">NUMBER PADDING (DIGITS)</label>
                            <select name="member_id_padding" x-model="idPadding"
                                    class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none cursor-pointer">
                                <option value="3">3 digits (001)</option>
                                <option value="4">4 digits (0001)</option>
                                <option value="5">5 digits (00001)</option>
                                <option value="6">6 digits (000001)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Next Member ID Preview Box -->
                    <div class="p-6 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-center space-y-4">
                        <span class="text-xs font-semibold text-fg-muted dark:text-fg-muted">NEXT MEMBER ID PREVIEW</span>
                        
                        <div class="text-3xl font-semibold text-fg dark:text-white font-mono" x-text="fullPreview"></div>

                        <!-- Color-coded pills -->
                        <template x-if="idFormat === 'coded'">
                            <div class="flex items-center justify-center gap-2">
                                <span class="px-2.5 py-1 rounded-md bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-500/25 text-xs font-semibold font-mono" x-text="(idPrefix || 'GYM').toUpperCase()"></span>
                                <span class="px-2.5 py-1 rounded-md bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/25 text-xs font-semibold font-mono" x-text="formattedSeq"></span>
                            </div>
                        </template>

                        <template x-if="idFormat === 'coded'">
                            <div class="flex items-center justify-center gap-5 text-xs text-fg-muted dark:text-fg-muted">
                                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-indigo-500"></span> Prefix</span>
                                <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-amber-500"></span> Sequence</span>
                            </div>
                        </template>
                    </div>

                    <!-- Explanatory Callout -->
                    <div class="p-4 rounded-xl bg-indigo-500/10 border border-indigo-500/20 text-indigo-700 dark:text-indigo-300 text-xs flex items-start gap-3">
                        <svg class="w-5 h-5 text-indigo-500 dark:text-indigo-400 shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>
                        <p class="leading-relaxed">
                            <strong>How it works:</strong> Each new member gets an ID combining your prefix + an auto-incrementing sequence number. Changing the prefix starts a fresh sequence from 1. Existing members keep their original IDs regardless of format changes.
                        </p>
                    </div>

                    <!-- Submit Button -->
                    <div class="flex items-center justify-end pt-2 border-t border-line dark:border-line">
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all cursor-pointer ops-primary">
                            Save ID Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 6: BRANCHES & LOCATIONS -->
        <!-- ========================================================================= -->
        <div x-show="tab === 'branches'" x-cloak class="space-y-6">
            <!-- Quota & Header Banner -->
            <div class="p-5 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-xl bg-indigo-500/10 border border-indigo-500/20 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-base font-semibold text-fg dark:text-white">Branch Locations</h3>
                            <span class="px-2 py-0.5 rounded-md bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 text-xs font-semibold font-mono">
                                {{ $branchQuota['current'] }} / {{ $branchQuota['limit'] == -1 ? 'Unlimited' : $branchQuota['limit'] }} Locations Used
                            </span>
                        </div>
                        <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Manage multiple gym facility branches, primary location, addresses &amp; contact info</p>
                    </div>
                </div>

                <div class="flex items-center gap-2.5">
                    @if($branchQuota['allowed'])
                        <button type="button" @click="showAddBranchModal = true" 
                                class="px-4 py-2.5 rounded-xl bg-accent hover:bg-accent text-accent-on font-semibold text-xs flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap ops-primary">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                            <span>Add New Branch</span>
                        </button>
                    @else
                        <a href="{{ route('app.subscription.index') }}" 
                           class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs flex items-center gap-1.5 transition-all whitespace-nowrap">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            <span>Upgrade Plan for More Branches</span>
                        </a>
                    @endif
                </div>
            </div>

            <!-- Branches List / Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @forelse($branches as $b)
                @php
                    $isAllowed = in_array($b->id, $allowedBranchIds ?? []);
                    $isActiveSession = (session('active_branch_id') == $b->id || (empty(session('active_branch_id')) && $b->is_main)) && $isAllowed;
                @endphp
                <div class="p-5 rounded-2xl bg-white dark:bg-slate-900 border {{ ! $isAllowed ? 'border-amber-500/30 bg-amber-50/20 dark:bg-slate-900/60 opacity-80' : ($b->is_main ? 'border-amber-400/40 dark:border-amber-500/40 bg-gradient-to-b from-white via-white to-amber-50/30 dark:from-slate-900 dark:via-slate-900 dark:to-amber-950/10' : 'border-slate-200 dark:border-slate-800') }} shadow-sm space-y-4 flex flex-col justify-between">
                    <div>
                        <!-- Header & Badges -->
                        <div class="flex items-start justify-between gap-3">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h4 class="text-sm font-black {{ $isAllowed ? 'text-slate-900 dark:text-white' : 'text-slate-400' }}">{{ $b->name }}</h4>
                                    <span class="px-2 py-0.5 rounded-md bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted font-mono text-xs font-semibold">{{ $b->code ?? 'MAIN' }}</span>
                                </div>
                                <div class="flex items-center gap-2 pt-0.5 flex-wrap">
                                    @if($b->is_main)
                                        <span class="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/25 text-xs font-semibold flex items-center gap-1">
                                            <span>★</span> Primary Branch
                                        </span>
                                    @endif
                                    @if(! $isAllowed)
                                        <span class="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/25 text-xs font-semibold flex items-center gap-1">
                                            🔒 Plan Locked
                                        </span>
                                    @elseif($b->status === 'ACTIVE')
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/25 text-xs font-semibold">Active</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full bg-rose-500/15 text-rose-600 dark:text-red-400 border border-rose-500/25 text-xs font-semibold">Inactive</span>
                                    @endif
                                    @if($isActiveSession)
                                        <span class="px-2 py-0.5 rounded-full bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-500/25 text-xs font-semibold">Current Working Branch</span>
                                    @endif
                                </div>
                            </div>

                            <div class="w-9 h-9 rounded-xl bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted flex items-center justify-center shrink-0 border border-line dark:border-line font-semibold text-xs">
                                {{ strtoupper(substr($b->name, 0, 2)) }}
                            </div>
                        </div>

                        <!-- Details -->
                        <div class="mt-4 pt-3 border-t border-line dark:border-line space-y-2 text-xs text-fg-muted dark:text-fg-muted">
                            @if($b->address || $b->city)
                            <div class="flex items-start gap-2 text-fg-muted dark:text-fg-muted">
                                <svg class="w-4 h-4 text-fg-muted dark:text-fg-muted shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <span>{{ $b->address ? $b->address . ', ' : '' }}{{ $b->city ?? '' }} {{ $b->state ? '('.$b->state.')' : '' }} {{ $b->postal_code ?? '' }}</span>
                            </div>
                            @endif

                            @if($b->phone)
                            <div class="flex items-center gap-2 text-fg-muted dark:text-fg-muted">
                                <svg class="w-4 h-4 text-fg-muted dark:text-fg-muted shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                <span>{{ $b->phone }}</span>
                            </div>
                            @endif

                            @if($b->email)
                            <div class="flex items-center gap-2 text-fg-muted dark:text-fg-muted">
                                <svg class="w-4 h-4 text-fg-muted dark:text-fg-muted shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                <span>{{ $b->email }}</span>
                            </div>
                            @endif
                        </div>
                    </div>

                    <!-- Card Actions -->
                    <div class="pt-3 border-t border-line dark:border-line flex items-center justify-between gap-2">
                        <div>
                            @if(! $isAllowed)
                                <a href="{{ route('app.subscription.index') }}" class="px-3 py-1.5 rounded-lg bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/30 text-amber-600 dark:text-amber-400 text-xs font-semibold transition-all flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                    <span>Upgrade to Activate</span>
                                </a>
                            @elseif(! $isActiveSession)
                                <form action="{{ route('app.branches.switch', $b->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg dark:border-line text-xs font-semibold transition-all flex items-center gap-1 cursor-pointer">
                                        <span>⇄ Switch Here</span>
                                    </button>
                                </form>
                            @else
                                <span class="text-xs text-emerald-600 dark:text-emerald-400 font-semibold flex items-center gap-1">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Active Working Branch
                                </span>
                            @endif
                        </div>

                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="openEditBranch({{ json_encode($b) }})" 
                                    class="px-3 py-1.5 rounded-lg bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 text-xs font-semibold transition-all cursor-pointer">
                                Edit
                            </button>

                            @if(! $b->is_main && $branches->count() > 1)
                            <form action="{{ route('app.branches.delete', $b->id) }}" method="POST" 
                                  data-confirm="Are you sure you want to remove branch '{{ addslashes($b->name) }}'? Devices and staff associated with this location will need to be reassigned." 
                                  data-confirm-title="Remove Branch Location" 
                                  data-confirm-btn="Yes, Remove Branch" 
                                  data-confirm-type="danger">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="p-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-600 dark:text-red-400 text-xs transition-all cursor-pointer" title="Delete Branch">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </form>
                            @endif
                        </div>
                    </div>
                </div>
                @empty
                <div class="col-span-full p-8 text-center bg-surface dark:bg-surface border border-line dark:border-line rounded-xl text-fg-muted">
                    No branches found.
                </div>
                @endforelse
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 7: BIOMETRIC & IOT ACCESS CONTROL -->
        <!-- ========================================================================= -->
        <div x-show="tab === 'devices'" x-cloak class="space-y-6">
            <!-- Header Card -->
            <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-xl bg-teal-500/10 dark:bg-teal-500/15 text-teal-600 dark:text-teal-400 flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"/></svg>
                    </div>
                    <div>
                        <h3 class="text-base font-semibold text-fg dark:text-white">Biometric &amp; IoT Access Control</h3>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">Connect eSSL Biometric machines (via Desktop Middleware), Hikvision terminals, turnstiles, and ZKTeco push</p>
                    </div>
                </div>
                <button type="button" @click="showAddDeviceModal = true"
                        class="px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-500 text-white font-semibold text-xs flex items-center gap-2 transition-all cursor-pointer whitespace-nowrap self-start md:self-auto">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                    <span>Register Biometric Device</span>
                </button>
            </div>

            <!-- Mac Mini / Local LAN Door Block Bridge Box -->
            @php
                $macBridgeSecret = $tenant->settings['mac_bridge_secret'] ?? '';
                $macOneLiner = "curl -fsSL " . url('/scripts/hikvision-mac-sync.sh') . " -o ~/hikvision-mac-sync.sh && chmod +x ~/hikvision-mac-sync.sh && ~/hikvision-mac-sync.sh --install '" . url('/api/v1/devices/bridge') . "' '" . $macBridgeSecret . "'";
            @endphp
            <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h4 class="text-xs font-semibold text-fg dark:text-white">Mac Mini Local Bridge (CRM → Hikvision Block / Unblock)</h4>
                        <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Run this one-time command in Terminal on the gym Mac Mini (same Wi-Fi/LAN as your Hikvision machines). It syncs Block/Unblock every 30 seconds in the background.</p>
                    </div>
                    <button type="button"
                            @click="navigator.clipboard.writeText(@js($macOneLiner)); copiedToken = 'mac_bridge'; setTimeout(() => copiedToken = '', 2500)"
                            class="px-3 py-2 rounded-xl bg-accent text-accent-on text-xs font-semibold cursor-pointer shrink-0">
                        <span x-show="copiedToken !== 'mac_bridge'">Copy Mac Setup Command</span>
                        <span x-show="copiedToken === 'mac_bridge'" x-cloak>✓ Copied</span>
                    </button>
                </div>
                <pre class="p-3 rounded-xl bg-raised dark:bg-slate-950 border border-line text-[11px] font-mono text-fg dark:text-slate-300 overflow-x-auto select-all">{{ $macOneLiner }}</pre>
            </div>

            <!-- Desktop Middleware & Push API Integration Box -->
            <div class="p-6 rounded-xl bg-raised dark:bg-gradient-to-br dark:from-slate-900 dark:via-slate-900 dark:to-indigo-950/40 border border-line dark:border-indigo-500/20 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-line dark:border-line pb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-indigo-500/15 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-semibold text-xs">
                            ⚡
                        </div>
                        <div>
                            <h4 class="text-xs font-semibold text-fg dark:text-white">Attendance Sync Middleware &amp; Cloud Webhook</h4>
                            <p class="text-xs text-fg-muted dark:text-fg-muted">Sync fingerprint / facial punches directly into live attendance and membership access control</p>
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 self-start sm:self-auto">
                        ● Cloud Endpoint Active
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Webhook URL Box -->
                    <div class="p-4 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-2">
                        <span class="text-xs font-semibold text-fg-muted dark:text-fg-muted block">Universal Webhook / Push URL</span>
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-xs font-mono text-teal-600 dark:text-teal-400">
                            <span class="truncate">{{ url('/api/v1/devices/events') }}</span>
                            <button type="button" @click="copyText('{{ url('/api/v1/devices/events') }}', 'endpoint')" 
                                    class="p-1.5 rounded-lg bg-slate-200 hover:bg-slate-300 dark:bg-raised dark:hover:bg-slate-700 text-fg-muted dark:text-fg-muted hover:text-fg dark:hover:text-white text-xs transition-colors shrink-0" title="Copy Push URL">
                                <span x-show="!copiedEndpoint">Copy</span>
                                <span x-show="copiedEndpoint" class="text-emerald-600 dark:text-emerald-400 font-semibold" x-cloak>Copied!</span>
                            </button>
                        </div>
                        <p class="text-xs text-fg-muted">Configure this URL in your eSSL desktop sync agent, Hikvision alert stream, or ZKTeco ADMS settings.</p>
                    </div>

                    <!-- Middleware Compatibility Badges -->
                    <div class="p-4 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-2">
                        <span class="text-xs font-semibold text-fg-muted dark:text-fg-muted block">Supported Hardware Protocols</span>
                        <div class="flex flex-wrap gap-1.5 pt-1">
                            <span class="px-2.5 py-1 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-xs text-fg-muted dark:text-fg-muted font-medium flex items-center gap-1.5">
                                🖥️ eSSL Desktop Agent (LAN/USB)
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-xs text-fg-muted dark:text-fg-muted font-medium flex items-center gap-1.5">
                                📹 Hikvision ISAPI / MinMoe
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-xs text-fg-muted dark:text-fg-muted font-medium flex items-center gap-1.5">
                                ⚡ ZKTeco / Realtime ADMS
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-xs text-fg-muted dark:text-fg-muted font-medium flex items-center gap-1.5">
                                💳 RFID &amp; Dynamic QR Readers
                            </span>
                        </div>
                        <p class="text-xs text-indigo-600 dark:text-indigo-300/80">Every valid punch automatically checks membership validity, branch enrollment, and marks attendance.</p>
                    </div>
                </div>

                <!-- Step-by-step Desktop Middleware Instructions -->
                <div x-data="{ showSteps: false }" class="border-t border-line dark:border-line pt-3">
                    <button type="button" @click="showSteps = !showSteps" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-500 dark:hover:text-indigo-300 flex items-center gap-1.5 cursor-pointer">
                        <span x-text="showSteps ? 'Hide eSSL Desktop Middleware Setup Instructions' : 'View eSSL Desktop Middleware Setup Instructions (3 Quick Steps)'"></span>
                        <svg class="w-3.5 h-3.5 transition-transform" :class="{ 'rotate-180': showSteps }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="showSteps" x-cloak class="mt-3 p-4 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line text-xs text-fg-muted dark:text-fg-muted space-y-2.5">
                        <div class="flex items-start gap-2.5">
                            <span class="w-5 h-5 rounded-full bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-semibold text-xs shrink-0 mt-0.5">1</span>
                            <div>
                                <strong class="text-fg dark:text-white">Connect Device to Local Network:</strong> Connect your eSSL or Hikvision terminal to your gym's Wi-Fi router / LAN switch. Assign a static IP address to the machine.
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <span class="w-5 h-5 rounded-full bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-semibold text-xs shrink-0 mt-0.5">2</span>
                            <div>
                                <strong class="text-fg dark:text-white">Register Device in GymDeskHub:</strong> Click "+ Register Biometric Device" above and obtain the generated <em>Device Secret Token</em>.
                            </div>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <span class="w-5 h-5 rounded-full bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-semibold text-xs shrink-0 mt-0.5">3</span>
                            <div>
                                <strong class="text-fg dark:text-white">Configure Auto-Push Agent:</strong> In your eSSL desktop sync software (eTimeTrack / CAMS / Cloud Push utility), set the cloud push URL to <code class="text-teal-600 dark:text-teal-400">{{ url('/api/v1/devices/events') }}</code> and paste the Device Secret Token in HTTP Header <code class="text-amber-600 dark:text-amber-400">X-Device-Secret</code>. Members punching on the biometric terminal will be authenticated and marked present in real-time!
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Connected Hardware Devices Grid -->
            <div>
                <div class="flex items-center justify-between mb-4">
                    <h4 class="text-xs font-semibold text-fg dark:text-white">Registered Biometric Terminals ({{ $devices->count() }})</h4>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @forelse($devices as $device)
                        <div class="p-5 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line flex flex-col justify-between space-y-4 hover:border-line dark:hover:border-line transition-all">
                            <div>
                                <div class="flex items-start justify-between gap-3 mb-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-teal-500/10 text-teal-600 dark:text-teal-400 flex items-center justify-center font-semibold text-sm">
                                            @if($device->type === 'essl_desktop')
                                                🖥️
                                            @elseif(str_contains($device->type, 'turnstile'))
                                                🚧
                                            @elseif(str_contains($device->type, 'facial'))
                                                📹
                                            @elseif(str_contains($device->type, 'zkteco'))
                                                ⚡
                                            @elseif($device->type === 'rfid_reader')
                                                💳
                                            @else
                                                📱
                                            @endif
                                        </div>
                                        <div>
                                            <h4 class="font-semibold text-fg dark:text-white text-sm">{{ $device->name }}</h4>
                                            <span class="text-xs text-fg-muted dark:text-fg-muted">
                                                @if($device->type === 'essl_desktop')
                                                    eSSL Biometric (Desktop Middleware)
                                                @elseif($device->type === 'hikvision_facial')
                                                    Hikvision Facial Terminal (ISAPI)
                                                @elseif($device->type === 'hikvision_turnstile')
                                                    Hikvision Turnstile Barrier Gate
                                                @elseif($device->type === 'zkteco_biometric')
                                                    ZKTeco / Realtime Biometric Push
                                                @elseif($device->type === 'rfid_reader')
                                                    RFID Card / NFC Scanner
                                                @elseif($device->type === 'qr_scanner')
                                                    Dynamic QR Code Scanner
                                                @else
                                                    {{ ucwords(str_replace('_', ' ', $device->type)) }}
                                                @endif
                                                • {{ $device->branch->name ?? 'Main Branch' }}
                                            </span>
                                        </div>
                                    </div>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $device->status === 'ONLINE' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20' : 'bg-rose-500/10 text-rose-600 dark:text-red-400 border border-rose-500/20' }}">
                                        ● {{ $device->status }}
                                    </span>
                                </div>

                                <div class="p-3 rounded-xl bg-raised dark:bg-slate-950/80 border border-line dark:border-line text-xs space-y-2 text-fg-muted dark:text-fg-muted">
                                    <div class="flex items-center justify-between">
                                        <span class="text-fg-muted dark:text-fg-muted">Connection Mode:</span>
                                        <span class="font-mono text-fg dark:text-fg">
                                            @if($device->ip_address)
                                                {{ $device->ip_address }}:{{ $device->port }}
                                            @else
                                                Desktop Middleware Push
                                            @endif
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-fg-muted dark:text-fg-muted">Direction:</span>
                                        <span class="uppercase font-bold text-[11px] {{ $device->direction === 'in' ? 'text-emerald-600 dark:text-emerald-400' : ($device->direction === 'out' ? 'text-rose-600 dark:text-rose-400' : 'text-amber-600 dark:text-amber-400') }}">
                                            {{ $device->direction === 'both' ? 'Bi-Directional (Entry & Exit)' : ($device->direction === 'in' ? 'Entry Only' : 'Exit Only') }}
                                        </span>
                                    </div>
                                    @if($device->serial_number)
                                    <div class="flex items-center justify-between">
                                        <span class="text-fg-muted dark:text-fg-muted">Serial Number:</span>
                                        <span class="font-mono text-fg-muted dark:text-fg-muted text-xs">{{ $device->serial_number }}</span>
                                    </div>
                                    @endif
                                    <div class="flex items-center justify-between">
                                        <span class="text-fg-muted dark:text-fg-muted">Last Active / Push:</span>
                                        <span class="text-fg dark:text-fg text-xs font-medium">
                                            {{ $device->last_seen_at ? $device->last_seen_at->diffForHumans() : 'Waiting for first push' }}
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between pt-1 border-t border-line dark:border-line">
                                        <span class="text-fg-muted dark:text-fg-muted">Hikvision Push URL:</span>
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-mono text-xs text-fg-muted dark:text-fg-muted truncate max-w-[150px]" title="{{ url('/api/v1/devices/events') }}?device_secret={{ $device->device_secret }}">{{ $device->device_secret }}</span>
                                            <button type="button" @click="copyText('{{ url('/api/v1/devices/events') }}?device_secret={{ $device->device_secret }}', 'dev_{{ $device->id }}')"
                                                    class="px-1.5 py-0.5 rounded bg-slate-200 hover:bg-slate-300 dark:bg-raised dark:hover:bg-slate-700 text-fg-muted dark:text-fg-muted text-xs transition-colors" title="Copy Full Webhook URL">
                                                <span x-show="copiedToken !== 'dev_{{ $device->id }}'">Copy URL</span>
                                                <span x-show="copiedToken === 'dev_{{ $device->id }}'" class="text-emerald-600 dark:text-emerald-400 font-semibold" x-cloak>✓ Copied</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            @php
                                $isPrivateLan = ! empty($device->ip_address)
                                    && filter_var($device->ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
                                $isCloudPrivateLan = $isPrivateLan && ! in_array(request()->getHost(), ['localhost', '127.0.0.1'], true);
                            @endphp

                            <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-line dark:border-line">
                                <form action="{{ route('app.devices.test', $device->id) }}" method="POST" class="flex-1 min-w-[95px]">
                                    @csrf
                                    <button type="submit" class="w-full py-2 px-2.5 rounded-xl bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg dark:border-line text-xs font-semibold transition-all cursor-pointer">
                                        {{ $isCloudPrivateLan ? 'Check Status' : 'Ping Test' }}
                                    </button>
                                </form>
                                @if(in_array($device->type, ['hikvision_facial', 'hikvision_turnstile'], true) && ! empty($device->ip_address))
                                    @if($isCloudPrivateLan)
                                        <span class="flex-[2] py-2 px-3 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 text-xs font-semibold text-center whitespace-nowrap">
                                            Direct Cloud Push Mode
                                        </span>
                                    @else
                                        <form action="{{ route('app.devices.sync', $device->id) }}" method="POST" class="flex-[2] flex items-center gap-1.5 min-w-[175px]">
                                            @csrf
                                            <select name="days" class="py-2 px-2 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-xs text-fg dark:text-white focus:outline-none">
                                                <option value="1">Today</option>
                                                <option value="3">3 Days</option>
                                                <option value="7">7 Days</option>
                                            </select>
                                            <button type="submit" class="flex-1 py-2 px-3 rounded-xl bg-teal-600 hover:bg-teal-500 text-white text-xs font-semibold transition-all cursor-pointer whitespace-nowrap">
                                                Sync Logs
                                            </button>
                                        </form>
                                    @endif
                                @endif
                                <form action="{{ route('app.devices.delete', $device->id) }}" method="POST" 
                                      data-confirm="Are you sure you want to remove biometric device '{{ addslashes($device->name) }}'? Automated check-in sync from this hardware terminal will be stopped." 
                                      data-confirm-title="Remove Biometric Device" 
                                      data-confirm-btn="Yes, Remove Device" 
                                      data-confirm-type="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="p-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 text-rose-600 dark:text-red-400 text-xs transition-all cursor-pointer" title="Delete Device">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="col-span-2 p-8 text-center bg-surface dark:bg-surface border border-line dark:border-line rounded-xl text-fg-muted text-xs space-y-2">
                            <p class="font-medium text-fg-muted dark:text-fg-muted">No biometric hardware terminals registered yet.</p>
                            <p>Click <strong class="text-teal-600 dark:text-teal-400 cursor-pointer" @click="showAddDeviceModal = true">+ Register Biometric Device</strong> to connect your eSSL fingerprint machines or Hikvision turnstiles.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Recent Biometric Access & Attendance Logs Table -->
            <div class="rounded-xl bg-surface dark:bg-surface border border-line dark:border-line overflow-hidden">
                <div class="p-5 border-b border-line dark:border-line bg-raised dark:bg-slate-950/40 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h4 class="text-xs font-semibold text-fg dark:text-white">Real-Time Access Control &amp; Biometric Punch Telemetry</h4>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">Live feed of device punches, membership access decisions, and turnstile events</p>
                    </div>
                    <span class="text-xs text-fg-muted font-mono">Showing latest {{ $accessLogs->count() }} records</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-raised dark:bg-slate-950/60 border-b border-line dark:border-line text-fg-muted dark:text-fg-muted text-xs">
                            <tr>
                                <th class="py-3 px-4">Event Time</th>
                                <th class="py-3 px-4">Member / User</th>
                                <th class="py-3 px-4">Device Terminal</th>
                                <th class="py-3 px-4">Direction</th>
                                <th class="py-3 px-4">Access Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line dark:divide-line text-fg-muted dark:text-fg-muted">
                            @forelse($accessLogs as $log)
                                @php
                                    $logMeta = is_array($log->metadata) ? $log->metadata : [];
                                    $machineName = $logMeta['machine_user_name'] ?? null;
                                    $machineEmpNo = $logMeta['machine_employee_no'] ?? $log->card_or_face_id ?? null;
                                    $verifyMode = $logMeta['verify_mode'] ?? null;
                                @endphp
                                <tr class="hover:bg-raised dark:hover:bg-raised">
                                    <td class="py-3.5 px-4 text-fg-muted dark:text-fg-muted font-mono text-xs whitespace-nowrap">
                                        {{ $log->event_time ? $log->event_time->format('d M Y, h:i:s A') : '-' }}
                                    </td>
                                    <td class="py-3.5 px-4">
                                        @if($log->member)
                                            <div class="font-semibold text-fg dark:text-white">{{ $log->member->full_name }}</div>
                                            <div class="text-xs text-fg-muted dark:text-fg-muted font-mono">
                                                {{ $log->member->member_code }}
                                                @if($verifyMode)
                                                    <span class="font-sans text-teal-600 dark:text-teal-400"> &bull; {{ $verifyMode }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <div class="font-semibold text-amber-600 dark:text-amber-400">
                                                {{ $machineName ?: 'Unknown / Unmapped User' }}
                                            </div>
                                            <div class="text-[11px] text-fg-muted font-mono">
                                                Machine ID: {{ $machineEmpNo ?: '—' }}
                                                @if($verifyMode)
                                                    <span class="font-sans"> &bull; {{ $verifyMode }}</span>
                                                @endif
                                            </div>
                                            @if($machineEmpNo && isset($deviceMapMembers) && $deviceMapMembers->isNotEmpty())
                                                <form action="{{ route('app.devices.logs.link', $log->id) }}" method="POST" class="mt-2 flex items-center gap-1.5 max-w-xs">
                                                    @csrf
                                                    <select name="member_id" required class="flex-1 py-1 px-2 rounded-lg bg-raised dark:bg-surface border border-line text-[11px] text-fg dark:text-white">
                                                        <option value="">Map to CRM member…</option>
                                                        @foreach($deviceMapMembers as $dm)
                                                            <option value="{{ $dm->id }}">{{ $dm->first_name }} {{ $dm->last_name }} ({{ $dm->member_code }})</option>
                                                        @endforeach
                                                    </select>
                                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-teal-600 hover:bg-teal-500 text-white text-[11px] font-semibold cursor-pointer">Map</button>
                                                </form>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 text-fg-muted dark:text-fg-muted">
                                        {{ $log->device->name ?? 'Direct Biometric Sync' }}
                                    </td>
                                    <td class="py-3.5 px-4 font-semibold text-amber-600 dark:text-amber-400 text-xs">
                                        {{ $log->event_type ?? 'PUNCH' }}
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $log->access_status === 'GRANTED' ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/25' : 'bg-rose-500/15 text-rose-600 dark:text-red-400 border border-rose-500/25' }}">
                                            {{ $log->access_status }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-8 text-center text-fg-muted">No hardware access logs recorded yet. Punches will appear here in real time.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 8: EMAIL & SMTP SETTINGS -->
        <!-- ========================================================================= -->
        @php
            $smtpData = $tenantSettings['smtp'] ?? [];
            $smtpEnabled = !empty($smtpData['enabled']) || !empty($smtpData['smtp_enabled']);
        @endphp
        <div x-show="tab === 'email_smtp'" x-cloak class="space-y-6" x-data="{
            customSmtpEnabled: {{ $smtpEnabled ? 'true' : 'false' }},
            showPassword: false
        }">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Main SMTP Config Form -->
                <div class="lg:col-span-2 p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-6">
                    <div class="flex items-center justify-between border-b border-line dark:border-line pb-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-indigo-500/10 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-sm font-semibold text-fg dark:text-white">Gym Outbound SMTP Configuration</h3>
                                <p class="text-xs text-fg-muted dark:text-fg-muted">Send transactional emails (member welcome, payment receipts, renewals) from your own custom domain email</p>
                            </div>
                        </div>
                    </div>

                    <form action="{{ route('app.settings.update') }}" method="POST" class="space-y-5 text-xs">
                        @csrf
                        <input type="hidden" name="active_tab" value="email_smtp">

                        <!-- Toggle Custom SMTP -->
                        <div class="p-4 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line flex items-center justify-between">
                            <div>
                                <h4 class="text-xs font-semibold text-fg dark:text-white mb-0.5">Enable Custom Gym SMTP Server</h4>
                                <p class="text-xs text-fg-muted dark:text-fg-muted">
                                    When enabled, member notifications and receipts are sent using your own mail server. If disabled, platform default server is used.
                                </p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="smtp_enabled" value="1" x-model="customSmtpEnabled" class="sr-only peer">
                                <div class="w-11 h-6 bg-slate-300 dark:bg-raised peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-surface after:border-line after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                            </label>
                        </div>

                        <div x-show="customSmtpEnabled" x-transition class="space-y-4 pt-2">
                            <!-- Host, Port, Encryption -->
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">SMTP Host *</label>
                                    <input type="text" name="mail_host" value="{{ old('mail_host', $smtpData['mail_host'] ?? '') }}" placeholder="e.g. smtp.gmail.com"
                                           class="w-full px-3.5 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white focus:border-accent focus:outline-none font-mono">
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">SMTP Port *</label>
                                    <input type="number" name="mail_port" value="{{ old('mail_port', $smtpData['mail_port'] ?? 587) }}" placeholder="587 / 465"
                                           class="w-full px-3.5 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white focus:border-accent focus:outline-none font-mono">
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Encryption Protocol *</label>
                                    <select name="mail_encryption" class="w-full px-3.5 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white focus:border-accent focus:outline-none cursor-pointer">
                                        <option value="tls" {{ ($smtpData['mail_encryption'] ?? 'tls') === 'tls' ? 'selected' : '' }}>TLS (Port 587 - Recommended)</option>
                                        <option value="ssl" {{ ($smtpData['mail_encryption'] ?? '') === 'ssl' ? 'selected' : '' }}>SSL (Port 465)</option>
                                        <option value="none" {{ ($smtpData['mail_encryption'] ?? '') === 'none' ? 'selected' : '' }}>None (Unencrypted)</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Username & Password -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">SMTP Username / Email *</label>
                                    <input type="text" name="mail_username" value="{{ old('mail_username', $smtpData['mail_username'] ?? '') }}" placeholder="e.g. notifications@yourgym.com"
                                           class="w-full px-3.5 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white focus:border-accent focus:outline-none">
                                </div>

                                <div>
                                    <div class="flex justify-between items-center mb-1.5">
                                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted">SMTP Password / App Password</label>
                                        <button type="button" @click="showPassword = !showPassword" class="text-xs text-fg-muted dark:text-fg-muted hover:text-fg dark:hover:text-white" x-text="showPassword ? 'Hide' : 'Show'"></button>
                                    </div>
                                    <input :type="showPassword ? 'text' : 'password'" name="mail_password" value="{{ old('mail_password', $smtpData['mail_password'] ?? '') }}" placeholder="••••••••••••••••"
                                           class="w-full px-3.5 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white focus:border-accent focus:outline-none font-mono">
                                </div>
                            </div>

                            <!-- From Address & From Name -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">From Email Address *</label>
                                    <input type="email" name="mail_from_address" value="{{ old('mail_from_address', $smtpData['mail_from_address'] ?? ($tenant->email ?? '')) }}" placeholder="e.g. contact@yourgym.com"
                                           class="w-full px-3.5 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white focus:border-accent focus:outline-none">
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">From Sender Name *</label>
                                    <input type="text" name="mail_from_name" value="{{ old('mail_from_name', $smtpData['mail_from_name'] ?? ($tenant->name ?? '')) }}" placeholder="e.g. PowerFit Gym"
                                           class="w-full px-3.5 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white focus:border-accent focus:outline-none">
                                </div>
                            </div>
                        </div>

                        <div class="flex justify-end pt-4 border-t border-line dark:border-line">
                            <button type="submit" class="px-6 py-2.5 rounded-xl bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all cursor-pointer ops-primary">
                                Save Gym SMTP Settings
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Test Connection & Setup Guide Side Cards -->
                <div class="space-y-6">
                    <!-- Test Connection Card -->
                    <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-4">
                        <div class="border-b border-line dark:border-line pb-3">
                            <h4 class="text-sm font-semibold text-fg dark:text-white flex items-center gap-2">
                                <span>🚀</span> Test Gym SMTP Mail
                            </h4>
                            <p class="text-xs text-fg-muted dark:text-fg-muted">Send an instant test email to verify your mail server configuration and logo branding.</p>
                        </div>

                        <form action="{{ route('app.settings.email.test') }}" method="POST" class="space-y-4 text-xs">
                            @csrf
                            <div>
                                <label class="block font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Recipient Email Address</label>
                                <input type="email" name="test_email" value="{{ auth()->user()->email }}" required class="w-full px-3.5 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white focus:border-accent focus:outline-none">
                            </div>

                            <button type="submit" class="w-full py-2.5 rounded-xl bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-white text-xs font-semibold transition-colors flex items-center justify-center gap-2 cursor-pointer dark:border-line">
                                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                <span>Send Test Email</span>
                            </button>
                        </form>
                    </div>

                    <!-- Setup Guide Box -->
                    <div class="p-5 rounded-xl bg-raised dark:bg-slate-900/60 border border-line dark:border-line space-y-3">
                        <h4 class="text-xs font-semibold text-fg dark:text-white flex items-center gap-2">
                            <span>💡</span> Quick SMTP Setup Tips
                        </h4>
                        <ul class="text-xs text-fg-muted dark:text-fg-muted space-y-2 leading-relaxed">
                            <li class="flex items-start gap-1.5">
                                <span class="text-indigo-600 dark:text-indigo-400 font-semibold">•</span>
                                <span><strong>Gmail / Google Workspace:</strong> Host: <code class="text-indigo-600 dark:text-indigo-300">smtp.gmail.com</code>, Port: <code class="text-indigo-600 dark:text-indigo-300">587</code> (TLS). Generate a 16-character <em>App Password</em> from your Google Security page.</span>
                            </li>
                            <li class="flex items-start gap-1.5">
                                <span class="text-indigo-600 dark:text-indigo-400 font-semibold">•</span>
                                <span><strong>Custom Domain (Hostinger/cPanel):</strong> Host: <code class="text-indigo-600 dark:text-indigo-300">smtp.hostinger.com</code> or <code class="text-indigo-600 dark:text-indigo-300">mail.yourdomain.com</code>, Port: <code class="text-indigo-600 dark:text-indigo-300">465</code> (SSL) or <code class="text-indigo-600 dark:text-indigo-300">587</code> (TLS).</span>
                            </li>
                            <li class="flex items-start gap-1.5">
                                <span class="text-indigo-600 dark:text-indigo-400 font-semibold">•</span>
                                <span><strong>Gym Logo in Emails:</strong> Upload your logo in the <em>Business Info</em> tab. It will automatically appear on all member welcome emails and invoice receipts.</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 9: INVOICE & RECEIPT TEMPLATE SETTINGS -->
        <!-- ========================================================================= -->
        <div x-show="tab === 'invoice_settings'" x-cloak class="space-y-6">
            <form action="{{ route('app.settings.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                @csrf
                <input type="hidden" name="active_tab" value="invoice_settings">
                <input type="hidden" name="invoice" value="1">

                @php
                    $inv = $tenantSettings['invoice'] ?? [];
                    $defaultTermsText = "1. Fees once paid are strictly non-refundable and non-transferable under any circumstances.\n2. Membership is non-transferable and valid exclusively for the registered individual and specified tenure.\n3. Members are required to carry clean training footwear, workout towel, and follow gym etiquette at all times.\n4. Management reserves the right to adjust facility operating hours and enforce safety protocols.\n5. Any unpaid dues must be cleared on or before the specified due date to maintain uninterrupted facility access.\n6. All memberships and personal training sessions must be utilized strictly within the stipulated validity period; unutilized sessions or duration will automatically lapse upon expiry.\n7. Members confirm they are medically fit for physical exercise, and management accepts no liability for any pre-existing health conditions, injuries, or emergencies during workouts.\n8. Members are solely responsible for their personal belongings, cash, and valuables, and management accepts no liability for any loss, theft, or damage within the facility or lockers.\n9. Gym equipment, weights, and accessories must be handled with care and re-racked after use, and any deliberate misuse or damage to facility property will be charged to the member.\n10. Management strictly enforces zero tolerance against misconduct, harassment, or rule violations, which will result in immediate termination of membership without refund.";
                @endphp

                <!-- 1. Invoice Header & Branding Details -->
                <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-5">
                    <div class="flex items-center justify-between border-b border-line dark:border-line pb-3.5">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-indigo-500/10 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            </div>
                            <div>
                                <h3 class="text-sm font-semibold text-fg dark:text-white">Invoice Header &amp; Branding Details</h3>
                                <p class="text-xs text-fg-muted dark:text-fg-muted">Configure how your gym name, address, and invoice badge appear at the top</p>
                            </div>
                        </div>

                        <a href="{{ route('app.payments.index') }}" target="_blank" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline flex items-center gap-1">
                            <span>View Payments &amp; Invoices</span>
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        </a>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Invoice Title / Badge</label>
                            <input type="text" name="invoice_title" value="{{ old('invoice_title', $inv['title'] ?? 'TAX INVOICE') }}"
                                   placeholder="e.g. TAX INVOICE"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-semibold focus:border-accent focus:outline-none">
                        </div>

                        <div>
                            @php
                                $gymCodePrefix = '#' . strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $tenant->name) ?: 'INV', 0, 3)) . '-';
                            @endphp
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Invoice No. Prefix</label>
                            <input type="text" name="invoice_prefix" value="{{ old('invoice_prefix', $inv['prefix'] ?? $gymCodePrefix) }}"
                                   placeholder="e.g. {{ $gymCodePrefix }}"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-mono font-semibold focus:border-accent focus:outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Payment Status Badge Label</label>
                            <input type="text" name="invoice_status_text" value="{{ old('invoice_status_text', $inv['status_text'] ?? 'PAID IN FULL') }}"
                                   placeholder="e.g. PAID IN FULL"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-semibold focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Gym Display Name on Invoice</label>
                            <input type="text" name="invoice_gym_name" value="{{ old('invoice_gym_name', $inv['gym_name'] ?? $tenant->name) }}"
                                   placeholder="e.g. {{ $tenant->name }}"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-semibold focus:border-accent focus:outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Official Website URL</label>
                            <input type="text" name="invoice_website" value="{{ old('invoice_website', $inv['website'] ?? ($tenant->website ?? '')) }}"
                                   placeholder="e.g. www.yourgym.com"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Official Phone / Helpline</label>
                            <input type="text" name="invoice_phone" value="{{ old('invoice_phone', $inv['phone'] ?? $tenant->phone) }}"
                                   placeholder="e.g. {{ $tenant->phone ?? '+91 98765 43210' }}"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Official Email Address</label>
                            <input type="email" name="invoice_email" value="{{ old('invoice_email', $inv['email'] ?? $tenant->email) }}"
                                   placeholder="e.g. {{ $tenant->email ?? 'contact@yourgym.com' }}"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Full Detailed Address (Printed on Invoice Header)</label>
                        <textarea name="invoice_address" rows="2"
                                  placeholder="Enter complete gym facility address to be printed on invoices..."
                                  class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">{{ old('invoice_address', $inv['address'] ?? $tenant->settings['address'] ?? $tenant->mainBranch?->address ?? $tenant->address) }}</textarea>
                    </div>
                </div>

                <!-- 2. Verification Box & Terms and Conditions -->
                <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-5">
                    <div class="flex items-center gap-2.5 border-b border-line dark:border-line pb-3.5">
                        <div class="w-8 h-8 rounded-xl bg-emerald-500/10 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-fg dark:text-white">Verification &amp; Terms &amp; Conditions</h3>
                            <p class="text-xs text-fg-muted dark:text-fg-muted">Manage payment verification status text and legal invoice terms</p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Payment Verification Status Text</label>
                        <input type="text" name="invoice_verification_text" value="{{ old('invoice_verification_text', $inv['verification_text'] ?? 'Verified & Recorded') }}"
                               placeholder="e.g. Verified & Recorded"
                               class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-semibold text-emerald-600 focus:border-accent focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Terms &amp; Conditions (One point per line)</label>
                        <textarea name="invoice_terms" rows="6"
                                  placeholder="Enter your gym policy and non-refundable terms..."
                                  class="w-full px-4 py-3 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs leading-relaxed focus:border-accent focus:outline-none font-mono">{{ old('invoice_terms', !empty($inv['terms']) ? $inv['terms'] : $defaultTermsText) }}</textarea>
                    </div>
                </div>

                <!-- 3. Footer, Helpline, Signature Seal & Tagline -->
                <div class="p-6 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-5">
                    <div class="flex items-center gap-2.5 border-b border-line dark:border-line pb-3.5">
                        <div class="w-8 h-8 rounded-xl bg-amber-500/10 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-fg dark:text-white">Footer, Official Seal &amp; Tagline Banner</h3>
                            <p class="text-xs text-fg-muted dark:text-fg-muted">Configure closing thank you message, helpline info, official seal, and bottom motto</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Thank You Heading Text</label>
                            <input type="text" name="invoice_thank_you" value="{{ old('invoice_thank_you', $inv['thank_you'] ?? ('Thank you for training with ' . $tenant->name . '!')) }}"
                                   placeholder="e.g. Thank you for training with {{ $tenant->name }}!"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-semibold focus:border-accent focus:outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Authorized Seal Label</label>
                            <input type="text" name="invoice_seal_text" value="{{ old('invoice_seal_text', $inv['seal_text'] ?? 'Authorized Signature / Seal') }}"
                                   placeholder="e.g. Authorized Signature / Seal"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-semibold focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Footer Helpline</label>
                            <input type="text" name="invoice_helpline" value="{{ old('invoice_helpline', $inv['helpline'] ?? $tenant->phone) }}"
                                   placeholder="e.g. {{ $tenant->phone ?? '+91 98765 43210' }}"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Footer Email</label>
                            <input type="email" name="invoice_footer_email" value="{{ old('invoice_footer_email', $inv['footer_email'] ?? $tenant->email) }}"
                                   placeholder="e.g. {{ $tenant->email ?? 'contact@yourgym.com' }}"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Footer Website</label>
                            <input type="text" name="invoice_footer_web" value="{{ old('invoice_footer_web', $inv['footer_web'] ?? ($tenant->website ?? '')) }}"
                                   placeholder="e.g. www.yourgym.com"
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <!-- Dual Uploads: 1. Official Seal / Stamp and 2. Authorized Signature -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
                        
                        <!-- Upload 1: Official Stamp / Seal -->
                        <div class="p-5 rounded-xl bg-raised dark:bg-slate-950/60 border border-line dark:border-line space-y-3">
                            <div class="flex items-center gap-2">
                                <span class="p-1.5 rounded-lg bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 font-semibold text-xs">🔴 1</span>
                                <h4 class="text-xs font-semibold text-fg dark:text-white">Official Gym Stamp / Seal (मुहर)</h4>
                            </div>

                            @if(!empty($inv['seal_url']))
                                <div class="flex items-center gap-3 p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line">
                                    <img src="{{ $inv['seal_url'] }}" alt="Current Stamp" class="h-16 w-16 object-contain rounded-lg p-1 bg-raised dark:bg-surface border border-line dark:border-line">
                                    <div class="space-y-1">
                                        <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 flex items-center gap-1">✓ Active Stamp Active</span>
                                        <label class="flex items-center gap-1.5 text-xs text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">
                                            <input type="checkbox" name="remove_invoice_seal" value="1" class="rounded text-rose-600">
                                            <span>Remove &amp; Use Default Vector Seal</span>
                                        </label>
                                    </div>
                                </div>
                            @endif

                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">
                                    {{ !empty($inv['seal_url']) ? 'Replace Stamp Image' : 'Upload Stamp / Seal Image (PNG / JPEG)' }}
                                </label>
                                <input type="file" name="invoice_seal" accept="image/png,image/jpeg,image/webp"
                                       class="w-full px-3.5 py-2 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg text-xs focus:border-accent focus:outline-none file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-900/40 dark:file:text-indigo-300">
                                <p class="text-xs text-fg-muted mt-1">Recommended: Transparent PNG image of your circular/square official gym rubber stamp.</p>
                            </div>
                        </div>

                        <!-- Upload 2: Authorized Signature -->
                        <div class="p-5 rounded-xl bg-raised dark:bg-slate-950/60 border border-line dark:border-line space-y-3">
                            <div class="flex items-center gap-2">
                                <span class="p-1.5 rounded-lg bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 font-semibold text-xs">✍️ 2</span>
                                <h4 class="text-xs font-semibold text-fg dark:text-white">Authorized Signatory Signature (साइन)</h4>
                            </div>

                            @if(!empty($inv['signature_url']))
                                <div class="flex items-center gap-3 p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line">
                                    <img src="{{ $inv['signature_url'] }}" alt="Current Signature" class="h-16 w-32 object-contain rounded-lg p-1 bg-surface border border-line dark:border-line">
                                    <div class="space-y-1">
                                        <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 flex items-center gap-1">✓ Signature Uploaded</span>
                                        <label class="flex items-center gap-1.5 text-xs text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">
                                            <input type="checkbox" name="remove_invoice_signature" value="1" class="rounded text-rose-600">
                                            <span>Remove Signature</span>
                                        </label>
                                    </div>
                                </div>
                            @endif

                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">
                                    {{ !empty($inv['signature_url']) ? 'Replace Signature Image' : 'Upload Signature Image (PNG / JPEG)' }}
                                </label>
                                <input type="file" name="invoice_signature" accept="image/png,image/jpeg,image/webp"
                                       class="w-full px-3.5 py-2 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg text-xs focus:border-accent focus:outline-none file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 dark:file:bg-emerald-900/40 dark:file:text-emerald-300">
                                <p class="text-xs text-fg-muted mt-1">Recommended: Clean PNG signature with transparent or white background.</p>
                            </div>
                        </div>

                    </div>

                    <!-- Bottom Tagline Banner -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Bottom Tagline Motto Banner</label>
                        <input type="text" name="invoice_tagline" value="{{ old('invoice_tagline', $inv['tagline'] ?? '') }}"
                               placeholder="e.g. SWEAT TODAY, SHINE TOMORROW"
                               class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs font-semibold focus:border-accent focus:outline-none">
                    </div>
                </div>

                <!-- Submit Button Bar -->
                <div class="flex items-center justify-end gap-3 pt-2">
                    <button type="submit"
                            class="px-8 py-3 rounded-xl hover:brightness-110 text-fg font-semibold text-sm transition-all cursor-pointer flex items-center gap-2 bg-surface border border-line">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        <span>Save Invoice Template Settings</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- ========================================================================= -->
        <!-- MODAL 1: ADD NEW BRANCH -->
        <!-- ========================================================================= -->
        <div x-show="showAddBranchModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4">
            <div @click.away="showAddBranchModal = false" class="w-full max-w-lg max-h-[90vh] overflow-y-auto bg-surface dark:bg-surface border border-line dark:border-line rounded-xl sm:rounded-xl space-y-0 text-fg dark:text-fg">
                <div class="p-4 sm:p-5 bg-indigo-50 dark:bg-indigo-600/10 border-b border-indigo-100 dark:border-indigo-500/20 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-500/15 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-semibold text-fg dark:text-white">Add New Branch Location</h3>
                            <p class="text-xs text-indigo-700 dark:text-indigo-300/80">Configure facility branch address and contact details</p>
                        </div>
                    </div>
                    <button type="button" @click="showAddBranchModal = false" class="p-1.5 text-fg-muted hover:text-fg-muted dark:hover:text-white rounded-lg cursor-pointer">✕</button>
                </div>

                <form action="{{ route('app.branches.store') }}" method="POST" class="p-4 sm:p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Branch Name *</label>
                        <input type="text" name="name" required placeholder="e.g. South Extension Branch" 
                               class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Branch Code</label>
                            <input type="text" name="code" placeholder="e.g. SOUTH01" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs font-mono focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Phone Number</label>
                            <input type="text" name="phone" placeholder="e.g. +91 98765 43210" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Email</label>
                            <input type="email" name="email" placeholder="branch@gym.com" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">City</label>
                            <input type="text" name="city" placeholder="e.g. New Delhi" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">State</label>
                            <input type="text" name="state" placeholder="e.g. Delhi" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Pin / Postal Code</label>
                            <input type="text" name="postal_code" placeholder="e.g. 110049" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Full Street Address</label>
                        <textarea name="address" rows="2" placeholder="e.g. Plot 42, 2nd Floor, Commercial Complex..." 
                                  class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none"></textarea>
                    </div>

                    <div class="pt-4 border-t border-line dark:border-line flex items-center justify-end gap-3">
                        <button type="button" @click="showAddBranchModal = false" 
                                class="px-4 py-2 rounded-xl bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-5 py-2 rounded-xl bg-accent hover:bg-accent text-accent-on text-xs font-semibold transition-all cursor-pointer ops-primary">
                            Save Branch
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- MODAL 2: EDIT BRANCH -->
        <!-- ========================================================================= -->
        <div x-show="showEditBranchModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4">
            <div @click.away="showEditBranchModal = false" class="w-full max-w-lg max-h-[90vh] overflow-y-auto bg-surface dark:bg-surface border border-line dark:border-line rounded-xl sm:rounded-xl space-y-0 text-fg dark:text-fg">
                <div class="p-4 sm:p-5 bg-indigo-50 dark:bg-indigo-600/10 border-b border-indigo-100 dark:border-indigo-500/20 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-500/15 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-semibold text-fg dark:text-white">Edit Branch</h3>
                            <p class="text-xs text-indigo-700 dark:text-indigo-300/80" x-text="'Modify settings for ' + editBranchData.name"></p>
                        </div>
                    </div>
                    <button type="button" @click="showEditBranchModal = false" class="p-1.5 text-fg-muted hover:text-fg-muted dark:hover:text-white rounded-lg cursor-pointer">✕</button>
                </div>

                <form :action="'{{ url('/app/branches') }}/' + editBranchData.id" method="POST" class="p-4 sm:p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Branch Name *</label>
                        <input type="text" name="name" required x-model="editBranchData.name" 
                                class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Branch Code *</label>
                            <input type="text" name="code" required x-model="editBranchData.code" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs font-mono focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Status *</label>
                            <select name="status" x-model="editBranchData.status" 
                                    class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none cursor-pointer">
                                <option value="ACTIVE">ACTIVE</option>
                                <option value="INACTIVE">INACTIVE</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Phone Number</label>
                            <input type="text" name="phone" x-model="editBranchData.phone" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Email</label>
                            <input type="email" name="email" x-model="editBranchData.email" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">City</label>
                            <input type="text" name="city" x-model="editBranchData.city" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">State</label>
                            <input type="text" name="state" x-model="editBranchData.state" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Full Street Address</label>
                        <textarea name="address" rows="2" x-model="editBranchData.address" 
                                  class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none"></textarea>
                    </div>

                    <div class="p-3.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line flex items-center justify-between">
                        <div>
                            <span class="text-xs font-semibold text-fg dark:text-white block">Primary / Main Gym Branch</span>
                            <span class="text-xs text-fg-muted dark:text-fg-muted">Set this location as the default primary location for your gym</span>
                        </div>
                        <input type="checkbox" name="is_main" value="1" x-model="editBranchData.is_main" 
                               class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 bg-surface dark:bg-surface border-line dark:border-line cursor-pointer">
                    </div>

                    <div class="pt-4 border-t border-line dark:border-line flex items-center justify-end gap-3">
                        <button type="button" @click="showEditBranchModal = false" 
                                class="px-4 py-2 rounded-xl bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-5 py-2 rounded-xl bg-accent hover:bg-accent text-accent-on text-xs font-semibold transition-all cursor-pointer ops-primary">
                            Update Branch
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- MODAL 3: REGISTER BIOMETRIC DEVICE -->
        <!-- ========================================================================= -->
        <div x-show="showAddDeviceModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4">
            <div @click.away="showAddDeviceModal = false" class="w-full max-w-lg max-h-[90vh] overflow-y-auto bg-surface dark:bg-surface border border-line dark:border-line rounded-xl sm:rounded-xl space-y-0 text-fg dark:text-fg">
                <div class="p-4 sm:p-5 bg-teal-50 dark:bg-teal-600/10 border-b border-teal-100 dark:border-teal-500/20 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-teal-500/15 dark:bg-teal-500/20 text-teal-600 dark:text-teal-400 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-semibold text-fg dark:text-white">Register Biometric Device</h3>
                            <p class="text-xs text-teal-700 dark:text-teal-300/80">Configure eSSL desktop agent, Hikvision terminal, or ZKTeco</p>
                        </div>
                    </div>
                    <button type="button" @click="showAddDeviceModal = false" class="p-1.5 text-fg-muted hover:text-fg-muted dark:hover:text-white rounded-lg cursor-pointer">✕</button>
                </div>

                <form action="{{ route('app.devices.store') }}" method="POST" class="p-4 sm:p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Device Name *</label>
                        <input type="text" name="name" required placeholder="e.g. Front Reception eSSL Fingerprint" 
                               class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-teal-500 focus:outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Device Type / Protocol *</label>
                            <select name="type" required 
                                    class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-teal-500 focus:outline-none cursor-pointer">
                                <option value="essl_desktop">eSSL Biometric (Desktop Middleware / LAN)</option>
                                <option value="hikvision_facial">Hikvision Face Terminal (DS-K1T343 Series / ISAPI)</option>
                                <option value="hikvision_turnstile">Hikvision Turnstile Barrier Gate</option>
                                <option value="zkteco_biometric">ZKTeco / Realtime Biometric Push</option>
                                <option value="rfid_reader">RFID Card / NFC Reader</option>
                                <option value="qr_scanner">Dynamic QR Scanner</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Hardware Model</label>
                            <input type="text" name="model" placeholder="e.g. SilkBio-101 / DS-K1T341" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-teal-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Branch Location *</label>
                            <select name="branch_id" required 
                                    class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-teal-500 focus:outline-none cursor-pointer">
                                @foreach($branches as $b)
                                    <option value="{{ $b->id }}">{{ $b->name }} ({{ $b->code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Access Direction *</label>
                            <select name="direction" required 
                                    class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-teal-500 focus:outline-none cursor-pointer">
                                <option value="in">Entry Only (Punch In)</option>
                                <option value="out">Exit Only (Punch Out)</option>
                                <option value="both">Both (Bi-Directional Entry/Exit)</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">LAN IP Address (Optional)</label>
                            <input type="text" name="ip_address" placeholder="192.168.1.201" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs font-mono focus:border-teal-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Port</label>
                            <input type="number" name="port" value="80" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs font-mono focus:border-teal-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Device Username (ISAPI)</label>
                            <input type="text" name="username" value="admin" placeholder="admin" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs font-mono focus:border-teal-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Device Password (ISAPI)</label>
                            <input type="password" name="password" placeholder="Hikvision device password" 
                                   class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs font-mono focus:border-teal-500 focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">Machine Serial / Identifier</label>
                        <input type="text" name="serial_number" placeholder="e.g. ESSL-SN-9988123" 
                               class="w-full px-4 py-2.5 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs font-mono focus:border-teal-500 focus:outline-none">
                    </div>

                    <div class="pt-4 border-t border-line dark:border-line flex items-center justify-end gap-3">
                        <button type="button" @click="showAddDeviceModal = false" 
                                class="px-4 py-2 rounded-xl bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-5 py-2 rounded-xl bg-teal-600 hover:bg-teal-500 text-white text-xs font-semibold transition-all cursor-pointer">
                            Register Device
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</x-app-layout>
