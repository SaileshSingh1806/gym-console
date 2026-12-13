<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\DietPlan;
use App\Models\Member;
use App\Models\MemberAgreement;
use App\Models\MemberPtPackage;
use App\Models\PtSession;
use App\Models\StaffAttendanceLog;
use App\Models\TenantAgreementTemplate;
use App\Models\Trainer;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Services\StaffAttendanceService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class TrainerController extends Controller
{
    public function workspace(Request $request): View|RedirectResponse
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;

        if (! $tenant) {
            return redirect()->route('login');
        }

        // Resolve Trainer Profile
        $trainer = $this->resolveTrainer($user, $request);

        $activeTab = $request->query('tab', 'today');
        if (! in_array($activeTab, ['today', 'members', 'sessions', 'profile'])) {
            $activeTab = 'today';
        }

        // A branch is not an assignment. Only explicitly assigned clients are visible.
        $assignedMembers = $trainer ? Member::where('tenant_id', $tenant->id)
            ->where(fn ($q) => $this->scopeAssignedMembers($q, $trainer))
            ->with([
                'branch',
                'activeWorkoutPlan.exercises',
                'activeDietPlan.meals',
                'agreements' => fn ($q) => $q->latest('id')->with('template'),
                'memberPtPackages' => fn ($q) => $q->where(function ($sub) use ($trainer) {
                    $sub->where('trainer_id', $trainer->id)->orWhereNull('trainer_id');
                })->where('status', 'ACTIVE')->where('end_date', '>=', now()->toDateString())->with('ptPlan'),
                'ptSessions' => fn ($q) => $q->where('trainer_id', $trainer->id)->latest('session_date')->latest('start_time')->take(5),
            ])
            ->get() : collect();

        $defaultHealthQuestions = collect(TenantAgreementTemplate::getDefaultHealthQuestions())->keyBy('id');
        $memberPayloads = $assignedMembers->mapWithKeys(
            fn (Member $member): array => [
                $member->id => $this->formatAssignedMemberPayload($member, $defaultHealthQuestions),
            ]
        )->all();

        // 1. Screen "Today": Today's scheduled PT sessions
        $todaySessions = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereDate('session_date', now()->toDateString())
            ->whereIn('status', ['SCHEDULED', 'CONFIRMED', 'COMPLETED'])
            ->with(['member.branch', 'memberPtPackage'])
            ->orderBy('start_time')
            ->get() : collect();

        // Upcoming Scheduled Slots (Today & Future)
        $upcomingScheduledSessions = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->where('status', 'SCHEDULED')
            ->whereDate('session_date', '>=', now()->toDateString())
            ->with(['member.branch', 'memberPtPackage'])
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->take(20)
            ->get() : collect();

        // 2. Pending Confirmations (Awaiting member scan/confirm)
        $pendingSessions = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where(function ($q) use ($trainer, $user) {
                $q->where('trainer_id', $trainer->id)
                    ->orWhere('logged_by_user_id', $user->id);
            })
            ->where('status', 'PENDING')
            ->with(['member.branch', 'memberPtPackage'])
            ->latest()
            ->get() : collect();

        // 3. Screen "PT Sessions": History with status filters
        $sessionStatus = $request->query('session_status', 'all');
        $sessionDate = $request->query('session_date');
        if (! is_string($sessionDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $sessionDate) || ! strtotime($sessionDate)) {
            $sessionDate = null;
        }
        $calendarDate = $sessionDate ? Carbon::parse($sessionDate) : now();
        $weekStart = $calendarDate->copy()->startOfWeek();
        $weekEnd = $weekStart->copy()->addDays(6);
        $weekSessionDates = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereBetween('session_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->pluck('session_date')->map(fn ($date) => Carbon::parse($date)->toDateString())->unique()->values() : collect();
        $sessionsQuery = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where(function ($q) use ($trainer, $user) {
                $q->where('trainer_id', $trainer->id)
                    ->orWhere('logged_by_user_id', $user->id);
            })
            ->with(['member.branch', 'memberPtPackage', 'loggedByUser', 'confirmedByMember'])
            ->latest('session_date')
            ->latest('start_time') : null;

        if ($sessionsQuery) {
            if ($sessionDate) $sessionsQuery->whereDate('session_date', $sessionDate);
            if ($sessionStatus === 'pending') {
                $sessionsQuery->where('status', 'PENDING');
            } elseif ($sessionStatus === 'confirmed') {
                $sessionsQuery->whereIn('status', ['CONFIRMED', 'COMPLETED']);
            } elseif ($sessionStatus === 'issue_reported') {
                $sessionsQuery->where('status', 'ISSUE_REPORTED');
            } elseif ($sessionStatus === 'cancelled') {
                $sessionsQuery->where('status', 'CANCELLED');
            } elseif ($sessionStatus === 'scheduled') {
                $sessionsQuery->where('status', 'SCHEDULED');
            }

            $allSessions = $sessionsQuery->paginate(20, ['*'], 'sessions_page')->withQueryString();
        } else {
            $allSessions = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);
        }

        // Renewal Alerts (Packages with <= 2 sessions remaining)
        $renewalAlerts = $assignedMembers->filter(function ($member) {
            $pkg = $member->memberPtPackages->first();
            return $pkg && $pkg->remaining_sessions <= 2;
        })->values();

        // Trainer Rating Stats
        $averageRating = $trainer ? round((float) PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereNotNull('rating')
            ->avg('rating'), 1) : 0.0;

        $totalRatingsCount = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereNotNull('rating')
            ->count() : 0;

        // Workout and Diet Templates for quick assigning
        $workoutTemplates = WorkoutPlan::where('tenant_id', $tenant->id)
            ->where('is_template', true)
            ->with(['exercises' => fn ($q) => $q->orderBy('sort_order')])
            ->latest()
            ->get(['id', 'title', 'goal', 'level', 'notes']);

        $dietTemplates = DietPlan::where('tenant_id', $tenant->id)
            ->where('is_template', true)
            ->with(['meals' => fn ($q) => $q->orderBy('sort_order')])
            ->latest()
            ->get(['id', 'title', 'daily_calories', 'protein_grams', 'carbs_grams', 'fat_grams', 'guidelines']);

        $workoutPresets = array_values($this->getWorkoutPresets());
        $dietPresets = array_values($this->getDietPresets());

        // Stats
        $todayCount = $todaySessions->count();
        $todayCompletedCount = $todaySessions->whereIn('status', ['CONFIRMED', 'COMPLETED'])->count();
        $todayScheduledCount = $todaySessions->where('status', 'SCHEDULED')->count();
        $pendingCount = $pendingSessions->count();
        $assignedCount = $assignedMembers->count();
        $completedTotalCount = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])
            ->count() : 0;
        $issueReportedCount = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->where('status', 'ISSUE_REPORTED')
            ->count() : 0;

        // Monthly Performance & Recent Client Feedback
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $lastMonthEnd = now()->subMonthNoOverflow()->endOfMonth()->toDateString();

        $thisMonthCompletedCount = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])
            ->whereBetween('session_date', [$monthStart, $monthEnd])
            ->count() : 0;

        $lastMonthCompletedCount = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])
            ->whereBetween('session_date', [$lastMonthStart, $lastMonthEnd])
            ->count() : 0;

        $thisMonthHours = $trainer ? round((float) PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])
            ->whereBetween('session_date', [$monthStart, $monthEnd])
            ->sum('duration_minutes') / 60, 1) : 0.0;

        $totalCoachingHours = $trainer ? round((float) PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])
            ->sum('duration_minutes') / 60, 1) : 0.0;

        $recentFeedbackSessions = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])
            ->where(function ($q) {
                $q->whereNotNull('rating')
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('member_feedback')
                            ->where('member_feedback', '!=', '');
                    });
            })
            ->with(['member:id,first_name,last_name,member_code'])
            ->latest('confirmed_at')
            ->latest('session_date')
            ->limit(5)
            ->get() : collect();

        // Use real completed sessions only; never infer staff attendance from PT activity.
        $performanceStart = now()->startOfMonth()->subMonthsNoOverflow(5);
        $performanceCounts = $trainer ? PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])
            ->whereBetween('session_date', [$performanceStart->toDateString(), $monthEnd])
            ->selectRaw('session_date, COUNT(*) as session_count')
            ->groupBy('session_date')->get()->groupBy(fn ($row) => Carbon::parse($row->session_date)->format('Y-m'))
            ->map(fn ($rows) => $rows->sum('session_count')) : collect();
        $performanceMonths = collect(range(0, 5))->map(function ($offset) use ($performanceStart, $performanceCounts) {
            $month = $performanceStart->copy()->addMonthsNoOverflow($offset);
            return ['label' => $month->format('M'), 'period' => $month->format('F Y'), 'count' => (int) $performanceCounts->get($month->format('Y-m'), 0)];
        });
        $performanceMax = max(1, $performanceMonths->max('count'));

        // Active eligible packages for the 3-step logger
        $eligiblePackages = $assignedMembers->flatMap(function ($member) {
            return $member->memberPtPackages->filter(fn ($pkg) => $pkg->remaining_sessions > 0)->each(function ($pkg) use ($member) {
                $pkg->setRelation('member', $member);
            });
        })->values();

        // Biometric Staff/Trainer Attendance (last 14 days, including overnight night shifts)
        $isNightShift = (bool) ($trainer?->is_night_shift ?? $user->is_night_shift ?? false);
        $shiftHours = $trainer?->shift_hours ?? $user->shift_hours ?? null;
        $shiftHours = $shiftHours !== null ? (float) $shiftHours : null;
        $machineVariants = StaffAttendanceService::idVariants($trainer?->attendance_machine_id ?? $user->attendance_machine_id);
        $attWindowStart = now()->subDays(14)->toDateString();
        $attWindowEnd = now()->addDay()->toDateString();

        $attLogs = StaffAttendanceLog::where('tenant_id', $tenant->id)
            ->whereBetween('punch_date', [$attWindowStart, $attWindowEnd])
            ->where(function ($q) use ($trainer, $user, $machineVariants) {
                $q->where('user_id', $user->id);
                if ($trainer) {
                    $q->orWhere('trainer_id', $trainer->id);
                }
                if (! empty($machineVariants)) {
                    $q->orWhereIn('machine_user_id', $machineVariants);
                }
            })
            ->orderBy('punch_time')
            ->get()
            ->groupBy(fn (StaffAttendanceLog $log) => $log->punch_date->toDateString());

        $myAttendanceDays = collect();
        $totalAttMinutes14d = 0;
        $presentDays14d = 0;
        $todayStr = now()->toDateString();

        for ($d = 0; $d < 14; $d++) {
            $dt = now()->subDays($d);
            $dateStr = $dt->toDateString();
            $prevStr = $dt->copy()->subDay()->toDateString();
            $nextStr = $dt->copy()->addDay()->toDateString();

            $paired = StaffAttendanceService::pairDailyShifts(
                $attLogs->get($dateStr, collect()),
                $isNightShift ? $attLogs->get($prevStr, collect()) : null,
                $isNightShift ? $attLogs->get($nextStr, collect()) : null,
                $isNightShift,
                $dateStr
            );

            $hasActiveShift = ($dateStr >= $todayStr)
                && collect($paired['shifts'])->contains(fn ($s) => empty($s['out']));
            $targetEval = ($paired['punch_count'] > 0)
                ? StaffAttendanceService::evaluateShiftTarget($paired['total_minutes'], $shiftHours, $hasActiveShift)
                : StaffAttendanceService::evaluateShiftTarget(0, null, false);

            if ($paired['punch_count'] > 0) {
                $presentDays14d++;
                $totalAttMinutes14d += $paired['total_minutes'];
            }

            if ($paired['punch_count'] > 0 || $dateStr === $todayStr) {
                $myAttendanceDays->push([
                    'date' => $dateStr,
                    'label' => $dateStr === $todayStr ? 'Today (' . $dt->format('d M') . ')' : $dt->format('D, d M'),
                    'shifts' => $paired['shifts'],
                    'formatted_total' => $paired['formatted_total'],
                    'punch_count' => $paired['punch_count'],
                    'has_active_shift' => $hasActiveShift,
                    'target_eval' => $targetEval,
                ]);
            }
        }

        $todayAtt = $myAttendanceDays->firstWhere('date', $todayStr);
        $lastTodayShift = ($todayAtt && ! empty($todayAtt['shifts'])) ? end($todayAtt['shifts']) : null;
        $todayAttStatus = ! $lastTodayShift
            ? 'Not punched'
            : ($lastTodayShift['out'] ? 'Checked out' : 'In shift');

        $myAttendanceSummary = [
            'present_days' => $presentDays14d,
            'total_formatted' => sprintf('%dh %02dm', intdiv($totalAttMinutes14d, 60), $totalAttMinutes14d % 60),
            'is_night_shift' => $isNightShift,
            'shift_target' => $shiftHours ? rtrim(rtrim(number_format($shiftHours, 2, '.', ''), '0'), '.') . 'h' : null,
            'today_status' => $todayAttStatus,
        ];

        return view('trainer.workspace', compact(
            'tenant',
            'user',
            'trainer',
            'activeTab',
            'assignedMembers',
            'memberPayloads',
            'todaySessions',
            'upcomingScheduledSessions',
            'pendingSessions',
            'allSessions',
            'sessionDate',
            'weekStart',
            'weekEnd',
            'weekSessionDates',
            'todayCount',
            'todayCompletedCount',
            'todayScheduledCount',
            'pendingCount',
            'assignedCount',
            'completedTotalCount',
            'issueReportedCount',
            'thisMonthCompletedCount',
            'lastMonthCompletedCount',
            'thisMonthHours',
            'totalCoachingHours',
            'recentFeedbackSessions',
            'performanceMonths',
            'performanceMax',
            'eligiblePackages',
            'sessionStatus',
            'renewalAlerts',
            'averageRating',
            'totalRatingsCount',
            'workoutTemplates',
            'dietTemplates',
            'workoutPresets',
            'dietPresets',
            'myAttendanceDays',
            'myAttendanceSummary'
        ));
    }

    protected function resolveTrainer(User $user, ?Request $request = null): ?Trainer
    {
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        if (! $tenant) {
            return null;
        }

        $trainer = $user->trainerProfile()->where('tenant_id', $tenant->id)->first();
        // Gym Owner / Manager inspecting trainer workspace
        if (! $trainer && in_array($user->role, ['super_admin', 'gym_owner', 'gym_manager'])) {
            $trainerId = $request?->query('trainer_id') ?? $request?->input('trainer_id');
            if ($trainerId) {
                $trainer = Trainer::where('tenant_id', $tenant->id)->find($trainerId);
            }
            if (! $trainer) {
                $trainer = Trainer::where('tenant_id', $tenant->id)->first();
            }
        }

        return $trainer;
    }

    protected function scopeAssignedMembers(\Illuminate\Database\Eloquent\Builder $query, Trainer $trainer): void
    {
        $query->where('trainer_id', $trainer->id)
            ->orWhereHas('memberPtPackages', fn ($package) => $package
                ->where('tenant_id', $trainer->tenant_id)
                ->where('trainer_id', $trainer->id)
                ->where('status', 'ACTIVE')
                ->where('end_date', '>=', now()->toDateString()));
    }

    /**
     * Format an assigned PT member for the Trainer Workspace Alpine state and cards.
     *
     * @param  \Illuminate\Support\Collection<string, array<string, mixed>>  $defaultHealthQuestions
     * @return array<string, mixed>
     */
    protected function formatAssignedMemberPayload(Member $member, \Illuminate\Support\Collection $defaultHealthQuestions): array
    {
        $meta = $member->metadata ?? [];
        $measurements = $member->sortedMeasurements();
        $latestWeight = collect($measurements)->first(fn ($entry) => isset($entry['weight']) && is_numeric($entry['weight']) && $entry['weight'] > 0)['weight'] ?? ($meta['weight'] ?? null);
        $activePkg = $member->memberPtPackages->first();
        $hasRenewalDue = $activePkg && $activePkg->remaining_sessions <= 2;
        $initials = strtoupper(
            mb_substr((string) $member->first_name, 0, 1).mb_substr((string) ($member->last_name ?? ''), 0, 1)
        );

        return [
            'id' => $member->id,
            'name' => $member->full_name,
            'initials' => $initials,
            'code' => $member->member_code,
            'phone' => ! empty($member->phone) ? substr((string) $member->phone, 0, 3).' •••• '.substr((string) $member->phone, -3) : '',
            'raw_phone' => preg_replace('/[^0-9]/', '', (string) $member->phone),
            'branch' => $member->branch?->name ?? 'Main Branch',
            'has_renewal_due' => $hasRenewalDue,
            'latest_weight' => $latestWeight,
            'health_declaration' => $this->formatMemberHealthDeclaration($member, $defaultHealthQuestions),
            'active_workout' => $member->activeWorkoutPlan ? [
                'id' => $member->activeWorkoutPlan->id,
                'title' => $member->activeWorkoutPlan->title,
                'goal' => $member->activeWorkoutPlan->goal ?? 'general_fitness',
                'level' => $member->activeWorkoutPlan->level ?? 'intermediate',
                'exercises_count' => $member->activeWorkoutPlan->exercises ? $member->activeWorkoutPlan->exercises->count() : 0,
                'exercises' => $member->activeWorkoutPlan->exercises ? $member->activeWorkoutPlan->exercises->map(fn ($e): array => [
                    'day' => $e->day,
                    'name' => $e->exercise_name,
                    'sets' => $e->sets,
                    'tracking_type' => $e->tracking_type ?? 'reps',
                    'duration_seconds' => $e->duration_seconds,
                    'video_url' => $e->video_url,
                    'reps' => $e->reps,
                    'rest' => $e->rest_seconds,
                ])->values()->all() : [],
            ] : null,
            'active_diet' => $member->activeDietPlan ? [
                'id' => $member->activeDietPlan->id,
                'title' => $member->activeDietPlan->title,
                'calories' => $member->activeDietPlan->daily_calories,
                'protein' => $member->activeDietPlan->protein_grams,
                'carbs' => $member->activeDietPlan->carbs_grams,
                'fat' => $member->activeDietPlan->fat_grams,
                'guidelines' => $member->activeDietPlan->guidelines,
                'meals_count' => $member->activeDietPlan->meals ? $member->activeDietPlan->meals->count() : 0,
                'meals' => $member->activeDietPlan->meals ? $member->activeDietPlan->meals->map(fn ($ml): array => [
                    'type' => $ml->meal_type,
                    'time' => $ml->recommended_time ? substr((string) $ml->recommended_time, 0, 5) : '',
                    'name' => $ml->meal_name,
                    'description' => $ml->items_description,
                    'calories' => $ml->calories,
                    'protein' => $ml->protein_grams,
                    'carbs' => $ml->carbs_grams,
                    'fat' => $ml->fat_grams,
                ])->values()->all() : [],
            ] : null,
            'measurements' => array_slice($measurements, 0, 25),
            'active_packages' => $member->memberPtPackages->map(fn ($p): array => [
                'id' => $p->id,
                'name' => $p->package_name,
                'total' => $p->total_sessions,
                'used' => $p->used_sessions,
                'remaining' => $p->remaining_sessions,
                'days_remaining' => $p->days_remaining,
                'end_date' => $p->end_date ? $p->end_date->format('d M Y') : '',
            ])->values()->all(),
            'recent_sessions' => $member->ptSessions->map(fn ($s): array => [
                'date' => $s->session_date ? $s->session_date->format('d M Y') : '',
                'duration' => $s->duration_minutes,
                'focus' => $s->focus_area ?? 'PT Workout',
                'status' => $s->status,
            ])->values()->all(),
        ];
    }

    /**
     * Format member PAR-Q health declaration and medical history for trainer coaching safety.
     *
     * @param  \Illuminate\Support\Collection<string, array<string, mixed>>  $defaultHealthQuestions
     * @return array<string, mixed>
     */
    protected function formatMemberHealthDeclaration(Member $member, \Illuminate\Support\Collection $defaultHealthQuestions): array
    {
        $agreements = $member->relationLoaded('agreements') ? $member->agreements : collect();
        /** @var MemberAgreement|null $agreement */
        $agreement = $agreements->first(
            fn (MemberAgreement $ag): bool => $ag->health_declaration_accepted_at !== null || ! empty($ag->health_declaration_answers)
        ) ?? $agreements->first();

        $templateQuestions = collect($agreement?->template?->health_questions ?? [])->keyBy('id');
        $questionLookup = $defaultHealthQuestions->merge($templateQuestions);

        $formattedAnswers = [];
        $flaggedCount = 0;

        if ($agreement && is_array($agreement->health_declaration_answers)) {
            foreach ($agreement->health_declaration_answers as $questionId => $answerData) {
                $answerValue = strtolower((string) ($answerData['answer'] ?? 'no'));
                $isYes = $answerValue === 'yes';
                if ($isYes) {
                    $flaggedCount++;
                }

                $questionMeta = $questionLookup->get($questionId, []);
                $explanation = $answerData['explanation'] ?? $answerData['details'] ?? null;

                $formattedAnswers[] = [
                    'id' => (string) $questionId,
                    'question' => (string) ($answerData['question'] ?? $questionMeta['question'] ?? ucfirst(str_replace('_', ' ', (string) $questionId))),
                    'category' => (string) ($questionMeta['category'] ?? 'Health Check'),
                    'answer' => $answerValue,
                    'is_yes' => $isYes,
                    'explanation' => $explanation !== null && trim((string) $explanation) !== '' ? trim((string) $explanation) : null,
                ];
            }
        }

        // Surface flagged disclosures first so trainers see medical risks immediately.
        usort($formattedAnswers, fn (array $a, array $b): int => (int) $b['is_yes'] <=> (int) $a['is_yes']);

        $meta = $member->metadata ?? [];
        $medicalHistory = ! empty($meta['medical_history']) ? trim((string) $meta['medical_history']) : null;
        $hasConditions = (bool) ($agreement?->has_medical_conditions || $flaggedCount > 0);
        $flaggedSummary = collect($formattedAnswers)
            ->filter(fn (array $item): bool => $item['is_yes'])
            ->map(fn (array $item): string => $item['explanation'] ?: $item['category'])
            ->values()
            ->implode(' • ');

        return [
            'has_agreement' => (bool) $agreement,
            'status' => $agreement?->status,
            'has_medical_conditions' => $hasConditions,
            'requires_medical_review' => $agreement ? $agreement->requiresMedicalReview() : false,
            'accepted_at' => $agreement?->health_declaration_accepted_at?->format('d M Y'),
            'signed_at' => $agreement?->signed_at?->format('d M Y'),
            'medical_review_notes' => ! empty($agreement?->medical_review_notes) ? trim((string) $agreement->medical_review_notes) : null,
            'medical_history' => $medicalHistory,
            'flagged_count' => $flaggedCount,
            'flagged_summary' => $flaggedSummary !== '' ? $flaggedSummary : null,
            'answers' => $formattedAnswers,
        ];
    }

    protected function authorizeTrainerMember(User $user, int $memberId, ?Request $request = null): Member
    {
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $trainer = $this->resolveTrainer($user, $request);

        abort_unless($tenant, 403);

        $memberQuery = Member::where('tenant_id', $tenant->id)->where('id', $memberId);
        if (! in_array($user->role, ['super_admin', 'gym_owner', 'gym_manager'])) {
            abort_unless($trainer && (int) $trainer->tenant_id === (int) $tenant->id, 403);
            $memberQuery->where(fn ($q) => $this->scopeAssignedMembers($q, $trainer));
        }

        return $memberQuery->firstOrFail();
    }

    /**
     * Measurement-only access; never reuse this scope for plans, PT or payments.
     */
    protected function measurementMembers(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $user = $request->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        abort_unless($tenant && $user->role === 'trainer', 403);
        $trainer = $this->resolveTrainer($user, $request);
        abort_unless($trainer && (int) $trainer->tenant_id === (int) $tenant->id, 403);

        $query = Member::query()->where('tenant_id', $tenant->id);
        // Keep the existing global branch scope; when no branch is selected,
        // restrict to explicitly authorized branches or the trainer's own branch.
        if (! TenantContext::branchId()) {
            $branches = $user->branches()->where('branches.tenant_id', $tenant->id)->pluck('branches.id');
            if ($trainer->branch_id) {
                $branches->push($trainer->branch_id);
            }
            $query->whereIn('branch_id', $branches->unique()->values());
        } else {
            $branchId = TenantContext::branchId();
            abort_unless((int) $trainer->branch_id === (int) $branchId ||
                $user->branches()->where('branches.tenant_id', $tenant->id)->where('branches.id', $branchId)->exists(), 403);
            $query->where('branch_id', $branchId);
        }
        return $query;
    }

    public function searchMeasurementMembers(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => 'nullable|string|max:100']);
        $term = trim($validated['q'] ?? '');
        $query = $this->measurementMembers($request);
        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                foreach (preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    $q->where(fn ($part) => $part->where('first_name', 'like', '%'.$word.'%')
                        ->orWhere('last_name', 'like', '%'.$word.'%')
                        ->orWhere('member_code', 'like', '%'.$word.'%'));
                }
            });
        }
        $members = $query->orderBy('first_name')->orderBy('last_name')->orderBy('id')
            ->paginate(25, ['id', 'first_name', 'last_name', 'member_code']);
        return response()->json([
            'members' => $members->getCollection()->map(fn ($member) => [
                'id' => $member->id, 'name' => $member->full_name, 'code' => $member->member_code,
            ])->values(),
            'has_more' => $members->hasMorePages(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function storeMeasurement(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate(array_merge(Member::measurementValidationRules(false), [
            'date' => 'required|date|before_or_equal:today',
            'weight' => 'required|numeric|gt:0|max:500',
            'height' => 'nullable|numeric|gt:50|max:300',
            'custom_metrics' => 'nullable|array|max:30',
            'custom_metrics.*.name' => 'nullable|string|max:100',
            'custom_metrics.*.value' => 'nullable|string|max:100',
        ]));
        if (!empty($validated['height'])) {
            $validated['bmi'] = round((float) $validated['weight'] / pow((float) $validated['height'] / 100, 2), 1);
        }

        return DB::transaction(function () use ($request, $user, $id, $validated): JsonResponse {
            // A dedicated write path returns no medical history for unassigned clients.
            $allMemberMode = $request->routeIs('trainer.measurements.store');
            $member = $allMemberMode
                ? $this->measurementMembers($request)->lockForUpdate()->findOrFail($id)
                : $this->authorizeTrainerMember($user, $id, $request);
            if (! $allMemberMode) {
                $member = Member::where('tenant_id', $member->tenant_id)->lockForUpdate()->findOrFail($id);
            }
            $result = $member->recordMeasurement($validated, $user->name);
            $entryDate = $result['entry']['date'];
            ActivityLog::log('measurement_logged', "Logged body measurements for member {$member->full_name} for date {$entryDate}", $member);

            return response()->json([
                'success' => true,
                'message' => 'Measurement logged successfully!',
                'measurement' => $result['entry'],
                ...($allMemberMode ? [] : ['measurements' => $result['measurements']]),
            ]);
        });
    }

    public function deleteMeasurement(Request $request, int $id, string $measurementId): JsonResponse
    {
        $user = auth()->user();
        $member = $this->authorizeTrainerMember($user, $id, $request);

        $meta = $member->metadata ?? [];
        $measurements = $member->sortedMeasurements();

        $measurements = array_values(array_filter($measurements, fn ($m) => ($m['id'] ?? '') !== $measurementId));

        foreach (['weight', 'height'] as $metric) {
            $latest = collect($measurements)->first(fn ($entry) => isset($entry[$metric]) && is_numeric($entry[$metric]) && $entry[$metric] > 0);
            if ($latest) $meta[$metric] = $latest[$metric];
            else unset($meta[$metric]);
        }

        $meta['measurements'] = $measurements;
        $member->metadata = $meta;
        $member->save();

        ActivityLog::log('measurement_deleted', "Deleted a body measurement log for member {$member->full_name}", $member);

        return response()->json([
            'success' => true,
            'message' => 'Measurement removed successfully!',
            'measurements' => $measurements,
        ]);
    }

    public function assignWorkout(Request $request, int $id): JsonResponse
    {
        $user = auth()->user();
        $member = $this->authorizeTrainerMember($user, $id, $request);
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $trainer = $this->resolveTrainer($user, $request);

        $request->validate([
            'title' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
            'exercises' => 'sometimes|array|min:1|max:140',
            'exercises.*.name' => 'required|string|max:255',
            'exercises.*.day' => 'required|in:monday,tuesday,wednesday,thursday,friday,saturday,sunday,day_1,day_2,day_3,day_4,day_5,day_6,day_7',
            'exercises.*.sets' => 'required|integer|min:1|max:100',
            'exercises.*.reps' => 'nullable|string|max:50',
            'exercises.*.tracking_type' => 'sometimes|in:reps,time',
            'exercises.*.duration_seconds' => 'nullable|required_if:exercises.*.tracking_type,time|integer|min:1|max:86400',
            'exercises.*.rest' => 'nullable|integer|min:0|max:3600',
            'exercises.*.weight' => 'nullable|string|max:50',
            'exercises.*.notes' => 'nullable|string|max:2000',
            'exercises.*.video_url' => 'nullable|url:http,https|max:2048',
        ]);

        $presetId = $request->input('preset_id');
        $templateId = $request->input('template_id');
        $title = trim((string) $request->input('title', ''));
        $goal = $this->normalizeWorkoutGoal($request->input('goal', 'general_fitness'));
        $level = $this->normalizeWorkoutLevel($request->input('level', 'intermediate'));
        $notes = trim((string) $request->input('notes', ''));

        $presets = $this->getWorkoutPresets();

        if (empty($title)) {
            if ($presetId && isset($presets[$presetId])) {
                $title = $presets[$presetId]['title'];
            } else {
                $title = 'Custom Workout Routine';
            }
        }

        return DB::transaction(function () use ($request, $tenant, $member, $trainer, $title, $goal, $level, $notes, $presetId, $templateId, $presets): JsonResponse {
            $newPlan = WorkoutPlan::create([
                'tenant_id' => $tenant->id,
                'member_id' => $member->id,
                'trainer_id' => $trainer?->id,
                'title' => $title,
                'goal' => $goal,
                'level' => $level,
                'start_date' => now()->toDateString(),
                'is_template' => false,
                'notes' => $notes,
            ]);

            $customExercises = $request->input('exercises', []);
            $allowedDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'day_1', 'day_2', 'day_3', 'day_4', 'day_5', 'day_6', 'day_7'];

            // 1. If dynamic exercise list was sent from mobile builder
            if (! empty($customExercises) && is_array($customExercises)) {
                $sort = 1;
                foreach ($customExercises as $ex) {
                    $name = trim((string) ($ex['name'] ?? $ex['exercise_name'] ?? ''));
                    if (empty($name)) {
                        continue;
                    }
                    $day = strtolower(trim((string) ($ex['day'] ?? 'day_1')));
                    if (! in_array($day, $allowedDays)) {
                        $day = 'day_1';
                    }
                    $newPlan->exercises()->create([
                        'day' => $day,
                        'exercise_name' => $name,
                        'tracking_type' => $ex['tracking_type'] ?? 'reps',
                        'duration_seconds' => ($ex['tracking_type'] ?? 'reps') === 'time' ? $ex['duration_seconds'] : null,
                        'video_url' => $ex['video_url'] ?? null,
                        'sets' => max(1, (int) ($ex['sets'] ?? 3)),
                        'reps' => trim((string) ($ex['reps'] ?? '10-12')),
                        'weight' => ! empty($ex['weight']) ? trim((string) $ex['weight']) : null,
                        'rest_seconds' => max(0, (int) ($ex['rest'] ?? $ex['rest_seconds'] ?? 60)),
                        'notes' => ! empty($ex['notes']) ? trim((string) $ex['notes']) : null,
                        'sort_order' => $sort++,
                    ]);
                }
            }
            // 2. Otherwise if built-in preset was selected
            elseif ($presetId && isset($presets[$presetId])) {
                foreach ($presets[$presetId]['exercises'] as $ex) {
                    $newPlan->exercises()->create($ex);
                }
            }
            // 3. Otherwise if DB template was selected
            elseif ($templateId) {
                $template = WorkoutPlan::where('tenant_id', $tenant->id)
                    ->where('is_template', true)
                    ->with('exercises')
                    ->find($templateId);

                if ($template) {
                    foreach ($template->exercises as $ex) {
                        $exData = $ex->toArray();
                        unset($exData['id'], $exData['workout_plan_id'], $exData['created_at'], $exData['updated_at']);
                        $newPlan->exercises()->create($exData);
                    }
                }
            }

            $newPlan->load('exercises');
            if ($newPlan->exercises->isEmpty()) throw ValidationException::withMessages(['exercises' => 'Select a valid template or add at least one exercise.']);

            return response()->json([
                'success' => true,
                'message' => "Workout plan '{$newPlan->title}' assigned to {$member->full_name}!",
                'plan' => [
                    'id' => $newPlan->id,
                    'title' => $newPlan->title,
                    'goal' => $newPlan->goal,
                    'level' => $newPlan->level,
                    'exercises_count' => $newPlan->exercises->count(),
                    'exercises' => $newPlan->exercises->map(fn ($e) => [
                        'day' => $e->day,
                        'name' => $e->exercise_name,
                        'sets' => $e->sets,
                        'tracking_type' => $e->tracking_type ?? 'reps',
                        'duration_seconds' => $e->duration_seconds,
                        'video_url' => $e->video_url,
                        'reps' => $e->reps,
                        'rest' => $e->rest_seconds,
                        'notes' => $e->notes,
                    ]),
                ],
            ]);
        });
    }

    public function assignDiet(Request $request, int $id): JsonResponse
    {
        $user = auth()->user();
        $member = $this->authorizeTrainerMember($user, $id, $request);
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $trainer = $this->resolveTrainer($user, $request);

        $request->validate([
            'title' => 'nullable|string|max:255', 'guidelines' => 'nullable|string|max:5000',
            'daily_calories' => 'nullable|integer|min:0|max:10000',
            'protein_grams' => 'nullable|integer|min:0|max:2000',
            'carbs_grams' => 'nullable|integer|min:0|max:2000',
            'fat_grams' => 'nullable|integer|min:0|max:2000',
            'meals' => 'nullable|array|max:60', 'meals.*' => 'array',
            'meals.*.name' => 'nullable|string|max:255', 'meals.*.meal_name' => 'nullable|string|max:255',
            'meals.*.description' => 'nullable|string|max:5000', 'meals.*.items_description' => 'nullable|string|max:5000',
            'meals.*.type' => 'nullable|string|max:50', 'meals.*.meal_type' => 'nullable|string|max:50',
            'meals.*.time' => 'nullable|date_format:H:i', 'meals.*.recommended_time' => 'nullable|date_format:H:i',
            'meals.*.calories' => 'nullable|integer|min:0|max:10000',
            'meals.*.protein' => 'nullable|integer|min:0|max:2000', 'meals.*.protein_grams' => 'nullable|integer|min:0|max:2000',
            'meals.*.carbs' => 'nullable|integer|min:0|max:2000', 'meals.*.carbs_grams' => 'nullable|integer|min:0|max:2000',
            'meals.*.fat' => 'nullable|integer|min:0|max:2000', 'meals.*.fat_grams' => 'nullable|integer|min:0|max:2000',
        ]);
        $presetId = $request->input('preset_id');
        $templateId = $request->input('template_id');
        $title = trim((string) $request->input('title', ''));
        $calories = (int) $request->input('daily_calories', 2000);
        $protein = (int) $request->input('protein_grams', 130);
        $carbs = (int) $request->input('carbs_grams', 200);
        $fat = (int) $request->input('fat_grams', 60);
        $guidelines = trim((string) $request->input('guidelines', ''));

        $presets = $this->getDietPresets();

        if (empty($title)) {
            if ($presetId && isset($presets[$presetId])) {
                $title = $presets[$presetId]['title'];
            } else {
                $title = 'Custom Nutrition Blueprint';
            }
        }

        return DB::transaction(function () use ($request, $tenant, $member, $trainer, $title, $calories, $protein, $carbs, $fat, $guidelines, $presetId, $templateId, $presets) {
        $newPlan = DietPlan::create([
            'tenant_id' => $tenant->id,
            'member_id' => $member->id,
            'trainer_id' => $trainer?->id,
            'title' => $title,
            'daily_calories' => $calories,
            'protein_grams' => $protein,
            'carbs_grams' => $carbs,
            'fat_grams' => $fat,
            'start_date' => now()->toDateString(),
            'is_template' => false,
            'guidelines' => $guidelines,
        ]);

        $customMeals = $request->input('meals', []);
        $allowedMealTypes = ['breakfast', 'morning_snack', 'lunch', 'evening_snack', 'dinner', 'post_workout'];

        // 1. If dynamic food / meals list was sent from mobile builder
        if (! empty($customMeals) && is_array($customMeals)) {
            $sort = 1;
            foreach ($customMeals as $m) {
                $mealName = trim((string) ($m['name'] ?? $m['meal_name'] ?? ''));
                $foodDesc = trim((string) ($m['description'] ?? $m['items_description'] ?? ''));
                if (empty($mealName) && empty($foodDesc)) {
                    continue;
                }
                if (empty($mealName)) {
                    $mealName = 'Meal ' . $sort;
                }
                if (empty($foodDesc)) {
                    $foodDesc = $mealName;
                }

                $type = strtolower(trim((string) ($m['type'] ?? $m['meal_type'] ?? 'breakfast')));
                if (! in_array($type, $allowedMealTypes)) {
                    $type = 'breakfast';
                }

                $time = ! empty($m['time'] ?? $m['recommended_time'] ?? null) ? trim((string) ($m['time'] ?? $m['recommended_time'])) : null;
                if ($time && strlen($time) === 5) {
                    $time .= ':00';
                }

                $newPlan->meals()->create([
                    'meal_type' => $type,
                    'recommended_time' => $time,
                    'meal_name' => $mealName,
                    'items_description' => $foodDesc,
                    'calories' => isset($m['calories']) && $m['calories'] !== '' ? (int) $m['calories'] : null,
                    'protein_grams' => isset($m['protein']) && $m['protein'] !== '' ? (int) $m['protein'] : (isset($m['protein_grams']) ? (int) $m['protein_grams'] : null),
                    'carbs_grams' => isset($m['carbs']) && $m['carbs'] !== '' ? (int) $m['carbs'] : (isset($m['carbs_grams']) ? (int) $m['carbs_grams'] : null),
                    'fat_grams' => isset($m['fat']) && $m['fat'] !== '' ? (int) $m['fat'] : (isset($m['fat_grams']) ? (int) $m['fat_grams'] : null),
                    'sort_order' => $sort++,
                ]);
            }
        }
        // 2. Otherwise if built-in preset was selected
        elseif ($presetId && isset($presets[$presetId])) {
            foreach ($presets[$presetId]['meals'] as $meal) {
                $newPlan->meals()->create($meal);
            }
        }
        // 3. Otherwise if DB template was selected
        elseif ($templateId) {
            $template = DietPlan::where('tenant_id', $tenant->id)
                ->where('is_template', true)
                ->with('meals')
                ->find($templateId);

            if ($template) {
                foreach ($template->meals as $meal) {
                    $newPlan->meals()->create([
                        'meal_type' => $meal->meal_type,
                        'recommended_time' => $meal->recommended_time,
                        'meal_name' => $meal->meal_name,
                        'items_description' => $meal->items_description,
                        'calories' => $meal->calories,
                        'protein_grams' => $meal->protein_grams,
                        'carbs_grams' => $meal->carbs_grams,
                        'fat_grams' => $meal->fat_grams,
                        'sort_order' => $meal->sort_order,
                    ]);
                }
            }
        }

        $newPlan->load('meals');
        if ($newPlan->meals->isEmpty()) throw ValidationException::withMessages(['meals' => 'Select a valid template or add at least one meal.']);

        return response()->json([
            'success' => true,
            'message' => "Diet plan '{$newPlan->title}' assigned to {$member->full_name}!",
            'plan' => [
                'id' => $newPlan->id,
                'title' => $newPlan->title,
                'daily_calories' => $newPlan->daily_calories,
                'protein_grams' => $newPlan->protein_grams,
                'carbs_grams' => $newPlan->carbs_grams,
                'fat_grams' => $newPlan->fat_grams,
                'meals_count' => $newPlan->meals->count(),
                'meals' => $newPlan->meals->map(fn ($m) => [
                    'type' => $m->meal_type,
                    'time' => $m->recommended_time ? substr((string) $m->recommended_time, 0, 5) : '',
                    'name' => $m->meal_name,
                    'description' => $m->items_description,
                    'calories' => $m->calories,
                    'protein' => $m->protein_grams,
                    'carbs' => $m->carbs_grams,
                    'fat' => $m->fat_grams,
                ]),
            ],
        ]);
        });
    }

    public function removeWorkoutPlan(Request $request, int $id): JsonResponse
    {
        $user = auth()->user();
        $member = $this->authorizeTrainerMember($user, $id, $request);

        $plan = WorkoutPlan::where('tenant_id', $member->tenant_id)->where('member_id', $member->id)
            ->where('is_template', false)->latest('id')->first();
        if ($plan) $plan->update(['end_date' => now()->subDay()->toDateString()]);

        return response()->json([
            'success' => true,
            'message' => "Workout plan unassigned from {$member->full_name}.",
        ]);
    }

    public function removeDietPlan(Request $request, int $id): JsonResponse
    {
        $user = auth()->user();
        $member = $this->authorizeTrainerMember($user, $id, $request);

        $plan = DietPlan::where('tenant_id', $member->tenant_id)->where('member_id', $member->id)
            ->where('is_template', false)->latest('id')->first();
        if ($plan) $plan->update(['end_date' => now()->subDay()->toDateString()]);

        return response()->json([
            'success' => true,
            'message' => "Diet plan unassigned from {$member->full_name}.",
        ]);
    }

    /**
     * Map arbitrary goal string to strictly allowed workout_plans.goal enum values:
     * 'weight_loss', 'muscle_gain', 'endurance', 'general_fitness', 'flexibility'
     */
    protected function normalizeWorkoutGoal(?string $goal): string
    {
        $goal = strtolower(trim((string) $goal));

        return match ($goal) {
            'fat_loss', 'weight_loss', 'cutting', 'weight loss', 'fat loss & toning' => 'weight_loss',
            'muscle_gain', 'hypertrophy', 'muscle hypertrophy', 'bulking', 'muscle gain', 'strength', 'strength & conditioning' => 'muscle_gain',
            'endurance', 'cardio', 'stamina' => 'endurance',
            'flexibility', 'mobility', 'yoga', 'mobility & posture' => 'flexibility',
            default => 'general_fitness',
        };
    }

    /**
     * Map arbitrary level string to strictly allowed workout_plans.level enum values:
     * 'beginner', 'intermediate', 'advanced'
     */
    protected function normalizeWorkoutLevel(?string $level): string
    {
        $level = strtolower(trim((string) $level));

        return match ($level) {
            'advanced', 'pro', 'expert' => 'advanced',
            'beginner', 'novice', 'entry' => 'beginner',
            default => 'intermediate',
        };
    }

    /**
     * Pre-built battle-tested gym workout splits
     */
    protected function getWorkoutPresets(): array
    {
        return [
            'ppl_4day' => [
                'id' => 'ppl_4day',
                'title' => '4-Day Push / Pull / Legs Split',
                'badge' => 'Most Popular',
                'goal' => 'muscle_gain',
                'goal_label' => 'Muscle Hypertrophy',
                'level' => 'intermediate',
                'summary' => '4 days/week • Chest, Back, Legs & Shoulders with progressive volume',
                'exercises' => [
                    ['day' => 'day_1', 'exercise_name' => 'Barbell Bench Press', 'sets' => 4, 'reps' => '8-10', 'rest_seconds' => 90, 'notes' => 'Push: Chest Flat', 'sort_order' => 1],
                    ['day' => 'day_1', 'exercise_name' => 'Incline Dumbbell Press', 'sets' => 3, 'reps' => '10-12', 'rest_seconds' => 60, 'notes' => 'Push: Upper Chest', 'sort_order' => 2],
                    ['day' => 'day_1', 'exercise_name' => 'Cable Triceps Pushdown', 'sets' => 3, 'reps' => '12-15', 'rest_seconds' => 60, 'notes' => 'Push: Triceps', 'sort_order' => 3],
                    ['day' => 'day_2', 'exercise_name' => 'Barbell Bent-Over Row', 'sets' => 4, 'reps' => '8-10', 'rest_seconds' => 90, 'notes' => 'Pull: Mid Back', 'sort_order' => 4],
                    ['day' => 'day_2', 'exercise_name' => 'Lat Pulldown (Wide Grip)', 'sets' => 3, 'reps' => '10-12', 'rest_seconds' => 60, 'notes' => 'Pull: Lats', 'sort_order' => 5],
                    ['day' => 'day_2', 'exercise_name' => 'Barbell Bicep Curls', 'sets' => 3, 'reps' => '10-12', 'rest_seconds' => 60, 'notes' => 'Pull: Biceps', 'sort_order' => 6],
                    ['day' => 'day_3', 'exercise_name' => 'Barbell Back Squat', 'sets' => 4, 'reps' => '8-10', 'rest_seconds' => 120, 'notes' => 'Legs: Quads & Glutes', 'sort_order' => 7],
                    ['day' => 'day_3', 'exercise_name' => 'Romanian Deadlift', 'sets' => 3, 'reps' => '10-12', 'rest_seconds' => 90, 'notes' => 'Legs: Hamstrings', 'sort_order' => 8],
                    ['day' => 'day_3', 'exercise_name' => 'Standing Calf Raises', 'sets' => 4, 'reps' => '15', 'rest_seconds' => 45, 'notes' => 'Legs: Calves', 'sort_order' => 9],
                    ['day' => 'day_4', 'exercise_name' => 'Overhead Military Press', 'sets' => 4, 'reps' => '8-10', 'rest_seconds' => 90, 'notes' => 'Shoulders & Core', 'sort_order' => 10],
                    ['day' => 'day_4', 'exercise_name' => 'Dumbbell Lateral Raise', 'sets' => 4, 'reps' => '12-15', 'rest_seconds' => 45, 'notes' => 'Side Delts', 'sort_order' => 11],
                    ['day' => 'day_4', 'exercise_name' => 'Hanging Leg Raises', 'sets' => 3, 'reps' => '15', 'rest_seconds' => 45, 'notes' => 'Core & Lower Abs', 'sort_order' => 12],
                ],
            ],
            'fat_loss_3day' => [
                'id' => 'fat_loss_3day',
                'title' => '3-Day Fat Loss & Metabolic Circuit',
                'badge' => 'High Burn',
                'goal' => 'weight_loss',
                'goal_label' => 'Fat Loss & Conditioning',
                'level' => 'beginner',
                'summary' => '3 days/week • High calorie burn, metabolic circuits & active core',
                'exercises' => [
                    ['day' => 'day_1', 'exercise_name' => 'Goblet Squats', 'sets' => 3, 'reps' => '15', 'rest_seconds' => 45, 'notes' => 'Full Body HIIT', 'sort_order' => 1],
                    ['day' => 'day_1', 'exercise_name' => 'Push-Ups (or Knee Push-Ups)', 'sets' => 3, 'reps' => '12-15', 'rest_seconds' => 45, 'notes' => 'Chest & Core', 'sort_order' => 2],
                    ['day' => 'day_1', 'exercise_name' => 'Mountain Climbers', 'sets' => 3, 'reps' => '40 sec', 'rest_seconds' => 30, 'notes' => 'Cardio Circuit', 'sort_order' => 3],
                    ['day' => 'day_2', 'exercise_name' => 'Kettlebell Swings', 'sets' => 4, 'reps' => '15', 'rest_seconds' => 45, 'notes' => 'Posterior Chain', 'sort_order' => 4],
                    ['day' => 'day_2', 'exercise_name' => 'Dumbbell Renegade Rows', 'sets' => 3, 'reps' => '10 each', 'rest_seconds' => 45, 'notes' => 'Back & Core Stability', 'sort_order' => 5],
                    ['day' => 'day_2', 'exercise_name' => 'Jump Rope / High Knees', 'sets' => 4, 'reps' => '45 sec', 'rest_seconds' => 30, 'notes' => 'High Intensity Cardio', 'sort_order' => 6],
                    ['day' => 'day_3', 'exercise_name' => 'Walking Dumbbell Lunges', 'sets' => 3, 'reps' => '12 each', 'rest_seconds' => 45, 'notes' => 'Lower Body Conditioning', 'sort_order' => 7],
                    ['day' => 'day_3', 'exercise_name' => 'Dumbbell Shoulder Press', 'sets' => 3, 'reps' => '12', 'rest_seconds' => 45, 'notes' => 'Shoulders & Triceps', 'sort_order' => 8],
                    ['day' => 'day_3', 'exercise_name' => 'Forearm Plank Hold', 'sets' => 3, 'reps' => '45 sec', 'rest_seconds' => 30, 'notes' => 'Isometric Core', 'sort_order' => 9],
                ],
            ],
            'strength_3day' => [
                'id' => 'strength_3day',
                'title' => '3-Day Full Body Strength & Power',
                'badge' => 'Pure Strength',
                'goal' => 'muscle_gain',
                'goal_label' => 'Strength & Power',
                'level' => 'advanced',
                'summary' => '3 days/week • Heavy compound lifts (Squat, Deadlift, Bench Press)',
                'exercises' => [
                    ['day' => 'day_1', 'exercise_name' => 'Barbell Back Squat', 'sets' => 5, 'reps' => '5', 'rest_seconds' => 180, 'notes' => 'Heavy Squat Day', 'sort_order' => 1],
                    ['day' => 'day_1', 'exercise_name' => 'Standing Overhead Press', 'sets' => 5, 'reps' => '5', 'rest_seconds' => 120, 'notes' => 'Heavy Press Day', 'sort_order' => 2],
                    ['day' => 'day_2', 'exercise_name' => 'Conventional Deadlift', 'sets' => 5, 'reps' => '5', 'rest_seconds' => 180, 'notes' => 'Heavy Pull Day', 'sort_order' => 3],
                    ['day' => 'day_2', 'exercise_name' => 'Weighted Pull-Ups', 'sets' => 4, 'reps' => '6-8', 'rest_seconds' => 120, 'notes' => 'Upper Pull Day', 'sort_order' => 4],
                    ['day' => 'day_3', 'exercise_name' => 'Flat Barbell Bench Press', 'sets' => 5, 'reps' => '5', 'rest_seconds' => 180, 'notes' => 'Heavy Chest Day', 'sort_order' => 5],
                    ['day' => 'day_3', 'exercise_name' => 'Barbell Pendlay Rows', 'sets' => 5, 'reps' => '5', 'rest_seconds' => 120, 'notes' => 'Horizontal Pull Day', 'sort_order' => 6],
                ],
            ],
        ];
    }

    /**
     * Pre-built high-performance diet blueprints
     */
    protected function getDietPresets(): array
    {
        return [
            'muscle_gain_2400' => [
                'id' => 'muscle_gain_2400',
                'title' => 'High Protein Muscle Gain (2,400 kcal)',
                'badge' => 'Bulking & Mass',
                'daily_calories' => 2400,
                'protein_grams' => 160,
                'carbs_grams' => 260,
                'fat_grams' => 65,
                'guidelines' => 'Drink at least 3.5L of water daily. Ensure 7-8 hours of quality sleep for muscular hypertrophy.',
                'meals' => [
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:00:00', 'meal_name' => 'Meal 1: Power Breakfast', 'items_description' => '3 whole eggs + 2 egg whites omelet, 2 slices whole wheat toast, 1 banana, black coffee', 'calories' => 520, 'protein_grams' => 34, 'carbs_grams' => 52, 'fat_grams' => 18, 'sort_order' => 1],
                    ['meal_type' => 'morning_snack', 'recommended_time' => '11:00:00', 'meal_name' => 'Meal 2: Mid-Morning Fuel', 'items_description' => '1 scoop Whey Protein in water/milk, 30g almonds & walnuts', 'calories' => 340, 'protein_grams' => 30, 'carbs_grams' => 10, 'fat_grams' => 20, 'sort_order' => 2],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:30:00', 'meal_name' => 'Meal 3: Lean Protein Lunch', 'items_description' => '150g grilled chicken breast (or 150g paneer), 1.5 cup brown rice, 1 bowl yellow dal, fresh green salad', 'calories' => 680, 'protein_grams' => 48, 'carbs_grams' => 85, 'fat_grams' => 16, 'sort_order' => 3],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:00:00', 'meal_name' => 'Meal 4: Pre-Workout Snack', 'items_description' => '2 multigrain toasts with 2 tbsp peanut butter, 1 apple', 'calories' => 310, 'protein_grams' => 12, 'carbs_grams' => 45, 'fat_grams' => 9, 'sort_order' => 4],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:30:00', 'meal_name' => 'Meal 5: Recovery Dinner', 'items_description' => '150g grilled fish / paneer bhurji, 2 multigrain rotis, 1 bowl steamed broccoli & cucumbers, 1 cup curd', 'calories' => 550, 'protein_grams' => 36, 'carbs_grams' => 68, 'fat_grams' => 14, 'sort_order' => 5],
                ],
            ],
            'fat_loss_1600' => [
                'id' => 'fat_loss_1600',
                'title' => 'Calorie Deficit Fat Loss (1,600 kcal)',
                'badge' => 'Cutting & Shred',
                'daily_calories' => 1600,
                'protein_grams' => 140,
                'carbs_grams' => 140,
                'fat_grams' => 45,
                'guidelines' => 'Avoid sugary beverages and refined oils. Prioritize green vegetables and lean proteins at each meal.',
                'meals' => [
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:30:00', 'meal_name' => 'Meal 1: Lean Breakfast', 'items_description' => '4 egg whites scrambled with baby spinach, tomatoes and mushrooms, 1 slice multigrain toast, green tea', 'calories' => 280, 'protein_grams' => 26, 'carbs_grams' => 22, 'fat_grams' => 8, 'sort_order' => 1],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:00:00', 'meal_name' => 'Meal 2: Shred Lunch', 'items_description' => '150g grilled lemon chicken / boiled soya chunks, large bowl tossed cucumber tomato salad, 1 phulka', 'calories' => 480, 'protein_grams' => 44, 'carbs_grams' => 42, 'fat_grams' => 12, 'sort_order' => 2],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:00:00', 'meal_name' => 'Meal 3: Metabolic Snack', 'items_description' => '1 scoop whey isolate with water or 1 bowl boiled sprouted moong chaat with lemon', 'calories' => 220, 'protein_grams' => 26, 'carbs_grams' => 18, 'fat_grams' => 4, 'sort_order' => 3],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:00:00', 'meal_name' => 'Meal 4: Light Dinner', 'items_description' => 'Hot vegetable clear soup, 120g stir-fry tofu / chicken with bell peppers & mushrooms, cucumbers', 'calories' => 420, 'protein_grams' => 34, 'carbs_grams' => 32, 'fat_grams' => 14, 'sort_order' => 4],
                    ['meal_type' => 'post_workout', 'recommended_time' => '22:00:00', 'meal_name' => 'Meal 5: Night Fuel', 'items_description' => '1 cup warm unsweetened almond milk / skimmed milk with a pinch of turmeric', 'calories' => 200, 'protein_grams' => 10, 'carbs_grams' => 12, 'fat_grams' => 7, 'sort_order' => 5],
                ],
            ],
            'pure_veg_2000' => [
                'id' => 'pure_veg_2000',
                'title' => 'Pure Veg High Protein (2,000 kcal)',
                'badge' => '100% Vegetarian',
                'daily_calories' => 2000,
                'protein_grams' => 130,
                'carbs_grams' => 220,
                'fat_grams' => 55,
                'guidelines' => 'Ensure a protein source (paneer, soya, dal, curd) in every single meal. Stay well hydrated.',
                'meals' => [
                    ['meal_type' => 'breakfast', 'recommended_time' => '08:30:00', 'meal_name' => 'Meal 1: Paneer Besan Chilla', 'items_description' => '2 besan chillas stuffed with 75g crumbled low-fat paneer, green mint coriander chutney', 'calories' => 440, 'protein_grams' => 26, 'carbs_grams' => 42, 'fat_grams' => 18, 'sort_order' => 1],
                    ['meal_type' => 'morning_snack', 'recommended_time' => '11:30:00', 'meal_name' => 'Meal 2: Protein Shake / Chana', 'items_description' => '1 scoop plant/whey protein or 1 tall glass chilled buttermilk with 40g roasted chana', 'calories' => 250, 'protein_grams' => 24, 'carbs_grams' => 22, 'fat_grams' => 6, 'sort_order' => 2],
                    ['meal_type' => 'lunch', 'recommended_time' => '13:30:00', 'meal_name' => 'Meal 3: Wholesome Veg Thali', 'items_description' => '100g low fat paneer curry, 1 large bowl thick moong dal, 2 whole wheat rotis, cucumber carrot salad', 'calories' => 580, 'protein_grams' => 36, 'carbs_grams' => 72, 'fat_grams' => 16, 'sort_order' => 3],
                    ['meal_type' => 'evening_snack', 'recommended_time' => '17:30:00', 'meal_name' => 'Meal 4: Sprout Power Bowl', 'items_description' => '1 bowl boiled sprouts chaat with chopped onions, tomatoes, lemon and pomegranate', 'calories' => 220, 'protein_grams' => 14, 'carbs_grams' => 36, 'fat_grams' => 3, 'sort_order' => 4],
                    ['meal_type' => 'dinner', 'recommended_time' => '20:30:00', 'meal_name' => 'Meal 5: Soya & Quinoa Bowl', 'items_description' => 'Soya chunks gravy (50g dry soya cooked with tomatoes & onion), 1 small bowl quinoa or 2 rotis, 1 cup Greek curd', 'calories' => 510, 'protein_grams' => 30, 'carbs_grams' => 58, 'fat_grams' => 12, 'sort_order' => 5],
                ],
            ],
        ];
    }

    /**
     * Schedule an upcoming PT session slot for an assigned client.
     */
    public function scheduleSession(Request $request): JsonResponse
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $trainer = $this->resolveTrainer($user, $request);

        if (! $tenant || ! $trainer) {
            return response()->json(['success' => false, 'message' => 'Trainer profile not found.'], 403);
        }

        $validated = $request->validate([
            'member_id' => 'required|integer|exists:members,id',
            'member_pt_package_id' => 'required|integer|exists:member_pt_packages,id',
            'session_date' => 'required|date|after_or_equal:today',
            'start_time' => 'required|date_format:H:i',
            'duration_minutes' => 'required|integer|min:15|max:180',
            'focus_area' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:500',
        ]);

        $member = $this->authorizeTrainerMember($user, (int) $validated['member_id'], $request);

        return DB::transaction(function () use ($tenant, $trainer, $member, $validated, $user) {
        // Serialize trainer scheduling and package reservations.
        Trainer::where('tenant_id', $tenant->id)->whereKey($trainer->id)->lockForUpdate()->firstOrFail();
        $member = Member::where('tenant_id', $tenant->id)->whereKey($member->id)->lockForUpdate()->firstOrFail();
        $date = Carbon::parse($validated['session_date'])->toDateString();
        $start = Carbon::parse($date . ' ' . $validated['start_time']);
        $end = $start->copy()->addMinutes($validated['duration_minutes']);
        if ($start->lt(now()) || $end->toDateString() !== $date) {
            throw ValidationException::withMessages(['start_time' => 'Select a future time within the same day.']);
        }
        $package = MemberPtPackage::where('tenant_id', $tenant->id)->where('member_id', $member->id)
            ->where(fn ($q) => $q->where('trainer_id', $trainer->id)->orWhereNull('trainer_id'))
            ->where('status', 'ACTIVE')->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
            ->lockForUpdate()->find($validated['member_pt_package_id']);
        if (!$package) throw ValidationException::withMessages(['member_pt_package_id' => 'Package is not valid on the selected session date.']);
        $reserved = PtSession::where('tenant_id', $tenant->id)->where('member_pt_package_id', $package->id)
            ->where(fn ($q) => $q->where('status', 'SCHEDULED')->whereDate('session_date', '>=', today())
                ->orWhere(fn ($p) => $p->where('status', 'PENDING')->where('token_expires_at', '>', now())))->count();
        if ($package->remaining_sessions <= $reserved) throw ValidationException::withMessages(['member_pt_package_id' => 'All remaining sessions are already reserved.']);
        $conflicts = PtSession::where('tenant_id', $tenant->id)->whereDate('session_date', $date)
            ->where(fn ($q) => $q->where('trainer_id', $trainer->id)->orWhere('member_id', $member->id))
            ->whereIn('status', ['SCHEDULED', 'PENDING', 'CONFIRMED', 'COMPLETED'])->get();
        foreach ($conflicts as $existing) {
            if (!$existing->start_time) continue;
            $existingStart = Carbon::parse($date . ' ' . $existing->start_time);
            $existingEnd = $existingStart->copy()->addMinutes($existing->duration_minutes ?: 60);
            if ($start->lt($existingEnd) && $end->gt($existingStart)) throw ValidationException::withMessages(['start_time' => 'Trainer or member already has a session during this time.']);
        }

        $session = PtSession::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $member->branch_id ?? $trainer->branch_id,
            'member_id' => $member->id,
            'trainer_id' => $trainer->id,
            'member_pt_package_id' => $package->id,
            'session_date' => $validated['session_date'],
            'start_time' => $validated['start_time'],
            'end_time' => $end->format('H:i:s'),
            'duration_minutes' => (int) $validated['duration_minutes'],
            'status' => 'SCHEDULED',
            'focus_area' => $validated['focus_area'] ?: 'Strength Training',
            'notes' => $validated['notes'] ?? null,
            'logged_by_user_id' => $user->id,
        ]);

        ActivityLog::log(
            'pt_session_scheduled',
            "Trainer scheduled PT slot for {$member->full_name} on {$session->session_date->format('d M Y')} at {$session->start_time}",
            $session
        );

        return response()->json([
            'success' => true,
            'message' => "Slot booked for {$member->full_name} on {$session->session_date->format('d M, Y')}!",
            'session' => $session,
        ]);
        });
    }

    /**
     * Cancel a future or pending scheduled PT session slot.
     */
    public function cancelScheduledSession(Request $request, int $id): JsonResponse
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $trainer = $this->resolveTrainer($user, $request);

        if (! $tenant || ! $trainer) {
            return response()->json(['success' => false, 'message' => 'Trainer profile not found.'], 403);
        }

        $session = PtSession::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->where('status', 'SCHEDULED')
            ->find($id);

        if (! $session) {
            return response()->json(['success' => false, 'message' => 'Scheduled session not found.'], 404);
        }

        $changed = PtSession::whereKey($session->id)->where('tenant_id', $tenant->id)->where('trainer_id', $trainer->id)->where('status', 'SCHEDULED')->update(['status' => 'CANCELLED']);
        if (!$changed) return response()->json(['success' => false, 'message' => 'Session status changed. Refresh and try again.'], 409);

        return response()->json([
            'success' => true,
            'message' => 'Scheduled slot cancelled.',
        ]);
    }

    /**
     * Clone an existing workout or diet plan from one member (or template) directly to another assigned member.
     */
    public function clonePlan(Request $request): JsonResponse
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $trainer = $this->resolveTrainer($user, $request);

        if (! $tenant) {
            return response()->json(['success' => false, 'message' => 'Tenant context not found.'], 403);
        }

        $validated = $request->validate([
            'plan_type' => 'required|in:workout,diet',
            'source_plan_id' => 'required|integer',
            'target_member_id' => 'required|integer',
            'title' => 'nullable|string|max:120',
        ]);

        $targetMember = $this->authorizeTrainerMember($user, (int) $validated['target_member_id'], $request);
        $planType = $validated['plan_type'];
        $sourcePlanId = (int) $validated['source_plan_id'];
        $customTitle = trim((string) ($validated['title'] ?? ''));

        if ($planType === 'workout') {
            $sourcePlan = WorkoutPlan::where('tenant_id', $tenant->id)
                ->with('exercises')
                ->findOrFail($sourcePlanId);

            if ($sourcePlan->member_id) {
                $this->authorizeTrainerMember($user, (int) $sourcePlan->member_id, $request);
            }

            $clonedPlan = DB::transaction(function () use ($tenant, $trainer, $targetMember, $sourcePlan, $customTitle) {
                // Retain historical plans; the latest assignment becomes current.

                $newPlan = WorkoutPlan::create([
                    'tenant_id' => $tenant->id,
                    'member_id' => $targetMember->id,
                    'trainer_id' => $trainer?->id,
                    'title' => $customTitle !== '' ? $customTitle : $sourcePlan->title,
                    'goal' => $sourcePlan->goal ?? 'general_fitness',
                    'level' => $sourcePlan->level ?? 'intermediate',
                    'start_date' => now()->toDateString(),
                    'end_date' => now()->addMonths(3)->toDateString(),
                    'is_template' => false,
                    'notes' => $sourcePlan->notes,
                ]);

                foreach ($sourcePlan->exercises as $ex) {
                    $newPlan->exercises()->create([
                        'day' => $ex->day,
                        'exercise_name' => $ex->exercise_name,
                        'sets' => $ex->sets,
                        'reps' => $ex->reps,
                        'weight' => $ex->weight,
                        'rest_seconds' => $ex->rest_seconds,
                        'notes' => $ex->notes,
                        'sort_order' => $ex->sort_order,
                    ]);
                }

                return $newPlan->load('exercises');
            });

            return response()->json([
                'success' => true,
                'message' => "Workout plan cloned to {$targetMember->full_name}!",
                'target_member_id' => $targetMember->id,
                'plan' => [
                    'id' => $clonedPlan->id,
                    'title' => $clonedPlan->title,
                    'goal' => $clonedPlan->goal,
                    'level' => $clonedPlan->level,
                    'exercises_count' => $clonedPlan->exercises->count(),
                    'exercises' => $clonedPlan->exercises->map(fn ($e) => [
                        'day' => $e->day,
                        'name' => $e->exercise_name,
                        'sets' => $e->sets,
                    'tracking_type' => $e->tracking_type ?? 'reps',
                    'duration_seconds' => $e->duration_seconds,
                    'video_url' => $e->video_url,
                        'reps' => $e->reps,
                        'rest' => $e->rest_seconds,
                        'notes' => $e->notes,
                    ]),
                ],
            ]);
        }

        $sourcePlan = DietPlan::where('tenant_id', $tenant->id)
            ->with('meals')
            ->findOrFail($sourcePlanId);

        if ($sourcePlan->member_id) {
            $this->authorizeTrainerMember($user, (int) $sourcePlan->member_id, $request);
        }

        $clonedPlan = DB::transaction(function () use ($tenant, $trainer, $targetMember, $sourcePlan, $customTitle) {
            // Retain historical plans; the latest assignment becomes current.

            $newPlan = DietPlan::create([
                'tenant_id' => $tenant->id,
                'member_id' => $targetMember->id,
                'trainer_id' => $trainer?->id,
                'title' => $customTitle !== '' ? $customTitle : $sourcePlan->title,
                'daily_calories' => $sourcePlan->daily_calories,
                'protein_grams' => $sourcePlan->protein_grams,
                'carbs_grams' => $sourcePlan->carbs_grams,
                'fat_grams' => $sourcePlan->fat_grams,
                'start_date' => now()->toDateString(),
                'end_date' => now()->addMonths(3)->toDateString(),
                'is_template' => false,
                'guidelines' => $sourcePlan->guidelines,
            ]);

            foreach ($sourcePlan->meals as $meal) {
                $newPlan->meals()->create([
                    'meal_type' => $meal->meal_type,
                    'recommended_time' => $meal->recommended_time,
                    'meal_name' => $meal->meal_name,
                    'items_description' => $meal->items_description,
                    'calories' => $meal->calories,
                    'protein_grams' => $meal->protein_grams,
                    'carbs_grams' => $meal->carbs_grams,
                    'fat_grams' => $meal->fat_grams,
                    'sort_order' => $meal->sort_order,
                ]);
            }

            return $newPlan->load('meals');
        });

        return response()->json([
            'success' => true,
            'message' => "Diet plan cloned to {$targetMember->full_name}!",
            'target_member_id' => $targetMember->id,
            'plan' => [
                'id' => $clonedPlan->id,
                'title' => $clonedPlan->title,
                'calories' => $clonedPlan->daily_calories,
                'protein' => $clonedPlan->protein_grams,
                'carbs' => $clonedPlan->carbs_grams,
                'fat' => $clonedPlan->fat_grams,
                'meals_count' => $clonedPlan->meals->count(),
                'meals' => $clonedPlan->meals->map(fn ($m) => [
                    'type' => $m->meal_type,
                    'time' => $m->recommended_time ? substr((string) $m->recommended_time, 0, 5) : '',
                    'name' => $m->meal_name,
                    'description' => $m->items_description,
                    'calories' => $m->calories,
                    'protein' => $m->protein_grams,
                    'carbs' => $m->carbs_grams,
                    'fat' => $m->fat_grams,
                ]),
            ],
        ]);
    }

    /**
     * Save a client's active workout or diet plan as a reusable template for future assignments.
     */
    public function saveAsTemplate(Request $request): JsonResponse
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user->tenant;
        $trainer = $this->resolveTrainer($user, $request);

        if (! $tenant) {
            return response()->json(['success' => false, 'message' => 'Tenant context not found.'], 403);
        }

        $validated = $request->validate([
            'plan_type' => 'required|in:workout,diet',
            'source_plan_id' => 'required|integer',
            'title' => 'required|string|max:120',
        ]);

        $planType = $validated['plan_type'];
        $sourcePlanId = (int) $validated['source_plan_id'];
        $templateTitle = trim($validated['title']);

        if ($planType === 'workout') {
            $sourcePlan = WorkoutPlan::where('tenant_id', $tenant->id)
                ->with('exercises')
                ->findOrFail($sourcePlanId);

            if ($sourcePlan->member_id) {
                $this->authorizeTrainerMember($user, (int) $sourcePlan->member_id, $request);
            }

            $template = DB::transaction(function () use ($tenant, $trainer, $sourcePlan, $templateTitle) {
                $newTemplate = WorkoutPlan::create([
                    'tenant_id' => $tenant->id,
                    'member_id' => null,
                    'trainer_id' => $trainer?->id,
                    'title' => $templateTitle,
                    'goal' => $sourcePlan->goal ?? 'general_fitness',
                    'level' => $sourcePlan->level ?? 'intermediate',
                    'is_template' => true,
                    'notes' => $sourcePlan->notes,
                ]);

                foreach ($sourcePlan->exercises as $ex) {
                    $newTemplate->exercises()->create([
                        'day' => $ex->day,
                        'exercise_name' => $ex->exercise_name,
                        'sets' => $ex->sets,
                        'reps' => $ex->reps,
                        'weight' => $ex->weight,
                        'rest_seconds' => $ex->rest_seconds,
                        'notes' => $ex->notes,
                        'sort_order' => $ex->sort_order,
                    ]);
                }

                return $newTemplate->load(['exercises' => fn ($q) => $q->orderBy('sort_order')]);
            });

            return response()->json([
                'success' => true,
                'message' => "Saved '{$template->title}' to My Workout Templates!",
                'template' => [
                    'id' => $template->id,
                    'title' => $template->title,
                    'goal' => $template->goal,
                    'level' => $template->level,
                    'notes' => $template->notes,
                    'exercises' => $template->exercises,
                ],
            ]);
        }

        $sourcePlan = DietPlan::where('tenant_id', $tenant->id)
            ->with('meals')
            ->findOrFail($sourcePlanId);

        if ($sourcePlan->member_id) {
            $this->authorizeTrainerMember($user, (int) $sourcePlan->member_id, $request);
        }

        $template = DB::transaction(function () use ($tenant, $trainer, $sourcePlan, $templateTitle) {
            $newTemplate = DietPlan::create([
                'tenant_id' => $tenant->id,
                'member_id' => null,
                'trainer_id' => $trainer?->id,
                'title' => $templateTitle,
                'daily_calories' => $sourcePlan->daily_calories,
                'protein_grams' => $sourcePlan->protein_grams,
                'carbs_grams' => $sourcePlan->carbs_grams,
                'fat_grams' => $sourcePlan->fat_grams,
                'is_template' => true,
                'guidelines' => $sourcePlan->guidelines,
            ]);

            foreach ($sourcePlan->meals as $meal) {
                $newTemplate->meals()->create([
                    'meal_type' => $meal->meal_type,
                    'recommended_time' => $meal->recommended_time,
                    'meal_name' => $meal->meal_name,
                    'items_description' => $meal->items_description,
                    'calories' => $meal->calories,
                    'protein_grams' => $meal->protein_grams,
                    'carbs_grams' => $meal->carbs_grams,
                    'fat_grams' => $meal->fat_grams,
                    'sort_order' => $meal->sort_order,
                ]);
            }

            return $newTemplate->load(['meals' => fn ($q) => $q->orderBy('sort_order')]);
        });

        return response()->json([
            'success' => true,
            'message' => "Saved '{$template->title}' to My Diet Templates!",
            'template' => [
                'id' => $template->id,
                'title' => $template->title,
                'daily_calories' => $template->daily_calories,
                'protein_grams' => $template->protein_grams,
                'carbs_grams' => $template->carbs_grams,
                'fat_grams' => $template->fat_grams,
                'guidelines' => $template->guidelines,
                'meals' => $template->meals,
            ],
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = auth()->user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->with('error', 'The current password provided is incorrect.');
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'Your password has been updated successfully!');
    }
}

