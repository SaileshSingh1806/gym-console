<x-app-layout :header="($isMembershipExpired ?? false) ? 'Membership Expired' : 'My Member Portal'" :hide-bottom-nav="$isMembershipExpired ?? false">
    @php
        $activeTab = $tab ?? 'overview';
        $gymName = $tenant?->name ?? 'GymDeskHub';
    @endphp

    <div x-data="{
        tab: @js($activeTab),
        portalTabs: ['overview', 'workouts', 'diets', 'attendance', 'pt', 'memberships'],
        portalLoaded: { [@js($activeTab)]: true },
        portalLoading: {},
        portalErrors: {},
        portalSlow: {},
        portalOffline: !navigator.onLine,
        ptPollInFlight: false,
        portalIntent: null,
        portalUnavailable: @js(! $member || ($isMembershipExpired ?? false)),
        membershipSection: @js($activeTab === 'attendance' ? 'visits' : 'plan'),
        showPortalScanner: false,
        scannerMode: 'camera',
        manualOtpCode: '',
        portalScanMsg: '',
        portalQrReader: null,
        cameraStarting: false,
        scanHandled: false,
        scanGeneration: 0,
        scannerStopping: null,
        cameraStartPromise: null,
        fileScanning: false,
        cameraError: false,
        pinSubmitting: false,
        pinSuccess: false,
        pinErrorMsg: '',
        pinSuccessMsg: '',
        showMeasurementModal: false,

        // PT Session Confirmation State
        canConfirmPt: @js($canConfirmPt ?? false),
        showPtConfirmModal: false,
        ptConfirmLoading: false,
        activePendingPt: {{ Js::from($pendingPtSessions->first() ? [
            'id' => $pendingPtSessions->first()->id,
            'trainer_name' => $pendingPtSessions->first()->trainer?->full_name ?? 'Trainer',
            'package_name' => $pendingPtSessions->first()->memberPtPackage?->package_name ?? 'Personal Training',
            'remaining_sessions' => $pendingPtSessions->first()->memberPtPackage?->remaining_sessions ?? 0,
            'duration_minutes' => $pendingPtSessions->first()->duration_minutes ?? 60,
            'focus_area' => $pendingPtSessions->first()->focus_area ?? 'Strength Training',
        ] : null) }},
        ptRating: 5,
        ptFeedback: '',
        ptConfirmSuccess: false,
        ptSuccessMsg: '',

        // Workout Video Modal State
        activeVideo: null,

        openExerciseVideo(payload) {
            if (!payload || !payload.url || !/^(\/|https?:\/\/)/i.test(payload.url)) {
                return;
            }
            if (!payload.sets && payload.setsReps) {
                const parts = String(payload.setsReps).split(/[×*xX]/);
                if (parts.length >= 2) {
                    payload.sets = parts[0].replace(/[^0-9]/g, '').trim() || parts[0].trim();
                    payload.reps = parts.slice(1).join('×').trim();
                } else {
                    payload.reps = payload.setsReps;
                }
            }
            this.activeVideo = payload;
        },

        closeExerciseVideo() {
            const vid = document.getElementById('portal-exercise-video-player');
            if (vid) {
                try { vid.pause(); } catch (e) {}
            }
            this.activeVideo = null;
        },

        resolveVideoKind(url) {
            if (!url) return 'none';
            if (/\.(mp4|webm|ogg|mov)(\?.*)?$/i.test(url)) return 'mp4';
            if (/(youtube\.com\/(watch|shorts|embed)|youtu\.be\/|vimeo\.com\/)/i.test(url)) return 'embed';
            return 'link';
        },

        resolveEmbedUrl(url) {
            if (!url) return '';
            let match = url.match(/(?:youtube\.com\/(?:watch\?.*v=|shorts\/|embed\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/i);
            if (match && match[1]) {
                return 'https://www.youtube.com/embed/' + match[1] + '?rel=0&playsinline=1&autoplay=1';
            }
            match = url.match(/vimeo\.com\/(?:video\/)?(\d+)/i);
            if (match && match[1]) {
                return 'https://player.vimeo.com/video/' + match[1] + '?autoplay=1';
            }
            return url;
        },

        init() {
            if (!this.canConfirmPt) return;
            // Live background polling for pending PT sessions every 6 seconds
            setInterval(() => {
                this.checkPendingPtSessions();
            }, 6000);
        },

        async checkPendingPtSessions() {
            if (!this.canConfirmPt || this.ptPollInFlight || document.hidden || this.portalOffline) return;
            this.ptPollInFlight = true;
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 10000);
            try {
                const res = await fetch('{{ route('app.portal.pending-pt-sessions') }}', {cache: 'no-store', credentials: 'same-origin', signal: controller.signal});
                if (!res.ok || res.redirected) return;
                const data = await res.json();
                if (!Array.isArray(data?.pending)) return;
                if (data.pending.length > 0) {
                    if (!this.activePendingPt) {
                        this.activePendingPt = (({token, otp_code, confirmation_token, ...safe}) => safe)(data.pending[0]);
                    } else if (!this.showPtConfirmModal && this.activePendingPt.id !== data.pending[0].id) {
                        this.activePendingPt = (({token, otp_code, confirmation_token, ...safe}) => safe)(data.pending[0]);
                    }
                } else if (!this.showPtConfirmModal) {
                    this.activePendingPt = null;
                }
            } catch (e) {} finally {
                clearTimeout(timer);
                this.ptPollInFlight = false;
            }
        },

        portalReconnected() {
            this.portalOffline = false;
            if (!this.portalLoaded[this.tab]) this.loadPortalScreen(this.tab);
            this.checkPendingPtSessions();
        },

        async loadPortalScreen(name) {
            if (this.portalUnavailable || this.portalLoaded[name] || this.portalLoading[name]) return;
            if (this.portalOffline || !navigator.onLine) {
                this.portalErrors[name] = 'You are offline. Reconnect to load this section.';
                return;
            }
            this.portalLoading[name] = true;
            this.portalErrors[name] = '';
            this.portalSlow[name] = false;
            const slowTimer = setTimeout(() => { this.portalSlow[name] = true; }, 3500);
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 20000);
            try {
                const url = new URL(@js(route('app.portal')), window.location.origin);
                url.searchParams.set('tab', name);
                const response = await fetch(url, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    redirect: 'follow',
                    headers: { 'X-Portal-Screen': '1' },
                    signal: controller.signal
                });
                if (response.redirected || [401, 403, 419].includes(response.status)) {
                    this.portalErrors[name] = 'Your session has changed. Reload the page to continue.';
                    if (this.tab === name) window.location.reload();
                    return;
                }
                if (!response.ok || response.headers.get('X-Portal-Screen') !== name) {
                    throw new Error('Unexpected portal response');
                }
                const html = await response.text();
                const fragment = document.getElementById('portal-fragment-' + name);
                if (!fragment) throw new Error('Missing portal screen container');
                // Mount once, outside an Alpine render effect. Reactive x-html can
                // reinitialize nested workout components when their state changes.
                fragment.innerHTML = html;
                this.portalLoaded[name] = true;
                this.finishPortalNavigation(name);
            } catch (error) {
                this.portalErrors[name] = !navigator.onLine ? 'You are offline. Reconnect to load this section.' : (error.name === 'AbortError' ? 'This section is taking too long. Please try again.' : 'Could not load this section. Please try again.');
            } finally {
                clearTimeout(timeout);
                clearTimeout(slowTimer);
                this.portalSlow[name] = false;
                this.portalLoading[name] = false;
            }
        },

        finishPortalNavigation(name) {
            this.$nextTick(() => {
                if (this.tab !== name || this.portalIntent?.tab !== name) return;
                const action = this.portalIntent.action;
                this.portalIntent = null;
                if (action === 'attendance-history') {
                    window.dispatchEvent(new CustomEvent('portal-attendance'));
                } else if (action === 'member-contact') {
                    window.dispatchEvent(new CustomEvent('portal-contact'));
                }
            });
        },

        setPortalTab(name, action = null) {
            if (this.portalUnavailable || !this.portalTabs.includes(name)) return;
            this.tab = name;
            this.portalIntent = { tab: name, action };
            if (name === 'attendance') this.membershipSection = 'visits';
            if (name === 'memberships') this.membershipSection = 'plan';
            if (name !== 'workouts' && this.activeVideo) {
                this.closeExerciseVideo();
            }
            window.dispatchEvent(new CustomEvent('portal-tab-changed', { detail: name }));
            if (window.history && window.history.replaceState) {
                const url = new URL(window.location);
                if (name === 'overview') {
                    url.searchParams.delete('tab');
                } else {
                    url.searchParams.set('tab', name);
                }
                window.history.replaceState(null, '', url.toString());
            }
            if (this.portalLoaded[name]) this.finishPortalNavigation(name);
            else this.loadPortalScreen(name);
        },

        startPortalScanner(mode = 'camera') {
            if (this.showPortalScanner || this.pinSubmitting || this.ptConfirmLoading) return;
            this.scanHandled = false;
            this.manualOtpCode = '';
            this.scannerMode = mode;
            this.showPortalScanner = true;
            this.portalScanMsg = '';
            this.pinErrorMsg = '';
            this.pinSuccess = false;
            this.cameraError = false;

            if (mode === 'camera') {
                this.initCamera();
            }
        },

        async initCamera(preserveMessage = false) {
            const generation = ++this.scanGeneration;
            if (this.scannerStopping) await this.scannerStopping;
            if (generation !== this.scanGeneration || !this.showPortalScanner || this.scannerMode !== 'camera') return;
            if (!preserveMessage) this.portalScanMsg = '';
            this.cameraStarting = true;
            this.cameraError = false;

            setTimeout(() => {
                if (generation !== this.scanGeneration || !this.showPortalScanner || this.scannerMode !== 'camera') return;
                const container = document.getElementById('portal-camera-reader');
                if (!container) {
                    this.cameraStarting = false;
                    return;
                }

                if (typeof Html5Qrcode === 'undefined') {
                    this.cameraError = true;
                    this.cameraStarting = false;
                    this.portalScanMsg = 'Scanner library is loading. Please use the Session PIN tab.';
                    return;
                }

                if (this.portalQrReader) {
                    const prevReader = this.portalQrReader;
                    this.portalQrReader = null;
                    try {
                        prevReader.stop().catch(() => {}).finally(() => {
                            try { prevReader.clear(); } catch (e) {}
                        });
                    } catch (e) {}
                }

                try {
                    this.portalQrReader = new Html5Qrcode('portal-camera-reader');
                    const reader = this.portalQrReader;
                    const starting = reader.start(
                        { facingMode: 'environment' },
                        { fps: 10, qrbox: { width: 220, height: 220 } },
                        (decodedText) => {
                            if (generation === this.scanGeneration) this.handleScannedCode(decodedText);
                        },
                        (error) => {}
                    );
                    this.cameraStartPromise = starting;
                    starting.then(() => {
                        if (generation === this.scanGeneration) this.cameraStarting = false;
                    }).catch(err => {
                        if (generation !== this.scanGeneration) return;
                        this.cameraStarting = false;
                        this.cameraError = true;
                        const errStr = String(err).toLowerCase();
                        if (errStr.includes('notallowed') || errStr.includes('permission')) {
                            this.portalScanMsg = 'Camera access was blocked by browser. Please allow camera permissions, or enter the Session PIN.';
                        } else if (errStr.includes('notfound') || errStr.includes('device')) {
                            this.portalScanMsg = 'No camera found. Please enter the 6-digit Session PIN.';
                        } else if (!window.isSecureContext && location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
                            this.portalScanMsg = 'Live camera stream requires HTTPS on mobile devices. Please enter the Session PIN below or snap a photo of the QR.';
                        } else {
                            this.portalScanMsg = 'Could not access camera: ' + err;
                        }
                    }).finally(() => {
                        if (this.cameraStartPromise === starting) this.cameraStartPromise = null;
                    });
                } catch (e) {
                    this.cameraStarting = false;
                    this.cameraError = true;
                    this.portalScanMsg = 'Camera initialization error: ' + e.message;
                }
            }, 250);
        },

        async scanQrFile(e) {
            const file = e.target.files && e.target.files[0];
            e.target.value = '';
            if (!file || this.fileScanning || this.scanHandled || !this.showPortalScanner || this.scannerMode !== 'camera') return;
            if (typeof Html5Qrcode === 'undefined') {
                this.portalScanMsg = 'Scanner library is loading. Please enter the Session PIN.';
                return;
            }
            this.fileScanning = true;
            try {
                await this.releasePortalCamera();
                if (!this.showPortalScanner || this.scannerMode !== 'camera') return;
                const generation = this.scanGeneration;
                const reader = new Html5Qrcode('portal-camera-reader');
                this.portalQrReader = reader;
                let decodedText;
                try {
                    decodedText = await reader.scanFile(file, true);
                } catch (err) {
                    if (generation === this.scanGeneration) this.portalScanMsg = 'Could not detect QR code in this photo. Try again or enter the Session PIN.';
                }
                if (generation !== this.scanGeneration || !this.showPortalScanner || this.scannerMode !== 'camera') return;
                if (!decodedText || !this.handleScannedCode(decodedText)) {
                    await this.releasePortalCamera();
                    this.initCamera(true);
                }
            } finally {
                this.fileScanning = false;
            }
        },

        async switchScannerTab(mode) {
            if (this.pinSubmitting || this.pinSuccess || this.scannerMode === mode || this.fileScanning && !this.scanHandled) return;
            this.scanHandled = false;
            this.scannerMode = mode;
            this.portalScanMsg = '';
            this.pinErrorMsg = '';
            if (mode === 'camera') {
                this.initCamera();
            } else {
                await this.releasePortalCamera();
            }
        },

        async releasePortalCamera() {
            ++this.scanGeneration;
            this.cameraStarting = false;
            const reader = this.portalQrReader;
            this.portalQrReader = null;
            if (!reader) {
                if (this.scannerStopping) await this.scannerStopping;
                return;
            }
            const starting = this.cameraStartPromise;
            const stopping = (async () => {
                if (starting) { try { await starting; } catch (e) {} }
                try { await reader.stop(); } catch (e) {}
                try { reader.clear(); } catch (e) {}
            })();
            this.scannerStopping = stopping;
            await stopping;
            if (this.scannerStopping === stopping) this.scannerStopping = null;
        },

        stopPortalScanner() {
            this.releasePortalCamera();
            this.showPortalScanner = false;
            this.cameraError = false;
            this.portalScanMsg = '';
            this.pinErrorMsg = '';
        },

        handleScannedCode(code) {
            if (!this.showPortalScanner || this.scannerMode !== 'camera' || this.scanHandled || this.pinSubmitting) return false;
            const trimmed = String(code).trim();
            let token = '';
            if (trimmed.includes('/pt-session/confirm/')) {
                token = trimmed.split('/pt-session/confirm/')[1].split(/[?#/]/)[0];
            } else if (trimmed.startsWith('pts_')) {
                token = trimmed;
            }

            if (token && /^[A-Za-z0-9_-]+$/.test(token)) {
                this.scanHandled = true;
                this.stopPortalScanner();
                this.openPtConfirmModal({ token: token });
                return true;
            }

            if (/^\d{6}$/.test(trimmed)) {
                this.scanHandled = true;
                this.switchScannerTab('code');
                this.scanHandled = true;
                this.manualOtpCode = trimmed;
                this.submitPinConfirm();
                return true;
            }

            this.portalScanMsg = 'Please scan your trainer’s PT session QR. Attendance is recorded at the gym biometric device.';
            return false;
        },

        async submitPinConfirm() {
            const code = String(this.manualOtpCode).trim();
            if (this.pinSubmitting || this.pinSuccess) return;
            if (!/^\d{6}$/.test(code)) {
                this.pinErrorMsg = 'Please enter the 6-digit Session PIN (e.g. 210289).';
                return;
            }
            this.pinSubmitting = true;
            this.pinErrorMsg = '';
            try {
                const res = await fetch('{{ route('app.portal.confirm-pt-session') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        otp_code: code,
                        rating: this.ptRating,
                        feedback: this.ptFeedback
                    })
                });
                const data = await res.json();
                if (data && data.success) {
                    this.pinSuccess = true;
                    this.pinSuccessMsg = data.message || 'Workout session confirmed successfully!';
                    if (data.remaining_sessions !== undefined && this.activePendingPt) {
                        this.activePendingPt.remaining_sessions = data.remaining_sessions;
                    }
                    if (this.portalQrReader) {
                        try { this.portalQrReader.stop().catch(() => {}); } catch(e) {}
                    }
                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);
                } else {
                    this.pinErrorMsg = data.message || 'Invalid or expired Session PIN. Please verify code from coach.';
                }
            } catch (err) {
                this.pinErrorMsg = 'Network error confirming session. Please try again.';
            } finally {
                this.pinSubmitting = false;
            }
        },

        openPtConfirmModal(data = {}) {
            if (data.token) {
                const sameToken = this.activePendingPt && this.activePendingPt.token === data.token;
                this.activePendingPt = sameToken
                    ? Object.assign({}, this.activePendingPt, data)
                    : {
                        id: null,
                        token: data.token,
                        otp_code: null,
                        trainer_name: data.trainer_name || 'Your Coach',
                        package_name: data.package_name || 'Personal Training',
                        remaining_sessions: data.remaining_sessions,
                        duration_minutes: data.duration_minutes || 60,
                        focus_area: data.focus_area || 'Strength Training',
                    };
            } else if (data.otp_code) {
                const sameOtp = this.activePendingPt && this.activePendingPt.otp_code === data.otp_code;
                this.activePendingPt = sameOtp
                    ? Object.assign({}, this.activePendingPt, data)
                    : {
                        id: null,
                        token: null,
                        otp_code: data.otp_code,
                        trainer_name: data.trainer_name || 'Your Coach',
                        package_name: data.package_name || 'Personal Training',
                        remaining_sessions: data.remaining_sessions,
                        duration_minutes: data.duration_minutes || 60,
                        focus_area: data.focus_area || 'Strength Training',
                    };
            } else if (data.id) {
                this.activePendingPt = Object.assign({}, this.activePendingPt || {}, data);
            }
            this.ptRating = 5;
            this.ptFeedback = '';
            this.ptConfirmSuccess = false;
            this.showPtConfirmModal = true;
            this.showPortalScanner = false;
        },

        async submitPtConfirm() {
            if (this.ptConfirmLoading || this.ptConfirmSuccess || !this.activePendingPt?.token) return;
            this.ptConfirmLoading = true;
            try {
                const res = await fetch('{{ route('app.portal.confirm-pt-session') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        session_id: null,
                        token: this.activePendingPt?.token || null,
                        otp_code: this.activePendingPt?.otp_code || this.manualOtpCode || null,
                        rating: this.ptRating,
                        feedback: this.ptFeedback
                    })
                });
                const data = await res.json();
                if (data && data.success) {
                    this.ptConfirmSuccess = true;
                    this.ptSuccessMsg = data.message || 'Session confirmed successfully!';
                    if (data.remaining_sessions !== undefined && this.activePendingPt) {
                        this.activePendingPt.remaining_sessions = data.remaining_sessions;
                    }
                    setTimeout(() => {
                        this.showPtConfirmModal = false;
                        this.activePendingPt = null;
                        window.location.reload();
                    }, 2200);
                } else {
                    alert(data.message || 'Could not confirm session.');
                }
            } catch (err) {
                alert('Network error confirming session.');
            } finally {
                this.ptConfirmLoading = false;
            }
        },


    }" 
    x-on:switch-portal-tab.window="setPortalTab($event.detail)"
    x-on:online.window="portalReconnected()"
    x-on:offline.window="portalOffline = true"
    x-on:visibilitychange.document="if (!document.hidden) checkPendingPtSessions()"
    class="member-portal max-w-xl md:max-w-3xl mx-auto space-y-4 pb-24 sm:pb-16 pt-1 min-w-0">

        <p x-show="portalOffline" x-cloak role="status" class="rounded-lg border member-border-line member-bg-surface p-3 text-sm member-text-muted">You are offline. Previously loaded information may be out of date.</p>

        @if(! $member)
            <!-- Unlinked Account Notice -->
            <div class="p-8 rounded-[10px] member-bg-surface border member-border-line shadow-none text-center space-y-4">
                <div class="w-16 h-16 rounded-[10px] bg-amber-500/10 text-amber-400 flex items-center justify-center mx-auto border border-amber-500/20">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <h2 class="text-xl font-semibold member-text-fg">Welcome, {{ auth()->user()->name }}!</h2>
                <p class="text-xs member-text-muted max-w-md mx-auto leading-relaxed">Your member account is active, but your mobile number has not yet been linked to an active gym profile. Please contact the front desk reception to verify your registration.</p>
            </div>
        @elseif($isMembershipExpired ?? false)
            <!-- Dedicated Membership Expired Screen (No other portal content shown) -->
            <div class="rounded-[10px] member-bg-surface border border-rose-500/35 p-6 sm:p-8 text-center space-y-5">
                <div class="w-16 h-16 rounded-[10px] bg-rose-500/15 text-rose-400 border border-rose-500/30 flex items-center justify-center mx-auto">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                </div>

                <div class="space-y-1.5">
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold   bg-rose-500/15 text-rose-400 border border-rose-500/30">
                        Membership Expired
                    </span>
                    <h1 class="text-2xl font-semibold member-text-fg tracking-tight pt-1">Your Membership Has Expired</h1>
                    <p class="text-xs sm:text-sm member-text-muted max-w-md mx-auto leading-relaxed">
                        Hello {{ $member->full_name }}, your gym membership is no longer active. Please renew your plan at the gym front desk to restore full Member App access.
                    </p>
                </div>

                <div class="rounded-[10px] member-bg-canvas border member-border-line p-4 sm:p-5 text-left space-y-2.5 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="member-text-muted">Member ID</span>
                        <span class="font-mono font-semibold member-text-fg">{{ $member->member_code }}</span>
                    </div>
                    @if($activeMembership?->plan?->name)
                        <div class="flex items-center justify-between gap-2 pt-2 border-t member-border-line">
                            <span class="member-text-muted">Last Plan</span>
                            <span class="font-semibold member-text-muted">{{ $activeMembership->plan->name }}</span>
                        </div>
                    @endif
                    @if($activeMembership?->end_date)
                        <div class="flex items-center justify-between gap-2 pt-2 border-t member-border-line">
                            <span class="member-text-muted">Expired On</span>
                            <span class="font-semibold text-rose-400">
                                {{ $activeMembership->end_date->format('d M, Y') }}
                                @if($daysLeft !== null && $daysLeft < 0)
                                    ({{ abs($daysLeft) }} {{ abs($daysLeft) === 1 ? 'day' : 'days' }} ago)
                                @endif
                            </span>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-2 pt-2 border-t member-border-line">
                        <span class="member-text-muted">Gym / Front Desk</span>
                        <span class="font-semibold member-text-accent text-right">
                            {{ $gymName }}@if(!empty($tenant?->phone)) &bull; {{ $tenant->phone }}@endif
                        </span>
                    </div>
                </div>

