<x-app-layout header="Personal Training">
    @php
        $currency = $tenant->currency_symbol ?? '₹';
        $currentTab = request()->get('tab', $tab ?? 'packages');
        $defaultSessionsSubTab = request()->get('subtab');
        if (! $defaultSessionsSubTab) {
            $hasSessionFilters = request()->hasAny(['session_status', 'from_date', 'to_date', 'member_search', 'sessions_page'])
                || ($currentTab === 'sessions' && request()->filled('trainer_id'));
            $defaultSessionsSubTab = $hasSessionFilters ? 'logs' : 'dashboard';
        }
        $resolvePtPhoto = static function (?string $path): ?string {
            if (empty($path)) {
                return null;
            }

            return \Illuminate\Support\Str::startsWith($path, ['https://', 'http://', '/'])
                ? $path
                : '/storage/' . ltrim($path, '/');
        };
    @endphp

    <div class="space-y-4" x-data="{
        activeTab: '{{ $currentTab }}',
        sessionsSubTab: {{ Js::from($defaultSessionsSubTab) }},
        calendarMonth: '{{ now()->format('F Y') }}',
        showAssignModal: false,
        showScheduleModal: false,
        showPlanModal: false,
        showTrainerModal: false,
        showTrainerEditModal: false,
        showPtCollectModal: false,
        ptCollectForm: { id: null, member_name: '', package_name: '', final_amount: 0, paid_amount: 0, balance_due: 0, amount: 0, payment_method: 'upi', transaction_reference: '', notes: '' },
        openPtCollectModal(pkg) {
            const due = Math.max(0, Math.round((Number(pkg.final_amount) - Number(pkg.paid_amount)) * 100) / 100);
            this.ptCollectForm = {
                id: pkg.id,
                member_name: pkg.member_name || '',
                package_name: pkg.package_name || '',
                final_amount: Number(pkg.final_amount || 0),
                paid_amount: Number(pkg.paid_amount || 0),
                balance_due: due,
                amount: due,
                payment_method: 'upi',
                transaction_reference: '',
                notes: ''
            };
            this.showPtCollectModal = true;
        },
        showPtChangeModal: false,
        showPtBulkLogModal: false,
        ptBulkLogForm: { id: null, member_name: '', package_name: '', remaining_sessions: 0, date_input: '', dates: [], start_time: '08:00', focus_area: 'PT Workout Session', notes: '', onLogToday: null },
        openPtBulkLogModal(pkg, onLogToday = null) {
            this.ptBulkLogForm = {
                id: pkg.id,
                member_name: pkg.member_name || '',
                package_name: pkg.package_name || '',
                remaining_sessions: Number(pkg.remaining_sessions || 0),
                date_input: '',
                dates: [],
                start_time: '08:00',
                focus_area: 'PT Workout Session',
                notes: '',
                onLogToday: onLogToday
            };
            this.showPtBulkLogModal = true;
        },
        logTodayFromModal() {
            const cb = this.ptBulkLogForm.onLogToday;
            this.showPtBulkLogModal = false;
            if (typeof cb === 'function') {
                cb();
            }
        },
        addPtBulkDate() {
            const d = (this.ptBulkLogForm.date_input || '').trim();
            if (!d) return;
            if (!this.ptBulkLogForm.dates.includes(d)) {
                this.ptBulkLogForm.dates.push(d);
                this.ptBulkLogForm.dates.sort();
            }
            this.ptBulkLogForm.date_input = '';
        },
        removePtBulkDate(idx) {
            this.ptBulkLogForm.dates.splice(idx, 1);
        },
        ptChangeForm: { id: null, member_name: '', current_name: '', current_sessions: 0, current_final: 0, current_paid: 0, pt_plan_id: '', trainer_id: '', package_name: '', total_sessions: 12, validity_days: 30, price: 0, discount: 0, collected_amount: 0, payment_method: 'upi', notes: '' },
        openPtChangeModal(pkg) {
            this.ptChangeForm = {
                id: pkg.id,
                member_name: pkg.member_name || '',
                current_name: pkg.package_name || '',
                current_sessions: Number(pkg.total_sessions || 0),
                current_final: Number(pkg.final_amount || 0),
                current_paid: Number(pkg.paid_amount || 0),
                pt_plan_id: '',
                trainer_id: String(pkg.trainer_id || ''),
                package_name: pkg.package_name || '',
                total_sessions: Number(pkg.total_sessions || 12),
                validity_days: 30,
                price: Number(pkg.final_amount || 0),
                discount: 0,
                collected_amount: 0,
                payment_method: 'upi',
                notes: ''
            };
            this.showPtChangeModal = true;
        },
        onChangePtPlanSelect() {
            const p = this.plansData.find(item => String(item.id) === String(this.ptChangeForm.pt_plan_id));
            if (!p) return;
            this.ptChangeForm.package_name = p.name || '';
            this.ptChangeForm.total_sessions = Number(p.total_sessions || 12);
            this.ptChangeForm.validity_days = Number(p.validity_days || 30);
            this.ptChangeForm.price = Number(p.default_price || 0);
            this.ptChangeForm.discount = 0;
            this.ptChangeForm.collected_amount = this.ptChangeDue;
        },
        get ptChangeFinal() { return Math.max(0, Math.round((Number(this.ptChangeForm.price || 0) - Number(this.ptChangeForm.discount || 0)) * 100) / 100); },
        get ptChangeCredit() { return Math.min(Number(this.ptChangeForm.current_paid || 0), this.ptChangeFinal); },
        get ptChangeDue() { return Math.max(0, Math.round((this.ptChangeFinal - this.ptChangeCredit) * 100) / 100); },
        get ptChangeExcess() { return Math.max(0, Math.round((Number(this.ptChangeForm.current_paid || 0) - this.ptChangeFinal) * 100) / 100); },
        trainerEditPhotoPreview: null,
        planEditMode: false,
        planForm: {
            id: null,
            name: '',
            sort_order: 0,
            description: '',
            total_sessions: 12,
            validity_days: 30,
            default_price: 5000,
            trainer_commission_percent: '',
            sac_code: '',
            gst_rate: '',
            price_includes_gst: false,
            notes: '',
            is_active: true,
            includes_gate_pass: false,
            show_on_mobile_app: false,
            branch_id: ''
        },
        assignForm: {
            member_id: '',
            pt_plan_id: '',
            trainer_id: '',
            package_name: '',
            total_sessions: 12,
            validity_days: 30,
            start_date: '{{ now()->toDateString() }}',
            price: 5000,
            discount: 0,
            paid_amount: 5000,
            trainer_commission_percent: '',
            payment_method: 'upi',
            transaction_reference: '',
            notes: ''
        },
        scheduleForm: {
            member_id: '',
            trainer_id: '',
            member_pt_package_id: '',
            session_date: '{{ now()->toDateString() }}',
            start_time: '{{ now()->format('H:i') }}',
            duration_minutes: 60,
            focus_area: '',
            notes: ''
        },
        trainerForm: {
            id: null,
            full_name: '',
            first_name: '',
            last_name: '',
            phone: '',
            email: '',
            specialization: '',
            certification: '',
            salary: 0,
            salary_type: 'Fixed Monthly',
            commission_percent: 40,
            salary_pay_day: '1st of every month',
            joining_date: '',
            status: 'ACTIVE',
            is_featured: false,
            bio: '',
            photo_url: null,
        },
        trainerAssignedMemberIds: [],
        trainerMemberFilter: 'all',
        trainerMemberSearch: '',
        membersList: {{ Js::from($members) }},
        plansData: {{ Js::from($plans) }},
        trainersData: {{ Js::from($trainers->map(function($t) {
            $arr = $t->toArray();
            if (!auth()->user()->isGymOwner() && !auth()->user()->isSuperAdmin()) {
                unset($arr['commission_percent'], $arr['salary'], $arr['hourly_rate']);
            }
            return $arr;
        })) }},
        activePackagesData: {{ Js::from($activeMemberPackages) }},

        get assignedCount() {
            return this.trainerAssignedMemberIds.length;
        },
        get unassignedCount() {
            return Math.max(0, this.membersList.length - this.trainerAssignedMemberIds.length);
        },
        get filteredMembers() {
            let list = this.membersList;
            if (this.trainerMemberFilter === 'assigned') {
                list = list.filter(m => this.trainerAssignedMemberIds.includes(m.id));
            } else if (this.trainerMemberFilter === 'unassigned') {
                list = list.filter(m => !this.trainerAssignedMemberIds.includes(m.id));
            }
            if (this.trainerMemberSearch && this.trainerMemberSearch.trim() !== '') {
                const q = this.trainerMemberSearch.toLowerCase().trim();
                list = list.filter(m => {
                    const name = ((m.first_name || '') + ' ' + (m.last_name || '')).toLowerCase();
                    const phone = (m.phone || '').toLowerCase();
                    const code = (m.member_code || '').toLowerCase();
                    return name.includes(q) || phone.includes(q) || code.includes(q);
                });
            }
            return list;
        },
        isMemberAssigned(id) {
            return this.trainerAssignedMemberIds.includes(id);
        },
        toggleMember(id) {
            if (this.trainerAssignedMemberIds.includes(id)) {
                this.trainerAssignedMemberIds = this.trainerAssignedMemberIds.filter(x => x !== id);
            } else {
                this.trainerAssignedMemberIds.push(id);
            }
        },
        isAllVisibleSelected() {
            const visibleIds = this.filteredMembers.map(m => m.id);
            if (visibleIds.length === 0) return false;
            return visibleIds.every(id => this.trainerAssignedMemberIds.includes(id));
        },
        toggleAllVisible() {
            const visibleIds = this.filteredMembers.map(m => m.id);
            if (visibleIds.length === 0) return;
            const allSelected = visibleIds.every(id => this.trainerAssignedMemberIds.includes(id));
            if (allSelected) {
                this.trainerAssignedMemberIds = this.trainerAssignedMemberIds.filter(id => !visibleIds.includes(id));
            } else {
                const newSet = new Set([...this.trainerAssignedMemberIds, ...visibleIds]);
                this.trainerAssignedMemberIds = Array.from(newSet);
            }
        },
        previewTrainerPhoto(event) {
            const file = event.target.files[0];
            if (file) {
                this.trainerEditPhotoPreview = URL.createObjectURL(file);
            }
        },
        formatDateInput(value) {
            if (!value) return '';
            const str = String(value).trim();
            if (/^\d{4}-\d{2}-\d{2}$/.test(str)) return str;
            if (str.includes('T')) {
                const parsed = new Date(str);
                if (!Number.isNaN(parsed.getTime())) {
                    const y = parsed.getFullYear();
                    const m = String(parsed.getMonth() + 1).padStart(2, '0');
                    const d = String(parsed.getDate()).padStart(2, '0');
                    return `${y}-${m}-${d}`;
                }
            }
            return str.substring(0, 10);
        },
        openEditTrainer(trainer) {
            this.trainerForm = {
                id: trainer.id,
                full_name: trainer.full_name || (trainer.first_name + (trainer.last_name ? ' ' + trainer.last_name : '')),
                first_name: trainer.first_name || '',
                last_name: trainer.last_name || '',
                phone: trainer.phone || '',
                email: trainer.email || '',
                specialization: trainer.specialization || '',
                certification: trainer.certification || '',
                salary: trainer.salary ? parseFloat(trainer.salary) : 0,
                salary_type: trainer.salary_type || 'Fixed Monthly',
                commission_percent: (trainer.commission_percent !== null && trainer.commission_percent !== undefined) ? parseFloat(trainer.commission_percent) : 40,
                salary_pay_day: trainer.salary_pay_day || '1st of every month',
                joining_date: this.formatDateInput(trainer.joining_date),
                status: trainer.status || 'ACTIVE',
                is_featured: Boolean(trainer.is_featured),
                bio: trainer.bio || '',
                photo_url: trainer.photo_path ? ('/storage/' + trainer.photo_path) : null,
            };
            this.trainerEditPhotoPreview = null;
            
            if (trainer.assigned_members && Array.isArray(trainer.assigned_members)) {
                this.trainerAssignedMemberIds = trainer.assigned_members.map(m => m.id);
            } else {
                this.trainerAssignedMemberIds = this.membersList.filter(m => m.trainer_id === trainer.id).map(m => m.id);
            }
            
            this.trainerMemberFilter = 'all';
            this.trainerMemberSearch = '';
            this.showTrainerEditModal = true;
        },
        onPlanSelect() {
            const selected = this.plansData.find(p => p.id == this.assignForm.pt_plan_id);
            if (selected) {
                this.assignForm.package_name = selected.name;
                this.assignForm.total_sessions = selected.total_sessions;
                this.assignForm.validity_days = selected.validity_days;
                this.assignForm.price = parseFloat(selected.default_price);
                this.assignForm.paid_amount = parseFloat(selected.default_price);
                if (selected.trainer_commission_percent !== null && selected.trainer_commission_percent !== undefined && selected.trainer_commission_percent !== '') {
                    this.assignForm.trainer_commission_percent = parseFloat(selected.trainer_commission_percent);
                }
            }
        },
        onTrainerSelect() {
            const selected = this.trainersData.find(t => t.id == this.assignForm.trainer_id);
            if (selected && selected.commission_percent !== null && selected.commission_percent !== undefined) {
                this.assignForm.trainer_commission_percent = parseFloat(selected.commission_percent);
            }
        },
        onMemberSelectForSession() {
            const pkg = this.activePackagesData.find(p => p.member_id == this.scheduleForm.member_id);
            if (pkg) {
                this.scheduleForm.member_pt_package_id = pkg.id;
                if (pkg.trainer_id) {
                    this.scheduleForm.trainer_id = pkg.trainer_id;
                }
            }
        },
        openAddPlan() {
            this.planEditMode = false;
            this.planForm = {
                id: null,
                name: '',
                sort_order: 0,
                description: '',
                total_sessions: 12,
                validity_days: 30,
                default_price: 5000,
                trainer_commission_percent: '',
                sac_code: '',
                gst_rate: '',
                price_includes_gst: false,
                notes: '',
                is_active: true,
                includes_gate_pass: false,
                show_on_mobile_app: false,
                branch_id: ''
            };
            this.showPlanModal = true;
        },
        openEditPlan(plan) {
            this.planEditMode = true;
            this.planForm = {
                id: plan.id,
                name: plan.name,
                sort_order: plan.sort_order || 0,
                description: plan.description || '',
                total_sessions: plan.total_sessions,
                validity_days: plan.validity_days,
                default_price: parseFloat(plan.default_price),
                trainer_commission_percent: (plan.trainer_commission_percent !== null && plan.trainer_commission_percent !== undefined) ? parseFloat(plan.trainer_commission_percent) : '',
                sac_code: plan.sac_code || '',
                gst_rate: (plan.gst_rate !== null && plan.gst_rate !== undefined && parseFloat(plan.gst_rate) > 0) ? parseFloat(plan.gst_rate) : '',
                price_includes_gst: Boolean(plan.price_includes_gst),
                notes: plan.notes || '',
                is_active: Boolean(plan.is_active),
                includes_gate_pass: Boolean(plan.includes_gate_pass),
                show_on_mobile_app: Boolean(plan.show_on_mobile_app),
                branch_id: plan.branch_id || ''
            };
            this.showPlanModal = true;
        },

        // PT Session QR Confirmation State & Methods
        showLogQrModal: false,
        qrStep: 'form',
        qrSubmitting: false,
        qrPollingInterval: null,
        qrErrorMessage: '',
        qrForm: {
            member_id: '',
            member_pt_package_id: '',
            trainer_id: '',
            duration_minutes: 60,
            focus_area: 'PT Workout Session',
            notes: ''
        },
        qrSession: {
            id: null,
            token: '',
            confirmUrl: '',
            otpCode: '',
            memberName: '',
            trainerName: '',
            packageName: '',
            remainingSessions: 0,
            duration: 60,
            status: 'PENDING',
            expiresAt: null
        },
        openLogQrModal(memberId = null, packageId = null, memberName = '', packageName = '', remaining = 0, trainerId = '') {
            this.qrStep = 'form';
            this.qrErrorMessage = '';
            this.stopQrPolling();
            this.qrForm = {
                member_id: memberId ? String(memberId) : '',
                member_pt_package_id: packageId ? String(packageId) : '',
                trainer_id: trainerId ? String(trainerId) : '{{ auth()->user()->trainerProfile?->id ?? '' }}',
                duration_minutes: 60,
                focus_area: 'PT Workout Session',
                notes: ''
            };
            if (memberId && !packageId) {
                this.onQrMemberChange();
            }
            this.showLogQrModal = true;
        },
        onQrMemberChange() {
            const pkgs = this.activePackagesData.filter(p => String(p.member_id) === String(this.qrForm.member_id) && (p.total_sessions - p.used_sessions) > 0);
            if (pkgs.length > 0) {
                this.qrForm.member_pt_package_id = String(pkgs[0].id);
                if (pkgs[0].trainer_id && !this.qrForm.trainer_id) {
                    this.qrForm.trainer_id = String(pkgs[0].trainer_id);
                }
            } else {
                this.qrForm.member_pt_package_id = '';
            }
        },
        async submitLogWithQr() {
            if (!this.qrForm.member_id || !this.qrForm.member_pt_package_id) {
                this.qrErrorMessage = 'Please select an assigned member with an active PT package.';
                return;
            }
            this.qrSubmitting = true;
            this.qrErrorMessage = '';
            try {
                const res = await fetch('{{ route('app.pt-sessions.log-with-qr') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(this.qrForm)
                });
                const data = await res.json();
                if (data && data.success) {
                    this.qrSession = {
                        id: data.session_id,
                        token: data.token,
                        confirmUrl: data.confirm_url,
                        otpCode: data.otp_code,
                        memberName: data.member_name,
                        trainerName: data.trainer_name,
                        packageName: data.package_name,
                        remainingSessions: data.remaining_sessions,
                        duration: data.duration_minutes,
                        status: 'PENDING',
                        expiresAt: data.expires_at
                    };
                    this.qrStep = 'qr';
                    this.startQrPolling(data.session_id);
                } else {
                    this.qrErrorMessage = data.message || 'Failed to generate session QR.';
                }
            } catch (err) {
                this.qrErrorMessage = 'Network error while generating QR code.';
            } finally {
                this.qrSubmitting = false;
            }
        },
        showExistingQr(sessionId, token, confirmUrl, memberName, trainerName, packageName, duration, otpCode, status = 'PENDING') {
            this.qrSession = {
                id: sessionId,
                token: token,
                confirmUrl: confirmUrl,
                otpCode: otpCode,
                memberName: memberName,
                trainerName: trainerName,
                packageName: packageName,
                duration: duration,
                status: status,
                expiresAt: null
            };
            this.qrStep = 'qr';
            this.showLogQrModal = true;
            if (status === 'PENDING') {
                this.startQrPolling(sessionId);
            }
        },
        startQrPolling(sessionId) {
            this.stopQrPolling();
            this.qrPollingInterval = setInterval(async () => {
                if (!this.showLogQrModal || this.qrStep !== 'qr') {
                    this.stopQrPolling();
                    return;
                }
                try {
                    const res = await fetch(`/app/pt-sessions/${sessionId}/qr-status`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    if (data && (data.is_confirmed || data.is_issue_reported)) {
                        this.qrSession.status = data.status;
                        if (data.is_confirmed) {
                            this.stopQrPolling();
                        } else if (data.is_issue_reported) {
                            this.stopQrPolling();
                        }
                    }
                } catch (e) {}
            }, 2500);
        },
        stopQrPolling() {
            if (this.qrPollingInterval) {
                clearInterval(this.qrPollingInterval);
                this.qrPollingInterval = null;
            }
        },
        async refreshQr() {
            if (!this.qrSession.id) return;
            this.qrSubmitting = true;
            try {
                const res = await fetch(`/app/pt-sessions/${this.qrSession.id}/refresh-qr`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                });
                const data = await res.json();
                if (data && data.success) {
                    this.qrSession.token = data.token;
                    this.qrSession.confirmUrl = data.confirm_url;
                    this.qrSession.otpCode = data.otp_code;
                    this.qrSession.status = 'PENDING';
                    this.startQrPolling(this.qrSession.id);
                }
            } catch (e) {
            } finally {
                this.qrSubmitting = false;
            }
        },
        async cancelQrSession() {
            if (!this.qrSession.id) return;
            if (!confirm('Are you sure you want to cancel this pending session?')) return;
            try {
                await fetch(`/app/pt-sessions/${this.qrSession.id}/cancel-pending`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                });
                this.stopQrPolling();
                this.showLogQrModal = false;
                window.location.reload();
            } catch (e) {}
        },
        copyQrLink() {
            if (this.qrSession.confirmUrl) {
                navigator.clipboard.writeText(this.qrSession.confirmUrl);
                alert('Confirmation link copied to clipboard!');
            }
        }
    }">

        <!-- Top Navigation Bar & Action Buttons -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-line dark:border-line pb-3">
            <div class="gdh-tabs" role="group" aria-label="Personal training sections">
                <button @click="activeTab = 'packages'" type="button" class="gdh-tab" :aria-pressed="activeTab === 'packages' ? 'true' : 'false'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span>PT Packages</span>
                    <span class="gdh-tab-count">{{ $packages->total() }}</span>
                </button>

                <!-- PT Sessions Tab -->
                <button @click="activeTab = 'sessions'" type="button" class="gdh-tab" :aria-pressed="activeTab === 'sessions' ? 'true' : 'false'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span>PT Sessions</span>
                    <span class="gdh-tab-count">{{ $todayScheduledCount + $todayCompletedCount }}</span>
                </button>

                <!-- Plan Catalog Tab -->
                <button @click="activeTab = 'plans'" type="button" class="gdh-tab" :aria-pressed="activeTab === 'plans' ? 'true' : 'false'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                    <span>Plan Catalog</span>
                    <span class="gdh-tab-count">{{ $plans->count() }}</span>
                </button>

                <!-- Coaches & Trainers Tab -->
                <button @click="activeTab = 'trainers'" type="button" class="gdh-tab" :aria-pressed="activeTab === 'trainers' ? 'true' : 'false'">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    <span>Coaches & Trainers</span>
                    <span class="gdh-tab-count">{{ $trainers->count() }}</span>
                </button>
            </div>

            <!-- Single Action CTA in Top Bar -->
            <div class="flex items-center gap-2">
                <template x-if="activeTab === 'packages'">
                    <button @click="showAssignModal = true" class="px-3 py-1.5 rounded-lg bg-accent hover:bg-accent text-accent-on font-semibold text-xs flex items-center gap-1.5 transition-all ops-primary">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        <span>Assign PT Package</span>
                    </button>
                </template>

                <template x-if="activeTab === 'sessions'">
                    <div class="flex items-center gap-2">
                        <button @click="openLogQrModal()" class="px-3 py-1.5 rounded-lg text-slate-950 font-semibold text-xs flex items-center gap-1.5 transition-all cursor-pointer bg-surface border border-line">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                            <span>Log Session (QR)</span>
                        </button>
                        <button @click="showScheduleModal = true" class="px-3 py-1.5 rounded-lg bg-accent hover:bg-accent text-accent-on font-semibold text-xs flex items-center gap-1.5 transition-all cursor-pointer ops-primary">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span>Schedule</span>
                        </button>
                    </div>
                </template>

                <template x-if="activeTab === 'plans'">
                    <button @click="openAddPlan()" class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs flex items-center gap-1.5 transition-all">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        <span>New PT Plan</span>
                    </button>
                </template>

                <template x-if="activeTab === 'trainers'">
                    <button @click="showTrainerModal = true" class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs flex items-center gap-1.5 transition-all">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        <span>Add Trainer</span>
                    </button>
                </template>
            </div>
        </div>

        <!-- ==================== TAB 1: PT PACKAGES ==================== -->
        <div x-show="activeTab === 'packages'" x-cloak class="space-y-4">
            <!-- 3 KPI Metric Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <!-- ACTIVE -->
                <div class="p-3.5 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line flex flex-col justify-between">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">ACTIVE</span>
                        <div class="w-7 h-7 rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                    </div>
                    <div>
                        <div class="text-xl font-semibold text-fg dark:text-white tracking-tight">{{ number_format($activePackagesCount) }}</div>
                        <div class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Active personal training packages</div>
                    </div>
                </div>

                <!-- EXPIRING <= 7D -->
                <div class="p-3.5 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line flex flex-col justify-between">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">EXPIRING &le;7D</span>
                        <div class="w-7 h-7 rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                    </div>
                    <div>
                        <div class="text-xl font-semibold text-fg dark:text-white tracking-tight">{{ number_format($expiring7DaysCount) }}</div>
                        <div class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Packages ending within 7 days</div>
                    </div>
                </div>

                <!-- REVENUE (MTD) -->
                <div class="p-3.5 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line flex flex-col justify-between">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-xs font-semibold text-indigo-600 dark:text-indigo-400">REVENUE (MTD)</span>
                        <div class="w-7 h-7 rounded-lg bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                    </div>
                    <div>
                        <div class="text-xl font-semibold text-fg dark:text-white tracking-tight">{{ $currency }}{{ number_format($revenueMtd, 2) }}</div>
                        <div class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Month-to-date PT collections</div>
                    </div>
                </div>
            </div>

            <!-- Filter Toolbar -->
            <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line">
                <form action="{{ route('app.pt.index') }}" method="GET" class="flex flex-wrap items-center gap-2.5">
                    <input type="hidden" name="tab" value="packages">

                    <!-- Status Filter -->
                    <div class="w-36">
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-0.5">Status</label>
                        <select name="status" onchange="this.form.submit()" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                            <option value="all" {{ request('status') === 'all' || !request('status') ? 'selected' : '' }}>All Statuses</option>
                            <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>Active</option>
                            <option value="EXPIRING" {{ request('status') === 'EXPIRING' ? 'selected' : '' }}>Expiring &le;7D</option>
                            <option value="COMPLETED" {{ request('status') === 'COMPLETED' ? 'selected' : '' }}>Completed</option>
                            <option value="EXPIRED" {{ request('status') === 'EXPIRED' ? 'selected' : '' }}>Expired</option>
                            <option value="CANCELLED" {{ request('status') === 'CANCELLED' ? 'selected' : '' }}>Cancelled</option>
                        </select>
                    </div>

                    <!-- Trainer Filter -->
                    <div class="w-40">
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-0.5">Trainer</label>
                        <select name="trainer_id" onchange="this.form.submit()" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                            <option value="all">All trainers</option>
                            @foreach($trainers as $tr)
                                <option value="{{ $tr->id }}" {{ request('trainer_id') == $tr->id ? 'selected' : '' }}>{{ $tr->full_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Search Member / Package -->
                    <div class="flex-grow min-w-[200px]">
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-0.5">Search</label>
                        <div class="relative">
                            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search member, phone or package..." class="w-full pl-8 pr-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs placeholder-fg-subtle dark:placeholder-fg-subtle focus:border-accent focus:outline-none">
                            <svg class="w-3.5 h-3.5 text-fg-muted absolute left-2.5 top-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                    </div>

                    <!-- Checkbox: Only expiring this week -->
                    <div class="flex items-center gap-1.5 pt-4">
                        <label class="flex items-center gap-1.5 text-xs font-medium text-fg-muted dark:text-fg-muted cursor-pointer">
                            <input type="checkbox" name="only_expiring" value="1" {{ request('only_expiring') ? 'checked' : '' }} onchange="this.form.submit()" class="rounded border-line dark:border-line bg-raised dark:bg-surface text-indigo-600 focus:ring-0">
                            <span>Only expiring this week</span>
                        </label>
                    </div>

                    @if(request('search') || request('status') || request('trainer_id') || request('only_expiring'))
                        <div class="pt-4">
                            <a href="{{ route('app.pt.index', ['tab' => 'packages']) }}" class="px-2.5 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all">
                                Clear
                            </a>
                        </div>
                    @endif
                </form>
            </div>

            <!-- Packages Table -->
            <div class="rounded-xl bg-surface dark:bg-surface border border-line dark:border-line overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-raised dark:bg-slate-950/60 text-fg-muted dark:text-fg-muted text-xs font-semibold border-b border-line dark:border-line">
                            <tr>
                                <th class="py-2.5 px-3">Member</th>
                                <th class="py-2.5 px-3">Trainer</th>
                                <th class="py-2.5 px-3">Package</th>
                                <th class="py-2.5 px-3">Used</th>
                                <th class="py-2.5 px-3">Expiry</th>
                                <th class="py-2.5 px-3">Price</th>
                                <th class="py-2.5 px-3">Status</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line dark:divide-line font-medium text-fg-muted dark:text-fg-muted">
                            @forelse($packages as $pkg)
                                @php
                                    $percentUsed = $pkg->total_sessions > 0 ? min(100, round(($pkg->used_sessions / $pkg->total_sessions) * 100)) : 0;
                                    $daysLeft = $pkg->days_remaining;
                                    $isExpired = $pkg->end_date < now()->toDateString();
                                @endphp
                                <tr x-data="{
                                    used: {{ (int) $pkg->used_sessions }},
                                    total: {{ (int) $pkg->total_sessions }},
                                    status: '{{ $pkg->status }}',
                                    logging: false,
                                    memberName: {{ Js::from($pkg->member?->full_name ?? 'this member') }},
                                    packageName: {{ Js::from($pkg->package_name ?? 'PT Package') }},
                                    logOne() {
                                        if (this.logging || this.status !== 'ACTIVE' || this.used >= this.total) return;
                                        const nextLeft = Math.max(0, this.total - (this.used + 1));
                                        if (typeof window.openUiConfirmModal === 'function') {
                                            window.openUiConfirmModal({
                                                title: 'Confirm PT Session Log',
                                                message: 'Log 1 completed session for ' + this.memberName + ' (' + this.packageName + ')? ' + nextLeft + ' sessions will remain.',
                                                confirmText: 'Yes, Log Session',
                                                cancelText: 'Cancel',
                                                type: 'primary',
                                                onConfirm: () => this.executeLogOne()
                                            });
                                            return;
                                        }
                                        this.executeLogOne();
                                    },
                                    async executeLogOne() {
                                        if (this.logging || this.status !== 'ACTIVE' || this.used >= this.total) return;
                                        this.logging = true;
                                        try {
                                            const res = await fetch('{{ route('app.pt-packages.log-session', $pkg->id) }}', {
                                                method: 'POST',
                                                headers: {
                                                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                                    'Accept': 'application/json',
                                                    'Content-Type': 'application/json'
                                                },
                                                body: JSON.stringify({ count: 1 })
                                            });
                                            const data = await res.json();
                                            if (data && data.success) {
                                                this.used = data.used_sessions;
                                                this.status = data.status;
                                            }
                                        } catch (e) {
                                            if (this.$refs.fallbackLogForm) {
                                                this.$refs.fallbackLogForm.dataset.confirmed = 'true';
                                                this.$refs.fallbackLogForm.submit();
                                            }
                                        } finally {
                                            this.logging = false;
                                        }
                                    }
                                }" class="hover:bg-raised dark:hover:bg-raised transition-colors">
                                    @php
                                        $memberPhotoUrl = $resolvePtPhoto($pkg->member?->photo_path);
                                        $trainerPhotoUrl = $resolvePtPhoto($pkg->trainer?->photo_path);
                                    @endphp
                                    <!-- Member -->
                                    <td class="py-2.5 px-3">
                                        <div class="flex items-center gap-2.5">
                                            <div class="relative w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-400 font-semibold text-xs flex items-center justify-center border border-indigo-200 dark:border-indigo-500/30 shrink-0 overflow-hidden">
                                                <span>{{ substr($pkg->member?->first_name ?? 'M', 0, 1) }}{{ substr($pkg->member?->last_name ?? '', 0, 1) }}</span>
                                                @if($memberPhotoUrl)
                                                    <img src="{{ $memberPhotoUrl }}" alt="{{ $pkg->member?->full_name ?? 'Member' }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover object-top" onerror="this.remove()">
                                                @endif
                                            </div>
                                            <div>
                                                <a href="{{ $pkg->member ? route('app.members.show', $pkg->member->id) : '#' }}" class="font-semibold text-fg dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors block">
                                                    {{ $pkg->member?->full_name ?? 'Deleted Member' }}
                                                </a>
                                                <div class="text-xs text-fg-muted dark:text-fg-muted flex items-center gap-1.5">
                                                    <span>{{ $pkg->member?->phone ?? 'N/A' }}</span>
                                                    @if($pkg->member?->branch)
                                                        <span class="px-1 py-0.2 rounded text-xs bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted">{{ $pkg->member->branch->name }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Trainer -->
                                    <td class="py-2.5 px-3">
                                        @if($pkg->trainer)
                                            <div class="flex items-center gap-2">
                                                <div class="relative w-7 h-7 rounded-full bg-amber-500/10 text-amber-600 dark:text-amber-400 font-semibold text-xs flex items-center justify-center border border-amber-500/20 shrink-0 overflow-hidden">
                                                    <span>{{ substr($pkg->trainer->first_name, 0, 1) }}</span>
                                                    @if($trainerPhotoUrl)
                                                        <img src="{{ $trainerPhotoUrl }}" alt="{{ $pkg->trainer->full_name }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover object-top" onerror="this.remove()">
                                                    @endif
                                                </div>
                                                <div>
                                                    <span class="font-semibold text-fg dark:text-fg block">{{ $pkg->trainer->full_name }}</span>
                                                    <span class="text-xs text-amber-600 dark:text-amber-400/80">{{ $pkg->trainer->specialization ?? 'Coach' }}</span>
                                                </div>
                                            </div>
                                        @else
                                            <span class="text-fg-muted dark:text-fg-muted italic text-xs">Unassigned</span>
                                        @endif
                                    </td>

                                    <!-- Package -->
                                    <td class="py-2.5 px-3">
                                        <div class="font-semibold text-fg dark:text-white">{{ $pkg->package_name }}</div>
                                        <div class="text-xs text-fg-muted dark:text-fg-muted flex items-center gap-1 mt-0.5">
                                            <span>{{ $pkg->total_sessions }} sessions</span>
                                            @if($pkg->ptPlan?->includes_gate_pass)
                                                <span class="px-1 py-0.2 rounded bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-xs font-semibold border border-emerald-200 dark:border-emerald-500/20">Gate Pass</span>
                                            @endif
                                        </div>
                                    </td>

                                    <!-- Used Progress Bar -->
                                    <td class="py-2.5 px-3 min-w-[120px]">
                                        <div class="flex items-center justify-between text-xs font-semibold mb-1">
                                            <span class="text-fg dark:text-white" x-text="used + '/' + total">{{ $pkg->used_sessions }}/{{ $pkg->total_sessions }}</span>
                                            <span class="text-fg-muted dark:text-fg-muted" x-text="(Math.max(0, total - used)) + ' left'">{{ $pkg->remaining_sessions }} left</span>
                                        </div>
                                        <div class="w-full h-1.5 rounded-full bg-raised dark:bg-surface overflow-hidden border border-line dark:border-line">
                                            <div class="h-full rounded-full transition-all duration-300"
                                                 :class="(used / total) >= 1 ? 'bg-indigo-500' : 'bg-emerald-500'"
                                                 :style="'width: ' + Math.min(100, Math.round((used / total) * 100)) + '%'"></div>
                                        </div>
                                    </td>

                                    <!-- Expiry -->
                                    <td class="py-2.5 px-3">
                                        <div class="text-fg dark:text-fg font-semibold">{{ $pkg->end_date->format('d M Y') }}</div>
                                        <div class="mt-0.5">
                                            @if($pkg->status === 'COMPLETED')
                                                <span class="text-xs text-indigo-600 dark:text-indigo-400">Finished</span>
                                            @elseif($isExpired)
                                                <span class="text-xs text-rose-600 dark:text-rose-400 font-semibold">Expired</span>
                                            @elseif($daysLeft <= 7)
                                                <span class="px-1 py-0.2 rounded bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 text-xs font-semibold border border-amber-200 dark:border-amber-500/20">{{ $daysLeft }}d left</span>
                                            @else
                                                <span class="text-xs text-fg-muted dark:text-fg-muted">{{ $daysLeft }}d left</span>
                                            @endif
                                        </div>
                                    </td>

                                    <!-- Price & Commission -->
                                    <td class="py-2.5 px-3">
                                        <div class="font-semibold text-fg dark:text-white">{{ $currency }}{{ number_format($pkg->final_amount, 2) }}</div>
                                        <div class="text-xs flex items-center gap-1.5 flex-wrap">
                                            @if($pkg->paid_amount >= $pkg->final_amount)
                                                <span class="text-emerald-600 dark:text-emerald-400 font-semibold">Paid</span>
                                            @else
                                                <span class="text-amber-600 dark:text-amber-400 font-semibold">Due: {{ $currency }}{{ number_format($pkg->final_amount - $pkg->paid_amount, 2) }}</span>
                                            @endif

                                            @if(auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin())
                                                @php
                                                    $effComm = (float) (
                                                        $pkg->trainer_commission_percent
                                                        ?? $pkg->trainer?->commission_percent
                                                        ?? $pkg->ptPlan?->trainer_commission_percent
                                                        ?? 40.0
                                                    );
                                                @endphp
                                                <span class="px-1 rounded bg-amber-500/10 text-amber-600 dark:text-amber-400 font-semibold text-xs border border-amber-500/20" title="Trainer's Commission Split">
                                                    {{ number_format($effComm, 0) }}% Comm
                                                </span>
                                            @endif
                                        </div>
                                    </td>

                                    <!-- Status -->
                                    <td class="py-2.5 px-3">
                                        <template x-if="status === 'COMPLETED' || used >= total">
                                            <span class="px-2 py-0.5 rounded text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/10 dark:text-indigo-400 dark:border-indigo-500/20">Completed</span>
                                        </template>
                                        <template x-if="status === 'ACTIVE' && used < total">
                                            <span>
                                                @if($isExpired)
                                                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-500/10 dark:text-rose-400 dark:border-rose-500/20">Expired</span>
                                                @elseif($daysLeft <= 7)
                                                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:border-amber-500/20">Expiring</span>
                                                @else
                                                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">Active</span>
                                                @endif
                                            </span>
                                        </template>
                                        <template x-if="status === 'CANCELLED'">
                                            <span class="px-2 py-0.5 rounded text-xs font-semibold bg-raised text-fg-muted border border-line dark:bg-raised dark:text-fg-muted dark:border-line">Cancelled</span>
                                        </template>
                                        <template x-if="status === 'UPGRADED' || status === 'DOWNGRADED'">
                                            <span class="px-2 py-0.5 rounded text-xs font-semibold bg-sky-500/10 text-sky-400 border border-sky-500/20" x-text="status === 'UPGRADED' ? 'Upgraded' : 'Downgraded'"></span>
                                        </template>
                                    </td>

                                    <!-- Actions -->
                                    <td class="py-2.5 px-3 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <!-- PT Tax Invoice Button -->
                                            <a href="{{ route('app.pt-packages.invoice', $pkg->id) }}" 
                                               target="_blank" 
                                               title="View / Print Tax Invoice" 
                                               class="px-2 py-1 rounded bg-raised hover:bg-amber-50 text-fg-muted hover:text-amber-600 border border-line dark:bg-raised dark:hover:bg-amber-500/20 dark:text-fg-muted dark:hover:text-amber-400 dark:border-line text-xs font-semibold flex items-center gap-1 whitespace-nowrap transition-all cursor-pointer">
                                                <svg class="w-3 h-3 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                <span>Invoice</span>
                                            </a>

                                            @if(!$isExpired)
                                                <!-- Log with QR Button -->
                                                <button type="button" 
                                                        @click="openLogQrModal({{ $pkg->member_id }}, {{ $pkg->id }}, '{{ addslashes($pkg->member?->full_name ?? '') }}', '{{ addslashes($pkg->package_name) }}', {{ $pkg->remaining_sessions }}, '{{ $pkg->trainer_id ?? '' }}')" 
                                                        title="Log session with Member QR scan" 
                                                        class="px-2 py-1 rounded bg-amber-500/15 hover:bg-amber-500/25 text-amber-600 dark:text-amber-400 text-xs font-semibold border border-amber-500/30 flex items-center gap-1 whitespace-nowrap transition-all cursor-pointer"
                                                        x-show="status === 'ACTIVE' && used < total">
                                                    <svg class="w-3 h-3 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                                                    <span>QR Log</span>
                                                </button>

                                                <form x-ref="fallbackLogForm" action="{{ route('app.pt-packages.log-session', $pkg->id) }}" method="POST" class="inline" x-show="status === 'ACTIVE' && used < total">
                                                    @csrf
                                                    @if(auth()->user()?->role === 'gym_owner')
                                                        <button type="button" @click="openPtBulkLogModal({ id: {{ $pkg->id }}, member_name: memberName, package_name: packageName, remaining_sessions: Math.max(0, total - used) }, () => executeLogOne())" :disabled="logging || used >= total" title="Log today's session or missed past dates" class="px-2 py-1 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-400 text-xs font-semibold dark:border-emerald-500/30 flex items-center gap-1 whitespace-nowrap transition-all disabled:opacity-50 cursor-pointer">
                                                    @else
                                                        <button type="button" @click="logOne()" :disabled="logging || used >= total" title="Log 1 session completed" class="px-2 py-1 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-400 text-xs font-semibold dark:border-emerald-500/30 flex items-center gap-1 whitespace-nowrap transition-all disabled:opacity-50 cursor-pointer">
                                                    @endif
                                                        <template x-if="!logging">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                                        </template>
                                                        <template x-if="logging">
                                                            <svg class="w-3 h-3 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                                        </template>
                                                        <span x-text="logging ? 'Logging...' : 'Log'">Log</span>
                                                    </button>
                                                </form>
                                            @endif

                                            @if($pkg->status === 'ACTIVE')
                                                @php
                                                    $ptPkgPayload = [
                                                        'id' => $pkg->id,
                                                        'member_name' => $pkg->member?->full_name ?? 'Member',
                                                        'package_name' => $pkg->package_name,
                                                        'trainer_id' => $pkg->trainer_id,
                                                        'total_sessions' => (int) $pkg->total_sessions,
                                                        'final_amount' => (float) $pkg->final_amount,
                                                        'paid_amount' => (float) $pkg->paid_amount,
                                                    ];
                                                @endphp
                                                @if((float) $pkg->paid_amount < (float) $pkg->final_amount)
                                                    <button type="button" @click="openPtCollectModal({{ Js::from($ptPkgPayload) }})"
                                                        title="Collect partial / balance payment"
                                                        class="px-2 py-1 rounded bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-500 text-xs font-semibold border border-emerald-500/30 whitespace-nowrap transition-all cursor-pointer">
                                                        Pay Due
                                                    </button>
                                                @endif
                                                <button type="button" @click="openPtChangeModal({{ Js::from($ptPkgPayload) }})"
                                                    title="Upgrade or downgrade PT package"
                                                    class="px-2 py-1 rounded bg-indigo-500/15 hover:bg-indigo-500/25 text-indigo-400 text-xs font-semibold border border-indigo-500/30 whitespace-nowrap transition-all cursor-pointer">
                                                    Change
                                                </button>
                                                <form action="{{ route('app.pt-packages.cancel', $pkg->id) }}" method="POST" 
                                                      data-confirm="Are you sure you want to cancel this PT package for {{ addslashes($pkg->member->full_name ?? 'this member') }}?" 
                                                      data-confirm-title="Cancel Personal Training Package" 
                                                      data-confirm-btn="Yes, Cancel Package" 
                                                      data-confirm-type="warning" 
                                                      class="inline">
                                                    @csrf
                                                    <button type="submit" title="Cancel package" class="p-1 rounded text-fg-muted hover:text-rose-600 hover:bg-rose-50 dark:text-fg-muted dark:hover:text-rose-400 dark:hover:bg-rose-500/10 transition-colors cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="py-8 text-center text-fg-muted dark:text-fg-muted">
                                        <div class="w-10 h-10 rounded-xl bg-raised dark:bg-surface flex items-center justify-center mx-auto mb-2 border border-line dark:border-line text-fg-muted dark:text-fg-muted">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                        </div>
                                        <p class="font-semibold text-fg dark:text-white text-xs">No PT packages found</p>
                                        <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Assign a personal training package to get started.</p>
                                        <button @click="showAssignModal = true" class="mt-3 px-3 py-1.5 rounded-lg bg-accent text-accent-on font-semibold text-xs hover:bg-accent transition-colors ops-primary">
                                            Assign PT Package
                                        </button>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($packages->hasPages())
                    <div class="p-3 border-t border-line dark:border-line bg-raised dark:bg-slate-950/40">
                        {{ $packages->links() }}
                    </div>
                @endif
            </div>
        </div>

        <!-- ==================== TAB 2: PT SESSIONS ==================== -->
        <div x-show="activeTab === 'sessions'" x-cloak class="space-y-4">
            <!-- Header with Sub-tabs (Dashboard, Scheduled, Calendar, Session Log) -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-fg dark:text-white tracking-tight">PT Sessions</h3>
                    <p class="text-xs text-fg-muted dark:text-fg-muted">Schedule, track, and manage personal training sessions</p>
                </div>

                <!-- Subtab Selector -->
                <div class="gdh-tabs" role="group" aria-label="PT session views">
                    <button @click="sessionsSubTab = 'dashboard'" type="button" class="gdh-tab" :aria-pressed="sessionsSubTab === 'dashboard' ? 'true' : 'false'">
                        Dashboard
                    </button>
                    <button @click="sessionsSubTab = 'scheduled'" type="button" class="gdh-tab" :aria-pressed="sessionsSubTab === 'scheduled' ? 'true' : 'false'">
                        Scheduled
                    </button>
                    <button @click="sessionsSubTab = 'calendar'" type="button" class="gdh-tab" :aria-pressed="sessionsSubTab === 'calendar' ? 'true' : 'false'">
                        Calendar
                    </button>
                    <button @click="sessionsSubTab = 'logs'" type="button" class="gdh-tab" :aria-pressed="sessionsSubTab === 'logs' ? 'true' : 'false'">
                        Session Log
                    </button>
                </div>
            </div>

            <!-- ================= SUBTAB 1: DASHBOARD ================= -->
            <div x-show="sessionsSubTab === 'dashboard'" class="space-y-4">
                <!-- 5 Session KPI Cards -->
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
                    <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line">
                        <div class="text-xs font-semibold text-fg-muted dark:text-fg-muted">ACTIVE PACKAGES</div>
                        <div class="text-xl font-semibold text-fg dark:text-white mt-1">{{ $activePackagesCount }}</div>
                    </div>
                    <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-amber-300 dark:border-amber-500/30">
                        <div class="text-xs font-semibold text-amber-600 dark:text-amber-400 flex items-center justify-between">
                            <span>PENDING QR CONFIRM</span>
                            @if($pendingConfirmationCount > 0)
                                <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                            @endif
                        </div>
                        <div class="text-xl font-semibold text-amber-500 dark:text-amber-400 mt-1 flex items-center gap-1.5">
                            <span>{{ $pendingConfirmationCount }}</span>
                            @if($pendingConfirmationCount > 0)
                                <span class="text-xs font-semibold px-1.5 py-0.2 rounded bg-amber-500/20 text-amber-400">Action Req.</span>
                            @endif
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-emerald-500/30">
                        <div class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">CONFIRMED TODAY</div>
                        <div class="text-xl font-semibold text-emerald-600 dark:text-emerald-400 mt-1">{{ $todayCompletedCount }}</div>
                    </div>
                    <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-indigo-500/20">
                        <div class="text-xs font-semibold text-indigo-600 dark:text-indigo-400">THIS MONTH</div>
                        <div class="text-xl font-semibold text-fg dark:text-white mt-1">{{ $thisMonthSessionsCount }}</div>
                    </div>
                    <div class="p-3 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-rose-500/30 shadow-sm col-span-2 sm:col-span-1 lg:col-span-1 {{ $issuesReportedCount > 0 ? 'border-rose-500/40 bg-rose-500/5' : '' }}">
                        <div class="text-xs font-semibold text-rose-600 dark:text-rose-400 flex items-center justify-between">
                            <span>ISSUES REPORTED</span>
                            @if($issuesReportedCount > 0)
                                <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                            @endif
                        </div>
                        <div class="text-xl font-semibold text-rose-600 dark:text-rose-400 mt-1">{{ $issuesReportedCount }}</div>
                    </div>
                </div>

                <!-- Upcoming Sessions vs Recently Completed -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <!-- Left: Upcoming Sessions -->
                    <div class="space-y-2.5">
                        <div class="flex items-center gap-1.5 text-xs font-semibold text-fg dark:text-white">
                            <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                            <span>Upcoming Sessions</span>
                        </div>

                        <div class="space-y-2">
                            @forelse($upcomingSessions as $sess)
                                @php $sessMemberPhoto = $resolvePtPhoto($sess->member?->photo_path); @endphp
                                <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line hover:border-line dark:hover:border-line transition-colors flex items-center justify-between">
                                    <div class="flex items-center gap-2.5">
                                        <div class="relative w-8 h-8 rounded-lg bg-blue-50 dark:bg-blue-500/10 text-blue-600 dark:text-blue-400 font-semibold text-xs flex items-center justify-center border border-blue-200 dark:border-blue-500/20 shrink-0 overflow-hidden">
                                            <span>{{ substr($sess->member?->first_name ?? 'M', 0, 1) }}{{ substr($sess->member?->last_name ?? '', 0, 1) }}</span>
                                            @if($sessMemberPhoto)
                                                <img src="{{ $sessMemberPhoto }}" alt="{{ $sess->member?->full_name ?? 'Member' }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover object-top" onerror="this.remove()">
                                            @endif
                                        </div>
                                        <div>
                                            <div class="font-semibold text-fg dark:text-white text-xs">{{ $sess->member?->full_name ?? 'Member' }}</div>
                                            <div class="text-xs text-fg-muted dark:text-fg-muted">
                                                {{ $sess->trainer?->full_name ?? 'Trainer' }} &bull; <span class="text-fg-muted dark:text-fg-muted">{{ $sess->focus_area ?? 'PT Session' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-xs font-semibold text-blue-600 dark:text-blue-400">{{ \Carbon\Carbon::parse($sess->start_time)->format('g:i A') }}</div>
                                        <div class="text-xs text-fg-muted dark:text-fg-muted mb-1">{{ $sess->session_date->format('d M Y') }}</div>
                                        <form action="{{ route('app.pt-sessions.complete', $sess->id) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="px-2 py-0.5 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-400 text-xs font-semibold dark:border-emerald-500/30 transition-all">
                                                Mark Done
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @empty
                                <div class="p-8 text-center bg-raised dark:bg-slate-900/60 border border-line dark:border-line rounded-xl text-fg-muted dark:text-fg-muted text-xs">
                                    <p class="text-fg-muted dark:text-fg-muted font-semibold">No upcoming sessions</p>
                                    <button @click="showScheduleModal = true" class="mt-1 text-indigo-600 dark:text-indigo-400 hover:text-indigo-500 dark:hover:text-indigo-300 text-xs font-semibold underline">
                                        Schedule a session
                                    </button>
                                </div>
                            @endforelse
                        </div>
                    </div>

                    <!-- Right: Recently Completed -->
                    <div class="space-y-2.5">
                        <div class="flex items-center gap-1.5 text-xs font-semibold text-fg dark:text-white">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            <span>Recently Completed</span>
                        </div>

                        <div class="space-y-2">
                            @forelse($recentCompletedSessions as $sess)
                                @php $sessMemberPhoto = $resolvePtPhoto($sess->member?->photo_path); @endphp
                                <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line hover:border-line dark:hover:border-line transition-colors flex items-center justify-between">
                                    <div class="flex items-center gap-2.5">
                                        <div class="relative w-8 h-8 rounded-lg bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted font-semibold text-xs flex items-center justify-center border border-line dark:border-line shrink-0 overflow-hidden">
                                            <span>{{ substr($sess->member?->first_name ?? 'M', 0, 1) }}{{ substr($sess->member?->last_name ?? '', 0, 1) }}</span>
                                            @if($sessMemberPhoto)
                                                <img src="{{ $sessMemberPhoto }}" alt="{{ $sess->member?->full_name ?? 'Member' }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover object-top" onerror="this.remove()">
                                            @endif
                                        </div>
                                        <div>
                                            <div class="font-semibold text-fg dark:text-white text-xs">{{ $sess->member?->full_name ?? 'Member' }}</div>
                                            <div class="text-xs text-fg-muted dark:text-fg-muted">
                                                {{ $sess->trainer?->full_name ?? 'Trainer' }} &bull; {{ $sess->memberPtPackage?->package_name ?? '1 Month' }}
                                            </div>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-xs font-semibold text-fg dark:text-white">{{ $sess->completed_at ? $sess->completed_at->format('g:i A') : \Carbon\Carbon::parse($sess->start_time)->format('g:i A') }}</div>
                                        <div class="text-xs text-fg-muted dark:text-fg-muted mb-0.5">{{ $sess->session_date->format('d M Y') }}</div>
                                        <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">done</span>
                                    </div>
                                </div>
                            @empty
                                <div class="p-8 text-center bg-raised dark:bg-slate-900/60 border border-line dark:border-line rounded-xl text-fg-muted dark:text-fg-muted text-xs">
                                    <p class="text-fg-muted dark:text-fg-muted font-semibold">No recently completed sessions yet.</p>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            <!-- ================= SUBTAB 2: CALENDAR ================= -->
            <div x-show="sessionsSubTab === 'calendar'" class="space-y-3">
                <!-- Month Navigator Header -->
                <div class="flex items-center justify-between p-2.5 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line">
                    <span class="text-xs font-semibold text-fg dark:text-white">{{ now()->format('F Y') }}</span>
                    <span class="text-xs text-fg-muted dark:text-fg-muted">Current Month Schedule</span>
                </div>

                @php
                    $startOfMonth = now()->startOfMonth();
                    $endOfMonth = now()->endOfMonth();
                    $startDayOfWeek = $startOfMonth->dayOfWeek;
                    $daysInMonth = $startOfMonth->daysInMonth;
                    $prevMonthDays = now()->subMonth()->daysInMonth;
                @endphp

                <div class="rounded-xl bg-surface dark:bg-surface border border-line dark:border-line overflow-hidden">
                    <!-- Week Day Headers -->
                    <div class="grid grid-cols-7 border-b border-line dark:border-line bg-raised dark:bg-slate-950/60 text-center text-xs font-semibold text-fg-muted dark:text-fg-muted py-1.5">
                        <div>SUN</div>
                        <div>MON</div>
                        <div>TUE</div>
                        <div>WED</div>
                        <div>THU</div>
                        <div>FRI</div>
                        <div>SAT</div>
                    </div>

                    <!-- Day Cells -->
                    <div class="grid grid-cols-7 divide-x divide-y divide-line dark:divide-line text-xs">
                        {{-- Previous Month Leading Days --}}
                        @for($i = $startDayOfWeek - 1; $i >= 0; $i--)
                            @php $dayNum = $prevMonthDays - $i; @endphp
                            <div class="p-1.5 bg-raised dark:bg-slate-950/30 text-fg-muted dark:text-fg-muted min-h-[60px] font-semibold text-xs">
                                <span>{{ $dayNum }}</span>
                            </div>
                        @endfor

                        {{-- Current Month Days --}}
                        @for($d = 1; $d <= $daysInMonth; $d++)
                            @php
                                $cellDate = now()->setDay($d)->toDateString();
                                $daySessions = $allSessions->where('session_date', $cellDate);
                                $isToday = $cellDate === now()->toDateString();
                            @endphp
                            <div class="p-1.5 min-h-[60px] {{ $isToday ? 'bg-indigo-50/50 dark:bg-indigo-950/20 ring-1 ring-inset ring-indigo-500/30' : 'bg-white dark:bg-slate-900/40' }} hover:bg-slate-50 dark:hover:bg-slate-800/30 transition-colors flex flex-col justify-between">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-[10px] font-bold {{ $isToday ? 'text-indigo-600 dark:text-indigo-400 font-black' : 'text-slate-700 dark:text-slate-300' }}">{{ $d }}</span>
                                    @if($isToday)
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                    @endif
                                </div>

                                <div class="space-y-0.5">
                                    @foreach($daySessions as $sess)
                                        <div class="px-1.5 py-0.5 rounded bg-teal-50 dark:bg-teal-950/80 border border-teal-200 dark:border-teal-500/30 text-teal-800 dark:text-teal-300 text-xs font-semibold truncate flex items-center gap-1">
                                            <span>{{ \Carbon\Carbon::parse($sess->start_time)->format('H:i') }}</span>
                                            <span class="truncate">{{ $sess->member?->first_name ?? 'Member' }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endfor

                        {{-- Next Month Trailing Days --}}
                        @php
                            $totalCells = $startDayOfWeek + $daysInMonth;
                            $trailingDays = (7 - ($totalCells % 7)) % 7;
                        @endphp
                        @for($t = 1; $t <= $trailingDays; $t++)
                            <div class="p-1.5 bg-raised dark:bg-slate-950/30 text-fg-muted dark:text-fg-muted min-h-[60px] font-semibold text-xs">
                                <span>{{ $t }}</span>
                            </div>
                        @endfor
                    </div>
                </div>
            </div>

            <!-- ================= SUBTAB 3 & 4: SESSION LOG ================= -->
            <div x-show="sessionsSubTab === 'logs' || sessionsSubTab === 'scheduled'" class="space-y-3.5">
                <!-- 3 Stat KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line">
                        <div class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">SESSIONS</div>
                        <div class="text-xl font-semibold text-fg dark:text-white mt-1">{{ $allSessions->total() }}</div>
                    </div>
                    <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line">
                        <div class="text-xs font-semibold text-blue-600 dark:text-blue-400">UNIQUE MEMBERS</div>
                        <div class="text-xl font-semibold text-fg dark:text-white mt-1">{{ $allSessions->pluck('member_id')->unique()->count() }}</div>
                    </div>
                    <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line">
                        <div class="text-xs font-semibold text-amber-600 dark:text-amber-400">UNIQUE TRAINERS</div>
                        <div class="text-xl font-semibold text-fg dark:text-white mt-1">{{ $allSessions->pluck('trainer_id')->filter()->unique()->count() }}</div>
                    </div>
                </div>

                <!-- Session Log Filter Toolbar with Status Pills -->
                <div class="p-3 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line space-y-2.5">
                    
                    <!-- Quick Status Pills -->
                    @php
                        $sessionBaseFilters = array_filter([
                            'tab' => 'sessions',
                            'subtab' => 'logs',
                            'from_date' => request('from_date'),
                            'to_date' => request('to_date'),
                            'trainer_id' => request('tab') === 'sessions' ? request('trainer_id') : null,
                            'member_search' => request('member_search'),
                        ], fn ($v) => $v !== null && $v !== '');
                    @endphp
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-1 text-xs">
                        <span class="text-xs font-semibold text-fg-muted shrink-0 mr-1">Filter:</span>
                        <a href="{{ route('app.pt.index', array_merge($sessionBaseFilters, ['session_status' => 'all'])) }}" 
                           class="px-2.5 py-1 rounded-lg font-bold text-[11px] transition-all shrink-0 {{ !request('session_status') || request('session_status') === 'all' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200' }}">
                            All
                        </a>
                        <a href="{{ route('app.pt.index', array_merge($sessionBaseFilters, ['session_status' => 'PENDING'])) }}" 
                           class="px-2.5 py-1 rounded-lg font-bold text-[11px] transition-all shrink-0 flex items-center gap-1 {{ request('session_status') === 'PENDING' ? 'bg-amber-500 text-slate-950 font-black shadow-sm' : 'bg-amber-500/10 text-amber-500 hover:bg-amber-500/20' }}">
                            <span>⏳ Pending</span>
                            @if($pendingConfirmationCount > 0)
                                <span class="px-1 py-0.2 rounded-full text-xs bg-amber-500/30 text-amber-400 font-semibold">{{ $pendingConfirmationCount }}</span>
                            @endif
                        </a>
                        <a href="{{ route('app.pt.index', array_merge($sessionBaseFilters, ['session_status' => 'COMPLETED'])) }}" 
                           class="px-2.5 py-1 rounded-lg font-bold text-[11px] transition-all shrink-0 flex items-center gap-1 {{ in_array(request('session_status'), ['COMPLETED', 'CONFIRMED']) ? 'bg-emerald-600 text-white shadow-sm' : 'bg-emerald-500/10 text-emerald-400 hover:bg-emerald-500/20' }}">
                            <span>✓ Confirmed</span>
                        </a>
                        <a href="{{ route('app.pt.index', array_merge($sessionBaseFilters, ['session_status' => 'ISSUE_REPORTED'])) }}" 
                           class="px-2.5 py-1 rounded-lg font-bold text-[11px] transition-all shrink-0 flex items-center gap-1 {{ request('session_status') === 'ISSUE_REPORTED' ? 'bg-rose-600 text-white shadow-sm' : 'bg-rose-500/10 text-rose-400 hover:bg-rose-500/20' }}">
                            <span>⚠️ Issue Reported</span>
                            @if($issuesReportedCount > 0)
                                <span class="px-1 py-0.2 rounded-full text-xs bg-rose-500/30 text-rose-400 font-semibold">{{ $issuesReportedCount }}</span>
                            @endif
                        </a>
                        <a href="{{ route('app.pt.index', array_merge($sessionBaseFilters, ['session_status' => 'SCHEDULED'])) }}" 
                           class="px-2.5 py-1 rounded-lg font-bold text-[11px] transition-all shrink-0 {{ request('session_status') === 'SCHEDULED' ? 'bg-blue-600 text-white shadow-sm' : 'bg-blue-500/10 text-blue-400 hover:bg-blue-500/20' }}">
                            📅 Scheduled
                        </a>
                    </div>

                    <form action="{{ route('app.pt.index') }}" method="GET" class="flex flex-wrap items-end gap-2.5 pt-1 border-t border-line dark:border-line">
                        <input type="hidden" name="tab" value="sessions">
                        <input type="hidden" name="subtab" value="logs">
                        @if(request('session_status'))
                            <input type="hidden" name="session_status" value="{{ request('session_status') }}">
                        @endif

                        <div class="w-36">
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-0.5">From</label>
                            <input type="date" name="from_date" value="{{ request('from_date') }}" onchange="this.form.submit()" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>

                        <div class="w-36">
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-0.5">To</label>
                            <input type="date" name="to_date" value="{{ request('to_date') }}" onchange="this.form.submit()" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>

                        <div class="w-40">
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-0.5">Trainer</label>
                            <select name="trainer_id" onchange="this.form.submit()" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none cursor-pointer">
                                <option value="all">All Trainers</option>
                                @foreach($trainers as $tr)
                                    <option value="{{ $tr->id }}" {{ request('tab') === 'sessions' && request('trainer_id') == $tr->id ? 'selected' : '' }}>{{ $tr->full_name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex-grow min-w-[180px]">
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-0.5">Member</label>
                            <input type="text" name="member_search" value="{{ request('member_search') }}" placeholder="name / phone / code" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all cursor-pointer ops-primary">
                                Apply Filter
                            </button>
                            @if(request('from_date') || request('to_date') || request('member_search') || (request('tab') === 'sessions' && request('trainer_id') && request('trainer_id') !== 'all') || (request('session_status') && request('session_status') !== 'all'))
                                <a href="{{ route('app.pt.index', ['tab' => 'sessions', 'subtab' => 'logs']) }}" class="px-2.5 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all">
                                    Clear
                                </a>
                            @endif
                        </div>
                    </form>
                </div>

                <!-- Session Log Table in Amber & Navy Theme -->
                <div class="rounded-xl bg-surface dark:bg-surface border border-line dark:border-line overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-raised dark:bg-slate-950/60 text-fg-muted dark:text-fg-muted text-xs font-semibold border-b border-line dark:border-line">
                                <tr>
                                    <th class="py-2.5 px-3">Date / Time</th>
                                    <th class="py-2.5 px-3">Member</th>
                                    <th class="py-2.5 px-3">Trainer</th>
                                    <th class="py-2.5 px-3">Package &amp; Balance</th>
                                    <th class="py-2.5 px-3">Status</th>
                                    <th class="py-2.5 px-3">Audit Details</th>
                                    @if(auth()->user()?->role === 'gym_owner')
                                        <th class="py-2.5 px-3">Client Feedback</th>
                                    @endif
                                    <th class="py-2.5 px-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line dark:divide-line font-medium text-fg-muted dark:text-fg-muted">
                                @forelse($allSessions as $sess)
                                    <tr class="hover:bg-raised dark:hover:bg-raised transition-colors">
                                        <!-- DATE / TIME -->
                                        <td class="py-2.5 px-3 font-semibold text-fg dark:text-white">
                                            <div>{{ $sess->session_date->format('M d, Y') }}</div>
                                            <div class="text-xs text-fg-muted dark:text-fg-muted">
                                                {{ \Carbon\Carbon::parse($sess->start_time)->format('g:i A') }} &bull; {{ $sess->duration_minutes }}m
                                            </div>
                                        </td>

                                        <!-- MEMBER -->
                                        @php
                                            $histMemberPhoto = $resolvePtPhoto($sess->member?->photo_path);
                                            $histTrainerPhoto = $resolvePtPhoto($sess->trainer?->photo_path);
                                        @endphp
                                        <td class="py-2.5 px-3">
                                            <div class="flex items-center gap-2">
                                                <div class="relative w-7 h-7 rounded-full bg-indigo-50 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-400 font-semibold text-xs flex items-center justify-center border border-indigo-200 dark:border-indigo-500/30 shrink-0 overflow-hidden">
                                                    <span>{{ substr($sess->member?->first_name ?? 'M', 0, 1) }}</span>
                                                    @if($histMemberPhoto)
                                                        <img src="{{ $histMemberPhoto }}" alt="{{ $sess->member?->full_name ?? 'Member' }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover object-top" onerror="this.remove()">
                                                    @endif
                                                </div>
                                                <div>
                                                    <div class="font-semibold text-fg dark:text-white">{{ $sess->member?->full_name }}</div>
                                                    <div class="text-xs text-fg-muted dark:text-fg-muted">
                                                        {{ $sess->member?->phone }}
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- TRAINER -->
                                        <td class="py-2.5 px-3 text-fg dark:text-fg font-medium">
                                            @if($sess->trainer)
                                                <div class="flex items-center gap-2">
                                                    <div class="relative w-6 h-6 rounded-full bg-amber-500/10 text-amber-600 dark:text-amber-400 font-semibold text-xs flex items-center justify-center border border-amber-500/20 shrink-0 overflow-hidden">
                                                        <span>{{ substr($sess->trainer->first_name, 0, 1) }}</span>
                                                        @if($histTrainerPhoto)
                                                            <img src="{{ $histTrainerPhoto }}" alt="{{ $sess->trainer->full_name }}" loading="lazy" class="absolute inset-0 w-full h-full object-cover object-top" onerror="this.remove()">
                                                        @endif
                                                    </div>
                                                    <span>{{ $sess->trainer->full_name }}</span>
                                                </div>
                                            @else
                                                <span>Unassigned</span>
                                            @endif
                                        </td>

                                        <!-- PACKAGE & BALANCE -->
                                        <td class="py-2.5 px-3">
                                            <div class="font-semibold text-fg dark:text-white">{{ $sess->memberPtPackage?->package_name ?? 'PT Package' }}</div>
                                            <div class="text-xs text-fg-muted dark:text-fg-muted whitespace-nowrap">
                                                @if($sess->memberPtPackage)
                                                    @if(isset($sessionSequenceMap[$sess->id]))
                                                        <span>Session #{{ $sessionSequenceMap[$sess->id]['number'] }} &bull; {{ $sessionSequenceMap[$sess->id]['remaining'] }} left / {{ $sess->memberPtPackage->total_sessions }}</span>
                                                    @else
                                                        <span>{{ $sess->memberPtPackage->remaining_sessions }} left / {{ $sess->memberPtPackage->total_sessions }}</span>
                                                    @endif
                                                @else
                                                    <span>-</span>
                                                @endif
                                            </div>
                                        </td>

                                        <!-- STATUS BADGE -->
                                        <td class="py-2.5 px-3">
                                            @if($sess->status === 'PENDING')
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-amber-500/15 text-amber-500 dark:text-amber-400 border border-amber-500/30">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                                                    <span>Pending Member QR</span>
                                                </span>
                                            @elseif(in_array($sess->status, ['CONFIRMED', 'COMPLETED']))
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30">
                                                    <span>✓</span>
                                                    <span>Confirmed</span>
                                                </span>
                                            @elseif($sess->status === 'ISSUE_REPORTED')
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-500/30" title="{{ $sess->issue_notes }}">
                                                    <span>⚠️</span>
                                                    <span>Issue Reported</span>
                                                </span>
                                            @elseif($sess->status === 'SCHEDULED')
                                                <span class="px-2 py-0.5 rounded text-xs font-semibold bg-blue-500/15 text-blue-600 dark:text-blue-400 border border-blue-500/30">
                                                    Scheduled
                                                </span>
                                            @elseif($sess->status === 'CANCELLED')
                                                <span class="px-2 py-0.5 rounded text-xs font-semibold bg-slate-500/15 text-fg-muted border border-slate-500/30">
                                                    Cancelled
                                                </span>
                                            @else
                                                <span class="px-2 py-0.5 rounded text-xs font-semibold bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted">
                                                    {{ $sess->status }}
                                                </span>
                                            @endif
                                        </td>

                                        <!-- AUDIT DETAILS -->
                                        <td class="py-2.5 px-3 text-xs text-fg-muted dark:text-fg-muted">
                                            @if($sess->status === 'PENDING')
                                                <div>Logged by <strong class="text-fg dark:text-fg">{{ $sess->loggedByUser?->name ?? 'Staff' }}</strong></div>
                                                <div class="text-xs text-fg-muted">{{ $sess->created_at?->diffForHumans() }}</div>
                                            @elseif(in_array($sess->status, ['CONFIRMED', 'COMPLETED']))
                                                <div>Confirmed at <strong class="text-emerald-600 dark:text-emerald-400">{{ $sess->confirmed_at?->format('h:i A, d M') ?? $sess->completed_at?->format('h:i A, d M') }}</strong></div>
                                                <div class="text-xs text-fg-muted">Logged by {{ $sess->loggedByUser?->name ?? 'Staff' }}</div>
                                            @elseif($sess->status === 'ISSUE_REPORTED')
                                                <div class="text-rose-500 dark:text-rose-400 font-semibold line-clamp-1" title="{{ $sess->issue_notes }}">
                                                    &ldquo;{{ $sess->issue_notes }}&rdquo;
                                                </div>
                                                <div class="text-xs text-fg-muted">Reported {{ $sess->issue_reported_at?->diffForHumans() }}</div>
                                            @else
                                                <div>Logged by {{ $sess->loggedByUser?->name ?? 'Staff' }}</div>
                                            @endif
                                        </td>

                                        @if(auth()->user()?->role === 'gym_owner')
                                            <!-- OWNER-ONLY CLIENT FEEDBACK -->
                                            <td class="py-2.5 px-3 text-xs max-w-[220px]">
                                                @if($sess->rating || $sess->member_feedback)
                                                    @if($sess->rating)
                                                        <div class="font-semibold text-amber-500 whitespace-nowrap">
                                                            {{ str_repeat('★', (int) $sess->rating) }}{{ str_repeat('☆', max(0, 5 - (int) $sess->rating)) }}
                                                            <span class="text-[11px] text-fg-muted">({{ $sess->rating }}/5)</span>
                                                        </div>
                                                    @endif
                                                    @if($sess->member_feedback)
                                                        <div class="text-fg dark:text-slate-300 italic line-clamp-2 mt-0.5" title="{{ $sess->member_feedback }}">&ldquo;{{ $sess->member_feedback }}&rdquo;</div>
                                                    @endif
                                                @else
                                                    <span class="text-fg-muted">—</span>
                                                @endif
                                            </td>
                                        @endif

                                        <!-- ACTIONS -->
                                        <td class="py-2.5 px-3 text-right">
                                            <div class="flex items-center justify-end gap-1.5">
                                                @if($sess->status === 'PENDING')
                                                    <button type="button" 
                                                            @click="showExistingQr({{ $sess->id }}, '{{ $sess->confirmation_token }}', '{{ route('pt-session.confirm', ['token' => $sess->confirmation_token]) }}', '{{ addslashes($sess->member?->full_name ?? '') }}', '{{ addslashes($sess->trainer?->full_name ?? '') }}', '{{ addslashes($sess->memberPtPackage?->package_name ?? '') }}', {{ $sess->duration_minutes }}, '{{ $sess->otp_code }}', 'PENDING')"
                                                            title="Display QR on Screen for Member to Scan" 
                                                            class="px-2 py-1 rounded bg-amber-500 text-slate-950 font-semibold text-xs hover:bg-amber-400 transition-all flex items-center gap-1 cursor-pointer">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                                                        <span>Show QR</span>
                                                    </button>

                                                    <form action="{{ route('app.pt-sessions.cancel-pending', $sess->id) }}" method="POST" class="inline" onsubmit="return confirm('Cancel this pending session?');">
                                                        @csrf
                                                        <button type="submit" title="Cancel pending session" class="p-1 rounded text-fg-muted hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition-colors">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </form>
                                                @elseif($sess->status === 'SCHEDULED')
                                                    <form action="{{ route('app.pt-sessions.complete', $sess->id) }}" method="POST" class="inline">
                                                        @csrf
                                                        <button type="submit" title="Mark Done" class="px-2 py-0.5 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 dark:text-emerald-400 text-xs font-semibold dark:border-emerald-500/30 transition-all">
                                                            Complete
                                                        </button>
                                                    </form>
                                                @elseif($sess->status === 'ISSUE_REPORTED')
                                                    <button type="button" @click="alert('Member Issue Note:\n\n{{ addslashes($sess->issue_notes) }}')" class="px-2 py-0.5 rounded bg-rose-500/10 text-rose-400 border border-rose-500/20 text-xs font-semibold hover:bg-rose-500/20">
                                                        View Note
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="py-6 text-center text-fg-muted dark:text-fg-muted text-xs">
                                            No session log records found.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==================== TAB 3: PT PLAN CATALOG ==================== -->
        <div x-show="activeTab === 'plans'" x-cloak class="space-y-4">
            <!-- Header -->
            <div>
                <h3 class="text-sm font-semibold text-fg dark:text-white tracking-tight">PT Plan Catalog</h3>
                <p class="text-xs text-fg-muted dark:text-fg-muted">Reusable personal training templates with sessions, validity, pricing, and trainer commission.</p>
            </div>

            <!-- Plans Table -->
            <div class="rounded-xl bg-surface dark:bg-surface border border-line dark:border-line overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-raised dark:bg-slate-950/60 text-fg-muted dark:text-fg-muted text-xs font-semibold border-b border-line dark:border-line">
                            <tr>
                                <th class="py-2.5 px-3 w-10 text-center">#</th>
                                <th class="py-2.5 px-3">Name</th>
                                <th class="py-2.5 px-3">Sessions</th>
                                <th class="py-2.5 px-3">Validity</th>
                                <th class="py-2.5 px-3">Price</th>
                                @if(auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin())
                                    <th class="py-2.5 px-3">Commission</th>
                                @endif
                                <th class="py-2.5 px-3">GST</th>
                                <th class="py-2.5 px-3">Sold</th>
                                <th class="py-2.5 px-3">Status</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line dark:divide-line font-medium text-fg-muted dark:text-fg-muted">
                            @forelse($plans as $index => $plan)
                                <tr class="hover:bg-raised dark:hover:bg-raised transition-colors">
                                    <!-- # -->
                                    <td class="py-2.5 px-3 text-center font-semibold text-fg-muted dark:text-fg-muted">
                                        {{ $index + 1 }}
                                    </td>

                                    <!-- Name -->
                                    <td class="py-2.5 px-3">
                                        <div class="font-semibold text-fg dark:text-white">{{ $plan->name }}</div>
                                        @if($plan->description)
                                            <div class="text-xs text-fg-muted dark:text-fg-muted line-clamp-1 mt-0.5">{{ $plan->description }}</div>
                                        @endif
                                        <div class="flex items-center gap-1 mt-0.5">
                                            @if($plan->includes_gate_pass)
                                                <span class="px-1 py-0.2 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400 text-xs font-semibold dark:border-emerald-500/20">Gate Pass</span>
                                            @endif
                                            @if($plan->show_on_mobile_app)
                                                <span class="px-1 py-0.2 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-400 text-xs font-semibold dark:border-indigo-500/20">Mobile App</span>
                                            @endif
                                        </div>
                                    </td>

                                    <!-- Sessions -->
                                    <td class="py-2.5 px-3">
                                        <span class="px-2 py-0.5 rounded bg-raised dark:bg-surface border border-line dark:border-line font-semibold text-fg dark:text-white text-xs">
                                            {{ $plan->total_sessions }}
                                        </span>
                                    </td>

                                    <!-- Validity -->
                                    <td class="py-2.5 px-3 font-semibold text-fg-muted dark:text-fg-muted">
                                        {{ $plan->validity_days }} Days
                                    </td>

                                    <!-- Price -->
                                    <td class="py-2.5 px-3">
                                        <div class="font-semibold text-fg dark:text-white">{{ $currency }}{{ number_format($plan->default_price, 2) }}</div>
                                        @if($plan->gst_rate > 0)
                                            <div class="text-xs text-fg-muted dark:text-fg-muted">
                                                {{ $plan->price_includes_gst ? 'Incl. GST' : '+ ' . number_format($plan->gst_rate, 0) . '% GST' }}
                                            </div>
                                        @endif
                                    </td>

                                    @if(auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin())
                                    <!-- Commission -->
                                    <td class="py-2.5 px-3">
                                        @if($plan->trainer_commission_percent !== null && (float)$plan->trainer_commission_percent > 0)
                                            <span class="font-semibold text-amber-600 dark:text-amber-400">{{ number_format($plan->trainer_commission_percent, 2) }}%</span>
                                        @else
                                            <span class="text-fg-muted dark:text-fg-muted">-</span>
                                        @endif
                                    </td>
                                    @endif

                                    <!-- GST -->
                                    <td class="py-2.5 px-3 text-fg-muted dark:text-fg-muted">
                                        @if($plan->gst_rate > 0)
                                            <div>SAC {{ $plan->sac_code ?? '999723' }}</div>
                                            <div class="text-xs text-fg-muted dark:text-fg-muted">{{ number_format($plan->gst_rate, 0) }}% Rate</div>
                                        @else
                                            <span class="text-fg-muted dark:text-fg-muted">Exempt / -</span>
                                        @endif
                                    </td>

                                    <!-- Sold -->
                                    <td class="py-2.5 px-3">
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-indigo-50 dark:bg-indigo-500/10 text-indigo-700 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-500/20">
                                            {{ $plan->member_pt_packages_count ?? 0 }} sold
                                        </span>
                                    </td>

                                    <!-- Status -->
                                    <td class="py-2.5 px-3">
                                        @if($plan->is_active)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-emerald-400"></span>
                                                Active
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-raised text-fg-muted border border-line dark:bg-raised dark:text-fg-muted dark:border-line">
                                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400 dark:bg-slate-500"></span>
                                                Inactive
                                            </span>
                                        @endif
                                    </td>

                                    <!-- Actions -->
                                    <td class="py-2.5 px-3 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <!-- Edit Button -->
                                            <button @click="openEditPlan({{ Js::from($plan) }})" title="Edit PT Plan" class="p-1 rounded bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:hover:text-white dark:border-transparent transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>

                                            <!-- Toggle Power Button -->
                                            <form action="{{ route('app.pt-plans.toggle', $plan->id) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" title="{{ $plan->is_active ? 'Deactivate' : 'Activate' }}" class="p-1 rounded {{ $plan->is_active ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:hover:bg-emerald-500/20 dark:border-emerald-500/20' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 border border-slate-200 dark:bg-slate-800 dark:text-slate-500 dark:hover:text-slate-300 dark:border-transparent' }} transition-colors">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                                </button>
                                            </form>

                                            <!-- Delete Button -->
                                            <form action="{{ route('app.pt-plans.delete', $plan->id) }}" method="POST" 
                                                  data-confirm="Are you sure you want to delete the personal training plan '{{ addslashes($plan->name) }}'?" 
                                                  data-confirm-title="Delete PT Plan" 
                                                  data-confirm-btn="Yes, Delete Plan" 
                                                  data-confirm-type="danger" 
                                                  class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" title="Delete PT plan" class="p-1 rounded bg-raised hover:bg-rose-100 text-fg-muted hover:text-rose-600 border border-line dark:bg-raised dark:hover:bg-rose-500/20 dark:text-fg-muted dark:hover:text-rose-400 dark:border-transparent transition-colors cursor-pointer">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="py-8 text-center text-fg-muted dark:text-fg-muted">
                                        <div class="w-10 h-10 rounded-xl bg-raised dark:bg-surface flex items-center justify-center mx-auto mb-2 border border-line dark:border-line text-fg-muted dark:text-fg-muted">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                        </div>
                                        <p class="font-semibold text-fg dark:text-white text-xs">No PT plans defined yet</p>
                                        <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Create predefined PT packages to standardize pricing and assign them easily.</p>
                                        <button @click="openAddPlan()" class="mt-3 px-3 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-semibold text-xs hover:bg-amber-400 transition-colors">
                                            Create First PT Plan
                                        </button>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ==================== TAB 4: COACHES & TRAINERS ==================== -->
        <div x-show="activeTab === 'trainers'" x-cloak class="space-y-4">
            <!-- Header -->
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <div class="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center border border-indigo-200 dark:border-indigo-500/20">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white tracking-tight">All Trainers</h3>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">Manage certified coaches, personal trainers, assigned clients, and compensation</p>
                    </div>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-surface dark:bg-surface text-fg-muted dark:text-fg-muted border border-line dark:border-line">{{ $trainers->count() }} {{ Str::plural('trainer', $trainers->count()) }}</span>
            </div>

            <!-- Trainer Cards Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5">
                @forelse($trainers as $trainer)
                    <div class="p-3.5 rounded-xl bg-surface dark:bg-surface border border-line dark:border-line hover:border-line dark:hover:border-line transition-all flex flex-col justify-between">
                        <div>
                            <!-- Top Row: Avatar & Name & Badges -->
                            <div class="flex items-start gap-3 mb-3">
                                <div class="relative shrink-0">
                                    @if($trainer->photo_path)
                                        <img src="{{ Storage::url($trainer->photo_path) }}" alt="{{ $trainer->full_name }}" class="w-10 h-10 rounded-xl object-cover border border-line dark:border-line">
                                    @else
                                        <div class="w-10 h-10 rounded-xl text-indigo-600 dark:text-indigo-400 font-semibold text-xs flex items-center justify-center border border-indigo-200 dark:border-indigo-500/30 bg-surface border-line">
                                            {{ substr($trainer->first_name, 0, 1) }}{{ substr($trainer->last_name, 0, 1) }}
                                        </div>
                                    @endif
                                    <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full {{ $trainer->status === 'ACTIVE' ? 'bg-emerald-500 ring-1 ring-white dark:ring-slate-900' : 'bg-slate-400 dark:bg-slate-600 ring-1 ring-white dark:ring-slate-900' }}"></span>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5">
                                        <h4 class="font-semibold text-fg dark:text-white text-xs truncate">{{ $trainer->full_name }}</h4>
                                        @if($trainer->status === 'ACTIVE')
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-emerald-400 shrink-0"></span>
                                        @endif
                                    </div>
                                    <p class="text-xs text-fg-muted dark:text-fg-muted font-medium truncate">{{ $trainer->specialization ?? 'Personal Trainer' }}</p>

                                    <!-- Badges -->
                                    <div class="flex flex-wrap items-center gap-1 mt-1.5">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded text-xs font-semibold bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted border border-line dark:border-line">
                                            Staff
                                        </span>

                                        <a href="{{ route('app.staff.index', ['search' => $trainer->phone]) }}" class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20 hover:bg-emerald-100 dark:hover:bg-emerald-500/20 transition-colors">
                                            Staff Record
                                        </a>

                                        @if($trainer->is_featured)
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-500/15 dark:text-amber-400 dark:border-amber-500/30">
                                                ★ Featured
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- 2 Stats Columns -->
                            <div class="grid grid-cols-2 gap-1.5 p-2 rounded-lg bg-raised dark:bg-slate-950/70 border border-line dark:border-line mb-2.5 text-center">
                                <div class="border-r border-line dark:border-line pr-1">
                                    <div class="text-sm font-semibold text-fg dark:text-white">{{ $trainer->assigned_members_count ?? $trainer->assignedMembers->count() }}</div>
                                    <div class="text-xs font-semibold text-fg-muted dark:text-fg-muted">CLIENTS</div>
                                </div>
                                <div class="pl-1">
                                    <div class="text-sm font-semibold text-fg dark:text-white">{{ $trainer->today_sessions_count ?? 0 }}</div>
                                    <div class="text-xs font-semibold text-fg-muted dark:text-fg-muted">SESSIONS TODAY</div>
                                </div>
                            </div>

                            <!-- Contact Details -->
                            <div class="space-y-1 text-xs text-fg-muted dark:text-fg-muted mb-3 px-0.5">
                                <div class="flex items-center gap-1.5">
                                    <svg class="w-3 h-3 text-fg-muted dark:text-fg-muted shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                    <span class="text-fg dark:text-fg font-medium text-xs">{{ $trainer->phone }}</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <svg class="w-3 h-3 text-fg-muted dark:text-fg-muted shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                    <span class="text-fg-muted dark:text-fg-muted truncate text-xs">{{ $trainer->email ?: '-' }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons Row -->
                        <div class="flex items-center gap-1.5 pt-2.5 border-t border-line dark:border-line">
                            <button @click="openEditTrainer({{ Js::from($trainer) }})" class="flex-1 py-1.5 px-2.5 rounded-lg bg-accent hover:bg-accent text-accent-on font-semibold text-xs flex items-center justify-center gap-1 transition-all ops-primary">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                <span>Edit</span>
                            </button>

                            <form action="{{ route('app.trainers.delete', $trainer->id) }}" method="POST" 
                                  data-confirm="Are you sure you want to delete coach / trainer '{{ addslashes($trainer->full_name) }}'? Assigned members will be unassigned." 
                                  data-confirm-title="Delete Trainer Profile" 
                                  data-confirm-btn="Yes, Delete Trainer" 
                                  data-confirm-type="danger" 
                                  class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="Delete Trainer" class="p-1.5 rounded-lg bg-raised hover:bg-rose-100 text-fg-muted hover:text-rose-600 border border-line dark:bg-surface dark:hover:bg-rose-500/20 dark:text-fg-muted dark:hover:text-rose-400 dark:border-line transition-colors cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="col-span-full p-8 text-center bg-surface dark:bg-surface border border-line dark:border-line rounded-xl text-fg-muted dark:text-fg-muted text-xs">
                        <div class="w-10 h-10 rounded-xl bg-raised dark:bg-surface flex items-center justify-center mx-auto mb-2 border border-line dark:border-line text-fg-muted dark:text-fg-muted">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        </div>
                        <p class="font-semibold text-fg dark:text-white text-xs">No trainers registered yet</p>
                        <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">Add your fitness trainers to start assigning them to PT packages.</p>
                        <button @click="showTrainerModal = true" class="mt-3 px-3 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-semibold text-xs hover:bg-amber-400 transition-colors">
                            Add Fitness Trainer
                        </button>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- ==================== MODAL 1: ADD / EDIT PT PLAN ==================== -->
        <div x-show="showPlanModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4" x-cloak>
            <div class="bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg rounded-xl max-w-xl w-full max-h-[90vh] overflow-y-auto p-4 sm:p-5 md:p-6 space-y-4" @click.away="showPlanModal = false">
                <!-- Header -->
                <div class="flex items-center justify-between border-b border-line dark:border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white" x-text="planEditMode ? 'Edit PT Plan' : 'Create PT Plan'"></h3>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">Define personal training packages with session counts, validity, and pricing.</p>
                    </div>
                    <button @click="showPlanModal = false" class="p-1 rounded-lg text-fg-muted hover:text-fg-muted dark:hover:text-white hover:bg-raised dark:hover:bg-raised">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form :action="planEditMode ? '{{ url('/app/pt-plans') }}/' + planForm.id : '{{ route('app.pt-plans.store') }}'" method="POST" class="space-y-3">
                    @csrf
                    
                    <!-- Row: Name & Sort Order -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Name *</label>
                            <input type="text" name="name" x-model="planForm.name" required placeholder="e.g. 12 Sessions - Elite Transformation" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Sort order</label>
                            <input type="number" name="sort_order" x-model="planForm.sort_order" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                    </div>

                    <!-- Description -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Description</label>
                        <textarea name="description" x-model="planForm.description" rows="2" placeholder="What's included, training style, etc." class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none"></textarea>
                    </div>

                    <!-- Row of 3 or 4: Total Sessions, Validity, Price, Commission -->
                    <div class="grid grid-cols-2 {{ (auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin()) ? 'sm:grid-cols-4' : 'sm:grid-cols-3' }} gap-2.5">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Total sessions *</label>
                            <input type="number" name="total_sessions" x-model="planForm.total_sessions" required min="1" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Validity (days) *</label>
                            <input type="number" name="validity_days" x-model="planForm.validity_days" required min="1" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Default price ({{ $currency }}) *</label>
                            <input type="number" step="0.01" name="default_price" x-model="planForm.default_price" required min="0" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        @if(auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin())
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Trainer comm. (%)</label>
                            <input type="number" step="0.01" name="trainer_commission_percent" x-model="planForm.trainer_commission_percent" placeholder="Optional" min="0" max="100" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        @endif
                    </div>

                    <!-- GST / HSN-SAC Section (Fully Optional) -->
                    <div class="p-3 rounded-xl bg-raised dark:bg-slate-950/60 border border-line dark:border-line space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">GST / HSN-SAC</span>
                            <span class="text-xs text-fg-muted dark:text-fg-muted font-semibold">Optional</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">SAC code (Optional)</label>
                                <input type="text" name="sac_code" x-model="planForm.sac_code" placeholder="e.g. 999723 (Optional)" class="w-full px-2.5 py-1.5 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">GST rate (%) (Optional)</label>
                                <input type="number" step="0.01" name="gst_rate" x-model="planForm.gst_rate" placeholder="0 (Optional)" class="w-full px-2.5 py-1.5 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                            </div>
                        </div>
                        <label class="flex items-center gap-2 cursor-pointer pt-0.5">
                            <input type="checkbox" name="price_includes_gst" x-model="planForm.price_includes_gst" value="1" class="rounded border-line dark:border-line bg-surface dark:bg-surface text-amber-500 focus:ring-0">
                            <span class="text-xs font-medium text-fg-muted dark:text-fg-muted">Price already includes GST</span>
                        </label>
                    </div>

                    <!-- Notes (Internal) -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Notes (internal)</label>
                        <textarea name="notes" x-model="planForm.notes" rows="2" placeholder="Internal notes for front desk & admin..." class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none"></textarea>
                    </div>

                    <!-- 3 Feature Switches -->
                    <div class="space-y-1.5 pt-2 border-t border-line dark:border-line">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="is_active" x-model="planForm.is_active" value="1" class="rounded border-line dark:border-line bg-raised dark:bg-surface text-emerald-500 focus:ring-0">
                            <span class="text-xs font-semibold text-fg dark:text-white">Active (available for sale)</span>
                        </label>

                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="includes_gate_pass" x-model="planForm.includes_gate_pass" value="1" class="rounded border-line dark:border-line bg-raised dark:bg-surface text-indigo-500 focus:ring-0">
                            <div>
                                <span class="text-xs font-semibold text-fg dark:text-white">Includes Gate Pass</span>
                                <span class="text-xs text-fg-muted dark:text-fg-muted block">Allows turnstile/biometric entry on personal training session days</span>
                            </div>
                        </label>

                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="show_on_mobile_app" x-model="planForm.show_on_mobile_app" value="1" class="rounded border-line dark:border-line bg-raised dark:bg-surface text-amber-500 focus:ring-0">
                            <div>
                                <span class="text-xs font-semibold text-fg dark:text-white">Show on Mobile App</span>
                                <span class="text-xs text-fg-muted dark:text-fg-muted block">Visible to members in the mobile application catalog</span>
                            </div>
                        </label>
                    </div>

                    <!-- Actions -->
                    <div class="flex justify-end gap-2.5 pt-3 border-t border-line dark:border-line">
                        <button type="button" @click="showPlanModal = false" class="px-3.5 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs transition-all">
                            <span x-text="planEditMode ? 'Update PT Plan' : 'Save PT Plan'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ==================== MODAL 2: ASSIGN PT PACKAGE ==================== -->
        <div x-show="showAssignModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4" x-cloak>
            <div class="bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg rounded-xl max-w-lg w-full max-h-[90vh] overflow-y-auto p-4 sm:p-5 md:p-6 space-y-4" @click.away="showAssignModal = false">
                <div class="flex items-center justify-between border-b border-line dark:border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white">Assign PT Package</h3>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">Sell or allocate personal training sessions to a gym member.</p>
                    </div>
                    <button @click="showAssignModal = false" class="p-1 rounded-lg text-fg-muted hover:text-fg-muted dark:hover:text-white hover:bg-raised dark:hover:bg-raised">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form action="{{ route('app.pt-packages.store') }}" method="POST" class="space-y-3">
                    @csrf

                    <!-- Member Selection -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Gym Member *</label>
                        <select name="member_id" x-model="assignForm.member_id" required class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                            <option value="">-- Select Member --</option>
                            @foreach($members as $m)
                                <option value="{{ $m->id }}">{{ $m->full_name }} ({{ $m->phone }}) {{ $m->member_code ? '- ' . $m->member_code : '' }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- PT Plan Template & Assigned Trainer -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">PT Plan Template</label>
                            <select name="pt_plan_id" x-model="assignForm.pt_plan_id" @change="onPlanSelect()" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                <option value="">-- Custom / Select Plan --</option>
                                @foreach($plans->where('is_active', true) as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->total_sessions }} sess / {{ $currency }}{{ number_format($p->default_price, 0) }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">
                                Assigned Trainer / Coach <span class="text-rose-500 font-semibold">*</span>
                            </label>
                            <select name="trainer_id" x-model="assignForm.trainer_id" @change="onTrainerSelect()" required class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                <option value="">-- Select Coach (Mandatory) * --</option>
                                @foreach($trainers as $tr)
                                    <option value="{{ $tr->id }}">{{ $tr->full_name }} ({{ $tr->specialization ?? 'Coach' }}{{ (auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin()) ? ' • ' . number_format($tr->commission_percent ?? 40, 0) . '%' : '' }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Package Name -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Package Name *</label>
                        <input type="text" name="package_name" x-model="assignForm.package_name" required placeholder="e.g. 12 Sessions PT Package" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                    </div>

                    <!-- Sessions, Validity, Start Date -->
                    <div class="grid grid-cols-3 gap-2.5">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Total Sessions *</label>
                            <input type="number" name="total_sessions" x-model="assignForm.total_sessions" required min="1" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Validity (Days) *</label>
                            <input type="number" name="validity_days" x-model="assignForm.validity_days" required min="1" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Start Date *</label>
                            <input type="date" name="start_date" x-model="assignForm.start_date" required class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <!-- Pricing & Payment -->
                    <div class="p-3 rounded-xl bg-raised dark:bg-slate-950/60 border border-line dark:border-line space-y-2.5">
                        <div class="text-xs font-semibold text-indigo-600 dark:text-indigo-400">Pricing & Collection</div>
                        <div class="grid grid-cols-2 {{ (auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin()) ? 'sm:grid-cols-4' : 'sm:grid-cols-3' }} gap-2.5">
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Price ({{ $currency }}) *</label>
                                <input type="number" step="0.01" name="price" x-model="assignForm.price" required min="0" class="w-full px-2.5 py-1.5 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg text-xs focus:border-accent focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Discount ({{ $currency }})</label>
                                <input type="number" step="0.01" name="discount" x-model="assignForm.discount" min="0" class="w-full px-2.5 py-1.5 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg text-xs focus:border-accent focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Paid Now ({{ $currency }})</label>
                                <input type="number" step="0.01" name="paid_amount" x-model="assignForm.paid_amount" min="0" class="w-full px-2.5 py-1.5 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg text-xs focus:border-accent focus:outline-none">
                            </div>
                            @if(auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin())
                            <div>
                                <label class="block text-xs font-semibold text-amber-600 dark:text-amber-400 mb-1 flex items-center justify-between">
                                    <span>PT Comm (%)</span>
                                    <span class="text-xs text-fg-muted font-normal">Coach split</span>
                                </label>
                                <div class="relative">
                                    <input type="number" step="0.5" min="0" max="100" name="trainer_commission_percent" x-model="assignForm.trainer_commission_percent" placeholder="e.g. 40" class="w-full pl-2.5 pr-6 py-1.5 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg text-xs font-semibold focus:border-amber-500 focus:outline-none">
                                    <span class="absolute right-2 top-1.5 text-xs font-semibold text-fg-muted">%</span>
                                </div>
                            </div>
                            @endif
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 pt-0.5">
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Payment Method</label>
                                <select name="payment_method" x-model="assignForm.payment_method" class="w-full px-2.5 py-1.5 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg text-xs focus:border-accent focus:outline-none">
                                    <option value="upi">UPI / QR</option>
                                    <option value="cash">Cash</option>
                                    <option value="card">Card / POS</option>
                                    <option value="netbanking">Net Banking / Transfer</option>
                                    <option value="cheque">Cheque</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Transaction Ref / Txn ID</label>
                                <input type="text" name="transaction_reference" x-model="assignForm.transaction_reference" placeholder="e.g. UPI-9982348" class="w-full px-2.5 py-1.5 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                            </div>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Notes / Goals</label>
                        <textarea name="notes" x-model="assignForm.notes" rows="2" placeholder="e.g. Weight loss focus, evening sessions preferred" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none"></textarea>
                    </div>

                    <!-- Actions -->
                    <div class="flex justify-end gap-2.5 pt-3 border-t border-line dark:border-line">
                        <button type="button" @click="showAssignModal = false" class="px-3.5 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all ops-primary">
                            Assign PT Package
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ==================== MODAL 3: SCHEDULE PT SESSION ==================== -->
        <div x-show="showScheduleModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4" x-cloak>
            <div class="bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg rounded-xl max-w-md w-full max-h-[90vh] overflow-y-auto p-4 sm:p-5 md:p-6 space-y-4" @click.away="showScheduleModal = false">
                <div class="flex items-center justify-between border-b border-line dark:border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white">Schedule PT Session</h3>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">Book a one-on-one training appointment for a member.</p>
                    </div>
                    <button @click="showScheduleModal = false" class="p-1 rounded-lg text-fg-muted hover:text-fg-muted dark:hover:text-white hover:bg-raised dark:hover:bg-raised">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form action="{{ route('app.pt-sessions.store') }}" method="POST" class="space-y-3">
                    @csrf

                    <!-- Select Member -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Member *</label>
                        <select name="member_id" x-model="scheduleForm.member_id" @change="onMemberSelectForSession()" required class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                            <option value="">-- Select Member --</option>
                            @foreach($members as $m)
                                <option value="{{ $m->id }}">{{ $m->full_name }} ({{ $m->phone }})</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Assigned Trainer & Linked PT Package -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Trainer / Coach</label>
                            <select name="trainer_id" x-model="scheduleForm.trainer_id" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                <option value="">-- Select Trainer --</option>
                                @foreach($trainers as $tr)
                                    <option value="{{ $tr->id }}">{{ $tr->full_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Linked PT Package</label>
                            <select name="member_pt_package_id" x-model="scheduleForm.member_pt_package_id" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                <option value="">-- Standalone / Package --</option>
                                @foreach($activeMemberPackages as $pkg)
                                    <option value="{{ $pkg->id }}">{{ $pkg->member?->full_name }} - {{ $pkg->package_name }} ({{ $pkg->remaining_sessions }} left)</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Date, Time, Duration -->
                    <div class="grid grid-cols-3 gap-2.5">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Date *</label>
                            <input type="date" name="session_date" x-model="scheduleForm.session_date" required class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Time *</label>
                            <input type="time" name="start_time" x-model="scheduleForm.start_time" required class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Duration (min)</label>
                            <input type="number" name="duration_minutes" x-model="scheduleForm.duration_minutes" min="15" max="180" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                        </div>
                    </div>

                    <!-- Focus Area & Notes -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Focus Area / Workout Target</label>
                        <input type="text" name="focus_area" x-model="scheduleForm.focus_area" placeholder="e.g. Chest & Triceps, Hypertrophy, Leg Day" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Notes / Instructions</label>
                        <textarea name="notes" x-model="scheduleForm.notes" rows="2" placeholder="Instructions, warm-up routine, member goals..." class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none"></textarea>
                    </div>

                    <!-- Actions -->
                    <div class="flex justify-end gap-2.5 pt-3 border-t border-line dark:border-line">
                        <button type="button" @click="showScheduleModal = false" class="px-3.5 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-accent hover:bg-accent text-accent-on font-semibold text-xs transition-all ops-primary">
                            Book Session
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ==================== MODAL 4: ADD TRAINER ==================== -->
        <div x-show="showTrainerModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4" x-cloak>
            <div class="bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg rounded-xl max-w-xl w-full max-h-[90vh] overflow-y-auto p-4 sm:p-5 md:p-6 space-y-4" @click.away="if (!window.__imageCropperOpen) showTrainerModal = false">
                <div class="flex items-center justify-between border-b border-line dark:border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white">Add Fitness Trainer</h3>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">Register a certified coach or personal trainer</p>
                    </div>
                    <button @click="showTrainerModal = false" class="p-1 rounded-lg text-fg-muted hover:text-fg-muted dark:hover:text-white hover:bg-raised dark:hover:bg-raised">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form action="{{ route('app.trainers.store') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Full Name *</label>
                            <input type="text" name="full_name" required placeholder="e.g. Aditya Sharma" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Phone Number *</label>
                            <input type="text" name="phone" required placeholder="e.g. 9876543210" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Email</label>
                            <input type="email" name="email" placeholder="trainer@example.com" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Specialization</label>
                            <input type="text" name="specialization" placeholder="e.g. Weight Training" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Certification</label>
                            <input type="text" name="certification" placeholder="e.g. ACE, NASM" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Salary ({{ $currency }})</label>
                            <input type="number" step="0.01" name="salary" placeholder="0.00" value="0.00" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Salary Type</label>
                            <select name="salary_type" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                                <option value="Fixed Monthly">Fixed Monthly</option>
                                <option value="Per Session">Per Session</option>
                                <option value="Commission Based">Commission Based</option>
                                <option value="Hourly">Hourly</option>
                            </select>
                        </div>
                        @if(auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin())
                        <div>
                            <label class="block text-xs font-semibold text-amber-600 dark:text-amber-400 mb-1">PT Comm (%)</label>
                            <div class="relative">
                                <input type="number" step="0.5" min="0" max="100" name="commission_percent" placeholder="40" value="40" class="w-full pl-2.5 pr-6 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white font-semibold text-xs focus:border-amber-500 focus:outline-none">
                                <span class="absolute right-2 top-1.5 text-xs font-semibold text-fg-muted">%</span>
                            </div>
                        </div>
                        @endif
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Salary Pay Day</label>
                            <select name="salary_pay_day" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                                <option value="1st of every month">1st of every month</option>
                                <option value="5th of every month">5th of every month</option>
                                <option value="10th of every month">10th of every month</option>
                                <option value="15th of every month">15th of every month</option>
                                <option value="Last day of month">Last day of month</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Joining Date</label>
                            <input type="date" name="joining_date" value="{{ now()->toDateString() }}" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Status</label>
                            <select name="status" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-amber-500 focus:outline-none">
                                <option value="ACTIVE">Active</option>
                                <option value="INACTIVE">Inactive</option>
                                <option value="SUSPENDED">Suspended</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Profile Photo (Auto-Crop)</label>
                            <input type="file" name="photo" accept="image/*" data-crop="true" data-crop-aspect="6:7" class="w-full px-2.5 py-1 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg-muted dark:text-fg-muted text-xs file:mr-2 file:py-0.5 file:px-2 file:rounded-md file:border-0 file:text-xs file:bg-amber-500 file:text-slate-950 file:font-semibold">
                        </div>
                    </div>

                    <!-- Amber Banner: Featured Trainer -->
                    <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 flex items-center gap-2.5">
                        <input type="checkbox" name="is_featured" id="is_featured_add" value="1" class="rounded border-amber-300 dark:border-amber-500/40 bg-surface dark:bg-surface text-amber-500 focus:ring-0">
                        <label for="is_featured_add" class="cursor-pointer">
                            <span class="text-xs font-semibold text-amber-800 dark:text-amber-300 block">★ Featured Trainer</span>
                            <span class="text-xs text-amber-700/80 dark:text-amber-400/80 block">Featured trainers are highlighted on the public website and client app</span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Biography / Notes</label>
                        <textarea name="bio" rows="2" placeholder="Experience, certifications..." class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-amber-500 focus:outline-none"></textarea>
                    </div>

                    <div class="flex justify-end gap-2.5 pt-3 border-t border-line dark:border-line">
                        <button type="button" @click="showTrainerModal = false" class="px-3.5 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-semibold text-xs">Save Trainer</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ==================== MODAL 5: EDIT TRAINER & ASSIGN MEMBERS ==================== -->
        <div x-show="showTrainerEditModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/70 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4" x-cloak>
            <div class="bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg rounded-xl max-w-3xl w-full max-h-[90vh] overflow-y-auto p-4 sm:p-5 md:p-6 space-y-4" @click.away="if (!window.__imageCropperOpen) showTrainerEditModal = false">
                
                <!-- Modal Top Header -->
                <div class="flex items-center justify-between border-b border-line dark:border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white tracking-tight">Edit Trainer</h3>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">Update profile, certifications, compensation, and manage assigned gym members</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a :href="'{{ url('/app/staff') }}?search=' + (trainerForm.phone || '')" target="_blank" class="px-2.5 py-1 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted dark:bg-raised dark:hover:bg-slate-700 dark:text-fg text-xs font-semibold flex items-center gap-1 transition-colors border border-line dark:border-line">
                            <svg class="w-3.5 h-3.5 text-fg-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h10a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                            <span>Staff Record</span>
                        </a>
                        <button @click="showTrainerEditModal = false" class="p-1 rounded-lg text-fg-muted hover:text-fg-muted dark:hover:text-white hover:bg-raised dark:hover:bg-raised transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                <form :action="'{{ url('/app/trainers') }}/' + trainerForm.id" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf

                    <!-- Profile Photo Row -->
                    <div class="flex items-center gap-3.5 p-3 rounded-xl bg-raised dark:bg-slate-950/60 border border-line dark:border-line">
                        <div class="relative shrink-0">
                            <template x-if="trainerEditPhotoPreview">
                                <img :src="trainerEditPhotoPreview" class="w-12 h-12 rounded-xl object-cover border border-indigo-500">
                            </template>
                            <template x-if="!trainerEditPhotoPreview && trainerForm.photo_url">
                                <img :src="trainerForm.photo_url" class="w-12 h-12 rounded-xl object-cover border border-line dark:border-line">
                            </template>
                            <template x-if="!trainerEditPhotoPreview && !trainerForm.photo_url">
                                <div class="w-12 h-12 rounded-xl text-indigo-600 dark:text-indigo-400 font-semibold text-sm flex items-center justify-center border border-indigo-200 dark:border-indigo-500/30 bg-surface border-line">
                                    <span x-text="(trainerForm.full_name ? trainerForm.full_name.substring(0, 2).toUpperCase() : 'TR')"></span>
                                </div>
                            </template>
                        </div>
                        <div>
                            <input type="file" id="trainer_photo_edit" name="photo" accept="image/*" data-crop="true" data-crop-aspect="6:7" class="hidden" @change="previewTrainerPhoto($event)">
                            <label for="trainer_photo_edit" class="cursor-pointer inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg text-xs font-semibold dark:border-line transition-colors">
                                <svg class="w-3.5 h-3.5 text-indigo-500 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <span>Change &amp; Crop Photo</span>
                            </label>
                            <p class="text-xs text-fg-muted dark:text-fg-muted mt-0.5">JPG, PNG or WEBP up to 3MB</p>
                        </div>
                    </div>

                    <!-- Main Fields Grid -->
                    <div class="space-y-3">
                        <!-- Row 1: Full Name, Email, Phone -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Full Name *</label>
                                <input type="text" name="full_name" x-model="trainerForm.full_name" required placeholder="e.g. Aditya" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Email</label>
                                <input type="email" name="email" x-model="trainerForm.email" placeholder="e.g. aditya@gmail.com" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Phone *</label>
                                <input type="text" name="phone" x-model="trainerForm.phone" required placeholder="e.g. 9742836352" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                            </div>
                        </div>

                        <!-- Row 2: Specialization, Certification -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Specialization</label>
                                <input type="text" name="specialization" x-model="trainerForm.specialization" placeholder="e.g. Weight Training, Yoga, CrossFit" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Certification</label>
                                <input type="text" name="certification" x-model="trainerForm.certification" placeholder="e.g. ACE, NASM, ISSA" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white placeholder-fg-subtle dark:placeholder-fg-subtle text-xs focus:border-accent focus:outline-none">
                            </div>
                        </div>

                        <!-- Row 3: Salary, Salary Type, Salary Pay Day, Date of Joining -->
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Salary ({{ $currency }})</label>
                                <input type="number" step="0.01" name="salary" x-model="trainerForm.salary" placeholder="0.00" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Salary Type</label>
                                <select name="salary_type" x-model="trainerForm.salary_type" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                    <option value="Fixed Monthly">Fixed Monthly</option>
                                    <option value="Per Session">Per Session</option>
                                    <option value="Commission Based">Commission Based</option>
                                    <option value="Hourly">Hourly</option>
                                </select>
                            </div>
                            @if(auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin())
                            <div>
                                <label class="block text-xs font-semibold text-amber-600 dark:text-amber-400 mb-1">PT Comm (%)</label>
                                <div class="relative">
                                    <input type="number" step="0.5" min="0" max="100" name="commission_percent" x-model="trainerForm.commission_percent" placeholder="40" class="w-full pl-2.5 pr-6 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white font-semibold text-xs focus:border-amber-500 focus:outline-none">
                                    <span class="absolute right-2 top-1.5 text-xs font-semibold text-fg-muted">%</span>
                                </div>
                            </div>
                            @endif
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Salary Pay Day</label>
                                <select name="salary_pay_day" x-model="trainerForm.salary_pay_day" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                    <option value="1st of every month">1st of every month</option>
                                    <option value="5th of every month">5th of every month</option>
                                    <option value="10th of every month">10th of every month</option>
                                    <option value="15th of every month">15th of every month</option>
                                    <option value="Last day of month">Last day of month</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Date of Joining</label>
                                <input type="date" name="joining_date" x-model="trainerForm.joining_date" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                            </div>
                        </div>

                        <!-- Row 4: Status & Amber Banner -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                            <div>
                                <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">Status</label>
                                <select name="status" x-model="trainerForm.status" class="w-full px-2.5 py-1.5 rounded-lg bg-raised dark:bg-surface border border-line dark:border-line text-fg dark:text-white text-xs focus:border-accent focus:outline-none">
                                    <option value="ACTIVE">Active</option>
                                    <option value="INACTIVE">Inactive</option>
                                    <option value="SUSPENDED">Suspended</option>
                                </select>
                            </div>

                            <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 flex items-center gap-2.5 mt-2 sm:mt-0">
                                <input type="checkbox" name="is_featured" id="is_featured_edit" x-model="trainerForm.is_featured" value="1" class="rounded border-amber-300 dark:border-amber-500/40 bg-surface dark:bg-surface text-amber-500 focus:ring-0">
                                <label for="is_featured_edit" class="cursor-pointer">
                                    <span class="text-xs font-semibold text-amber-800 dark:text-amber-300 block">★ Featured Trainer</span>
                                    <span class="text-xs text-amber-700/80 dark:text-amber-400/80 block">Featured on public site & mobile app</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- ==================== BOTTOM SECTION: ASSIGN MEMBERS TO TRAINER ==================== -->
                    <div class="pt-4 border-t border-line dark:border-line space-y-3">
                        <input type="hidden" name="assigned_member_ids_submitted" value="1">

                        <!-- Section Header with Badges -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <h4 class="text-xs font-semibold text-fg dark:text-white">
                                    Assign Members to <span class="text-indigo-600 dark:text-indigo-400" x-text="trainerForm.full_name"></span>
                                </h4>
                                <p class="text-xs text-fg-muted dark:text-fg-muted">Select members to assign them directly to this trainer</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                                    <span x-text="assignedCount"></span> Assigned
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted border border-line dark:border-line">
                                    <span x-text="unassignedCount"></span> Unassigned
                                </span>
                            </div>
                        </div>

                        <!-- Filter and Search Toolbar -->
                        <div class="flex flex-wrap items-center justify-between gap-2 p-2 rounded-xl bg-raised dark:bg-slate-950/70 border border-line dark:border-line">
                            <!-- Filter Pills: All Members, Assigned, Unassigned -->
                            <div class="flex items-center gap-1 text-xs font-semibold">
                                <button type="button" @click="trainerMemberFilter = 'all'" :class="trainerMemberFilter === 'all' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border border-slate-200 dark:border-slate-800'" class="px-2.5 py-1 rounded-lg transition-colors">
                                    All (<span x-text="membersList.length"></span>)
                                </button>
                                <button type="button" @click="trainerMemberFilter = 'assigned'" :class="trainerMemberFilter === 'assigned' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border border-slate-200 dark:border-slate-800'" class="px-2.5 py-1 rounded-lg transition-colors">
                                    Assigned (<span x-text="assignedCount"></span>)
                                </button>
                                <button type="button" @click="trainerMemberFilter = 'unassigned'" :class="trainerMemberFilter === 'unassigned' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white border border-slate-200 dark:border-slate-800'" class="px-2.5 py-1 rounded-lg transition-colors">
                                    Unassigned (<span x-text="unassignedCount"></span>)
                                </button>
                            </div>

                            <!-- Search Members Input -->
                            <div class="relative w-full sm:w-56">
                                <input type="text" x-model="trainerMemberSearch" placeholder="Search members..." class="w-full pl-7 pr-2.5 py-1 rounded-lg bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg text-xs placeholder-fg-subtle dark:placeholder-fg-subtle focus:border-accent focus:outline-none">
                                <svg class="w-3.5 h-3.5 text-fg-muted absolute left-2 top-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            </div>
                        </div>

                        <!-- Select All Checkbox -->
                        <div class="flex items-center justify-between px-1">
                            <label class="flex items-center gap-1.5 cursor-pointer text-xs font-semibold text-fg-muted dark:text-fg-muted">
                                <input type="checkbox" :checked="isAllVisibleSelected()" @change="toggleAllVisible()" class="rounded border-line dark:border-line bg-surface dark:bg-surface text-indigo-600 focus:ring-0">
                                <span>Select all visible</span>
                            </label>
                            <span class="text-xs text-fg-muted"><span x-text="filteredMembers.length"></span> members</span>
                        </div>

                        <!-- Member Cards Grid -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 max-h-60 overflow-y-auto pr-1">
                            <template x-for="m in filteredMembers" :key="m.id">
                                <div @click="toggleMember(m.id)" :class="isMemberAssigned(m.id) ? 'bg-indigo-50 dark:bg-indigo-950/30 border-indigo-300 dark:border-indigo-500/40 ring-1 ring-indigo-500/30' : 'bg-white dark:bg-slate-950/60 border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'" class="p-2 rounded-xl border transition-all cursor-pointer flex items-center justify-between gap-2 select-none">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <input type="checkbox" name="assigned_member_ids[]" :value="m.id" :checked="isMemberAssigned(m.id)" @click.stop="toggleMember(m.id)" class="rounded border-line dark:border-line bg-surface dark:bg-surface text-indigo-600 focus:ring-0 shrink-0">
                                        
                                        <div class="w-6 h-6 rounded-full bg-raised dark:bg-raised text-fg-muted dark:text-fg-muted font-semibold text-xs flex items-center justify-center border border-line dark:border-line shrink-0">
                                            <span x-text="((m.first_name || 'M').charAt(0) + (m.last_name || '').charAt(0)).toUpperCase()"></span>
                                        </div>

                                        <div class="min-w-0">
                                            <div class="font-semibold text-fg dark:text-white text-xs truncate" x-text="(m.first_name || '') + ' ' + (m.last_name || '')"></div>
                                            <div class="text-xs text-fg-muted dark:text-fg-muted truncate" x-text="(m.member_code ? m.member_code + ' • ' : '') + (m.phone || 'No phone')"></div>
                                        </div>
                                    </div>

                                    <template x-if="isMemberAssigned(m.id)">
                                        <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-400 dark:border-emerald-500/20 shrink-0">
                                            ✓
                                        </span>
                                    </template>
                                </div>
                            </template>

                            <template x-if="filteredMembers.length === 0">
                                <div class="col-span-full py-6 text-center text-fg-muted dark:text-fg-muted text-xs">
                                    No members found matching filter or search.
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Bottom Update Button Row -->
                    <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-line dark:border-line">
                        <button type="button" @click="showTrainerEditModal = false" class="px-3.5 py-1.5 rounded-lg bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all">Cancel</button>
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-accent hover:bg-accent text-accent-on font-semibold text-xs flex items-center gap-1.5 transition-all ops-primary">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/></svg>
                            <span>Update Trainer</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ==================== LOG PT SESSION WITH QR MODAL ==================== -->
        <div x-show="showLogQrModal" class="fixed inset-0 z-50 overflow-y-auto bg-black/80 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4" x-cloak>
            <div class="bg-surface dark:bg-surface border border-line dark:border-line text-fg dark:text-fg rounded-xl max-w-lg w-full max-h-[92vh] overflow-y-auto p-5 sm:p-7 space-y-4" @click.away="showLogQrModal = false; stopQrPolling()">
                
                <!-- Modal Header -->
                <div class="flex items-center justify-between border-b border-line dark:border-line pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-500 flex items-center justify-center border border-amber-500/30">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-semibold text-fg dark:text-white" x-text="qrStep === 'form' ? 'Log PT Session with QR' : 'Member QR Confirmation'">Log PT Session</h3>
                            <p class="text-xs text-fg-muted dark:text-fg-muted">Simple 3-step verification: Log &rarr; Member scans QR &rarr; 1 session deducted</p>
                        </div>
                    </div>
                    <button @click="showLogQrModal = false; stopQrPolling()" class="p-1 rounded-lg text-fg-muted hover:text-fg-muted dark:hover:text-white hover:bg-raised dark:hover:bg-raised cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Error Alert in Modal -->
                <template x-if="qrErrorMessage">
                    <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-400 text-xs flex items-center gap-2">
                        <span>⚠️</span>
                        <span x-text="qrErrorMessage"></span>
                    </div>
                </template>

                <!-- STEP 1: LOG DETAILS FORM -->
                <div x-show="qrStep === 'form'" class="space-y-4">
                    <!-- Member Select -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">
                            Select Member <span class="text-rose-500">*</span>
                        </label>
                        <select x-model="qrForm.member_id" @change="onQrMemberChange()" class="w-full px-3 py-2 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-xs font-medium text-fg dark:text-white focus:border-amber-500 focus:outline-none">
                            <option value="">-- Choose Member with PT Package --</option>
                            @foreach($members as $m)
                                @php
                                    $pkgs = $activeMemberPackages->where('member_id', $m->id)->filter(fn($p) => $p->remaining_sessions > 0);
                                @endphp
                                @if($pkgs->isNotEmpty())
                                    <option value="{{ $m->id }}">{{ $m->full_name }} ({{ $m->phone }}) &bull; {{ $pkgs->first()->package_name }} ({{ $pkgs->first()->remaining_sessions }} left)</option>
                                @endif
                            @endforeach
                        </select>
                    </div>

                    <!-- PT Package Select -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">
                            Active PT Package <span class="text-rose-500">*</span>
                        </label>
                        <select x-model="qrForm.member_pt_package_id" class="w-full px-3 py-2 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-xs font-medium text-fg dark:text-white focus:border-amber-500 focus:outline-none">
                            <option value="">-- Select Active Package --</option>
                            @foreach($activeMemberPackages as $pkg)
                                @if($pkg->remaining_sessions > 0)
                                    <option value="{{ $pkg->id }}" x-show="!qrForm.member_id || qrForm.member_id == '{{ $pkg->member_id }}'">
                                        {{ $pkg->package_name }} &bull; {{ $pkg->member?->full_name }} ({{ $pkg->remaining_sessions }} / {{ $pkg->total_sessions }} sessions left)
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>

                    <!-- Trainer Select -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">
                            Trainer Conducting Session
                        </label>
                        <select x-model="qrForm.trainer_id" class="w-full px-3 py-2 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-xs font-medium text-fg dark:text-white focus:border-amber-500 focus:outline-none">
                            <option value="">-- Auto-detect / Assigned Trainer --</option>
                            @foreach($trainers as $tr)
                                <option value="{{ $tr->id }}">{{ $tr->full_name }} ({{ $tr->specialization ?? 'Coach' }})</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Duration Quick Select Pills -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1.5">
                            Session Duration
                        </label>
                        <div class="grid grid-cols-4 gap-2 text-xs">
                            <button type="button" @click="qrForm.duration_minutes = 30" :class="qrForm.duration_minutes == 30 ? 'bg-amber-500 text-slate-950 font-black' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'" class="py-2 rounded-xl font-semibold transition-all border border-line dark:border-line cursor-pointer">30 min</button>
                            <button type="button" @click="qrForm.duration_minutes = 45" :class="qrForm.duration_minutes == 45 ? 'bg-amber-500 text-slate-950 font-black' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'" class="py-2 rounded-xl font-semibold transition-all border border-line dark:border-line cursor-pointer">45 min</button>
                            <button type="button" @click="qrForm.duration_minutes = 60" :class="qrForm.duration_minutes == 60 ? 'bg-amber-500 text-slate-950 font-black' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'" class="py-2 rounded-xl font-semibold transition-all border border-line dark:border-line cursor-pointer">60 min</button>
                            <button type="button" @click="qrForm.duration_minutes = 90" :class="qrForm.duration_minutes == 90 ? 'bg-amber-500 text-slate-950 font-black' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'" class="py-2 rounded-xl font-semibold transition-all border border-line dark:border-line cursor-pointer">90 min</button>
                        </div>
                    </div>

                    <!-- Workout Focus Area -->
                    <div>
                        <label class="block text-xs font-semibold text-fg-muted dark:text-fg-muted mb-1">
                            Workout Focus
                        </label>
                        <input type="text" x-model="qrForm.focus_area" placeholder="e.g. Chest & Triceps, Hypertrophy, Cardio" class="w-full px-3 py-2 rounded-xl bg-raised dark:bg-surface border border-line dark:border-line text-xs text-fg dark:text-white focus:border-amber-500 focus:outline-none">
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-line dark:border-line">
                        <button type="button" @click="showLogQrModal = false" class="px-4 py-2 rounded-xl bg-raised hover:bg-slate-200 text-fg-muted border border-line dark:bg-raised dark:hover:bg-slate-700 dark:text-fg-muted dark:border-line text-xs font-semibold transition-all cursor-pointer">Cancel</button>
                        <button type="button" @click="submitLogWithQr()" :disabled="qrSubmitting || !qrForm.member_id || !qrForm.member_pt_package_id" class="px-5 py-2.5 rounded-xl text-slate-950 font-semibold text-xs flex items-center gap-1.5 transition-all cursor-pointer disabled:opacity-50 bg-surface border border-line">
                            <template x-if="!qrSubmitting">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                            </template>
                            <template x-if="qrSubmitting">
                                <svg class="w-4 h-4 animate-spin text-slate-950" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            </template>
                            <span>Save &amp; Show QR</span>
                        </button>
                    </div>
                </div>

                <!-- STEP 2: LARGE QR CODE SCREEN WITH LIVE STATUS -->
                <div x-show="qrStep === 'qr'" class="space-y-4 text-center">
                    
                    <!-- Member Header -->
                    <div class="space-y-1">
                        <span class="text-xs font-semibold text-amber-500">Ask Member to Scan with Phone Camera</span>
                        <h2 class="text-xl font-semibold text-fg dark:text-white" x-text="qrSession.memberName"></h2>
                        <p class="text-xs text-fg-muted dark:text-fg-muted">
                            <span x-text="qrSession.duration + ' mins'"></span> &bull; 
                            <span class="text-amber-500 font-semibold" x-text="qrSession.packageName"></span> &bull; 
                            Trainer: <span class="font-medium text-fg-muted dark:text-fg-muted" x-text="qrSession.trainerName"></span>
                        </p>
                    </div>

                    <!-- IF CONFIRMED: VIBRANT SUCCESS SCREEN -->
                    <template x-if="qrSession.status === 'CONFIRMED' || qrSession.status === 'COMPLETED'">
                        <div class="p-6 rounded-xl bg-emerald-500/15 border-2 border-emerald-500/50 space-y-3">
                            <div class="w-16 h-16 rounded-full bg-emerald-500 text-white flex items-center justify-center mx-auto text-3xl font-semibold animate-bounce">
                                ✓
                            </div>
                            <h3 class="text-lg font-semibold text-emerald-500 dark:text-emerald-400">Session Confirmed!</h3>
                            <p class="text-xs text-fg-muted dark:text-fg-muted">
                                Member confirmed on their phone. <strong>1 session deducted</strong> successfully from package balance.
                            </p>
                            <button type="button" @click="showLogQrModal = false; window.location.reload()" class="mt-2 px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs transition-all cursor-pointer">
                                Done &amp; Refresh List
                            </button>
                        </div>
                    </template>

                    <!-- IF ISSUE REPORTED -->
                    <template x-if="qrSession.status === 'ISSUE_REPORTED'">
                        <div class="p-6 rounded-xl bg-rose-500/15 border border-rose-500/40 space-y-2">
                            <div class="text-2xl">⚠️</div>
                            <h3 class="text-base font-semibold text-rose-500">Member Reported an Issue</h3>
                            <p class="text-xs text-fg-muted">The session has been flagged for manager review. Package balance was not deducted.</p>
                            <button type="button" @click="showLogQrModal = false; window.location.reload()" class="mt-2 px-4 py-1.5 rounded-lg bg-raised text-white text-xs font-semibold cursor-pointer">Close</button>
                        </div>
                    </template>

                    <!-- IF PENDING: SHOW LARGE QR CODE -->
                    <template x-if="qrSession.status === 'PENDING'">
                        <div class="space-y-4">
                            <!-- QR Code Box -->
                            <div class="relative inline-block mx-auto p-4 rounded-xl bg-surface border-4 border-amber-500/40">
                                <img :src="'https://quickchart.io/qr?size=260&margin=2&text=' + encodeURIComponent(qrSession.confirmUrl)" 
                                     alt="PT Confirmation QR Code" 
                                     class="w-52 h-52 sm:w-60 sm:h-60 mx-auto object-contain"
                                     x-on:error="$event.target.src = 'https://api.qrserver.com/v1/create-qr-code/?size=260x260&margin=8&data=' + encodeURIComponent(qrSession.confirmUrl)">
                                
                                <div class="mt-2 pt-2 border-t border-line text-center">
                                    <span class="text-xs text-fg-muted font-semibold">Session PIN</span>
                                    <div class="text-lg font-mono font-semibold text-fg mt-0.5" x-text="qrSession.otpCode"></div>
                                </div>
                            </div>

                            <!-- Live Polling Pulse Status -->
                            <div class="flex items-center justify-center gap-2 text-xs font-semibold text-amber-500 dark:text-amber-400">
                                <span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                                <span>Waiting for member to scan &amp; tap confirm...</span>
                            </div>

                            <!-- Actions Row -->
                            <div class="flex items-center justify-center gap-2 pt-2">
                                <button type="button" @click="refreshQr()" :disabled="qrSubmitting" class="px-3 py-1.5 rounded-lg bg-raised dark:bg-raised hover:bg-slate-200 text-fg-muted dark:text-fg-muted text-xs font-semibold transition-all flex items-center gap-1.5 border border-line dark:border-line cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                    <span>Refresh QR</span>
                                </button>
                                
                                <button type="button" @click="copyQrLink()" class="px-3 py-1.5 rounded-lg bg-raised dark:bg-raised hover:bg-slate-200 text-fg-muted dark:text-fg-muted text-xs font-semibold transition-all flex items-center gap-1.5 border border-line dark:border-line cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                                    <span>Copy Link</span>
                                </button>

                                <button type="button" @click="cancelQrSession()" class="px-3 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-500/10 hover:bg-rose-100 text-rose-600 dark:text-rose-400 text-xs font-semibold transition-all border border-rose-200 dark:border-rose-500/20 cursor-pointer">
                                    Cancel
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Collect PT Partial Payment Modal -->
        <div x-show="showPtCollectModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4" @click.self="showPtCollectModal = false">
            <div class="w-full max-w-md rounded-2xl bg-surface dark:bg-slate-900 border border-line shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between p-4 border-b border-line">
                    <div>
                        <h3 class="text-base font-semibold text-fg dark:text-white">Collect PT Payment</h3>
                        <p class="text-xs text-fg-muted" x-text="ptCollectForm.member_name + ' · ' + ptCollectForm.package_name"></p>
                    </div>
                    <button type="button" @click="showPtCollectModal = false" class="w-8 h-8 rounded-lg bg-raised text-fg-muted flex items-center justify-center cursor-pointer">✕</button>
                </div>
                <form method="POST" :action="'{{ url('/app/pt-packages') }}/' + ptCollectForm.id + '/collect-payment'" class="p-4 space-y-3 text-xs">
                    @csrf
                    <div class="rounded-xl bg-raised/70 border border-line p-3 space-y-1">
                        <div class="flex justify-between"><span class="text-fg-muted">Package Total</span><span class="font-semibold text-fg dark:text-white" x-text="'{{ $currency }}' + ptCollectForm.final_amount.toFixed(2)"></span></div>
                        <div class="flex justify-between"><span class="text-fg-muted">Paid So Far</span><span class="font-semibold text-emerald-500" x-text="'{{ $currency }}' + ptCollectForm.paid_amount.toFixed(2)"></span></div>
                        <div class="flex justify-between border-t border-line pt-1"><span class="font-semibold text-fg-muted">Balance Due</span><span class="font-bold text-amber-500" x-text="'{{ $currency }}' + ptCollectForm.balance_due.toFixed(2)"></span></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Collect Amount ({{ $currency }}) *</label>
                            <input type="number" name="amount" x-model="ptCollectForm.amount" step="0.01" min="0.01" :max="ptCollectForm.balance_due" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Payment Method *</label>
                            <select name="payment_method" x-model="ptCollectForm.payment_method" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                                <option value="cash">Cash</option>
                                <option value="upi">UPI</option>
                                <option value="card">Card</option>
                                <option value="netbanking">Net Banking</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block font-semibold text-fg-muted mb-1">Reference / Notes (Optional)</label>
                        <input type="text" name="transaction_reference" x-model="ptCollectForm.transaction_reference" placeholder="UPI Ref / Receipt note" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-line">
                        <button type="button" @click="showPtCollectModal = false" class="px-4 py-2 rounded-xl border border-line text-fg-muted cursor-pointer">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold cursor-pointer">Collect Payment</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- PT Package Upgrade / Downgrade Modal -->
        <div x-show="showPtChangeModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4" @click.self="showPtChangeModal = false">
            <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl bg-surface dark:bg-slate-900 border border-line shadow-2xl">
                <div class="flex items-center justify-between p-4 border-b border-line">
                    <div>
                        <h3 class="text-base font-semibold text-fg dark:text-white">Upgrade / Downgrade PT Package</h3>
                        <p class="text-xs text-fg-muted" x-text="ptChangeForm.member_name + ' · Current: ' + ptChangeForm.current_name"></p>
                    </div>
                    <button type="button" @click="showPtChangeModal = false" class="w-8 h-8 rounded-lg bg-raised text-fg-muted flex items-center justify-center cursor-pointer">✕</button>
                </div>
                <form method="POST" :action="'{{ url('/app/pt-packages') }}/' + ptChangeForm.id + '/change-package'" class="p-4 space-y-3 text-xs">
                    @csrf
                    <div class="rounded-xl bg-raised/70 border border-line p-3 flex justify-between items-center">
                        <div>
                            <span class="text-fg-muted block">Current PT Paid Credit</span>
                            <span class="font-bold text-emerald-500 text-sm" x-text="'{{ $currency }}' + ptChangeForm.current_paid.toFixed(2)"></span>
                        </div>
                        <div class="text-right">
                            <span class="text-fg-muted block">Current Sessions / Fee</span>
                            <span class="font-semibold text-fg dark:text-white" x-text="ptChangeForm.current_sessions + ' sessions · {{ $currency }}' + ptChangeForm.current_final.toFixed(2)"></span>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Choose PT Plan Template</label>
                            <select name="pt_plan_id" x-model="ptChangeForm.pt_plan_id" @change="onChangePtPlanSelect()" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                                <option value="">Custom / Manual</option>
                                @foreach($plans as $pl)
                                    <option value="{{ $pl->id }}">{{ $pl->name }} ({{ $pl->total_sessions }}s · {{ $currency }}{{ number_format($pl->default_price, 0) }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Trainer / Coach *</label>
                            <select name="trainer_id" x-model="ptChangeForm.trainer_id" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                                @foreach($trainers as $tr)
                                    <option value="{{ $tr->id }}">{{ $tr->full_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">New Package Name *</label>
                            <input type="text" name="package_name" x-model="ptChangeForm.package_name" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-semibold text-fg-muted mb-1">Sessions *</label>
                                <input type="number" name="total_sessions" x-model="ptChangeForm.total_sessions" min="1" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                            </div>
                            <div>
                                <label class="block font-semibold text-fg-muted mb-1">Validity (Days) *</label>
                                <input type="number" name="validity_days" x-model="ptChangeForm.validity_days" min="1" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                            </div>
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">New Price ({{ $currency }}) *</label>
                            <input type="number" name="price" x-model="ptChangeForm.price" step="0.01" min="0" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Discount ({{ $currency }})</label>
                            <input type="number" name="discount" x-model="ptChangeForm.discount" step="0.01" min="0" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                    </div>
                    <div class="rounded-xl border border-line p-3 space-y-1.5 bg-raised/40">
                        <div class="flex justify-between"><span class="text-fg-muted">New Final Amount</span><span class="font-semibold text-fg dark:text-white" x-text="'{{ $currency }}' + ptChangeFinal.toFixed(2)"></span></div>
                        <div class="flex justify-between"><span class="text-fg-muted">Credit Applied from Current PT</span><span class="font-semibold text-emerald-500" x-text="'− {{ $currency }}' + ptChangeCredit.toFixed(2)"></span></div>
                        <div class="flex justify-between border-t border-line pt-1.5 font-bold">
                            <span x-text="ptChangeExcess > 0 ? 'Excess Credit (No extra due)' : 'Additional Payable'"></span>
                            <span class="text-sm" :class="ptChangeExcess > 0 ? 'text-emerald-500' : 'text-amber-500'" x-text="'{{ $currency }}' + (ptChangeExcess > 0 ? ptChangeExcess : ptChangeDue).toFixed(2)"></span>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3" x-show="ptChangeDue > 0">
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Collect Now ({{ $currency }})</label>
                            <input type="number" name="collected_amount" x-model="ptChangeForm.collected_amount" :disabled="ptChangeDue <= 0" step="0.01" min="0" :max="ptChangeDue" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Payment Method</label>
                            <select name="payment_method" x-model="ptChangeForm.payment_method" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                                <option value="cash">Cash</option>
                                <option value="upi">UPI</option>
                                <option value="card">Card</option>
                                <option value="netbanking">Net Banking</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                    </div>
                    <input type="hidden" name="collected_amount" value="0" :disabled="ptChangeDue > 0">
                    <div class="flex justify-end gap-2 pt-2 border-t border-line">
                        <button type="button" @click="showPtChangeModal = false" class="px-4 py-2 rounded-xl border border-line text-fg-muted cursor-pointer">Cancel</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold cursor-pointer">Confirm PT Change</button>
                    </div>
                </form>
            </div>
        </div>

        @if(auth()->user()?->role === 'gym_owner')
        <!-- Owner-Only Bulk Log Past PT Sessions Modal -->
        <div x-show="showPtBulkLogModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 backdrop-blur-sm p-4" @click.self="showPtBulkLogModal = false">
            <div class="w-full max-w-md rounded-2xl bg-surface dark:bg-slate-900 border border-line shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between p-4 border-b border-line">
                    <div>
                        <h3 class="text-base font-semibold text-fg dark:text-white">Log PT Session</h3>
                        <p class="text-xs text-fg-muted" x-text="ptBulkLogForm.member_name + ' · ' + ptBulkLogForm.package_name + ' (' + ptBulkLogForm.remaining_sessions + ' left)'"></p>
                    </div>
                    <button type="button" @click="showPtBulkLogModal = false" class="w-8 h-8 rounded-lg bg-raised text-fg-muted flex items-center justify-center cursor-pointer">✕</button>
                </div>
                <div class="p-4 pb-0 space-y-3 text-xs" x-show="typeof ptBulkLogForm.onLogToday === 'function'">
                    <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/30 p-3 flex items-center justify-between gap-3">
                        <div>
                            <span class="font-semibold text-fg dark:text-white block">Today's Session ({{ now()->format('d M Y') }})</span>
                            <span class="text-[11px] text-fg-muted">Log 1 completed session for today right away</span>
                        </div>
                        <button type="button" @click="logTodayFromModal()" class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold whitespace-nowrap cursor-pointer">+ Log Today</button>
                    </div>
                    <div class="relative flex items-center py-1">
                        <div class="flex-grow border-t border-line"></div>
                        <span class="px-2.5 text-[10px] font-semibold uppercase tracking-wider text-fg-muted">Or Log Missed / Past Dates</span>
                        <div class="flex-grow border-t border-line"></div>
                    </div>
                </div>
                <form method="POST" :action="'{{ url('/app/pt-packages') }}/' + ptBulkLogForm.id + '/bulk-log-sessions'" class="p-4 pt-3 space-y-3 text-xs">
                    @csrf
                    <div>
                        <label class="block font-semibold text-fg-muted mb-1">Pick Missed Session Date(s) *</label>
                        <div class="flex gap-2">
                            <input type="date" x-model="ptBulkLogForm.date_input" max="{{ now()->toDateString() }}" @keydown.enter.prevent="addPtBulkDate()" class="flex-1 rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                            <button type="button" @click="addPtBulkDate()" class="px-3 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-semibold cursor-pointer whitespace-nowrap">+ Add Date</button>
                        </div>
                        <p class="text-[11px] text-fg-muted mt-1">Select a past date and click "+ Add Date" to build your list. Duplicate dates are automatically skipped.</p>
                    </div>

                    <div class="rounded-xl bg-raised/70 border border-line p-3 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-fg-muted">Selected Dates</span>
                            <span class="font-bold" :class="ptBulkLogForm.dates.length > ptBulkLogForm.remaining_sessions ? 'text-rose-500' : 'text-sky-400'" x-text="ptBulkLogForm.dates.length + ' / ' + ptBulkLogForm.remaining_sessions + ' remaining'"></span>
                        </div>
                        <template x-if="ptBulkLogForm.dates.length === 0">
                            <p class="text-fg-muted italic">No dates added yet.</p>
                        </template>
                        <div class="flex flex-wrap gap-1.5" x-show="ptBulkLogForm.dates.length > 0">
                            <template x-for="(d, idx) in ptBulkLogForm.dates" :key="d">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-sky-500/15 border border-sky-500/30 text-sky-400 font-semibold">
                                    <span x-text="d"></span>
                                    <input type="hidden" name="dates[]" :value="d">
                                    <button type="button" @click="removePtBulkDate(idx)" class="hover:text-rose-400 cursor-pointer font-bold">×</button>
                                </span>
                            </template>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Session Time</label>
                            <input type="time" name="start_time" x-model="ptBulkLogForm.start_time" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-fg-muted mb-1">Focus Area</label>
                            <input type="text" name="focus_area" x-model="ptBulkLogForm.focus_area" maxlength="120" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                        </div>
                    </div>

                    <div>
                        <label class="block font-semibold text-fg-muted mb-1">Notes (Optional)</label>
                        <input type="text" name="notes" x-model="ptBulkLogForm.notes" placeholder="e.g. Synced from physical PT register" maxlength="500" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-line">
                        <button type="button" @click="showPtBulkLogModal = false" class="px-4 py-2 rounded-xl border border-line text-fg-muted cursor-pointer">Cancel</button>
                        <button type="submit" :disabled="ptBulkLogForm.dates.length === 0 || ptBulkLogForm.dates.length > ptBulkLogForm.remaining_sessions" class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 disabled:opacity-50 text-white font-semibold cursor-pointer" x-text="'Log ' + ptBulkLogForm.dates.length + ' Session(s)'"></button>
                    </div>
                </form>
            </div>
        </div>
        @endif

    </div>
</x-app-layout>
