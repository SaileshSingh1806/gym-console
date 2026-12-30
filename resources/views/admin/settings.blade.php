<x-admin-layout header="Platform settings">
<div class="gdh-admin space-y-6" x-data="{ 
    activeTab: '{{ $errors->has('google_site_verification') ? 'seo' : session('activeTab', request('tab', 'general')) }}',
    showSmtpPassword: false,
    showRazorpaySecret: false,
    showGeminiKey: false,
    showCurrentPassword: false,
    showNewPassword: false,
    showConfirmPassword: false,
    geminiApiKey: '{{ $settings['gemini_api_key'] ?? config('services.gemini.api_key', '') }}',
    geminiModel: '{{ $settings['gemini_model'] ?? config('services.gemini.model', 'gemini-1.5-flash') }}',
    testingGemini: false,
    geminiTestStatus: null,
    geminiTestMsg: '',
    logoPreview: '{{ $settings['logo_url'] ?? '' }}',
    faviconPreview: '{{ $settings['favicon_url'] ?? '' }}',
    ogPreview: '{{ $settings['og_image_url'] ?? '' }}',
    handleFileSelect(event, target) {
        const file = event.target.files[0];
        if (file) {
            this[target] = URL.createObjectURL(file);
        }
    },
    async testGemini() {
        this.testingGemini = true;
        this.geminiTestStatus = null;
        this.geminiTestMsg = '';
        try {
            const res = await fetch('{{ route('admin.settings.gemini.test') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    gemini_api_key: this.geminiApiKey,
                    gemini_model: this.geminiModel
                })
            });
            const data = await res.json();
            this.geminiTestStatus = data.success ? 'success' : 'error';
            this.geminiTestMsg = data.message || (data.success ? 'Google Gemini AI connected successfully!' : 'Connection failed');
        } catch (e) {
            this.geminiTestStatus = 'error';
            this.geminiTestMsg = 'Network error or unable to reach server.';
        } finally {
            this.testingGemini = false;
        }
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
        .gdh-admin .ad-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: var(--ad-text); color: var(--ad-surface);
            border: 1px solid var(--ad-text); border-radius: 10px;
            padding: 9px 16px; font-size: 13px; font-weight: 600;
            transition: opacity 0.15s ease;
        }
        .gdh-admin .ad-primary:hover { opacity: 0.88; }
        .gdh-admin .ad-secondary {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            background: transparent; color: var(--ad-text);
            border: 1px solid var(--ad-line); border-radius: 10px;
            padding: 8px 14px; font-size: 12px; font-weight: 500;
            transition: background-color 0.15s ease;
        }
        .gdh-admin .ad-secondary:hover { background: var(--ad-hover); }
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
        .gdh-admin .ad-tabbar {
            display: flex; flex-wrap: wrap; gap: 6px;
            padding: 6px; border-radius: 14px;
            background: var(--ad-surface); border: 1px solid var(--ad-line);
        }
        .gdh-admin .ad-tabbtn {
            display: inline-flex; align-items: center; gap: 7px;
            padding: 7px 13px; border-radius: 9px; font-size: 12px; font-weight: 500;
            color: var(--ad-muted); transition: all 0.15s ease; cursor: pointer;
        }
        .gdh-admin .ad-tabbtn:hover { background: var(--ad-hover); color: var(--ad-text); }
        .gdh-admin .ad-tabbtn.is-active {
            background: var(--ad-text); color: var(--ad-surface); font-weight: 600;
        }
    </style>

    <!-- Header -->
    <div>
        <h1 class="text-xl font-semibold tracking-tight" style="color: var(--ad-text);">{{ __('Global Platform Settings') }}</h1>
        <p class="text-sm mt-0.5" style="color: var(--ad-muted);">{{ __('Configure platform branding, mail transport, Razorpay billing, SEO, Gemini AI, and account security.') }}</p>
    </div>

    <!-- Navigation Tabs -->
    <div class="ad-tabbar" role="group" aria-label="Platform settings sections">
        <button type="button" @click="activeTab = 'general'" class="ad-tabbtn" :class="{ 'is-active': activeTab === 'general' }">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
            <span>General & Branding</span>
        </button>
        <button type="button" @click="activeTab = 'email'" class="ad-tabbtn" :class="{ 'is-active': activeTab === 'email' }">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
            <span>Email / SMTP</span>
        </button>
        <button type="button" @click="activeTab = 'payment'" class="ad-tabbtn" :class="{ 'is-active': activeTab === 'payment' }">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            <span>Razorpay Payments</span>
        </button>
        <button type="button" @click="activeTab = 'seo'" class="ad-tabbtn" :class="{ 'is-active': activeTab === 'seo' }">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <span>Site SEO & Analytics</span>
        </button>
        <button type="button" @click="activeTab = 'ai'" class="ad-tabbtn" :class="{ 'is-active': activeTab === 'ai' }">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            <span>AI & Google Gemini</span>
            @if(!empty($settings['gemini_api_key']) || !empty(config('services.gemini.api_key')))
                <span class="px-1.5 py-0.5 rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 text-[9px] font-semibold">ACTIVE</span>
            @endif
        </button>
        <button type="button" @click="activeTab = 'security'" class="ad-tabbtn" :class="{ 'is-active': activeTab === 'security' }">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            <span>Security & Password</span>
        </button>
    </div>

    <!-- TAB 1: General & Branding -->
    <div x-show="activeTab === 'general'" class="space-y-5" x-cloak>
        <form action="{{ route('admin.settings.general') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <div class="ad-panel p-6 space-y-5">
                <div class="pb-4 border-b" style="border-color: var(--ad-line);">
                    <h3 class="text-base font-semibold" style="color: var(--ad-text);">Platform Identity & Brand Assets</h3>
                    <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Configure your platform name, tagline, logo, and favicon.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="ad-label">Platform / App Name *</label>
                        <input type="text" name="app_name" value="{{ old('app_name', $settings['app_name'] ?? 'GymDeskHub') }}" required class="ad-input">
                        <span class="text-[11px] block mt-1" style="color: var(--ad-muted);">Displayed in browser title, header navbar, and invoices.</span>
                    </div>
                    <div>
                        <label class="ad-label">Platform Tagline</label>
                        <input type="text" name="app_tagline" value="{{ old('app_tagline', $settings['app_tagline'] ?? '') }}" class="ad-input">
                        <span class="text-[11px] block mt-1" style="color: var(--ad-muted);">Short branding slogan for marketing pages.</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="p-4 rounded-xl border space-y-3" style="border-color: var(--ad-line);">
                        <label class="ad-label mb-0">Platform Logo (Main Header)</label>
                        <div class="flex items-center gap-4">
                            <div class="w-16 h-16 rounded-xl border flex items-center justify-center overflow-hidden shrink-0" style="border-color: var(--ad-line);">
                                <template x-if="logoPreview">
                                    <img :src="logoPreview" alt="Logo Preview" class="max-h-full max-w-full object-contain p-1.5">
                                </template>
                                <template x-if="!logoPreview">
                                    <span class="text-[10px] font-medium" style="color: var(--ad-muted);">NO LOGO</span>
                                </template>
                            </div>
                            <div class="space-y-2 flex-1 min-w-0">
                                <input type="file" name="logo" @change="handleFileSelect($event, 'logoPreview')" accept="image/*" class="block w-full text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium cursor-pointer" style="color: var(--ad-muted);">
                                <input type="text" name="logo_url" value="{{ old('logo_url', $settings['logo_url'] ?? '') }}" @input="logoPreview = $event.target.value" placeholder="Or enter direct Logo Image URL..." class="ad-input text-xs">
                            </div>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl border space-y-3" style="border-color: var(--ad-line);">
                        <label class="ad-label mb-0">Platform Favicon (Browser Tab Icon)</label>
                        <div class="flex items-center gap-4">
                            <div class="w-16 h-16 rounded-xl border flex items-center justify-center overflow-hidden shrink-0" style="border-color: var(--ad-line);">
                                <template x-if="faviconPreview">
                                    <img :src="faviconPreview" alt="Favicon Preview" class="w-8 h-8 object-contain">
                                </template>
                                <template x-if="!faviconPreview">
                                    <span class="text-[10px] font-medium" style="color: var(--ad-muted);">NO ICON</span>
                                </template>
                            </div>
                            <div class="space-y-2 flex-1 min-w-0">
                                <input type="file" name="favicon" @change="handleFileSelect($event, 'faviconPreview')" accept=".ico,.png,.svg,.jpg,.jpeg" class="block w-full text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium cursor-pointer" style="color: var(--ad-muted);">
                                <input type="text" name="favicon_url" value="{{ old('favicon_url', $settings['favicon_url'] ?? '') }}" @input="faviconPreview = $event.target.value" placeholder="Or enter direct Favicon URL..." class="ad-input text-xs">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="ad-panel p-6 space-y-5">
                <div class="pb-4 border-b" style="border-color: var(--ad-line);">
                    <h3 class="text-base font-semibold" style="color: var(--ad-text);">Contact & Localization Settings</h3>
                    <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Default currency, timezone, and customer support channels.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label class="ad-label">Support Email *</label>
                        <input type="email" name="support_email" value="{{ old('support_email', $settings['support_email'] ?? 'support@gymdeskhub.com') }}" required class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">Support Phone</label>
                        <input type="text" name="support_phone" value="{{ old('support_phone', $settings['support_phone'] ?? '+91 99749 95179') }}" class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">Default Currency *</label>
                        <select name="default_currency" class="ad-input">
                            <option value="INR" {{ ($settings['default_currency'] ?? 'INR') === 'INR' ? 'selected' : '' }}>INR (₹) - Indian Rupee</option>
                            <option value="USD" {{ ($settings['default_currency'] ?? '') === 'USD' ? 'selected' : '' }}>USD ($) - US Dollar</option>
                            <option value="EUR" {{ ($settings['default_currency'] ?? '') === 'EUR' ? 'selected' : '' }}>EUR (€) - Euro</option>
                            <option value="GBP" {{ ($settings['default_currency'] ?? '') === 'GBP' ? 'selected' : '' }}>GBP (£) - British Pound</option>
                            <option value="AED" {{ ($settings['default_currency'] ?? '') === 'AED' ? 'selected' : '' }}>AED (د.إ) - UAE Dirham</option>
                            <option value="CAD" {{ ($settings['default_currency'] ?? '') === 'CAD' ? 'selected' : '' }}>CAD ($) - Canadian Dollar</option>
                            <option value="AUD" {{ ($settings['default_currency'] ?? '') === 'AUD' ? 'selected' : '' }}>AUD ($) - Australian Dollar</option>
                            <option value="SAR" {{ ($settings['default_currency'] ?? '') === 'SAR' ? 'selected' : '' }}>SAR (﷼) - Saudi Riyal</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">Platform Timezone *</label>
                        <select name="default_timezone" class="ad-input">
                            <option value="Asia/Kolkata" {{ ($settings['default_timezone'] ?? 'Asia/Kolkata') === 'Asia/Kolkata' ? 'selected' : '' }}>Asia/Kolkata (IST +5:30)</option>
                            <option value="UTC" {{ ($settings['default_timezone'] ?? '') === 'UTC' ? 'selected' : '' }}>UTC</option>
                            <option value="America/New_York" {{ ($settings['default_timezone'] ?? '') === 'America/New_York' ? 'selected' : '' }}>America/New York (EST/EDT)</option>
                            <option value="America/Los_Angeles" {{ ($settings['default_timezone'] ?? '') === 'America/Los_Angeles' ? 'selected' : '' }}>America/Los Angeles (PST/PDT)</option>
                            <option value="Europe/London" {{ ($settings['default_timezone'] ?? '') === 'Europe/London' ? 'selected' : '' }}>Europe/London (GMT/BST)</option>
                            <option value="Europe/Paris" {{ ($settings['default_timezone'] ?? '') === 'Europe/Paris' ? 'selected' : '' }}>Europe/Paris (CET/CEST)</option>
                            <option value="Asia/Dubai" {{ ($settings['default_timezone'] ?? '') === 'Asia/Dubai' ? 'selected' : '' }}>Asia/Dubai (GST +4)</option>
                            <option value="Asia/Singapore" {{ ($settings['default_timezone'] ?? '') === 'Asia/Singapore' ? 'selected' : '' }}>Asia/Singapore (SGT +8)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="ad-label">Footer Copyright Text</label>
                    <input type="text" name="footer_copyright" value="{{ old('footer_copyright', $settings['footer_copyright'] ?? '© '.date('Y').' GymDeskHub. All rights reserved.') }}" class="ad-input">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="ad-primary w-full sm:w-auto">Save General Settings</button>
            </div>
        </form>
    </div>

    <!-- TAB 2: Email / SMTP -->
    <div x-show="activeTab === 'email'" class="space-y-5" x-cloak>
        <form action="{{ route('admin.settings.email') }}" method="POST" class="space-y-5">
            @csrf
            <div class="ad-panel p-6 space-y-5">
                <div class="pb-4 border-b" style="border-color: var(--ad-line);">
                    <h3 class="text-base font-semibold" style="color: var(--ad-text);">Email delivery (SMTP)</h3>
                    <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Configure the mail transport used for receipts, password resets, and alerts.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="ad-label">Mail Mailer Engine *</label>
                        <select name="mail_mailer" class="ad-input">
                            <option value="smtp" {{ ($settings['mail_mailer'] ?? 'smtp') === 'smtp' ? 'selected' : '' }}>SMTP (Recommended)</option>
                            <option value="sendmail" {{ ($settings['mail_mailer'] ?? '') === 'sendmail' ? 'selected' : '' }}>Sendmail</option>
                            <option value="log" {{ ($settings['mail_mailer'] ?? '') === 'log' ? 'selected' : '' }}>Log Driver (Testing / Dev)</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">SMTP Host *</label>
                        <input type="text" name="mail_host" value="{{ old('mail_host', $settings['mail_host'] ?? 'smtp.gmail.com') }}" required placeholder="smtp.gmail.com" class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">SMTP Port *</label>
                        <input type="number" name="mail_port" value="{{ old('mail_port', $settings['mail_port'] ?? '587') }}" required placeholder="587" class="ad-input tabular-nums">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="ad-label">SMTP Username</label>
                        <input type="text" name="mail_username" value="{{ old('mail_username', $settings['mail_username'] ?? '') }}" placeholder="apikey or admin@domain.com" class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">SMTP Password / App Secret</label>
                        <div class="relative">
                            <input :type="showSmtpPassword ? 'text' : 'password'" name="mail_password" value="{{ old('mail_password', $settings['mail_password'] ?? '') }}" placeholder="••••••••••••" class="ad-input pr-12">
                            <button type="button" @click="showSmtpPassword = !showSmtpPassword" class="absolute right-3 top-2.5 text-xs font-medium cursor-pointer" style="color: var(--ad-muted);" x-text="showSmtpPassword ? 'Hide' : 'Show'"></button>
                        </div>
                    </div>
                    <div>
                        <label class="ad-label">Encryption Protocol *</label>
                        <select name="mail_encryption" class="ad-input">
                            <option value="tls" {{ ($settings['mail_encryption'] ?? 'tls') === 'tls' ? 'selected' : '' }}>TLS (Port 587)</option>
                            <option value="ssl" {{ ($settings['mail_encryption'] ?? '') === 'ssl' ? 'selected' : '' }}>SSL (Port 465)</option>
                            <option value="none" {{ ($settings['mail_encryption'] ?? '') === 'none' ? 'selected' : '' }}>None</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">From Email Address *</label>
                        <input type="email" name="mail_from_address" value="{{ old('mail_from_address', $settings['mail_from_address'] ?? 'noreply@gymdeskhub.com') }}" required class="ad-input">
                    </div>
                    <div>
                        <label class="ad-label">From Sender Name *</label>
                        <input type="text" name="mail_from_name" value="{{ old('mail_from_name', $settings['mail_from_name'] ?? 'GymDeskHub Platform') }}" required class="ad-input">
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="ad-primary w-full sm:w-auto">Save Email Settings</button>
            </div>
        </form>

        <div class="ad-panel p-6 space-y-4">
            <div class="pb-3 border-b" style="border-color: var(--ad-line);">
                <h4 class="text-sm font-semibold" style="color: var(--ad-text);">Send Test Diagnostic Email</h4>
                <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Verify your SMTP credentials by dispatching a live test email.</p>
            </div>

            <form action="{{ route('admin.settings.email.test') }}" method="POST" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                @csrf
                <div class="flex-1 sm:max-w-md">
                    <input type="email" name="test_email" value="{{ auth()->user()->email }}" required placeholder="recipient@example.com" class="ad-input">
                </div>
                <button type="submit" class="ad-secondary">Send Diagnostic Email</button>
            </form>
        </div>
    </div>

    <!-- TAB 3: Razorpay Payments -->
    <div x-show="activeTab === 'payment'" class="space-y-5" x-cloak>
        <form action="{{ route('admin.settings.payment') }}" method="POST" class="space-y-5">
            @csrf
            <div class="ad-panel p-6 space-y-5">
                <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                    <div>
                        <h3 class="text-base font-semibold" style="color: var(--ad-text);">Razorpay Payment Gateway</h3>
                        <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Primary gateway for subscription plans and renewal invoices.</p>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--ad-text);">
                        <input type="checkbox" name="razorpay_enabled" value="1" {{ !empty($settings['razorpay_enabled']) ? 'checked' : '' }} class="rounded border-zinc-400">
                        <span>Enabled</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label class="ad-label">Razorpay Environment</label>
                        <select name="razorpay_mode" class="ad-input">
                            <option value="sandbox" {{ ($settings['razorpay_mode'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Test / Sandbox</option>
                            <option value="live" {{ ($settings['razorpay_mode'] ?? '') === 'live' ? 'selected' : '' }}>Live / Production</option>
                        </select>
                    </div>
                    <div>
                        <label class="ad-label">Razorpay Key ID</label>
                        <input type="text" name="razorpay_key_id" value="{{ old('razorpay_key_id', $settings['razorpay_key_id'] ?? '') }}" placeholder="rzp_test_..." class="ad-input font-mono">
                    </div>
                    <div>
                        <label class="ad-label">Razorpay Key Secret</label>
                        <div class="relative">
                            <input :type="showRazorpaySecret ? 'text' : 'password'" name="razorpay_key_secret" value="" placeholder="••••••••••••" class="ad-input font-mono pr-12">
                            <button type="button" @click="showRazorpaySecret = !showRazorpaySecret" class="absolute right-3 top-2.5 text-xs font-medium cursor-pointer" style="color: var(--ad-muted);" x-text="showRazorpaySecret ? 'Hide' : 'Show'"></button>
                        </div>
                    </div>
                    <div>
                        <label class="ad-label">Webhook Secret</label>
                        <input type="text" name="razorpay_webhook_secret" value="" placeholder="whsec_..." class="ad-input font-mono">
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="ad-primary w-full sm:w-auto">Save Razorpay Payments</button>
            </div>
        </form>
    </div>

    <!-- TAB 4: Site SEO & Analytics -->
    <div x-show="activeTab === 'seo'" class="space-y-5" x-cloak>
        <form action="{{ route('admin.settings.seo') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <div class="ad-panel p-6 space-y-5">
                <div class="pb-4 border-b" style="border-color: var(--ad-line);">
                    <h3 class="text-base font-semibold" style="color: var(--ad-text);">Search and social sharing</h3>
                    <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Configure global search meta tags, OpenGraph cards, and analytics pixels.</p>
                </div>

                <div>
                    <label class="ad-label">Global Meta Title *</label>
                    <input type="text" name="meta_title" value="{{ old('meta_title', $settings['meta_title'] ?? 'GymDeskHub - Complete Gym Management Platform') }}" required class="ad-input">
                </div>

                <div>
                    <label class="ad-label">Meta Description *</label>
                    <textarea name="meta_description" rows="3" required class="ad-input">{{ old('meta_description', $settings['meta_description'] ?? 'Complete gym membership management, biometric access control with Hikvision, POS billing, and multi-branch management console.') }}</textarea>
                </div>

                <div>
                    <label class="ad-label">Meta Keywords</label>
                    <input type="text" name="meta_keywords" value="{{ old('meta_keywords', $settings['meta_keywords'] ?? 'gym software, gym management platform, gym attendance system, biometric access control') }}" class="ad-input">
                </div>

                <div>
                    <label for="google_site_verification" class="ad-label">Google Search Console verification</label>
                    <input id="google_site_verification" name="google_site_verification" class="ad-input" maxlength="255"
                           value="{{ old('google_site_verification', $settings['google_site_verification'] ?? '') }}"
                           pattern="[A-Za-z0-9_-]+" aria-describedby="verification-help">
                    <p id="verification-help" class="text-sm mt-2">Paste only the content value from the HTML verification tag. It appears on the homepage.</p>
                    @error('google_site_verification') <p role="alert">{{ $message }}</p> @enderror
                </div>

                <div class="p-4 rounded-xl border space-y-3" style="border-color: var(--ad-line);">
                    <label class="ad-label mb-0">OpenGraph Social Share Image (1200x630px recommended)</label>
                    <div class="flex items-center gap-4">
                        <div class="w-28 h-16 rounded-lg border flex items-center justify-center overflow-hidden shrink-0" style="border-color: var(--ad-line);">
                            <template x-if="ogPreview">
                                <img :src="ogPreview" alt="OG Preview" class="max-h-full max-w-full object-cover">
                            </template>
                            <template x-if="!ogPreview">
                                <span class="text-[10px] font-medium" style="color: var(--ad-muted);">1200x630 OG</span>
                            </template>
                        </div>
                        <div class="space-y-2 flex-1 min-w-0">
                            <input type="file" name="og_image" @change="handleFileSelect($event, 'ogPreview')" accept="image/*" class="block w-full text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium cursor-pointer" style="color: var(--ad-muted);">
                            <input type="text" name="og_image_url" value="{{ old('og_image_url', $settings['og_image_url'] ?? '') }}" @input="ogPreview = $event.target.value" placeholder="Or enter direct Social Image URL..." class="ad-input text-xs">
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">Google Analytics Measurement ID</label>
                        <input type="text" name="google_analytics_id" value="{{ old('google_analytics_id', $settings['google_analytics_id'] ?? '') }}" placeholder="G-XXXXXXXXXX" class="ad-input font-mono">
                    </div>
                    <div>
                        <label class="ad-label">Facebook Pixel ID</label>
                        <input type="text" name="facebook_pixel_id" value="{{ old('facebook_pixel_id', $settings['facebook_pixel_id'] ?? '') }}" placeholder="123456789012345" class="ad-input font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="ad-label">Custom Header Scripts (Inside &lt;head&gt;)</label>
                        <textarea name="custom_header_scripts" rows="4" placeholder="<script>...</script>" class="ad-input font-mono">{{ old('custom_header_scripts', $settings['custom_header_scripts'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="ad-label">Custom Footer Scripts (Before &lt;/body&gt;)</label>
                        <textarea name="custom_footer_scripts" rows="4" placeholder="<script>...</script>" class="ad-input font-mono">{{ old('custom_footer_scripts', $settings['custom_footer_scripts'] ?? '') }}</textarea>
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="ad-primary w-full sm:w-auto">Save SEO & Analytics</button>
            </div>
        </form>
    </div>

    <!-- TAB 5: AI & Google Gemini -->
    <div x-show="activeTab === 'ai'" class="space-y-5" x-cloak>
        <form action="{{ route('admin.settings.ai') }}" method="POST" class="space-y-5">
            @csrf
            <div class="ad-panel p-6 space-y-5">
                <div class="flex items-center justify-between pb-4 border-b" style="border-color: var(--ad-line);">
                    <div>
                        <h3 class="text-base font-semibold" style="color: var(--ad-text);">Google Gemini AI Platform</h3>
                        <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Powers AI Diet Generation, Workout Routine Planner, and Smart Gym Assistant.</p>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-medium cursor-pointer" style="color: var(--ad-text);">
                        <input type="checkbox" name="gemini_enabled" value="1" {{ !empty($settings['gemini_enabled']) ? 'checked' : '' }} class="rounded border-zinc-400">
                        <span>Enabled</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="ad-label">Google Gemini API Key *</label>
                        <div class="relative">
                            <input :type="showGeminiKey ? 'text' : 'password'" name="gemini_api_key" x-model="geminiApiKey" placeholder="AIzaSy..." class="ad-input font-mono pr-12">
                            <button type="button" @click="showGeminiKey = !showGeminiKey" class="absolute right-3 top-2.5 text-xs font-medium cursor-pointer" style="color: var(--ad-muted);" x-text="showGeminiKey ? 'Hide' : 'Show'"></button>
                        </div>
                        <span class="text-[11px] block mt-1" style="color: var(--ad-muted);">Get your API key from Google AI Studio (aistudio.google.com).</span>
                    </div>
                    <div>
                        <label class="ad-label">AI Foundation Model *</label>
                        <select name="gemini_model" x-model="geminiModel" class="ad-input">
                            <option value="gemini-1.5-flash">Gemini 1.5 Flash (Ultra Fast & Recommended)</option>
                            <option value="gemini-1.5-pro">Gemini 1.5 Pro (Complex Reasoning & Deep Diet Plans)</option>
                            <option value="gemini-2.0-flash-exp">Gemini 2.0 Flash Experimental</option>
                            <option value="gemini-2.5-flash">Gemini 2.5 Flash</option>
                        </select>
                    </div>
                </div>

                <div class="p-4 rounded-xl border flex flex-col sm:flex-row sm:items-center justify-between gap-4" style="border-color: var(--ad-line);">
                    <div>
                        <h4 class="text-sm font-semibold" style="color: var(--ad-text);">Real-Time Gemini API Health Test</h4>
                        <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Performs a live handshake with Google Gemini endpoints.</p>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                        <template x-if="geminiTestStatus === 'success'">
                            <span class="ad-pill text-emerald-600 dark:text-emerald-400" x-text="geminiTestMsg"></span>
                        </template>
                        <template x-if="geminiTestStatus === 'error'">
                            <span class="ad-pill text-red-600 dark:text-red-400" x-text="geminiTestMsg"></span>
                        </template>
                        <button type="button" @click="testGemini()" :disabled="testingGemini" class="ad-secondary">
                            <span x-text="testingGemini ? 'Testing...' : 'Test Connection'"></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="ad-primary w-full sm:w-auto">Save Gemini AI Settings</button>
            </div>
        </form>
    </div>

    <!-- TAB 6: Security & Password -->
    <div x-show="activeTab === 'security'" class="space-y-5" x-cloak>
        <form action="{{ route('admin.settings.password') }}" method="POST" class="space-y-5">
            @csrf
            <div class="ad-panel p-6 space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b" style="border-color: var(--ad-line);">
                    <div>
                        <h3 class="text-base font-semibold" style="color: var(--ad-text);">Super Admin Security & Password</h3>
                        <p class="text-xs mt-0.5" style="color: var(--ad-muted);">Change your master Super Admin login password securely.</p>
                    </div>
                    <span class="ad-pill">{{ auth()->user()->email }}</span>
                </div>

                <div class="p-4 rounded-xl border flex flex-wrap items-center justify-between gap-4" style="border-color: var(--ad-line);">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-full border flex items-center justify-center font-semibold text-sm" style="border-color: var(--ad-line); color: var(--ad-text);">
                            {{ substr(auth()->user()->name, 0, 1) }}
                        </div>
                        <div>
                            <div class="text-sm font-semibold" style="color: var(--ad-text);">{{ auth()->user()->name }}</div>
                            <div class="text-xs" style="color: var(--ad-muted);">{{ auth()->user()->email }}</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="ad-pill font-mono">SUPER_ADMIN</span>
                        <span class="ad-pill text-emerald-600 dark:text-emerald-400">ACTIVE</span>
                    </div>
                </div>

                <div class="space-y-4 max-w-xl">
                    <div>
                        <label class="ad-label">Current Password *</label>
                        <div class="relative">
                            <input :type="showCurrentPassword ? 'text' : 'password'" name="current_password" required placeholder="Enter current master password" class="ad-input pr-12">
                            <button type="button" @click="showCurrentPassword = !showCurrentPassword" class="absolute right-3 top-2.5 text-xs font-medium cursor-pointer" style="color: var(--ad-muted);" x-text="showCurrentPassword ? 'Hide' : 'Show'"></button>
                        </div>
                    </div>
                    <div>
                        <label class="ad-label">New Master Password *</label>
                        <div class="relative">
                            <input :type="showNewPassword ? 'text' : 'password'" name="password" required minlength="8" placeholder="Minimum 8 characters" class="ad-input pr-12">
                            <button type="button" @click="showNewPassword = !showNewPassword" class="absolute right-3 top-2.5 text-xs font-medium cursor-pointer" style="color: var(--ad-muted);" x-text="showNewPassword ? 'Hide' : 'Show'"></button>
                        </div>
                    </div>
                    <div>
                        <label class="ad-label">Confirm New Password *</label>
                        <div class="relative">
                            <input :type="showConfirmPassword ? 'text' : 'password'" name="password_confirmation" required minlength="8" placeholder="Re-enter new password" class="ad-input pr-12">
                            <button type="button" @click="showConfirmPassword = !showConfirmPassword" class="absolute right-3 top-2.5 text-xs font-medium cursor-pointer" style="color: var(--ad-muted);" x-text="showConfirmPassword ? 'Hide' : 'Show'"></button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="ad-primary w-full sm:w-auto">Update Master Password</button>
            </div>
        </form>
    </div>
</div>
</x-admin-layout>
