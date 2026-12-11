<x-app-layout :header="$tenant->name ?? 'Trainer Workspace'">
    @php
        $currency = $tenant->currency_symbol ?? '₹';
        $activeTab = $activeTab ?? 'today';
        $gymLogo = $tenant->logo_url;
        $resolvedLogo = $gymLogo ? (\Illuminate\Support\Str::startsWith($gymLogo, ['http://', 'https://', '/']) ? $gymLogo : asset('storage/' . $gymLogo)) : null;
        $initialsOf = static function (?string $first, ?string $last = null): string {
            $cleanFirstChar = static function (?string $value): string {
                $str = preg_replace('/[\p{Cf}\p{Cc}\s]+/u', '', (string) $value) ?? '';
                return mb_substr($str, 0, 1, 'UTF-8');
            };
            if ($last === null) {
                $single = preg_replace('/[\p{Cf}\p{Cc}]+/u', '', trim((string) $first)) ?? '';
                return mb_strtoupper(mb_substr($single, 0, 2, 'UTF-8') ?: 'U', 'UTF-8');
            }
            $res = mb_strtoupper($cleanFirstChar($first) . $cleanFirstChar($last), 'UTF-8');
            return $res !== '' ? $res : 'U';
        };
    @endphp

    @include('trainer.partials.theme')
    <div x-data="{
        tab: '{{ $activeTab }}',
        memberSearch: '',
        memberFilter: 'all',
        sessionStatus: '{{ $sessionStatus ?? 'all' }}',

        // Professional Toast, Confirm & Prompt UI State
        toastState: {
            show: false,
            message: '',
            type: 'success', // 'success', 'error', 'warning'
            timer: null
        },
        confirmDialog: {
            open: false,
            title: 'Confirm Action',
            message: '',
            confirmLabel: 'Confirm',
            cancelLabel: 'Cancel',
            danger: false,
            loading: false,
            onConfirm: null
        },
        templateModal: {
            open: false,
            planType: 'workout',
            sourcePlanId: null,
            sourceTitle: '',
            title: '',
            submitting: false
        },
        
        // Member Detail Sheet
        selectedMember: null,
        showMemberSheet: false,
        
        // 2-Step QR Session Logger State
        showLoggerModal: false,
        loggerStep: 'form', // 'form' or 'qr'
        loggerSubmitting: false,
        loggerPollingInterval: null,
        loggerPollGeneration: 0,
        loggerPollBusy: false,
        loggerError: '',
        
        loggerForm: {
            member_id: '',
            member_pt_package_id: '',
            trainer_id: '{{ $trainer?->id ?? '' }}',
            duration_minutes: 60,
            focus_area: 'Strength Training',
            notes: ''
        },
        
        loggerSession: {
            id: null,
            token: '',
            confirmUrl: '',
            otpCode: '',
            memberName: '',
            trainerName: '{{ addslashes($trainer?->full_name ?? '') }}',
            packageName: '',
            remainingSessions: 0,
            duration: 60,
            status: 'PENDING',
            expiresAt: null
        },

        focusTags: ['Strength', 'HIIT & Cardio', 'Core & Mobility', 'Chest & Arms', 'Leg Day', 'Full Body'],

        // Schedule Upcoming PT Session State
        showScheduleModal: false,
        scheduleSubmitting: false,
        scheduleError: '',
        scheduleForm: {
            member_id: '',
            member_pt_package_id: '',
            session_date: '{{ now()->addDay()->toDateString() }}',
            start_time: '07:00',
            duration_minutes: 60,
            focus_area: 'Strength Training',
            notes: ''
        },

        // Measurement Logging State
        showMeasurementModal: false,
        measurementSubmitting: false,
        showMeasHistory: false,
        blankMeasurementForm(weight = '', date = null) {
            return {
                date: date || new Date().toISOString().split('T')[0],
                weight: weight || '',
                height: '',
                neck: '',
                shoulders: '',
                chest: '',
                bicep: '',
                bicep_left: '',
                bicep_right: '',
                forearm: '',
                wrist: '',
                upper_abdomen: '',
                waist: '',
                lower_abdomen: '',
                hips: '',
                thighs: '',
                thigh_left: '',
                thigh_right: '',
                calves: '',
                ankle: '',
                bmi: '',
                body_fat: '',
                visceral_fat: '',
                resting_metabolism: '',
                body_age: '',
                custom_metrics: [],
                notes: ''
            };
        },
        measurementForm: {
            date: '{{ now()->toDateString() }}',
            weight: '',
            height: '',
            neck: '',
            shoulders: '',
            chest: '',
            bicep: '',
            bicep_left: '',
            bicep_right: '',
            forearm: '',
            wrist: '',
            upper_abdomen: '',
            waist: '',
            lower_abdomen: '',
            hips: '',
            thighs: '',
            thigh_left: '',
            thigh_right: '',
            calves: '',
            ankle: '',
            bmi: '',
            body_fat: '',
            visceral_fat: '',
            resting_metabolism: '',
            body_age: '',
            custom_metrics: [],
            notes: ''
        },

        // Workout / Diet Plan Assignment State
        showAssignModal: false,
        assignType: 'workout', // 'workout' or 'diet'
        planSubmitting: false,
        showWorkoutDetails: false,
        showDietDetails: false,
        showAllHealthAnswers: false,

        exerciseLibrary: {{ Js::from(\App\Services\ExerciseDatabase::all()) }},
        workoutPresets: {{ Js::from($workoutPresets ?? []) }},
        dietPresets: {{ Js::from($dietPresets ?? []) }},
        workoutTemplates: {{ Js::from($workoutTemplates ?? []) }},
        dietTemplates: {{ Js::from($dietTemplates ?? []) }},
        showCloneModal: false,
        cloneSubmitting: false,
        templateSubmitting: false,
        cloneForm: {
            plan_type: 'workout',
            source_plan_id: null,
            source_title: '',
            target_member_id: '',
            custom_title: ''
        },

        // Dynamic Workout Builder
        workoutBuilder: {
            preset_id: 'ppl_4day',
            title: '4-Day Push / Pull / Legs Split',
            goal: 'muscle_gain',
            level: 'intermediate',
            exercises: [],
            newDay: 'monday', newType: 'reps', newDuration: 20, newUnit: 'minutes', newVideo: '', librarySearch: '',
            newName: '',
            newSets: 3,
            newReps: '10-12',
            newRest: 60,
            newNotes: ''
        },

        // Dynamic Diet Builder
        dietBuilder: {
            preset_id: 'muscle_gain_2400',
            title: 'High Protein Muscle Gain (2,400 kcal)',
            daily_calories: 2400,
            protein_grams: 160,
            carbs_grams: 260,
            fat_grams: 65,
            meals: [],
            editingIndex: -1,
            newType: 'breakfast',
            newTime: '08:00',
            newName: 'Meal 1: Breakfast',
            newDesc: '',
            newCalories: '',
            newProtein: '',
            newCarbs: '',
            newFat: ''
        },

        get dietTotals() {
            const meals = this.dietBuilder?.meals || [];
            return meals.reduce((acc, m) => {
                acc.calories += Number(m.calories) || 0;
                acc.protein += Number(m.protein) || 0;
                acc.carbs += Number(m.carbs) || 0;
                acc.fat += Number(m.fat) || 0;
                return acc;
            }, { calories: 0, protein: 0, carbs: 0, fat: 0 });
        },

        assignedMembersList: {{ Js::from(array_values($memberPayloads ?? [])) }},

        setTab(newTab) {
            this.tab = newTab;
            if (window.history && window.history.replaceState) {
                const url = new URL(window.location);
                if (newTab === 'today') {
                    url.searchParams.delete('tab');
                } else {
                    url.searchParams.set('tab', newTab);
                }
                window.history.replaceState(null, '', url.toString());
            }
        },

        openMemberDetail(member) {
            this.selectedMember = member;
            this.showAllHealthAnswers = false;
            this.showMemberSheet = true;
        },

        openLogger(memberId = null, packageId = null) {
            this.loggerStep = 'form';
            this.loggerError = '';
            this.stopPolling();
            this.showMemberSheet = false;
            
            this.loggerForm.member_id = memberId ? String(memberId) : '';
            this.loggerForm.member_pt_package_id = packageId ? String(packageId) : '';
            this.loggerForm.trainer_id = '{{ $trainer?->id ?? '' }}';
            this.loggerForm.duration_minutes = 60;
            this.loggerForm.focus_area = 'Strength Training';
            this.loggerForm.notes = '';

            if (memberId && !packageId) {
                this.onMemberSelect();
            }

            this.showLoggerModal = true;
        },

        onMemberSelect() {
            const member = this.assignedMembersList.find(m => String(m.id) === String(this.loggerForm.member_id));
            if (member && member.active_packages && member.active_packages.length > 0) {
                const eligible = member.active_packages.find(p => p.remaining > 0);
                if (eligible) {
                    this.loggerForm.member_pt_package_id = String(eligible.id);
                } else {
                    this.loggerForm.member_pt_package_id = '';
                }
            } else {
                this.loggerForm.member_pt_package_id = '';
            }
        },

        notify(message, type = 'success') {
            if (this.toastState.timer) {
                clearTimeout(this.toastState.timer);
            }
            this.toastState.message = message;
            this.toastState.type = type;
            this.toastState.show = true;
            this.toastState.timer = setTimeout(() => {
                this.toastState.show = false;
            }, 3400);
        },

        askConfirm({ title = 'Confirm Action', message = '', confirmLabel = 'Confirm', cancelLabel = 'Cancel', danger = false, onConfirm = null }) {
            this.confirmDialog = {
                open: true,
                title,
                message,
                confirmLabel,
                cancelLabel,
                danger,
                loading: false,
                onConfirm
            };
        },

        async runConfirmDialog() {
            if (this.confirmDialog.loading) return;
            const cb = this.confirmDialog.onConfirm;
            if (typeof cb !== 'function') {
                this.confirmDialog.open = false;
                return;
            }
            this.confirmDialog.loading = true;
            try {
                await cb();
            } finally {
                this.confirmDialog.loading = false;
                this.confirmDialog.open = false;
                this.confirmDialog.onConfirm = null;
            }
        },

        openScheduleModal(memberId = null, packageId = null) {
            this.scheduleError = '';
            this.showMemberSheet = false;
            this.scheduleForm.member_id = memberId ? String(memberId) : '';
            this.scheduleForm.member_pt_package_id = packageId ? String(packageId) : '';
            this.scheduleForm.session_date = '{{ now()->addDay()->toDateString() }}';
            this.scheduleForm.start_time = '07:00';
            this.scheduleForm.duration_minutes = 60;
            this.scheduleForm.focus_area = 'Strength Training';
            this.scheduleForm.notes = '';

            if (memberId && !packageId) {
                this.onScheduleMemberSelect();
            }

            this.showScheduleModal = true;
        },

        onScheduleMemberSelect() {
            const member = this.assignedMembersList.find(m => String(m.id) === String(this.scheduleForm.member_id));
            if (member && member.active_packages && member.active_packages.length > 0) {
                const eligible = member.active_packages.find(p => p.remaining > 0);
                this.scheduleForm.member_pt_package_id = eligible ? String(eligible.id) : '';
            } else {
                this.scheduleForm.member_pt_package_id = '';
            }
        },

        async submitScheduleSession() {
            if (this.scheduleSubmitting) return;
            if (!this.scheduleForm.member_id || !this.scheduleForm.member_pt_package_id) {
                this.scheduleError = 'Please select a client with an active PT package.';
                return;
            }
            if (!this.scheduleForm.session_date || !this.scheduleForm.start_time) {
                this.scheduleError = 'Please select both date and start time.';
                return;
            }

            this.scheduleSubmitting = true;
            this.scheduleError = '';

            try {
                const res = await fetch('{{ route('trainer.sessions.schedule') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(this.scheduleForm)
                });

                const data = await res.json();
                if (data && data.success) {
                    this.showScheduleModal = false;
                    this.notify(data.message || 'PT slot scheduled successfully!', 'success');
                    setTimeout(() => window.location.reload(), 700);
                } else {
                    this.scheduleError = data.message || 'Could not schedule PT slot.';
                }
            } catch (err) {
                this.scheduleError = 'Network error while scheduling slot. Please try again.';
            } finally {
                this.scheduleSubmitting = false;
            }
        },

        cancelScheduledSession(sessionId) {
            this.askConfirm({
                title: 'Cancel Scheduled Slot?',
                message: 'This upcoming PT slot will be marked as cancelled. No session credit will be deducted from the client.',
                confirmLabel: 'Yes, Cancel Slot',
                danger: true,
                onConfirm: async () => {
                    try {
                        const url = '{{ route('trainer.sessions.cancel-scheduled', ['id' => '__ID__']) }}'.replace('__ID__', sessionId);
                        const res = await fetch(url, {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            }
                        });
                        const data = await res.json();
                        if (data && data.success) {
                            this.notify('Scheduled slot cancelled.', 'success');
                            setTimeout(() => window.location.reload(), 650);
                        } else {
                            this.notify(data.message || 'Could not cancel scheduled slot.', 'error');
                        }
                    } catch (err) {
                        this.notify('Network error. Please try again.', 'error');
                    }
                }
            });
        },

        async submitLogger() {
            if (this.loggerSubmitting) return;
            if (!this.loggerForm.member_id || !this.loggerForm.member_pt_package_id) {
                this.loggerError = 'Please select an assigned client with an active package.';
                return;
            }

            this.loggerSubmitting = true;
            this.loggerError = '';

            try {
                const res = await fetch('{{ route('app.pt-sessions.log-with-qr') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(this.loggerForm)
                });

                const data = await res.json();
                if (data && data.success) {
                    this.loggerSession = {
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
                    this.loggerStep = 'qr';
                    this.startPolling(data.session_id);
                } else {
                    this.loggerError = data.message || 'Could not generate session QR.';
                }
            } catch (err) {
                this.loggerError = 'Network error while generating QR. Please try again.';
            } finally {
                this.loggerSubmitting = false;
            }
        },

        showExistingQr(sessionId, token, confirmUrl, memberName, packageName, duration, otpCode, status = 'PENDING') {
            this.loggerSession = {
                id: sessionId,
                token: token,
                confirmUrl: confirmUrl,
                otpCode: otpCode,
                memberName: memberName,
                trainerName: '{{ addslashes($trainer?->full_name ?? '') }}',
                packageName: packageName,
                duration: duration,
                status: status,
                expiresAt: null
            };
            this.loggerStep = 'qr';
            this.showLoggerModal = true;
            if (status === 'PENDING') {
                this.startPolling(sessionId);
            }
        },

        startPolling(sessionId) {
            this.stopPolling();
            const generation = this.loggerPollGeneration;
            this.loggerPollingInterval = setInterval(async () => {
                if (generation !== this.loggerPollGeneration) return;
                if (!this.showLoggerModal || this.loggerStep !== 'qr') { this.stopPolling(); return; }
                if (this.loggerPollBusy) return;
                this.loggerPollBusy = true;
                try {
                    const url = '{{ route('app.pt-sessions.qr-status', ['id' => '__ID__']) }}'.replace('__ID__', sessionId);
                    const res = await fetch(url, {headers: {'Accept':'application/json'}});
                    const data = await res.json();
                    if (generation !== this.loggerPollGeneration || String(this.loggerSession.id) !== String(sessionId)) return;
                    if (!res.ok) { this.loggerError = data.message || 'Unable to check session status.'; return; }
                    this.loggerError = '';
                    if (data.is_confirmed || data.is_issue_reported || data.status === 'CANCELLED' || data.is_expired) {
                        this.loggerSession.status = data.is_expired ? 'EXPIRED' : data.status;
                        this.stopPolling();
                    }
                } catch (e) {
                    if (generation === this.loggerPollGeneration) this.loggerError = 'Connection interrupted. Retrying status check.';
                } finally {
                    if (generation === this.loggerPollGeneration) this.loggerPollBusy = false;
                }
            }, 2500);
        },

        stopPolling() {
            this.loggerPollGeneration++;
            this.loggerPollBusy = false;
            if (this.loggerPollingInterval) clearInterval(this.loggerPollingInterval);
            this.loggerPollingInterval = null;
        },

        async refreshQr() {
            if (!this.loggerSession.id || this.loggerSubmitting) return;
            const sessionId = this.loggerSession.id;
            this.stopPolling();
            this.loggerSubmitting = true;
            this.loggerError = '';
            try {
                const url = '{{ route('app.pt-sessions.refresh-qr', ['id' => '__ID__']) }}'.replace('__ID__', this.loggerSession.id);
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                });
                const data = await res.json();
                if (data && data.success) {
                    if (String(this.loggerSession.id) !== String(sessionId) || !this.showLoggerModal) return;
                    this.loggerSession.token = data.token;
                    this.loggerSession.confirmUrl = data.confirm_url;
                    this.loggerSession.otpCode = data.otp_code;
                    this.loggerSession.expiresAt = data.expires_at;
                    this.loggerSession.status = 'PENDING';
                    this.startPolling(sessionId);
                } else {
                    this.loggerError = data.message || 'Could not refresh QR.';
                    this.notify(this.loggerError, 'error');
                }
            } catch (e) {
                this.loggerError = 'Could not refresh QR. Check connection and try again.';
                this.notify(this.loggerError, 'error');
            } finally {
                this.loggerSubmitting = false;
            }
        },

        cancelSession(sessionId) {
            this.askConfirm({
                title: 'Cancel Pending Session?',
                message: 'Are you sure you want to cancel this unconfirmed PT session QR request?',
                confirmLabel: 'Yes, Cancel Session',
                danger: true,
                onConfirm: async () => {
                    try {
                        const url = '{{ route('app.pt-sessions.cancel-pending', ['id' => '__ID__']) }}'.replace('__ID__', sessionId);
                        const res = await fetch(url, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            }
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) { this.notify(data.message || 'Could not cancel pending session.', 'error'); return; }
                        this.stopPolling();
                        this.showLoggerModal = false;
                        this.notify('Pending session cancelled.', 'success');
                        setTimeout(() => window.location.reload(), 650);
                    } catch (e) {
                        this.notify('Failed to cancel pending session.', 'error');
                    }
                }
            });
        },

        copyLink() {
            if (this.loggerSession.confirmUrl) {
                navigator.clipboard.writeText(this.loggerSession.confirmUrl);
                this.notify('Confirmation link copied to clipboard.', 'success');
            }
        },

        openMeasurementModal(member) {
            if (member) this.selectedMember = member;
            this.measurementForm = this.blankMeasurementForm(this.selectedMember?.latest_weight || '');
            this.showMeasurementModal = true;
        },

        get trainerCalculatedBmi() {
            const w = parseFloat(this.measurementForm.weight);
            const h = parseFloat(this.measurementForm.height);
            if (w > 0 && h > 50) {
                return (w / Math.pow(h / 100, 2)).toFixed(1);
            }
            return '';
        },

        addCustomMetric() {
            this.measurementForm.custom_metrics.push({ name: '', value: '' });
        },

        removeCustomMetric(idx) {
            this.measurementForm.custom_metrics.splice(idx, 1);
        },

        async submitMeasurement() {
            if (this.measurementSubmitting) return;
            if (!this.selectedMember) return;
            this.measurementSubmitting = true;
            try {
                const url = '{{ route('trainer.members.store-measurement', ['id' => '__MEMBER_ID__']) }}'.replace('__MEMBER_ID__', this.selectedMember.id);
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(this.measurementForm)
                });
                const data = await res.json();
                if (data && data.success) {
                    this.selectedMember.measurements = data.measurements || [data.measurement, ...(this.selectedMember.measurements || [])];
                    this.selectedMember.latest_weight = this.selectedMember.measurements.find(m => Number(m.weight) > 0)?.weight ?? null;
                    const found = this.assignedMembersList.find(m => String(m.id) === String(this.selectedMember.id));
                    if (found) {
                        found.measurements = this.selectedMember.measurements;
                        found.latest_weight = this.selectedMember.latest_weight;
                    }
                    this.showMeasurementModal = false;
                    this.measurementForm = this.blankMeasurementForm();
                    this.notify('Measurements recorded successfully for ' + (data.measurement?.date || 'Today') + '!', 'success');
                } else {
                    this.notify(data.message || 'Failed to save measurement.', 'error');
                }
            } catch (e) {
                this.notify('Error submitting measurement.', 'error');
            } finally {
                this.measurementSubmitting = false;
            }
        },

        deleteMeasurement(measId) {
            if (!this.selectedMember || !measId) return;
            this.askConfirm({
                title: 'Delete Measurement Entry?',
                message: 'This measurement record will be permanently removed from ' + this.selectedMember.name + '\'s timeline.',
                confirmLabel: 'Yes, Delete Entry',
                danger: true,
                onConfirm: async () => {
                    try {
                        const url = '{{ route('trainer.members.delete-measurement', ['id' => '__MEMBER_ID__', 'measurementId' => '__MEAS_ID__']) }}'
                            .replace('__MEMBER_ID__', this.selectedMember.id)
                            .replace('__MEAS_ID__', measId);
                        const res = await fetch(url, {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            }
                        });
                        const data = await res.json();
                        if (data && data.success) {
                            this.selectedMember.measurements = data.measurements;
                            this.selectedMember.latest_weight = (data.measurements || []).find(m => Number(m.weight) > 0)?.weight ?? null;
                            const found = this.assignedMembersList.find(m => String(m.id) === String(this.selectedMember.id));
                            if (found) {
                                found.measurements = this.selectedMember.measurements;
                                found.latest_weight = this.selectedMember.latest_weight;
                            }
                            this.notify(data.message || 'Measurement entry deleted.', 'success');
                        } else {
                            this.notify(data.message || 'Failed to delete measurement.', 'error');
                        }
                    } catch (e) {
                        this.notify('Error deleting measurement.', 'error');
                    }
                }
            });
        },

        workoutWeekday(day) {
            const weekdays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
            return /^day_[1-7]$/.test(day || '') ? weekdays[Number(day.slice(4)) - 1] : (day || 'monday');
        },

        openWorkoutAssignModal() {
            this.assignType = 'workout';
            this.showAssignModal = true;
            if (this.selectedMember && this.selectedMember.active_workout) {
                const aw = this.selectedMember.active_workout;
                this.workoutBuilder.preset_id = 'custom';
                this.workoutBuilder.title = aw.title || 'Personalized Workout Routine';
                this.workoutBuilder.goal = aw.goal || 'muscle_gain';
                this.workoutBuilder.level = aw.level || 'intermediate';
                this.workoutBuilder.exercises = (aw.exercises || []).map(e => ({
                    day: this.workoutWeekday(e.day),
                    name: e.name,
                    tracking_type: e.tracking_type || 'reps', duration_seconds: e.duration_seconds, video_url: e.video_url,
                    sets: e.sets || 3,
                    reps: e.reps || '10-12',
                    rest: e.rest || 60,
                    notes: e.notes || ''
                }));
            } else if (!this.workoutBuilder.exercises || this.workoutBuilder.exercises.length === 0) {
                this.selectWorkoutPreset('ppl_4day');
            }
        },

        selectWorkoutPreset(presetId) {
            this.workoutBuilder.preset_id = presetId;
            if (presetId === 'custom') {
                this.workoutBuilder.title = 'Personalized Workout Routine';
                this.workoutBuilder.goal = 'general_fitness';
                this.workoutBuilder.level = 'intermediate';
                this.workoutBuilder.exercises = [];
            } else {
                const found = this.workoutPresets.find(p => p.id === presetId);
                if (found) {
                    this.workoutBuilder.title = found.title;
                    this.workoutBuilder.goal = found.goal;
                    this.workoutBuilder.level = found.level;
                    this.workoutBuilder.exercises = JSON.parse(JSON.stringify(found.exercises.map(e => ({
                        day: this.workoutWeekday(e.day),
                        name: e.exercise_name,
                        tracking_type: e.tracking_type || 'reps', duration_seconds: e.duration_seconds, video_url: e.video_url, sets: e.sets,
                        reps: e.reps,
                        rest: e.rest_seconds,
                        notes: e.notes || ''
                    }))));
                }
            }
        },

        addExerciseToBuilder() {
            if (!this.workoutBuilder.newName.trim()) {
                this.notify('Please enter an exercise name.', 'warning');
                return;
            }
            if (!Number.isInteger(Number(this.workoutBuilder.newSets)) || Number(this.workoutBuilder.newSets) < 1 || Number(this.workoutBuilder.newSets) > 100 || (this.workoutBuilder.newType === 'time' && !(Number(this.workoutBuilder.newDuration) > 0))) {
                this.notify('Enter valid sets and a positive duration.', 'warning');
                return;
            }
            this.workoutBuilder.exercises.push({
                day: this.workoutBuilder.newDay || 'monday',
                tracking_type: this.workoutBuilder.newType,
                duration_seconds: this.workoutBuilder.newType === 'time' ? Math.round(Number(this.workoutBuilder.newDuration) * (this.workoutBuilder.newUnit === 'minutes' ? 60 : 1)) : null,
                video_url: this.workoutBuilder.newVideo,
                name: this.workoutBuilder.newName.trim(),
                sets: Number(this.workoutBuilder.newSets),
                reps: this.workoutBuilder.newReps.trim() || '10-12',
                rest: Number(this.workoutBuilder.newRest ?? 60),
                notes: this.workoutBuilder.newNotes.trim()
            });
            this.workoutBuilder.newVideo = '';
            this.workoutBuilder.newName = '';
            this.workoutBuilder.newNotes = '';
        },

        removeExerciseFromBuilder(index) {
            this.workoutBuilder.exercises.splice(index, 1);
        },

        openDietAssignModal() {
            this.assignType = 'diet';
            this.showAssignModal = true;
            if (this.selectedMember && this.selectedMember.active_diet) {
                const ad = this.selectedMember.active_diet;
                this.dietBuilder.preset_id = 'custom';
                this.dietBuilder.title = ad.title || 'Personalized Nutrition Plan';
                this.dietBuilder.daily_calories = ad.calories || 2000;
                this.dietBuilder.protein_grams = ad.protein || 140;
                this.dietBuilder.carbs_grams = ad.carbs || 200;
                this.dietBuilder.fat_grams = ad.fat || 50;
                this.dietBuilder.meals = (ad.meals || []).map(m => ({
                    type: m.type,
                    time: m.time || '08:00',
                    name: m.name,
                    description: m.description,
                    calories: m.calories || null,
                    protein: m.protein || null,
                    carbs: m.carbs || null,
                    fat: m.fat || null
                }));
            } else if (!this.dietBuilder.meals || this.dietBuilder.meals.length === 0) {
                this.selectDietPreset('muscle_gain_2400');
            }
            this.resetMealInputs();
        },

        selectDietPreset(presetId) {
            this.dietBuilder.preset_id = presetId;
            this.dietBuilder.editingIndex = -1;
            if (presetId === 'custom') {
                this.dietBuilder.title = 'Personalized Nutrition Plan';
                this.dietBuilder.daily_calories = 2000;
                this.dietBuilder.protein_grams = 130;
                this.dietBuilder.carbs_grams = 200;
                this.dietBuilder.fat_grams = 50;
                this.dietBuilder.meals = [];
            } else {
                const found = this.dietPresets.find(p => p.id === presetId);
                if (found) {
                    this.dietBuilder.title = found.title;
                    this.dietBuilder.daily_calories = found.daily_calories;
                    this.dietBuilder.protein_grams = found.protein_grams;
                    this.dietBuilder.carbs_grams = found.carbs_grams;
                    this.dietBuilder.fat_grams = found.fat_grams;
                    this.dietBuilder.meals = JSON.parse(JSON.stringify(found.meals.map(m => ({
                        type: m.meal_type,
                        time: m.recommended_time ? m.recommended_time.substring(0, 5) : '08:00',
                        name: m.meal_name,
                        description: m.items_description,
                        calories: m.calories || null,
                        protein: m.protein_grams || null,
                        carbs: m.carbs_grams || null,
                        fat: m.fat_grams || null
                    }))));
                }
            }
            this.resetMealInputs();
        },

        onMealTypeChange() {
            const labels = {
                breakfast: 'Meal 1: Breakfast',
                morning_snack: 'Meal 2: Morning Snack',
                lunch: 'Meal 3: Lunch',
                evening_snack: 'Meal 4: Evening Snack',
                dinner: 'Meal 5: Dinner',
                post_workout: 'Meal 6: Post-Workout'
            };
            const times = {
                breakfast: '08:00',
                morning_snack: '11:00',
                lunch: '13:30',
                evening_snack: '17:00',
                dinner: '20:30',
                post_workout: '22:00'
            };
            if (this.dietBuilder.editingIndex === -1) {
                this.dietBuilder.newName = labels[this.dietBuilder.newType] || 'Meal ' + ((this.dietBuilder.meals?.length || 0) + 1);
                this.dietBuilder.newTime = times[this.dietBuilder.newType] || '08:00';
            }
        },

        editMealInBuilder(index) {
            const m = this.dietBuilder.meals[index];
            if (!m) return;
            this.dietBuilder.editingIndex = index;
            this.dietBuilder.newType = m.type || 'breakfast';
            this.dietBuilder.newTime = m.time || '08:00';
            this.dietBuilder.newName = m.name || '';
            this.dietBuilder.newDesc = m.description || '';
            this.dietBuilder.newCalories = m.calories ?? '';
            this.dietBuilder.newProtein = m.protein ?? '';
            this.dietBuilder.newCarbs = m.carbs ?? '';
            this.dietBuilder.newFat = m.fat ?? '';
        },

        cancelEditMeal() {
            this.resetMealInputs();
        },

        resetMealInputs() {
            this.dietBuilder.editingIndex = -1;
            const nextIdx = (this.dietBuilder.meals?.length || 0) + 1;
            const labels = {
                1: 'Meal 1: Breakfast',
                2: 'Meal 2: Morning Snack',
                3: 'Meal 3: Lunch',
                4: 'Meal 4: Evening Snack',
                5: 'Meal 5: Dinner',
                6: 'Meal 6: Post-Workout'
            };
            const types = {
                1: 'breakfast',
                2: 'morning_snack',
                3: 'lunch',
                4: 'evening_snack',
                5: 'dinner',
                6: 'post_workout'
            };
            const times = {
                1: '08:00',
                2: '11:00',
                3: '13:30',
                4: '17:00',
                5: '20:30',
                6: '22:00'
            };
            this.dietBuilder.newType = types[nextIdx] || 'breakfast';
            this.dietBuilder.newTime = times[nextIdx] || '08:00';
            this.dietBuilder.newName = labels[nextIdx] || ('Meal ' + nextIdx);
            this.dietBuilder.newDesc = '';
            this.dietBuilder.newCalories = '';
            this.dietBuilder.newProtein = '';
            this.dietBuilder.newCarbs = '';
            this.dietBuilder.newFat = '';
        },

        saveMealToBuilder() {
            const desc = (this.dietBuilder.newDesc || '').trim();
            if (!desc) {
                this.notify('Please enter food items for this meal (e.g. 4 Boiled Eggs, 4 Wheat Bread).', 'warning');
                return;
            }
            const name = (this.dietBuilder.newName || '').trim() || ('Meal ' + (this.dietBuilder.editingIndex !== -1 ? (this.dietBuilder.editingIndex + 1) : ((this.dietBuilder.meals?.length || 0) + 1)));

            const mealData = {
                type: this.dietBuilder.newType || 'breakfast',
                time: this.dietBuilder.newTime || '08:00',
                name: name,
                description: desc,
                calories: this.dietBuilder.newCalories !== '' ? Number(this.dietBuilder.newCalories) : null,
                protein: this.dietBuilder.newProtein !== '' ? Number(this.dietBuilder.newProtein) : null,
                carbs: this.dietBuilder.newCarbs !== '' ? Number(this.dietBuilder.newCarbs) : null,
                fat: this.dietBuilder.newFat !== '' ? Number(this.dietBuilder.newFat) : null,
            };

            if (this.dietBuilder.editingIndex !== -1 && this.dietBuilder.meals[this.dietBuilder.editingIndex]) {
                this.dietBuilder.meals[this.dietBuilder.editingIndex] = mealData;
            } else {
                this.dietBuilder.meals.push(mealData);
            }

            this.resetMealInputs();
        },

        addMealToBuilder() {
            this.saveMealToBuilder();
        },

        removeMealFromBuilder(index) {
            this.dietBuilder.meals.splice(index, 1);
            if (this.dietBuilder.editingIndex === index) {
                this.resetMealInputs();
            }
        },

        loadWorkoutTemplate(tplId) {
            const tpl = this.workoutTemplates.find(t => String(t.id) === String(tplId));
            if (!tpl) return;
            this.workoutBuilder.preset_id = 'tpl_' + tpl.id;
            this.workoutBuilder.title = tpl.title || 'Custom Workout Routine';
            this.workoutBuilder.goal = tpl.goal || 'general_fitness';
            this.workoutBuilder.level = tpl.level || 'intermediate';
            this.workoutBuilder.exercises = (tpl.exercises || []).map(e => ({
                day: this.workoutWeekday(e.day),
                name: e.exercise_name || e.name || '',
                tracking_type: e.tracking_type || 'reps', duration_seconds: e.duration_seconds, video_url: e.video_url, sets: Number(e.sets) || 3,
                reps: e.reps || '10-12',
                rest: Number(e.rest_seconds ?? e.rest ?? 60),
                notes: e.notes || ''
            }));
        },

        loadDietTemplate(tplId) {
            const tpl = this.dietTemplates.find(t => String(t.id) === String(tplId));
            if (!tpl) return;
            this.dietBuilder.preset_id = 'tpl_' + tpl.id;
            this.dietBuilder.editingIndex = -1;
            this.dietBuilder.title = tpl.title || 'Custom Nutrition Plan';
            this.dietBuilder.daily_calories = tpl.daily_calories || 2000;
            this.dietBuilder.protein_grams = tpl.protein_grams || 130;
            this.dietBuilder.carbs_grams = tpl.carbs_grams || 200;
            this.dietBuilder.fat_grams = tpl.fat_grams || 50;
            this.dietBuilder.meals = (tpl.meals || []).map(m => ({
                type: m.meal_type || m.type || 'breakfast',
                time: m.recommended_time ? String(m.recommended_time).substring(0, 5) : (m.time || '08:00'),
                name: m.meal_name || m.name || 'Meal',
                description: m.items_description || m.description || '',
                calories: m.calories ?? null,
                protein: m.protein_grams ?? m.protein ?? null,
                carbs: m.carbs_grams ?? m.carbs ?? null,
                fat: m.fat_grams ?? m.fat ?? null
            }));
            this.resetMealInputs();
        },

        openCloneModal(planType) {
            if (!this.selectedMember) return;
            const activePlan = planType === 'workout' ? this.selectedMember.active_workout : this.selectedMember.active_diet;
            if (!activePlan || !activePlan.id) {
                this.notify('No active ' + planType + ' plan found to clone.', 'warning');
                return;
            }
            const firstOther = this.assignedMembersList.find(m => String(m.id) !== String(this.selectedMember.id));
            this.cloneForm = {
                plan_type: planType,
                source_plan_id: activePlan.id,
                source_title: activePlan.title || 'Custom Plan',
                target_member_id: firstOther ? String(firstOther.id) : '',
                custom_title: activePlan.title || ''
            };
            this.showCloneModal = true;
        },

        async submitClonePlan() {
            if (!this.cloneForm.target_member_id) {
                this.notify('Please choose a target client.', 'warning');
                return;
            }
            this.cloneSubmitting = true;
            try {
                const res = await fetch('{{ route('trainer.plans.clone') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        plan_type: this.cloneForm.plan_type,
                        source_plan_id: this.cloneForm.source_plan_id,
                        target_member_id: Number(this.cloneForm.target_member_id),
                        title: this.cloneForm.custom_title
                    })
                });
                const data = await res.json();
                if (res.ok && data && data.success) {
                    const target = this.assignedMembersList.find(m => String(m.id) === String(data.target_member_id));
                    if (target) {
                        if (this.cloneForm.plan_type === 'workout') {
                            target.active_workout = data.plan;
                        } else {
                            target.active_diet = data.plan;
                        }
                    }
                    this.showCloneModal = false;
                    this.notify(data.message || 'Plan cloned successfully!', 'success');
                } else {
                    this.notify(data?.message || 'Failed to clone plan.', 'error');
                }
            } catch (e) {
                this.notify('Network error while cloning plan.', 'error');
            } finally {
                this.cloneSubmitting = false;
            }
        },

        savePlanAsTemplate(planType) {
            if (!this.selectedMember) return;
            const activePlan = planType === 'workout' ? this.selectedMember.active_workout : this.selectedMember.active_diet;
            if (!activePlan || !activePlan.id) {
                this.notify('No active ' + planType + ' plan found.', 'warning');
                return;
            }
            this.templateModal = {
                open: true,
                planType,
                sourcePlanId: activePlan.id,
                sourceTitle: activePlan.title || 'Custom Plan',
                title: activePlan.title || (planType === 'workout' ? 'Custom Workout Template' : 'Custom Diet Template'),
                submitting: false
            };
        },

        async submitSaveTemplate() {
            const title = (this.templateModal.title || '').trim();
            if (!title) {
                this.notify('Please enter a template name.', 'warning');
                return;
            }
            this.templateSubmitting = true;
            this.templateModal.submitting = true;
            try {
                const res = await fetch('{{ route('trainer.plans.save-template') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        plan_type: this.templateModal.planType,
                        source_plan_id: this.templateModal.sourcePlanId,
                        title
                    })
                });
                const data = await res.json();
                if (res.ok && data && data.success) {
                    if (this.templateModal.planType === 'workout' && data.template) {
                        this.workoutTemplates.unshift(data.template);
                    } else if (this.templateModal.planType === 'diet' && data.template) {
                        this.dietTemplates.unshift(data.template);
                    }
                    this.templateModal.open = false;
                    this.notify(data.message || 'Saved as reusable template!', 'success');
                } else {
                    this.notify(data?.message || 'Failed to save template.', 'error');
                }
            } catch (e) {
                this.notify('Network error while saving template.', 'error');
            } finally {
                this.templateSubmitting = false;
                this.templateModal.submitting = false;
            }
        },

        async submitAssignWorkout() {
            if (this.planSubmitting) return;
            if (!this.selectedMember) {
                this.notify('Please select a member first.', 'warning');
                return;
            }

            // Auto-commit any exercise currently typed in inputs
            if (this.workoutBuilder.newName && this.workoutBuilder.newName.trim()) {
                this.addExerciseToBuilder();
            }

            if (!this.workoutBuilder.title.trim()) {
                this.notify('Please enter a workout plan title.', 'warning');
                return;
            }

            if (this.workoutBuilder.preset_id === 'custom' && (!this.workoutBuilder.exercises || this.workoutBuilder.exercises.length === 0)) {
                this.notify('Please add at least one exercise to the routine.', 'warning');
                return;
            }

            this.planSubmitting = true;
            try {
                const payload = {
                    preset_id: this.workoutBuilder.preset_id,
                    title: this.workoutBuilder.title,
                    goal: this.workoutBuilder.goal,
                    level: this.workoutBuilder.level,
                    exercises: this.workoutBuilder.exercises
                };

                const url = '{{ route('trainer.members.assign-workout', ['id' => '__MEMBER_ID__']) }}'.replace('__MEMBER_ID__', this.selectedMember.id);

                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });

                let data = null;
                try {
                    data = await res.json();
                } catch (parseErr) {
                    console.error('Non-JSON response:', parseErr);
                }

                if (res.ok && data && data.success) {
                    this.selectedMember.active_workout = data.plan;
                    // Also update in assignedMembersList
                    const found = this.assignedMembersList.find(m => String(m.id) === String(this.selectedMember.id));
                    if (found) found.active_workout = data.plan;
                    this.showAssignModal = false;
                    this.notify(data.message || 'Workout plan assigned successfully!', 'success');
                } else {
                    const errorMsg = data?.message || `Server error (${res.status}): Failed to assign workout.`;
                    this.notify(errorMsg, 'error');
                }
            } catch (e) {
                console.error('submitAssignWorkout error:', e);
                this.notify('Network error while assigning workout: ' + (e.message || 'Please check connection.'), 'error');
            } finally {
                this.planSubmitting = false;
            }
        },

        async submitAssignDiet() {
            if (this.planSubmitting) return;
            if (!this.selectedMember) {
                this.notify('Please select a member first.', 'warning');
                return;
            }

            // Auto-commit any meal currently typed in inputs
            if (this.dietBuilder.newDesc && this.dietBuilder.newDesc.trim()) {
                this.saveMealToBuilder();
            }

            if (!this.dietBuilder.title.trim()) {
                this.notify('Please enter a diet plan title.', 'warning');
                return;
            }

            if (this.dietBuilder.preset_id === 'custom' && (!this.dietBuilder.meals || this.dietBuilder.meals.length === 0)) {
                this.notify('Please add at least one meal to the diet plan.', 'warning');
                return;
            }

            this.planSubmitting = true;
            try {
                const payload = {
                    preset_id: this.dietBuilder.preset_id,
                    title: this.dietBuilder.title,
                    daily_calories: this.dietBuilder.daily_calories,
                    protein_grams: this.dietBuilder.protein_grams,
                    carbs_grams: this.dietBuilder.carbs_grams,
                    fat_grams: this.dietBuilder.fat_grams,
                    meals: this.dietBuilder.meals
                };

                const url = '{{ route('trainer.members.assign-diet', ['id' => '__MEMBER_ID__']) }}'.replace('__MEMBER_ID__', this.selectedMember.id);

                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });

                let data = null;
                try {
                    data = await res.json();
                } catch (parseErr) {
                    console.error('Non-JSON response:', parseErr);
                }

                if (res.ok && data && data.success) {
                    data.plan = {...data.plan, calories: data.plan.calories ?? data.plan.daily_calories, protein: data.plan.protein ?? data.plan.protein_grams, carbs: data.plan.carbs ?? data.plan.carbs_grams, fat: data.plan.fat ?? data.plan.fat_grams};
                    this.selectedMember.active_diet = data.plan;
                    // Also update in assignedMembersList
                    const found = this.assignedMembersList.find(m => String(m.id) === String(this.selectedMember.id));
                    if (found) found.active_diet = data.plan;
                    this.showAssignModal = false;
                    this.notify(data.message || 'Diet plan assigned successfully!', 'success');
                } else {
                    const errorMsg = data?.message || `Server error (${res.status}): Failed to assign diet.`;
                    this.notify(errorMsg, 'error');
                }
            } catch (e) {
                console.error('submitAssignDiet error:', e);
                this.notify('Network error while assigning diet: ' + (e.message || 'Please check connection.'), 'error');
            } finally {
                this.planSubmitting = false;
            }
        },

        removeWorkoutPlan() {
            if (!this.selectedMember || !this.selectedMember.active_workout) return;
            const planTitle = this.selectedMember.active_workout.title;
            const clientName = this.selectedMember.name;
            this.askConfirm({
                title: 'Remove Workout Plan?',
                message: 'Are you sure you want to remove ' + planTitle + ' from ' + clientName + '? You can assign or clone a new routine anytime.',
                confirmLabel: 'Yes, Remove Workout',
                danger: true,
                onConfirm: async () => {
                    this.planSubmitting = true;
                    try {
                        const url = '{{ route('trainer.members.remove-workout', ['id' => '__MEMBER_ID__']) }}'.replace('__MEMBER_ID__', this.selectedMember.id);
                        const res = await fetch(url, {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            }
                        });
                        let data = null;
                        try { data = await res.json(); } catch (_) {}
                        if (res.ok && data && data.success) {
                            this.selectedMember.active_workout = null;
                            const found = this.assignedMembersList.find(m => String(m.id) === String(this.selectedMember.id));
                            if (found) found.active_workout = null;
                            this.showWorkoutDetails = false;
                            this.showAssignModal = false;
                            this.notify(data.message || 'Workout plan removed.', 'success');
                        } else {
                            this.notify(data?.message || `Server error (${res.status}): Failed to remove workout.`, 'error');
                        }
                    } catch (e) {
                        console.error(e);
                        this.notify('Error removing workout plan.', 'error');
                    } finally {
                        this.planSubmitting = false;
                    }
                }
            });
        },

        removeDietPlan() {
            if (!this.selectedMember || !this.selectedMember.active_diet) return;
            const planTitle = this.selectedMember.active_diet.title;
            const clientName = this.selectedMember.name;
            this.askConfirm({
                title: 'Remove Diet Plan?',
                message: 'Are you sure you want to remove ' + planTitle + ' from ' + clientName + '? Their nutrition meals will no longer show in the member portal.',
                confirmLabel: 'Yes, Remove Diet',
                danger: true,
                onConfirm: async () => {
                    this.planSubmitting = true;
                    try {
                        const url = '{{ route('trainer.members.remove-diet', ['id' => '__MEMBER_ID__']) }}'.replace('__MEMBER_ID__', this.selectedMember.id);
                        const res = await fetch(url, {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            }
                        });
                        let data = null;
                        try { data = await res.json(); } catch (_) {}
                        if (res.ok && data && data.success) {
                            this.selectedMember.active_diet = null;
                            const found = this.assignedMembersList.find(m => String(m.id) === String(this.selectedMember.id));
                            if (found) found.active_diet = null;
                            this.showDietDetails = false;
                            this.showAssignModal = false;
                            this.notify(data.message || 'Diet plan removed.', 'success');
                        } else {
                            this.notify(data?.message || `Server error (${res.status}): Failed to remove diet.`, 'error');
                        }
                    } catch (e) {
                        console.error(e);
                        this.notify('Error removing diet plan.', 'error');
                    } finally {
                        this.planSubmitting = false;
                    }
                }
            });
        }
    }" 
    x-on:trainer-tab-changed.window="setTab($event.detail)"
    class="trainer-portal min-h-screen pb-24 lg:pb-12 trainer-text-fg trainer-bg-canvas transition-colors">

        <div class="max-w-3xl mx-auto space-y-4 px-0 pt-2 sm:pt-4 min-w-0">
            
            <!-- Desktop Segmented Tabs (Screens >= sm) -->
            <div class="{{ $user->role === 'trainer' || ($user->isTrainer() && !$user->isGymOwner() && !$user->isSuperAdmin()) ? 'hidden' : 'hidden sm:flex' }} items-center gap-1 p-1 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs sm:text-sm font-semibold">
                <button type="button" @click="setTab('today')" :class="tab === 'today' ? 'trainer-bg-canvas trainer-text-accent border trainer-border-line  font-semibold' : 'trainer-text-muted hover:trainer-text-fg'" class="flex-1 py-2 px-3 rounded-lg transition-all text-center cursor-pointer">
                    Today
                </button>
                <button type="button" @click="setTab('members')" :class="tab === 'members' ? 'trainer-bg-canvas trainer-text-accent border trainer-border-line  font-semibold' : 'trainer-text-muted hover:trainer-text-fg'" class="flex-1 py-2 px-3 rounded-lg transition-all text-center cursor-pointer">
                    Members ({{ $assignedCount }})
                </button>
                <button type="button" @click="setTab('sessions')" :class="tab === 'sessions' ? 'trainer-bg-canvas trainer-text-accent border trainer-border-line  font-semibold' : 'trainer-text-muted hover:trainer-text-fg'" class="flex-1 py-2 px-3 rounded-lg transition-all text-center cursor-pointer">
                    Sessions
                </button>
                <button type="button" @click="setTab('profile')" :class="tab === 'profile' ? 'trainer-bg-canvas trainer-text-accent border trainer-border-line  font-semibold' : 'trainer-text-muted hover:trainer-text-fg'" class="flex-1 py-2 px-3 rounded-lg transition-all text-center cursor-pointer">
                    Profile
                </button>
            </div>

            <!-- ========================================================= -->
            <!-- SCREEN 1: TODAY (Live Coach Briefing & Daily Flow)       -->
            <!-- ========================================================= -->
            <div x-show="tab === 'today'" x-cloak class="space-y-4">
                
                <!-- 1. Coach Daily Briefing & Progress Card -->
                <div class="p-4 sm:p-5 rounded-[10px] trainer-bg-surface trainer-text-fg border trainer-border-line relative overflow-hidden">
                    
                    <div class="relative z-10 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <span class="text-xs sm:text-xs font-semibold   trainer-text-accent block">
                                    {{ \Carbon\Carbon::now()->format('l, d F') }}
                                </span>
                                <h2 class="text-lg sm:text-xl font-semibold trainer-text-fg mt-0.5 truncate">
                                    @php
                                        $hour = (int) now()->format('H');
                                        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
                                        $firstName = explode(' ', trim($trainer?->full_name ?? $user->name))[0];
                                    @endphp
                                    {{ $greeting }}, {{ $firstName }}
                                </h2>
                            </div>
                            <div class="text-right">
                                <span class="text-xl sm:text-2xl font-semibold trainer-text-accent font-mono leading-none block">{{ $todayCompletedCount }}/{{ $todayCount }}</span>
                                <span class="text-xs trainer-text-muted">Sessions done</span>
                            </div>
                        </div>

                        <!-- Progress Bar -->
                        @php
                            $todayPct = $todayCount > 0 ? min(100, round(($todayCompletedCount / $todayCount) * 100)) : 0;
                        @endphp
                        <div class="w-full h-1.5 rounded-full trainer-bg-canvas border trainer-border-line overflow-hidden">
                            <div class="h-full rounded-full trainer-bg-brand transition-all duration-500" style="width: {{ $todayPct }}%"></div>
                        </div>

                        <!-- 4 Daily Metric Chips -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-3 border-t trainer-border-line text-left">
                            <div class="p-3 rounded-[10px] trainer-bg-raised border trainer-border-line">
                                <span class="text-xs trainer-text-muted block truncate">Completed</span>
                                <span class="text-xl font-semibold text-emerald-400 mt-1 block tabular-nums">{{ $todayCompletedCount }}</span>
                            </div>
                            <div class="p-3 rounded-[10px] trainer-bg-raised border trainer-border-line">
                                <span class="text-xs trainer-text-muted block truncate">Booked</span>
                                <span class="text-xl mt-1 block tabular-nums {{ $todayScheduledCount > 0 ? 'text-emerald-300 font-semibold' : 'text-emerald-400 font-semibold' }}">{{ $todayScheduledCount }}</span>
                            </div>
                            <div class="p-3 rounded-[10px] trainer-bg-raised border trainer-border-line">
                                <span class="text-xs trainer-text-muted block truncate">Pending</span>
                                <span class="text-xl font-semibold mt-1 block tabular-nums {{ $pendingCount > 0 ? 'trainer-text-accent ' : 'trainer-text-muted' }}">{{ $pendingCount }}</span>
                            </div>
                            <div class="p-3 rounded-[10px] trainer-bg-raised border trainer-border-line">
                                <span class="text-xs trainer-text-muted block truncate">Rating</span>
                                <span class="text-xl font-semibold trainer-text-fg mt-1 block tabular-nums">{{ $totalRatingsCount ? '★ ' . $averageRating : 'Not rated' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. Primary Action Strip: Log Session & Book Future Slot -->
                <div class="grid grid-cols-2 gap-2.5">
                    <button type="button" 
                            @click="openLogger()" 
                            class="min-h-11 py-3.5 px-3 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand  trainer-text-on-brand font-semibold text-xs sm:text-sm   transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5 trainer-text-fg shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        <span class="truncate">Log PT &amp; QR</span>
                    </button>
                    <button type="button" 
                            @click="openScheduleModal()" 
                            class="min-h-11 py-3.5 px-3 rounded-[10px] trainer-bg-surface hover:trainer-bg-raised-80  trainer-text-accent border trainer-border-brand-40 font-semibold text-xs sm:text-sm  transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                        <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg></span>
                        <span class="truncate">Book Slot</span>
                    </button>
                </div>

                <!-- Upcoming Scheduled Slots (Today & Future) -->
                @if(isset($upcomingScheduledSessions) && $upcomingScheduledSessions->isNotEmpty())
                    <div class="p-3.5 rounded-[10px] trainer-bg-surface border trainer-border-line space-y-2.5">
                        <div class="flex items-center justify-between text-xs font-semibold trainer-text-accent">
                            <span class="flex items-center gap-1.5">
                                <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg></span>
                                <span>Upcoming Booked Slots ({{ $upcomingScheduledSessions->count() }})</span>
                            </span>
                            <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'scheduled']) }}" class="text-xs trainer-text-muted hover:trainer-text-accent font-semibold">View all &rarr;</a>
                        </div>
                        <div class="space-y-2">
                            @foreach($upcomingScheduledSessions->take(4) as $upSlot)
                                <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <h4 class="font-semibold text-xs trainer-text-fg truncate">{{ $upSlot->member?->full_name }}</h4>
                                            <span class="px-1.5 py-0.5 rounded trainer-bg-brand-15 trainer-text-accent border trainer-border-brand-25 text-xs font-semibold">
                                                {{ $upSlot->session_date->isToday() ? 'Today' : ($upSlot->session_date->isTomorrow() ? 'Tomorrow' : $upSlot->session_date->format('d M')) }}
                                            </span>
                                        </div>
                                        <p class="text-xs trainer-text-muted mt-0.5 truncate">
                                            {{ \Carbon\Carbon::parse($upSlot->start_time)->format('g:i A') }} &bull; {{ $upSlot->duration_minutes }}m &bull; {{ $upSlot->focus_area ?? 'PT Workout' }}
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button"
                                                @click="openLogger({{ $upSlot->member_id }}, {{ $upSlot->member_pt_package_id }})"
                                                class="px-2.5 py-1 rounded-lg trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs cursor-pointer transition-all">
                                            Start
                                        </button>
                                        <button type="button"
                                                @click="cancelScheduledSession({{ $upSlot->id }})"
                                                title="Cancel Slot"
                                                class="p-1 rounded-lg trainer-text-muted hover:text-rose-400 hover:bg-rose-500/10 transition-colors cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- PT Package Renewal Alert Banner (Client Retention Booster) -->
                @if(isset($renewalAlerts) && $renewalAlerts->isNotEmpty())
                    <div class="p-3.5 rounded-[10px] bg-amber-500/10 border border-amber-500/30 space-y-2">
                        <div class="flex items-center justify-between text-xs font-semibold text-amber-500">
                            <span class="flex items-center gap-1.5">
                                <span class="text-sm">⚠️</span>
                                <span>PT Renewal Due ({{ $renewalAlerts->count() }})</span>
                            </span>
                            <span class="text-xs trainer-text-muted font-normal">&le; 2 sessions left</span>
                        </div>
                        <div class="space-y-1.5">
                            @foreach($renewalAlerts as $alertMember)
                                @php
                                    $alertPkg = $alertMember->memberPtPackages->first();
                                    $rem = $alertPkg?->remaining_sessions ?? 0;
                                    $cleanPhone = preg_replace('/[^0-9]/', '', (string)$alertMember->phone);
                                    $waMsg = urlencode("Hi {$alertMember->first_name}, you have only {$rem} PT session(s) left in your package. Please connect with the front desk to renew your package so we keep your training streak uninterrupted!");
                                @endphp
                                <div class="p-2.5 rounded-[10px] trainer-bg-surface border border-amber-500/20  flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <h4 class="font-semibold text-xs trainer-text-fg truncate">{{ $alertMember->full_name }}</h4>
                                        <span class="text-xs text-amber-500 font-semibold block">
                                            {{ $rem == 0 ? 'Exhausted (0 sessions left)' : "{$rem} session(s) remaining" }}
                                        </span>
                                    </div>
                                    @if(!empty($cleanPhone))
                                        <a href="https://wa.me/{{ $cleanPhone }}?text={{ $waMsg }}" 
                                           target="_blank"
                                           class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 trainer-text-fg font-semibold text-xs flex items-center gap-1  transition-all shrink-0">
                                            <span>Remind</span>
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- 3. Pending Confirmation Alert Card (If any awaiting member scan) -->
                @if($pendingSessions->isNotEmpty())
                    <div class="p-3.5 rounded-[10px] bg-amber-500/10 border border-amber-500/30 space-y-2.5">
                        <div class="flex items-center justify-between text-xs font-semibold trainer-text-accent">
                            <span class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                                <span>Awaiting Member Scan ({{ $pendingSessions->count() }})</span>
                            </span>
                            <span class="text-xs trainer-text-muted">Auto-expires in 30m</span>
                        </div>

                        <div class="space-y-2">
                            @foreach($pendingSessions as $pending)
                                <div class="p-3 rounded-[10px] trainer-bg-surface border border-amber-500/20  flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <h4 class="font-semibold trainer-text-fg text-xs truncate">{{ $pending->member?->full_name }}</h4>
                                            <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-amber-500/15 trainer-text-accent">Pending</span>
                                        </div>
                                        <p class="text-xs trainer-text-muted truncate mt-0.5">
                                            {{ $pending->memberPtPackage?->package_name }} &bull; {{ $pending->duration_minutes }}m &bull; Logged {{ $pending->created_at?->diffForHumans() }}
                                        </p>
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button type="button" 
                                                @click="showExistingQr({{ $pending->id }}, '{{ $pending->confirmation_token }}', '{{ route('pt-session.confirm', ['token' => $pending->confirmation_token]) }}', '{{ addslashes($pending->member?->full_name ?? '') }}', '{{ addslashes($pending->memberPtPackage?->package_name ?? '') }}', {{ $pending->duration_minutes }}, '{{ $pending->otp_code }}', 'PENDING')"
                                                class="px-3 py-1.5 rounded-lg trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs  transition-all flex items-center gap-1 cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                                            <span>Show QR</span>
                                        </button>
                                        <button type="button" @click="cancelSession({{ $pending->id }})" title="Cancel session" class="p-1.5 rounded-lg trainer-text-muted hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition-colors cursor-pointer">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- 4. Quick-Start 1-Tap Client Strip ("Quick Train Client") -->
                @if($assignedMembers->isNotEmpty())
                    <div class="space-y-2">
                        <div class="flex items-center justify-between text-xs font-semibold trainer-text-muted">
                            <span>Quick Train Client</span>
                            <button type="button" @click="setTab('members')" class="trainer-text-accent font-semibold hover:underline">
                                View all ({{ $assignedCount }})
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            @foreach($assignedMembers->take(4) as $m)
                                @php
                                    $pkg = $m->memberPtPackages->first();
                                    $hasRem = $pkg && $pkg->remaining_sessions > 0;
                                @endphp
                                <div class="p-3 rounded-[10px] trainer-bg-surface border trainer-border-line  flex items-center justify-between gap-2.5">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-9 h-9 rounded-lg trainer-bg-canvas trainer-text-muted font-semibold text-xs flex items-center justify-center shrink-0 border trainer-border-line">
                                            {{ $initialsOf($m->first_name, $m->last_name ?? '') }}
                                        </div>
                                        <div class="min-w-0">
                                            <h4 class="font-semibold trainer-text-fg text-xs truncate">{{ $m->full_name }}</h4>
                                            <span class="text-xs trainer-text-accent font-semibold block truncate">
                                                @if($hasRem)
                                                    {{ $pkg->remaining_sessions }} sessions left
                                                @else
                                                    No sessions left
                                                @endif
                                            </span>
                                        </div>
                                    </div>

                                    @if($hasRem)
                                        <button type="button" 
                                                @click="openLogger({{ $m->id }}, {{ $pkg->id }})" 
                                                class="px-2.5 py-1.5 rounded-lg trainer-bg-brand-15 hover:trainer-bg-brand hover:trainer-text-on-brand trainer-text-accent font-semibold text-xs border border-amber-500/20 transition-all shrink-0 cursor-pointer flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                            <span>Train</span>
                                        </button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- 5. Today's Appointment Schedule / Timeline -->
                <div class="space-y-2 pt-1">
                    <div class="flex items-center justify-between text-xs font-semibold trainer-text-muted">
                        <span>Today's Appointments &bull; {{ \Carbon\Carbon::today()->format('d M') }}</span>
                        <span class="text-xs font-normal trainer-text-muted">{{ $todaySessions->count() }} booked</span>
                    </div>

                    <div class="space-y-2">
                        @forelse($todaySessions as $session)
                            @php
                                $isDone = in_array($session->status, ['CONFIRMED', 'COMPLETED']);
                                $isScheduled = $session->status === 'SCHEDULED';
                            @endphp
                            <div class="p-3.5 rounded-[10px] trainer-bg-surface border {{ $isScheduled ? 'border-amber-500/40 bg-amber-500/5' : 'trainer-border-line' }}  flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-12 text-center shrink-0">
                                        <span class="text-xs font-semibold {{ $isScheduled ? 'text-amber-500' : 'trainer-text-muted' }} block">
                                            {{ \Carbon\Carbon::parse($session->start_time)->format('g:i') }}
                                        </span>
                                        <span class="text-xs   trainer-text-muted font-semibold block">
                                            {{ \Carbon\Carbon::parse($session->start_time)->format('A') }}
                                        </span>
                                    </div>

                                    <div class="w-px h-8 trainer-bg-raised shrink-0"></div>

                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <h4 class="font-semibold trainer-text-fg text-xs truncate">{{ $session->member?->full_name }}</h4>
                                            @if($isDone)
                                                <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">Done</span>
                                            @elseif($isScheduled)
                                                <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-sky-500/10 text-sky-600 dark:text-sky-400 border border-sky-500/20">Up Next</span>
                                            @endif
                                        </div>
                                        <p class="text-xs trainer-text-muted truncate mt-0.5">
                                            {{ $session->duration_minutes }}m &bull; {{ $session->focus_area ?? 'PT Workout' }}
                                        </p>
                                    </div>
                                </div>

                                <div class="shrink-0 text-right">
                                    @if($isScheduled)
                                        <button type="button" 
                                                @click="openLogger({{ $session->member_id }}, {{ $session->member_pt_package_id }})" 
                                                class="px-3 py-1.5 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer">
                                            Start PT
                                        </button>
                                    @else
                                        <span class="text-xs text-emerald-600 dark:text-emerald-400 font-semibold flex items-center gap-1">
                                            <span>✓</span>
                                            <span>{{ $session->completed_at?->format('g:i A') ?? 'Finished' }}</span>
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="p-6 text-center trainer-bg-surface border border-dashed trainer-border-line rounded-[10px] trainer-text-muted space-y-1.5">
                                <span class="text-lg"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                                <h4 class="text-xs font-semibold trainer-text-muted">No scheduled appointments for today</h4>
                                <p class="text-xs trainer-text-muted max-w-xs mx-auto">
                                    Tap <strong>Train</strong> on any client above or <strong>Log PT Session</strong> whenever a client arrives at the gym.
                                </p>
                            </div>
                        @endforelse
                    </div>
                </div>

            </div>

            <!-- ========================================================= -->
            <!-- SCREEN 2: MEMBERS (Clients, Progress & Detail Drawer)     -->
            <!-- ========================================================= -->
            <div x-show="tab === 'members'" x-cloak class="space-y-4">
                <div class="flex items-baseline justify-between gap-2">
                    <h1 class="text-2xl font-semibold trainer-text-fg">Members</h1>
                    <span class="text-sm trainer-text-muted">{{ $assignedCount }} assigned</span>
                </div>
                <div class="flex flex-wrap gap-2" role="group" aria-label="Member filters">
                    @foreach(['all' => 'All members', 'pt' => 'Active PT', 'renewal' => 'Renewal due'] as $filterKey => $filterLabel)
                        <button type="button" @click="memberFilter = '{{ $filterKey }}'" :aria-pressed="memberFilter === '{{ $filterKey }}'" :class="memberFilter === '{{ $filterKey }}' ? 'trainer-bg-raised trainer-text-fg' : 'trainer-text-muted'" class="min-h-11 px-3 rounded-[10px] border trainer-border-line text-sm">{{ $filterLabel }}</button>
                    @endforeach
                </div>
                
                <!-- Search & Filter Bar -->
                <div class="relative">
                    <svg class="w-4 h-4 trainer-text-muted absolute left-3.5 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" 
                           x-model="memberSearch" 
                           placeholder="Search members by name or code..." 
                           class="w-full pl-10 pr-4 py-3 rounded-[10px] trainer-bg-surface border trainer-border-line text-sm trainer-text-fg placeholder:trainer-text-muted focus:outline-none focus:trainer-border-brand transition-colors">
                </div>

                <!-- Members List -->
                <div class="space-y-2.5">
                    @forelse($assignedMembers as $member)
                        @php
                            $activePkg = $member->memberPtPackages->first();
                            $hasRemaining = $activePkg && $activePkg->remaining_sessions > 0;
                            $hasRenewalDue = $activePkg && $activePkg->remaining_sessions <= 2;
                            $used = $activePkg?->used_sessions ?? 0;
                            $total = max(1, $activePkg?->total_sessions ?? 1);
                            $pkgPct = min(100, round(($used / $total) * 100));

                            $memberPayload = $memberPayloads[$member->id] ?? [];
                            $latestWeight = $memberPayload['latest_weight'] ?? null;
                            $healthDecl = $memberPayload['health_declaration'] ?? [];
                        @endphp
                        <div x-show="(!memberSearch || {{ Js::from(mb_strtolower($member->full_name . ' ' . $member->member_code)) }}.includes(memberSearch.toLowerCase().trim())) && (memberFilter === 'all' || (memberFilter === 'pt' && @js((bool) $activePkg)) || (memberFilter === 'renewal' && @js((bool) $hasRenewalDue)))" 
                             class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3 hover:trainer-border-brand-40 transition-all cursor-pointer"
                             @click="openMemberDetail(assignedMembersList.find(m => m.id === {{ $member->id }}) || {{ Js::from($memberPayload) }})">
                            
                            <!-- Member Header Row -->
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-[10px] trainer-bg-canvas trainer-text-muted font-semibold text-xs sm:text-sm flex items-center justify-center shrink-0 border trainer-border-line">
                                        {{ $initialsOf($member->first_name, $member->last_name ?? '') }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <h3 class="font-semibold trainer-text-fg text-sm sm:text-base truncate leading-snug">{{ $member->full_name }}</h3>
                                            <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-mono trainer-bg-canvas trainer-text-muted">{{ $member->member_code }}</span>
                                            @if($hasRenewalDue)
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-amber-500/15 text-amber-500 border border-amber-500/30">Renewal Due</span>
                                            @endif
                                            @if($latestWeight)
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold trainer-bg-canvas trainer-text-muted">{{ $latestWeight }}kg</span>
                                            @endif
                                            @if(!empty($healthDecl['has_medical_conditions']))
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-rose-500/15 text-rose-400 border border-rose-500/30">
                                                    Medical Alert{{ !empty($healthDecl['flagged_count']) ? ' (' . $healthDecl['flagged_count'] . ')' : '' }}
                                                </span>
                                            @elseif(!empty($healthDecl['medical_history']))
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-amber-500/15 text-amber-400 border border-amber-500/30">Medical Note</span>
                                            @elseif(!empty($healthDecl['accepted_at']))
                                                <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">Health Clear</span>
                                            @endif
                                        </div>
                                        <p class="text-xs sm:text-[13px] trainer-text-muted mt-0.5 truncate">
                                            @if(!empty($member->phone))
                                                <span>{{ substr($member->phone, 0, 3) . ' •••• ' . substr($member->phone, -3) }}</span>
                                            @endif
                                            @if($member->branch)
                                                <span>&bull; {{ $member->branch->name }}</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <!-- Actions -->
                                <div class="flex items-center gap-2 shrink-0" @click.stop>
                                    @if($hasRemaining)
                                        <button type="button" 
                                                @click="openLogger({{ $member->id }}, {{ $activePkg->id }})" 
                                                class="min-h-11 px-3 sm:px-3.5 py-1.5 sm:py-2 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs sm:text-sm transition-all cursor-pointer flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                            <span>Log</span>
                                        </button>
                                    @endif
                                    <button type="button" @click="openMemberDetail({{ Js::from($memberPayload) }})" aria-label="Open member details" class="min-h-11 min-w-11 flex items-center justify-center trainer-text-muted hover:trainer-text-muted">
                                        <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Package Progress Bar -->
                            @if($activePkg)
                                <div class="pt-3 border-t trainer-border-line space-y-1.5">
                                    <div class="flex items-center justify-between gap-2 text-xs sm:text-sm">
                                        <span class="font-semibold trainer-text-muted truncate">{{ $activePkg->package_name }}</span>
                                        <span class="font-semibold trainer-text-accent text-xs sm:text-[13px] shrink-0">{{ $activePkg->remaining_sessions }} left</span>
                                    </div>
                                    <div class="w-full h-1.5 rounded-full trainer-bg-raised overflow-hidden">
                                        <div class="h-full rounded-full trainer-bg-brand transition-all duration-300" style="width: {{ $pkgPct }}%"></div>
                                    </div>
                                    <div class="flex items-center justify-between text-xs sm:text-xs trainer-text-muted">
                                        <span>Used: {{ $activePkg->used_sessions }}/{{ $activePkg->total_sessions }}</span>
                                        <span>Expires {{ $activePkg->end_date->format('d M Y') }}</span>
                                    </div>
                                </div>
                            @else
                                <div class="p-2.5 rounded-[10px] trainer-bg-canvas-70 text-center text-xs trainer-text-muted italic">
                                    No active PT package currently assigned.
                                </div>
                            @endif

                            @if($member->activeWorkoutPlan || $member->activeDietPlan)
                                <div class="flex items-center gap-1.5 pt-1 text-xs sm:text-xs font-medium trainer-text-muted flex-wrap">
                                    @if($member->activeWorkoutPlan)
                                        <span class="px-2.5 py-1 rounded-lg trainer-bg-raised trainer-text-muted border trainer-border-line truncate max-w-[165px] sm:max-w-[230px]">{{ $member->activeWorkoutPlan->title }}</span>
                                    @endif
                                    @if($member->activeDietPlan)
                                        <span class="px-2.5 py-1 rounded-lg trainer-bg-raised trainer-text-muted border trainer-border-line truncate max-w-[165px] sm:max-w-[230px]">{{ $member->activeDietPlan->title }}</span>
                                    @endif
                                </div>
                            @endif

                            @if(!empty($healthDecl['flagged_summary']) || !empty($healthDecl['medical_history']))
                                <div class="px-2.5 py-1.5 rounded-lg bg-rose-500/10 border border-rose-500/25 text-xs text-rose-300 flex items-center gap-1.5 truncate">
                                    <svg class="w-3.5 h-3.5 text-rose-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                                    <span class="truncate">{{ $healthDecl['flagged_summary'] ?? $healthDecl['medical_history'] }}</span>
                                </div>
                            @endif

                        </div>
                    @empty
                        <div class="p-8 text-center trainer-bg-surface border trainer-border-line rounded-[10px] trainer-text-muted space-y-2">
                            <div class="w-10 h-10 rounded-[10px] trainer-bg-canvas trainer-text-muted flex items-center justify-center mx-auto text-lg">
                                <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2m2-15a3 3 0 0 1 0 6m4 9v-2a6 6 0 0 0-4-5"/></svg>
                            </div>
                            <h4 class="text-sm font-semibold trainer-text-muted">No members assigned yet</h4>
                            <p class="text-xs sm:text-[13px] trainer-text-muted max-w-xs mx-auto">
                                Once the gym assigns members or PT packages to your coaching profile, they will appear here automatically.
                            </p>
                        </div>
                    @endforelse
                </div>

            </div>

            <!-- ========================================================= -->
            <!-- SCREEN 3: PT SESSIONS (Audit Ledger with Status Filter)   -->
            <!-- ========================================================= -->
            <div x-show="tab === 'sessions'" x-cloak class="space-y-4">
                <h1 class="text-2xl font-semibold trainer-text-fg">PT sessions</h1>
                
                <!-- Filter Pills -->
                <div class="flex items-center gap-1.5 overflow-x-auto pb-1 text-xs no-scrollbar">
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'all']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ !request('session_status') || request('session_status') === 'all' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-muted' }}">
                        All
                    </a>
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'pending']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ request('session_status') === 'pending' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-accent' }}">
                        Pending @if($pendingCount > 0)({{ $pendingCount }})@endif
                    </a>
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'confirmed']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ request('session_status') === 'confirmed' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-muted' }}">
                        Confirmed
                    </a>
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'issue_reported']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ request('session_status') === 'issue_reported' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-muted' }}">
                        Issue reported @if($issueReportedCount > 0)({{ $issueReportedCount }})@endif
                    </a>
                    <a href="{{ route('trainer.workspace', ['tab' => 'sessions', 'session_status' => 'scheduled']) }}" 
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-all shrink-0 {{ request('session_status') === 'scheduled' ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-surface border trainer-border-line trainer-text-muted' }}">
                        Scheduled
                    </a>
                </div>

                <!-- Sessions List -->
                <div class="space-y-2">
                    @forelse($allSessions as $sess)
                        <div x-data="{ openDetail: false }" class="p-3.5 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-2">
                            
                            <!-- Main Row -->
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <h4 class="font-semibold trainer-text-fg text-xs truncate">{{ $sess->member?->full_name }}</h4>
                                    <p class="text-xs trainer-text-muted mt-0.5 truncate">
                                        {{ $sess->session_date->format('d M Y') }} &bull; {{ $sess->duration_minutes }}m &bull; {{ $sess->memberPtPackage?->package_name ?? 'PT Session' }}
                                    </p>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <!-- Status Badges -->
                                    @if($sess->status === 'PENDING')
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-500/10 trainer-text-accent border border-amber-500/20">
                                            Pending
                                        </span>
                                    @elseif(in_array($sess->status, ['CONFIRMED', 'COMPLETED']))
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                                            Confirmed
                                        </span>
                                    @elseif($sess->status === 'ISSUE_REPORTED')
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20">
                                            Issue reported
                                        </span>
                                    @elseif($sess->status === 'SCHEDULED')
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-sky-500/10 text-sky-600 dark:text-sky-400 border border-sky-500/20">
                                            Scheduled
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold trainer-bg-canvas trainer-text-muted">
                                            {{ $sess->status }}
                                        </span>
                                    @endif

                                    <!-- Quick Show QR on Pending -->
                                    @if($sess->status === 'PENDING')
                                        <button type="button" 
                                                @click="showExistingQr({{ $sess->id }}, '{{ $sess->confirmation_token }}', '{{ route('pt-session.confirm', ['token' => $sess->confirmation_token]) }}', '{{ addslashes($sess->member?->full_name ?? '') }}', '{{ addslashes($sess->memberPtPackage?->package_name ?? '') }}', {{ $sess->duration_minutes }}, '{{ $sess->otp_code }}', 'PENDING')"
                                                class="px-2.5 py-1 rounded-lg trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer">
                                            Show QR
                                        </button>
                                    @elseif($sess->status === 'SCHEDULED')
                                        <button type="button" 
                                                @click="openLogger({{ $sess->member_id }}, {{ $sess->member_pt_package_id }})"
                                                class="px-2.5 py-1 rounded-lg trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer">
                                            Start PT
                                        </button>
                                        <button type="button" 
                                                @click="cancelScheduledSession({{ $sess->id }})"
                                                title="Cancel Scheduled Slot"
                                                class="p-1 rounded-lg trainer-text-muted hover:text-rose-400 hover:bg-rose-500/10 transition-colors cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    @endif

                                    <!-- Toggle Details Button -->
                                    <button type="button" @click="openDetail = !openDetail" class="p-1 trainer-text-muted hover:trainer-text-muted dark:hover:trainer-text-muted">
                                        <svg class="w-4 h-4 transition-transform duration-150" :class="{ 'rotate-180': openDetail }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Expandable Audit Trail -->
                            <div x-show="openDetail" x-cloak class="pt-2 border-t trainer-border-line text-xs trainer-text-muted space-y-1">
                                <div class="flex items-center justify-between">
                                    <span>Session Time:</span>
                                    <span class="font-medium trainer-text-muted">{{ \Carbon\Carbon::parse($sess->start_time)->format('g:i A') }}</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span>Logged By:</span>
                                    <span class="font-medium trainer-text-muted">{{ $sess->loggedByUser?->name ?? 'Trainer' }} &bull; {{ $sess->created_at?->format('d M, g:i A') }}</span>
                                </div>
                                @if($sess->confirmed_at)
                                    <div class="flex items-center justify-between">
                                        <span>Confirmed At:</span>
                                        <span class="font-medium text-emerald-600 dark:text-emerald-400">{{ $sess->confirmed_at->format('d M, g:i A') }}</span>
                                    </div>
                                @endif
                                @if($sess->focus_area)
                                    <div class="flex items-center justify-between">
                                        <span>Focus Area:</span>
                                        <span class="font-medium trainer-text-muted">{{ $sess->focus_area }}</span>
                                    </div>
                                @endif
                                @if($sess->rating)
                                    <div class="flex items-center justify-between">
                                        <span>Client Rating:</span>
                                        <span class="font-semibold text-amber-500 flex items-center gap-1">
                                            <span>{{ str_repeat('★', $sess->rating) }}{{ str_repeat('☆', 5 - $sess->rating) }}</span>
                                            <span class="text-xs">({{ $sess->rating }}/5)</span>
                                        </span>
                                    </div>
                                @endif
                                @if($sess->member_feedback)
                                    <div class="flex items-center justify-between">
                                        <span>Client Feedback:</span>
                                        <span class="px-2 py-0.5 rounded-md bg-amber-500/10 text-amber-500 font-semibold text-xs">{{ $sess->member_feedback }}</span>
                                    </div>
                                @endif
                                @if($sess->issue_notes)
                                    <div class="p-2 rounded-lg bg-rose-500/10 border border-rose-500/20 text-rose-500 text-xs mt-1">
                                        <strong>Member Issue Note:</strong> {{ $sess->issue_notes }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-8 text-center trainer-bg-surface border trainer-border-line rounded-[10px] trainer-text-muted">
                            No PT sessions found matching this filter.
                        </div>
                    @endforelse

                    @if($allSessions->hasPages())
                        <div class="pt-2">
                            {{ $allSessions->links() }}
                        </div>
                    @endif
                </div>

            </div>

            <!-- ========================================================= -->
            <!-- SCREEN 4: PROFILE (Account, Security & Sign Out)          -->
            <!-- ========================================================= -->
            <div x-show="tab === 'profile'" x-cloak class="space-y-4">
                <h1 class="text-2xl font-semibold tracking-tight trainer-text-fg">Profile</h1>
                @if($user->role === 'trainer' && $user->hasFeature('diet_nutrition'))<a href="{{ route('custom-diets.index') }}" class="block p-4 rounded-lg border trainer-border-line trainer-bg-surface trainer-text-fg text-sm font-semibold">Custom Diet Plans →</a>@endif
                @if($user->role === 'trainer')
                    <a href="{{ route('trainer.schedule-requests.index') }}" class="flex items-center justify-between gap-3 p-4 rounded-lg border trainer-border-line trainer-bg-surface trainer-text-fg">
                        <div><span class="text-sm font-semibold">Leave &amp; weekly offs</span><p class="text-xs trainer-text-muted mt-1">Submit requests and track approvals</p></div><span class="trainer-text-accent text-sm">Open →</span>
                    </a>
                    @if($user->canReviewStaffScheduleRequests())
                    <a href="{{ route('app.schedule-requests.index') }}" class="flex items-center justify-between gap-3 p-4 rounded-lg border trainer-border-line trainer-bg-surface trainer-text-fg"><div><span class="text-sm font-semibold">Manage staff requests</span><p class="text-xs trainer-text-muted mt-1">Approve or reject requests in your assigned branches</p></div><span class="trainer-text-accent text-sm">Open →</span></a>
                    @endif
                @endif
                
                <!-- Trainer Identity Card -->
                <div class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3">
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-[10px] trainer-bg-brand trainer-text-on-brand font-semibold text-base flex items-center justify-center shrink-0  ">
                            {{ $initialsOf($trainer?->full_name ?? $user->name) }}
                        </div>
                        <div class="min-w-0">
                            <h2 class="text-sm font-semibold trainer-text-fg truncate">{{ $trainer?->full_name ?? $user->name }}</h2>
                            <p class="text-xs trainer-text-muted">{{ $trainer?->branch?->name ?? 'Main Branch' }} &bull; {{ $trainer?->specialization ?? 'Personal Trainer' }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-2 border-t trainer-border-line text-xs">
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-center">
                            <span class="text-xs trainer-text-muted  font-semibold block">Completed</span>
                            <span class="text-base font-semibold trainer-text-fg block mt-0.5">{{ $completedTotalCount }}</span>
                        </div>
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-center">
                            <span class="text-xs trainer-text-muted  font-semibold block">Clients</span>
                            <span class="text-base font-semibold trainer-text-accent block mt-0.5">{{ $assignedCount }}</span>
                        </div>
                    </div>
                </div>

                <!-- Monthly Coaching Performance Card (#4) -->
                @php
                    $monthDelta = $thisMonthCompletedCount - $lastMonthCompletedCount;
                @endphp
                <div class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-semibold trainer-text-fg  ">Monthly Coaching Performance</h3>
                            <p class="text-xs trainer-text-muted mt-0.5">{{ now()->format('F Y') }} summary</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg trainer-bg-brand-15 trainer-text-accent border trainer-border-brand-30 text-xs font-semibold shrink-0">
                            {{ $totalRatingsCount ? '★ ' . number_format($averageRating, 1) . ' (' . $totalRatingsCount . ')' : 'Not rated yet' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                            <span class="text-xs trainer-text-muted  font-semibold block">This Month</span>
                            <span class="text-lg font-semibold text-emerald-400 block mt-0.5">{{ $thisMonthCompletedCount }}</span>
                            <span class="text-xs font-semibold block mt-0.5 {{ $monthDelta >= 0 ? 'text-emerald-400/90' : 'text-amber-400' }}">
                                {{ $monthDelta >= 0 ? '+' . $monthDelta : $monthDelta }} vs last mo ({{ $lastMonthCompletedCount }})
                            </span>
                        </div>
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                            <span class="text-xs trainer-text-muted  font-semibold block">Month Hours</span>
                            <span class="text-lg font-semibold trainer-text-accent block mt-0.5">{{ number_format($thisMonthHours, 1) }}h</span>
                            <span class="text-xs trainer-text-muted block mt-0.5">Logged coaching</span>
                        </div>
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                            <span class="text-xs trainer-text-muted  font-semibold block">All-Time Hours</span>
                            <span class="text-lg font-semibold trainer-text-fg block mt-0.5">{{ number_format($totalCoachingHours, 1) }}h</span>
                            <span class="text-xs trainer-text-muted block mt-0.5">{{ $completedTotalCount }} sessions total</span>
                        </div>
                        <div class="p-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                            <span class="text-xs trainer-text-muted  font-semibold block">Saved Plans</span>
                            <span class="text-lg font-semibold text-violet-300 block mt-0.5" x-text="(workoutTemplates.length + dietTemplates.length)"></span>
                            <span class="text-xs trainer-text-muted block mt-0.5">Reusable templates</span>
                        </div>
                    </div>
                </div>

                <!-- Recent Client Feedback & Ratings (#4) -->
                <div class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-semibold trainer-text-fg  ">Recent Client Feedback</h3>
                        <span class="text-xs trainer-text-muted">Latest {{ $recentFeedbackSessions->count() }} reviews</span>
                    </div>

                    @if($recentFeedbackSessions->isNotEmpty())
                        <div class="space-y-2">
                            @foreach($recentFeedbackSessions as $fb)
                                <div class="p-3 rounded-[10px] trainer-bg-canvas border trainer-border-line space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <div class="w-7 h-7 rounded-lg trainer-bg-brand-15 trainer-text-accent font-semibold text-xs flex items-center justify-center shrink-0">
                                                {{ $initialsOf($fb->member?->first_name ?? 'M', $fb->member?->last_name ?? '') }}
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-xs font-semibold trainer-text-fg truncate">{{ $fb->member?->full_name ?? 'Client' }}</p>
                                                <p class="text-xs trainer-text-muted truncate">{{ $fb->session_date?->format('d M Y') }}{{ $fb->focus_area ? ' • ' . $fb->focus_area : '' }}</p>
                                            </div>
                                        </div>
                                        @if($fb->rating)
                                            <span class="px-2 py-0.5 rounded-md trainer-bg-brand-15 trainer-text-accent border trainer-border-brand-30 text-xs font-semibold shrink-0">
                                                ★ {{ $fb->rating }}/5
                                            </span>
                                        @endif
                                    </div>
                                    @if(! empty($fb->member_feedback))
                                        <p class="text-xs trainer-text-muted italic leading-relaxed pl-9">&ldquo;{{ $fb->member_feedback }}&rdquo;</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="p-4 rounded-[10px] trainer-bg-canvas border border-dashed trainer-border-line text-center">
                            <p class="text-xs trainer-text-muted">No client ratings or feedback submitted yet.</p>
                            <p class="text-xs trainer-text-muted mt-0.5">Ratings appear here automatically once members confirm &amp; rate their PT sessions.</p>
                        </div>
                    @endif
                </div>

                <!-- Change Password Form -->
                <div class="p-4 rounded-[10px] trainer-bg-surface border trainer-border-line  space-y-3">
                    <h3 class="text-xs font-semibold trainer-text-fg">Change Password</h3>

                    <form action="{{ route('trainer.profile.update-password') }}" method="POST" class="space-y-2.5">
                        @csrf
                        <div>
                            <label class="block text-xs font-medium trainer-text-muted mb-1">Current Password</label>
                            <input type="password" name="current_password" required class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium trainer-text-muted mb-1">New Password</label>
                                <input type="password" name="password" required minlength="6" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-medium trainer-text-muted mb-1">Confirm</label>
                                <input type="password" name="password_confirmation" required minlength="6" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            </div>
                        </div>
                        <button type="submit" class="min-h-11 w-full py-2.5 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer">
                            Update password
                        </button>
                    </form>
                </div>

                <!-- Sign Out -->
                <div>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="min-h-11 w-full py-3 rounded-[10px] text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-500/10 font-semibold text-xs border border-rose-500/20 transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            <span>Sign out</span>
                        </button>
                    </form>
                </div>

            </div>

        </div>

        <!-- ========================================================= -->
        <!-- MEMBER DETAIL SHEET (Slide-Up Drawer)                     -->
        <!-- ========================================================= -->
        <div x-show="showMemberSheet" role="dialog" aria-modal="true" aria-label="Member details" @click.self="showMemberSheet = false" class="fixed inset-0 z-[100000] overflow-y-auto bg-black/60 flex items-end sm:items-center justify-center p-0 sm:p-4" x-cloak>
            <div @click.stop class="trainer-bg-surface border trainer-border-line rounded-t-3xl sm:rounded-[10px] max-w-md w-full max-h-[88vh] overflow-y-auto p-4 sm:p-5 pb-24 sm:pb-5  space-y-4">
                
                <!-- Drawer Top Handle on Mobile -->
                <div class="w-10 h-1 trainer-bg-raised rounded-full mx-auto sm:hidden"></div>

                <!-- Header -->
                <div class="flex items-center justify-between border-b trainer-border-line pb-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-11 h-11 rounded-[10px] trainer-bg-canvas trainer-text-muted font-semibold text-sm flex items-center justify-center shrink-0">
                            <span x-text="selectedMember?.initials"></span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base sm:text-lg font-semibold trainer-text-fg truncate" x-text="selectedMember?.name"></h3>
                            <p class="text-xs sm:text-[13px] trainer-text-muted truncate" x-text="selectedMember?.code + (selectedMember?.phone ? ' • ' + selectedMember?.phone : '')"></p>
                        </div>
                    </div>
                    <button type="button" @click="showMemberSheet = false" class="p-1.5 rounded-lg trainer-text-muted hover:trainer-text-muted shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Active Package Breakdown -->
                <div class="space-y-2">
                    <span class="text-xs sm:text-[13px] font-semibold trainer-text-muted  ">Active PT Package</span>
                    <template x-if="selectedMember?.active_packages?.length > 0">
                        <div class="p-3.5 rounded-[10px] trainer-bg-canvas border trainer-border-line space-y-2.5">
                            <div class="flex items-center justify-between gap-2 text-xs sm:text-sm">
                                <span class="font-semibold trainer-text-fg truncate" x-text="selectedMember?.active_packages[0]?.name"></span>
                                <span class="font-semibold trainer-text-accent shrink-0" x-text="selectedMember?.active_packages[0]?.remaining + ' sessions left'"></span>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-xs trainer-text-muted">
                                <span x-text="'Used: ' + selectedMember?.active_packages[0]?.used + ' of ' + selectedMember?.active_packages[0]?.total"></span>
                                <span x-text="'Expires: ' + selectedMember?.active_packages[0]?.end_date"></span>
                            </div>
                        </div>
                    </template>
                    <template x-if="!selectedMember?.active_packages?.length">
                        <p class="text-xs sm:text-sm trainer-text-muted italic">No active PT package.</p>
                    </template>
                </div>

                <!-- Health Declaration (PAR-Q) & Medical History -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <span class="text-xs font-semibold trainer-text-muted  ">Health Declaration (PAR-Q)</span>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <template x-if="selectedMember?.health_declaration?.has_medical_conditions">
                                <span class="px-2 py-0.5 rounded text-xs font-semibold bg-rose-500/15 text-rose-400 border border-rose-500/30">
                                    Medical Conditions Flagged
                                </span>
                            </template>
                            <template x-if="!selectedMember?.health_declaration?.has_medical_conditions && selectedMember?.health_declaration?.accepted_at">
                                <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                                    Medically Clear
                                </span>
                            </template>
                            <template x-if="!selectedMember?.health_declaration?.has_medical_conditions && !selectedMember?.health_declaration?.accepted_at && selectedMember?.health_declaration?.medical_history">
                                <span class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-500/15 text-amber-400 border border-amber-500/30">
                                    Medical Note Recorded
                                </span>
                            </template>
                            <template x-if="selectedMember?.health_declaration?.answers?.length > 0">
                                <button type="button"
                                        @click="showAllHealthAnswers = !showAllHealthAnswers"
                                        class="px-2.5 py-1 rounded-lg trainer-bg-raised hover:trainer-bg-raised trainer-text-muted text-xs font-semibold transition-all cursor-pointer">
                                    <span x-text="showAllHealthAnswers ? 'Hide Full PAR-Q' : 'View All (' + selectedMember.health_declaration.answers.length + ')'"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <div class="p-3.5 rounded-[10px] trainer-bg-canvas border space-y-2.5"
                         :class="selectedMember?.health_declaration?.has_medical_conditions ? 'border-rose-500/35' : 'trainer-border-line'">
                        <template x-if="selectedMember?.health_declaration?.accepted_at || selectedMember?.health_declaration?.signed_at">
                            <div class="flex items-center justify-between gap-2 text-xs trainer-text-muted flex-wrap">
                                <span x-text="selectedMember.health_declaration.accepted_at ? 'PAR-Q submitted ' + selectedMember.health_declaration.accepted_at : 'Agreement created'"></span>
                                <template x-if="selectedMember?.health_declaration?.signed_at">
                                    <span class="text-emerald-400 font-medium" x-text="'Signed ' + selectedMember.health_declaration.signed_at"></span>
                                </template>
                            </div>
                        </template>

                        <!-- Profile Medical History Note (set on member profile) -->
                        <template x-if="selectedMember?.health_declaration?.medical_history">
                            <div class="p-2.5 rounded-lg bg-amber-500/10 border border-amber-500/25 text-xs text-amber-200 space-y-0.5">
                                <span class="text-[10px] font-semibold   text-amber-400 block">Profile Medical History</span>
                                <p x-text="selectedMember.health_declaration.medical_history"></p>
                            </div>
                        </template>

                        <!-- Admin / Medical Review Notes -->
                        <template x-if="selectedMember?.health_declaration?.medical_review_notes">
                            <div class="p-2.5 rounded-lg bg-sky-500/10 border border-sky-500/25 text-xs text-sky-200 space-y-0.5">
                                <span class="text-[10px] font-semibold   text-sky-400 block">Medical Review Notes</span>
                                <p x-text="selectedMember.health_declaration.medical_review_notes"></p>
                            </div>
                        </template>

                        <!-- Always surface YES disclosures immediately; full questionnaire expands on click -->
                        <template x-if="selectedMember?.health_declaration?.answers?.length > 0">
                            <div class="space-y-2">
                                <template x-for="item in (showAllHealthAnswers ? selectedMember.health_declaration.answers : selectedMember.health_declaration.answers.filter(a => a.is_yes))" :key="item.id">
                                    <div class="p-2.5 rounded-lg border text-xs space-y-1.5"
                                         :class="item.is_yes ? 'bg-rose-500/10 border-rose-500/30' : 'trainer-bg-surface trainer-border-line'">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <span class="text-[10px] font-semibold   block"
                                                      :class="item.is_yes ? 'text-rose-400' : 'trainer-text-muted'"
                                                      x-text="item.category"></span>
                                                <p class="font-medium trainer-text-muted leading-snug mt-0.5" x-text="item.question"></p>
                                            </div>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold  shrink-0"
                                                  :class="item.is_yes ? 'bg-rose-600 trainer-text-fg' : 'trainer-bg-raised trainer-text-muted'"
                                                  x-text="item.answer"></span>
                                        </div>
                                        <template x-if="item.is_yes && item.explanation">
                                            <div class="p-2 rounded trainer-bg-canvas-80 border border-rose-500/20 text-xs text-rose-200">
                                                <span class="font-semibold text-rose-400">Details:</span>
                                                <span x-text="item.explanation"></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <template x-if="!selectedMember?.health_declaration?.answers?.length && !selectedMember?.health_declaration?.medical_history && !selectedMember?.health_declaration?.medical_review_notes">
                            <p class="text-xs trainer-text-muted italic">No health declaration submitted by this member yet.</p>
                        </template>
                    </div>
                </div>

                <!-- Body Measurements & Weight Tracker Card -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="text-xs font-semibold trainer-text-muted   truncate">Weight &amp; Measurements</span>
                            <template x-if="selectedMember?.measurements?.length > 0">
                                <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-amber-500/15 text-amber-500 font-mono shrink-0" x-text="selectedMember.measurements.length + ' logs'"></span>
                            </template>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0 ml-auto">
                            <template x-if="selectedMember?.measurements?.length > 0">
                                <button type="button" 
                                        @click="showMeasHistory = !showMeasHistory" 
                                        class="px-2.5 py-1 rounded-lg trainer-bg-raised hover:trainer-bg-raised trainer-text-muted text-xs font-semibold transition-all cursor-pointer">
                                    <span x-text="showMeasHistory ? 'Hide History' : 'View History'"></span>
                                </button>
                            </template>
                            <button type="button" 
                                    @click="openMeasurementModal(selectedMember)" 
                                    class="px-2.5 py-1 rounded-lg trainer-bg-brand-15 hover:trainer-bg-brand hover:trainer-text-on-brand trainer-text-accent border border-amber-500/20 text-xs font-semibold transition-all cursor-pointer flex items-center gap-1">
                                <span>Log Stats</span>
                            </button>
                        </div>
                    </div>

                    <div class="p-3.5 rounded-[10px] trainer-bg-canvas border trainer-border-line space-y-2.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="trainer-text-muted">Current Weight:</span>
                            <div class="flex items-center gap-2">
                                <span class="font-semibold trainer-text-fg" x-text="selectedMember?.latest_weight ? selectedMember.latest_weight + ' kg' : 'Not recorded'"></span>
                                <template x-if="selectedMember?.measurements?.[0]?.date">
                                    <span class="text-xs trainer-text-muted font-mono" x-text="'(' + selectedMember.measurements[0].date + ')'"></span>
                                </template>
                            </div>
                        </div>

                        <template x-if="selectedMember?.measurements?.length > 0">
                            <div class="space-y-2">
                                <div class="grid grid-cols-3 sm:grid-cols-6 gap-1.5 pt-1 border-t trainer-border-line text-center">
                                    <div class="p-1.5 rounded-lg trainer-bg-surface border trainer-border-line">
                                        <span class="text-[8px] trainer-text-muted block font-semibold ">Waist</span>
                                        <span class="text-xs font-semibold trainer-text-muted block truncate" x-text="selectedMember?.measurements[0]?.waist ? selectedMember.measurements[0].waist + ' in' : '--'"></span>
                                    </div>
                                    <div class="p-1.5 rounded-lg trainer-bg-surface border trainer-border-line">
                                        <span class="text-[8px] trainer-text-muted block font-semibold ">Chest</span>
                                        <span class="text-xs font-semibold trainer-text-muted block truncate" x-text="selectedMember?.measurements[0]?.chest ? selectedMember.measurements[0].chest + ' in' : '--'"></span>
                                    </div>
                                    <div class="p-1.5 rounded-lg trainer-bg-surface border trainer-border-line">
                                        <span class="text-[8px] trainer-text-muted block font-semibold ">Arms</span>
                                        <span class="text-xs font-semibold trainer-text-muted block truncate" x-text="(selectedMember?.measurements[0]?.bicep || selectedMember?.measurements[0]?.bicep_left) ? (selectedMember.measurements[0].bicep || selectedMember.measurements[0].bicep_left) + ' in' : '--'"></span>
                                    </div>
                                    <div class="p-1.5 rounded-lg trainer-bg-surface border trainer-border-line">
                                        <span class="text-[8px] trainer-text-accent block font-semibold ">B.M.I.</span>
                                        <span class="text-xs font-semibold trainer-text-muted block truncate" x-text="selectedMember?.measurements[0]?.bmi || '--'"></span>
                                    </div>
                                    <div class="p-1.5 rounded-lg trainer-bg-surface border trainer-border-line">
                                        <span class="text-[8px] trainer-text-accent block font-semibold ">Body Fat</span>
                                        <span class="text-xs font-semibold trainer-text-muted block truncate" x-text="selectedMember?.measurements[0]?.body_fat ? selectedMember.measurements[0].body_fat + '%' : '--'"></span>
                                    </div>
                                    <div class="p-1.5 rounded-lg trainer-bg-surface border trainer-border-line">
                                        <span class="text-[8px] trainer-text-muted block font-semibold ">Thighs</span>
                                        <span class="text-xs font-semibold trainer-text-muted block truncate" x-text="(selectedMember?.measurements[0]?.thighs || selectedMember?.measurements[0]?.thigh_left) ? (selectedMember.measurements[0].thighs || selectedMember.measurements[0].thigh_left) + ' in' : '--'"></span>
                                    </div>
                                </div>

                                <template x-if="selectedMember?.measurements[0]?.notes">
                                    <div class="p-2 rounded-lg bg-amber-500/5 border border-amber-500/20 text-xs text-amber-500 dark:text-amber-400/90 leading-relaxed">
                                        <span class="font-semibold">Latest Note:</span> <span x-text="selectedMember.measurements[0].notes"></span>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <template x-if="!selectedMember?.measurements?.length">
                            <p class="text-xs trainer-text-muted italic">No measurements recorded yet. Tap '+ Log Stats' above.</p>
                        </template>

                        <!-- Expandable Date-Wise Measurement History -->
                        <template x-if="showMeasHistory && selectedMember?.measurements?.length > 0">
                            <div class="pt-3 border-t trainer-border-line-70 dark:trainer-border-line space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-semibold   trainer-text-muted flex items-center gap-1.5">
                                        <span>Measurement history</span>
                                        <span class="px-1.5 py-0.2 rounded text-xs trainer-bg-raised-70 dark:trainer-bg-raised font-semibold" x-text="selectedMember.measurements.length + ' logs'"></span>
                                    </span>
                                    <span class="text-xs trainer-text-muted">Chronological • Newest First</span>
                                </div>

                                <div class="max-h-[500px] overflow-y-auto space-y-3 pr-1">
                                    <template x-for="(m, mIdx) in selectedMember.measurements" :key="m.id || m.date + mIdx">
                                        <div class="p-3.5 sm:p-4 rounded-[10px] trainer-bg-raised dark:trainer-bg-raised border trainer-border-line  space-y-3">
                                            <!-- Entry Header Bar (Responsive: pins delete button top-right, chips wrap naturally) -->
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="flex items-center gap-1.5 flex-wrap min-w-0">
                                                    <span class="px-2 py-0.5 rounded-lg text-xs font-mono font-semibold bg-amber-500/10 text-amber-500 border border-amber-500/25 flex items-center gap-1 shrink-0">
                                                        <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg></span>
                                                        <span x-text="m.date"></span>
                                                    </span>
                                                    <template x-if="m.weight">
                                                        <span class="px-2 py-0.5 rounded-lg text-xs font-semibold trainer-bg-canvas-90 trainer-text-fg border trainer-border-line-60 dark:trainer-border-line-60 flex items-center gap-1 shrink-0">
                                                            <span>⚖️</span>
                                                            <span x-text="m.weight + ' kg'"></span>
                                                        </span>
                                                    </template>
                                                    <template x-if="m.bmi">
                                                        <span class="px-1.5 py-0.5 rounded-md text-xs font-semibold bg-amber-500/10 text-amber-400 border border-amber-500/20 shrink-0" x-text="'BMI ' + m.bmi"></span>
                                                    </template>
                                                    <template x-if="m.body_fat">
                                                        <span class="px-1.5 py-0.5 rounded-md text-xs font-semibold bg-sky-500/10 text-sky-400 border border-sky-500/20 shrink-0" x-text="m.body_fat + '% Fat'"></span>
                                                    </template>
                                                    <template x-if="m.logged_by">
                                                        <span class="text-xs trainer-text-muted hidden sm:inline" x-text="'By ' + m.logged_by"></span>
                                                    </template>
                                                </div>
                                                <button type="button" 
                                                        @click="deleteMeasurement(m.id)" 
                                                        class="p-1 rounded-lg text-rose-400 hover:bg-rose-500/10 hover:text-rose-300 border border-transparent hover:border-rose-500/20 transition-all cursor-pointer text-xs shrink-0 self-start" 
                                                        title="Delete this check-in">
                                                    <svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7"/></svg>
                                                </button>
                                            </div>

                                            <!-- Body Metrics Grid (Organized cleanly in structured mini-tiles) -->
                                            <div class="grid grid-cols-3 sm:grid-cols-4 gap-1.5 text-center">
                                                <template x-if="m.height">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Height</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.height + ' cm'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.waist">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Waist</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.waist + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.chest">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Chest</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.chest + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.bicep || m.bicep_left">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Arms</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="(m.bicep || m.bicep_left) + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.forearm">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Forearm</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.forearm + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.wrist">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Wrist</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.wrist + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.upper_abdomen">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Upper Abd.</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.upper_abdomen + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.lower_abdomen">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Lower Abd.</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.lower_abdomen + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.hips">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Hips</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.hips + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.thighs || m.thigh_left">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Thighs</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="(m.thighs || m.thigh_left) + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.shoulders">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Shoulders</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.shoulders + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.calves">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Calves</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.calves + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.neck">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Neck</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.neck + ' in'"></span>
                                                    </div>
                                                </template>
                                                <template x-if="m.ankle">
                                                    <div class="p-2 rounded-[10px] trainer-bg-canvas-90 border trainer-border-line">
                                                        <span class="text-[8px] font-semibold   trainer-text-muted block">Ankle</span>
                                                        <span class="text-xs font-semibold trainer-text-muted dark:trainer-text-muted block mt-0.5" x-text="m.ankle + ' in'"></span>
                                                    </div>
                                                </template>
                                            </div>

                                            <!-- BCA Report Chips -->
                                            <template x-if="m.visceral_fat || m.resting_metabolism || m.body_age">
                                                <div class="flex items-center gap-1.5 flex-wrap pt-1 border-t trainer-border-line">
                                                    <span class="text-[10px]  font-semibold  text-amber-400">BCA:</span>
                                                    <template x-if="m.visceral_fat">
                                                        <span class="px-2 py-0.5 rounded bg-amber-500/10 border border-amber-500/20 text-[11px] font-semibold trainer-text-muted" x-text="'V.F. ' + m.visceral_fat"></span>
                                                    </template>
                                                    <template x-if="m.resting_metabolism">
                                                        <span class="px-2 py-0.5 rounded bg-amber-500/10 border border-amber-500/20 text-[11px] font-semibold trainer-text-muted" x-text="'R.M. ' + m.resting_metabolism + ' kcal'"></span>
                                                    </template>
                                                    <template x-if="m.body_age">
                                                        <span class="px-2 py-0.5 rounded bg-amber-500/10 border border-amber-500/20 text-[11px] font-semibold trainer-text-muted" x-text="'Body Age ' + m.body_age + ' yrs'"></span>
                                                    </template>
                                                </div>
                                            </template>

                                            <!-- Custom Metrics Tags -->
                                            <template x-if="m.custom_metrics?.length > 0">
                                                <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                                                    <template x-for="cm in m.custom_metrics" :key="cm.name">
                                                        <span class="px-2 py-0.5 rounded-lg text-xs font-semibold bg-amber-500/10 text-amber-400 border border-amber-500/20" x-text="cm.name + ': ' + cm.value"></span>
                                                    </template>
                                                </div>
                                            </template>

                                            <!-- Coach Observation Note -->
                                            <template x-if="m.notes">
                                                <div class="p-2.5 rounded-[10px] trainer-bg-canvas-70 border trainer-border-line text-xs trainer-text-muted dark:trainer-text-muted italic flex items-start gap-2">
                                                    <span class="text-xs shrink-0"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11a8 8 0 0 1-8 8H5l2-4a8 8 0 1 1 14-4z"/></svg></span>
                                                    <span x-text="'&ldquo;' + m.notes + '&rdquo;'"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Workout & Nutrition Plans Card -->
                <div class="space-y-2">
                    <span class="text-xs sm:text-[13px] font-semibold trainer-text-muted  ">Workout &amp; Diet Coaching</span>
                    <div class="space-y-2.5">
                        <!-- Workout Plan -->
                        <div class="p-3.5 rounded-[10px] trainer-bg-canvas border trainer-border-line space-y-2.5">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-xs sm:text-xs text-sky-400 font-semibold block  ">Workout Plan</span>
                                        <template x-if="selectedMember?.active_workout?.exercises_count">
                                            <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-sky-500/15 text-sky-400" x-text="selectedMember.active_workout.exercises_count + ' Exercises'"></span>
                                        </template>
                                    </div>
                                    <h4 class="text-sm sm:text-[15px] font-semibold trainer-text-fg truncate mt-0.5" x-text="selectedMember?.active_workout?.title || 'None assigned yet'"></h4>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
                                    <template x-if="selectedMember?.active_workout?.exercises?.length > 0">
                                        <button type="button" 
                                                @click="showWorkoutDetails = !showWorkoutDetails" 
                                                class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg trainer-bg-raised hover:trainer-bg-raised trainer-text-muted text-xs sm:text-xs font-semibold transition-all cursor-pointer">
                                            <span x-text="showWorkoutDetails ? 'Hide' : 'View'"></span>
                                        </button>
                                    </template>
                                    <button type="button" 
                                            @click="openWorkoutAssignModal()" 
                                            class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg bg-sky-500/10 hover:bg-sky-500 hover:trainer-text-fg text-sky-400 border border-sky-500/20 text-xs sm:text-xs font-semibold transition-all cursor-pointer">
                                        <span x-text="selectedMember?.active_workout ? 'Change' : 'Assign'"></span>
                                    </button>
                                    <template x-if="selectedMember?.active_workout">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <button type="button" 
                                                    @click.stop="openCloneModal('workout')" 
                                                    class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg bg-violet-500/10 hover:bg-violet-500 hover:trainer-text-fg text-violet-300 border border-violet-500/25 text-xs sm:text-xs font-semibold transition-all cursor-pointer" title="Clone to another client">
                                                Clone
                                            </button>
                                            <button type="button" 
                                                    @click.stop="savePlanAsTemplate('workout')" 
                                                    :disabled="templateSubmitting"
                                                    class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg trainer-bg-brand-10 hover:trainer-bg-brand hover:trainer-text-on-brand trainer-text-accent border trainer-border-brand-30 text-xs sm:text-xs font-semibold transition-all cursor-pointer disabled:opacity-50" title="Save as reusable template">
                                                Save Template
                                            </button>
                                            <button type="button" 
                                                    @click.stop="removeWorkoutPlan()" 
                                                    :disabled="planSubmitting"
                                                    class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500 hover:trainer-text-fg text-rose-400 border border-rose-500/20 text-xs sm:text-xs font-semibold transition-all cursor-pointer" title="Remove Workout Routine">
                                                Remove
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- Expandable Routine Details -->
                            <template x-if="showWorkoutDetails && selectedMember?.active_workout?.exercises?.length > 0">
                                <div class="pt-2 border-t trainer-border-line space-y-1.5">
                                    <template x-for="ex in selectedMember.active_workout.exercises" :key="ex.name + ex.day">
                                        <div class="p-2.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs sm:text-[13px] flex items-center justify-between gap-2">
                                            <div class="min-w-0">
                                                <span class="text-xs sm:text-xs text-sky-400 font-semibold block" x-text="workoutWeekday(ex.day)"></span>
                                                <span class="font-semibold trainer-text-muted truncate block text-xs sm:text-[13px]" x-text="ex.name"></span>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <span class="font-mono text-xs sm:text-xs trainer-text-muted font-semibold block" x-text="(ex.tracking_type === 'time' ? ex.sets + ' rounds / ' + ex.duration_seconds + ' sec' : ex.sets + ' sets / ' + ex.reps)"></span>
                                                <span class="text-xs sm:text-xs trainer-text-muted block" x-text="ex.rest ? ex.rest + 's rest' : ''"></span>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <!-- Diet Plan -->
                        <div class="p-3.5 rounded-[10px] trainer-bg-canvas border trainer-border-line space-y-2.5">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-xs sm:text-xs text-emerald-400 font-semibold block  ">Diet / Nutrition Plan</span>
                                        <template x-if="selectedMember?.active_diet?.calories">
                                            <span class="px-1.5 py-0.5 rounded text-xs sm:text-xs font-semibold bg-emerald-500/15 text-emerald-400" x-text="selectedMember.active_diet.calories + ' kcal • ' + selectedMember.active_diet.protein + 'g P'"></span>
                                        </template>
                                    </div>
                                    <h4 class="text-sm sm:text-[15px] font-semibold trainer-text-fg truncate mt-0.5" x-text="selectedMember?.active_diet?.title || 'None assigned yet'"></h4>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
                                    <template x-if="selectedMember?.active_diet?.meals?.length > 0">
                                        <button type="button" 
                                                @click="showDietDetails = !showDietDetails" 
                                                class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg trainer-bg-raised hover:trainer-bg-raised trainer-text-muted text-xs sm:text-xs font-semibold transition-all cursor-pointer">
                                            <span x-text="showDietDetails ? 'Hide' : 'View'"></span>
                                        </button>
                                    </template>
                                    <button type="button" 
                                            @click="openDietAssignModal()" 
                                            class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg bg-emerald-500/10 hover:bg-emerald-500 hover:trainer-text-fg text-emerald-400 border border-emerald-500/20 text-xs sm:text-xs font-semibold transition-all cursor-pointer">
                                        <span x-text="selectedMember?.active_diet ? 'Change' : 'Assign'"></span>
                                    </button>
                                    <template x-if="selectedMember?.active_diet">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <button type="button" 
                                                    @click.stop="openCloneModal('diet')" 
                                                    class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg bg-violet-500/10 hover:bg-violet-500 hover:trainer-text-fg text-violet-300 border border-violet-500/25 text-xs sm:text-xs font-semibold transition-all cursor-pointer" title="Clone to another client">
                                                Clone
                                            </button>
                                            <button type="button" 
                                                    @click.stop="savePlanAsTemplate('diet')" 
                                                    :disabled="templateSubmitting"
                                                    class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg trainer-bg-brand-10 hover:trainer-bg-brand hover:trainer-text-on-brand trainer-text-accent border trainer-border-brand-30 text-xs sm:text-xs font-semibold transition-all cursor-pointer disabled:opacity-50" title="Save as reusable template">
                                                Save Template
                                            </button>
                                            <button type="button" 
                                                    @click.stop="removeDietPlan()" 
                                                    :disabled="planSubmitting"
                                                    class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500 hover:trainer-text-fg text-rose-400 border border-rose-500/20 text-xs sm:text-xs font-semibold transition-all cursor-pointer" title="Remove Diet Plan">
                                                Remove
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- Expandable Meals Details -->
                            <template x-if="showDietDetails && selectedMember?.active_diet?.meals?.length > 0">
                                <div class="pt-2 border-t trainer-border-line space-y-2">
                                    <template x-for="(ml, mIdx) in selectedMember.active_diet.meals" :key="mIdx + (ml.name || '')">
                                        <div class="p-2.5 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs space-y-1.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span class="text-xs font-semibold   px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-400" x-text="ml.type ? ml.type.replace('_', ' ') : 'MEAL'"></span>
                                                    <span class="text-xs trainer-text-muted font-mono" x-text="ml.time"></span>
                                                    <span class="font-semibold trainer-text-fg" x-text="ml.name"></span>
                                                </div>
                                                <template x-if="ml.calories">
                                                    <span class="font-semibold text-xs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 shrink-0" x-text="ml.calories + ' kcal'"></span>
                                                </template>
                                            </div>
                                            <!-- Macros Pills -->
                                            <div class="flex items-center gap-1 flex-wrap text-xs font-semibold">
                                                <template x-if="ml.protein">
                                                    <span class="px-1.5 py-0.5 rounded bg-blue-500/10 text-blue-400" x-text="ml.protein + 'g Protein'"></span>
                                                </template>
                                                <template x-if="ml.carbs">
                                                    <span class="px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400" x-text="ml.carbs + 'g Carbs'"></span>
                                                </template>
                                                <template x-if="ml.fat">
                                                    <span class="px-1.5 py-0.5 rounded bg-rose-500/10 text-rose-400" x-text="ml.fat + 'g Fat'"></span>
                                                </template>
                                            </div>
                                            <!-- Foods List -->
                                            <div class="p-2 rounded-lg trainer-bg-canvas-60 border trainer-border-line text-xs trainer-text-muted whitespace-pre-line leading-relaxed" x-text="ml.description"></div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Recent Sessions Timeline -->
                <div class="space-y-2">
                    <span class="text-xs font-semibold trainer-text-muted  ">Recent Workout History</span>
                    <template x-if="selectedMember?.recent_sessions?.length > 0">
                        <div class="space-y-1.5">
                            <template x-for="s in selectedMember.recent_sessions" :key="s.date + s.duration">
                                <div class="flex items-center justify-between text-xs p-2.5 rounded-lg trainer-bg-canvas border trainer-border-line">
                                    <div>
                                        <span class="font-medium trainer-text-muted block" x-text="s.focus + ' (' + s.duration + 'm)'"></span>
                                        <span class="text-xs trainer-text-muted" x-text="s.date"></span>
                                    </div>
                                    <span class="text-xs font-semibold px-2 py-0.5 rounded" :class="s.status === 'CONFIRMED' || s.status === 'COMPLETED' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-amber-500/10 text-amber-600'" x-text="s.status"></span>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="!selectedMember?.recent_sessions?.length">
                        <p class="text-xs trainer-text-muted italic">No workout history logged yet.</p>
                    </template>
                </div>

                <!-- Primary Actions -->
                <div class="pt-2 grid grid-cols-2 gap-2.5">
                    <button type="button" 
                            @click="openLogger(selectedMember?.id, selectedMember?.active_packages?.[0]?.id)"
                            class="min-h-11 py-3.5 px-3 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer ">
                        <svg class="w-4 h-4 trainer-text-fg shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        <span class="truncate">Log Session</span>
                    </button>
                    <button type="button" 
                            @click="openScheduleModal(selectedMember?.id, selectedMember?.active_packages?.[0]?.id)"
                            class="min-h-11 py-3.5 px-3 rounded-[10px] trainer-bg-canvas hover:trainer-bg-raised border trainer-border-brand-40 trainer-text-accent font-semibold text-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                        <span><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg></span>
                        <span class="truncate">Book Slot</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- SCHEDULE UPCOMING PT SESSION MODAL (Slot Booking)         -->
        <!-- ========================================================= -->
        <div x-show="showScheduleModal" role="dialog" aria-modal="true" aria-label="Schedule PT session" @click.self="showScheduleModal = false" class="fixed inset-0 z-[100000] overflow-y-auto bg-black/75 flex items-end sm:items-center justify-center p-0 sm:p-4" x-cloak>
            <div @click.stop class="trainer-bg-surface border trainer-border-line trainer-text-fg rounded-t-3xl sm:rounded-[10px] max-w-md w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 pb-28 sm:pb-6  space-y-4">
                
                <div class="w-10 h-1 trainer-bg-raised rounded-full mx-auto sm:hidden"></div>

                <div class="flex items-center justify-between border-b trainer-border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold trainer-text-fg">Book PT session</h3>
                        <p class="text-xs trainer-text-muted mt-0.5">Reserve a coaching slot on client &amp; trainer calendar</p>
                    </div>
                    <button type="button" @click="showScheduleModal = false" class="p-1 rounded-lg trainer-text-muted hover:trainer-text-fg cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <template x-if="scheduleError">
                    <div class="p-2.5 rounded-[10px] bg-rose-500/10 border border-rose-500/20 text-rose-400 text-xs flex items-center gap-1.5">
                        <span>⚠️</span>
                        <span x-text="scheduleError"></span>
                    </div>
                </template>

                <div class="space-y-4">
                    <!-- Client Selector -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">
                            Assigned Member <span class="text-rose-500">*</span>
                        </label>
                        <select x-model="scheduleForm.member_id" @change="onScheduleMemberSelect()" class="w-full px-3 py-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            <option value="">Select assigned client</option>
                            @foreach($assignedMembers as $m)
                                @php
                                    $pkg = $m->memberPtPackages->first();
                                    $rem = $pkg ? $pkg->remaining_sessions : 0;
                                @endphp
                                <option value="{{ $m->id }}">
                                    {{ $m->full_name }} @if($rem > 0)({{ $rem }} sessions left)@else(No active sessions)@endif
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Package Selector -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">
                            Active PT Package <span class="text-rose-500">*</span>
                        </label>
                        <select x-model="scheduleForm.member_pt_package_id" class="w-full px-3 py-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            <option value="">Select package</option>
                            @foreach($eligiblePackages as $pkg)
                                <option value="{{ $pkg->id }}">
                                    {{ $pkg->package_name }} &bull; {{ $pkg->remaining_sessions }} left ({{ $pkg->member?->full_name }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Date & Quick Date Chips -->
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-xs font-semibold trainer-text-muted mb-1">Date <span class="text-rose-500">*</span></label>
                            <input type="date" x-model="scheduleForm.session_date" min="{{ now()->toDateString() }}" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold trainer-text-muted mb-1">Start Time <span class="text-rose-500">*</span></label>
                            <input type="time" x-model="scheduleForm.start_time" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                        </div>
                    </div>

                    <!-- Quick Date & Time Chips -->
                    <div class="space-y-1.5">
                        <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar text-xs">
                            <button type="button" @click="scheduleForm.session_date = '{{ now()->toDateString() }}'" :class="scheduleForm.session_date === '{{ now()->toDateString() }}' ? 'trainer-bg-brand-20 trainer-text-accent trainer-border-brand-40' : 'trainer-bg-canvas trainer-text-muted trainer-border-line'" class="px-2.5 py-1 rounded-lg border font-semibold shrink-0 cursor-pointer">Today</button>
                            <button type="button" @click="scheduleForm.session_date = '{{ now()->addDay()->toDateString() }}'" :class="scheduleForm.session_date === '{{ now()->addDay()->toDateString() }}' ? 'trainer-bg-brand-20 trainer-text-accent trainer-border-brand-40' : 'trainer-bg-canvas trainer-text-muted trainer-border-line'" class="px-2.5 py-1 rounded-lg border font-semibold shrink-0 cursor-pointer">Tomorrow</button>
                            <button type="button" @click="scheduleForm.session_date = '{{ now()->addDays(2)->toDateString() }}'" :class="scheduleForm.session_date === '{{ now()->addDays(2)->toDateString() }}' ? 'trainer-bg-brand-20 trainer-text-accent trainer-border-brand-40' : 'trainer-bg-canvas trainer-text-muted trainer-border-line'" class="px-2.5 py-1 rounded-lg border font-semibold shrink-0 cursor-pointer">+2 Days</button>
                        </div>
                        <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar text-xs">
                            <template x-for="slot in ['07:00', '08:00', '09:00', '17:00', '18:00', '19:00']" :key="slot">
                                <button type="button" @click="scheduleForm.start_time = slot" :class="scheduleForm.start_time === slot ? 'trainer-bg-brand-20 trainer-text-accent trainer-border-brand-40' : 'trainer-bg-canvas trainer-text-muted trainer-border-line'" class="px-2.5 py-1 rounded-lg border font-mono shrink-0 cursor-pointer" x-text="slot"></button>
                            </template>
                        </div>
                    </div>

                    <!-- Duration -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">Duration</label>
                        <div class="grid grid-cols-4 gap-2 text-xs">
                            <template x-for="d in [30, 45, 60, 90]" :key="d">
                                <button type="button" @click="scheduleForm.duration_minutes = d" :class="scheduleForm.duration_minutes == d ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-canvas trainer-text-muted border trainer-border-line'" class="py-2 rounded-[10px] transition-all cursor-pointer" x-text="d + 'm'"></button>
                            </template>
                        </div>
                    </div>

                    <!-- Workout Focus -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">Workout Focus</label>
                        <input type="text" x-model="scheduleForm.focus_area" placeholder="e.g. Strength Training, Upper Body" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none mb-1.5">
                        <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-1">
                            <template x-for="tag in focusTags" :key="tag">
                                <button type="button" @click="scheduleForm.focus_area = tag" class="px-2.5 py-1 rounded-lg trainer-bg-canvas border trainer-border-line text-xs trainer-text-muted hover:trainer-border-brand-60 shrink-0 cursor-pointer" x-text="tag"></button>
                            </template>
                        </div>
                    </div>

                    <!-- Submit -->
                    <div class="pt-1">
                        <button type="button" 
                                @click="submitScheduleSession()" 
                                :disabled="scheduleSubmitting"
                                class="min-h-11 w-full py-3.5 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all flex items-center justify-center gap-2 cursor-pointer   disabled:opacity-50">
                            <span x-text="scheduleSubmitting ? 'Booking Slot...' : 'Confirm & Book PT Slot'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- TWO-SCREEN PT SESSION LOGGER (Compact Sheet & QR View)    -->
        <!-- ========================================================= -->
        <div x-show="showLoggerModal" role="dialog" aria-modal="true" aria-label="PT session verification" @click.self="showLoggerModal = false; stopPolling()" class="fixed inset-0 z-[100000] overflow-y-auto bg-black/70 flex items-end sm:items-center justify-center p-0 sm:p-4" x-cloak>
            <div @click.stop class="trainer-bg-surface border trainer-border-line trainer-text-fg rounded-t-3xl sm:rounded-[10px] max-w-md w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 pb-28 sm:pb-6  space-y-4">
                
                <!-- Drag handle on mobile -->
                <div class="w-10 h-1 trainer-bg-raised rounded-full mx-auto sm:hidden"></div>

                <!-- Modal Top Bar -->
                <div class="flex items-center justify-between border-b trainer-border-line pb-3">
                    <h3 class="text-sm font-semibold trainer-text-fg" x-text="loggerStep === 'form' ? 'Log PT session' : 'Waiting for member confirmation'"></h3>
                    <button type="button" @click="showLoggerModal = false; stopPolling()" class="p-1 rounded-lg trainer-text-muted hover:trainer-text-muted dark:hover:trainer-text-muted cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Error Alert in Modal -->
                <template x-if="loggerError">
                    <div class="p-2.5 rounded-[10px] bg-rose-500/10 border border-rose-500/20 text-rose-600 dark:text-rose-400 text-xs flex items-center gap-1.5">
                        <span>⚠️</span>
                        <span x-text="loggerError"></span>
                    </div>
                </template>

                <!-- ===================================================== -->
                <!-- SCREEN 1: COMPACT LOGGING FORM                        -->
                <!-- ===================================================== -->
                <div x-show="loggerStep === 'form'" class="space-y-4">
                    
                    <!-- Member Selector -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">
                            Assigned Member <span class="text-rose-500">*</span>
                        </label>
                        <select x-model="loggerForm.member_id" @change="onMemberSelect()" class="w-full px-3 py-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            <option value="">Select assigned client</option>
                            @foreach($assignedMembers as $m)
                                @php
                                    $pkg = $m->memberPtPackages->first();
                                    $rem = $pkg ? $pkg->remaining_sessions : 0;
                                @endphp
                                <option value="{{ $m->id }}">
                                    {{ $m->full_name }} @if($rem > 0)({{ $rem }} sessions left)@else(General Member)@endif
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Package Selector -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">
                            Active PT Package <span class="text-rose-500">*</span>
                        </label>
                        <select x-model="loggerForm.member_pt_package_id" class="w-full px-3 py-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            <option value="">Select package</option>
                            @foreach($eligiblePackages as $pkg)
                                <option value="{{ $pkg->id }}">
                                    {{ $pkg->package_name }} &bull; {{ $pkg->remaining_sessions }} left ({{ $pkg->member?->full_name }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Duration Selector -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">
                            Duration
                        </label>
                        <div class="grid grid-cols-4 gap-2 text-xs">
                            <button type="button" @click="loggerForm.duration_minutes = 30" :class="loggerForm.duration_minutes == 30 ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-canvas trainer-text-muted border trainer-border-line'" class="py-2 rounded-[10px] transition-all cursor-pointer">30m</button>
                            <button type="button" @click="loggerForm.duration_minutes = 45" :class="loggerForm.duration_minutes == 45 ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-canvas trainer-text-muted border trainer-border-line'" class="py-2 rounded-[10px] transition-all cursor-pointer">45m</button>
                            <button type="button" @click="loggerForm.duration_minutes = 60" :class="loggerForm.duration_minutes == 60 ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-canvas trainer-text-muted border trainer-border-line'" class="py-2 rounded-[10px] transition-all cursor-pointer">60m</button>
                            <button type="button" @click="loggerForm.duration_minutes = 90" :class="loggerForm.duration_minutes == 90 ? 'trainer-bg-brand trainer-text-on-brand font-semibold' : 'trainer-bg-canvas trainer-text-muted border trainer-border-line'" class="py-2 rounded-[10px] transition-all cursor-pointer">90m</button>
                        </div>
                    </div>

                    <!-- Focus Area with Quick Chips -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">
                            Workout Focus
                        </label>
                        <input type="text" x-model="loggerForm.focus_area" placeholder="e.g. Strength Training, Core, Leg Day" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none mb-1.5">
                        
                        <!-- Quick Suggestion Chips -->
                        <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 no-scrollbar">
                            <template x-for="tag in focusTags" :key="tag">
                                <button type="button" 
                                        @click="loggerForm.focus_area = tag" 
                                        :class="loggerForm.focus_area === tag ? 'trainer-bg-brand-20 trainer-text-accent trainer-border-brand-40' : 'trainer-bg-canvas trainer-text-muted trainer-border-line'" 
                                        class="px-2 py-1 rounded-lg text-xs font-medium border transition-colors shrink-0 cursor-pointer" 
                                        x-text="tag">
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Primary Action: Save & show QR -->
                    <div class="pt-2">
                        <button type="button" 
                                @click="submitLogger()" 
                                :disabled="loggerSubmitting || !loggerForm.member_id || !loggerForm.member_pt_package_id" 
                                class="min-h-11 w-full py-3.5 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand  trainer-text-on-brand font-semibold text-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50  ">
                            <template x-if="loggerSubmitting">
                                <svg class="w-4 h-4 animate-spin trainer-text-fg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            </template>
                            <span>Save &amp; show QR code</span>
                        </button>
                    </div>
                </div>

                <!-- ===================================================== -->
                <!-- SCREEN 2: LARGE HIGH-CONTRAST QR & LIVE CONFIRMATION  -->
                <!-- ===================================================== -->
                <div x-show="loggerStep === 'qr'" class="space-y-4 text-center">
                    
                    <!-- Member & Session Summary -->
                    <div class="space-y-0.5">
                        <h2 class="text-base font-semibold trainer-text-fg" x-text="loggerSession.memberName"></h2>
                        <p class="text-xs trainer-text-muted">
                            <span x-text="loggerSession.packageName"></span> &bull; 
                            <span x-text="loggerSession.duration + ' mins'"></span>
                        </p>
                    </div>

                    <!-- RESULT A: CONFIRMED -->
                    <template x-if="loggerSession.status === 'CONFIRMED' || loggerSession.status === 'COMPLETED'">
                        <div class="p-5 rounded-[10px] bg-emerald-500/10 border border-emerald-500/30 space-y-3">
                            <div class="w-12 h-12 rounded-full bg-emerald-500 trainer-text-fg flex items-center justify-center mx-auto text-xl font-semibold">
                                ✓
                            </div>
                            <div>
                                <h3 class="text-sm font-semibold text-emerald-600 dark:text-emerald-400">Session confirmed!</h3>
                                <p class="text-xs trainer-text-muted dark:trainer-text-muted mt-0.5">
                                    1 session deducted from member's balance.
                                </p>
                            </div>
                            <button type="button" @click="showLoggerModal = false; window.location.reload()" class="min-h-11 w-full py-2.5 rounded-[10px] bg-emerald-600 hover:bg-emerald-500 trainer-text-fg font-semibold text-xs transition-all cursor-pointer">
                                Done
                            </button>
                        </div>
                    </template>

                    <!-- RESULT B: ISSUE REPORTED -->
                    <template x-if="loggerSession.status === 'ISSUE_REPORTED'">
                        <div class="p-5 rounded-[10px] bg-rose-500/10 border border-rose-500/30 space-y-3">
                            <div class="w-12 h-12 rounded-full bg-rose-500 trainer-text-fg flex items-center justify-center mx-auto text-xl font-semibold">
                                ⚠️
                            </div>
                            <div>
                                <h3 class="text-sm font-semibold text-rose-600 dark:text-rose-400">Issue reported</h3>
                                <p class="text-xs trainer-text-muted dark:trainer-text-muted mt-0.5">
                                    The session has been sent to the manager for review. No sessions deducted.
                                </p>
                            </div>
                            <button type="button" @click="showLoggerModal = false; window.location.reload()" class="min-h-11 w-full py-2.5 rounded-[10px] trainer-bg-raised trainer-text-fg font-semibold text-xs transition-all cursor-pointer">
                                Done
                            </button>
                        </div>
                    </template>

                    <p x-show="loggerError" x-text="loggerError" role="alert" class="text-xs text-rose-400"></p>
                    <template x-if="loggerSession.status === 'CANCELLED' || loggerSession.status === 'EXPIRED'">
                        <div class="space-y-3">
                            <h3 class="font-semibold trainer-text-fg" x-text="loggerSession.status === 'EXPIRED' ? 'QR expired' : 'Session cancelled'"></h3>
                            <button x-show="loggerSession.status === 'EXPIRED'" type="button" @click="refreshQr()" :disabled="loggerSubmitting" class="min-h-11 w-full rounded-lg trainer-bg-brand trainer-text-on-brand font-semibold">Generate new QR</button>
                            <button type="button" @click="showLoggerModal = false; stopPolling()" class="min-h-11 w-full rounded-lg border trainer-border-line trainer-text-fg">Close</button>
                        </div>
                    </template>
                    <!-- WAITING STATE: LARGE BLACK-ON-WHITE QR -->
                    <template x-if="loggerSession.status === 'PENDING'">
                        <div class="space-y-3">
                            <!-- High Contrast QR Code -->
                            <div class="inline-block p-3 rounded-[10px] bg-white border-2 border-slate-900 ">
                                <img :src="'https://quickchart.io/qr?size=240&margin=2&text=' + encodeURIComponent(loggerSession.confirmUrl)"
                                     x-on:error="$event.target.src = 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=4&data=' + encodeURIComponent(loggerSession.confirmUrl)" 
                                     alt="PT Session QR" 
                                     class="w-52 h-52 sm:w-60 sm:h-60 mx-auto object-contain">
                                
                                <div class="mt-2 pt-2 border-t border-slate-100 text-center">
                                    <span class="text-xs text-slate-500 uppercase tracking-widest font-semibold">Session PIN</span>
                                    <div class="text-base font-mono font-semibold text-slate-900 tracking-widest mt-0.5" x-text="loggerSession.otpCode"></div>
                                </div>
                            </div>

                            <!-- Explanatory note -->
                            <div class="space-y-1">
                                <div class="flex items-center justify-center gap-1.5 text-xs font-semibold trainer-text-accent">
                                    <span class="w-2 h-2 rounded-full trainer-bg-brand "></span>
                                    <span>Waiting for member confirmation...</span>
                                </div>
                                <p class="text-xs trainer-text-muted max-w-xs mx-auto">
                                    Ask member to scan this QR code or enter the 6-digit Session PIN in their Member App.
                                </p>
                            </div>

                            <!-- Secondary Actions -->
                            <div class="flex items-center justify-center gap-2 pt-1 text-xs">
                                <button type="button" @click="refreshQr()" :disabled="loggerSubmitting" class="px-3 py-1.5 rounded-lg trainer-bg-canvas hover:trainer-bg-raised hover:trainer-text-fg trainer-text-muted font-medium transition-all border trainer-border-line cursor-pointer">
                                    Refresh QR
                                </button>
                                <button type="button" @click="copyLink()" class="px-3 py-1.5 rounded-lg trainer-bg-canvas hover:trainer-bg-raised hover:trainer-text-fg trainer-text-muted font-medium transition-all border trainer-border-line cursor-pointer">
                                    Copy Link
                                </button>
                                <button type="button" @click="cancelSession(loggerSession.id)" class="px-3 py-1.5 rounded-lg text-rose-400 hover:bg-rose-500/10 font-medium transition-all cursor-pointer">
                                    Cancel
                                </button>
                            </div>
                        </div>
                    </template>

                </div>

            </div>
        </div>

        <!-- ========================================================= -->
        <!-- MODAL 1: QUICK MEASUREMENTS LOGGING                       -->
        <!-- ========================================================= -->
        <div x-show="showMeasurementModal" role="dialog" aria-modal="true" aria-label="Body measurements" @click.self="showMeasurementModal = false" class="fixed inset-0 z-[100000] overflow-y-auto bg-black/70 flex items-end sm:items-center justify-center p-0 sm:p-4" x-cloak>
            <div @click.stop class="trainer-bg-surface border trainer-border-line trainer-text-fg rounded-t-3xl sm:rounded-[10px] max-w-lg w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 pb-28 sm:pb-6  space-y-4">
                <!-- Mobile drag bar -->
                <div class="w-10 h-1 trainer-bg-raised rounded-full mx-auto sm:hidden"></div>

                <div class="flex items-center justify-between border-b trainer-border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold trainer-text-fg flex items-center gap-1.5">
                            <span>Log Body Measurements</span>
                        </h3>
                        <p class="text-xs trainer-text-muted" x-text="'For ' + selectedMember?.name"></p>
                    </div>
                    <button type="button" @click="showMeasurementModal = false" class="p-1 rounded-lg trainer-text-muted hover:trainer-text-muted dark:hover:trainer-text-muted cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form @submit.prevent="submitMeasurement()" class="space-y-4">
                    
                    <!-- Date Picker (Select Date for measurement) -->
                    <div class="p-2.5 rounded-[10px] trainer-bg-brand-10 border trainer-border-brand-25 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <span class="text-base"><svg aria-hidden="true" class="w-5 h-5 inline-block shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg></span>
                            <label class="text-xs font-semibold trainer-text-muted">Measurement Date *</label>
                        </div>
                        <input type="date" required x-model="measurementForm.date" class="px-3 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg font-mono font-semibold focus:outline-none focus:trainer-border-brand">
                    </div>

                    <!-- Section 1: Body Measurements -->
                    <div class="p-3 rounded-[10px] trainer-bg-canvas-70 border trainer-border-line space-y-2.5">
                        <div class="flex items-center justify-between pb-1.5 border-b trainer-border-line">
                            <span class="text-xs font-semibold   trainer-text-fg">Section 1 &bull; Body Measurements</span>
                            <span class="text-[11px] trainer-text-muted">kg / cm / in</span>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Weight (kg) *</label>
                                <input type="number" step="0.1" required x-model="measurementForm.weight" placeholder="e.g. 73.3" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Height (cm)</label>
                                <input type="number" step="0.1" x-model="measurementForm.height" placeholder="e.g. 168" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Neck (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.neck" placeholder="e.g. 15.5" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Shoulder (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.shoulders" placeholder="e.g. 44" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Normal Chest (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.chest" placeholder="e.g. 39" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Upper Arm / Bicep (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.bicep" placeholder="e.g. 14.5" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Forearm (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.forearm" placeholder="e.g. 11" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Wrist (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.wrist" placeholder="e.g. 6.5" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Upper Abdomen (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.upper_abdomen" placeholder="e.g. 31" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Waist (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.waist" placeholder="e.g. 32" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Lower Abdomen (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.lower_abdomen" placeholder="e.g. 34" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Hips (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.hips" placeholder="e.g. 38" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Thigh (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.thighs" placeholder="e.g. 23" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Calf (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.calves" placeholder="e.g. 15" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Ankle (in)</label>
                                <input type="number" step="0.1" x-model="measurementForm.ankle" placeholder="e.g. 8.5" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: BCA & BMI Report -->
                    <div class="p-3 rounded-[10px] trainer-bg-brand-5 border trainer-border-brand-25 space-y-2.5">
                        <div class="flex items-center justify-between pb-1.5 border-b trainer-border-brand-20">
                            <span class="text-xs font-semibold   trainer-text-accent">Section 2 &bull; BCA &amp; BMI Report</span>
                            <span x-show="trainerCalculatedBmi && !measurementForm.bmi" class="text-[11px] font-semibold trainer-text-accent" x-cloak>
                                Auto BMI: <span x-text="trainerCalculatedBmi"></span>
                            </span>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">B.M.I.</label>
                                <input type="number" step="0.1" x-model="measurementForm.bmi" :placeholder="trainerCalculatedBmi || 'e.g. 30.3'" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">B.F. (%)</label>
                                <input type="number" step="0.1" x-model="measurementForm.body_fat" placeholder="e.g. 38.6" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">V.F.</label>
                                <input type="number" step="0.1" x-model="measurementForm.visceral_fat" placeholder="e.g. 12.5" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">R.M. (kcal)</label>
                                <input type="number" step="1" x-model="measurementForm.resting_metabolism" placeholder="e.g. 1454" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                            <div class="col-span-2 sm:col-span-1">
                                <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Body Age</label>
                                <input type="number" step="1" x-model="measurementForm.body_age" placeholder="e.g. 61" class="w-full px-2.5 py-1.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                            </div>
                        </div>
                    </div>

                    <!-- Dynamic Custom Metrics (+ Add Custom Metric) -->
                    <div class="p-2.5 rounded-[10px] trainer-bg-canvas-70 border trainer-border-line space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold   trainer-text-muted">Custom Metrics / Parameters</span>
                            <button type="button" 
                                    @click="addCustomMetric()" 
                                    class="px-2 py-0.5 rounded-lg trainer-bg-brand-15 hover:trainer-bg-brand hover:trainer-text-on-brand trainer-text-accent text-xs font-semibold transition-all flex items-center gap-1 cursor-pointer">
                                <span>Add Custom Metric</span>
                            </button>
                        </div>

                        <template x-for="(cm, cIdx) in measurementForm.custom_metrics" :key="cIdx">
                            <div class="flex items-center gap-2">
                                <input type="text" x-model="cm.name" placeholder="Metric Name (e.g. Forearms)" class="flex-1 px-2.5 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                                <input type="text" x-model="cm.value" placeholder="Value (e.g. 12 in)" class="w-28 px-2.5 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand">
                                <button type="button" @click="removeCustomMetric(cIdx)" class="p-1 rounded text-rose-400 hover:bg-rose-500/10 cursor-pointer">✕</button>
                            </div>
                        </template>
                        <template x-if="measurementForm.custom_metrics.length === 0">
                            <p class="text-xs trainer-text-muted italic">Optional: Tap '+ Add Custom Metric' to track any extra parameter (e.g. Forearms, BMI).</p>
                        </template>
                    </div>

                    <!-- Coach Notes -->
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">Coach Notes &amp; Observations</label>
                        <textarea x-model="measurementForm.notes" rows="2" placeholder="e.g. Looking leaner, waist down 0.5 in, muscle definition improving" class="w-full px-3 py-2 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:trainer-border-brand resize-none"></textarea>
                    </div>

                    <div class="pt-2">
                        <button type="submit" :disabled="measurementSubmitting" class="min-h-11 w-full py-3.5 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer flex items-center justify-center gap-2  disabled:opacity-50">
                            <span x-text="measurementSubmitting ? 'Saving Stats...' : 'Save Measurements for ' + (measurementForm.date || 'Today')"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- MODAL 2: ASSIGN WORKOUT OR DIET PLAN                      -->
        <!-- ========================================================= -->
        <div x-show="showAssignModal" role="dialog" aria-modal="true" aria-label="Assign plan" @click.self="showAssignModal = false" class="fixed inset-0 z-[100000] overflow-y-auto bg-black/70 flex items-end sm:items-center justify-center p-0 sm:p-4" x-cloak>
            <div @click.stop class="trainer-bg-surface border trainer-border-line trainer-text-fg rounded-t-3xl sm:rounded-[10px] max-w-md w-full max-h-[90vh] overflow-y-auto p-5 sm:p-6 pb-28 sm:pb-6  space-y-4">
                <!-- Mobile drag bar -->
                <div class="w-10 h-1 trainer-bg-raised rounded-full mx-auto sm:hidden"></div>

                <div class="flex items-center justify-between border-b trainer-border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold trainer-text-fg" x-text="assignType === 'workout' ? 'Assign Workout Plan' : 'Assign Diet Plan'"></h3>
                        <p class="text-xs trainer-text-muted" x-text="'For ' + selectedMember?.name"></p>
                    </div>
                    <button type="button" @click="showAssignModal = false" class="p-1 rounded-lg trainer-text-muted hover:trainer-text-muted dark:hover:trainer-text-muted cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Type Switcher -->
                <div class="grid grid-cols-2 gap-1.5 p-1 rounded-[10px] trainer-bg-canvas text-xs font-semibold">
                    <button type="button" @click="assignType = 'workout'" :class="assignType === 'workout' ? 'trainer-bg-surface text-sky-500 ' : 'trainer-text-muted'" class="py-1.5 rounded-lg transition-all">Workout Plan</button>
                    <button type="button" @click="assignType = 'diet'" :class="assignType === 'diet' ? 'trainer-bg-surface text-emerald-500 ' : 'trainer-text-muted'" class="py-1.5 rounded-lg transition-all">Diet Plan</button>
                </div>

                <!-- WORKOUT FORM -->
                <template x-if="assignType === 'workout'">
                    <form @submit.prevent="submitAssignWorkout()" class="space-y-4">
                        <!-- Presets Selector -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-semibold trainer-text-muted">Choose Split or Start Custom</label>
                            <div class="grid grid-cols-2 gap-1.5">
                                <template x-for="p in workoutPresets" :key="p.id">
                                    <button type="button" 
                                            @click="selectWorkoutPreset(p.id)"
                                            class="p-2 rounded-[10px] border text-left transition-all"
                                            :class="workoutBuilder.preset_id === p.id ? 'bg-sky-500/10 border-sky-500 text-sky-400' : 'trainer-bg-canvas trainer-border-line trainer-text-muted hover:trainer-border-line'">
                                        <span class="font-semibold text-xs block truncate" x-text="p.title"></span>
                                        <span class="text-xs trainer-text-muted block mt-0.5" x-text="p.badge"></span>
                                    </button>
                                </template>
                                <button type="button" 
                                        @click="selectWorkoutPreset('custom')"
                                        class="p-2 rounded-[10px] border text-left transition-all"
                                        :class="workoutBuilder.preset_id === 'custom' ? 'bg-sky-500/10 border-sky-500 text-sky-400' : 'trainer-bg-canvas trainer-border-line trainer-text-muted hover:trainer-border-line'">
                                    <span class="font-semibold text-xs block truncate">✏️ Custom Routine</span>
                                    <span class="text-xs trainer-text-muted block mt-0.5">Start blank</span>
                                </button>
                            </div>
                        </div>

                        <!-- Saved Custom Workout Templates -->
                        <template x-if="workoutTemplates.length > 0">
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold trainer-text-accent">My Saved Workout Templates (<span x-text="workoutTemplates.length"></span>)</label>
                                <div class="grid grid-cols-2 gap-1.5 max-h-28 overflow-y-auto pr-0.5">
                                    <template x-for="tpl in workoutTemplates" :key="'wtpl-' + tpl.id">
                                        <button type="button"
                                                @click="loadWorkoutTemplate(tpl.id)"
                                                class="p-2 rounded-[10px] border text-left transition-all cursor-pointer"
                                                :class="workoutBuilder.preset_id === ('tpl_' + tpl.id) ? 'trainer-bg-brand-15 trainer-border-brand trainer-text-accent' : 'trainer-bg-canvas trainer-border-line trainer-text-muted hover:trainer-border-brand-50'">
                                            <span class="font-semibold text-xs block truncate" x-text="tpl.title"></span>
                                            <span class="text-xs trainer-text-muted block mt-0.5" x-text="(tpl.exercises?.length || 0) + ' exercises • ' + (tpl.level || 'custom')"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <!-- Plan Title & Goal -->
                        <div class="space-y-2 p-3 rounded-[10px] trainer-bg-canvas-70 border trainer-border-line">
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-1">Plan Title *</label>
                                <input type="text" x-model="workoutBuilder.title" required placeholder="e.g. 4-Day Push/Pull/Legs Split" class="w-full px-3 py-2 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-sky-500">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-xs font-semibold trainer-text-muted mb-1">Goal Focus</label>
                                    <select x-model="workoutBuilder.goal" class="w-full px-2.5 py-2 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-sky-500">
                                        <option value="muscle_gain">Muscle Gain</option>
                                        <option value="weight_loss">Weight / Fat Loss</option>
                                        <option value="endurance">Endurance</option>
                                        <option value="general_fitness">General Fitness</option>
                                        <option value="flexibility">Flexibility</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold trainer-text-muted mb-1">Level</label>
                                    <select x-model="workoutBuilder.level" class="w-full px-2.5 py-2 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-sky-500">
                                        <option value="beginner">Beginner</option>
                                        <option value="intermediate">Intermediate</option>
                                        <option value="advanced">Advanced</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Exercises List Section -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold trainer-text-muted flex items-center gap-1.5">
                                    <span>Exercises In Routine</span>
                                    <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-sky-500/15 text-sky-400" x-text="workoutBuilder.exercises.length"></span>
                                </label>
                                <span class="text-xs trainer-text-muted">Add or remove below</span>
                            </div>

                            <div class="flex gap-2 overflow-x-auto pb-2">
                                <template x-for="day in ['monday','tuesday','wednesday','thursday','friday','saturday','sunday']" :key="day">
                                    <button type="button" @click="workoutBuilder.newDay = day" :class="workoutBuilder.newDay === day ? 'bg-sky-500 trainer-text-fg' : 'trainer-bg-raised trainer-text-fg'" class="rounded-lg px-3 py-2 text-xs capitalize" x-text="day.slice(0,3)"></button>
                                </template>
                            </div>
                            <label class="block text-xs trainer-text-muted">Search exercise library</label>
                            <input x-model="workoutBuilder.librarySearch" type="search" placeholder="Exercise or muscle group" class="w-full rounded-lg trainer-bg-raised p-3 text-sm trainer-text-fg">
                            <div x-show="workoutBuilder.librarySearch.length > 1" class="max-h-40 overflow-y-auto">
                                <template x-for="exercise in exerciseLibrary.filter(e => (e.title + ' ' + e.category).toLowerCase().includes(workoutBuilder.librarySearch.toLowerCase())).slice(0,30)" :key="exercise.id">
                                    <button type="button" @click="workoutBuilder.newName = exercise.title; workoutBuilder.newVideo = exercise.video_url; workoutBuilder.newSets = exercise.default_sets || 3; workoutBuilder.newReps = exercise.default_reps || '10-12'; workoutBuilder.librarySearch = ''" class="block w-full border-b trainer-border-line p-3 text-left text-sm trainer-text-fg" x-text="exercise.title + ' / ' + exercise.category"></button>
                                </template>
                            </div>
                            <!-- List -->
                            <div class="max-h-56 overflow-y-auto space-y-1.5 pr-1">
                                <template x-for="(ex, idx) in workoutBuilder.exercises" :key="idx + ex.name">
                                    <div x-show="workoutWeekday(ex.day) === workoutBuilder.newDay" class="p-2 rounded-[10px] trainer-bg-surface border trainer-border-line flex items-center justify-between gap-2 text-xs">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <span class="px-1.5 py-0.2 rounded text-xs font-semibold   trainer-bg-canvas text-sky-400" x-text="workoutWeekday(ex.day)"></span>
                                                <span class="font-semibold trainer-text-fg truncate" x-text="ex.name"></span>
                                            </div>
                                            <span class="text-xs trainer-text-muted mt-0.5 block" x-text="(ex.tracking_type === 'time' ? ex.sets + ' rounds / ' + ex.duration_seconds + ' sec' : ex.sets + ' sets / ' + ex.reps) + (ex.rest ? ' • ' + ex.rest + 's rest' : '') + (ex.notes ? ' • ' + ex.notes : '')"></span>
                                        </div>
                                        <button type="button" 
                                                @click="removeExerciseFromBuilder(idx)" 
                                                class="w-6 h-6 rounded-lg text-rose-400 hover:bg-rose-500/10 flex items-center justify-center shrink-0 cursor-pointer" title="Remove Exercise">
                                            ✕
                                        </button>
                                    </div>
                                </template>

                                <template x-if="workoutBuilder.exercises.length === 0">
                                    <div class="p-4 rounded-[10px] trainer-bg-canvas-70 border border-dashed trainer-border-line text-center text-xs trainer-text-muted">
                                        No exercises in this plan yet. Use the quick form below to add exercises.
                                    </div>
                                </template>
                            </div>

                            <!-- Compact Add Exercise Box -->
                            <div class="p-3 rounded-[10px] bg-sky-500/5 border border-sky-500/20 space-y-2">
                                <span class="text-xs font-semibold text-sky-400   block">+ Add New Exercise</span>
                                <div class="grid grid-cols-3 gap-2">
                                    <div class="col-span-1">
                                        <select x-model="workoutBuilder.newDay" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-sky-500">
                                            <option value="monday">Monday</option>
                                            <option value="tuesday">Tuesday</option>
                                            <option value="wednesday">Wednesday</option>
                                            <option value="thursday">Thursday</option>
                                            <option value="friday">Friday</option>
                                            <option value="saturday">Saturday</option>
                                            <option value="sunday">Sunday</option>
                                        </select>
                                    </div>
                                    <div class="col-span-2">
                                        <input type="text" x-model="workoutBuilder.newName" @keydown.enter.prevent="addExerciseToBuilder()" placeholder="Exercise name (e.g. Incline DB Flyes)" class="w-full px-2.5 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-sky-500">
                                    </div>
                                </div>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="text-xs trainer-text-muted">Tracking
                                    <select x-model="workoutBuilder.newType" class="mt-1 w-full rounded-lg trainer-bg-raised p-2 trainer-text-fg"><option value="reps">Sets & reps</option><option value="time">Duration</option></select>
                                </label>
                                <div x-show="workoutBuilder.newType === 'time'">
                                    <label class="text-xs trainer-text-muted">Duration per round</label>
                                    <input type="number" min="1" x-model="workoutBuilder.newDuration" class="w-full rounded-lg trainer-bg-raised p-2 trainer-text-fg">
                                    <select aria-label="Duration unit" x-model="workoutBuilder.newUnit" class="w-full trainer-bg-raised p-2 trainer-text-fg"><option value="minutes">Minutes</option><option value="seconds">Seconds</option></select>
                                </div>
                            </div>
                                <div class="grid grid-cols-3 gap-2 items-center">
                                    <div>
                                        <label class="text-xs trainer-text-muted" x-text="workoutBuilder.newType === 'time' ? 'Rounds' : 'Sets'"></label><input min="1" max="100" type="number" x-model="workoutBuilder.newSets" placeholder="Sets (3)" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-sky-500 text-center">
                                    </div>
                                    <div>
                                        <label x-show="workoutBuilder.newType === 'reps'" class="block text-xs trainer-text-muted">Reps</label><input x-show="workoutBuilder.newType === 'reps'" aria-label="Repetitions" type="text" x-model="workoutBuilder.newReps" placeholder="Reps (10-12)" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-sky-500 text-center">
                                    </div>
                                    <div>
                                        <button type="button" @click="addExerciseToBuilder()" class="w-full py-1.5 rounded-lg bg-sky-500 hover:bg-sky-400 trainer-text-fg font-semibold text-xs transition-all cursor-pointer">
                                            + Add
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 space-y-2">
                            <button type="submit" :disabled="planSubmitting" class="min-h-11 w-full py-3.5 rounded-[10px] bg-sky-500 hover:bg-sky-400 trainer-text-fg font-semibold text-xs transition-all cursor-pointer flex items-center justify-center gap-2  disabled:opacity-50">
                                <span x-text="planSubmitting ? 'Saving Workout Plan...' : 'Save & Assign Workout Plan (' + workoutBuilder.exercises.length + ' Exercises)'"></span>
                            </button>
                            <template x-if="selectedMember?.active_workout">
                                <button type="button" 
                                        @click="removeWorkoutPlan()" 
                                        :disabled="planSubmitting"
                                        class="min-h-11 w-full py-2.5 rounded-[10px] border border-rose-500/30 bg-rose-500/10 hover:bg-rose-500 hover:trainer-text-fg text-rose-400 font-semibold text-xs transition-all cursor-pointer flex items-center justify-center gap-1.5  disabled:opacity-50">
                                    Remove assigned workout
                                </button>
                            </template>
                        </div>
                    </form>
                </template>

                <!-- DIET FORM -->
                <template x-if="assignType === 'diet'">
                    <form @submit.prevent="submitAssignDiet()" class="space-y-4">
                        <!-- Presets Selector -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-semibold trainer-text-muted">Choose Nutrition Blueprint or Custom</label>
                            <div class="grid grid-cols-2 gap-1.5">
                                <template x-for="p in dietPresets" :key="p.id">
                                    <button type="button" 
                                            @click="selectDietPreset(p.id)"
                                            class="p-2 rounded-[10px] border text-left transition-all"
                                            :class="dietBuilder.preset_id === p.id ? 'bg-emerald-500/10 border-emerald-500 text-emerald-400' : 'trainer-bg-canvas trainer-border-line trainer-text-muted hover:trainer-border-line'">
                                        <span class="font-semibold text-xs block truncate" x-text="p.title"></span>
                                        <span class="text-xs trainer-text-muted block mt-0.5" x-text="p.daily_calories + ' kcal • ' + p.protein_grams + 'g P'"></span>
                                    </button>
                                </template>
                                <button type="button" 
                                        @click="selectDietPreset('custom')"
                                        class="p-2 rounded-[10px] border text-left transition-all"
                                        :class="dietBuilder.preset_id === 'custom' ? 'bg-emerald-500/10 border-emerald-500 text-emerald-400' : 'trainer-bg-canvas trainer-border-line trainer-text-muted hover:trainer-border-line'">
                                    <span class="font-semibold text-xs block truncate">✏️ Custom Nutrition</span>
                                    <span class="text-xs trainer-text-muted block mt-0.5">Start blank</span>
                                </button>
                            </div>
                        </div>

                        <!-- Saved Custom Diet Templates -->
                        <template x-if="dietTemplates.length > 0">
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold trainer-text-accent">My Saved Diet Templates (<span x-text="dietTemplates.length"></span>)</label>
                                <div class="grid grid-cols-2 gap-1.5 max-h-28 overflow-y-auto pr-0.5">
                                    <template x-for="tpl in dietTemplates" :key="'dtpl-' + tpl.id">
                                        <button type="button"
                                                @click="loadDietTemplate(tpl.id)"
                                                class="p-2 rounded-[10px] border text-left transition-all cursor-pointer"
                                                :class="dietBuilder.preset_id === ('tpl_' + tpl.id) ? 'trainer-bg-brand-15 trainer-border-brand trainer-text-accent' : 'trainer-bg-canvas trainer-border-line trainer-text-muted hover:trainer-border-brand-50'">
                                            <span class="font-semibold text-xs block truncate" x-text="tpl.title"></span>
                                            <span class="text-xs trainer-text-muted block mt-0.5" x-text="(tpl.daily_calories || 2000) + ' kcal • ' + (tpl.meals?.length || 0) + ' meals'"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <!-- Plan Title & Macros Target -->
                        <div class="space-y-2 p-3 rounded-[10px] trainer-bg-canvas-70 border trainer-border-line">
                            <div>
                                <label class="block text-xs font-semibold trainer-text-muted mb-1">Diet Plan Title *</label>
                                <input type="text" x-model="dietBuilder.title" required placeholder="e.g. High Protein Deficit 2000 kcal" class="w-full px-3 py-2 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500">
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div>
                                    <label class="block text-xs font-semibold trainer-text-muted mb-1">Target Calories</label>
                                    <div class="relative">
                                        <input type="number" x-model="dietBuilder.daily_calories" placeholder="2400" class="w-full pl-2.5 pr-8 py-2 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500">
                                        <span class="absolute right-2 top-2.5 text-xs trainer-text-muted font-semibold">kcal</span>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold trainer-text-muted mb-1">Protein</label>
                                    <div class="relative">
                                        <input type="number" x-model="dietBuilder.protein_grams" placeholder="160" class="w-full pl-2.5 pr-6 py-2 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500">
                                        <span class="absolute right-2 top-2.5 text-xs text-blue-400 font-semibold">g</span>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold trainer-text-muted mb-1">Carbs</label>
                                    <div class="relative">
                                        <input type="number" x-model="dietBuilder.carbs_grams" placeholder="260" class="w-full pl-2.5 pr-6 py-2 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500">
                                        <span class="absolute right-2 top-2.5 text-xs text-amber-400 font-semibold">g</span>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold trainer-text-muted mb-1">Fat</label>
                                    <div class="relative">
                                        <input type="number" x-model="dietBuilder.fat_grams" placeholder="65" class="w-full pl-2.5 pr-6 py-2 rounded-[10px] trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500">
                                        <span class="absolute right-2 top-2.5 text-xs text-rose-400 font-semibold">g</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Live Macro Progress Tracker -->
                        <div class="p-2.5 rounded-[10px] trainer-bg-raised-90 border trainer-border-line trainer-text-fg space-y-1.5">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold trainer-text-muted   flex items-center gap-1">
                                    <span>⚡ Scheduled Total vs Target</span>
                                </span>
                                <span class="font-mono text-emerald-400 font-semibold" x-text="dietBuilder.meals.length + ' Meals Planned'"></span>
                            </div>
                            <div class="grid grid-cols-4 gap-1.5 text-center">
                                <div class="p-1.5 rounded-lg trainer-bg-raised-80 border trainer-border-line-50">
                                    <span class="text-xs trainer-text-muted block font-semibold">Calories</span>
                                    <span class="text-xs font-semibold text-amber-400 block" x-text="dietTotals.calories + ' / ' + (dietBuilder.daily_calories || 0)"></span>
                                </div>
                                <div class="p-1.5 rounded-lg trainer-bg-raised-80 border trainer-border-line-50">
                                    <span class="text-xs trainer-text-muted block font-semibold">Protein</span>
                                    <span class="text-xs font-semibold text-blue-400 block" x-text="dietTotals.protein + ' / ' + (dietBuilder.protein_grams || 0) + 'g'"></span>
                                </div>
                                <div class="p-1.5 rounded-lg trainer-bg-raised-80 border trainer-border-line-50">
                                    <span class="text-xs trainer-text-muted block font-semibold">Carbs</span>
                                    <span class="text-xs font-semibold text-amber-300 block" x-text="dietTotals.carbs + ' / ' + (dietBuilder.carbs_grams || 0) + 'g'"></span>
                                </div>
                                <div class="p-1.5 rounded-lg trainer-bg-raised-80 border trainer-border-line-50">
                                    <span class="text-xs trainer-text-muted block font-semibold">Fat</span>
                                    <span class="text-xs font-semibold text-rose-400 block" x-text="dietTotals.fat + ' / ' + (dietBuilder.fat_grams || 0) + 'g'"></span>
                                </div>
                            </div>
                        </div>

                        <!-- Meals List -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold trainer-text-muted flex items-center gap-1.5">
                                    <span>Meals in this Plan</span>
                                    <span class="px-1.5 py-0.2 rounded text-xs font-semibold bg-emerald-500/15 text-emerald-400" x-text="dietBuilder.meals.length"></span>
                                </label>
                                <span class="text-xs trainer-text-muted">Click ✏️ on any meal to edit items or macros</span>
                            </div>

                            <div class="max-h-56 overflow-y-auto space-y-2 pr-1">
                                <template x-for="(m, idx) in dietBuilder.meals" :key="idx + (m.name || '') + (m.time || '')">
                                    <div class="p-2.5 rounded-[10px] trainer-bg-surface border text-xs space-y-1.5 transition-all"
                                         :class="dietBuilder.editingIndex === idx ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'trainer-border-line'">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="px-1.5 py-0.5 rounded text-xs font-semibold   trainer-bg-canvas text-emerald-500" x-text="m.type ? m.type.replace('_', ' ') : 'MEAL'"></span>
                                                <span class="text-xs trainer-text-muted font-mono" x-text="m.time"></span>
                                                <span class="font-semibold trainer-text-fg" x-text="m.name"></span>
                                            </div>
                                            <div class="flex items-center gap-1">
                                                <button type="button" 
                                                        @click="editMealInBuilder(idx)" 
                                                        class="p-1 rounded trainer-text-muted hover:text-emerald-400 hover:bg-emerald-500/10 cursor-pointer" title="Edit Meal Items / Macros">
                                                    ✏️
                                                </button>
                                                <button type="button" 
                                                        @click="removeMealFromBuilder(idx)" 
                                                        class="p-1 rounded text-rose-400 hover:bg-rose-500/10 cursor-pointer" title="Remove Meal">
                                                    ✕
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Macros Breakdown -->
                                        <div class="flex items-center gap-1.5 flex-wrap text-xs font-semibold">
                                            <template x-if="m.calories">
                                                <span class="px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400" x-text="m.calories + ' kcal'"></span>
                                            </template>
                                            <template x-if="m.protein">
                                                <span class="px-1.5 py-0.5 rounded bg-blue-500/10 text-blue-400" x-text="'P: ' + m.protein + 'g'"></span>
                                            </template>
                                            <template x-if="m.carbs">
                                                <span class="px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-300" x-text="'C: ' + m.carbs + 'g'"></span>
                                            </template>
                                            <template x-if="m.fat">
                                                <span class="px-1.5 py-0.5 rounded bg-rose-500/10 text-rose-400" x-text="'F: ' + m.fat + 'g'"></span>
                                            </template>
                                        </div>

                                        <!-- Multiple Food Items in this Meal -->
                                        <div class="p-2 rounded-lg trainer-bg-canvas-70 border trainer-border-line text-xs trainer-text-muted leading-relaxed whitespace-pre-line" x-text="m.description"></div>
                                    </div>
                                </template>

                                <template x-if="dietBuilder.meals.length === 0">
                                    <div class="p-4 rounded-[10px] trainer-bg-canvas-70 border border-dashed trainer-border-line text-center text-xs trainer-text-muted">
                                        No meals added yet. Use the form below to configure Meal 1, Meal 2, etc.
                                    </div>
                                </template>
                            </div>

                            <!-- Add / Edit Meal Builder Form -->
                            <div class="p-3 rounded-[10px] bg-emerald-500/5 border border-emerald-500/25 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-semibold text-emerald-400   flex items-center gap-1.5">
                                        <span x-text="dietBuilder.editingIndex !== -1 ? '✏️ EDITING ' + (dietBuilder.newName || 'MEAL') : '+ ADD MEAL WITH FOOD ITEMS &amp; MACROS'"></span>
                                    </span>
                                    <template x-if="dietBuilder.editingIndex !== -1">
                                        <button type="button" @click="cancelEditMeal()" class="text-xs font-semibold trainer-text-muted hover:trainer-text-fg underline cursor-pointer">Cancel Edit</button>
                                    </template>
                                </div>

                                <!-- Slot & Time -->
                                <div class="grid grid-cols-3 gap-2">
                                    <div class="col-span-2">
                                        <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Meal Slot</label>
                                        <select x-model="dietBuilder.newType" @change="onMealTypeChange()" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500">
                                            <option value="breakfast">Breakfast</option>
                                            <option value="morning_snack">Morning Snack</option>
                                            <option value="lunch">Lunch</option>
                                            <option value="evening_snack">Evening Snack</option>
                                            <option value="dinner">Dinner</option>
                                            <option value="post_workout">Post-Workout</option>
                                        </select>
                                    </div>
                                    <div class="col-span-1">
                                        <label class="block text-xs font-semibold trainer-text-muted mb-0.5 text-center">Time</label>
                                        <input type="text" x-model="dietBuilder.newTime" placeholder="08:00" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500 text-center font-mono">
                                    </div>
                                </div>

                                <!-- Meal Label / Name -->
                                <div>
                                    <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Meal Name / Title</label>
                                    <input type="text" x-model="dietBuilder.newName" placeholder="e.g. Meal 1: Breakfast" class="w-full px-2.5 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500">
                                </div>

                                <!-- Food items (allows multiple items like 4 Boiled Eggs, 4 Wheat Bread, 1 Glass Milk) -->
                                <div>
                                    <div class="flex items-center justify-between mb-0.5">
                                        <label class="block text-xs font-semibold trainer-text-muted">Food Items in this Meal *</label>
                                        <span class="text-xs trainer-text-muted">Type all items (separated by comma or newline)</span>
                                    </div>
                                    <textarea x-model="dietBuilder.newDesc" rows="2" placeholder="e.g. 4 Boiled Eggs, 4 Wheat Bread slices, 1 Glass Milk, 1 Banana" class="w-full px-2.5 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500 resize-none"></textarea>
                                </div>

                                <!-- 4 Macros Side-by-Side: Calories, Protein, Carbs, Fat -->
                                <div>
                                    <label class="block text-xs font-semibold trainer-text-muted mb-0.5">Meal Macros Breakdown</label>
                                    <div class="grid grid-cols-4 gap-1.5">
                                        <div>
                                            <input type="number" x-model="dietBuilder.newCalories" placeholder="Kcal (450)" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500 text-center">
                                            <span class="text-[8px] trainer-text-muted block text-center mt-0.5 font-semibold">Kcal</span>
                                        </div>
                                        <div>
                                            <input type="number" x-model="dietBuilder.newProtein" placeholder="Protein (32)" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500 text-center">
                                            <span class="text-[8px] text-blue-400 block text-center mt-0.5 font-semibold">Protein (g)</span>
                                        </div>
                                        <div>
                                            <input type="number" x-model="dietBuilder.newCarbs" placeholder="Carbs (45)" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500 text-center">
                                            <span class="text-[8px] text-amber-400 block text-center mt-0.5 font-semibold">Carbs (g)</span>
                                        </div>
                                        <div>
                                            <input type="number" x-model="dietBuilder.newFat" placeholder="Fat (12)" class="w-full px-2 py-1.5 rounded-lg trainer-bg-surface border trainer-border-line text-xs trainer-text-fg focus:outline-none focus:border-emerald-500 text-center">
                                            <span class="text-[8px] text-rose-400 block text-center mt-0.5 font-semibold">Fat (g)</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Add / Update Meal Button -->
                                <div>
                                    <button type="button" @click="saveMealToBuilder()" class="min-h-11 w-full py-2 rounded-lg bg-emerald-500 hover:bg-emerald-400 trainer-text-fg font-semibold text-xs transition-all cursor-pointer flex items-center justify-center gap-1.5 ">
                                        <span x-text="dietBuilder.editingIndex !== -1 ? '✓ Update ' + (dietBuilder.newName || 'Meal') : '+ Save Meal to Plan'"></span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 space-y-2">
                            <button type="submit" :disabled="planSubmitting" class="min-h-11 w-full py-3.5 rounded-[10px] bg-emerald-500 hover:bg-emerald-400 trainer-text-fg font-semibold text-xs transition-all cursor-pointer flex items-center justify-center gap-2  disabled:opacity-50">
                                <span x-text="planSubmitting ? 'Saving Diet Plan...' : 'Save & Assign Diet Plan (' + dietBuilder.meals.length + ' Meals • ' + dietTotals.calories + ' kcal)'"></span>
                            </button>
                            <template x-if="selectedMember?.active_diet">
                                <button type="button" 
                                        @click="removeDietPlan()" 
                                        :disabled="planSubmitting"
                                        class="min-h-11 w-full py-2.5 rounded-[10px] border border-rose-500/30 bg-rose-500/10 hover:bg-rose-500 hover:trainer-text-fg text-rose-400 font-semibold text-xs transition-all cursor-pointer flex items-center justify-center gap-1.5  disabled:opacity-50">
                                    Remove assigned diet
                                </button>
                            </template>
                        </div>
                    </form>
                </template>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- MODAL: CLONE WORKOUT / DIET PLAN TO ANOTHER CLIENT (#7)   -->
        <!-- ========================================================= -->
        <div x-show="showCloneModal" role="dialog" aria-modal="true" aria-label="Clone plan" x-cloak @click.self="showCloneModal = false" class="fixed inset-0 z-[100020] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/75 ">
            <div @click.stop class="w-full max-w-md trainer-bg-surface border trainer-border-line rounded-t-3xl sm:rounded-3xl p-5 pb-24 sm:pb-5  space-y-4">
                <div class="flex items-center justify-between border-b trainer-border-line pb-3">
                    <div>
                        <h3 class="text-sm font-semibold trainer-text-fg" x-text="cloneForm.plan_type === 'workout' ? 'Clone Workout Plan' : 'Clone Diet Plan'"></h3>
                        <p class="text-xs trainer-text-muted" x-text="'From: ' + (selectedMember?.name || 'Client')"></p>
                    </div>
                    <button type="button" @click="showCloneModal = false" class="p-1 rounded-lg trainer-text-muted hover:trainer-text-fg cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form @submit.prevent="submitClonePlan()" class="space-y-4">
                    <div class="p-3 rounded-[10px] trainer-bg-canvas border trainer-border-line">
                        <span class="text-xs font-semibold   text-violet-300 block">Source Plan</span>
                        <p class="text-xs font-semibold trainer-text-fg mt-0.5" x-text="cloneForm.source_title"></p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">Select Target Client *</label>
                        <select x-model="cloneForm.target_member_id" required class="w-full px-3 py-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                            <option value="">Choose assigned client...</option>
                            <template x-for="m in assignedMembersList.filter(x => String(x.id) !== String(selectedMember?.id))" :key="'clone-m-' + m.id">
                                <option :value="m.id" x-text="m.name + (m.code ? ' (' + m.code + ')' : '')"></option>
                            </template>
                        </select>
                        <p class="text-xs trainer-text-muted mt-1">This will assign a full copy to the selected client.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1">Plan Title for Client</label>
                        <input type="text" x-model="cloneForm.custom_title" required class="w-full px-3 py-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                    </div>

                    <button type="submit" :disabled="cloneSubmitting || !cloneForm.target_member_id" class="min-h-11 w-full py-3 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer disabled:opacity-50">
                        <span x-text="cloneSubmitting ? 'Cloning Plan...' : 'Clone Plan to Selected Client'"></span>
                    </button>
                </form>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- MODAL: SAVE PLAN AS REUSABLE TEMPLATE (REPLACES PROMPT)   -->
        <!-- ========================================================= -->
        <div x-show="templateModal.open" role="dialog" aria-modal="true" aria-label="Save template" x-cloak @click.self="if (!templateModal.submitting) templateModal.open = false" class="fixed inset-0 z-[100030] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/75 ">
            <div @click.stop class="w-full max-w-md trainer-bg-surface border trainer-border-line rounded-t-3xl sm:rounded-3xl p-5 pb-24 sm:pb-5  space-y-4">
                <div class="flex items-center justify-between border-b trainer-border-line pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-[10px] trainer-bg-brand-15 trainer-text-accent border trainer-border-brand-30 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold trainer-text-fg" x-text="templateModal.planType === 'workout' ? 'Save Workout Template' : 'Save Diet Template'"></h3>
                            <p class="text-xs trainer-text-muted">Reuse anytime across your clients</p>
                        </div>
                    </div>
                    <button type="button" @click="if (!templateModal.submitting) templateModal.open = false" class="p-1 rounded-lg trainer-text-muted hover:trainer-text-fg cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form @submit.prevent="submitSaveTemplate()" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold trainer-text-muted mb-1.5">Template Name *</label>
                        <input type="text" x-model="templateModal.title" required maxlength="120" placeholder="e.g. Lean Cut 2000 kcal Blueprint" class="w-full px-3.5 py-2.5 rounded-[10px] trainer-bg-canvas border trainer-border-line text-xs trainer-text-fg focus:trainer-border-brand focus:outline-none">
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <button type="button" @click="templateModal.open = false" :disabled="templateModal.submitting" class="min-h-11 py-2.5 rounded-[10px] trainer-bg-canvas hover:trainer-bg-raised trainer-text-muted border trainer-border-line font-semibold text-xs transition-all cursor-pointer disabled:opacity-50">
                            Cancel
                        </button>
                        <button type="submit" :disabled="templateModal.submitting" class="min-h-11 py-2.5 rounded-[10px] trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand font-semibold text-xs transition-all cursor-pointer disabled:opacity-50">
                            <span x-text="templateModal.submitting ? 'Saving...' : 'Save Template'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- MODAL: PROFESSIONAL CONFIRMATION DIALOG                   -->
        <!-- ========================================================= -->
        <div x-show="confirmDialog.open" role="dialog" aria-modal="true" aria-label="Confirm action" x-cloak @click.self="if (!confirmDialog.loading) confirmDialog.open = false" class="fixed inset-0 z-[100040] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/75 ">
            <div @click.stop class="w-full max-w-sm trainer-bg-surface border trainer-border-line rounded-t-3xl sm:rounded-3xl p-5 pb-24 sm:pb-5  space-y-4">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-[10px] flex items-center justify-center shrink-0 border"
                         :class="confirmDialog.danger ? 'bg-rose-500/15 text-rose-400 border-rose-500/30' : 'trainer-bg-brand-15 trainer-text-accent trainer-border-brand-30'">
                        <svg x-show="confirmDialog.danger" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <svg x-show="!confirmDialog.danger" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-semibold trainer-text-fg" x-text="confirmDialog.title"></h3>
                        <p class="text-xs trainer-text-muted leading-relaxed mt-1" x-text="confirmDialog.message"></p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-1">
                    <button type="button"
                            @click="confirmDialog.open = false"
                            :disabled="confirmDialog.loading"
                            class="min-h-11 py-2.5 rounded-[10px] trainer-bg-canvas hover:trainer-bg-raised trainer-text-muted border trainer-border-line font-semibold text-xs transition-all cursor-pointer disabled:opacity-50"
                            x-text="confirmDialog.cancelLabel || 'Cancel'">
                    </button>
                    <button type="button"
                            @click="runConfirmDialog()"
                            :disabled="confirmDialog.loading"
                            class="min-h-11 py-2.5 rounded-[10px] font-semibold text-xs transition-all cursor-pointer flex items-center justify-center gap-1.5 disabled:opacity-50"
                            :class="confirmDialog.danger ? 'bg-rose-500 hover:bg-rose-400 trainer-text-fg' : 'trainer-bg-brand hover:trainer-bg-brand trainer-text-on-brand'">
                        <span x-text="confirmDialog.loading ? 'Processing...' : (confirmDialog.confirmLabel || 'Confirm')"></span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- TOAST NOTIFICATION BANNER (REPLACES BROWSER ALERTS)       -->
        <!-- ========================================================= -->
        <div x-show="toastState.show"
             x-cloak
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 -translate-y-3"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-3"
             class="fixed top-4 left-1/2 -translate-x-1/2 z-[100050] w-[92%] max-w-md pointer-events-auto">
            <div class="p-3.5 rounded-[10px] trainer-bg-surface-95  border flex items-center gap-3"
                 :class="{
                    'border-emerald-500/40 shadow-emerald-500/10': toastState.type === 'success',
                    'border-rose-500/40 shadow-rose-500/10': toastState.type === 'error',
                    'trainer-border-brand-40 ': toastState.type === 'warning'
                 }">
                <div class="w-8 h-8 rounded-[10px] flex items-center justify-center shrink-0 border"
                     :class="{
                        'bg-emerald-500/15 text-emerald-400 border-emerald-500/30': toastState.type === 'success',
                        'bg-rose-500/15 text-rose-400 border-rose-500/30': toastState.type === 'error',
                        'trainer-bg-brand-15 trainer-text-accent trainer-border-brand-30': toastState.type === 'warning'
                     }">
                    <svg x-show="toastState.type === 'success'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    <svg x-show="toastState.type === 'error'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    <svg x-show="toastState.type === 'warning'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01M12 3a9 9 0 110 18 9 9 0 010-18z"/></svg>
                </div>
                <p class="text-xs font-semibold trainer-text-fg flex-1 leading-snug" x-text="toastState.message"></p>
                <button type="button" @click="toastState.show = false" class="p-1 rounded-lg trainer-text-muted hover:trainer-text-fg cursor-pointer shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

    </div>
</x-app-layout>