@include('app.portal.partials.contact')
                <form action="{{ route('logout') }}" method="POST" class="pt-1">
                    @csrf
                    <button type="submit" class="min-h-11 w-full sm:w-auto px-6 py-2.5 rounded-[10px] member-bg-raised hover:member-bg-raised border member-border-line member-text-muted text-xs font-semibold transition-colors cursor-pointer">
                        Sign out
                    </button>
                </form>
            </div>
        @else

<nav class="{{ auth()->user()->isMember() ? 'hidden' : 'hidden lg:grid' }} grid-cols-5 gap-1">@foreach(['overview'=>'Home','workouts'=>'Train','attendance'=>'Progress','pt'=>'Coach','memberships'=>'Me'] as $key=>$label)<button type="button" @click="setPortalTab(@js($key))" class="min-h-11 member-text-fg">{{ $label }}</button>@endforeach</nav>

<template x-if="activePendingPt"><section class="rounded-xl member-bg-surface border member-border-line p-4 space-y-3"><p class="text-xs member-text-accent font-semibold">PT session verification</p><h2 class="text-xl font-semibold member-text-fg">Ready to confirm</h2><p class="member-text-fg font-semibold" x-text="activePendingPt?.focus_area || 'Personal training'"></p><p class="text-sm member-text-muted" x-text="[activePendingPt?.trainer_name, activePendingPt?.duration_minutes ? activePendingPt.duration_minutes + ' min' : ''].filter(Boolean).join(' · ')"></p><p class="text-sm member-text-muted">Scan the coach's QR code or enter the PIN to confirm your session.</p><div class="grid grid-cols-2 gap-2"><button type="button" @click="startPortalScanner('camera')" class="min-h-11 rounded-[10px] member-bg-brand member-text-on-brand font-semibold">Scan QR</button><button type="button" @click="startPortalScanner('code')" class="min-h-11 rounded-[10px] member-bg-raised border member-border-line member-text-fg font-semibold">Enter PIN</button></div></section></template>
            @foreach(['overview', 'workouts', 'diets', 'attendance', 'pt', 'memberships'] as $screenTab)
                <div x-show="tab === @js($screenTab)" x-cloak data-portal-tab="{{ $screenTab }}" :aria-busy="!!portalLoading[@js($screenTab)]">
                    @if($screenTab === $activeTab)
                        @include('app.portal.partials.screen')
                    @else
                        <div id="portal-fragment-{{ $screenTab }}"></div>
                        <div x-show="portalLoading[@js($screenTab)]" role="status" aria-live="polite" class="space-y-3">
                            <p class="text-sm member-text-muted" x-text="portalSlow[@js($screenTab)] ? 'Still loading… Your connection may be slow.' : 'Loading…'">Loading…</p>
                            @for($i = 0; $i < 3; $i++)
                                <div class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3" aria-hidden="true">
                                    <div class="h-4 w-1/3 rounded member-bg-raised"></div>
                                    <div class="h-12 rounded-lg member-bg-raised"></div>
                                </div>
                            @endfor
                        </div>
                        <div x-show="portalErrors[@js($screenTab)] && !portalLoading[@js($screenTab)]" role="alert" class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3">
                            <p class="text-sm font-semibold member-text-fg" x-text="portalErrors[@js($screenTab)]">Could not load this section.</p>
                            <button type="button" :disabled="portalOffline" @click="loadPortalScreen(@js($screenTab))" class="min-h-11 w-full rounded-lg member-bg-brand member-text-on-brand text-sm font-semibold">Try again</button>
                            <a href="{{ route('app.portal', ['tab' => $screenTab]) }}" class="block text-center text-sm font-medium member-text-accent">Reload page</a>
                        </div>
                    @endif
                </div>
            @endforeach
            <!-- ========================================================= -->
            <!-- DUAL-MODE SMART SCANNER MODAL (SCAN QR OR ENTER SESSION PIN) -->
            <!-- ========================================================= -->
            <div x-show="showPortalScanner" x-cloak x-trap.inert.noscroll="showPortalScanner" role="dialog" aria-modal="true" aria-label="Scan QR or enter session PIN" @keydown.escape.stop="if (!pinSubmitting && !pinSuccess) stopPortalScanner()" class="fixed inset-0 z-50 flex items-center justify-center p-4 member-bg-canvas-85 ">
                <div @click.away="if (!pinSubmitting && !pinSuccess) stopPortalScanner()" class="w-full max-w-sm rounded-[10px] member-bg-canvas border member-border-line shadow-none p-5 text-center space-y-4 relative member-text-fg">
                    <template x-if="!pinSubmitting && !pinSuccess">
                        <button type="button" @click="stopPortalScanner()" aria-label="Close scanner" class="absolute top-4 right-4 member-text-muted hover:member-text-fg text-lg cursor-pointer">&times;</button>
                    </template>
                    
                    <!-- SUCCESS STATE INSIDE SCANNER -->
                    <template x-if="pinSuccess">
                        <div class="py-6 space-y-3">
                            <div class="w-16 h-16 rounded-full member-bg-brand-20 member-text-accent border member-border-brand-40 flex items-center justify-center text-3xl mx-auto shadow-none ">
                                ✓
                            </div>
                            <h3 class="text-lg font-semibold member-text-fg">Session Confirmed!</h3>
                            <p class="text-xs member-text-muted max-w-xs mx-auto" x-text="pinSuccessMsg"></p>
                            <template x-if="activePendingPt?.remaining_sessions !== undefined">
                                <div class="p-3 rounded-[10px] member-bg-canvas border member-border-line text-xs inline-block">
                                    <span class="member-text-muted">Remaining Balance:</span>
                                    <span class="font-semibold member-text-accent ml-1" x-text="activePendingPt.remaining_sessions + ' Sessions Left'"></span>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- SCANNER / PIN FORM -->
                    <template x-if="!pinSuccess">
                        <div class="space-y-4">
                            <div>
                                <span class="px-3 py-1 rounded-full member-bg-brand-15 member-text-accent border member-border-brand-30 text-xs font-semibold  ">PT Session Verification</span>
                                <h3 class="text-base sm:text-lg font-semibold member-text-fg mt-1.5">Scan QR or Enter PIN</h3>
                                <p class="text-xs member-text-muted mt-0.5">Scan your trainer's session QR or enter the session PIN.</p>
                            </div>

                            <!-- Dual Toggle Tabs: Camera vs Session PIN -->
                            <div class="flex items-center p-1 rounded-[10px] member-bg-raised border member-border-line text-xs font-semibold">
                                <button type="button" 
                                        @click="switchScannerTab('camera')" :aria-pressed="scannerMode === 'camera'" 
                                        :class="scannerMode === 'camera' ? 'member-bg-brand member-text-on-brand font-semibold shadow-none ' : 'member-text-muted hover:member-text-fg'" 
                                        class="flex-1 py-1.5 rounded-lg transition-all cursor-pointer flex items-center justify-center gap-1.5">
                                    <span>Camera</span>
                                </button>
                                <button type="button" 
                                        @click="switchScannerTab('code')" :aria-pressed="scannerMode === 'code'" 
                                        :class="scannerMode === 'code' ? 'member-bg-brand member-text-on-brand font-semibold shadow-none ' : 'member-text-muted hover:member-text-fg'" 
                                        class="flex-1 py-1.5 rounded-lg transition-all cursor-pointer flex items-center justify-center gap-1.5">
                                    <span>Session PIN</span>
                                </button>
                            </div>

                            <!-- TAB A: CAMERA SCANNER -->
                            <div x-show="scannerMode === 'camera'" class="space-y-3">
                                <div x-show="cameraStarting" class="py-8 text-center text-xs member-text-accent  font-semibold flex items-center justify-center gap-2">
                                    <svg class="animate-spin w-4 h-4 member-text-accent" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                    <span>Starting Camera...</span>
                                </div>

                                <div id="portal-camera-reader" class="w-full aspect-square max-w-[260px] mx-auto rounded-[10px] overflow-hidden bg-black border member-border-line "></div>

                                <!-- Camera Error / HTTP Warning Notice -->
                                <div x-show="cameraError || portalScanMsg" role="status" class="p-3 rounded-[10px] member-bg-brand-10 border member-border-brand-30 member-text-muted text-xs text-left space-y-2">
                                    <p class="text-xs leading-relaxed" x-text="portalScanMsg || 'Live camera access may be restricted by browser permissions or require HTTPS.'"></p>
                                    <div class="flex items-center gap-2 pt-1">
                                        <button type="button" @click="switchScannerTab('code')" class="min-h-11 flex-1 py-2 rounded-[10px] member-bg-brand hover:member-bg-brand-hover member-text-on-brand font-semibold text-xs cursor-pointer transition-all text-center">
                                            Enter session PIN
                                        </button>
                                        <label for="portal-file-input" class="py-2 px-3 rounded-[10px] member-bg-raised hover:member-bg-raised border member-border-line member-text-fg font-semibold text-xs cursor-pointer text-center">
                                            Scan from photo
                                        </label>
                                    </div>
                                </div>

                                <input type="file" id="portal-file-input" accept="image/*" capture="environment" class="hidden" @change="scanQrFile($event)">
                                <p class="text-xs member-text-muted">Position the QR code inside the frame to scan automatically.</p>
                            </div>

                            <!-- TAB B: 6-DIGIT SESSION PIN DIRECT CONFIRM -->
                            <div x-show="scannerMode === 'code'" class="space-y-3 py-1">
                                <div class="p-3.5 rounded-[10px] member-bg-canvas-60 border member-border-line space-y-2 text-left">
                                    <label class="block text-xs font-semibold member-text-muted">Enter 6-Digit Session PIN</label>
                                    <p class="text-xs member-text-muted leading-relaxed">Type the 6-digit PIN displayed on your trainer's screen (e.g. 210289).</p>
                                    <input type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}"
                                           x-model="manualOtpCode" 
                                           maxlength="6" 
                                           placeholder="e.g. 210289" 
                                           class="w-full px-4 py-3 rounded-[10px] member-bg-surface border member-border-brand-40 member-text-accent font-mono font-semibold text-2xl text-center tracking-[0.3em] focus:outline-none focus:member-border-brand focus:ring-1 focus:member-ring-brand">
                                </div>

                                <!-- Quick Star Rating in PIN tab -->
                                <div class="space-y-1 pt-1">
                                    <label class="block text-xs font-semibold member-text-muted">Rate Today's Workout</label>
                                    <div class="flex items-center justify-center gap-2 text-2xl">
                                        <template x-for="star in [1, 2, 3, 4, 5]" :key="star">
                                            <button type="button" 
                                                    @click="ptRating = star" :aria-label="star + (star === 1 ? ' star' : ' stars')" :aria-pressed="ptRating === star" 
                                                    class="cursor-pointer min-w-11 min-h-11">
                                                <span :class="star <= ptRating ? 'member-text-accent ' : 'member-text-muted'">★</span>
                                            </button>
                                        </template>
                                    </div>
                                </div>

                                <!-- Quick Feedback Chips in PIN tab -->
                                <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                    <button type="button" @click="ptFeedback = 'Pushed to limits, great pump!'" class="px-2 py-0.5 rounded-lg text-xs font-semibold member-bg-raised hover:member-bg-raised member-text-muted cursor-pointer">Great session</button>
                                    <button type="button" @click="ptFeedback = 'Focused on correct form & mobility'" class="px-2 py-0.5 rounded-lg text-xs font-semibold member-bg-raised hover:member-bg-raised member-text-muted cursor-pointer">Good form</button>
                                    <button type="button" @click="ptFeedback = 'High intensity workout session'" class="px-2 py-0.5 rounded-lg text-xs font-semibold member-bg-raised hover:member-bg-raised member-text-muted cursor-pointer">High intensity</button>
                                </div>

                                <!-- Inline Error Banner -->
                                <div x-show="pinErrorMsg" role="alert" class="p-2.5 rounded-[10px] bg-rose-500/15 border border-rose-500/30 text-rose-300 text-xs font-semibold text-center" x-text="pinErrorMsg"></div>

                                <button type="button" 
                                        @click="submitPinConfirm()" 
                                        :disabled="pinSubmitting"
                                        class="min-h-11 w-full py-3.5 rounded-[10px] member-bg-brand hover:member-bg-brand-hover  member-text-on-brand font-semibold text-xs shadow-none  cursor-pointer transition-all disabled:opacity-50 flex items-center justify-center gap-2">
                                    <span x-show="!pinSubmitting">✓ Confirm with Session PIN</span>
                                    <span x-show="pinSubmitting" class="flex items-center gap-1.5">
                                        <svg class="animate-spin w-4 h-4 text-neutral-950" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                        <span>Verifying PIN...</span>
                                    </span>
                                </button>
                            </div>

                            <button type="button" @click="stopPortalScanner()" class="min-h-11 w-full py-2.5 rounded-[10px] member-bg-raised hover:member-bg-raised member-text-fg font-semibold text-xs cursor-pointer">
                                Cancel
                            </button>
                        </div>
                    </template>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- PT SESSION CONFIRMATION & RATING MODAL (ATHLETIC STEALTH) -->
            <!-- ========================================================= -->
            <div x-show="showPtConfirmModal" x-cloak x-trap.inert.noscroll="showPtConfirmModal" role="dialog" aria-modal="true" aria-label="Confirm PT session" @keydown.escape.stop="if (!ptConfirmLoading && !ptConfirmSuccess) showPtConfirmModal = false" class="fixed inset-0 z-50 flex items-center justify-center p-4 member-bg-canvas-85 ">
                <div @click.away="if (!ptConfirmLoading && !ptConfirmSuccess) showPtConfirmModal = false" class="w-full max-w-sm rounded-[10px] member-bg-canvas border member-border-line shadow-none p-5 sm:p-6 text-center space-y-4 relative member-text-fg">
                    <template x-if="!ptConfirmLoading && !ptConfirmSuccess">
                        <button type="button" @click="showPtConfirmModal = false" aria-label="Close PT confirmation" class="absolute top-4 right-4 member-text-muted hover:member-text-fg text-lg cursor-pointer">&times;</button>
                    </template>

                    <!-- Success State -->
                    <template x-if="ptConfirmSuccess">
                        <div class="py-4 space-y-3">
                            <div class="w-16 h-16 rounded-full member-bg-brand-20 member-text-accent border member-border-brand-40 flex items-center justify-center text-3xl mx-auto shadow-none ">
                                ✓
                            </div>
                            <h3 class="text-lg font-semibold member-text-fg">Session Confirmed!</h3>
                            <p class="text-xs member-text-muted max-w-xs mx-auto" x-text="ptSuccessMsg"></p>
                            <template x-if="activePendingPt?.remaining_sessions !== undefined">
                                <div class="p-3 rounded-[10px] member-bg-canvas border member-border-line text-xs inline-block">
                                    <span class="member-text-muted">Remaining Balance:</span>
                                    <span class="font-semibold member-text-accent ml-1" x-text="activePendingPt.remaining_sessions + ' Sessions Left'"></span>
                                </div>
                            </template>
                        </div>
                    </template>

                    <!-- Interactive Confirmation Form -->
                    <template x-if="!ptConfirmSuccess">
                        <div class="space-y-4">
                            <!-- Header with Coach details -->
                            <div class="space-y-1">
                                <span class="px-3 py-1 rounded-full member-bg-brand-15 member-text-accent border member-border-brand-30 text-xs font-semibold  ">Workout Completed</span>
                                <h3 class="text-lg font-semibold member-text-fg mt-1">Confirm PT Session</h3>
                                <p class="text-xs member-text-muted">With <span class="font-semibold member-text-accent" x-text="activePendingPt?.trainer_name || 'Your Coach'"></span></p>
                            </div>

                            <!-- Session Summary Badge -->
                            <div class="p-3 rounded-[10px] member-bg-canvas-70 border member-border-line text-xs flex items-center justify-between text-left">
                                <div>
                                    <span class="font-semibold member-text-fg block" x-text="activePendingPt?.package_name || 'Personal Training'"></span>
                                    <span class="text-xs member-text-muted block" x-text="activePendingPt?.focus_area || 'Strength Training'"></span>
                                </div>
                                <div class="text-right shrink-0">
                                    <span class="px-2 py-0.5 rounded-lg member-bg-brand-15 member-text-accent font-semibold text-xs border member-border-brand-30 block" x-text="(activePendingPt?.duration_minutes || 60) + ' Mins'"></span>
                                    <span class="text-xs member-text-muted block mt-0.5" x-text="activePendingPt?.remaining_sessions ? activePendingPt.remaining_sessions + ' Left' : ''"></span>
                                </div>
                            </div>

                            <!-- Star Rating (1 to 5 Stars) -->
                            <div class="space-y-1.5 pt-1">
                                <label class="block text-xs font-semibold member-text-muted">Rate Today's Workout</label>
                                <div class="flex items-center justify-center gap-2 text-2xl">
                                    <template x-for="star in [1, 2, 3, 4, 5]" :key="star">
                                        <button type="button" 
                                                @click="ptRating = star" :aria-label="star + (star === 1 ? ' star' : ' stars')" :aria-pressed="ptRating === star" 
                                                class="cursor-pointer min-w-11 min-h-11">
                                            <span :class="star <= ptRating ? 'member-text-accent ' : 'member-text-muted'">★</span>
                                        </button>
                                    </template>
                                </div>
                                <span class="text-xs member-text-muted block" x-text="ptRating === 5 ? 'Excellent' : (ptRating === 4 ? 'Very good' : (ptRating === 3 ? 'Good' : 'Challenging session'))"></span>
                            </div>

                            <!-- Quick Feedback Chips -->
                            <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                <button type="button" @click="ptFeedback = 'Pushed to limits, great pump!'" class="px-2.5 py-1 rounded-lg text-xs font-semibold member-bg-raised hover:member-bg-raised member-text-muted cursor-pointer">Great session</button>
                                <button type="button" @click="ptFeedback = 'Focused on correct form & mobility'" class="px-2.5 py-1 rounded-lg text-xs font-semibold member-bg-raised hover:member-bg-raised member-text-muted cursor-pointer">Good form</button>
                                <button type="button" @click="ptFeedback = 'High intensity workout session'" class="px-2.5 py-1 rounded-lg text-xs font-semibold member-bg-raised hover:member-bg-raised member-text-muted cursor-pointer">High intensity</button>
                            </div>

                            <!-- Optional note textarea -->
                            <div>
                                <textarea x-model="ptFeedback" 
                                          rows="2" 
                                          placeholder="Optional coach feedback or workout note..." 
                                          class="w-full px-3 py-2 rounded-[10px] member-bg-canvas border member-border-line text-xs member-text-fg focus:outline-none focus:member-border-brand resize-none"></textarea>
                            </div>

                            <!-- Confirm & Deduct Button -->
                            <div class="pt-1">
                                <button type="button" 
                                        @click="submitPtConfirm()" 
                                        :disabled="ptConfirmLoading" 
                                        class="min-h-11 w-full py-3.5 rounded-[10px] member-bg-brand hover:member-bg-brand-hover  member-text-on-brand font-semibold text-xs shadow-none  flex items-center justify-center gap-2 cursor-pointer transition-all disabled:opacity-50">
                                    <span x-show="!ptConfirmLoading">✓ Confirm &amp; Deduct 1 Session</span>
                                    <span x-show="ptConfirmLoading" class="flex items-center gap-1.5">
                                        <svg class="animate-spin w-4 h-4 text-neutral-950" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                        <span>Confirming...</span>
                                    </span>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- IN-APP EXERCISE VIDEO PLAYER MODAL (CHAMPAGNE STEALTH)    -->
            <!-- ========================================================= -->
            <template x-if="activeVideo">
                <div role="dialog" aria-modal="true" aria-label="Exercise video" x-trap.inert.noscroll="!!activeVideo" @keydown.escape.stop="closeExerciseVideo()"
                     @click.self="closeExerciseVideo()"
                     class="fixed inset-0 z-[90] flex items-center justify-center p-3 sm:p-5 bg-black/85 ">
                    <div @click.stop class="w-full max-w-2xl rounded-[10px] member-bg-raised border member-border-line shadow-none overflow-hidden member-text-fg">
                        <!-- Modal Header -->
                        <div class="flex items-start justify-between gap-3 p-4 sm:p-5 border-b member-border-line member-bg-surface">
                            <div class="min-w-0 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-md member-bg-brand-15 member-text-accent border member-border-brand-30 text-xs font-semibold  "
                                          x-text="activeVideo.source || 'Video Library'"></span>
                                    <span x-show="activeVideo.category" class="px-2 py-0.5 rounded-md member-bg-canvas border member-border-line text-xs font-semibold member-text-muted"
                                          x-text="activeVideo.category"></span>
                                    <span x-show="activeVideo.equipment" class="px-2 py-0.5 rounded-md member-bg-canvas border member-border-line text-xs font-semibold member-text-muted"
                                          x-text="activeVideo.equipment"></span>
                                </div>
                                <h3 class="text-base sm:text-lg font-semibold member-text-fg leading-tight break-words" x-text="activeVideo.title"></h3>
                            </div>
                            <button type="button"
                                    @click="closeExerciseVideo()"
                                    aria-label="Close video player"
                                    class="w-9 h-9 rounded-[10px] member-bg-canvas hover:member-bg-raised border member-border-line member-text-muted hover:member-text-fg flex items-center justify-center font-semibold shrink-0 cursor-pointer transition-colors">
                                ✕
                            </button>
                        </div>

                        <!-- Video Viewport -->
                        <div class="bg-black aspect-video w-full flex items-center justify-center relative">
                            <template x-if="resolveVideoKind(activeVideo.url) === 'mp4'">
                                <video id="portal-exercise-video-player"
                                       :key="activeVideo.url"
                                       controls
                                       autoplay
                                       loop
                                       playsinline
                                       preload="metadata"
                                       class="w-full h-full object-contain bg-black">
                                    <source :src="activeVideo.url">
                                    Your browser cannot play this video directly.
                                </video>
                            </template>

                            <template x-if="resolveVideoKind(activeVideo.url) === 'embed'">
                                <iframe :key="activeVideo.url"
                                        :src="resolveEmbedUrl(activeVideo.url)"
                                        class="w-full h-full border-0"
                                        allow="autoplay; encrypted-media; picture-in-picture"
                                        allowfullscreen></iframe>
                            </template>

                            <template x-if="resolveVideoKind(activeVideo.url) === 'link'">
                                <div class="p-8 text-center space-y-3">
                                    <div class="w-12 h-12 rounded-[10px] member-bg-brand-15 member-text-accent border member-border-brand-30 flex items-center justify-center mx-auto text-xl">▶</div>
                                    <p class="text-xs member-text-muted">This demonstration opens externally.</p>
                                    <a :href="activeVideo.url" target="_blank" rel="noopener noreferrer"
                                       class="inline-flex items-center gap-2 px-5 py-2.5 rounded-[10px] member-bg-brand member-text-on-brand text-xs font-semibold">
                                        Open Demonstration Video &nearr;
                                    </a>
                                </div>
                            </template>
                        </div>

                        <!-- Details & Actions Footer -->
                        <div class="p-4 sm:p-5 space-y-4 member-bg-surface border-t member-border-line">
                            <!-- Distinct Prescription Cards: Sets & Reps -->
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                <!-- SETS -->
                                <div class="rounded-[10px] member-bg-canvas border member-border-line-90 p-3 text-center ">
                                    <span class="text-xs font-semibold   member-text-muted block"
                                          x-text="activeVideo.trackingType === 'time' ? 'Rounds' : 'Sets'">Sets</span>
                                    <span class="mt-1 text-lg sm:text-xl font-semibold font-mono member-text-accent block tabular-nums"
                                          x-text="activeVideo.sets || '3'"></span>
                                </div>

                                <!-- REPS / DURATION -->
                                <div class="rounded-[10px] member-bg-canvas border member-border-line-90 p-3 text-center ">
                                    <span class="text-xs font-semibold   member-text-muted block"
                                          x-text="activeVideo.trackingType === 'time' ? 'Duration' : 'Reps'">Reps</span>
                                    <span class="mt-1 text-lg sm:text-xl font-semibold font-mono member-text-fg block tabular-nums"
                                          x-text="activeVideo.reps || activeVideo.setsReps || '10-12'"></span>
                                </div>

                                <!-- REST (if available) -->
                                <div x-show="activeVideo.rest" class="rounded-[10px] member-bg-canvas border member-border-line-90 p-3 text-center ">
                                    <span class="text-xs font-semibold   member-text-muted block">Rest</span>
                                    <span class="mt-1 text-lg sm:text-xl font-semibold font-mono member-text-muted block tabular-nums"
                                          x-text="activeVideo.rest"></span>
                                </div>

                                <!-- WEIGHT / LOAD (if available) -->
                                <div x-show="activeVideo.weight" class="rounded-[10px] member-bg-canvas border member-border-line-90 p-3 text-center ">
                                    <span class="text-xs font-semibold   member-text-muted block">Load</span>
                                    <span class="mt-1 text-sm sm:text-base font-semibold font-mono member-text-accent block truncate"
                                          x-text="activeVideo.weight"></span>
                                </div>
                            </div>

                            <div class="flex items-center justify-end pt-1">
                                <button type="button"
                                        @click="closeExerciseVideo()"
                                        class="min-h-11 w-full sm:w-auto px-6 py-2.5 rounded-[10px] member-bg-brand hover:member-bg-brand-hover member-text-on-brand text-xs font-semibold cursor-pointer transition-colors ">
                                    Close Video
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

        @endif

    </div>
    <script>
        // A browser back/forward snapshot can restore pre-cancellation HTML.
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) window.location.reload();
        });
    </script>
</x-app-layout>