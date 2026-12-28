<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\PaymentReceiptMail;
use App\Models\AccessLog;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\ClassBooking;
use App\Models\ClassSchedule;
use App\Models\Coupon;
use App\Models\CrmFeedback;
use App\Models\Device;
use App\Models\DietMeal;
use App\Models\DietPlan;
use App\Models\EquipmentMaintenanceLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\GymClass;
use App\Models\GymEquipment;
use App\Models\GymService;
use App\Models\GymServiceBooking;
use App\Models\InventoryItem;
use App\Models\InventoryLog;
use App\Models\Lead;
use App\Models\LeadTrial;
use App\Models\Member;
use App\Models\MemberPayment;
use App\Models\MemberPtPackage;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\PtPlan;
use App\Models\PtSession;
use App\Models\Role;
use App\Models\Scopes\BranchScope;
use App\Models\Setting;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use App\Models\WorkoutExercise;
use App\Models\WorkoutPlan;
use App\Services\AccessControl\AccessControlService;
use App\Services\AiDietPlannerService;
use App\Services\AttendanceService;
use App\Services\FeatureGateService;
use App\Services\ImageOptimizerService;
use App\Services\MemberPaymentService;
use App\Services\MemberImportExportService;
use App\Services\MembershipService;
use App\Services\NotificationService;
use App\Services\ReportService;
use App\Services\SubscriptionService;
use App\Services\SupportTicketService;
use App\Services\TenantContext;
use App\Services\TenantMailService;
use App\Services\TenantService;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Services\ClassReservationService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppController extends Controller
{
    public function __construct(
        protected ReportService $reportService,
        protected MembershipService $membershipService,
        protected MemberPaymentService $paymentService,
        protected AttendanceService $attendanceService,
        protected AccessControlService $accessControlService,
        protected SubscriptionService $subscriptionService,
        protected FeatureGateService $featureGateService,
        protected ImageOptimizerService $imageOptimizerService
    ) {}

    protected function resolveTenant(): ?Tenant
    {
        $user = auth()->user();
        $tenant = TenantContext::getTenant() ?? $user?->tenant;

        if (! $tenant && $user) {
            if (session('active_tenant_id')) {
                $tenant = Tenant::find(session('active_tenant_id'));
            }
            if (! $tenant && $user->isSuperAdmin()) {
                $tenant = Tenant::first();
            }
        }

        if ($tenant) {
            TenantContext::setTenant($tenant);
        }

        return $tenant;
    }

    public function dashboard(): View|RedirectResponse
    {
        $user = auth()->user();

        if ($user && $user->role === 'member') {
            return redirect()->route('app.portal');
        }

        if ($user && ($user->role === 'trainer' || ($user->isTrainer() && !$user->isGymOwner() && !$user->isSuperAdmin()))) {
            return redirect()->route('trainer.workspace');
        }

        $tenant = $this->resolveTenant();

        if (! $tenant) {
            if ($user && $user->isSuperAdmin()) {
                return redirect()->route('admin.dashboard')->with('info', 'No gyms created yet. Create a gym tenant first.');
            } else {
                return redirect()->route('login');
            }
        }

        $branch = TenantContext::getBranch() ?? $tenant->branches()->first();
        $metrics = $this->reportService->getTenantDashboardMetrics($tenant, $branch?->id);

        $subscription = $tenant->activeSubscription;
        $plan = $subscription?->plan;
        $quotas = [
            'members' => $this->featureGateService->checkQuota($tenant, 'members'),
            'branches' => $this->featureGateService->checkQuota($tenant, 'branches'),
            'staff' => $this->featureGateService->checkQuota($tenant, 'staff'),
        ];

        return view('app.dashboard', compact('tenant', 'branch', 'metrics', 'subscription', 'plan', 'quotas'));
    }

    public function saveDashboardRevenueTarget(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->isGymOwner() && !auth()->user()->isSuperAdmin(),403);
        $tenant = $this->resolveTenant();
        abort_unless($tenant && (int)auth()->user()->tenant_id === (int)$tenant->id,403);
        $branch = TenantContext::getBranch() ?? $tenant->branches()->first();
        abort_unless(!$branch || (int)$branch->tenant_id === (int)$tenant->id,403);
        $data = $request->validate(['target'=>'required|numeric|min:0|max:1000000000|decimal:0,2']);
        $branchKey = (string)($branch?->id ?? 'all');
        $month = now()->format('Y-m');
        \Illuminate\Support\Facades\DB::transaction(function () use ($tenant,$data,$branchKey,$month) {
            $locked = \App\Models\Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $settings = $locked->settings ?? [];
            $settings['dashboard_revenue_targets'][$branchKey][$month] = round((float)$data['target'],2);
            $locked->update(['settings'=>$settings]);
        });
        return redirect()->route('app.dashboard')->with('success','Monthly revenue target saved.');
    }

    public function updatePortalContact(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $this->resolveTenant();
        abort_unless($user->isMember() && $tenant && (int) $user->tenant_id === (int) $tenant->id, 403);
        $links = Member::where('tenant_id', $tenant->id)->where('user_id', $user->id)->limit(2)->get();
        abort_unless($links->count() === 1 && ! $links->first()->hasExpiredMembership(), 403);

        $data = $request->validate([
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_contact_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'emergency_contact_phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/D'],
        ]);
        $links->first()->update($data);

        return redirect()->route('app.portal', ['tab' => 'memberships'])->with('profile_saved', true);
    }

    public function memberPortal(Request $request): View|RedirectResponse|\Illuminate\Http\Response
    {
        $user = auth()->user();
        $tenant = $this->resolveTenant();

        if (! $tenant) {
            return redirect()->route('login');
        }

        $tab = $request->query('tab', 'overview');
        $validTabs = ['overview', 'workouts', 'diets', 'attendance', 'pt', 'memberships'];
        $fragment = $request->header('X-Portal-Screen') === '1';
        if (! is_string($tab) || ! in_array($tab, $validTabs, true)) {
            abort_if($fragment, 422, 'Unknown portal screen.');
            $tab = 'overview';
        }

        $memberQuery = Member::with(['branch', 'activeMembership.plan'])->where('tenant_id', $tenant->id);

        // Always prefer the authenticated account link.
        $linkedMembers = (clone $memberQuery)->where('user_id', $user->id)->limit(2)->get();
        $member = $linkedMembers->count() === 1 ? $linkedMembers->first() : null;

        // Legacy contact fallback must be unambiguous and never use another account's record.
        if ($linkedMembers->isEmpty() && $user->isMember()) {
            $phone = trim((string) $user->phone);
            $email = trim((string) $user->email);
            $digits = preg_replace('/[^0-9]/', '', $phone);
            $suffix = strlen($digits) >= 10 ? substr($digits, -10) : '';

            if ($phone !== '' || $email !== '') {
                $candidates = (clone $memberQuery)->where(function ($q) use ($phone, $email, $suffix) {
                    if ($phone !== '') {
                        $q->orWhere('phone', $phone);
                        if ($suffix !== '') {
                            $q->orWhere('phone', 'like', "%{$suffix}");
                        }
                    }
                    if ($email !== '') {
                        $q->orWhere('email', $email);
                    }
                })->limit(2)->get();

                if ($candidates->count() === 1 && $candidates->first()->user_id === null) {
                    $member = $candidates->first();
                }
            }
        }

        if (! $member && $user->isMember()) {
            abort(403, 'Your member account could not be verified. Please contact your gym.');
        }

        // Fallback for admin or owner exploring member portal
        if (! $member && in_array($user->role, ['super_admin', 'gym_owner', 'gym_manager'])) {
            $member = (clone $memberQuery)->latest()->first();
        }

        $activeMembership = $member?->activeMembership ?? $member?->memberships()->with('plan')->latest('end_date')->latest('id')->first();
        $daysLeft = $activeMembership && $activeMembership->end_date ? (int) now()->startOfDay()->diffInDays($activeMembership->end_date->startOfDay(), false) : null;
        $isMembershipExpired = $member && $user->isMember() && $member->hasExpiredMembership($activeMembership);

        abort_if($fragment && (! $member || $isMembershipExpired), 403, 'Member portal is unavailable.');

        $showScreen = $member && ! $isMembershipExpired;
        if ($showScreen) {
            $screenRelations = match ($tab) {
                'overview' => ['dietPlans', 'activeDietPlan'],
                'workouts' => [
                    // Plans unassigned by a trainer get a past end_date; never show them to the member.
                    'workoutPlans' => fn ($q) => $q->where('is_template', false)
                        ->where(fn ($d) => $d->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
                        ->where(fn ($d) => $d->whereNull('end_date')->orWhereDate('end_date', '>=', today())),
                    'workoutPlans.exercises', 'workoutPlans.trainer', 'activeWorkoutPlan.exercises', 'activeWorkoutPlan.trainer',
                ],
                'diets' => ['dietPlans.meals', 'dietPlans.trainer', 'activeDietPlan.meals', 'activeDietPlan.trainer'],
                'attendance' => ['attendance' => fn ($q) => $q->latest('date')->latest('id')->take(30)],
                'pt' => ['assignedTrainer', 'memberPtPackages.ptPlan', 'memberPtPackages.trainer'],
                'memberships' => [
                    'payments' => fn ($q) => $q->where('tenant_id', $tenant->id)->latest('payment_date')->latest('id'),
                    'payments.membership.plan', 'payments.receivedBy', 'serviceBookings.service',
                    'memberships' => fn ($q) => $q->where('tenant_id', $tenant->id)->with('plan')->latest('start_date'),
                    'latestAgreement' => fn ($q) => $q->where('member_agreements.tenant_id', $tenant->id),
                ],
            };
            $member->loadMissing($screenRelations);
        }

        // Keep the recent history bounded, but calculate dashboard metrics from the full relationship.
        $attendanceStats = ['today' => null, 'month' => 0, 'total' => 0, 'week' => 0, 'last_visit' => null, 'week_dates' => [], 'month_dates' => []];
        if ($showScreen && in_array($tab, ['overview', 'attendance'], true)) {
            $attendance = $member->attendance();
            $attendanceStats['total'] = (clone $attendance)->count();
            $dateRange = static function ($query, $start, $end) {
                return $query->where(function ($q) use ($start, $end) {
                    $q->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                        ->orWhere(fn ($fallback) => $fallback->whereNull('date')
                            ->whereBetween('check_in', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]));
                });
            };
            $attendanceStats['today'] = $dateRange(clone $attendance, now(), now())->latest('check_in')->first();
            $monthVisits = $dateRange(clone $attendance, now()->startOfMonth(), now()->endOfMonth())->get(['date', 'check_in']);
            $attendanceStats['month'] = $monthVisits->count();
            $attendanceStats['month_dates'] = $monthVisits
                ->map(fn ($visit) => ($visit->date ?? $visit->check_in)?->toDateString())
                ->filter()->unique()->values()->all();
            $weekVisits = $dateRange(clone $attendance, now()->startOfWeek(), now()->endOfWeek())->get(['date', 'check_in']);
            $attendanceStats['week'] = $weekVisits->count();
            $attendanceStats['last_visit'] = (clone $attendance)
                ->where(fn ($q) => $q->whereDate('date', '<=', now()->toDateString())
                    ->orWhere(fn ($fallback) => $fallback->whereNull('date')->where('check_in', '<=', now())))
                ->orderByRaw('COALESCE(date, DATE(check_in)) DESC')->latest('check_in')->first(['date', 'check_in']);
            $attendanceStats['week_dates'] = $weekVisits
                ->map(fn ($visit) => ($visit->date ?? $visit->check_in)?->toDateString())
                ->filter()->unique()->values()->all();
        }

        $paymentKinds = [];
        if ($showScreen && $tab === 'memberships') {
            $payments = $member->payments()->where('tenant_id', $tenant->id);
            $paymentKinds = [
                'collected' => (clone $payments)->collected()->pluck('id')->flip(),
                'pt' => (clone $payments)->personalTraining()->pluck('id')->flip(),
                'supplements' => \App\Models\SupplementOrder::where('tenant_id', $tenant->id)
                    ->where('member_id', $member->id)->whereNotNull('member_payment_id')->pluck('member_payment_id')->flip(),
            ];
        }

        $measurements = $showScreen && $tab === 'attendance' ? $member->sortedMeasurements() : [];

        // Preview actual upcoming class occurrences, not a static activity list.
        $canBookSessions = ! $isMembershipExpired && $member && $user->isMember()
            && (int) $member->user_id === (int) $user->id
            && (int) $user->tenant_id === (int) $tenant->id
            && $user->status === 'ACTIVE' && $user->hasFeature('group_classes')
            && $member->isMembershipActive();
        $upcomingGroupSessions = collect();
        if ($canBookSessions && $tab === 'overview') {
            $upcomingGroupSessions = \App\Services\MemberUpcomingSessions::forMember($member, $tenant);
        }

        $canConfirmPt = ! $isMembershipExpired && $user->isMember() && $member && (int) $member->user_id === (int) $user->id;

        $pendingPtSessions = $canConfirmPt && ! $fragment ? PtSession::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->where('status', 'PENDING')
            ->where(function ($q) {
                $q->whereNull('token_expires_at')
                    ->orWhere('token_expires_at', '>', now());
            })
            ->with(['trainer', 'memberPtPackage'])
            ->latest()
            ->get() : collect();

        $ptSessionsHistory = $showScreen && $tab === 'pt' ? PtSession::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->whereIn('status', ['CONFIRMED', 'COMPLETED'])
            ->with(['trainer', 'memberPtPackage'])
            ->orderByDesc('session_date')
            ->orderByDesc('confirmed_at')
            ->orderByDesc('id')
            ->get() : collect();

        $upcomingPtSessions = $showScreen && in_array($tab, ['overview', 'pt'], true) ? PtSession::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->where('status', 'SCHEDULED')
            ->whereDate('session_date', '>=', now()->toDateString())
            ->with(['trainer', 'memberPtPackage'])
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->get() : collect();

        // Match the document controller's ownership rules, never the legacy phone fallback.
        $publishedDietDocuments = collect();
        $generalDietPlans = collect();
        if ($showScreen && in_array($tab, ['overview', 'diets'], true)
            && $user->isMember() && strtoupper((string) $user->status) === 'ACTIVE'
            && (int) $user->tenant_id === (int) $tenant->id
            && (int) $member->user_id === (int) $user->id
            && $user->hasFeature('diet_nutrition')) {
            $publishedDietDocuments = \App\Models\CustomDietPlan::where('tenant_id', $tenant->id)
                ->where('member_id', $member->id)
                ->whereNotNull('published_at')
                ->orderByDesc('plan_date')->orderByDesc('id')
                ->get(['id', 'title', 'plan_date', 'published_at', 'pdf_path']);

            if ($tab === 'diets' && \Illuminate\Support\Facades\Schema::hasColumn('diet_plans', 'is_general')) {
                $generalDietPlans = DietPlan::with('meals')
                    ->where('tenant_id', $tenant->id)
                    ->where('is_general', true)
                    ->orderBy('id')
                    ->get();
            }
        }

        $generalWorkoutPlans = collect();
        if ($showScreen && $tab === 'workouts' && $member->workoutPlans->isEmpty() && ! $member->activeWorkoutPlan) {
            $generalWorkoutPlans = \App\Services\GeneralWorkoutLibrary::plans((int) $tenant->id, (int) $member->id);
        }

        $exerciseVideoMatches = [];
        if ($showScreen && $tab === 'workouts') {
            $memberExercises = $member->workoutPlans
                ->flatMap(static fn ($plan) => $plan->exercises);
            if ($member->activeWorkoutPlan) {
                $memberExercises = $memberExercises->merge($member->activeWorkoutPlan->exercises);
            }

            $memberExercises = $memberExercises->merge($generalWorkoutPlans->flatMap(static fn ($plan) => $plan->exercises));

            foreach ($memberExercises as $exercise) {
                if (isset($exerciseVideoMatches[$exercise->id])) {
                    continue;
                }

                $matched = \App\Services\ExerciseDatabase::matchByName($exercise->exercise_name);
                if ($matched) {
                    $exerciseVideoMatches[$exercise->id] = [
                        'title' => $matched['title'] ?? $exercise->exercise_name,
                        'category' => $matched['category'] ?? 'Strength',
                        'equipment' => $matched['equipment'] ?? 'Gym',
                        'video_url' => $matched['video_url'] ?? null,
                        'notes' => $matched['notes'] ?? null,
                        'thumbnail_url' => $matched['thumbnail_url'] ?? $matched['poster_url'] ?? null,
                    ];
                }
            }
        }

        $exerciseLibrary = $showScreen && $tab === 'workouts' ? \App\Services\ExerciseDatabase::all() : [];
        $canTrackWorkouts = $showScreen && $tab === 'workouts' && $user->isMember()
            && $user->status === 'ACTIVE' && (int) $member->user_id === (int) $user->id
            && (int) $user->tenant_id === (int) $tenant->id && $member->isMembershipActive();

        $view = $fragment ? 'app.portal.partials.screen' : 'app.portal.index';
        $response = response()->view($view, compact(
            'tenant',
            'user',
            'member',
            'tab',
            'activeMembership',
            'daysLeft',
            'measurements',
            'paymentKinds',
            'canBookSessions',
            'upcomingGroupSessions',
            'pendingPtSessions',
            'ptSessionsHistory',
            'upcomingPtSessions',
            'exerciseLibrary',
            'exerciseVideoMatches',
            'canTrackWorkouts',
            'generalWorkoutPlans',
            'attendanceStats',
            'publishedDietDocuments',
            'generalDietPlans',
            'canConfirmPt',
            'isMembershipExpired'
        ))->header('Cache-Control', 'private, no-store, max-age=0, must-revalidate')
            ->header('Vary', 'X-Portal-Screen');

        return $fragment ? $response->header('X-Portal-Screen', $tab) : $response;
    }

    public function members(Request $request): View|RedirectResponse|\Illuminate\Http\Response
    {
        $user = auth()->user();
        if ($user && ($user->role === 'trainer' || ($user->isTrainer() && !$user->isGymOwner() && !$user->isSuperAdmin()))) {
            return redirect()->route('trainer.workspace', ['tab' => 'members']);
        }
        $query = Member::with(['branch', 'activeMembership.plan', 'activeMembership.payments', 'latestMembership.plan', 'latestMembership.payments'])
            ->withMax(['attendances as last_biometric_date' => fn ($q) => $q->whereNotNull('device_id')], 'date');

        $partial = $request->header('X-Member-Results') === '1';
        $search = trim((string) $request->input('search', ''));
        if ($partial && ($search !== '' && mb_strlen($search) < 3 || mb_strlen($search) > 100)) {
            abort(422, 'Search must contain 3 to 100 characters.');
        }
        if ($search !== '') {
            $terms = preg_split('/\s+/u', mb_substr($search, 0, 100), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($terms as $term) {
                $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
                $query->where(function ($q) use ($pattern) {
                    $q->whereRaw("first_name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("member_code LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern]);
                });
            }
        }

        if ($request->status) {
            $status = strtoupper($request->status);
            if ($status === 'EXPIRED') {
                $todayDate = now()->toDateString();
                $query->where(function ($q) use ($todayDate) {
                    $q->where('status', 'EXPIRED')
                        ->orWhere(function ($sub) use ($todayDate) {
                            $sub->where('status', '!=', 'INACTIVE')
                                ->whereHas('memberships', function ($mq) use ($todayDate) {
                                    $mq->where('status', '!=', 'CANCELLED')
                                        ->whereDate('end_date', '<', $todayDate);
                                })
                                ->whereDoesntHave('memberships', function ($mq) use ($todayDate) {
                                    $mq->where('status', 'ACTIVE')
                                        ->whereDate('end_date', '>=', $todayDate);
                                });
                        });
                });
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filter === 'expiring') {
            $query->whereHas('activeMembership', function ($q) {
                $q->where('status', 'ACTIVE')
                    ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()]);
            });
        } elseif ($request->filter === 'churn') {
            $query->whereHas('activeMembership', function ($q) {
                $q->where('status', 'ACTIVE')
                    ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()]);
            });
        } elseif ($request->filter === 'due' || $request->filter === 'pending_fee') {
            $query->where(function ($subQ) {
                $subQ->whereHas('activeMembership', function ($q) {
                    $q->where('status', '!=', 'CANCELLED')
                        ->whereRaw('final_amount > paid_amount');
                })->orWhereHas('memberships', function ($q) {
                    $q->where('status', '!=', 'CANCELLED')
                        ->whereRaw('final_amount > paid_amount');
                });
            });
        } elseif ($request->filter === 'birthday') {
            $query->whereNotNull('dob')
                ->whereMonth('dob', now()->month)
                ->whereDay('dob', now()->day);
        } elseif ($request->filter === 'dormant') {
            $query->where('status', 'ACTIVE')
                ->whereDoesntHave('attendances', function ($q) {
                    $q->where('date', '>=', now()->subDays(14)->toDateString());
                });
        } elseif ($request->filter === 'absent_7d') {
            $sevenDaysAgo = now()->subDays(7)->toDateString();
            $query->where('status', 'ACTIVE')
                ->whereHas('attendances', function ($q) {
                    $q->whereNotNull('device_id');
                })
                ->whereDoesntHave('attendances', function ($q) use ($sevenDaysAgo) {
                    $q->where('date', '>=', $sevenDaysAgo);
                });
        } elseif ($request->filter === 'new') {
            $df = $request->get('date_filter');
            if ($df === 'today') {
                $query->whereDate('created_at', now()->toDateString());
            } elseif ($df === 'yesterday') {
                $query->whereDate('created_at', now()->subDay()->toDateString());
            } elseif ($df === 'last_month') {
                $query->whereBetween('created_at', [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()]);
            } elseif ($df === '30d') {
                $query->where('created_at', '>=', now()->subDays(30));
            } elseif ($df === '90d') {
                $query->where('created_at', '>=', now()->subDays(90));
            } elseif ($df === '6m') {
                $query->where('created_at', '>=', now()->subMonths(5)->startOfMonth());
            } elseif ($df === 'ytd' || $df === 'this_year') {
                $query->where('created_at', '>=', now()->startOfYear());
            } elseif ($df === 'all') {
                // all new members
            } else {
                $query->where('created_at', '>=', now()->startOfMonth());
            }
        }

        $sortBy = $request->get('sort', 'member_id_desc');
        if ($sortBy === 'member_id_asc') {
            $query->orderByRaw("CASE WHEN member_code REGEXP '[0-9]+' THEN CAST(REGEXP_REPLACE(member_code, '[^0-9]', '') AS UNSIGNED) ELSE 999999 END ASC, id ASC");
        } elseif ($sortBy === 'name_asc') {
            $query->orderBy('first_name', 'asc')->orderBy('last_name', 'asc');
        } elseif ($sortBy === 'join_date_desc') {
            $query->orderBy('join_date', 'desc')->orderBy('id', 'desc');
        } elseif ($request->filter === 'absent_7d' && ! $request->has('sort')) {
            $query->orderByDesc('last_biometric_date')->orderBy('first_name');
        } else {
            // Default: Member ID latest to old (descending)
            $query->orderByRaw("CASE WHEN member_code REGEXP '[0-9]+' THEN CAST(REGEXP_REPLACE(member_code, '[^0-9]', '') AS UNSIGNED) ELSE 0 END DESC, id DESC");
        }

        if ($partial) {
            $members = $query->simplePaginate(15)->withQueryString();
            return response()->view('app.members.partials.results', compact('members'))
                ->header('Cache-Control', 'private, no-store')
                ->header('Vary', 'X-Member-Results');
        }

        $members = $query->paginate(15)->withQueryString();
        $branches = Branch::all();
        $membershipPlans = MembershipPlan::where('is_active', true)->get();
        $sevenDaysAgo = now()->subDays(7)->toDateString();
        $absent7dCount = Member::where('status', 'ACTIVE')
            ->whereHas('attendances', fn ($q) => $q->whereNotNull('device_id'))
            ->whereDoesntHave('attendances', fn ($q) => $q->where('date', '>=', $sevenDaysAgo))
            ->count();

        return view('app.members.index', compact('members', 'branches', 'membershipPlans', 'absent7dCount'));
    }

    public function createMember(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branches = Branch::all();
        $membershipPlans = MembershipPlan::where('is_active', true)->get();
        $trainers = Trainer::where('status', 'ACTIVE')->get();
        $staff = User::activeStaffForTenant($tenant->id)->get();
        $nextMemberCode = $tenant->generateNextMemberCode();

        $lead = null;
        if ($request->filled('lead_id')) {
            $lead = Lead::where('tenant_id', $tenant->id)->with('membershipPlan')->find($request->input('lead_id'));
        }

        return view('app.members.create', compact('branches', 'membershipPlans', 'trainers', 'staff', 'nextMemberCode', 'lead'));
    }

    public function lookupMemberPhone(Request $request): JsonResponse
    {
        $phone = trim((string) $request->input('phone'));
        if (! $phone) {
            return response()->json(['found' => false]);
        }

        $member = Member::where('phone', $phone)
            ->orWhere('phone', 'like', "%{$phone}%")
            ->with(['branch', 'activeMembership.plan'])
            ->first();

        if (! $member) {
            return response()->json(['found' => false]);
        }

        return response()->json([
            'found' => true,
            'member' => [
                'id' => $member->id,
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'full_name' => $member->full_name,
                'phone' => $member->phone,
                'email' => $member->email,
                'gender' => $member->gender,
                'dob' => $member->dob?->format('Y-m-d'),
                'address' => $member->address,
                'photo_path' => $member->photo_path,
                'branch_name' => $member->branch?->name ?? 'Main Branch',
                'branch_id' => $member->branch_id,
                'status' => $member->status,
                'active_plan' => $member->activeMembership?->plan?->name,
                'active_plan_end' => $member->activeMembership?->end_date?->format('d M Y'),
            ],
        ]);
    }

    /**
     * Export members to CSV with filters applied (Restricted to Gym Owner).
     */
    public function exportMembers(Request $request): StreamedResponse
    {
        if (! auth()->user()?->isGymOwner() && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Unauthorized. Only the Gym Owner is permitted to export member data.');
        }

        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        if (! $tenant) {
            abort(403, 'Unauthorized. Tenant context missing.');
        }

        return MemberImportExportService::exportCsv($tenant, $request->all());
    }

    /**
     * Show Bulk Import Members screen (Restricted to Gym Owner).
     */
    public function importMembers(): View
    {
        if (! auth()->user()?->isGymOwner() && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Unauthorized. Only the Gym Owner is permitted to import members.');
        }

        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branches = Branch::where('tenant_id', $tenant?->id)->get();
        $membershipPlans = MembershipPlan::where('tenant_id', $tenant?->id)->where('is_active', true)->get();

        return view('app.members.import', compact('branches', 'membershipPlans'));
    }

    /**
     * Download sample CSV template for member import.
     */
    public function downloadSampleImportCsv(): StreamedResponse
    {
        if (! auth()->user()?->isGymOwner() && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Unauthorized. Only the Gym Owner can download the member template.');
        }

        return MemberImportExportService::downloadSampleCsv();
    }

    /**
     * Preview and validate uploaded CSV file before importing.
     */
    public function previewImportMembers(Request $request): View|RedirectResponse
    {
        if (! auth()->user()?->isGymOwner() && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Unauthorized. Only the Gym Owner is permitted to import members.');
        }

        $request->validate([
            'csv_file' => ['required', 'file', 'max:20480', 'extensions:csv,txt'],
            'branch_id' => 'nullable|integer',
            'duplicate_strategy' => 'nullable|in:skip,update',
        ]);

        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        if (! $tenant) {
            abort(403, 'Tenant context missing.');
        }

        $file = $request->file('csv_file');
        $branchId = $request->input('branch_id') ? (int) $request->input('branch_id') : null;
        $duplicateStrategy = $request->input('duplicate_strategy', 'skip');

        try {
            $preview = MemberImportExportService::previewCsv($file->getRealPath(), $tenant, $branchId);

            // Store preview in session temporarily for confirm step
            session([
                'member_import_preview' => $preview,
                'member_import_branch_id' => $branchId,
                'member_import_duplicate_strategy' => $duplicateStrategy,
            ]);

            $branches = Branch::where('tenant_id', $tenant->id)->get();
            $membershipPlans = MembershipPlan::where('tenant_id', $tenant->id)->where('is_active', true)->get();

            return view('app.members.import', compact('preview', 'branches', 'membershipPlans', 'branchId', 'duplicateStrategy'));
        } catch (\Exception $e) {
            return back()->with('error', 'Error processing CSV file: ' . $e->getMessage())->withInput();
        }
    }

    /**
     * Confirm and commit previewed CSV member import.
     */
    public function confirmImportMembers(Request $request): RedirectResponse
    {
        if (! auth()->user()?->isGymOwner() && ! auth()->user()?->isSuperAdmin()) {
            abort(403, 'Unauthorized. Only the Gym Owner is permitted to import members.');
        }

        $preview = session('member_import_preview');
        $branchId = session('member_import_branch_id');
        $duplicateStrategy = $request->input('duplicate_strategy', session('member_import_duplicate_strategy', 'skip'));

        if (empty($preview) || (empty($preview['valid_rows']) && empty($preview['duplicate_rows']))) {
            return redirect()->route('app.members.import')->with('error', 'No member data found in import session. Please upload your CSV again.');
        }

        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        if (! $tenant) {
            abort(403, 'Tenant context missing.');
        }

        try {
            $result = MemberImportExportService::commitImport(
                rows: $preview['valid_rows'] ?? [],
                tenant: $tenant,
                defaultBranchId: $branchId,
                duplicateStrategy: $duplicateStrategy,
                duplicateRows: $preview['duplicate_rows'] ?? []
            );

            // Clean up session preview
            session()->forget(['member_import_preview', 'member_import_branch_id', 'member_import_duplicate_strategy']);

            $msg = "Successfully imported {$result['imported']} members!";
            if ($result['updated'] > 0) {
                $msg .= " Updated {$result['updated']} existing records.";
            }
            if ($result['skipped'] > 0) {
                $msg .= " ({$result['skipped']} duplicate rows skipped).";
            }

            return redirect()->route('app.members.index')->with('success', $msg);
        } catch (\Exception $e) {
            return redirect()->route('app.members.import')->with('error', 'Import failed: ' . $e->getMessage());
        }
    }

    private function registrationPayload(Tenant $tenant, array $validated): array
    {
        // Handle Photo Upload / Base64 Snapshot with Automatic High-Efficiency Compression
        $photoPath = null;
        if (isset($validated['photo'])) {
            $photoPath = $this->imageOptimizerService->optimizeAndStore($validated['photo'], 'members/photos', 1200, 82);
        } elseif (! empty($validated['photo_data']) && str_starts_with($validated['photo_data'], 'data:image')) {
            $photoPath = $this->imageOptimizerService->optimizeAndStore($validated['photo_data'], 'members/photos', 1200, 82);
        }

        // Handle ID Documents with Automatic Compression
        $savedDocuments = [];
        if (! empty($validated['id_documents'])) {
            foreach ($validated['id_documents'] as $idx => $doc) {
                if (! empty($doc['number']) || ! empty($doc['type'])) {
                    $frontPath = null;
                    $backPath = null;
                    if (isset($doc['front'])) {
                        $frontPath = $this->imageOptimizerService->optimizeAndStore($doc['front'], 'members/documents', 1600, 85);
                    }
                    if (isset($doc['back'])) {
                        $backPath = $this->imageOptimizerService->optimizeAndStore($doc['back'], 'members/documents', 1600, 85);
                    }
                    $savedDocuments[] = [
                        'type' => $doc['type'] ?? 'Aadhaar Card',
                        'number' => $doc['number'] ?? '',
                        'front_path' => $frontPath,
                        'back_path' => $backPath,
                    ];
                }
            }
        }

        $validSalesRepId = ! empty($validated['sales_rep_id'])
            && User::activeStaffForTenant($tenant->id)->whereKey($validated['sales_rep_id'])->exists()
            ? $validated['sales_rep_id']
            : null;

        $metadata = [
            'alternate_phone' => $validated['alternate_phone'] ?? null,
            'blood_group' => $validated['blood_group'] ?? null,
            'city' => $validated['city'] ?? null,
            'whatsapp_disabled' => (bool) ($validated['whatsapp_disabled'] ?? false),
            'lead_source' => $validated['lead_source'] ?? null,
            'trainer_id' => $validated['trainer_id'] ?? null,
            'sales_rep_id' => $validSalesRepId,
            'locker_number' => $validated['locker_number'] ?? null,
            'max_daily_entries' => $validated['max_daily_entries'] ?? null,
            'weight' => $validated['weight'] ?? null,
            'target_weight' => $validated['target_weight'] ?? null,
            'height' => $validated['height'] ?? null,
            'height_unit' => $validated['height_unit'] ?? 'cm',
            'fitness_goal' => $validated['fitness_goal'] ?? null,
            'medical_history' => $validated['medical_history'] ?? null,
            'emergency_relation' => $validated['emergency_relation'] ?? null,
            'id_documents' => $savedDocuments,
        ];

        return array_merge($validated, [
            'trainer_id' => $validated['trainer_id'] ?? null,
            'gender' => strtolower($validated['gender'] ?? 'male'),
            'photo_path' => $photoPath,
            'join_date' => $validated['join_date'] ?? $validated['start_date'] ?? now()->toDateString(),
            'metadata' => $metadata,
        ]);
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $mode = $request->input('mode', 'new');
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        if ($mode === 'existing') {
            $validated = $request->validate([
                'existing_member_id' => 'required|exists:members,id',
                'branch_id' => 'nullable|exists:branches,id',
                'membership_plan_id' => 'nullable|exists:membership_plans,id',
                'start_date' => 'nullable|date',
                'discount' => 'nullable|numeric|min:0',
                'initial_payment_amount' => 'nullable|numeric|min:0',
                'payment_method' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
                'transaction_reference' => 'nullable|string|max:100',
                'is_split_payment' => 'nullable|boolean',
                'split_method_1' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
                'split_amount_1' => 'nullable|numeric|min:0',
                'split_ref_1' => 'nullable|string|max:100',
                'split_method_2' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
                'split_amount_2' => 'nullable|numeric|min:0',
                'split_ref_2' => 'nullable|string|max:100',
                'split_cash_amount' => 'nullable|numeric|min:0',
                'split_online_amount' => 'nullable|numeric|min:0',
                'split_online_method' => 'nullable|string|in:upi,card,netbanking,cheque,cash,bank_transfer',
                'split_online_reference' => 'nullable|string|max:100',
                'notes' => 'nullable|string|max:500',
            ]);

            try {
                $member = Member::findOrFail($validated['existing_member_id']);
                if (! empty($validated['branch_id'])) {
                    $member->update(['branch_id' => $validated['branch_id'], 'status' => 'ACTIVE']);
                }

                if (! empty($validated['membership_plan_id'])) {
                    $plan = MembershipPlan::findOrFail($validated['membership_plan_id']);
                    $membershipOptions = [
                        'start_date' => $validated['start_date'] ?? now()->toDateString(),
                        'discount' => (float) ($validated['discount'] ?? 0),
                        'notes' => $validated['notes'] ?? 'Assigned from existing member screen',
                    ];
                    $membership = $this->membershipService->assignMembership($member, $plan, $membershipOptions);

                    $isSplit = $request->boolean('is_split_payment');
                    $method1 = $request->input('split_method_1', 'cash');
                    $amt1 = (float) $request->input('split_amount_1', $request->input('split_cash_amount', 0));
                    $ref1 = $request->input('split_ref_1');

                    $method2 = $request->input('split_method_2', $request->input('split_online_method', 'upi'));
                    $amt2 = (float) $request->input('split_amount_2', $request->input('split_online_amount', 0));
                    $ref2 = $request->input('split_ref_2', $request->input('split_online_reference'));

                    if ($isSplit && ($amt1 > 0 || $amt2 > 0)) {
                        $totalPaid = $amt1 + $amt2;
                        if ($membership && $membership->final_amount !== null) {
                            $totalPaid = min((float) $membership->final_amount, $totalPaid);
                        }
                        $currency = $tenant?->currency_symbol ?? '₹';
                        $part1 = strtoupper($method1) . " {$currency}" . number_format($amt1, 2) . (!empty($ref1) ? " (Ref: {$ref1})" : '');
                        $part2 = strtoupper($method2) . " {$currency}" . number_format($amt2, 2) . (!empty($ref2) ? " (Ref: {$ref2})" : '');
                        $breakdown = "Split Payment: {$part1} + {$part2}";
                        $primaryRef = !empty($ref1) ? $ref1 : (!empty($ref2) ? $ref2 : null);

                        $notes = ! empty($validated['notes'])
                            ? trim($validated['notes']) . " | {$breakdown}"
                            : $breakdown;

                        $this->paymentService->recordPayment(
                            $member,
                            $totalPaid,
                            'split',
                            $membership,
                            $primaryRef,
                            $notes
                        );
                    } else {
                        $initialPay = (float) ($validated['initial_payment_amount'] ?? 0);
                        if ($membership && $membership->final_amount !== null) {
                            $initialPay = min((float) $membership->final_amount, $initialPay);
                        }
                        if ($initialPay > 0) {
                            $this->paymentService->recordPayment(
                                $member,
                                $initialPay,
                                $validated['payment_method'] ?? 'cash',
                                $membership,
                                $validated['transaction_reference'] ?? null,
                                ! empty($validated['notes']) ? trim($validated['notes']) : null
                            );
                        }
                    }
                }

                return redirect()->route('app.members.index')->with('success', "Member '{$member->full_name}' assigned to gym successfully!");
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage())->withInput();
            }
        }

        $existingLeadMember = null;
        $existingLeadMemberId = null;
        if ($request->filled('lead_id')) {
            $existingLeadMember = Member::where('tenant_id', $tenant?->id)->where('phone', $request->input('phone'))->first();
            if ($existingLeadMember) {
                $existingLeadMemberId = $existingLeadMember->id;
            }
        }

        $phoneRule = Rule::unique('members', 'phone')->where('tenant_id', $tenant?->id);
        if ($existingLeadMemberId) {
            $phoneRule->ignore($existingLeadMemberId);
        }

        $profileRules = [
            'member_code' => ['nullable', 'string', 'max:50', Rule::unique('members', 'member_code')->where('tenant_id', $tenant?->id)->ignore($existingLeadMemberId)],
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone' => ['required', 'string', 'max:30', $phoneRule],
            'alternate_phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'gender' => 'nullable|in:male,female,other,Male,Female,Other',
            'dob' => 'nullable|date',
            'blood_group' => 'nullable|string|max:10',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'whatsapp_disabled' => 'nullable|boolean',
            'emergency_contact_name' => 'nullable|string|max:100',
            'emergency_contact_phone' => 'nullable|string|max:30',
            'emergency_relation' => 'nullable|string|max:50',
            'lead_source' => 'nullable|string|max:100',
            'trainer_id' => 'nullable|string|max:50',
            'sales_rep_id' => 'nullable|string|max:50',
            'locker_number' => 'nullable|string|max:50',
            'max_daily_entries' => 'nullable|numeric|min:0',
            'weight' => 'nullable|numeric|min:0',
            'target_weight' => 'nullable|numeric|min:0',
            'height' => 'nullable|string|max:30',
            'height_unit' => 'nullable|string|in:cm,ft',
            'fitness_goal' => 'nullable|string|max:100',
            'medical_history' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:1000',
            'photo' => 'nullable|image|max:10240',
            'photo_data' => 'nullable|string',
            'id_documents' => 'nullable|array|max:10',
            'id_documents.*.type' => 'nullable|string|max:100',
            'id_documents.*.number' => 'nullable|string|max:150',
            'id_documents.*.front' => 'nullable|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'id_documents.*.back' => 'nullable|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ];
        $validated = $request->validate($profileRules + [
            'lead_id' => 'nullable|integer',
            'branch_id' => 'nullable|exists:branches,id',
            'membership_plan_id' => 'nullable|exists:membership_plans,id',
            'join_date' => 'nullable|date',
            'start_date' => 'nullable|date',
            'discount' => 'nullable|numeric|min:0',
            'initial_payment_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
            'transaction_reference' => 'nullable|string|max:100',
            'is_split_payment' => 'nullable|boolean',
            'split_method_1' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
            'split_amount_1' => 'nullable|numeric|min:0',
            'split_ref_1' => 'nullable|string|max:100',
            'split_method_2' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
            'split_amount_2' => 'nullable|numeric|min:0',
            'split_ref_2' => 'nullable|string|max:100',
            'split_cash_amount' => 'nullable|numeric|min:0',
            'split_online_amount' => 'nullable|numeric|min:0',
            'split_online_method' => 'nullable|string|in:upi,card,netbanking,cheque,cash,bank_transfer',
            'split_online_reference' => 'nullable|string|max:100',
        ]);

        $plan = empty($validated['membership_plan_id']) ? null : MembershipPlan::where('tenant_id', $tenant->id)
            ->findOrFail($validated['membership_plan_id']);
        $groupInputs = [];
        if ($plan && (in_array($plan->plan_type, ['duo', 'family', 'group'], true) || $plan->max_members > 1)) {
            $limit = $plan->plan_type === 'duo' ? 1 : ($plan->max_members > 1 ? $plan->max_members - 1 : 3);
            $groupRules = ['group_members' => "required|array|list|min:1|max:$limit", 'group_members.*' => 'required|array'];
            $profileRules['phone'] = ['required', 'string', 'max:30', 'distinct', 'different:phone',
                Rule::unique('members', 'phone')->where('tenant_id', $tenant->id)];
            $profileRules['member_code'] = ['nullable', 'string', 'max:50', 'distinct', 'different:member_code',
                Rule::unique('members', 'member_code')->where('tenant_id', $tenant->id)];
            $profileRules['trainer_id'] = ['nullable', 'integer', Rule::exists('trainers', 'id')->where('tenant_id', $tenant->id)];
            $profileRules['relation'] = 'nullable|string|max:50';
            foreach ($profileRules as $field => $rule) {
                $groupRules["group_members.*.$field"] = $rule;
            }
            $groupInputs = $request->validate($groupRules)['group_members'];
            $phones = [];
            foreach (array_merge([$validated], array_values($groupInputs)) as $person) {
                $number = preg_replace('/\D/', '', $person['phone']);
                if (strlen($number) === 12 && str_starts_with($number, '91')) {
                    $number = substr($number, 2);
                }
                if (strlen($number) !== 10 || isset($phones[$number])) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'group_members' => 'Enter a separate 10-digit mobile number for each member.',
                    ]);
                }
                $phones[$number] = true;
            }
        }

        try {
            // Prevent concurrent double submission
            $existingRecentMember = Member::where('tenant_id', $tenant->id)
                ->where('phone', $validated['phone'])
                ->where('first_name', $validated['first_name'])
                ->where('last_name', $validated['last_name'])
                ->where('created_at', '>=', now()->subSeconds(6))
                ->first();

            if ($existingRecentMember) {
                return redirect()->route('app.members.index')->with('success', "Member '{$validated['first_name']} {$validated['last_name']}' created successfully!");
            }

            $createPayload = $this->registrationPayload($tenant, $validated);
            $partners = [];
            foreach ($groupInputs as $input) {
                $partners[] = $this->registrationPayload($tenant, $input);
            }

            [$member, $membership, $enrolled] = DB::transaction(function () use (
                $tenant, $request, $validated, $createPayload, $existingLeadMemberId, $existingLeadMember, $plan, $partners
            ) {
                $membership = null;
                $enrolled = [];
                if ($existingLeadMemberId && isset($existingLeadMember)) {
                    $existingLeadMember->update($createPayload);
                    $member = $existingLeadMember;
                } else {
                    $member = $this->membershipService->createMember($tenant, $createPayload);
                }

                if (! empty($validated['membership_plan_id'])) {
                    $membershipOptions = [
                        'start_date' => $validated['start_date'] ?? $validated['join_date'] ?? now()->toDateString(),
                        'discount' => (float) ($validated['discount'] ?? 0),
                        'notes' => $validated['notes'] ?? null,
                    ];
                    $membership = $this->membershipService->assignMembership($member, $plan, $membershipOptions);

                    $isSplit = $request->boolean('is_split_payment');
                    $method1 = $request->input('split_method_1', 'cash');
                    $amt1 = (float) $request->input('split_amount_1', $request->input('split_cash_amount', 0));
                    $ref1 = $request->input('split_ref_1');

                    $method2 = $request->input('split_method_2', $request->input('split_online_method', 'upi'));
                    $amt2 = (float) $request->input('split_amount_2', $request->input('split_online_amount', 0));
                    $ref2 = $request->input('split_ref_2', $request->input('split_online_reference'));

                    if ($isSplit && ($amt1 > 0 || $amt2 > 0)) {
                        $totalPaid = $amt1 + $amt2;
                        if ($membership && $membership->final_amount !== null) {
                            $totalPaid = min((float) $membership->final_amount, $totalPaid);
                        }
                        $currency = $tenant?->currency_symbol ?? '₹';
                        $part1 = strtoupper($method1) . " {$currency}" . number_format($amt1, 2) . (!empty($ref1) ? " (Ref: {$ref1})" : '');
                        $part2 = strtoupper($method2) . " {$currency}" . number_format($amt2, 2) . (!empty($ref2) ? " (Ref: {$ref2})" : '');
                        $breakdown = "Split Payment: {$part1} + {$part2}";
                        $primaryRef = !empty($ref1) ? $ref1 : (!empty($ref2) ? $ref2 : null);

                        $notes = ! empty($validated['notes'])
                            ? trim($validated['notes']) . " | {$breakdown}"
                            : $breakdown;

                        $this->paymentService->recordPayment(
                            $member,
                            $totalPaid,
                            'split',
                            $membership,
                            $primaryRef,
                            $notes
                        );
                    } else {
                        $initialPay = (float) ($validated['initial_payment_amount'] ?? 0);
                        if ($membership && $membership->final_amount !== null) {
                            $initialPay = min((float) $membership->final_amount, $initialPay);
                        }
                        if ($initialPay > 0) {
                            $this->paymentService->recordPayment(
                                $member,
                                $initialPay,
                                $validated['payment_method'] ?? 'cash',
                                $membership,
                                $validated['transaction_reference'] ?? null,
                                ! empty($validated['notes']) ? trim($validated['notes']) : null
                            );
                        }
                    }

                    foreach ($partners as $payload) {
                        $payload['branch_id'] = $member->branch_id;
                        $payload['join_date'] = $member->join_date;
                        $payload['metadata'] += [
                            'relation' => $payload['relation'] ?? 'Member',
                            'group_primary_member_id' => $member->id,
                            'plan_type' => $plan->plan_type,
                            'linked_to' => $member->full_name,
                            'primary_membership_id' => $membership->id,
                        ];
                        $gMember = $this->membershipService->createMember($tenant, $payload);
                        $linked = Membership::create([
                            'tenant_id' => $tenant->id,
                            'branch_id' => $member->branch_id,
                            'member_id' => $gMember->id,
                            'membership_plan_id' => $plan->id,
                            'start_date' => $membership->start_date,
                            'end_date' => $membership->end_date,
                            'price' => 0.00,
                            'discount' => 0.00,
                            'tax' => 0.00,
                            'final_amount' => 0.00,
                            'paid_amount' => 0.00,
                            'status' => 'ACTIVE',
                            'notes' => "Linked to {$plan->name} (Primary: {$member->full_name})",
                        ]);
                        $gMember->update(['metadata' => $gMember->metadata + ['linked_membership_id' => $linked->id]]);
                        $enrolled[] = $gMember;
                    }
                }

                return [$member, $membership, $enrolled];
            });
            $enrolledGroupCount = count($enrolled);
            foreach ($enrolled as $partner) {
                try {
                    app(\App\Services\MemberAgreementService::class)->getOrCreateAgreementForMember($partner, true, 'whatsapp');
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Automatically generate personalized Digital Member Agreement
            $agreementShareUrl = null;
            $agreementWhatsAppUrl = null;
            try {
                $agreementService = app(\App\Services\MemberAgreementService::class);
                $agreement = $agreementService->getOrCreateAgreementForMember($member, true, 'whatsapp');
                $agreementShareUrl = $agreement->share_url;
                $agreementWhatsAppUrl = $agreement->whatsapp_share_url;
            } catch (\Throwable $e) {
                \Log::warning("Could not auto-generate agreement for member {$member->id}: " . $e->getMessage());
            }

            if ($request->filled('lead_id')) {
                $lead = Lead::where('tenant_id', $tenant->id)->find($request->input('lead_id'));
                if ($lead) {
                    $lead->update([
                        'status' => 'CONVERTED',
                        'stage' => 'PAID',
                        'converted_member_id' => $member->id,
                        'notes' => trim(($lead->notes ? $lead->notes . ' | ' : '') . "Converted to Member: {$member->full_name} ({$member->member_code})"),
                    ]);
                    $member->update(['lead_id' => $lead->id]);
                    ActivityLog::log('lead_converted', "Lead '{$lead->name}' successfully converted to Member '{$member->full_name}' ({$member->member_code})", $member);

                    $redir = redirect()->route('app.members.show', $member->id)->with('success', "Lead '{$lead->name}' converted to Member successfully! (Member ID: {$member->member_code})");
                    if ($agreementShareUrl) {
                        $redir->with('agreement_share_url', $agreementShareUrl)
                              ->with('agreement_whatsapp_url', $agreementWhatsAppUrl)
                              ->with('agreement_member_name', $member->full_name);
                    }
                    return $redir;
                }
            } else {
                $this->syncMatchingLeadsToPaidForMember($member, (float) ($membership->paid_amount ?? $membership->final_amount ?? 0));
            }

            $successMsg = $enrolledGroupCount > 0
                ? "Primary member '{$member->full_name}' and {$enrolledGroupCount} group member(s) enrolled successfully under {$plan->name}!"
                : "Member '{$member->full_name}' enrolled successfully! (Member ID: {$member->member_code})";

            $redir = redirect()->route('app.members.show', $member->id)->with('success', $successMsg);
            if ($agreementShareUrl) {
                $redir->with('agreement_share_url', $agreementShareUrl)
                      ->with('agreement_whatsapp_url', $agreementWhatsAppUrl)
                      ->with('agreement_member_name', $member->full_name);
            }

            return $redir;
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function updateMember(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $member = Member::with('activeMembership')->where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'member_code' => ['nullable', 'string', 'max:50', Rule::unique('members', 'member_code')->where('tenant_id', $tenant?->id ?? $member->tenant_id)->ignore($member->id)],
            'join_date' => 'nullable|date',
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone' => ['required', 'string', 'max:30', Rule::unique('members', 'phone')->where('tenant_id', $tenant?->id ?? $member->tenant_id)->ignore($member->id)],
            'alternate_phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'gender' => 'nullable|in:male,female,other,Male,Female,Other',
            'dob' => 'nullable|date',
            'blood_group' => 'nullable|string|max:10',
            'city' => 'nullable|string|max:100',
            'address' => 'nullable|string|max:500',
            'emergency_contact_name' => 'nullable|string|max:100',
            'emergency_contact_phone' => 'nullable|string|max:30',
            'emergency_relation' => 'nullable|string|max:50',
            'branch_id' => 'nullable|exists:branches,id',
            'status' => 'required|in:ACTIVE,INACTIVE,SUSPENDED,EXPIRED',
            'notes' => 'nullable|string|max:1000',
            'membership_plan_id' => 'nullable|exists:membership_plans,id',
            'membership_discount' => 'nullable|numeric|min:0|max:999999999',
            'membership_start_date' => 'nullable|date',
            'membership_end_date' => 'nullable|date',
            'recalculate_membership_validity' => 'nullable|boolean',
            'photo' => 'nullable|image|max:10240',
            'photo_data' => 'nullable|string',
            'remove_photo' => 'nullable|boolean',
            'weight' => 'nullable|numeric|min:0',
            'target_weight' => 'nullable|numeric|min:0',
            'height' => 'nullable|string|max:30',
            'height_unit' => 'nullable|string|in:cm,ft',
            'fitness_goal' => 'nullable|string|max:100',
            'medical_history' => 'nullable|string|max:1000',
        ]);

        $membership = $member->activeMembership ?? $member->memberships()->latest()->first();
        if ($membership) {
            $planChanged = !empty($validated['membership_plan_id']) && (int) $validated['membership_plan_id'] !== (int) $membership->membership_plan_id;
            $discountChanged = $request->has('membership_discount') && round((float) ($validated['membership_discount'] ?? 0), 2) !== round((float) $membership->discount, 2);
            if (($planChanged || $discountChanged) && ((float) $membership->paid_amount > 0 || $membership->payments()->exists() || \App\Services\MembershipCreditService::protectedMembership($membership))) {
                return back()->with('error', 'Use Upgrade Package to change a paid membership. Existing discounts and receipts are preserved.')->withInput();
            }
            $startChanged = !empty($validated['membership_start_date']) && $validated['membership_start_date'] !== $membership->start_date?->toDateString();
            if ($request->boolean('recalculate_membership_validity') || ($startChanged && !$planChanged)) {
                if (empty($validated['membership_start_date']) || !$membership->plan || $planChanged || $discountChanged || in_array($membership->status, ['CANCELLED', 'TRANSFERRED'], true)) {
                    return back()->with('error', 'Select a valid start date for the existing membership.')->withInput();
                }
                $start = Carbon::parse($validated['membership_start_date'])->startOfDay();
                $oldStart = $membership->start_date;
                if ($oldStart && $start->gt($oldStart) && $member->attendance()->whereDate('date', '>=', $oldStart->toDateString())->whereDate('date', '<', $start->toDateString())->exists()) {
                    return back()->with('error', 'Attendance exists before the proposed start date. Review the membership before shifting validity.')->withInput();
                }
                if (\App\Services\MembershipCreditService::protectedMembership($membership)) {
                    return back()->with('error', 'A membership linked to payment credit requires a reviewed validity adjustment.')->withInput();
                }
                $plan = $membership->plan;
                $end = match ($plan->duration_type) {
                    'days' => $start->copy()->addDays($plan->duration_value),
                    'years' => $start->copy()->addYears($plan->duration_value),
                    default => $start->copy()->addMonths($plan->duration_value),
                };
                if ($member->memberships()->where('id', '!=', $membership->id)->where('status', 'ACTIVE')->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString())->exists()) {
                    return back()->with('error', 'The adjusted validity overlaps another active membership.')->withInput();
                }
                $validated['membership_end_date'] = $end->toDateString();
            }
            if (!empty($validated['membership_end_date']) && Carbon::parse($validated['membership_end_date'])->lt(Carbon::parse($validated['membership_start_date'] ?? $membership->start_date))) {
                return back()->with('error', 'Membership expiry must not be before the start date.')->withInput();
            }
        }

        try {
            // Handle Photo Upload / Webcam Snapshot / Remove
            $photoPath = $member->photo_path;

            if ($request->hasFile('photo')) {
                // Delete previous file if exists
                if ($member->photo_path && Storage::disk('public')->exists($member->photo_path)) {
                    Storage::disk('public')->delete($member->photo_path);
                }
                $photoPath = $this->imageOptimizerService->optimizeAndStore($request->file('photo'), 'members/photos', 1200, 82);
            } elseif (! empty($validated['photo_data']) && str_starts_with($validated['photo_data'], 'data:image')) {
                if ($member->photo_path && Storage::disk('public')->exists($member->photo_path)) {
                    Storage::disk('public')->delete($member->photo_path);
                }
                $photoPath = $this->imageOptimizerService->optimizeAndStore($validated['photo_data'], 'members/photos', 1200, 82);
            } elseif ($request->boolean('remove_photo')) {
                if ($member->photo_path && Storage::disk('public')->exists($member->photo_path)) {
                    Storage::disk('public')->delete($member->photo_path);
                }
                $photoPath = null;
            }

            // Merge metadata (preserve existing keys not in form; allow clearing submitted keys)
            $metadata = $member->metadata ?? [];
            foreach ([
                'alternate_phone',
                'blood_group',
                'city',
                'emergency_relation',
                'weight',
                'target_weight',
                'height',
                'height_unit',
                'fitness_goal',
                'medical_history',
            ] as $metaKey) {
                if ($request->has($metaKey)) {
                    $metadata[$metaKey] = $validated[$metaKey] ?? null;
                }
            }

            $oldBranchId = $member->branch_id;
            $member->update([
                'member_code' => ! empty($validated['member_code']) ? $validated['member_code'] : $member->member_code,
                'join_date' => ! empty($validated['join_date']) ? $validated['join_date'] : $member->join_date,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'phone' => $validated['phone'],
                'email' => $validated['email'] ?? null,
                'gender' => ! empty($validated['gender']) ? strtolower($validated['gender']) : null,
                'dob' => $validated['dob'] ?? null,
                'photo_path' => $photoPath,
                'address' => $validated['address'] ?? null,
                'emergency_contact_name' => $validated['emergency_contact_name'] ?? null,
                'emergency_contact_phone' => $validated['emergency_contact_phone'] ?? null,
                'branch_id' => $validated['branch_id'] ?? $member->branch_id,
                'status' => $validated['status'],
                'notes' => $validated['notes'] ?? null,
                'metadata' => $metadata,
            ]);

            if ($member->branch_id && $member->branch_id !== $oldBranchId) {
                Membership::where('member_id', $member->id)->update(['branch_id' => $member->branch_id]);
                MemberPtPackage::where('member_id', $member->id)->update(['branch_id' => $member->branch_id]);
            }

            $this->syncLinkedMemberUser($member->fresh());

            $membership = $member->activeMembership ?? $member->memberships()->latest()->first();

            if (! empty($validated['membership_plan_id'])) {
                $plan = MembershipPlan::where('tenant_id', $member->tenant_id)->findOrFail($validated['membership_plan_id']);

                $startDate = ! empty($validated['membership_start_date'])
                    ? Carbon::parse($validated['membership_start_date'])
                    : ($membership?->start_date ?? Carbon::today());

                if (! empty($validated['membership_end_date'])) {
                    $endDate = Carbon::parse($validated['membership_end_date']);
                } else {
                    $endDate = match ($plan->duration_type) {
                        'days' => $startDate->copy()->addDays($plan->duration_value),
                        'months' => $startDate->copy()->addMonths($plan->duration_value),
                        'years' => $startDate->copy()->addYears($plan->duration_value),
                        default => $startDate->copy()->addMonth(),
                    };
                }

                if ($membership) {
                    $planChanged = $membership->membership_plan_id != $plan->id;
                    $hasDiscountInput = $request->has('membership_discount');
                    $requestedDiscount = $hasDiscountInput
                        ? max(0.0, (float) ($validated['membership_discount'] ?? 0))
                        : ($planChanged ? 0.0 : (float) ($membership->discount ?? 0));
                    $discountChanged = round($requestedDiscount, 2) !== round((float) ($membership->discount ?? 0), 2);

                    $membershipData = [
                        'membership_plan_id' => $plan->id,
                        'start_date' => $startDate->toDateString(),
                        'end_date' => $endDate->toDateString(),
                    ];

                    if (($planChanged || $discountChanged) && \App\Services\MembershipCreditService::protectedMembership($membership)) {
                        return back()->with('error', 'The plan or discount of a membership linked to payment credit cannot be changed.');
                    }
                    if ($planChanged || $discountChanged) {
                        $price = (float) $plan->price;
                        $discount = min($price, $requestedDiscount);
                        $taxRate = (float) $plan->tax_rate;
                        $taxableAmount = max(0, $price - $discount);
                        $tax = ($taxableAmount * $taxRate) / 100;
                        $membershipData['price'] = $price;
                        $membershipData['discount'] = $discount;
                        $membershipData['tax'] = $tax;
                        $membershipData['final_amount'] = $taxableAmount + $tax;
                    }

                    if ($endDate->isFuture() || $endDate->isToday()) {
                        $membershipData['status'] = 'ACTIVE';
                    }

                    $membership->update($membershipData);

                    ActivityLog::log('membership_updated', "Updated membership plan and validity for {$member->full_name} ({$plan->name}: {$startDate->format('d/m/Y')} to {$endDate->format('d/m/Y')})", $membership);
                } else {
                    $price = (float) $plan->price;
                    $discount = min($price, max(0.0, (float) ($validated['membership_discount'] ?? 0)));
                    $taxRate = (float) $plan->tax_rate;
                    $taxableAmount = max(0, $price - $discount);
                    $tax = ($taxableAmount * $taxRate) / 100;
                    $finalAmount = $taxableAmount + $tax;

                    $newMembership = Membership::create([
                        'tenant_id' => $member->tenant_id,
                        'branch_id' => $member->branch_id,
                        'member_id' => $member->id,
                        'membership_plan_id' => $plan->id,
                        'start_date' => $startDate->toDateString(),
                        'end_date' => $endDate->toDateString(),
                        'price' => $price,
                        'discount' => $discount,
                        'tax' => $tax,
                        'final_amount' => $finalAmount,
                        'paid_amount' => 0.00,
                        'status' => 'ACTIVE',
                    ]);

                    ActivityLog::log('membership_assigned', "Assigned plan '{$plan->name}' ({$startDate->format('d/m/Y')} to {$endDate->format('d/m/Y')}) to {$member->full_name}", $newMembership);
                }
            } elseif ($membership && (! empty($validated['membership_start_date']) || ! empty($validated['membership_end_date']))) {
                $updateDates = [];
                if (! empty($validated['membership_start_date'])) {
                    $updateDates['start_date'] = $validated['membership_start_date'];
                }
                if (! empty($validated['membership_end_date'])) {
                    $updateDates['end_date'] = $validated['membership_end_date'];
                    $parsedEnd = Carbon::parse($validated['membership_end_date']);
                    if ($parsedEnd->isFuture() || $parsedEnd->isToday()) {
                        $updateDates['status'] = 'ACTIVE';
                    }
                }
                $previousDates = ['start_date' => $membership->start_date?->toDateString(), 'end_date' => $membership->end_date?->toDateString()];
                $membership->update($updateDates);
                ActivityLog::log('membership_updated', "Updated membership validity for {$member->full_name}", $membership, ['previous_dates' => $previousDates, 'new_dates' => $updateDates]);
            }

            ActivityLog::log('member_updated', "Updated details for member {$member->full_name} ({$member->member_code})", $member);

            return back()->with('success', "Member '{$member->full_name}' details updated successfully!");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    private function assertWithinBalance(Membership $membership, float $amount, string $field): void
    {
        $due = max(0, round((float) $membership->final_amount - (float) $membership->paid_amount, 2));
        if ($amount > $due + 0.001) {
            throw ValidationException::withMessages([$field => 'Payment exceeds the membership balance due ('.number_format($due, 2).').']);
        }
    }

    public function collectMemberFee(Request $request, int $id): RedirectResponse
    {
        $member = Member::with('activeMembership')->findOrFail($id);

        $validated = $request->validate([
            'membership_id' => 'nullable|integer|exists:memberships,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
            'transaction_reference' => 'nullable|string|max:100',
            'is_split_payment' => 'nullable|boolean',
            'split_method_1' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
            'split_amount_1' => 'nullable|numeric|min:0',
            'split_ref_1' => 'nullable|string|max:100',
            'split_method_2' => 'nullable|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
            'split_amount_2' => 'nullable|numeric|min:0',
            'split_ref_2' => 'nullable|string|max:100',
            'split_cash_amount' => 'nullable|numeric|min:0',
            'split_online_amount' => 'nullable|numeric|min:0',
            'split_online_method' => 'nullable|string|in:upi,card,netbanking,cheque,cash,bank_transfer',
            'split_online_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $membership = $request->filled('membership_id')
            ? Membership::where('member_id', $member->id)->find($request->integer('membership_id'))
            : null;
        $membership = $membership ?? $member->activeMembership ?? $member->memberships()->latest()->first();

        $isSplit = $request->boolean('is_split_payment');
        $method1 = $request->input('split_method_1', 'cash');
        $amt1 = (float) $request->input('split_amount_1', $request->input('split_cash_amount', 0));
        $ref1 = $request->input('split_ref_1');

        $method2 = $request->input('split_method_2', $request->input('split_online_method', 'upi'));
        $amt2 = (float) $request->input('split_amount_2', $request->input('split_online_amount', 0));
        $ref2 = $request->input('split_ref_2', $request->input('split_online_reference'));

        if ($membership) {
            $this->assertWithinBalance($membership, $isSplit && ($amt1 > 0 || $amt2 > 0) ? $amt1 + $amt2 : (float) $validated['amount'], 'amount');
        }

        if ($isSplit && ($amt1 > 0 || $amt2 > 0)) {
            $totalCollected = $amt1 + $amt2;
            $currency = $member->tenant?->currency_symbol ?? '₹';
            $part1 = strtoupper($method1) . " {$currency}" . number_format($amt1, 2) . (!empty($ref1) ? " (Ref: {$ref1})" : '');
            $part2 = strtoupper($method2) . " {$currency}" . number_format($amt2, 2) . (!empty($ref2) ? " (Ref: {$ref2})" : '');
            $breakdown = "Split Payment: {$part1} + {$part2}";
            $primaryRef = !empty($ref1) ? $ref1 : (!empty($ref2) ? $ref2 : null);

            $notes = ! empty($validated['notes'])
                ? trim($validated['notes']) . " | {$breakdown}"
                : $breakdown;

            $this->paymentService->recordPayment(
                $member,
                $totalCollected,
                'split',
                $membership,
                $primaryRef,
                $notes
            );
        } else {
            $totalCollected = (float) $validated['amount'];
            $this->paymentService->recordPayment(
                $member,
                $totalCollected,
                $validated['payment_method'] ?? 'cash',
                $membership,
                $validated['transaction_reference'] ?? null,
                ! empty($validated['notes']) ? trim($validated['notes']) : null
            );
        }

        $currency = auth()->user()->tenant?->currency_symbol ?? '₹';

        return back()->with('success', "Payment of {$currency}".number_format($totalCollected, 2)." collected successfully from {$member->full_name}!");
    }

    public function deleteMember(int $id): RedirectResponse
    {
        return DB::transaction(function () use ($id) {
            Member::where('id', $id)->lockForUpdate()->firstOrFail();
            $member = Member::findOrFail($id);
            if (\App\Services\MembershipCreditService::protectedMember($member)) {
                return back()->with('error', 'This member has allocated payment credits and cannot be deleted.');
            }
            $name = $member->full_name;
    
            if (DB::table('recorded_refunds')->where('tenant_id',$member->tenant_id)
                ->whereIn('payment_id',MemberPayment::where('member_id',$member->id)->select('id'))->exists()) {
                return back()->with('error','This member has recorded refunds.');
            }
            // Receipts are financial records and stay in reports after the member is removed.
            Membership::where('member_id', $member->id)->delete();
            $member->delete();
    
            ActivityLog::log('member_deleted', "Deleted member {$name}");
    
            return back()->with('success', "Member '{$name}' deleted successfully.");
        });
    }

    public function editMember(int $id): RedirectResponse
    {
        return redirect()->route('app.members.show', ['id' => $id, 'edit' => 1]);
    }

    public function showMember(int $id): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = auth()->user();

        if ($user && ($user->role === 'trainer' || ($user->isTrainer() && !$user->isGymOwner() && !$user->isSuperAdmin()))) {
            $trainerProfile = $user->trainerProfile ?? Trainer::where('tenant_id', $tenant->id)->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if (!empty($user->phone)) $q->orWhere('phone', $user->phone);
                if (!empty($user->email)) $q->orWhere('email', $user->email);
            })->first();

            $isAssigned = Member::where('tenant_id', $tenant->id)
                ->where('id', $id)
                ->where(function ($q) use ($trainerProfile) {
                    $q->where('trainer_id', $trainerProfile->id)
                      ->orWhereHas('memberPtPackages', fn ($sub) => $sub->where('trainer_id', $trainerProfile->id));
                })
                ->exists();

            if (!$trainerProfile || !$isAssigned) {
                abort(403, 'Unauthorized access: You are only allowed to view your assigned PT clients.');
            }
        }

        $member = Member::with([
            'branch',
            'activeMembership.plan',
            'activeMembership.payments',
            'memberships.plan',
            'memberships.payments',
            'payments.membership.plan',
            'attendance' => fn ($q) => $q->latest()->take(30),
            'workoutPlans.exercises',
            'workoutPlans.trainer',
            'dietPlans.meals',
            'dietPlans.trainer',
            'classBookings.schedule.gymClass.instructor',
            'classBookings.schedule.trainer',
            'serviceBookings.service',
            'assignedTrainer',
            'memberPtPackages.trainer',
            'memberPtPackages.ptPlan',
            'ptSessions' => fn ($q) => $q->with(['trainer', 'memberPtPackage'])->orderByDesc('session_date')->orderByDesc('start_time')->take(50),
        ])->findOrFail($id);

        $membershipPlans = MembershipPlan::where('is_active', true)->get();
        $ptPlans = PtPlan::where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $branches = Branch::all();
        $trainers = Trainer::where('status', 'ACTIVE')->get();
        $staff = User::activeStaffForTenant($tenant->id)->get();

        $activePtTrainer = $member->memberPtPackages
            ->where('status', 'ACTIVE')
            ->sortByDesc('id')
            ->first(fn ($pkg) => ! empty($pkg->trainer_id))
            ?->trainer;

        $trainerId = $member->trainer_id ?? ($member->metadata['trainer_id'] ?? null);
        $assignedTrainer = $activePtTrainer ?? $member->assignedTrainer ?? ($trainerId ? Trainer::find($trainerId) : null);

        $salesRepId = $member->metadata['sales_rep_id'] ?? null;
        $salesRep = $salesRepId ? User::where('tenant_id', $tenant->id)->find($salesRepId) : null;

        $activeMembership = $member->activeMembership ?? $member->memberships()->latest()->first();
        $daysLeft = $activeMembership ? (int) now()->startOfDay()->diffInDays($activeMembership->end_date->startOfDay(), false) : null;

        $joinDate = $member->join_date ?? $member->created_at;
        $monthsActive = $joinDate ? max(1, (int) $joinDate->diffInMonths(now())) : 1;

        $lastAttendance = $member->attendance()->latest()->first();

        $paymentIds = $member->payments()->pluck('id')->toArray();
        $membershipIds = $member->memberships()->pluck('id')->toArray();

        $auditLogs = ActivityLog::where(function ($q) use ($member, $paymentIds, $membershipIds) {
            $q->where(function ($sub) use ($member) {
                $sub->where('subject_type', Member::class)
                    ->where('subject_id', $member->id);
            });
            if (! empty($paymentIds)) {
                $q->orWhere(function ($sub) use ($paymentIds) {
                    $sub->where('subject_type', MemberPayment::class)
                        ->whereIn('subject_id', $paymentIds);
                });
            }
            if (! empty($membershipIds)) {
                $q->orWhere(function ($sub) use ($membershipIds) {
                    $sub->where('subject_type', Membership::class)
                        ->whereIn('subject_id', $membershipIds);
                });
            }
        })
        ->with('user')
        ->latest()
        ->take(50)
        ->get();

        $availableClassSchedules = ClassSchedule::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->with(['gymClass.instructor', 'trainer'])
            ->get();

        $allGymClasses = GymClass::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->with(['schedules.trainer', 'instructor'])
            ->get();

        $availableServices = GymService::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->get();

        $templateWorkoutPlans = WorkoutPlan::where('tenant_id', $tenant->id)
            ->where('is_template', true)
            ->with(['exercises', 'trainer'])
            ->get();

        $templateDietPlans = DietPlan::where('tenant_id', $tenant->id)
            ->where('is_template', true)
            ->with(['meals', 'trainer'])
            ->get();

        $latestAgreement = $member->latestAgreement;
        if (! $latestAgreement) {
            try {
                $latestAgreement = app(\App\Services\MemberAgreementService::class)->getOrCreateAgreementForMember($member);
            } catch (\Throwable $e) {
                $latestAgreement = null;
            }
        }

        $hikvisionDevicesCount = Device::where('tenant_id', $tenant->id)
            ->whereIn('type', ['hikvision_facial', 'hikvision_turnstile'])
            ->count();

        $pendingBiometricCommandCount = \Illuminate\Support\Facades\Schema::hasTable('device_access_commands')
            ? \App\Models\DeviceAccessCommand::where('tenant_id', $tenant->id)
                ->where('member_id', $member->id)
                ->where('status', 'pending')
                ->count()
            : 0;

        $joinedWith = [];
        if (!$user->isMember() && ($user->isGymOwner() || $user->isSuperAdmin()
            || (!$user->isTrainer() && $user->hasPermission('members.view')))) {
            $joinedWith = app(\App\Services\EnrollmentHistory::class)->joinedWith($member);
        }

        return view('app.members.show', compact(
            'joinedWith',
            'member',
            'latestAgreement',
            'activeMembership',
            'daysLeft',
            'monthsActive',
            'lastAttendance',
            'membershipPlans',
            'ptPlans',
            'branches',
            'trainers',
            'staff',
            'assignedTrainer',
            'salesRep',
            'auditLogs',
            'availableClassSchedules',
            'allGymClasses',
            'availableServices',
            'templateWorkoutPlans',
            'templateDietPlans',
            'hikvisionDevicesCount',
            'pendingBiometricCommandCount'
        ));
    }

    /**
     * Enforce ownership for member invoice viewing and granular permissions for staff.
     *
     * @param  array<int, string>  $staffPermissions
     */
    protected function authorizeInvoiceAccess(User $user, ?Member $member, array $staffPermissions): void
    {
        if ($user->isMember()) {
            $hasLinkedProfile = Member::withoutGlobalScopes()->where('user_id', $user->id)->exists();
            $isOwnInvoice = $member && (
                ($member->user_id && (int) $member->user_id === (int) $user->id)
                || (! $hasLinkedProfile && ! $member->user_id && (
                    (! empty($user->phone) && $member->phone === $user->phone)
                    || (! empty($user->email) && $member->email === $user->email)
                ))
            );

            abort_unless($isOwnInvoice, 403, 'Unauthorized to view this invoice.');

            return;
        }

        if (! $user->isSuperAdmin() && ! $user->isGymOwner() && ! $user->hasAnyPermission($staffPermissions)) {
            abort(403, 'Unauthorized to view invoices.');
        }
    }

    public function showInvoice(int $id): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $payment = MemberPayment::where('tenant_id', $tenant->id)
            ->with(['member.branch', 'membership.plan', 'receivedBy'])
            ->findOrFail($id);
        $this->authorizeInvoiceAccess(auth()->user(), $payment->member, ['payments.invoice_view', 'payments.view']);

        $member = $payment->member;
        $supplementOrders = \App\Models\SupplementOrder::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('member_payment_id', $payment->id)
            ->with('item')
            ->get();
        $isSupplement = $supplementOrders->isNotEmpty() || str_starts_with((string) $payment->invoice_number, 'SUP-');

        $membership = $isSupplement ? null : ($payment->membership ?? $member->activeMembership ?? $member->memberships()->latest()->first());
        $plan = $membership?->plan;

        $ptPackage = $isSupplement ? null : app(\App\Services\FinancialCalculationService::class)->resolvePtPackage($payment);
        if ($ptPackage) {
            $membership = $plan = null;
        }

        return view('app.invoices.show', compact('payment', 'member', 'membership', 'plan', 'tenant', 'ptPackage', 'supplementOrders'));
    }

    public function showPtPackageInvoice(int $id): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $ptPackage = MemberPtPackage::with(['member.branch', 'trainer', 'ptPlan'])
            ->where('tenant_id', $tenant->id)
            ->findOrFail($id);

        $member = $ptPackage->member;
        $this->authorizeInvoiceAccess(auth()->user(), $member, ['payments.invoice_view', 'payments.view', 'pt.view']);

        $financial = app(\App\Services\FinancialCalculationService::class);
        $payment = MemberPayment::where('tenant_id', $tenant->id)->where('member_id', $member->id)
            ->collected()->personalTraining()->latest('payment_date')->latest('id')->get()
            ->first(fn ($receipt) => $financial->resolvePtPackage($receipt)?->id === $ptPackage->id);

        abort_unless($payment, 404, 'No recorded payment receipt for this PT package.');

        $membership = null;
        $plan = null;

        return view('app.invoices.show', compact('payment', 'member', 'membership', 'plan', 'tenant', 'ptPackage'));
    }

    public function showPublicInvoice(int $id, string $hash): View
    {
        $expectedHash = substr(hash_hmac('sha256', (string) $id, config('app.key') ?: 'gym-console-secret'), 0, 16);
        if (! hash_equals($expectedHash, $hash)) {
            abort(403, 'Invalid or expired invoice link.');
        }

        $payment = MemberPayment::with(['tenant', 'branch', 'member.branch', 'membership.plan', 'receivedBy'])->findOrFail($id);
        $tenant = $payment->tenant ?? TenantContext::getTenant() ?? Tenant::find($payment->tenant_id) ?? Tenant::first();
        $member = $payment->member;
        $supplementOrders = \App\Models\SupplementOrder::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('member_payment_id', $payment->id)
            ->with('item')
            ->get();
        $isSupplement = $supplementOrders->isNotEmpty() || str_starts_with((string) $payment->invoice_number, 'SUP-');

        $membership = $isSupplement ? null : ($payment->membership ?? $member?->activeMembership ?? $member?->memberships()->latest()->first());
        $plan = $membership?->plan;

        $ptPackage = $isSupplement ? null : app(\App\Services\FinancialCalculationService::class)->resolvePtPackage($payment);
        if ($ptPackage) {
            $membership = $plan = null;
        }

        return view('app.invoices.show', compact('payment', 'member', 'membership', 'plan', 'tenant', 'ptPackage', 'supplementOrders'));
    }

    public function toggleFreezeMember(int $id): RedirectResponse
    {
        $member = Member::findOrFail($id);
        if ($member->status === 'SUSPENDED') {
            $member->update(['status' => 'ACTIVE']);
            $msg = "Member '{$member->full_name}' account has been reactivated / un-frozen.";
        } else {
            $member->update(['status' => 'SUSPENDED']);
            $msg = "Member '{$member->full_name}' account has been frozen.";
        }

        $this->syncLinkedMemberUser($member->fresh());

        return back()->with('success', $msg);
    }

    /**
     * Keep a linked member portal User record in sync with Member profile/status changes.
     */
    private function syncLinkedMemberUser(?Member $member): void
    {
        if (! $member || ! $member->user_id) {
            return;
        }

        $linkedUser = User::where('tenant_id', $member->tenant_id)->find($member->user_id);
        if (! $linkedUser || $linkedUser->role !== 'member') {
            return;
        }

        $userStatus = match ($member->status) {
            'SUSPENDED' => 'SUSPENDED',
            'INACTIVE', 'EXPIRED' => 'INACTIVE',
            default => 'ACTIVE',
        };

        $avatarUrl = null;
        if (! empty($member->photo_path)) {
            $avatarUrl = Str::startsWith($member->photo_path, ['https://', 'http://', '/'])
                ? $member->photo_path
                : '/storage/'.ltrim($member->photo_path, '/');
        }

        $update = [
            'name' => trim($member->full_name) ?: $linkedUser->name,
            'phone' => $member->phone ?: $linkedUser->phone,
            'status' => $userStatus,
            'avatar_url' => $avatarUrl,
        ];

        if (! empty($member->email) && ! User::where('email', $member->email)->where('id', '!=', $linkedUser->id)->exists()) {
            $update['email'] = $member->email;
        }

        $linkedUser->update($update);
    }

    public function upgradeMemberPackage(Request $request, int $id): RedirectResponse
    {
        $tenant = $this->resolveTenant();
        $user = $request->user();
        abort_unless($tenant && ($user->isGymOwner() || $user->isSuperAdmin() ||
            ($user->hasPermission('payments.record') && $user->hasPermission('memberships.edit'))), 403);
        $data = $request->validate([
            'source_membership_id' => 'required|integer',
            'membership_plan_id' => 'required|integer',
            'discount' => 'nullable|numeric|min:0|decimal:0,2',
            'paid_now' => 'nullable|numeric|min:0|decimal:0,2',
            'payment_method' => 'required|in:cash,upi,card,netbanking,cheque',
            'payment_date' => 'nullable|date',
            'transaction_reference' => 'nullable|string|max:100',
            'use_member_credit' => 'nullable|boolean',
            'reason' => 'required|string|max:500',
            'request_id' => 'required|uuid',
        ]);
        $member = Member::where('tenant_id', $tenant->id)->findOrFail($id);
        $source = Membership::where('tenant_id', $tenant->id)->where('member_id', $member->id)->findOrFail($data['source_membership_id']);
        $plan = MembershipPlan::where('tenant_id', $tenant->id)->where('is_active', true)->findOrFail($data['membership_plan_id']);
        $conversion = app(\App\Services\PackageConversionService::class)->convertMembership($member, $source, $plan, $data);

        return back()->with('success', ucfirst($conversion->direction).' completed. Previous payment adjusted and original receipts preserved.');
    }

    public function convertPtPackage(Request $request, int $id): RedirectResponse
    {
        $tenant = $this->resolveTenant();
        $data = $request->validate([
            'source_pt_package_id' => 'required|integer',
            'pt_plan_id' => 'required|integer',
            'discount' => 'nullable|numeric|min:0|decimal:0,2',
            'paid_now' => 'nullable|numeric|min:0|decimal:0,2',
            'payment_method' => 'required|in:cash,upi,card,netbanking,cheque',
            'payment_date' => 'nullable|date',
            'transaction_reference' => 'nullable|string|max:100',
            'use_member_credit' => 'nullable|boolean',
            'reason' => 'required|string|max:500',
            'request_id' => 'required|uuid',
        ]);
        $member = Member::where('tenant_id', $tenant->id)->findOrFail($id);
        $source = MemberPtPackage::where('tenant_id', $tenant->id)->where('member_id', $member->id)->findOrFail($data['source_pt_package_id']);
        $plan = PtPlan::where('tenant_id', $tenant->id)->where('is_active', true)->findOrFail($data['pt_plan_id']);
        $conversion = app(\App\Services\PackageConversionService::class)->convertPt($member, $source, $plan, $data);

        return back()->with('success', 'PT package '.strtolower($conversion->direction).' completed. Payment and used sessions were preserved.');
    }

    public function addMemberSubscription(Request $request, int $id): RedirectResponse
    {
        $member = Member::findOrFail($id);

        $validated = $request->validate([
            'membership_plan_id' => 'required|exists:membership_plans,id',
            'start_date' => 'nullable|date',
            'discount' => 'nullable|numeric|min:0',
            'initial_payment_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:50',
            'transaction_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
            'credit_mode' => 'nullable|in:none,full,partial',
            'credit_ids' => 'nullable|array|max:100',
            'credit_ids.*' => 'integer|distinct',
            'credit_amount' => 'nullable|numeric|min:0|max:999999999|decimal:0,2',
            'credit_reason' => 'nullable|string|max:500',
            'credit_request_id' => 'nullable|uuid',
        ]);

        try {
            $mode = $validated['credit_mode'] ?? 'none';
            if ($mode !== 'none') {
                $user = $request->user();
                abort_unless($user->isGymOwner() || $user->isSuperAdmin() ||
                    ($user->hasPermission('payments.record') && $user->hasPermission('memberships.edit')), 403);
                $request->validate([
                    'credit_ids' => 'required|array|min:1|max:100',
                    'credit_reason' => 'required|string|max:500',
                    'credit_amount' => 'required_if:credit_mode,partial|nullable|numeric|min:0.01|decimal:0,2',
                    'credit_request_id' => 'required|uuid',
                    'initial_payment_amount' => 'nullable|numeric|min:0|decimal:0,2',
                ]);
                if (! \Illuminate\Support\Facades\Schema::hasTable('membership_payment_credits')) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['credit_mode' => 'Payment credit migration is required.']);
                }
                return DB::transaction(function () use ($member, $validated, $mode) {
                    $member = Member::where('tenant_id', $member->tenant_id)->lockForUpdate()->findOrFail($member->id);
                    $plan = MembershipPlan::where('tenant_id', $member->tenant_id)->where('is_active', true)->findOrFail($validated['membership_plan_id']);
                    if (DB::table('membership_payment_credits')->where('tenant_id', $member->tenant_id)->where('member_id', $member->id)
                        ->where('request_id', $validated['credit_request_id'])->exists()) {
                        return back()->with('success', 'This membership adjustment has already been recorded.');
                    }
                    if ($plan->duration_type === 'days' && (int) $plan->duration_value <= 7) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['membership_plan_id' => 'Select a longer membership plan when adjusting a previous payment.']);
                    }
                    $membership = $this->membershipService->assignMembership($member, $plan, [
                        'start_date' => $validated['start_date'] ?? now()->toDateString(),
                        'discount' => (float) ($validated['discount'] ?? 0),
                        'notes' => $validated['notes'] ?? 'Added from member profile',
                    ]);
                    $credit = \App\Services\MembershipCreditService::apply($member, $membership,
                        $validated['credit_ids'], $mode,
                        \App\Services\MembershipCreditService::cents($validated['credit_amount'] ?? 0),
                        trim($validated['credit_reason']), $validated['credit_request_id']);
                    $received = \App\Services\MembershipCreditService::cents($validated['initial_payment_amount'] ?? 0);
                    if ($received > \App\Services\MembershipCreditService::cents($membership->final_amount) - $credit) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['initial_payment_amount' => 'Payment exceeds the balance after credit adjustment.']);
                    }
                    if ($received > 0) {
                        $this->paymentService->recordPayment($member, $received / 100, $validated['payment_method'] ?? 'cash',
                            $membership, $validated['transaction_reference'] ?? null, $validated['notes'] ?? null);
                    }
                    ActivityLog::log('membership_credit_applied', 'Previous payment credit applied: ' . number_format($credit / 100, 2), $membership, [
                        'credit_cents' => $credit, 'source_payment_ids' => $validated['credit_ids'], 'reason' => $validated['credit_reason'],
                    ]);
                    return back()->with('success', 'Membership assigned and previous payment credit applied.');
                });
            }
            $plan = MembershipPlan::findOrFail($validated['membership_plan_id']);
            $membershipOptions = [
                'start_date' => $validated['start_date'] ?? now()->toDateString(),
                'discount' => (float) ($validated['discount'] ?? 0),
                'notes' => $validated['notes'] ?? 'Added from member profile',
            ];
            $membership = $this->membershipService->assignMembership($member, $plan, $membershipOptions);

            $initialPay = (float) ($validated['initial_payment_amount'] ?? 0);
            if ($initialPay > 0) {
                $this->paymentService->recordPayment(
                    $member,
                    $initialPay,
                    $validated['payment_method'] ?? 'cash',
                    $membership,
                    $validated['transaction_reference'] ?? null,
                    ! empty($validated['notes']) ? trim($validated['notes']) : null
                );
            }

            $this->syncMatchingLeadsToPaidForMember($member, $initialPay > 0 ? $initialPay : (float) ($membership->final_amount ?? 0));

            return back()->with('success', "New subscription '{$plan->name}' assigned to '{$member->full_name}' successfully!");
        } catch (\Illuminate\Validation\ValidationException | \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function cancelMembership(Request $request, int $id): RedirectResponse
    {
        return DB::transaction(function () use ($request, $id) {
            Member::where('id', $id)->lockForUpdate()->firstOrFail();
            $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
            $member = Member::where('tenant_id', $tenant->id)->findOrFail($id);
    
            $membershipId = $request->input('membership_id');
            $membership = $membershipId
                ? Membership::where('tenant_id', $tenant->id)->where('member_id', $member->id)->findOrFail($membershipId)
                : ($member->activeMembership ?? $member->memberships()->latest()->first());
    
            if (! $membership) {
                return back()->with('error', 'No membership subscription found to cancel.');
            }
            if (\App\Services\MembershipCreditService::protectedMembership($membership)) {
                return back()->with('error', 'This membership has allocated payment credits and cannot be cancelled.');
            }
    
            $reason = trim($request->input('reason', 'Membership cancelled by gym administrator'));
            $voidFee = $request->boolean('void_fee', true);
    
            // Update Membership
            $auditNote = sprintf(
                '[CANCELLED on %s by %s | Reason: %s]',
                now()->format('d/m/Y H:i'),
                auth()->user()->name,
                $reason
            );
            $existingNotes = $membership->notes ? trim($membership->notes) : '';
            $membership->update([
                'status' => 'CANCELLED',
                'notes' => $existingNotes ? ($existingNotes . "\n" . $auditNote) : $auditNote,
            ]);
    
            // If member has no other active memberships, set member status to INACTIVE
            $otherActive = Membership::where('tenant_id', $tenant->id)
                ->where('member_id', $member->id)
                ->where('id', '!=', $membership->id)
                ->where('status', 'ACTIVE')
                ->exists();
    
            if (! $otherActive) {
                $member->update(['status' => 'INACTIVE']);
                $this->syncLinkedMemberUser($member->fresh());
            }
    
            // Void or transfer fee from dashboard revenue
            if ($voidFee) {
                foreach ($membership->payments as $pay) {
                    $payNote = sprintf('[TRANSFERRED / CANCELLED on %s by %s | %s]', now()->format('d/m/Y H:i'), auth()->user()->name, $reason);
                    $existPayNotes = $pay->notes ? trim($pay->notes) : '';
                    $pay->update([
                        'notes' => $existPayNotes ? ($existPayNotes . "\n" . $payNote) : $payNote,
                    ]);
                }
            }
    
            ActivityLog::log(
                'membership_cancelled',
                "Cancelled membership for {$member->full_name} ({$membership->plan?->name}) - Reason: {$reason}",
                $membership
            );
    
            return back()->with('success', "Membership for '{$member->full_name}' has been cancelled and excluded from active dashboard revenue.");
        });
    }

    public function addPtPackage(Request $request, int $id): RedirectResponse
    {
        $member = Member::findOrFail($id);
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'trainer_id' => 'required|exists:trainers,id',
            'pt_package_name' => 'required|string|max:150',
            'sessions' => 'nullable|integer|min:1',
            'validity_days' => 'nullable|integer|min:1',
            'start_date' => 'required|date',
            'amount' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'tax' => 'nullable|numeric|min:0',
            'collected_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|in:cash,upi,card,netbanking,cheque',
            'transaction_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ], [
            'trainer_id.required' => 'Assigned Trainer / Coach is mandatory for adding a PT Package.',
            'trainer_id.exists' => 'The selected Trainer / Coach does not exist.',
        ]);

        try {
            return DB::transaction(function () use ($validated, $member, $tenant) {
            Member::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($member->id);
            $trainer = Trainer::findOrFail($validated['trainer_id']);
            $startDate = Carbon::parse($validated['start_date']);
            $validity = (int) ($validated['validity_days'] ?? 30);
            $endDate = $startDate->copy()->addDays($validity);

            $meta = $member->metadata ?? [];
            $ptPackages = $meta['pt_packages'] ?? [];

            $ptEntry = [
                'id' => uniqid('pt_'),
                'package_name' => $validated['pt_package_name'],
                'trainer_id' => $trainer?->id,
                'trainer_name' => $trainer?->full_name ?? 'Assigned Trainer',
                'sessions' => (int) ($validated['sessions'] ?? 12),
                'remaining_sessions' => (int) ($validated['sessions'] ?? 12),
                'validity_days' => $validity,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'amount' => (float) $validated['amount'],
                'discount' => (float) ($validated['discount'] ?? 0),
                'tax' => (float) ($validated['tax'] ?? 0),
                'total' => max(0, (float) $validated['amount'] - (float) ($validated['discount'] ?? 0) + (float) ($validated['tax'] ?? 0)),
                'paid' => (float) ($validated['collected_amount'] ?? 0),
                'status' => 'ACTIVE',
                'created_at' => now()->toDateTimeString(),
            ];

            if ($trainer) {
                $meta['trainer_id'] = $trainer->id;
            }

            array_unshift($ptPackages, $ptEntry);
            $meta['pt_packages'] = $ptPackages;
            $member->update(['metadata' => $meta]);

            // Create persistent MemberPtPackage record
            $totalAmount = max(0, (float) $validated['amount'] - (float) ($validated['discount'] ?? 0) + (float) ($validated['tax'] ?? 0));
            $collected = (float) ($validated['collected_amount'] ?? 0);

            $ptRecord = MemberPtPackage::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $member->branch_id,
                'member_id' => $member->id,
                'trainer_id' => $trainer?->id,
                'package_name' => $validated['pt_package_name'],
                'total_sessions' => (int) ($validated['sessions'] ?? 12),
                'used_sessions' => 0,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'price' => (float) $validated['amount'],
                'discount' => (float) ($validated['discount'] ?? 0),
                'final_amount' => $totalAmount,
                'paid_amount' => $collected,
                'trainer_commission_percent' => $trainer?->commission_percent ?? 40.0,
                'status' => 'ACTIVE',
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($trainer) {
                $member->update(['trainer_id' => $trainer->id]);
            }

            if ($collected > 0) {
                $invoiceNumber = MemberPayment::generateInvoiceNumber((int) $tenant->id);

                MemberPayment::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $member->branch_id,
                    'member_id' => $member->id,
                    'membership_id' => null,
                    'member_pt_package_id' => $ptRecord->id,
                    'invoice_number' => $invoiceNumber,
                    'amount' => $collected,
                    'payment_date' => now()->toDateString(),
                    'payment_method' => $validated['payment_method'] ?? 'cash',
                    'transaction_reference' => $validated['transaction_reference'] ?? null,
                    'received_by_user_id' => auth()->id(),
                    'notes' => "PT Package: {$validated['pt_package_name']} (".($trainer ? $trainer->full_name : 'Trainer').')',
                ]);
            }

            ActivityLog::log('pt_package_assigned', "Assigned PT Package '{$validated['pt_package_name']}' to {$member->full_name}");

            return back()->with('success', "Personal Training package assigned to '{$member->full_name}' successfully!");
            });
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function storeMemberMeasurement(Request $request, int $id): RedirectResponse
    {
        $member = Member::findOrFail($id);

        $validated = $request->validate(Member::measurementValidationRules(true));

        $member->recordMeasurement($validated, auth()->user()->name ?? 'Staff');

        ActivityLog::log('measurement_logged', "Logged body measurements for member {$member->full_name}", $member);

        return back()->with('success', "Body measurements logged successfully for {$member->full_name}!");
    }

    public function memberships(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $query = Membership::with(['member', 'plan', 'branch'])
            ->whereNotIn('status', ['CANCELLED', 'TRANSFERRED']);

        if ($request->filled('date_filter')) {
            $df = $request->date_filter;
            if ($df === 'today') {
                $query->whereDate('start_date', now()->toDateString());
            } elseif ($df === 'yesterday') {
                $query->whereDate('start_date', now()->subDay()->toDateString());
            } elseif ($df === 'mtd' || $df === 'month_till_date') {
                $query->where('start_date', '>=', now()->startOfMonth()->toDateString());
            } elseif ($df === 'last_month') {
                $query->whereBetween('start_date', [now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString()]);
            } elseif ($df === '30d') {
                $query->where('start_date', '>=', now()->subDays(30)->toDateString());
            } elseif ($df === '90d') {
                $query->where('start_date', '>=', now()->subDays(90)->toDateString());
            } elseif ($df === '6m') {
                $query->where('start_date', '>=', now()->subMonths(5)->startOfMonth()->toDateString());
            } elseif ($df === 'ytd' || $df === 'this_year') {
                $query->where('start_date', '>=', now()->startOfYear()->toDateString());
            }
        }

        $memberships = $query->latest('id')->paginate(15)->withQueryString();
        $plans = MembershipPlan::latest()->get();
        $members = Member::where('status', 'ACTIVE')->get();

        return view('app.memberships.index', compact('memberships', 'plans', 'members'));
    }

    public function storeMembershipPlan(Request $request): RedirectResponse
    {
        $u = auth()->user();
        if (! $u->isGymOwner() && ! $u->hasPermission('plans.create') && ! $u->hasPermission('memberships.create') && ! $u->hasPermission('memberships.manage')) {
            abort(403, 'Unauthorized. You do not have permission to create membership plans.');
        }

        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        if (! $request->filled('plan_type')) {
            $request->merge(['plan_type' => 'single']);
        }
        if (! $request->filled('duration_type')) {
            $request->merge(['duration_type' => 'months']);
        }
        if (! $request->filled('duration_value')) {
            $request->merge(['duration_value' => 1]);
        }
        if (! $request->filled('price')) {
            $request->merge(['price' => 0]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'plan_type' => 'required|in:single,duo,family,group',
            'max_members' => 'nullable|integer|min:1|max:50',
            'duration_type' => 'required|in:days,months,years',
            'duration_value' => 'required|integer|min:1',
            'price' => 'required|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $defaultCapacity = match ($validated['plan_type'] ?? 'single') {
            'duo' => 2,
            'family' => 4,
            'group' => 5,
            default => 1,
        };
        $validated['max_members'] = ($validated['plan_type'] === 'single') 
            ? 1 
            : (! empty($validated['max_members']) ? max(1, (int) $validated['max_members']) : $defaultCapacity);
        $validated['tenant_id'] = $tenant->id;
        $validated['is_active'] = $request->boolean('is_active', true);

        MembershipPlan::create($validated);

        return back()->with('success', "Membership Plan '{$validated['name']}' created successfully!");
    }

    public function updateMembershipPlan(Request $request, int $id): RedirectResponse
    {
        $u = auth()->user();
        if (! $u->isGymOwner() && ! $u->hasPermission('plans.edit') && ! $u->hasPermission('memberships.edit') && ! $u->hasPermission('memberships.manage') && ! $u->hasPermission('plans.create')) {
            abort(403, 'Unauthorized. You do not have permission to edit membership plans.');
        }

        $plan = MembershipPlan::findOrFail($id);

        if (! $request->filled('plan_type')) {
            $request->merge(['plan_type' => 'single']);
        }
        if (! $request->filled('duration_type')) {
            $request->merge(['duration_type' => 'months']);
        }
        if (! $request->filled('duration_value')) {
            $request->merge(['duration_value' => 1]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'plan_type' => 'required|in:single,duo,family,group',
            'max_members' => 'nullable|integer|min:1|max:50',
            'duration_type' => 'required|in:days,months,years',
            'duration_value' => 'required|integer|min:1',
            'price' => 'required|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $defaultCapacity = match ($validated['plan_type'] ?? 'single') {
            'duo' => 2,
            'family' => 4,
            'group' => 5,
            default => 1,
        };
        $validated['max_members'] = ($validated['plan_type'] === 'single') 
            ? 1 
            : (! empty($validated['max_members']) ? max(1, (int) $validated['max_members']) : $defaultCapacity);
        $validated['is_active'] = $request->boolean('is_active');

        $plan->update($validated);

        return back()->with('success', "Membership Plan '{$plan->name}' updated successfully!");
    }

    public function toggleMembershipPlanStatus(int $id): RedirectResponse
    {
        $u = auth()->user();
        if (! $u->isGymOwner() && ! $u->hasPermission('plans.edit') && ! $u->hasPermission('memberships.edit') && ! $u->hasPermission('memberships.manage') && ! $u->hasPermission('plans.create')) {
            abort(403, 'Unauthorized. You do not have permission to modify membership plans.');
        }

        $plan = MembershipPlan::findOrFail($id);
        $plan->is_active = ! $plan->is_active;
        $plan->save();

        $actionText = $plan->is_active 
            ? 'resumed and is now available for new enrollments.' 
            : 'paused and will no longer appear during member enrollment.';

        return back()->with('success', "Membership Package '{$plan->name}' has been {$actionText}");
    }

    public function deleteMembershipPlan(int $id): RedirectResponse
    {
        $u = auth()->user();
        if (! $u->isGymOwner() && ! $u->hasPermission('plans.delete') && ! $u->hasPermission('memberships.delete') && ! $u->hasPermission('memberships.manage')) {
            abort(403, 'Unauthorized. You do not have permission to delete membership plans.');
        }

        $plan = MembershipPlan::findOrFail($id);

        if ($plan->memberships()->where('status', 'ACTIVE')->exists()) {
            return back()->with('error', 'Cannot delete a membership plan that is currently assigned to active members.');
        }

        $plan->delete();

        return back()->with('success', "Membership Plan '{$plan->name}' deleted successfully.");
    }

    public function attendance(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branchId = TenantContext::branchId();

        // 1-Hour Auto-Checkout: Automatically finalize any check-ins older than 60 minutes
        $this->attendanceService->autoCheckoutStaleCheckins($tenant?->id);

        $query = Attendance::with(['member.activeMembership.plan', 'device']);
        if ($tenant) {
            $query->where('tenant_id', $tenant->id);
        }
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        $validated = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $selectedDate = $validated['date'] ?? now()->toDateString();
        $isToday = $selectedDate === now()->toDateString();
        $query->where('date', $selectedDate);
        $selectedMemberCount = (clone $query)->distinct()->count('member_id');
        $attendance = $query->latest('check_in')->latest('id')->paginate(25)->withQueryString();

        $membersQuery = Member::with(['activeMembership.plan'])->where('status', 'ACTIVE');
        if ($tenant) {
            $membersQuery->where('tenant_id', $tenant->id);
        }
        if ($branchId) {
            $membersQuery->where('branch_id', $branchId);
        }
        $members = $membersQuery->orderBy('first_name')->get();

        $currentlyInsideMemberIds = Attendance::where('date', now()->toDateString())
            ->whereNull('check_out')
            ->pluck('member_id');

        // Fetch only signed member IDs for the current gym; never expose health answers.
        $declarationMemberIds = $members->pluck('id')
            ->merge($attendance->getCollection()->pluck('member_id'))
            ->unique()->values();
        $signedDeclarationMemberIds = $tenant
            ? \App\Models\MemberAgreement::where('tenant_id', $tenant->id)
                ->whereIn('member_id', $declarationMemberIds)
                ->whereNotNull('health_declaration_accepted_at')
                ->whereNotNull('signed_at')
                ->distinct()->pluck('member_id')->flip()
            : collect();

        $membersJson = $members->map(function ($m) use ($currentlyInsideMemberIds, $signedDeclarationMemberIds) {
            return [
                'id' => $m->id,
                'name' => $m->full_name,
                'code' => $m->member_code,
                'phone' => $m->phone ?? '',
                'avatar' => $m->avatar_url,
                'initials' => strtoupper(substr($m->first_name ?? 'M', 0, 1)),
                'plan' => $m->activeMembership?->plan?->name ?? 'Active Member',
                'is_inside' => $currentlyInsideMemberIds->contains($m->id),
                'declaration_signed' => $signedDeclarationMemberIds->has($m->id),
            ];
        })->values();

        $summary = $this->attendanceService->getTodaySummary($branchId, $tenant?->id);

        return view('app.attendance.index', compact('attendance', 'members', 'membersJson', 'currentlyInsideMemberIds', 'summary', 'selectedDate', 'isToday', 'selectedMemberCount', 'signedDeclarationMemberIds'));
    }

    public function storeCheckin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'action' => 'nullable|in:check_in,check_out',
        ]);

        $member = Member::findOrFail($validated['member_id']);
        $action = $validated['action'] ?? 'check_in';

        if ($action === 'check_out') {
            $record = $this->attendanceService->checkOut($member);

            if (! $record) {
                return back()->with('error', "No active check-in record found for {$member->full_name} to check out.");
            }

            return back()->with('success', "Check-out recorded for {$member->full_name}.");
        }

        $record = $this->attendanceService->checkIn($member, 'manual');
        $checkInTime = \Carbon\Carbon::parse($record->check_in);
        $autoCheckoutTime = $checkInTime->copy()->addMinutes(60);

        return back()->with('success', "Check-in recorded for {$member->full_name} at {$checkInTime->format('h:i A')} (Auto-checkout at {$autoCheckoutTime->format('h:i A')}).");
    }

    public function checkoutAttendance(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $attendance = Attendance::where('tenant_id', $tenant->id)->findOrFail($id);

        $this->attendanceService->checkOutById($attendance);

        return back()->with('success', "Check-out recorded for {$attendance->member?->full_name}.");
    }

    public function attendanceStandee(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $checkinUrl = route('gym.checkin', ['slug' => $tenant->slug ?: $tenant->id]);

        $qrSvg = app(\App\Services\AttendanceQrService::class)->svg($checkinUrl);

        return view('app.attendance.standee', compact('tenant', 'checkinUrl', 'qrSvg'));
    }

    public function attendanceQrScan(Request $request): JsonResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $memberId = $request->input('member_id');
        $token = trim($request->input('qr_token', $request->input('code', '')));

        if ($memberId) {
            $member = Member::where('tenant_id', $tenant->id)->find($memberId);
        } elseif (! empty($token)) {
            $cleanDigits = preg_replace('/[^0-9]/', '', $token);
            $suffix10 = strlen($cleanDigits) >= 10 ? substr($cleanDigits, -10) : $cleanDigits;

            $member = Member::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($token, $suffix10) {
                    $q->where('qr_code_token', $token)
                      ->orWhere('member_code', $token)
                      ->orWhere('email', $token);
                    if (! empty($suffix10)) {
                        $q->orWhere('phone', $token)
                          ->orWhere('phone', 'like', "%{$suffix10}");
                    }
                })->first();
        } else {
            return response()->json(['success' => false, 'message' => 'Please provide a valid member ID, phone, or QR code.'], 422);
        }

        if (! $member) {
            return response()->json(['success' => false, 'message' => "Member not found for '{$token}'."], 404);
        }

        if (! $member->isMembershipActive()) {
            return response()->json([
                'success' => false,
                'message' => "Access Denied: {$member->full_name}'s membership has expired or is inactive.",
                'member' => [
                    'name' => $member->full_name,
                    'code' => $member->member_code,
                    'status' => $member->status,
                ],
            ], 403);
        }

        $action = $request->input('action', 'check_in');

        if ($action === 'check_out') {
            $record = $this->attendanceService->checkOut($member);
            if (! $record) {
                return response()->json(['success' => false, 'message' => "No active check-in record found today for {$member->full_name}."], 422);
            }

            return response()->json([
                'success' => true,
                'message' => "Check-out recorded for {$member->first_name} at " . now()->format('h:i A') . ".",
                'action' => 'check_out',
                'member' => [
                    'id' => $member->id,
                    'name' => $member->full_name,
                    'code' => $member->member_code,
                    'time' => now()->format('h:i A'),
                ],
            ]);
        }

        $record = $this->attendanceService->checkIn($member, ! empty($memberId) ? 'manual' : 'qr');
        $checkInTime = \Carbon\Carbon::parse($record->check_in);
        $autoCheckoutTime = $checkInTime->copy()->addMinutes(60);

        return response()->json([
            'success' => true,
            'message' => "Welcome {$member->full_name}! Check-in recorded at " . $checkInTime->format('h:i A') . " (Auto-checkout set for " . $autoCheckoutTime->format('h:i A') . ").",
            'action' => 'check_in',
            'member' => [
                'id' => $member->id,
                'name' => $member->full_name,
                'code' => $member->member_code,
                'time' => $checkInTime->format('h:i A'),
                'auto_checkout' => $autoCheckoutTime->format('h:i A'),
                'plan' => $member->activeMembership?->plan?->name ?? 'Active Member',
            ],
        ]);
    }

    public function portalScanCheckin(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'App attendance check-in is disabled. Please use the gym biometric device.',
        ], 410);
    }

    public function portalPendingPtSessions(Request $request): JsonResponse
    {
        $user = auth()->user();
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return response()->json(['pending' => []]);
        }

        $member = $user->role === 'member'
            ? Member::where('tenant_id', $tenant->id)->where('user_id', $user->id)->first()
            : null;

        if (! $member || $member->hasExpiredMembership()) {
            return response()->json(['pending' => []]);
        }

        $sessions = PtSession::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->where('status', 'PENDING')
            ->where(function ($q) {
                $q->whereNull('token_expires_at')
                  ->orWhere('token_expires_at', '>', now());
            })
            ->with(['trainer', 'memberPtPackage'])
            ->latest()
            ->get();

        return response()->json([
            'pending' => $sessions->map(fn ($s) => [
                'id' => $s->id,
                'trainer_name' => $s->trainer?->full_name ?? 'Trainer',
                'package_name' => $s->memberPtPackage?->package_name ?? 'Personal Training',
                'remaining_sessions' => $s->memberPtPackage?->remaining_sessions ?? 0,
                'duration_minutes' => $s->duration_minutes ?? 60,
                'focus_area' => $s->focus_area ?? 'Strength Training',
                'created_at' => $s->created_at?->diffForHumans() ?? 'Just now',
            ]),
        ]);
    }

    public function portalConfirmPtSession(Request $request): JsonResponse
    {
        $user = auth()->user();
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return response()->json(['success' => false, 'message' => 'Gym session expired. Please refresh.'], 404);
        }

        $member = $user->role === 'member'
            ? Member::where('tenant_id', $tenant->id)->where('user_id', $user->id)->first()
            : null;

        if (! $member) {
            return response()->json(['success' => false, 'message' => 'Sign in with the assigned member account.'], 403);
        }

        if ($member->hasExpiredMembership()) {
            return response()->json(['success' => false, 'message' => 'Your gym membership has expired. Please renew at the front desk.'], 403);
        }

        $token = trim((string) $request->input('token', ''));
        $otpCode = trim((string) $request->input('otp_code', ''));
        $sessionId = $request->input('session_id');

        // Extract token if full confirm URL was scanned
        if (str_contains($token, '/pt-session/confirm/')) {
            $parts = explode('/pt-session/confirm/', $token);
            $token = trim(end($parts));
        }

        $query = PtSession::with(['tenant', 'member.user', 'trainer', 'memberPtPackage'])
            ->where('tenant_id', $tenant->id)->where('member_id', $member->id);

        if ($sessionId !== null) {
            $query->where('id', $sessionId);
        }

        // A session identifier is not proof of trainer authorization.
        if ($token !== '') {
            $query->where('confirmation_token', $token);
        } elseif (preg_match('/\A[0-9]{6}\z/', $otpCode)) {
            $query->where('otp_code', $otpCode);
        } else {
            return response()->json(['success' => false, 'message' => 'Please provide a valid session QR code, token, or 6-digit backup code.'], 422);
        }

        $session = $query->latest()->first();

        if (! $session) {
            return response()->json(['success' => false, 'message' => 'No active pending session found. Please ask your trainer to refresh the QR.'], 404);
        }

        $package = $session->memberPtPackage;
        $remainingCount = $package ? max(0, (int) $package->total_sessions - (int) $package->used_sessions) : 0;

        if (in_array($session->status, ['CONFIRMED', 'COMPLETED'])) {
            return response()->json([
                'success' => true,
                'already_confirmed' => true,
                'message' => 'This PT session is already confirmed!',
                'remaining_sessions' => $remainingCount,
            ]);
        }

        if ((! $session->token_expires_at || $session->token_expires_at->isPast()) && $session->status === 'PENDING') {
            return response()->json(['success' => false, 'message' => 'This session confirmation QR code has expired. Please ask your trainer to refresh the QR code.'], 422);
        }

        if ($session->status !== 'PENDING') {
            return response()->json(['success' => false, 'message' => "This session cannot be confirmed because status is {$session->status}."], 422);
        }

        $ratingInput = $request->input('rating', 5);
        $rating = is_numeric($ratingInput) ? max(1, min(5, (int) $ratingInput)) : 5;
        $feedbackInput = substr(trim((string) $request->input('feedback', '')), 0, 255) ?: null;

        // Atomic transaction with row locking
        $confirmed = DB::transaction(function () use ($session, $rating, $feedbackInput, &$remainingCount, $member, $tenant) {
            $lockedSession = PtSession::where('tenant_id', $tenant->id)->where('member_id', $member->id)
                ->whereKey($session->id)->lockForUpdate()->first();
            if (! $lockedSession || $lockedSession->status !== 'PENDING'
                || ! $lockedSession->token_expires_at || $lockedSession->token_expires_at->isPast()
                || $lockedSession->confirmation_token !== $session->confirmation_token
                || $lockedSession->otp_code !== $session->otp_code) {
                return false;
            }

            $lockedPackage = MemberPtPackage::where('tenant_id', $tenant->id)
                ->where('member_id', $member->id)->whereKey($lockedSession->member_pt_package_id)
                ->lockForUpdate()->first();
            $assignedTrainerId = $lockedPackage?->trainer_id ?? $member->trainer_id;
            if (! $lockedPackage || $lockedPackage->status !== 'ACTIVE'
                || ($lockedPackage->end_date && $lockedPackage->end_date->lt(today()))
                || $lockedPackage->remaining_sessions <= 0
                || ! $lockedSession->trainer_id
                || ($assignedTrainerId !== null && (int) $assignedTrainerId !== (int) $lockedSession->trainer_id)) {
                return false;
            }

            $newUsed = (int) $lockedPackage->used_sessions + 1;
            $lockedPackage->update([
                'used_sessions' => $newUsed,
                'status' => $newUsed >= (int) $lockedPackage->total_sessions ? 'COMPLETED' : 'ACTIVE',
            ]);
            $remainingCount = max(0, (int) $lockedPackage->total_sessions - $newUsed);

            $lockedSession->update([
                'status' => 'CONFIRMED',
                'completed_at' => now(),
                'confirmed_at' => now(),
                'confirmed_by_member_id' => $lockedSession->member_id,
                'rating' => $rating,
                'member_feedback' => $feedbackInput,
            ]);

            ActivityLog::log('pt_session_confirmed', "Member {$session->member?->full_name} confirmed PT session with {$session->trainer?->full_name} via Member App", $lockedSession);
            return true;
        });

        if (! $confirmed) {
            return response()->json(['success' => false, 'message' => 'Session or assigned PT package is no longer eligible. Please contact your gym.'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Workout session confirmed successfully! Great job!',
            'remaining_sessions' => $remainingCount,
            'session' => [
                'id' => $session->id,
                'trainer_name' => $session->trainer?->full_name ?? 'Trainer',
                'package_name' => $package?->package_name ?? 'Personal Training',
                'remaining_sessions' => $remainingCount,
                'duration_minutes' => $session->duration_minutes,
                'rating' => $rating,
            ],
        ]);
    }

    public function payments(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $query = MemberPayment::with(['member.branch', 'membership.plan', 'receivedBy'])
            ->whereHas('member')
            ->latest('payment_date')
            ->latest('id');

        // Search filter (member name, phone, email, member_code, invoice_number, transaction_reference)
        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('invoice_number', 'like', "%{$s}%")
                    ->orWhere('transaction_reference', 'like', "%{$s}%")
                    ->orWhereHas('member', function ($mq) use ($s) {
                        $mq->where('first_name', 'like', "%{$s}%")
                            ->orWhere('last_name', 'like', "%{$s}%")
                            ->orWhere('phone', 'like', "%{$s}%")
                            ->orWhere('email', 'like', "%{$s}%")
                            ->orWhere('member_code', 'like', "%{$s}%");
                    });
            });
        }

        // Date range filter
        $dateFilter = $request->get('date_filter', 'all');
        if ($dateFilter === 'today') {
            $query->whereDate('payment_date', now()->toDateString());
        } elseif ($dateFilter === 'yesterday') {
            $query->whereDate('payment_date', now()->subDay()->toDateString());
        } elseif ($dateFilter === 'this_week') {
            $query->whereBetween('payment_date', [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()]);
        } elseif ($dateFilter === 'mtd' || $dateFilter === 'month_till_date') {
            $query->whereBetween('payment_date', [now()->startOfMonth()->toDateString(), now()->toDateString()]);
        } elseif ($dateFilter === 'last_month') {
            $query->whereBetween('payment_date', [now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString()]);
        } elseif ($dateFilter === '30d') {
            $query->where('payment_date', '>=', now()->subDays(30)->toDateString());
        } elseif ($dateFilter === '90d') {
            $query->where('payment_date', '>=', now()->subDays(90)->toDateString());
        } elseif ($dateFilter === '6m') {
            $query->where('payment_date', '>=', now()->subMonths(5)->startOfMonth()->toDateString());
        } elseif ($dateFilter === 'this_year' || $dateFilter === 'ytd') {
            $query->whereBetween('payment_date', [now()->startOfYear()->toDateString(), now()->toDateString()]);
        }

        // Type filter (pt, gym)
        if ($request->filled('type') && $request->type !== 'all') {
            $type = strtolower($request->type);
            if ($type === 'pt') {
                $query->personalTraining();
            } elseif ($type === 'gym') {
                $query->whereNull('member_pt_package_id')->where(fn ($q) => $q->whereNull('notes')
                    ->orWhere(fn ($n) => $n->where('notes','not like','%PT Package%')->where('notes','not like','%Personal Training%')));
            }
        }

        // Method filter
        if ($request->filled('method') && $request->method !== 'all') {
            $query->where('payment_method', strtolower($request->method));
        }

        // Status filter (completed, partial, reversed)
        if ($request->filled('status') && $request->status !== 'all') {
            $st = strtolower($request->status);
            if ($st === 'reversed') {
                $query->where('notes', 'like', '%[REVERSED]%');
            } elseif ($st === 'partial') {
                $query->where(function ($q) {
                    $q->whereNull('notes')->orWhere('notes', 'not like', '%[REVERSED]%');
                })->whereHas('membership', function ($mq) {
                    $mq->whereColumn('paid_amount', '<', 'final_amount');
                });
            } elseif ($st === 'completed') {
                $query->where(function ($q) {
                    $q->whereNull('notes')->orWhere('notes', 'not like', '%[REVERSED]%');
                })->where(function ($q) {
                    $q->whereNull('membership_id')
                        ->orWhereHas('membership', function ($mq) {
                            $mq->whereColumn('paid_amount', '>=', 'final_amount');
                        });
                });
            }
        }

        // Due dates filter (has_due, no_due)
        if ($request->filled('due_filter') && $request->due_filter !== 'all') {
            $dueF = strtolower($request->due_filter);
            if ($dueF === 'has_due') {
                $query->whereHas('membership', function ($mq) {
                    $mq->whereColumn('paid_amount', '<', 'final_amount');
                });
            } elseif ($dueF === 'no_due') {
                $query->where(function ($q) {
                    $q->whereNull('membership_id')
                        ->orWhereHas('membership', function ($mq) {
                            $mq->whereColumn('paid_amount', '>=', 'final_amount');
                        });
                });
            }
        }

        // Clone for aggregates
        $aggQuery = clone $query;
        $totalCollected = (float) (clone $aggQuery)->collected()->sum('amount');

        // Current balances represented by the filtered receipts, not period closing dues.
        $allPaymentsForDue = (clone $query)->with('membership')->get();
        $totalDue = 0.0;
        $counted = [];
        $financial = app(\App\Services\FinancialCalculationService::class);
        foreach ($allPaymentsForDue as $pay) {
            $isPt = $pay->member_pt_package_id || preg_match('/PT Package|Personal Training/i', $pay->notes ?? '');
            $package = $isPt ? $financial->resolvePtPackage($pay) : $pay->membership;
            if (! $package || $package->trashed() || in_array($package->status, ['CANCELLED', 'TRANSFERRED'], true)) {
                continue;
            }
            $key = ($isPt ? 'pt:' : 'gym:').$package->id;
            if (! isset($counted[$key])) {
                $counted[$key] = true;
                $totalDue += max(0, (float) ($package->final_amount ?? $package->price) - (float) $package->paid_amount);
            }
        }

        $payments = $query->paginate(20)->withQueryString();

        $membershipPlans = MembershipPlan::where('is_active', true)->get();
        $trainers = Trainer::where('status', 'ACTIVE')->get();
        $members = Member::with(['activeMembership.plan', 'branch'])->where('status', '!=', 'DELETED')->get();
        $ptDuePackages = MemberPtPackage::where('tenant_id', $tenant->id)->whereNotIn('status', ['CANCELLED'])->whereRaw('COALESCE(final_amount, price) > COALESCE(paid_amount, 0)')->get();

        return view('app.payments.index', compact(
            'payments',
            'members',
            'membershipPlans',
            'trainers',
            'totalCollected',
            'ptDuePackages',
            'totalDue'
        ));
    }

    public function storePayment(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'submission_token' => 'nullable|uuid',
            'membership_id' => 'nullable|exists:memberships,id',
            'payment_date' => 'nullable|date',
            'item_type' => 'nullable|string|in:membership,pt,pt_due,service,custom,due',
            'member_pt_package_id' => 'required_if:item_type,pt_due|nullable|integer',
            'membership_plan_id' => 'nullable|exists:membership_plans,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'pt_package_name' => 'nullable|string|max:150',
            'trainer_id' => 'nullable|exists:trainers,id',
            'sessions' => 'nullable|integer|min:1',
            'validity_days' => 'nullable|integer|min:1',
            'custom_item_name' => 'nullable|string|max:255',
            'amount' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'tax' => 'nullable|numeric|min:0',
            'collected_amount' => 'required|numeric|min:0',
            'payment_method' => 'nullable|string|in:cash,card,pos,upi,bank_transfer,netbanking,cheque,online',
            'transaction_reference' => 'nullable|string|max:100',
            'is_split_payment' => 'nullable|boolean',
            'split_method_1' => 'nullable|string|in:cash,card,pos,upi,bank_transfer,netbanking,cheque,online',
            'split_amount_1' => 'nullable|numeric|min:0',
            'split_ref_1' => 'nullable|string|max:100',
            'split_method_2' => 'nullable|string|in:cash,card,pos,upi,bank_transfer,netbanking,cheque,online',
            'split_amount_2' => 'nullable|numeric|min:0',
            'split_ref_2' => 'nullable|string|max:100',
            'split_cash_amount' => 'nullable|numeric|min:0',
            'split_online_amount' => 'nullable|numeric|min:0',
            'split_online_method' => 'nullable|string|in:cash,card,pos,upi,bank_transfer,netbanking,cheque,online',
            'split_online_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
            'activate_now' => 'nullable|boolean',
        ]);

        try {
            return DB::transaction(function () use ($request, $validated, $tenant) {
            $member = Member::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($validated['member_id']);
            $ptRecord = null;
            $itemType = $validated['item_type'] ?? 'membership';
            $membership = null;
            $paymentDate = $validated['payment_date'] ?? now()->toDateString();
            if ($paymentDate > now()->toDateString()) {
                throw ValidationException::withMessages(['payment_date' => 'Payment date cannot be in the future.']);
            }
            $collectedAmount = (float) $validated['collected_amount'];
            if ($request->boolean('is_split_payment')) {
                $collectedAmount = round((float) $request->input('split_amount_1', $request->input('split_cash_amount', 0))
                    + (float) $request->input('split_amount_2', $request->input('split_online_amount', 0)), 2);
            }
            $submissionKey = $request->filled('submission_token') ? hash('sha256', (string) $request->input('submission_token')) : null;
            if ($submissionKey && MemberPayment::where('tenant_id', $tenant->id)
                ->where('member_id', $member->id)->where('submission_key', $submissionKey)
                ->exists()) {
                return back()->with('success', 'Payment was already recorded successfully!');
            }

            $notes = $validated['notes'] ?? '';
            $itemLabel = 'Fee Payment';

            if (! empty($validated['membership_id'])) {
                $membership = Membership::where('member_id', $member->id)->find($validated['membership_id']);
            }

            if ($itemType === 'membership' && ! empty($validated['membership_plan_id'])) {
                $plan = MembershipPlan::findOrFail($validated['membership_plan_id']);
                $startDate = $validated['start_date'] ?? now()->toDateString();

                if (! empty($validated['end_date'])) {
                    $endDate = $validated['end_date'];
                } else {
                    $start = Carbon::parse($startDate);
                    $val = (int) $plan->duration_value;
                    $end = match ($plan->duration_type) {
                        'days' => $start->copy()->addDays($val),
                        'years' => $start->copy()->addYears($val),
                        default => $start->copy()->addMonths($val),
                    };
                    $endDate = $end->toDateString();
                }

                $price = (float) $validated['amount'];
                $discount = (float) ($validated['discount'] ?? 0);
                $tax = (float) ($validated['tax'] ?? 0);
                $finalAmount = max(0, $price - $discount + $tax);

                $membership = Membership::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $member->branch_id,
                    'member_id' => $member->id,
                    'membership_plan_id' => $plan->id,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'price' => $price,
                    'discount' => $discount,
                    'tax' => $tax,
                    'final_amount' => $finalAmount,
                    'paid_amount' => 0.00,
                    'status' => 'ACTIVE',
                    'notes' => $notes ?: "Plan: {$plan->name}",
                ]);

                $member->update(['status' => 'ACTIVE']);
                $itemLabel = "Membership: {$plan->name}";
            } elseif ($itemType === 'pt' && ! empty($validated['pt_package_name'])) {
                $trainer = ! empty($validated['trainer_id']) ? Trainer::find($validated['trainer_id']) : null;
                $startDate = Carbon::parse($validated['start_date'] ?? now()->toDateString());
                $validity = (int) ($validated['validity_days'] ?? 30);
                $endDate = $startDate->copy()->addDays($validity);

                $meta = $member->metadata ?? [];
                $ptPackages = $meta['pt_packages'] ?? [];

                $ptEntry = [
                    'id' => uniqid('pt_'),
                    'package_name' => $validated['pt_package_name'],
                    'trainer_id' => $trainer?->id,
                    'trainer_name' => $trainer?->full_name ?? 'Assigned Trainer',
                    'sessions' => (int) ($validated['sessions'] ?? 12),
                    'remaining_sessions' => (int) ($validated['sessions'] ?? 12),
                    'validity_days' => $validity,
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'amount' => (float) $validated['amount'],
                    'discount' => (float) ($validated['discount'] ?? 0),
                    'tax' => (float) ($validated['tax'] ?? 0),
                    'total' => max(0, (float) $validated['amount'] - (float) ($validated['discount'] ?? 0) + (float) ($validated['tax'] ?? 0)),
                    'paid' => $collectedAmount,
                    'status' => 'ACTIVE',
                    'created_at' => now()->toDateTimeString(),
                ];

                if ($trainer) {
                    $meta['trainer_id'] = $trainer->id;
                }

                array_unshift($ptPackages, $ptEntry);
                $meta['pt_packages'] = $ptPackages;
                $member->update(['metadata' => $meta]);

                $ptRecord = MemberPtPackage::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $member->branch_id,
                    'member_id' => $member->id,
                    'trainer_id' => $trainer?->id,
                    'package_name' => $validated['pt_package_name'],
                    'total_sessions' => (int) ($validated['sessions'] ?? 12),
                    'used_sessions' => 0,
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'price' => (float) $validated['amount'],
                    'discount' => (float) ($validated['discount'] ?? 0),
                    'final_amount' => max(0, (float) $validated['amount'] - (float) ($validated['discount'] ?? 0) + (float) ($validated['tax'] ?? 0)),
                    'paid_amount' => $collectedAmount,
                    'trainer_commission_percent' => $trainer?->commission_percent ?? 40.0,
                    'status' => 'ACTIVE',
                ]);

                if ($trainer) {
                    $member->update(['trainer_id' => $trainer->id]);
                }

                $membership = null;
                $itemLabel = "PT Package: {$validated['pt_package_name']}".($trainer ? " ({$trainer->full_name})" : '');
            } elseif ($itemType === 'pt_due') {
                $ptRecord = MemberPtPackage::where('tenant_id', $tenant->id)->where('member_id', $member->id)
                    ->whereNotIn('status', ['CANCELLED'])->lockForUpdate()->findOrFail($validated['member_pt_package_id']);
                $due = max(0, round((float) ($ptRecord->final_amount ?? $ptRecord->price) - (float) $ptRecord->paid_amount, 2));
                if ($collectedAmount <= 0 || $collectedAmount > $due) {
                    throw ValidationException::withMessages(['collected_amount' => 'Enter a positive payment no greater than the remaining PT balance.']);
                }
                $ptRecord->update(['paid_amount' => round((float) $ptRecord->paid_amount + $collectedAmount, 2)]);
                $membership = null;
                $itemLabel = 'PT Package: '.$ptRecord->package_name;
            } elseif ($itemType === 'due') {
                $membership = $membership ?? $member->activeMembership ?? $member->memberships()->latest()->first();
                $itemLabel = ! empty($validated['custom_item_name']) ? $validated['custom_item_name'] : 'Due Payment Clearance';
                if ($membership) {
                    $this->assertWithinBalance($membership, $collectedAmount, 'collected_amount');
                }
            } else {
                $membership = $membership ?? $member->activeMembership ?? $member->memberships()->latest()->first();
                $itemLabel = ! empty($validated['custom_item_name']) ? $validated['custom_item_name'] : 'Fee Payment / General Item';
            }

            $isSplit = $request->boolean('is_split_payment');
            $method1 = $request->input('split_method_1', 'cash');
            $amt1 = (float) $request->input('split_amount_1', $request->input('split_cash_amount', 0));
            $ref1 = $request->input('split_ref_1');

            $method2 = $request->input('split_method_2', $request->input('split_online_method', 'upi'));
            $amt2 = (float) $request->input('split_amount_2', $request->input('split_online_amount', 0));
            $ref2 = $request->input('split_ref_2', $request->input('split_online_reference'));

            if ($isSplit && ($amt1 > 0 || $amt2 > 0)) {
                $totalSplit = $amt1 + $amt2;
                $currency = $tenant->currency_symbol ?? '₹';
                $part1 = strtoupper($method1) . " {$currency}" . number_format($amt1, 2) . (!empty($ref1) ? " (Ref: {$ref1})" : '');
                $part2 = strtoupper($method2) . " {$currency}" . number_format($amt2, 2) . (!empty($ref2) ? " (Ref: {$ref2})" : '');
                $breakdown = "Split Payment: {$part1} + {$part2}";
                $primaryRef = !empty($ref1) ? $ref1 : (!empty($ref2) ? $ref2 : null);
                $combinedNotes = trim($itemLabel . " | {$breakdown}" . ($notes ? " | {$notes}" : ''));

                $invoiceNumber = MemberPayment::generateInvoiceNumber((int) $tenant->id);

                $payment = MemberPayment::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $member->branch_id,
                    'member_id' => $member->id,
                    'membership_id' => $membership?->id,
                    'member_pt_package_id' => $ptRecord?->id,
                    'submission_key' => $submissionKey,
                    'invoice_number' => $invoiceNumber,
                    'amount' => $totalSplit,
                    'payment_method' => 'split',
                    'transaction_reference' => $primaryRef,
                    'payment_date' => $paymentDate,
                    'received_by_user_id' => auth()->id(),
                    'notes' => $combinedNotes,
                ]);

                if ($membership) {
                    $newPaid = min((float) $membership->final_amount, (float) $membership->paid_amount + $totalSplit);
                    $membership->update(['paid_amount' => $newPaid]);
                }

                ActivityLog::log('member_payment_received', "Recorded split payment of {$currency}" . number_format($totalSplit, 2) . " ({$breakdown}) from {$member->full_name} ({$invoiceNumber})", $payment);

                return back()->with('success', "Split Payment of {$currency}" . number_format($totalSplit, 2) . " recorded successfully with single Invoice ({$invoiceNumber})!");
            }

            if ($collectedAmount > 0) {
                $invoiceNumber = 'RCP'.date('Ymd').rand(1000, 9999);
                $notesCombined = trim($itemLabel.($notes ? " | {$notes}" : ''));

                $payment = MemberPayment::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $member->branch_id,
                    'member_id' => $member->id,
                    'membership_id' => $membership?->id,
                    'member_pt_package_id' => $ptRecord?->id,
                    'submission_key' => $submissionKey,
                    'invoice_number' => $invoiceNumber,
                    'amount' => $collectedAmount,
                    'payment_method' => $validated['payment_method'] ?? 'cash',
                    'transaction_reference' => $validated['transaction_reference'] ?? null,
                    'payment_date' => $paymentDate,
                    'received_by_user_id' => auth()->id(),
                    'notes' => $notesCombined,
                ]);

                if ($membership) {
                    $newPaid = min((float) $membership->final_amount, (float) $membership->paid_amount + $collectedAmount);
                    $membership->update(['paid_amount' => $newPaid]);
                }

                ActivityLog::log('member_payment_received', 'Recorded payment of '.($tenant->currency_symbol ?? '₹').number_format($collectedAmount, 2)." from {$member->full_name} ({$invoiceNumber})", $payment);
            }

            $currency = $tenant->currency_symbol ?? '₹';

            return back()->with('success', "Payment of {$currency}".number_format($collectedAmount, 2)." recorded and receipt issued for {$member->full_name}!");
            });
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function reversePayment(int $id): RedirectResponse
    {
        return DB::transaction(function () use ($id) {
            $payment = MemberPayment::where('id', $id)->firstOrFail();
            Member::withTrashed()->where('tenant_id', $payment->tenant_id)->lockForUpdate()->findOrFail($payment->member_id);
            $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
            $payment = MemberPayment::with('membership')->findOrFail($id);
            if (DB::table('recorded_refunds')->where('tenant_id',$payment->tenant_id)->where('payment_id',$payment->id)->exists()) {
                return back()->with('error', 'A recorded refund protects this receipt from reversal or deletion.');
            }
            if (\App\Services\MembershipCreditService::protectedPayment($payment)) {
                return back()->with('error', 'This receipt is linked to a membership credit and cannot be reversed or deleted.');
            }
    
            if ($payment->notes && str_contains($payment->notes, '[REVERSED]')) {
                return back()->with('error', 'This payment receipt is already marked as reversed.');
            }
    
            if (! app(\App\Services\FinancialCalculationService::class)->reversePackageBalance($payment) && $payment->membership) {
                $newPaid = max(0, (float) $payment->membership->paid_amount - (float) $payment->amount);
                $payment->membership->update(['paid_amount' => $newPaid]);
            }
    
            $payment->update([
                'notes' => '[REVERSED] '.($payment->notes ?? ''),
            ]);
    
            $currency = $tenant->currency_symbol ?? '₹';
            ActivityLog::log('payment_reversed', "Reversed payment receipt {$payment->invoice_number} of {$currency}".number_format($payment->amount, 2), $payment);
    
            return back()->with('success', "Receipt {$payment->invoice_number} reversed successfully.");
        });
    }

    public function deletePayment(int $id): RedirectResponse
    {
        return DB::transaction(function () use ($id) {
            $payment = MemberPayment::where('id', $id)->firstOrFail();
            Member::withTrashed()->where('tenant_id', $payment->tenant_id)->lockForUpdate()->findOrFail($payment->member_id);
            $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
            $user = auth()->user();
    
            // Strict Authorization: Gym Owner / Super Admin only
            if (! $user->isGymOwner() && ! $user->isSuperAdmin() && ! $user->hasPermission('payments.refund')) {
                return back()->with('error', 'Unauthorized. Only Gym Owners can delete payment receipts.');
            }
    
            $payment = MemberPayment::with('membership')->where('tenant_id', $tenant->id)->findOrFail($id);
            if (DB::table('recorded_refunds')->where('tenant_id',$payment->tenant_id)->where('payment_id',$payment->id)->exists()) {
                return back()->with('error', 'A recorded refund protects this receipt from reversal or deletion.');
            }
            if (\App\Services\MembershipCreditService::protectedPayment($payment)) {
                return back()->with('error', 'This receipt is linked to a membership credit and cannot be reversed or deleted.');
            }
    
            if (! str_contains($payment->notes ?? '', '[REVERSED]') && ! app(\App\Services\FinancialCalculationService::class)->reversePackageBalance($payment) && $payment->membership) {
                $newPaid = max(0, (float) $payment->membership->paid_amount - (float) $payment->amount);
                $payment->membership->update(['paid_amount' => $newPaid]);
            }
    
            $invNo = $payment->invoice_number;
            $amount = $payment->amount;
            $payment->delete();
    
            $currency = $tenant->currency_symbol ?? '₹';
            ActivityLog::log('payment_deleted', "Deleted payment receipt {$invNo} of {$currency}".number_format($amount, 2), $payment);
    
            return back()->with('success', "Payment receipt '{$invNo}' deleted successfully.");
        });
    }

    public function updatePaymentMethod(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = auth()->user();

        // Strict Authorization: Gym Owner / Super Admin only
        if (! $user->isGymOwner() && ! $user->isSuperAdmin() && ! $user->hasPermission('payments.edit_method')) {
            return back()->with('error', 'Unauthorized. Only Gym Owners can correct payment methods on financial receipts.');
        }

        $payment = MemberPayment::with(['membership.plan', 'member'])
            ->where('tenant_id', $tenant->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'payment_method' => 'required|string|in:cash,upi,card,netbanking,cheque,bank_transfer',
            'transaction_reference' => 'nullable|string|max:100',
            'change_reason' => 'nullable|string|max:255',
        ]);

        $oldMethod = strtoupper($payment->payment_method ?? 'N/A');
        $newMethod = strtoupper($validated['payment_method']);

        $auditNote = sprintf(
            '[Payment mode changed from %s to %s by %s on %s%s]',
            $oldMethod,
            $newMethod,
            $user->name,
            now()->format('d/m/Y H:i'),
            ! empty($validated['change_reason']) ? ' | Reason: '.trim($validated['change_reason']) : ''
        );

        $existingNotes = $payment->notes ? trim($payment->notes) : '';
        $updatedNotes = $existingNotes ? ($existingNotes."\n".$auditNote) : $auditNote;

        $updateData = [
            'payment_method' => $validated['payment_method'],
            'notes' => $updatedNotes,
        ];

        if ($request->has('transaction_reference')) {
            $updateData['transaction_reference'] = ! empty($validated['transaction_reference']) ? trim($validated['transaction_reference']) : null;
        }

        $payment->update($updateData);

        $currency = $tenant->currency_symbol ?? '₹';
        ActivityLog::log(
            'payment_method_updated',
            "Payment method for receipt #{$payment->invoice_number} ({$currency}".number_format($payment->amount, 2).") changed from {$oldMethod} to {$newMethod} by Gym Owner {$user->name}".(! empty($validated['change_reason']) ? " (Reason: {$validated['change_reason']})" : ''),
            $payment
        );

        return back()->with('success', "Payment method for receipt #{$payment->invoice_number} updated to {$newMethod} successfully!");
    }

    public function sendPaymentReceipt(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $payment = MemberPayment::with(['member', 'membership.plan'])->where('tenant_id', $tenant->id)->findOrFail($id);

        if (empty($payment->member?->email)) {
            return back()->with('error', 'This member does not have a registered email address.');
        }

        TenantMailService::send($tenant, $payment->member->email, new PaymentReceiptMail($tenant, $payment));

        return back()->with('success', "Payment receipt #{$payment->invoice_number} sent directly to {$payment->member->email}!");
    }

    public function personalTraining(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branch = TenantContext::getBranch();
        $tab = $request->get('tab', 'packages');

        // Top KPI Metrics for Packages
        $activePackagesCount = MemberPtPackage::where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')
            ->where('end_date', '>=', now()->toDateString())
            ->count();

        $expiring7DaysCount = MemberPtPackage::where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->count();

        $revenueMtd = (float) app(\App\Services\FinancialCalculationService::class)
            ->receipts((int) $tenant->id, $branch?->id)->personalTraining()
            ->whereBetween('payment_date', [now()->startOfMonth()->toDateString(), now()->toDateString()])->sum('amount');

        // Filtered Packages Query
        $packagesQuery = MemberPtPackage::with(['member.branch', 'trainer', 'ptPlan'])
            ->where('tenant_id', $tenant->id)
            ->latest('id');

        if ($request->filled('search')) {
            $s = trim($request->search);
            $packagesQuery->where(function ($q) use ($s) {
                $q->where('package_name', 'like', "%{$s}%")
                    ->orWhereHas('member', function ($mq) use ($s) {
                        $mq->where('first_name', 'like', "%{$s}%")
                            ->orWhere('last_name', 'like', "%{$s}%")
                            ->orWhere('phone', 'like', "%{$s}%")
                            ->orWhere('member_code', 'like', "%{$s}%");
                    })
                    ->orWhereHas('trainer', function ($tq) use ($s) {
                        $tq->where('first_name', 'like', "%{$s}%")
                            ->orWhere('last_name', 'like', "%{$s}%");
                    });
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $status = strtoupper($request->status);
            if ($status === 'EXPIRING') {
                $packagesQuery->where('status', 'ACTIVE')
                    ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()]);
            } else {
                $packagesQuery->where('status', $status);
            }
        }

        if ($request->filled('trainer_id') && $request->trainer_id !== 'all') {
            $packagesQuery->where('trainer_id', $request->trainer_id);
        }

        if ($request->boolean('only_expiring')) {
            $packagesQuery->where('status', 'ACTIVE')
                ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()]);
        }

        $packages = $packagesQuery->paginate(15, ['*'], 'packages_page')->withQueryString();

        $user = auth()->user();
        $isTrainer = $user->role === 'trainer' || $user->trainerProfile !== null;
        $trainerProfile = $user->trainerProfile;

        // PT Sessions KPI & Data (Pending, Confirmed, Issue Reported, Scheduled)
        $pendingConfirmationCount = PtSession::where('tenant_id', $tenant->id)
            ->where('status', 'PENDING')
            ->when($isTrainer && $trainerProfile, fn ($q) => $q->where('trainer_id', $trainerProfile->id))
            ->count();

        $issuesReportedCount = PtSession::where('tenant_id', $tenant->id)
            ->where('status', 'ISSUE_REPORTED')
            ->when($isTrainer && $trainerProfile, fn ($q) => $q->where('trainer_id', $trainerProfile->id))
            ->count();

        $todayScheduledCount = PtSession::where('tenant_id', $tenant->id)
            ->whereDate('session_date', now()->toDateString())
            ->where('status', 'SCHEDULED')
            ->when($isTrainer && $trainerProfile, fn ($q) => $q->where('trainer_id', $trainerProfile->id))
            ->count();

        $todayCompletedCount = PtSession::where('tenant_id', $tenant->id)
            ->whereDate('session_date', now()->toDateString())
            ->whereIn('status', ['COMPLETED', 'CONFIRMED'])
            ->when($isTrainer && $trainerProfile, fn ($q) => $q->where('trainer_id', $trainerProfile->id))
            ->count();

        $thisMonthSessionsCount = PtSession::where('tenant_id', $tenant->id)
            ->whereBetween('session_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->whereIn('status', ['COMPLETED', 'CONFIRMED'])
            ->when($isTrainer && $trainerProfile, fn ($q) => $q->where('trainer_id', $trainerProfile->id))
            ->count();

        $noShowsMonthCount = PtSession::where('tenant_id', $tenant->id)
            ->whereBetween('session_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->where('status', 'NO_SHOW')
            ->when($isTrainer && $trainerProfile, fn ($q) => $q->where('trainer_id', $trainerProfile->id))
            ->count();

        $upcomingSessions = PtSession::with(['member', 'trainer', 'memberPtPackage'])
            ->where('tenant_id', $tenant->id)
            ->where('status', 'SCHEDULED')
            ->whereDate('session_date', '>=', now()->toDateString())
            ->when($isTrainer && $trainerProfile, fn ($q) => $q->where('trainer_id', $trainerProfile->id))
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->take(10)
            ->get();

        $recentCompletedSessions = PtSession::with(['member', 'trainer', 'memberPtPackage', 'loggedByUser', 'confirmedByMember'])
            ->where('tenant_id', $tenant->id)
            ->whereIn('status', ['COMPLETED', 'CONFIRMED'])
            ->when($isTrainer && $trainerProfile, fn ($q) => $q->where('trainer_id', $trainerProfile->id))
            ->orderByDesc('completed_at')
            ->orderByDesc('session_date')
            ->take(10)
            ->get();

        $sessionsQuery = PtSession::with(['member.branch', 'trainer', 'memberPtPackage', 'loggedByUser', 'confirmedByMember'])
            ->where('tenant_id', $tenant->id)
            ->latest('session_date')
            ->latest('start_time');

        // Scoping by user role
        if ($user->isMember() && $user->memberProfile) {
            $sessionsQuery->where('member_id', $user->memberProfile->id);
        } elseif ($isTrainer && $trainerProfile) {
            $sessionsQuery->where(function ($q) use ($trainerProfile, $user) {
                $q->where('trainer_id', $trainerProfile->id)
                    ->orWhere('logged_by_user_id', $user->id);
            });
        } elseif ($user->role === 'gym_manager' && $user->branch_id) {
            $sessionsQuery->where('branch_id', $user->branch_id);
        }

        if ($request->filled('session_status') && $request->session_status !== 'all') {
            $statusVal = strtoupper($request->session_status);
            if ($statusVal === 'COMPLETED') {
                $sessionsQuery->whereIn('status', ['COMPLETED', 'CONFIRMED']);
            } else {
                $sessionsQuery->where('status', $statusVal);
            }
        }

        if ($request->filled('from_date')) {
            $sessionsQuery->whereDate('session_date', '>=', $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $sessionsQuery->whereDate('session_date', '<=', $request->input('to_date'));
        }

        if ($tab === 'sessions' && $request->filled('trainer_id') && $request->input('trainer_id') !== 'all') {
            $sessionsQuery->where('trainer_id', (int) $request->input('trainer_id'));
        }

        if ($request->filled('member_search')) {
            $ms = trim((string) $request->input('member_search'));
            $sessionsQuery->whereHas('member', function ($mq) use ($ms) {
                $mq->where('first_name', 'like', "%{$ms}%")
                    ->orWhere('last_name', 'like', "%{$ms}%")
                    ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) like ?", ["%{$ms}%"])
                    ->orWhere('phone', 'like', "%{$ms}%")
                    ->orWhere('member_code', 'like', "%{$ms}%");
            });
        }

        $allSessions = $sessionsQuery->paginate(15, ['*'], 'sessions_page')->withQueryString();

        $sessionSequenceMap = [];
        $sessionPackageIds = $allSessions->pluck('member_pt_package_id')->filter()->unique()->values();
        if ($sessionPackageIds->isNotEmpty()) {
            $packagesById = $allSessions->getCollection()
                ->pluck('memberPtPackage')
                ->filter()
                ->keyBy('id');

            $orderedCompletedSessions = PtSession::whereIn('member_pt_package_id', $sessionPackageIds)
                ->whereIn('status', ['COMPLETED', 'CONFIRMED'])
                ->orderBy('session_date')
                ->orderBy('start_time')
                ->orderBy('id')
                ->get(['id', 'member_pt_package_id'])
                ->groupBy('member_pt_package_id');

            foreach ($orderedCompletedSessions as $pkgId => $pkgSessions) {
                $pkg = $packagesById->get($pkgId);
                if (! $pkg) {
                    continue;
                }
                $offset = max(0, (int) $pkg->used_sessions - $pkgSessions->count());
                foreach ($pkgSessions->values() as $idx => $completedSess) {
                    $sessionNumber = $offset + $idx + 1;
                    $sessionSequenceMap[$completedSess->id] = [
                        'number' => $sessionNumber,
                        'remaining' => max(0, (int) $pkg->total_sessions - $sessionNumber),
                    ];
                }
            }
        }

        // Plans Query
        $plans = PtPlan::where('tenant_id', $tenant->id)
            ->withCount('memberPtPackages')
            ->orderBy('sort_order')
            ->orderBy('created_at', 'desc')
            ->get();

        // Active Trainers & Members for Dropdowns & Modals
        $trainers = Trainer::where('tenant_id', $tenant->id)
            ->with(['assignedMembers'])
            ->withCount([
                'assignedMembers',
                'ptSessions as today_sessions_count' => function ($q) {
                    $q->whereDate('session_date', now()->toDateString());
                },
            ])
            ->orderBy('first_name')
            ->get();

        $members = Member::where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')
            ->with('branch')
            ->orderBy('first_name')
            ->get();

        $activeMemberPackages = MemberPtPackage::where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')
            ->where('end_date', '>=', now()->toDateString())
            ->with(['member', 'trainer'])
            ->get();

        $branches = Branch::where('tenant_id', $tenant->id)->get();

        return view('app.personal-training.index', compact(
            'tenant',
            'tab',
            'activePackagesCount',
            'expiring7DaysCount',
            'revenueMtd',
            'todayScheduledCount',
            'todayCompletedCount',
            'pendingConfirmationCount',
            'issuesReportedCount',
            'thisMonthSessionsCount',
            'noShowsMonthCount',
            'upcomingSessions',
            'recentCompletedSessions',
            'allSessions',
            'sessionSequenceMap',
            'packages',
            'plans',
            'trainers',
            'members',
            'activeMemberPackages',
            'branches'
        ));
    }

    public function storePtPlan(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'sort_order' => 'nullable|integer',
            'description' => 'nullable|string|max:1000',
            'total_sessions' => 'required|integer|min:1',
            'validity_days' => 'required|integer|min:1',
            'default_price' => 'required|numeric|min:0',
            'trainer_commission_percent' => 'nullable|numeric|min:0|max:100',
            'sac_code' => 'nullable|string|max:20',
            'gst_rate' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string|max:1000',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $validated['tenant_id'] = $tenant->id;
        $validated['sort_order'] = $validated['sort_order'] ?? 0;
        $validated['sac_code'] = ! empty($validated['sac_code']) ? trim($validated['sac_code']) : null;
        $validated['gst_rate'] = ! empty($validated['gst_rate']) ? (float) $validated['gst_rate'] : 0.00;
        $validated['price_includes_gst'] = $request->has('price_includes_gst') && $validated['gst_rate'] > 0;
        $validated['is_active'] = $request->has('is_active');
        $validated['includes_gate_pass'] = $request->has('includes_gate_pass');
        $validated['show_on_mobile_app'] = $request->has('show_on_mobile_app');

        $plan = PtPlan::create($validated);

        ActivityLog::log('pt_plan_created', "Created PT Plan '{$plan->name}' with {$plan->total_sessions} sessions", $plan);

        return redirect()->route('app.pt.index', ['tab' => 'plans'])->with('success', "PT Plan '{$plan->name}' created successfully!");
    }

    public function updatePtPlan(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $plan = PtPlan::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'sort_order' => 'nullable|integer',
            'description' => 'nullable|string|max:1000',
            'total_sessions' => 'required|integer|min:1',
            'validity_days' => 'required|integer|min:1',
            'default_price' => 'required|numeric|min:0',
            'trainer_commission_percent' => 'nullable|numeric|min:0|max:100',
            'sac_code' => 'nullable|string|max:20',
            'gst_rate' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string|max:1000',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $validated['sort_order'] = $validated['sort_order'] ?? 0;
        $validated['sac_code'] = ! empty($validated['sac_code']) ? trim($validated['sac_code']) : null;
        $validated['gst_rate'] = ! empty($validated['gst_rate']) ? (float) $validated['gst_rate'] : 0.00;
        $validated['price_includes_gst'] = $request->has('price_includes_gst') && $validated['gst_rate'] > 0;
        $validated['is_active'] = $request->has('is_active');
        $validated['includes_gate_pass'] = $request->has('includes_gate_pass');
        $validated['show_on_mobile_app'] = $request->has('show_on_mobile_app');

        $plan->update($validated);

        ActivityLog::log('pt_plan_updated', "Updated PT Plan '{$plan->name}'", $plan);

        return redirect()->route('app.pt.index', ['tab' => 'plans'])->with('success', "PT Plan '{$plan->name}' updated successfully!");
    }

    public function togglePtPlan(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $plan = PtPlan::where('tenant_id', $tenant->id)->findOrFail($id);

        $plan->update(['is_active' => ! $plan->is_active]);
        $statusText = $plan->is_active ? 'activated' : 'deactivated';

        ActivityLog::log('pt_plan_toggled', "PT Plan '{$plan->name}' was {$statusText}", $plan);

        return redirect()->route('app.pt.index', ['tab' => 'plans'])->with('success', "PT Plan '{$plan->name}' {$statusText}.");
    }

    public function deletePtPlan(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $plan = PtPlan::where('tenant_id', $tenant->id)->findOrFail($id);

        if ($plan->memberPtPackages()->where('status', 'ACTIVE')->exists()) {
            return redirect()->route('app.pt.index', ['tab' => 'plans'])->with('error', "Cannot delete PT Plan '{$plan->name}' because it is assigned to active member packages.");
        }

        $name = $plan->name;
        $plan->delete();

        ActivityLog::log('pt_plan_deleted', "Deleted PT Plan '{$name}'");

        return redirect()->route('app.pt.index', ['tab' => 'plans'])->with('success', "PT Plan '{$name}' deleted successfully.");
    }

    public function assignPtPackage(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'pt_plan_id' => 'nullable|exists:pt_plans,id',
            'trainer_id' => 'required|exists:trainers,id',
            'package_name' => 'required|string|max:150',
            'total_sessions' => 'required|integer|min:1',
            'validity_days' => 'required|integer|min:1',
            'start_date' => 'required|date',
            'price' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'trainer_commission_percent' => 'nullable|numeric|min:0|max:100',
            'payment_method' => 'nullable|string|in:cash,upi,card,netbanking,cheque',
            'transaction_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ], [
            'trainer_id.required' => 'Assigned Trainer / Coach is mandatory for creating a PT Package.',
            'trainer_id.exists' => 'The selected Trainer / Coach does not exist.',
        ]);

        return DB::transaction(function () use ($request, $validated, $tenant) {
        $member = Member::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($validated['member_id']);
        $startDate = Carbon::parse($validated['start_date']);
        $validityDays = (int) $validated['validity_days'];
        $endDate = $startDate->copy()->addDays($validityDays);

        $price = (float) $validated['price'];
        $discount = (float) ($validated['discount'] ?? 0);
        $finalAmount = max(0, $price - $discount);
        $paidAmount = (float) ($validated['paid_amount'] ?? 0);

        $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail($validated['trainer_id']);
        $ptPlan = ! empty($validated['pt_plan_id']) ? PtPlan::find($validated['pt_plan_id']) : null;
        
        $isGymOwner = auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin();
        $commPercent = ($isGymOwner && $request->filled('trainer_commission_percent'))
            ? (float) $request->input('trainer_commission_percent')
            : ($trainer->commission_percent ?? $ptPlan?->trainer_commission_percent ?? 40.0);

        $package = MemberPtPackage::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $member->branch_id,
            'member_id' => $member->id,
            'trainer_id' => $validated['trainer_id'] ?? null,
            'pt_plan_id' => $validated['pt_plan_id'] ?? null,
            'package_name' => $validated['package_name'],
            'total_sessions' => (int) $validated['total_sessions'],
            'used_sessions' => 0,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'price' => $price,
            'discount' => $discount,
            'final_amount' => $finalAmount,
            'paid_amount' => $paidAmount,
            'trainer_commission_percent' => $commPercent,
            'status' => 'ACTIVE',
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($trainer) {
            $meta = $member->metadata ?? [];
            $meta['trainer_id'] = $trainer->id;
            $member->update([
                'trainer_id' => $trainer->id,
                'metadata' => $meta,
            ]);
        }

        // If payment collected, record MemberPayment receipt
        if ($paidAmount > 0) {
            $invoiceNumber = 'RCP-PT-'.date('Ymd').rand(1000, 9999);
            $paymentMethod = $validated['payment_method'] ?? 'upi';

            $payment = MemberPayment::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $member->branch_id,
                'member_id' => $member->id,
                'member_pt_package_id' => $package->id,
                'invoice_number' => $invoiceNumber,
                'amount' => $paidAmount,
                'payment_method' => $paymentMethod,
                'transaction_reference' => $validated['transaction_reference'] ?? null,
                'payment_date' => now()->toDateString(),
                'received_by_user_id' => auth()->id(),
                'notes' => "PT Package: {$package->package_name}".(! empty($validated['notes']) ? " | {$validated['notes']}" : ''),
            ]);

            ActivityLog::log('pt_payment_received', 'Recorded PT payment of '.($tenant->currency_symbol ?? '₹').number_format($paidAmount, 2)." for {$member->full_name} ({$invoiceNumber})", $payment);
        }

        ActivityLog::log('pt_package_assigned', "Assigned PT Package '{$package->package_name}' to {$member->full_name}", $package);

        return redirect()->route('app.pt.index', ['tab' => 'packages'])->with('success', "Personal Training package '{$package->package_name}' assigned to {$member->full_name} successfully!");
        });
    }

    public function logPtSession(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $validated = $request->validate([
            'count' => 'nullable|integer|min:1|max:20',
            'scheduled_session_id' => 'nullable|integer',
        ]);
        $sessionsToLog = (int) ($validated['count'] ?? 1);

        $package = DB::transaction(function () use ($tenant, $id, $sessionsToLog, $validated) {
            $scheduledQuery = PtSession::where('tenant_id', $tenant->id)
                ->where('member_pt_package_id', $id)
                ->where('status', 'SCHEDULED')
                ->whereDate('session_date', today())
                ->lockForUpdate();
            if (! empty($validated['scheduled_session_id'])) {
                $scheduledQuery->whereKey((int) $validated['scheduled_session_id']);
            }
            $scheduled = $scheduledQuery->orderBy('start_time')->first();
            if (! empty($validated['scheduled_session_id']) && ! $scheduled) {
                throw ValidationException::withMessages(['scheduled_session_id' => 'The scheduled PT slot is no longer available.']);
            }

            $package = MemberPtPackage::where('tenant_id', $tenant->id)
                ->with('member')->lockForUpdate()->findOrFail($id);
            if (auth()->user()->role === 'trainer') {
                $trainerId = auth()->user()->trainerProfile()->where('tenant_id', $tenant->id)->value('id');
                $assignedTrainerId = $package->trainer_id ?: $package->member?->trainer_id;
                abort_unless($trainerId && (int) $assignedTrainerId === (int) $trainerId, 403, 'This PT package is not assigned to you.');
            }
            if ($package->status !== 'ACTIVE' || $sessionsToLog > $package->remaining_sessions) {
                throw ValidationException::withMessages(['count' => 'The PT package does not have enough active sessions remaining.']);
            }

            $newUsed = (int) $package->used_sessions + $sessionsToLog;
            $package->update([
                'used_sessions' => $newUsed,
                'status' => $newUsed >= (int) $package->total_sessions ? 'COMPLETED' : 'ACTIVE',
            ]);

            $remainingToCreate = $sessionsToLog;
            if ($scheduled) {
                $scheduled->update(['status' => 'COMPLETED', 'completed_at' => now()]);
                $remainingToCreate--;
            }
            for ($i = 0; $i < $remainingToCreate; $i++) {
                PtSession::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $package->branch_id,
                    'member_id' => $package->member_id,
                    'trainer_id' => $package->trainer_id,
                    'member_pt_package_id' => $package->id,
                    'session_date' => now()->toDateString(),
                    'start_time' => now()->toTimeString(),
                    'duration_minutes' => 60,
                    'status' => 'COMPLETED',
                    'focus_area' => 'PT Workout Session',
                    'completed_at' => now(),
                ]);
            }

            return $package->fresh('member');
        });
        $newUsed = (int) $package->used_sessions;

        ActivityLog::log('pt_session_logged', "Logged {$sessionsToLog} PT session(s) for {$package->member?->full_name} on package '{$package->package_name}' (Used: {$newUsed}/{$package->total_sessions})", $package);

        $statusMsg = $newUsed >= $package->total_sessions ? ' All sessions completed!' : " ({$package->remaining_sessions} remaining)";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Session logged for {$package->member?->full_name}!{$statusMsg}",
                'used_sessions' => $newUsed,
                'total_sessions' => $package->total_sessions,
                'remaining_sessions' => $package->remaining_sessions,
                'percent' => round(($newUsed / max(1, $package->total_sessions)) * 100, 1),
                'status' => $package->status,
            ]);
        }

        return back()->with('success', "Session logged for {$package->member?->full_name}!{$statusMsg}");
    }

    /**
     * Owner-only: bulk log multiple past PT session dates for a package in one go.
     */
    public function bulkLogPtSessions(Request $request, int $id): RedirectResponse
    {
        abort_unless(auth()->user()?->role === 'gym_owner', 403, 'Only the gym owner can bulk log past PT sessions.');

        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $today = now()->toDateString();

        $validated = $request->validate([
            'dates' => ['required', 'array', 'min:1', 'max:50'],
            'dates.*' => ['required', 'date', 'before_or_equal:' . $today],
            'start_time' => ['nullable', 'date_format:H:i'],
            'focus_area' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $requestedDates = collect($validated['dates'])
            ->map(fn (string $date): string => Carbon::parse($date)->toDateString())
            ->unique()
            ->sort()
            ->values();

        $startTime = ($validated['start_time'] ?? '08:00') . ':00';
        $focusArea = trim((string) ($validated['focus_area'] ?? '')) ?: 'PT Workout Session';
        $notes = trim((string) ($validated['notes'] ?? '')) ?: null;

        $result = DB::transaction(function () use ($tenant, $id, $requestedDates, $startTime, $focusArea, $notes) {
            $package = MemberPtPackage::where('tenant_id', $tenant->id)
                ->with('member')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($package->status !== 'ACTIVE' || $package->remaining_sessions <= 0) {
                throw ValidationException::withMessages([
                    'dates' => 'This PT package has no active sessions remaining.',
                ]);
            }

            $existingDates = PtSession::where('tenant_id', $tenant->id)
                ->where('member_pt_package_id', $package->id)
                ->whereIn('session_date', $requestedDates->all())
                ->where('status', '!=', 'CANCELLED')
                ->pluck('session_date')
                ->map(fn ($d): string => Carbon::parse($d)->toDateString())
                ->all();

            $newDates = $requestedDates->reject(fn (string $d): bool => in_array($d, $existingDates, true))->values();

            if ($newDates->isEmpty()) {
                throw ValidationException::withMessages([
                    'dates' => 'All selected dates are already logged for this PT package.',
                ]);
            }

            if ($newDates->count() > $package->remaining_sessions) {
                throw ValidationException::withMessages([
                    'dates' => "Only {$package->remaining_sessions} session(s) remaining on this package, but {$newDates->count()} new date(s) were selected.",
                ]);
            }

            foreach ($newDates as $date) {
                PtSession::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $package->branch_id,
                    'member_id' => $package->member_id,
                    'trainer_id' => $package->trainer_id,
                    'member_pt_package_id' => $package->id,
                    'session_date' => $date,
                    'start_time' => $startTime,
                    'duration_minutes' => 60,
                    'status' => 'COMPLETED',
                    'logged_by_user_id' => auth()->id(),
                    'focus_area' => $focusArea,
                    'notes' => $notes,
                    'completed_at' => Carbon::parse($date . ' ' . $startTime),
                ]);
            }

            $newUsed = (int) $package->used_sessions + $newDates->count();
            $package->update([
                'used_sessions' => $newUsed,
                'status' => $newUsed >= (int) $package->total_sessions ? 'COMPLETED' : 'ACTIVE',
            ]);

            return [
                'package' => $package->fresh('member'),
                'added_count' => $newDates->count(),
                'skipped_count' => count($existingDates),
            ];
        });

        $package = $result['package'];
        $addedCount = $result['added_count'];
        $skippedCount = $result['skipped_count'];

        ActivityLog::log(
            'pt_session_bulk_logged',
            "Owner bulk-logged {$addedCount} past PT session(s) for {$package->member?->full_name} on '{$package->package_name}' (Used: {$package->used_sessions}/{$package->total_sessions})",
            $package
        );

        $skippedNote = $skippedCount > 0 ? " ({$skippedCount} duplicate date(s) skipped)" : '';

        return back()->with('success', "Logged {$addedCount} past PT session(s) for {$package->member?->full_name}!{$skippedNote}");
    }

    public function cancelPtPackage(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $package = MemberPtPackage::where('tenant_id', $tenant->id)->findOrFail($id);

        $package->update(['status' => 'CANCELLED']);

        ActivityLog::log('pt_package_cancelled', "Cancelled PT Package '{$package->package_name}' for member ID {$package->member_id}", $package);

        return back()->with('success', "PT Package '{$package->package_name}' cancelled.");
    }

    /**
     * Collect a partial or remaining installment payment for an active PT package.
     */
    public function collectPtPackagePayment(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|string|in:cash,upi,card,netbanking,cheque',
            'transaction_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:300',
        ]);

        return DB::transaction(function () use ($tenant, $id, $validated) {
            $package = MemberPtPackage::where('tenant_id', $tenant->id)
                ->with('member')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($package->status !== 'ACTIVE') {
                throw ValidationException::withMessages(['amount' => 'Payments can only be collected on an ACTIVE PT package.']);
            }

            $amount = round((float) $validated['amount'], 2);
            $balanceDue = max(0, round((float) $package->final_amount - (float) $package->paid_amount, 2));
            if ($balanceDue <= 0) {
                throw ValidationException::withMessages(['amount' => 'This PT package is already fully paid.']);
            }
            if ($amount > $balanceDue + 0.01) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the remaining PT balance due (₹'.number_format($balanceDue, 2).').']);
            }

            $newPaid = min((float) $package->final_amount, round((float) $package->paid_amount + $amount, 2));
            $package->update(['paid_amount' => $newPaid]);

            $invoiceNumber = 'RCP-PT-'.date('Ymd').rand(1000, 9999);
            $payment = MemberPayment::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $package->branch_id,
                'member_id' => $package->member_id,
                'member_pt_package_id' => $package->id,
                'invoice_number' => $invoiceNumber,
                'amount' => $amount,
                'payment_method' => $validated['payment_method'],
                'transaction_reference' => $validated['transaction_reference'] ?? null,
                'payment_date' => now($tenant->timezone ?: config('app.timezone'))->toDateString(),
                'received_by_user_id' => auth()->id(),
                'notes' => trim(($validated['notes'] ?? '') !== '' ? $validated['notes'] : "PT Installment: {$package->package_name}"),
            ]);

            ActivityLog::log('pt_payment_collected', "Collected ₹{$amount} for PT Package '{$package->package_name}' ({$invoiceNumber})", $payment);

            return back()->with('success', 'Collected ₹'.number_format($amount, 2)." for PT Package '{$package->package_name}'.");
        });
    }

    /**
     * Upgrade or downgrade an active PT package, carrying forward previous paid amount as credit.
     */
    public function changePtPackage(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'pt_plan_id' => 'nullable|exists:pt_plans,id',
            'trainer_id' => 'required|exists:trainers,id',
            'package_name' => 'required|string|max:150',
            'total_sessions' => 'required|integer|min:1',
            'validity_days' => 'required|integer|min:1',
            'price' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'collected_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|in:cash,upi,card,netbanking,cheque',
            'transaction_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        return DB::transaction(function () use ($tenant, $id, $validated) {
            $source = MemberPtPackage::where('tenant_id', $tenant->id)
                ->with('member')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($source->status !== 'ACTIVE') {
                throw ValidationException::withMessages(['package_name' => 'Only an ACTIVE PT package can be upgraded or downgraded.']);
            }

            $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail($validated['trainer_id']);
            $ptPlan = ! empty($validated['pt_plan_id']) ? PtPlan::find($validated['pt_plan_id']) : null;

            $price = round((float) $validated['price'], 2);
            $discount = round((float) ($validated['discount'] ?? 0), 2);
            if ($discount > $price) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot exceed the new PT package price.']);
            }

            $newFinal = max(0, round($price - $discount, 2));
            $previousPaid = round((float) $source->paid_amount, 2);
            $creditApplied = min($previousPaid, $newFinal);
            $excessCredit = max(0, round($previousPaid - $newFinal, 2));
            $additionalDue = max(0, round($newFinal - $creditApplied, 2));

            $collected = round((float) ($validated['collected_amount'] ?? 0), 2);
            if ($collected > $additionalDue + 0.01) {
                throw ValidationException::withMessages(['collected_amount' => 'Collected amount exceeds the remaining PT balance (₹'.number_format($additionalDue, 2).').']);
            }

            $isDowngrade = $newFinal < (float) $source->final_amount || (int) $validated['total_sessions'] < (int) $source->total_sessions;
            $actionLabel = $isDowngrade ? 'Downgrade' : 'Upgrade';

            $startDate = $source->start_date ? $source->start_date->copy() : now();
            $endDate = $startDate->copy()->addDays((int) $validated['validity_days']);

            $source->update([
                'status' => $isDowngrade ? 'DOWNGRADED' : 'UPGRADED',
                'notes' => trim(($source->notes ?? '')." | {$actionLabel}d to {$validated['package_name']}"),
            ]);

            $noteParts = ["{$actionLabel} from PT #{$source->id} ({$source->package_name}); credit ₹".number_format($creditApplied, 2)];
            if ($excessCredit > 0) {
                $noteParts[] = 'Excess credit: ₹'.number_format($excessCredit, 2);
            }
            if (! empty($validated['notes'])) {
                $noteParts[] = $validated['notes'];
            }

            $newPackage = MemberPtPackage::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $source->branch_id,
                'member_id' => $source->member_id,
                'trainer_id' => $trainer->id,
                'pt_plan_id' => $ptPlan?->id,
                'package_name' => $validated['package_name'],
                'total_sessions' => (int) $validated['total_sessions'],
                'used_sessions' => 0,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'price' => $price,
                'discount' => $discount,
                'final_amount' => $newFinal,
                'paid_amount' => round($creditApplied + $collected, 2),
                'trainer_commission_percent' => $source->trainer_commission_percent ?? $trainer->commission_percent ?? $ptPlan?->trainer_commission_percent ?? 40.0,
                'status' => 'ACTIVE',
                'notes' => implode(' | ', $noteParts),
            ]);

            if ($collected > 0) {
                $invoiceNumber = 'RCP-PT-'.date('Ymd').rand(1000, 9999);
                MemberPayment::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $source->branch_id,
                    'member_id' => $source->member_id,
                    'member_pt_package_id' => $newPackage->id,
                    'invoice_number' => $invoiceNumber,
                    'amount' => $collected,
                    'payment_method' => $validated['payment_method'] ?? 'upi',
                    'transaction_reference' => $validated['transaction_reference'] ?? null,
                    'payment_date' => now($tenant->timezone ?: config('app.timezone'))->toDateString(),
                    'received_by_user_id' => auth()->id(),
                    'notes' => "PT {$actionLabel}: {$newPackage->package_name} (Credit ₹".number_format($creditApplied, 2).' applied)',
                ]);
            }

            ActivityLog::log($isDowngrade ? 'pt_package_downgraded' : 'pt_package_upgraded', "{$actionLabel}d PT Package from '{$source->package_name}' to '{$newPackage->package_name}'", $newPackage);

            return back()->with('success', "PT Package {$actionLabel}d to '{$newPackage->package_name}' successfully!");
        });
    }

    public function storePtSession(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'trainer_id' => 'nullable|exists:trainers,id',
            'member_pt_package_id' => 'nullable|exists:member_pt_packages,id',
            'session_date' => 'required|date',
            'start_time' => 'required|string',
            'duration_minutes' => 'nullable|integer|min:15|max:180',
            'focus_area' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:500',
        ]);

        $member = Member::where('tenant_id', $tenant->id)->findOrFail($validated['member_id']);

        $session = PtSession::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $member->branch_id,
            'member_id' => $member->id,
            'trainer_id' => $validated['trainer_id'] ?? null,
            'member_pt_package_id' => $validated['member_pt_package_id'] ?? null,
            'session_date' => $validated['session_date'],
            'start_time' => $validated['start_time'],
            'duration_minutes' => (int) ($validated['duration_minutes'] ?? 60),
            'status' => 'SCHEDULED',
            'focus_area' => $validated['focus_area'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityLog::log('pt_session_scheduled', "Scheduled PT session for {$member->full_name} on {$session->session_date->format('d M Y')}", $session);

        return redirect()->route('app.pt.index', ['tab' => 'sessions'])->with('success', "PT Session scheduled for {$member->full_name} on {$session->session_date->format('d M Y')}!");
    }

    public function completePtSession(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $session = DB::transaction(function () use ($tenant, $id) {
            $session = PtSession::where('tenant_id', $tenant->id)
                ->with('member')->lockForUpdate()->findOrFail($id);
            $this->authorizePtSessionTrainer($session);

            if ($session->status === 'PENDING') {
                throw ValidationException::withMessages([
                    'status' => 'This PT session requires member QR or OTP confirmation.',
                ]);
            }
            if ($session->status !== 'SCHEDULED') {
                throw ValidationException::withMessages([
                    'status' => "Only a scheduled PT session can be completed. Current status: {$session->status}.",
                ]);
            }

            $package = $session->member_pt_package_id
                ? MemberPtPackage::where('tenant_id', $tenant->id)->whereKey($session->member_pt_package_id)->lockForUpdate()->first()
                : null;
            if ($package) {
                if ($package->status !== 'ACTIVE' || $package->remaining_sessions <= 0) {
                    throw ValidationException::withMessages(['status' => 'The linked PT package has no active sessions remaining.']);
                }
                $newUsed = (int) $package->used_sessions + 1;
                $package->update([
                    'used_sessions' => $newUsed,
                    'status' => $newUsed >= (int) $package->total_sessions ? 'COMPLETED' : 'ACTIVE',
                ]);
            }

            $session->update(['status' => 'COMPLETED', 'completed_at' => now()]);
            return $session->fresh(['member', 'memberPtPackage']);
        });

        ActivityLog::log('pt_session_completed', "Marked PT session completed for {$session->member?->full_name}", $session);

        return back()->with('success', "PT Session for {$session->member?->full_name} marked as completed!");
    }

    public function updatePtSessionStatus(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $validated = $request->validate([
            'status' => 'required|in:SCHEDULED,COMPLETED,NO_SHOW,CANCELLED',
        ]);

        if ($validated['status'] === 'COMPLETED') {
            return $this->completePtSession($id);
        }

        DB::transaction(function () use ($tenant, $id, $validated) {
            $session = PtSession::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);
            $this->authorizePtSessionTrainer($session);
            if ($session->status !== 'SCHEDULED') {
                throw ValidationException::withMessages([
                    'status' => "A {$session->status} PT session cannot be changed to {$validated['status']}.",
                ]);
            }
            if (! in_array($validated['status'], ['CANCELLED', 'NO_SHOW'], true)) {
                throw ValidationException::withMessages(['status' => 'Invalid PT session status transition.']);
            }
            $session->update(['status' => $validated['status'], 'completed_at' => null]);
        });

        return back()->with('success', "PT Session status updated to {$validated['status']}.");
    }

    private function authorizePtSessionTrainer(PtSession $session): void
    {
        $user = auth()->user();
        if ($user->role !== 'trainer') {
            return;
        }

        $trainerId = $user->trainerProfile()->where('tenant_id', $session->tenant_id)->value('id');
        abort_unless($trainerId && (int) $session->trainer_id === (int) $trainerId, 403, 'This PT session is not assigned to you.');
    }

    public function logPtSessionWithQr(Request $request): JsonResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'member_pt_package_id' => 'required|exists:member_pt_packages,id',
            'trainer_id' => 'nullable|exists:trainers,id',
            'duration_minutes' => 'nullable|integer|min:15|max:180',
            'focus_area' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:500',
        ]);

        $member = Member::where('tenant_id', $tenant->id)->findOrFail($validated['member_id']);
        $package = MemberPtPackage::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)
            ->where('status', 'ACTIVE')->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())
            ->findOrFail($validated['member_pt_package_id']);

        if ($package->remaining_sessions <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'This PT package has 0 sessions remaining.',
            ], 422);
        }

        $trainerId = $package->trainer_id ?? $member->trainer_id;
        if (! $trainerId || ! Trainer::where('tenant_id', $tenant->id)->whereKey($trainerId)->exists()
            || (isset($validated['trainer_id']) && (int) $validated['trainer_id'] !== (int) $trainerId)
            || (auth()->user()->role === 'trainer' && (int) auth()->user()->trainerProfile?->id !== (int) $trainerId)) {
            return response()->json(['success' => false, 'message' => 'Only the assigned trainer may log this PT session.'], 403);
        }

        $token = Str::random(48);
        do {
            $otpCode = (string) random_int(100000, 999999);
        } while (PtSession::where('tenant_id', $tenant->id)->where('status', 'PENDING')->where('otp_code', $otpCode)->exists());

        $attrs = [
            'tenant_id' => $tenant->id,
            'branch_id' => $package->branch_id ?? $member->branch_id,
            'member_id' => $member->id,
            'trainer_id' => $trainerId,
            'member_pt_package_id' => $package->id,
            'session_date' => now()->toDateString(),
            'start_time' => now()->toTimeString(),
            'duration_minutes' => (int) ($validated['duration_minutes'] ?? 60),
            'status' => 'PENDING',
            'focus_area' => $validated['focus_area'] ?? 'PT Workout Session',
            'notes' => $validated['notes'] ?? null,
            'confirmation_token' => $token,
            'token_expires_at' => now()->addMinutes(30),
            'logged_by_user_id' => auth()->id(),
            'otp_code' => $otpCode,
        ];
        // Logging today's booked slot converts it, instead of leaving a second SCHEDULED row
        // that keeps reserving a package session.
        $scheduled = PtSession::where('tenant_id', $tenant->id)->where('member_id', $member->id)
            ->where('member_pt_package_id', $package->id)->where('trainer_id', $trainerId)
            ->where('status', 'SCHEDULED')->whereDate('session_date', today())
            ->orderBy('start_time')->lockForUpdate()->first();
        if ($scheduled) {
            $scheduled->update($attrs);
            $session = $scheduled;
        } else {
            $session = PtSession::create($attrs);
        }

        $session->load(['member', 'trainer', 'memberPtPackage']);

        $confirmUrl = route('pt-session.confirm', ['token' => $token]);

        ActivityLog::log(
            'pt_session_qr_generated',
            "Generated PT session QR for {$member->full_name} ({$package->package_name}) - {$session->duration_minutes}m",
            $session
        );

        return response()->json([
            'success' => true,
            'session_id' => $session->id,
            'token' => $token,
            'confirm_url' => $confirmUrl,
            'otp_code' => $otpCode,
            'expires_at' => $session->token_expires_at->toIso8601String(),
            'expires_in_minutes' => 30,
            'member_name' => $member->full_name,
            'member_phone' => $member->phone,
            'package_name' => $package->package_name,
            'total_sessions' => $package->total_sessions,
            'used_sessions' => $package->used_sessions,
            'remaining_sessions' => $package->remaining_sessions,
            'trainer_name' => $session->trainer?->full_name ?? 'Assigned Trainer',
            'duration_minutes' => $session->duration_minutes,
            'focus_area' => $session->focus_area,
            'status' => 'PENDING',
        ]);
    }

    public function getPtSessionQrStatus(int $id): JsonResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $session = PtSession::where('tenant_id', $tenant->id)
            ->with(['member', 'trainer', 'memberPtPackage', 'loggedByUser'])
            ->findOrFail($id);

        abort_unless(auth()->user()->role !== 'trainer' || (int) auth()->user()->trainerProfile?->id === (int) $session->trainer_id, 403);
        $isExpired = $session->token_expires_at && $session->token_expires_at->isPast() && $session->status === 'PENDING';

        return response()->json([
            'id' => $session->id,
            'status' => $session->status,
            'is_pending' => $session->status === 'PENDING',
            'is_confirmed' => in_array($session->status, ['CONFIRMED', 'COMPLETED']),
            'is_issue_reported' => $session->status === 'ISSUE_REPORTED',
            'is_expired' => $isExpired,
            'confirmed_at' => $session->confirmed_at?->format('h:i A, d M Y'),
            'issue_reported_at' => $session->issue_reported_at?->format('h:i A, d M Y'),
            'issue_notes' => $session->issue_notes,
            'remaining_sessions' => $session->memberPtPackage?->remaining_sessions ?? 0,
            'used_sessions' => $session->memberPtPackage?->used_sessions ?? 0,
            'total_sessions' => $session->memberPtPackage?->total_sessions ?? 0,
            'member_name' => $session->member?->full_name,
            'trainer_name' => $session->trainer?->full_name,
        ]);
    }

    public function refreshPtSessionQr(int $id): JsonResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $session = PtSession::where('tenant_id', $tenant->id)->findOrFail($id);
        abort_unless(auth()->user()->role !== 'trainer' || (int) auth()->user()->trainerProfile?->id === (int) $session->trainer_id, 403);

        if ($session->status !== 'PENDING') {
            return response()->json([
                'success' => false,
                'message' => 'Only pending sessions can have their QR refreshed.',
            ], 422);
        }

        $token = Str::random(48);
        do {
            $otpCode = (string) random_int(100000, 999999);
        } while (PtSession::where('tenant_id', $tenant->id)->where('status', 'PENDING')->where('id', '!=', $session->id)->where('otp_code', $otpCode)->exists());

        $changed = PtSession::whereKey($session->id)->where('tenant_id', $tenant->id)->where('status', 'PENDING')->update([
            'confirmation_token' => $token,
            'token_expires_at' => now()->addMinutes(30),
            'otp_code' => $otpCode,
        ]);

        if (!$changed) return response()->json(['success' => false, 'message' => 'Session status changed.'], 409);
        $session->refresh();
        return response()->json([
            'success' => true,
            'token' => $token,
            'confirm_url' => route('pt-session.confirm', ['token' => $token]),
            'otp_code' => $otpCode,
            'expires_at' => $session->token_expires_at->toIso8601String(),
            'message' => 'New QR code generated successfully!',
        ]);
    }

    public function cancelPendingPtSession(int $id): JsonResponse|RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $session = PtSession::where('tenant_id', $tenant->id)->findOrFail($id);
        abort_unless(auth()->user()->role !== 'trainer' || (int) auth()->user()->trainerProfile?->id === (int) $session->trainer_id, 403);

        if ($session->status !== 'PENDING') {
            if (request()->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Only pending sessions can be cancelled.'], 422);
            }
            return back()->with('error', 'Only pending sessions can be cancelled.');
        }

        $changed = PtSession::whereKey($session->id)->where('tenant_id', $tenant->id)->where('status', 'PENDING')->update(['status' => 'CANCELLED']);
        if (!$changed) return request()->expectsJson() ? response()->json(['success' => false, 'message' => 'Session status changed.'], 409) : back()->with('error', 'Session status changed.');

        ActivityLog::log('pt_session_cancelled', "Cancelled pending PT session for member {$session->member_id}", $session);

        if (request()->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Pending session cancelled.']);
        }

        return back()->with('success', 'Pending session cancelled.');
    }

    public function showPtSessionConfirm(string $token): View|RedirectResponse
    {
        $session = PtSession::with(['tenant', 'branch', 'member.user', 'trainer', 'memberPtPackage', 'loggedByUser'])
            ->where('confirmation_token', $token)
            ->firstOrFail();

        $tenant = $session->tenant;
        $member = $session->member;
        $trainer = $session->trainer;
        $package = $session->memberPtPackage;
        $isExpired = $session->token_expires_at && $session->token_expires_at->isPast() && $session->status === 'PENDING';

        $currentUser = auth()->user();
        $isAssignedMember = false;
        $wrongUserLoggedIn = false;

        if ($currentUser) {
            $isAssignedMember = $currentUser->role === 'member'
                && (int) $currentUser->tenant_id === (int) $session->tenant_id
                && $member?->user_id && (int) $currentUser->id === (int) $member->user_id;
            $wrongUserLoggedIn = ! $isAssignedMember;
        }

        return view('public.pt_session_confirm', compact(
            'session',
            'tenant',
            'member',
            'trainer',
            'package',
            'isExpired',
            'currentUser',
            'isAssignedMember',
            'wrongUserLoggedIn'
        ));
    }

    public function submitPtSessionConfirm(Request $request, string $token): JsonResponse|RedirectResponse
    {
        if (! auth()->user() || auth()->user()->role !== 'member') {
            $message = 'Please sign in with the assigned member account to confirm your PT session.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $message], 403)
                : back()->with('error', $message);
        }

        $request->merge(['session_id' => null, 'token' => $token, 'otp_code' => null, 'feedback' => $request->input('member_feedback')]);
        $response = $this->portalConfirmPtSession($request);
        if ($request->expectsJson()) {
            return $response;
        }

        $data = $response->getData(true);
        return back()->with($data['success'] ? 'success' : 'error', $data['message']);
    }

    public function submitPtSessionIssue(Request $request, string $token): JsonResponse|RedirectResponse
    {
        $session = PtSession::with(['member', 'trainer', 'memberPtPackage'])
            ->where('confirmation_token', $token)
            ->firstOrFail();

        abort_unless(auth()->user()?->role === 'member'
            && (int) auth()->user()->tenant_id === (int) $session->tenant_id
            && $session->member?->user_id
            && (int) auth()->id() === (int) $session->member->user_id, 403);

        if ($session->status !== 'PENDING' || $session->isExpired()) {
            return back()->with('error', 'This session has already been confirmed.');
        }

        $validated = $request->validate([
            'notes' => 'required|string|min:4|max:500',
        ]);

        $session->update([
            'status' => 'ISSUE_REPORTED',
            'issue_reported_at' => now(),
            'issue_notes' => $validated['notes'],
        ]);

        ActivityLog::log(
            'pt_session_issue_reported',
            "Issue reported by member {$session->member?->full_name} for PT session on {$session->session_date->format('d M Y')}: {$validated['notes']}",
            $session
        );

        $msg = 'Your issue has been reported to the gym manager. Your package balance was NOT deducted.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'status' => 'ISSUE_REPORTED',
            ]);
        }

        return back()->with('warning', $msg);
    }

    public function trainers(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $query = Trainer::where('tenant_id', $tenant->id)
            ->with(['assignedMembers'])
            ->withCount([
                'assignedMembers',
                'ptSessions as today_sessions_count' => function ($q) {
                    $q->whereDate('session_date', now()->toDateString());
                },
            ]);

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('first_name', 'like', "%{$s}%")
                    ->orWhere('last_name', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('specialization', 'like', "%{$s}%");
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $trainers = $query->orderBy('first_name')->get();

        $members = Member::where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')
            ->with('branch')
            ->orderBy('first_name')
            ->get();

        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $hikvisionDevicesCount = Device::where('tenant_id', $tenant->id)
            ->whereIn('type', ['hikvision_facial', 'hikvision_turnstile'])
            ->count();

        return view('app.trainers.index', compact('trainers', 'members', 'tenant', 'branches', 'hikvisionDevicesCount'));
    }

    public function storeTrainer(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $staffQuota = $this->featureGateService->checkQuota($tenant, 'staff');
        if (! $staffQuota['allowed']) {
            return back()->with('error', "Staff & Trainer limit reached ({$staffQuota['limit']} allowed on your current plan). Please upgrade your subscription to add more trainers.")->withInput();
        }

        if ($request->filled('full_name') && ! $request->filled('first_name')) {
            $parts = explode(' ', trim($request->input('full_name')), 2);
            $request->merge([
                'first_name' => $parts[0],
                'last_name' => $parts[1] ?? '',
            ]);
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'phone' => 'required|string|max:30',
            'biometric_id' => 'nullable|string|max:64',
            'shift_hours' => 'nullable|numeric|min:0.5|max:24',
            'email' => 'nullable|email|max:150',
            'specialization' => 'nullable|string|max:150',
            'certification' => 'nullable|string|max:150',
            'hourly_rate' => 'nullable|numeric|min:0',
            'salary' => 'nullable|numeric|min:0',
            'salary_type' => 'nullable|string|max:50',
            'commission_percent' => 'nullable|numeric|min:0|max:100',
            'salary_pay_day' => 'nullable|string|max:50',
            'joining_date' => 'nullable|date',
            'status' => 'nullable|in:ACTIVE,INACTIVE,SUSPENDED',
            'bio' => 'nullable|string|max:500',
            'photo' => 'nullable|image|max:3072',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $validated['tenant_id'] = $tenant->id;
        $validated['last_name'] = $validated['last_name'] ?? '';
        $validated['status'] = $validated['status'] ?? 'ACTIVE';
        $validated['salary'] = $validated['salary'] ?? 0.00;
        $validated['salary_type'] = $validated['salary_type'] ?? 'Fixed Monthly';
        $isOwnerOrAdmin = auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin();
        $validated['commission_percent'] = ($isOwnerOrAdmin && $request->filled('commission_percent')) 
            ? (float) $request->input('commission_percent') 
            : 40.0;
        $validated['salary_pay_day'] = $validated['salary_pay_day'] ?? '1st of every month';
        $validated['is_featured'] = $request->has('is_featured');

        if ($request->hasFile('photo')) {
            $validated['photo_path'] = $this->imageOptimizerService->optimizeAndStore($request->file('photo'), 'trainers', 1200, 82);
        }

        $trainer = Trainer::create($validated);

        // Auto-create or sync User staff member for this Trainer
        $name = trim($trainer->full_name);
        $trainerPhone = $trainer->phone;
        $trainerEmail = $trainer->email;
        $trainerStatus = in_array($trainer->status, ['ACTIVE', 'INACTIVE', 'SUSPENDED']) ? $trainer->status : 'ACTIVE';

        $existingUser = User::where('tenant_id', $tenant->id)
            ->where(function ($q) use ($trainerPhone, $trainerEmail) {
                $q->where('phone', $trainerPhone);
                if ($trainerEmail) {
                    $q->orWhere('email', $trainerEmail);
                }
            })
            ->first();

        $trainerAvatarUrl = $this->resolveTrainerAvatarUrl($trainer);

        if ($existingUser) {
            $existingUserUpdate = [
                'name' => $name,
                'role' => 'trainer',
                'status' => $trainerStatus,
                'shift_hours' => $trainer->shift_hours,
            ];
            if ($trainerAvatarUrl) {
                $existingUserUpdate['avatar_url'] = $trainerAvatarUrl;
            }
            $existingUser->update($existingUserUpdate);
            $trainer->update(['user_id' => $existingUser->id]);
        } else {
            $nextEmpNo = User::where('tenant_id', $tenant->id)->count() + 1;
            $empId = 'EMP'.str_pad($nextEmpNo, 3, '0', STR_PAD_LEFT);
            $meta = [
                'employee_id' => $empId,
                'designation' => $trainer->specialization ?: 'Fitness Trainer',
                'department' => 'Fitness / Training',
                'joining_date' => $trainer->joining_date ? $trainer->joining_date->toDateString() : now()->toDateString(),
                'monthly_salary' => $trainer->salary ?? 0.00,
                'payout_type' => $trainer->salary_type ?? 'Fixed Monthly',
                'can_login' => false,
            ];

            $newUser = User::create([
                'tenant_id' => $tenant->id,
                'name' => $name,
                'email' => $trainerEmail ?: null,
                'phone' => $trainerPhone,
                'avatar_url' => $trainerAvatarUrl,
                'role' => 'trainer',
                'status' => $trainerStatus,
                'shift_hours' => $trainer->shift_hours,
                'password' => Hash::make(Str::random(16)),
                'metadata' => $meta,
            ]);

            if ($trainer->branch_id) {
                $newUser->branches()->sync([$trainer->branch_id]);
            }

            $trainer->update(['user_id' => $newUser->id]);
        }

        ActivityLog::log('trainer_created', "Added trainer '{$trainer->full_name}'", $trainer);

        return back()->with('success', "Trainer '{$trainer->full_name}' added successfully and registered in Staff roster!");
    }

    public function updateTrainer(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail($id);

        if ($request->filled('full_name') && ! $request->filled('first_name')) {
            $parts = explode(' ', trim($request->input('full_name')), 2);
            $request->merge([
                'first_name' => $parts[0],
                'last_name' => $parts[1] ?? '',
            ]);
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'phone' => 'required|string|max:30',
            'biometric_id' => 'nullable|string|max:64',
            'shift_hours' => 'nullable|numeric|min:0.5|max:24',
            'email' => 'nullable|email|max:150',
            'specialization' => 'nullable|string|max:150',
            'certification' => 'nullable|string|max:150',
            'hourly_rate' => 'nullable|numeric|min:0',
            'salary' => 'nullable|numeric|min:0',
            'salary_type' => 'nullable|string|max:50',
            'commission_percent' => 'nullable|numeric|min:0|max:100',
            'salary_pay_day' => 'nullable|string|max:50',
            'joining_date' => 'nullable|date',
            'status' => 'nullable|in:ACTIVE,INACTIVE,SUSPENDED',
            'bio' => 'nullable|string|max:500',
            'photo' => 'nullable|image|max:3072',
            'assigned_member_ids' => 'nullable|array',
            'assigned_member_ids.*' => 'exists:members,id',
        ]);

        $validated['last_name'] = $validated['last_name'] ?? '';
        $validated['status'] = $validated['status'] ?? 'ACTIVE';
        $validated['salary'] = $validated['salary'] ?? 0.00;
        $validated['salary_type'] = $validated['salary_type'] ?? 'Fixed Monthly';
        $isOwnerOrAdmin = auth()->user()->isGymOwner() || auth()->user()->isSuperAdmin();
        if ($isOwnerOrAdmin && $request->has('commission_percent')) {
            $validated['commission_percent'] = $request->filled('commission_percent') ? (float) $request->input('commission_percent') : null;
        } else {
            unset($validated['commission_percent']);
        }
        $validated['salary_pay_day'] = $validated['salary_pay_day'] ?? '1st of every month';
        $validated['is_featured'] = $request->has('is_featured');

        if ($request->hasFile('photo')) {
            if ($trainer->photo_path && Storage::disk('public')->exists($trainer->photo_path)) {
                Storage::disk('public')->delete($trainer->photo_path);
            }
            $validated['photo_path'] = $this->imageOptimizerService->optimizeAndStore($request->file('photo'), 'trainers', 1200, 82);
        }

        $trainer->update($validated);

        // Sync linked User staff member if exists
        $user = $trainer->user_id ? User::find($trainer->user_id) : User::where('tenant_id', $tenant->id)->where('phone', $trainer->phone)->first();
        if ($user) {
            $userMeta = $user->metadata ?? [];
            $userMeta['designation'] = $trainer->specialization ?: ($userMeta['designation'] ?? 'Fitness Trainer');
            $userMeta['monthly_salary'] = $trainer->salary ?? ($userMeta['monthly_salary'] ?? 0.00);
            $userMeta['payout_type'] = $trainer->salary_type ?? ($userMeta['payout_type'] ?? 'Fixed Monthly');
            if ($trainer->joining_date) {
                $userMeta['joining_date'] = $trainer->joining_date->toDateString();
            }

            $userUpdate = [
                'name' => trim($trainer->full_name),
                'phone' => $trainer->phone,
                'status' => in_array($trainer->status, ['ACTIVE', 'INACTIVE', 'SUSPENDED']) ? $trainer->status : 'ACTIVE',
                'shift_hours' => $trainer->shift_hours,
                'metadata' => $userMeta,
            ];
            if ($trainer->email) {
                $userUpdate['email'] = $trainer->email;
            }
            if ($trainerAvatarUrl = $this->resolveTrainerAvatarUrl($trainer)) {
                $userUpdate['avatar_url'] = $trainerAvatarUrl;
            }
            $user->update($userUpdate);

            if (! $trainer->user_id) {
                $trainer->update(['user_id' => $user->id]);
            }
        }

        // Update assigned members
        if ($request->has('assigned_member_ids_submitted')) {
            $assignedIds = $request->input('assigned_member_ids', []);

            // Unassign members previously assigned to this trainer who are not in list
            Member::where('tenant_id', $tenant->id)
                ->where('trainer_id', $trainer->id)
                ->whereNotIn('id', $assignedIds)
                ->update(['trainer_id' => null]);

            // Assign selected members
            if (! empty($assignedIds)) {
                Member::where('tenant_id', $tenant->id)
                    ->whereIn('id', $assignedIds)
                    ->update(['trainer_id' => $trainer->id]);
            }
        }

        ActivityLog::log('trainer_updated', "Updated trainer details for '{$trainer->full_name}'", $trainer);

        return back()->with('success', "Trainer '{$trainer->full_name}' updated successfully!");
    }

    /**
     * Resolve a web-accessible avatar URL from a trainer's stored photo path.
     */
    private function resolveTrainerAvatarUrl(Trainer $trainer): ?string
    {
        if (empty($trainer->photo_path)) {
            return null;
        }

        if (Str::startsWith($trainer->photo_path, ['https://', 'http://', '/'])) {
            return $trainer->photo_path;
        }

        return '/storage/'.ltrim($trainer->photo_path, '/');
    }

    public function deleteTrainer(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail($id);

        // Unlink assigned members
        Member::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->update(['trainer_id' => null]);

        $name = $trainer->full_name;

        // Also delete / soft delete linked User if role is trainer
        if ($trainer->user_id) {
            $user = User::find($trainer->user_id);
            if ($user && $user->role === 'trainer' && $user->id !== auth()->id()) {
                $user->delete();
            }
        } else {
            $user = User::where('tenant_id', $tenant->id)->where('phone', $trainer->phone)->where('role', 'trainer')->first();
            if ($user && $user->id !== auth()->id()) {
                $user->delete();
            }
        }

        $trainer->delete();

        ActivityLog::log('trainer_deleted', "Deleted trainer '{$name}'");

        return back()->with('success', "Trainer '{$name}' deleted successfully.");
    }

    public function toggleTrainerBiometricAccess(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail($id);

        $employeeNo = trim((string) ($trainer->biometric_id ?? ''));
        if ($employeeNo === '') {
            return back()->with('error', 'Set the trainer\'s Biometric / Machine ID in Edit Trainer first.');
        }

        $devices = Device::where('tenant_id', $tenant->id)
            ->whereIn('type', ['hikvision_facial', 'hikvision_turnstile'])
            ->when($trainer->branch_id, fn ($q) => $q->where(function ($sub) use ($trainer) {
                $sub->where('branch_id', $trainer->branch_id)->orWhereNull('branch_id');
            }))
            ->get();

        if ($devices->isEmpty()) {
            return back()->with('error', 'No Hikvision access device is registered for this branch.');
        }

        $block = $request->filled('action')
            ? $request->input('action') === 'block'
            : ! (bool) $trainer->biometric_access_blocked;

        $action = $block ? 'block' : 'unblock';

        DB::transaction(function () use ($tenant, $trainer, $devices, $employeeNo, $block, $action): void {
            $trainer->update(['biometric_access_blocked' => $block]);

            \App\Models\DeviceAccessCommand::where('tenant_id', $tenant->id)
                ->where('trainer_id', $trainer->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);

            foreach ($devices as $device) {
                \App\Models\DeviceAccessCommand::create([
                    'tenant_id' => $tenant->id,
                    'device_id' => $device->id,
                    'trainer_id' => $trainer->id,
                    'employee_no' => $employeeNo,
                    'action' => $action,
                    'status' => 'pending',
                    'requested_by_user_id' => auth()->id(),
                ]);
            }
        });

        ActivityLog::log(
            $block ? 'trainer_biometric_blocked' : 'trainer_biometric_unblocked',
            ($block ? 'Queued machine access block' : 'Queued machine access unblock')." for trainer {$trainer->full_name} (ID: {$employeeNo}) across {$devices->count()} Hikvision device(s)",
            $trainer
        );

        return back()->with('success', $block
            ? "Door access block queued for trainer {$trainer->full_name}. Mac Mini sync will apply it within 30 seconds."
            : "Door access unblock queued for trainer {$trainer->full_name}. Mac Mini sync will restore access within 30 seconds.");
    }

    public function assignTrainerMembers(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $trainer = Trainer::where('tenant_id', $tenant->id)->findOrFail($id);

        $memberIds = $request->input('member_ids', []);
        if (! is_array($memberIds)) {
            $memberIds = [];
        }

        // Unassign members previously assigned to this trainer who are not in the list
        Member::where('tenant_id', $tenant->id)
            ->where('trainer_id', $trainer->id)
            ->whereNotIn('id', $memberIds)
            ->update(['trainer_id' => null]);

        // Assign selected members
        if (! empty($memberIds)) {
            Member::where('tenant_id', $tenant->id)
                ->whereIn('id', $memberIds)
                ->update(['trainer_id' => $trainer->id]);
        }

        ActivityLog::log('trainer_members_assigned', "Updated assigned members for trainer '{$trainer->full_name}'", $trainer);

        return back()->with('success', "Members assigned to trainer '{$trainer->full_name}' successfully!");
    }

    public function classes(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branch = TenantContext::getBranch() ?? auth()->user()->branch;

        $classes = GymClass::where('tenant_id', $tenant->id)
            ->with(['instructor', 'schedules.trainer', 'schedules.bookings.member'])
            ->withCount(['schedules'])
            ->latest()
            ->get();

        $today = now($tenant->timezone ?: config('app.timezone'));
        $todayDay = strtolower($today->format('l'));

        $todaySchedules = ClassSchedule::where('tenant_id', $tenant->id)
            ->where('day_of_week', $todayDay)
            ->where('is_active', true)
            ->with(['gymClass.instructor', 'trainer', 'bookings.member'])
            ->withCount(['bookings' => function ($q) use ($today) {
                $q->whereDate('booking_date', $today->toDateString())
                    ->whereIn('status', ['BOOKED', 'ATTENDED']);
            }])
            ->orderBy('start_time')
            ->get();

        $allSchedules = ClassSchedule::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->with(['gymClass.instructor', 'trainer', 'bookings.member'])
            ->orderBy('start_time')
            ->get();

        $bookingRequests = ClassBooking::where('tenant_id', $tenant->id)
            ->with(['classSchedule.gymClass', 'member', 'classSchedule.trainer'])
            ->latest()
            ->take(50)
            ->get();

        $trainers = Trainer::where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')
            ->orderBy('first_name')
            ->get();

        $members = Member::where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')
            ->orderBy('first_name')
            ->get();

        $branches = Branch::where('tenant_id', $tenant->id)->get();

        return view('app.classes.index', compact(
            'classes',
            'todaySchedules',
            'allSchedules',
            'bookingRequests',
            'trainers',
            'members',
            'branches',
            'tenant'
        ));
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branch = TenantContext::getBranch() ?? auth()->user()->branch ?? Branch::where('tenant_id', $tenant->id)->first();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'class_type' => 'required|string|max:100',
            'instructor_id' => 'nullable|exists:trainers,id',
            'fee' => 'nullable|numeric|min:0',
            'validity_days' => 'nullable|integer|min:1',
            'total_sessions' => 'nullable|integer|min:1',
            'cancellation_hours' => 'nullable|integer|min:0',
            'sac_code' => 'nullable|string|max:20',
            'gst_rate' => 'nullable|numeric|min:0',
            'capacity' => 'nullable|integer|min:1',
            'duration_minutes' => 'nullable|integer|min:1',
            'room_location' => 'nullable|string|max:100',
            'status' => 'nullable|in:ACTIVE,INACTIVE',
            'description' => 'nullable|string|max:1000',
            'thumbnail' => 'nullable|image|max:3072',
            'schedules' => 'nullable|array',
            'schedules.*.day_of_week' => 'nullable|in:monday,tuesday,wednesday,thursday,friday,saturday,sunday',
            'schedules.*.start_time' => 'nullable|string',
            'schedules.*.end_time' => 'nullable|string',
            'steam_advance_hours' => 'nullable|integer|min:1|max:336',
            'schedules.*.steam_access' => 'nullable|in:all,male,female',
            'schedules.*.steam_blocked_date' => 'nullable|date_format:Y-m-d',
        ]);

        $validated['tenant_id'] = $tenant->id;
        $validated['branch_id'] = $branch?->id ?? 1;
        $validated['fee'] = $validated['fee'] ?? 0.00;
        $validated['validity_days'] = $validated['validity_days'] ?? 30;
        $validated['cancellation_hours'] = $validated['cancellation_hours'] ?? 4;
        $validated['sac_code'] = ! empty($validated['sac_code']) ? trim($validated['sac_code']) : null;
        $validated['gst_rate'] = ! empty($validated['gst_rate']) ? (float) $validated['gst_rate'] : 0.00;
        \App\Services\SteamReservationRules::validateSettings($validated, $validated['schedules'] ?? []);
        $validated['capacity'] = $validated['capacity'] ?? 20;
        $validated['steam_advance_hours'] = strtolower($validated['class_type']) === 'steam' ? ($validated['steam_advance_hours'] ?? 24) : null;
        $validated['duration_minutes'] = $validated['duration_minutes'] ?? 60;
        $validated['status'] = $validated['status'] ?? 'ACTIVE';
        $validated['is_active'] = ($validated['status'] === 'ACTIVE');
        $validated['is_featured'] = $request->has('is_featured');
        $validated['price_includes_gst'] = $request->has('price_includes_gst') && $validated['gst_rate'] > 0;

        if ($request->hasFile('thumbnail')) {
            $validated['thumbnail_path'] = $this->imageOptimizerService->optimizeAndStore($request->file('thumbnail'), 'classes', 1200, 82);
        }

        $schedulesInput = $validated['schedules'] ?? [];
        unset($validated['schedules']);

        try {
            $gymClass = DB::transaction(function () use ($validated, $schedulesInput, $tenant) {
                if (strtolower($validated['class_type']) === 'steam' && $validated['is_active']) {
                    Branch::where('tenant_id',$tenant->id)->lockForUpdate()->findOrFail($validated['branch_id']);
                    if (GymClass::withoutGlobalScope(BranchScope::class)->where('tenant_id',$tenant->id)->where('branch_id',$validated['branch_id'])
                        ->whereRaw('LOWER(class_type) = ?', ['steam'])->where('is_active',true)->where('status','ACTIVE')->exists()) {
                        throw ValidationException::withMessages(['session'=>'This branch already has an active Steam room. Edit its hourly schedule instead.']);
                    }
                }
                $gymClass = GymClass::create($validated);

                if (! empty($schedulesInput) && is_array($schedulesInput)) {
                    foreach ($schedulesInput as $sch) {
                        if (! empty($sch['day_of_week']) && ! empty($sch['start_time'])) {
                            $startTime = $sch['start_time'];
                            $endTime = $sch['end_time'] ?? null;
                            if (! $endTime) {
                                $endTime = Carbon::createFromTimeString($startTime)->addMinutes($gymClass->duration_minutes)->format('H:i');
                            }

                            ClassSchedule::create([
                                'tenant_id' => $tenant->id,
                                'branch_id' => $gymClass->branch_id,
                                'gym_class_id' => $gymClass->id,
                                'trainer_id' => $gymClass->instructor_id,
                                'day_of_week' => strtolower($sch['day_of_week']),
                                'start_time' => $startTime,
                                'end_time' => $endTime,
                                'steam_access' => strtolower($gymClass->class_type) === 'steam' ? ($sch['steam_access'] ?? null) : null,
                                'steam_blocked_date' => strtolower($gymClass->class_type) === 'steam' ? ($sch['steam_blocked_date'] ?? null) : null,
                                'room_or_studio' => null,
                                'is_active' => true,
                            ]);
                        }
                    }
                }

                return $gymClass;
            });
        } catch (\Throwable $error) {
            if (! empty($validated['thumbnail_path'])) {
                Storage::disk('public')->delete($validated['thumbnail_path']);
            }
            throw $error;
        }

        ActivityLog::log('class_created', "Created group class '{$gymClass->name}'", $gymClass);

        return back()->with('success', "Class '{$gymClass->name}' created successfully!");
    }

    public function updateClass(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $gymClass = GymClass::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'class_type' => 'required|string|max:100',
            'instructor_id' => 'nullable|exists:trainers,id',
            'fee' => 'nullable|numeric|min:0',
            'validity_days' => 'nullable|integer|min:1',
            'total_sessions' => 'nullable|integer|min:1',
            'cancellation_hours' => 'nullable|integer|min:0',
            'sac_code' => 'nullable|string|max:20',
            'gst_rate' => 'nullable|numeric|min:0',
            'capacity' => 'nullable|integer|min:1',
            'duration_minutes' => 'nullable|integer|min:1',
            'room_location' => 'nullable|string|max:100',
            'status' => 'nullable|in:ACTIVE,INACTIVE',
            'description' => 'nullable|string|max:1000',
            'thumbnail' => 'nullable|image|max:3072',
            'schedules' => 'nullable|array',
            'schedules.*.day_of_week' => 'nullable|in:monday,tuesday,wednesday,thursday,friday,saturday,sunday',
            'schedules.*.start_time' => 'nullable|string',
            'schedules.*.end_time' => 'nullable|string',
            'steam_advance_hours' => 'nullable|integer|min:1|max:336',
            'schedules.*.steam_access' => 'nullable|in:all,male,female',
            'schedules.*.steam_blocked_date' => 'nullable|date_format:Y-m-d',
        ]);

        $validated['fee'] = $validated['fee'] ?? 0.00;
        $validated['validity_days'] = $validated['validity_days'] ?? 30;
        $validated['cancellation_hours'] = $validated['cancellation_hours'] ?? 4;
        $validated['sac_code'] = ! empty($validated['sac_code']) ? trim($validated['sac_code']) : null;
        $validated['gst_rate'] = ! empty($validated['gst_rate']) ? (float) $validated['gst_rate'] : 0.00;
        \App\Services\SteamReservationRules::validateSettings($validated, $validated['schedules'] ?? []);
        $validated['capacity'] = $validated['capacity'] ?? 20;
        $validated['steam_advance_hours'] = strtolower($validated['class_type']) === 'steam' ? ($validated['steam_advance_hours'] ?? 24) : null;
        $validated['duration_minutes'] = $validated['duration_minutes'] ?? 60;
        $validated['status'] = $validated['status'] ?? 'ACTIVE';
        $validated['is_active'] = ($validated['status'] === 'ACTIVE');
        $validated['is_featured'] = $request->has('is_featured');
        $validated['price_includes_gst'] = $request->has('price_includes_gst') && $validated['gst_rate'] > 0;

        $schedulesInput = $validated['schedules'] ?? [];
        unset($validated['schedules']);
        $newPath = null;
        if ($request->hasFile('thumbnail')) {
            $newPath = $this->imageOptimizerService->optimizeAndStore($request->file('thumbnail'),'classes',1200,82);
            $validated['thumbnail_path'] = $newPath;
        }
        try {
            $oldPath = DB::transaction(function () use ($request,$gymClass,$validated,$schedulesInput) {
                if (strtolower($validated['class_type']) === 'steam' && $validated['is_active']) {
                    Branch::where('tenant_id',$gymClass->tenant_id)->lockForUpdate()->findOrFail($gymClass->branch_id);
                    if (GymClass::withoutGlobalScope(BranchScope::class)->where('tenant_id',$gymClass->tenant_id)->where('branch_id',$gymClass->branch_id)
                        ->where('gym_classes.id','!=',$gymClass->id)->whereRaw('LOWER(class_type) = ?', ['steam'])->where('is_active',true)->where('status','ACTIVE')->exists()) {
                        throw ValidationException::withMessages(['session'=>'This branch already has an active Steam room. Edit that room instead.']);
                    }
                }
                $class = GymClass::where('tenant_id',$gymClass->tenant_id)->lockForUpdate()->findOrFail($gymClass->id);
                $existing = ClassSchedule::withoutGlobalScope(BranchScope::class)->where('tenant_id',$class->tenant_id)->where('gym_class_id',$class->id)->lockForUpdate()->get();
                $today = now($class->tenant?->timezone ?: config('app.timezone'))->toDateString();
                $bookings = ClassBooking::withoutGlobalScope(BranchScope::class)->where('tenant_id',$class->tenant_id)->whereIn('class_schedule_id',$existing->pluck('id'))->lockForUpdate()->get();
                if ($bookings->isNotEmpty() && (strtolower($validated['class_type']) === 'steam') !== (strtolower($class->class_type) === 'steam')) {
                    throw ValidationException::withMessages(['session'=>'A class with booking history cannot be converted to or from Steam.']);
                }
                $future = $bookings->filter(fn ($row)=>$row->status==='BOOKED' && $row->booking_date->toDateString()>=$today);
                $reserved = $bookings->filter(fn ($row)=>in_array($row->status,['BOOKED','ATTENDED'],true) && $row->booking_date->toDateString()>=$today);
                foreach ($reserved->groupBy(fn ($row)=>$row->class_schedule_id.':'.$row->booking_date->toDateString()) as $rows) {
                    if ($rows->count()>$validated['capacity']) throw ValidationException::withMessages(['session'=>'Capacity cannot be below existing reservations.']);
                }
                if ($future->isNotEmpty() && (!$validated['is_active'] || (float)$validated['fee'] !== (float)$class->fee))
                    throw ValidationException::withMessages(['session'=>'Resolve upcoming bookings before disabling the class or changing its fee.']);
                if ($request->has('schedules_submitted')) {
                    $kept = [];
                    $isSteam = strtolower($validated['class_type']) === 'steam';
                    foreach ($schedulesInput as $row) {
                        if (empty($row['day_of_week']) || empty($row['start_time'])) continue;
                        $start = Carbon::createFromTimeString($row['start_time'])->format('H:i:s');
                        $end = !empty($row['end_time']) ? Carbon::createFromTimeString($row['end_time'])->format('H:i:s') : Carbon::createFromTimeString($start)->addMinutes($validated['duration_minutes'])->format('H:i:s');
                        $match = $existing->first(fn ($item)=>!in_array($item->id,$kept,true) && $item->day_of_week===$row['day_of_week'] && $item->start_time===$start && $item->end_time===$end);
                        if ($match) {
                            $access = $isSteam ? ($row['steam_access'] ?? null) : null;
                            $blocked = $isSteam ? ($row['steam_blocked_date'] ?? null) : null;
                            if ($future->contains(fn ($booking) => (int) $booking->class_schedule_id === (int) $match->id
                                && ($access !== $match->steam_access || $blocked === $booking->booking_date->toDateString()))) {
                                throw ValidationException::withMessages(['session' => 'Resolve upcoming bookings before changing access or blocking that date.']);
                            }
                            $match->update(['is_active'=>true,'trainer_id'=>$validated['instructor_id']??null,'steam_access'=>$access,'steam_blocked_date'=>$blocked]);
                            $kept[] = $match->id;
                        } else {
                            $created = ClassSchedule::create(['tenant_id'=>$class->tenant_id,'branch_id'=>$class->branch_id,'gym_class_id'=>$class->id,'trainer_id'=>$validated['instructor_id']??null,'day_of_week'=>$row['day_of_week'],'start_time'=>$start,'end_time'=>$end,'is_active'=>true,'steam_access'=>$isSteam?($row['steam_access']??null):null,'steam_blocked_date'=>$isSteam?($row['steam_blocked_date']??null):null]);
                            $kept[] = $created->id;
                        }
                    }
                    foreach ($existing as $schedule) {
                        if (in_array($schedule->id,$kept,true)) continue;
                        if ($future->contains('class_schedule_id',$schedule->id)) throw ValidationException::withMessages(['session'=>'A changed or removed slot has upcoming bookings. Cancel them first or retain the original slot.']);
                        $schedule->update(['is_active'=>false]);
                    }
                }
                $oldPath = $class->thumbnail_path;
                $class->update($validated);
                return $oldPath;
            });
        } catch (\Throwable $error) {
            if ($newPath) Storage::disk('public')->delete($newPath);
            throw $error;
        }
        if ($newPath && $oldPath && $oldPath!==$newPath) Storage::disk('public')->delete($oldPath);

        ActivityLog::log('class_updated', "Updated group class '{$gymClass->name}'", $gymClass);

        return back()->with('success', "Class '{$gymClass->name}' updated successfully!");
    }

    public function deleteClass(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $gymClass = GymClass::where('tenant_id', $tenant->id)->findOrFail($id);

        $name = $gymClass->name;
        $path = DB::transaction(function () use ($gymClass) {
            $class = GymClass::where('tenant_id',$gymClass->tenant_id)->lockForUpdate()->findOrFail($gymClass->id);
            $ids = ClassSchedule::withoutGlobalScope(BranchScope::class)->where('tenant_id',$class->tenant_id)->where('gym_class_id',$class->id)->lockForUpdate()->pluck('id');
            if (ClassBooking::withoutGlobalScope(BranchScope::class)->where('tenant_id',$class->tenant_id)->whereIn('class_schedule_id',$ids)->lockForUpdate()->get(['id'])->isNotEmpty())
                throw ValidationException::withMessages(['session'=>'This class has booking history. Set it inactive instead.']);
            $path = $class->thumbnail_path;
            $class->delete();
            return $path;
        });
        if ($path) Storage::disk('public')->delete($path);

        ActivityLog::log('class_deleted', "Deleted group class '{$name}'");

        return back()->with('success', "Class '{$name}' deleted successfully.");
    }

    /**
     * Mark all session slots (all classes or a selected class) for a given date's weekday as off (maintenance) or re-open them.
     */
    public function toggleSessionDayOff(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $validated = $request->validate([
            'gym_class_id' => ['required', 'string', 'regex:/^(all|[1-9][0-9]*)$/'],
            'date' => 'required|date_format:Y-m-d',
            'action' => 'required|in:off,open',
        ]);
        $timezone = $tenant->timezone ?: config('app.timezone');
        $targetDate = Carbon::createFromFormat('!Y-m-d', $validated['date'], $timezone);
        $dateKey = $targetDate->toDateString();
        $dayOfWeek = strtolower($targetDate->format('l'));
        $isOff = $validated['action'] === 'off';

        $result = DB::transaction(function () use ($tenant, $validated, $dateKey, $dayOfWeek, $isOff) {
            // Use the same branch scope as the admin classes page and lock classes first, as reservation writes do.
            $query = GymClass::where('tenant_id', $tenant->id);
            if ($validated['gym_class_id'] !== 'all') {
                $query->whereKey((int) $validated['gym_class_id']);
            } else {
                $query->where('is_active', true)->where('status', 'ACTIVE');
            }
            $classes = $query->orderBy('id')->lockForUpdate()->get();
            if ($validated['gym_class_id'] !== 'all' && $classes->isEmpty()) {
                abort(404);
            }
            $slotCount = 0;
            $processed = 0;
            $existingBookings = 0;
            foreach ($classes as $class) {
                $slots = ClassSchedule::withoutGlobalScope(BranchScope::class)
                    ->where('tenant_id', $tenant->id)->where('branch_id', $class->branch_id)
                    ->where('gym_class_id', $class->id)->where('day_of_week', $dayOfWeek);
                $activeSlots = (clone $slots)->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
                if ($activeSlots->isEmpty() && ($isOff || !$class->isOffOn($dateKey))) {
                    continue;
                }
                $dates = $class->session_off_dates ?? [];
                if ($isOff) {
                    $dates[] = $dateKey;
                    $existingBookings += ClassBooking::withoutGlobalScope(BranchScope::class)
                        ->where('tenant_id', $tenant->id)->where('branch_id', $class->branch_id)
                        ->whereIn('class_schedule_id', $activeSlots->pluck('id'))
                        ->whereDate('booking_date', $dateKey)->where('status', 'BOOKED')->count();
                } else {
                    $dates = array_filter($dates, fn ($date) => $date !== $dateKey);
                    // Re-open only the requested date, including any closures created by the previous feature.
                    (clone $slots)->whereDate('steam_blocked_date', $dateKey)->update(['steam_blocked_date' => null]);
                }
                $dates = array_values(array_unique($dates));
                sort($dates);
                $class->session_off_dates = $dates;
                $class->save();
                $slotCount += $activeSlots->count();
                $processed++;
            }

            return ['slots' => $slotCount, 'bookings' => $existingBookings, 'processed' => $processed];
        });

        $formattedDate = $targetDate->format('D, d M Y');
        if ($result['processed'] === 0) {
            return redirect()->route('app.classes.index')->with('error', "No active sessions scheduled on {$formattedDate}.");
        }
        $targetLabel = $validated['gym_class_id'] === 'all' ? 'All sessions' : 'Selected session';
        ActivityLog::log('session_day_off_updated', ($isOff ? 'Marked OFF: ' : 'Re-opened: ').$targetLabel.' · '.$formattedDate);
        $message = $targetLabel.($isOff ? ' marked OFF' : ' re-opened').' for '.$formattedDate.' ('.$result['slots'].' slots).';
        if ($result['bookings'] > 0) {
            $message .= ' '.$result['bookings'].' existing bookings remain; contact the members before cancelling.';
        }

        return redirect()->route('app.classes.index')->with('success', $message);
    }

    public function bookClassSchedule(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $schedule = ClassSchedule::where('tenant_id', $tenant->id)->with('gymClass')->findOrFail($id);

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'booking_date' => 'nullable|date',
        ]);

        $bookingDate = $validated['booking_date'] ?? now()->toDateString();

        $member = Member::where('tenant_id',$tenant->id)->where('branch_id',$schedule->branch_id)->findOrFail($validated['member_id']);
        DB::transaction(function () use ($schedule,$member,$bookingDate) {
            $member = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id',$member->tenant_id)->where('branch_id',$member->branch_id)->lockForUpdate()->findOrFail($member->id);
            [$class,$locked] = ClassReservationService::lock($schedule);
            $existing = ClassReservationService::bookings($locked)->whereDate('booking_date',$bookingDate)->where('member_id',$member->id)->lockForUpdate()->first();
            if ($existing && in_array($existing->status,['ATTENDED','NO_SHOW'],true)) {
                throw ValidationException::withMessages(['session'=>'This booking already has an attendance record.']);
            }
            ClassReservationService::reserve($class,$locked,$member,Carbon::parse($bookingDate)->toDateString());
        });

        return back()->with('success', "Booking confirmed for class '{$schedule->gymClass->name}'!");
    }

    public function updateClassBookingStatus(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $booking = ClassBooking::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:BOOKED,ATTENDED,CANCELLED,NO_SHOW',
        ]);

        DB::transaction(function () use ($booking,$validated) {
            $member = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id',$booking->tenant_id)->where('branch_id',$booking->branch_id)->lockForUpdate()->findOrFail($booking->member_id);
            $schedule = ClassSchedule::where('tenant_id',$booking->tenant_id)->where('branch_id',$booking->branch_id)->findOrFail($booking->class_schedule_id);
            [$class,$locked] = ClassReservationService::lock($schedule);
            $current = ClassReservationService::bookings($locked)->lockForUpdate()->findOrFail($booking->id);
            ClassReservationService::check($class,$locked,$current->booking_date->toDateString(),$validated['status'],$current,$member);
            $current->update(['status'=>$validated['status']]);
        });

        return back()->with('success', "Booking status updated to {$validated['status']}.");
    }

    public function enrollMemberInClass(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $member = Member::where('tenant_id', $tenant->id)->findOrFail($id);

        $rawScheduleId = $request->input('class_schedule_id');
        $gymClassId = $request->input('gym_class_id');
        $classScheduleId = null;

        if ($rawScheduleId && str_starts_with((string) $rawScheduleId, 'class_')) {
            $gymClassId = (int) str_replace('class_', '', (string) $rawScheduleId);
        } elseif ($rawScheduleId && is_numeric($rawScheduleId)) {
            $classScheduleId = (int) $rawScheduleId;
        }

        $validated = $request->validate([
            'booking_date' => 'nullable|date',
            'status' => 'nullable|in:BOOKED,ATTENDED,CANCELLED',
        ]);

        $schedule = null;
        if (! empty($classScheduleId)) {
            $schedule = ClassSchedule::where('tenant_id', $tenant->id)->with('gymClass')->find($classScheduleId);
        } elseif (! empty($gymClassId)) {
            $gymClass = GymClass::where('tenant_id', $tenant->id)->with('schedules')->find($gymClassId);
            $schedule = $gymClass?->schedules()->where('is_active', true)->first();

        }

        if (! $schedule) {
            return back()->with('error', 'Please select a valid class or schedule to enroll.');
        }

        $bookingDate = $validated['booking_date'] ?? now()->toDateString();
        $status = $validated['status'] ?? 'BOOKED';

        $booking = DB::transaction(function () use ($schedule,$member,$bookingDate,$status) {
            $member = Member::withoutGlobalScope(BranchScope::class)->where('tenant_id',$member->tenant_id)->where('branch_id',$member->branch_id)->lockForUpdate()->findOrFail($member->id);
            [$class,$locked] = ClassReservationService::lock($schedule);
            return ClassReservationService::reserve($class,$locked,$member,Carbon::parse($bookingDate)->toDateString(),$status);
        });

        ActivityLog::log('class_enrolled', "Enrolled member '{$member->full_name}' in class '{$schedule->gymClass->name}'", $booking);

        return back()->with('success', "Member successfully enrolled in '{$schedule->gymClass->name}'!");
    }

    public function deleteClassBooking(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $booking = ClassBooking::where('tenant_id', $tenant->id)->with(['schedule.gymClass', 'member'])->findOrFail($id);
        $className = $booking->schedule?->gymClass?->name ?? 'Class';
        DB::transaction(function () use ($booking) {
            $schedule = ClassSchedule::where('tenant_id',$booking->tenant_id)->where('branch_id',$booking->branch_id)->findOrFail($booking->class_schedule_id);
            [, $locked] = ClassReservationService::lock($schedule);
            ClassReservationService::bookings($locked)->lockForUpdate()->findOrFail($booking->id)->delete();
        });

        return back()->with('success', "Enrollment in '{$className}' removed successfully.");
    }

    public function workouts(): View
    {
        $plans = WorkoutPlan::with(['member', 'trainer', 'exercises'])->latest()->paginate(15);
        $members = Member::where('status', 'ACTIVE')->orderBy('first_name')->get();
        $trainers = Trainer::where('status', 'ACTIVE')->orderBy('first_name')->get();
        $exercises = \App\Services\ExerciseDatabase::all();
        $exerciseCategories = \App\Services\ExerciseDatabase::categories();
        $exerciseEquipments = \App\Services\ExerciseDatabase::equipments();

        return view('app.workouts.index', compact('plans', 'members', 'trainers', 'exercises', 'exerciseCategories', 'exerciseEquipments'));
    }

    public function storeWorkout(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'member_id' => 'nullable|exists:members,id',
            'trainer_id' => 'nullable|exists:trainers,id',
            'goal' => 'nullable|string|max:255',
            'level' => 'nullable|string|max:255',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'is_template' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'exercises' => 'nullable|array',
            'exercises.*.exercise_name' => 'required_with:exercises|string|max:255',
            'exercises.*.day' => 'nullable|string',
            'exercises.*.sets' => 'nullable|integer|min:1',
            'exercises.*.tracking_type' => 'nullable|in:reps,time',
            'exercises.*.duration_value' => 'nullable|numeric|min:1|max:86400',
            'exercises.*.duration_unit' => 'nullable|in:seconds,minutes',
            'exercises.*.duration_seconds' => 'nullable|integer|min:1|max:86400',
            'exercises.*.reps' => 'nullable|string',
            'exercises.*.weight' => 'nullable|string',
            'exercises.*.rest_seconds' => 'nullable|integer|min:0',
            'exercises.*.notes' => 'nullable|string',
            'exercises.*.video_url' => 'nullable|string|max:500',
        ]);

        $isTemplate = $request->boolean('is_template') || empty($validated['member_id']);

        $goalInput = strtolower(str_replace(' ', '_', (string) ($validated['goal'] ?? 'general_fitness')));
        $validGoals = ['weight_loss', 'muscle_gain', 'endurance', 'general_fitness', 'flexibility'];
        $goal = in_array($goalInput, $validGoals) ? $goalInput : 'general_fitness';

        $levelInput = strtolower(str_replace(' ', '_', (string) ($validated['level'] ?? 'beginner')));
        $validLevels = ['beginner', 'intermediate', 'advanced'];
        $level = in_array($levelInput, $validLevels) ? $levelInput : 'beginner';

        $workout = WorkoutPlan::create([
            'tenant_id' => $tenant->id,
            'member_id' => $isTemplate ? null : ($validated['member_id'] ?? null),
            'trainer_id' => $validated['trainer_id'] ?? null,
            'title' => $validated['title'],
            'goal' => $validated['goal'] ?? 'General Fitness',
            'level' => $validated['level'] ?? 'Beginner',
            'goal' => $goal,
            'level' => $level,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'is_template' => $isTemplate,
            'notes' => $validated['notes'] ?? null,
        ]);

        if (! empty($validated['exercises']) && is_array($validated['exercises'])) {
            $order = 1;
            $validDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'day_1', 'day_2', 'day_3', 'day_4', 'day_5', 'day_6', 'day_7'];
            foreach ($validated['exercises'] as $ex) {
                if (! empty($ex['exercise_name'])) {
                    $dayInput = strtolower(str_replace(' ', '_', (string) ($ex['day'] ?? 'day_1')));
                    $day = in_array($dayInput, $validDays) ? $dayInput : 'day_1';

                    $trackingType = ($ex['tracking_type'] ?? 'reps') === 'time' ? 'time' : 'reps';
                    $durationSeconds = null;
                    $repsValue = trim((string) ($ex['reps'] ?? ''));

                    if ($trackingType === 'time') {
                        if (! empty($ex['duration_seconds'])) {
                            $durationSeconds = max(1, (int) $ex['duration_seconds']);
                        } elseif (! empty($ex['duration_value'])) {
                            $unitMultiplier = ($ex['duration_unit'] ?? 'minutes') === 'seconds' ? 1 : 60;
                            $durationSeconds = max(1, (int) round(((float) $ex['duration_value']) * $unitMultiplier));
                        } else {
                            $durationSeconds = 900;
                        }

                        $repsValue = ($durationSeconds >= 60 && $durationSeconds % 60 === 0)
                            ? ($durationSeconds / 60) . ' min'
                            : $durationSeconds . ' sec';
                    } elseif ($repsValue === '') {
                        $repsValue = '10-12';
                    }

                    WorkoutExercise::create([
                        'workout_plan_id' => $workout->id,
                        'day' => $day,
                        'exercise_name' => $ex['exercise_name'],
                        'sets' => max(1, (int) ($ex['sets'] ?? ($trackingType === 'time' ? 1 : 3))),
                        'tracking_type' => $trackingType,
                        'duration_seconds' => $durationSeconds,
                        'reps' => $repsValue,
                        'weight' => $ex['weight'] ?? null,
                        'rest_seconds' => isset($ex['rest_seconds']) && $ex['rest_seconds'] !== ''
                            ? max(0, (int) $ex['rest_seconds'])
                            : ($trackingType === 'time' ? 0 : 60),
                        'notes' => $ex['notes'] ?? null,
                        'video_url' => $ex['video_url'] ?? null,
                        'sort_order' => $order++,
                    ]);
                }
            }
        }

        ActivityLog::log('workout_created', "Created workout routine '{$workout->title}'", $workout);

        return back()->with('success', "Workout routine '{$workout->title}' created successfully!");
    }

    public function deleteWorkout(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $workout = WorkoutPlan::where('tenant_id', $tenant->id)->findOrFail($id);

        $title = $workout->title;
        WorkoutExercise::where('workout_plan_id', $workout->id)->delete();
        $workout->delete();

        ActivityLog::log('workout_deleted', "Deleted workout routine '{$title}'");

        return back()->with('success', "Workout routine '{$title}' deleted successfully!");
    }

    public function diets(): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $plans = DietPlan::with(['member', 'trainer', 'meals'])
            ->where('is_template', true)
            ->latest()
            ->paginate(15);
        $members = Member::where('status', 'ACTIVE')->orderBy('first_name')->get();
        $trainers = Trainer::where('status', 'ACTIVE')->orderBy('first_name')->get();

        $templatePlansCount = DietPlan::where('is_template', true)->count();
        $totalPlans = $templatePlansCount;
        $memberPlansCount = 0;
        $indianFoods = \App\Services\IndianFoodDatabase::all();
        $foodCategories = \App\Services\IndianFoodDatabase::categories();

        return view('app.diets.index', compact('plans', 'members', 'trainers', 'tenant', 'totalPlans', 'memberPlansCount', 'templatePlansCount', 'indianFoods', 'foodCategories'));
    }

    public function storeDiet(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'member_id' => 'nullable|exists:members,id',
            'trainer_id' => 'nullable|exists:trainers,id',
            'is_template' => 'nullable|boolean',
            'is_general' => 'nullable|boolean',
            'daily_calories' => 'nullable|integer|min:0|max:15000',
            'protein_grams' => 'nullable|integer|min:0|max:1000',
            'carbs_grams' => 'nullable|integer|min:0|max:1500',
            'fat_grams' => 'nullable|integer|min:0|max:1000',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'guidelines' => 'nullable|string',
            'meals' => 'nullable|array',
            'meals.*.meal_type' => 'nullable|string|in:breakfast,morning_snack,lunch,evening_snack,dinner,post_workout',
            'meals.*.recommended_time' => 'nullable|string',
            'meals.*.meal_name' => 'nullable|string|max:255',
            'meals.*.items_description' => 'nullable|string',
            'meals.*.calories' => 'nullable|integer|min:0',
            'meals.*.protein_grams' => 'nullable|integer|min:0',
            'meals.*.carbs_grams' => 'nullable|integer|min:0',
            'meals.*.fat_grams' => 'nullable|integer|min:0',
        ]);

        $isTemplate = $request->boolean('is_template') || empty($validated['member_id']);

        $plan = DietPlan::create([
            'tenant_id' => $tenant->id,
            'member_id' => $isTemplate ? null : ($validated['member_id'] ?? null),
            'trainer_id' => $validated['trainer_id'] ?? null,
            'title' => $validated['title'],
            'daily_calories' => $validated['daily_calories'] ?? null,
            'protein_grams' => $validated['protein_grams'] ?? null,
            'carbs_grams' => $validated['carbs_grams'] ?? null,
            'fat_grams' => $validated['fat_grams'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'is_template' => $isTemplate,
            'is_general' => $isTemplate ? $request->boolean('is_general') : false,
            'guidelines' => $validated['guidelines'] ?? null,
        ]);

        if (! empty($validated['meals']) && is_array($validated['meals'])) {
            $order = 1;
            foreach ($validated['meals'] as $mealData) {
                if (! empty($mealData['meal_name']) || ! empty($mealData['items_description'])) {
                    DietMeal::create([
                        'diet_plan_id' => $plan->id,
                        'meal_type' => $mealData['meal_type'] ?? 'breakfast',
                        'recommended_time' => $mealData['recommended_time'] ?? null,
                        'meal_name' => $mealData['meal_name'] ?? 'Meal',
                        'items_description' => $mealData['items_description'] ?? null,
                        'calories' => $mealData['calories'] ?? null,
                        'protein_grams' => $mealData['protein_grams'] ?? null,
                        'carbs_grams' => $mealData['carbs_grams'] ?? null,
                        'fat_grams' => $mealData['fat_grams'] ?? null,
                        'sort_order' => $order++,
                    ]);
                }
            }
        }

        ActivityLog::log('diet_created', "Created diet plan '{$plan->title}'", $plan);

        return back()->with('success', "Diet plan '{$plan->title}' created successfully!");
    }

    public function updateDiet(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $plan = DietPlan::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'member_id' => 'nullable|exists:members,id',
            'trainer_id' => 'nullable|exists:trainers,id',
            'is_template' => 'nullable|boolean',
            'is_general' => 'nullable|boolean',
            'daily_calories' => 'nullable|integer|min:0|max:15000',
            'protein_grams' => 'nullable|integer|min:0|max:1000',
            'carbs_grams' => 'nullable|integer|min:0|max:1500',
            'fat_grams' => 'nullable|integer|min:0|max:1000',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'guidelines' => 'nullable|string',
            'meals' => 'nullable|array',
            'meals.*.meal_type' => 'nullable|string|in:breakfast,morning_snack,lunch,evening_snack,dinner,post_workout',
            'meals.*.recommended_time' => 'nullable|string',
            'meals.*.meal_name' => 'nullable|string|max:255',
            'meals.*.items_description' => 'nullable|string',
            'meals.*.calories' => 'nullable|integer|min:0',
            'meals.*.protein_grams' => 'nullable|integer|min:0',
            'meals.*.carbs_grams' => 'nullable|integer|min:0',
            'meals.*.fat_grams' => 'nullable|integer|min:0',
        ]);

        $isTemplate = $request->boolean('is_template') || empty($validated['member_id']);

        $plan->update([
            'member_id' => $isTemplate ? null : ($validated['member_id'] ?? null),
            'trainer_id' => $validated['trainer_id'] ?? null,
            'title' => $validated['title'],
            'daily_calories' => $validated['daily_calories'] ?? null,
            'protein_grams' => $validated['protein_grams'] ?? null,
            'carbs_grams' => $validated['carbs_grams'] ?? null,
            'fat_grams' => $validated['fat_grams'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'is_template' => $isTemplate,
            'is_general' => $isTemplate ? $request->boolean('is_general') : false,
            'guidelines' => $validated['guidelines'] ?? null,
        ]);

        // Re-sync meals
        DietMeal::where('diet_plan_id', $plan->id)->delete();
        if (! empty($validated['meals']) && is_array($validated['meals'])) {
            $order = 1;
            foreach ($validated['meals'] as $mealData) {
                if (! empty($mealData['meal_name']) || ! empty($mealData['items_description'])) {
                    DietMeal::create([
                        'diet_plan_id' => $plan->id,
                        'meal_type' => $mealData['meal_type'] ?? 'breakfast',
                        'recommended_time' => $mealData['recommended_time'] ?? null,
                        'meal_name' => $mealData['meal_name'] ?? 'Meal',
                        'items_description' => $mealData['items_description'] ?? null,
                        'calories' => $mealData['calories'] ?? null,
                        'protein_grams' => $mealData['protein_grams'] ?? null,
                        'carbs_grams' => $mealData['carbs_grams'] ?? null,
                        'fat_grams' => $mealData['fat_grams'] ?? null,
                        'sort_order' => $order++,
                    ]);
                }
            }
        }

        ActivityLog::log('diet_updated', "Updated diet plan '{$plan->title}'", $plan);

        return back()->with('success', "Diet plan '{$plan->title}' updated successfully!");
    }

    public function deleteDiet(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $plan = DietPlan::where('tenant_id', $tenant->id)->findOrFail($id);

        $title = $plan->title;
        DietMeal::where('diet_plan_id', $plan->id)->delete();
        $plan->delete();

        ActivityLog::log('diet_deleted', "Deleted diet plan '{$title}'");

        return back()->with('success', "Diet plan '{$title}' deleted successfully!");
    }

    public function seedStarterDiets(): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $presets = [
            [
                'title' => 'Fat Loss & Shred (1,600 kcal) - High Protein',
                'daily_calories' => 1600,
                'protein_grams' => 140,
                'carbs_grams' => 150,
                'fat_grams' => 45,
                'is_template' => true,
                'guidelines' => 'Drink at least 3.5 to 4 liters of water daily. Avoid added sugars, sugary beverages, and refined flour. Maintain consistent sleep 7-8 hours.',
                'meals' => [
                    [
                        'meal_type' => 'breakfast',
                        'recommended_time' => '08:00',
                        'meal_name' => 'Oats Bowl & Egg Whites',
                        'items_description' => '40g rolled oats cooked in water/almond milk, 4 boiled egg whites, 1 pinch cinnamon, 5 almonds',
                        'calories' => 350,
                    ],
                    [
                        'meal_type' => 'morning_snack',
                        'recommended_time' => '11:00',
                        'meal_name' => 'Fruit & Green Tea',
                        'items_description' => '1 medium green apple or seasonal papaya (150g) + 1 cup warm green tea',
                        'calories' => 110,
                    ],
                    [
                        'meal_type' => 'lunch',
                        'recommended_time' => '13:30',
                        'meal_name' => 'Grilled Chicken / Soya Bowl',
                        'items_description' => '100g cooked brown rice, 150g grilled chicken breast or air-fried tofu/soya chunks, 1 bowl cucumber tomato salad',
                        'calories' => 520,
                    ],
                    [
                        'meal_type' => 'evening_snack',
                        'recommended_time' => '17:00',
                        'meal_name' => 'Pre-Workout Energizer',
                        'items_description' => '1 scoop whey protein in water or 1 cup black coffee + 1 slice whole wheat toast with 1 tsp peanut butter',
                        'calories' => 200,
                    ],
                    [
                        'meal_type' => 'dinner',
                        'recommended_time' => '20:30',
                        'meal_name' => 'Light Clean Dinner',
                        'items_description' => '1-2 whole wheat phulkas, 1 bowl yellow dal, 100g sautéed broccoli/zucchini or grilled paneer',
                        'calories' => 420,
                    ],
                ],
            ],
            [
                'title' => 'Lean Muscle Mass (2,500 kcal) - Hypertrophy',
                'daily_calories' => 2500,
                'protein_grams' => 180,
                'carbs_grams' => 280,
                'fat_grams' => 70,
                'is_template' => true,
                'guidelines' => 'Eat every 3-3.5 hours. Ensure 5g creatine monohydrate with post-workout meal. Hydrate with minimum 4 liters daily.',
                'meals' => [
                    [
                        'meal_type' => 'breakfast',
                        'recommended_time' => '08:30',
                        'meal_name' => 'Power Breakfast & Shake',
                        'items_description' => '3 whole eggs + 2 egg whites omelette, 2 multigrain bread slices, 1 banana with 1 glass milk',
                        'calories' => 600,
                    ],
                    [
                        'meal_type' => 'morning_snack',
                        'recommended_time' => '11:30',
                        'meal_name' => 'Nuts & Greek Yogurt',
                        'items_description' => '150g Greek yogurt / curd, 20g mixed walnuts and almonds, 1 tsp chia seeds',
                        'calories' => 280,
                    ],
                    [
                        'meal_type' => 'lunch',
                        'recommended_time' => '13:45',
                        'meal_name' => 'High Carb & Protein Lunch Bowl',
                        'items_description' => '200g basmati or brown rice, 180g roasted chicken or paneer, 1 bowl dal tadka, fresh salad',
                        'calories' => 750,
                    ],
                    [
                        'meal_type' => 'post_workout',
                        'recommended_time' => '18:00',
                        'meal_name' => 'Anabolic Window Recovery',
                        'items_description' => '1.5 scoops whey isolate with chilled water, 1 large banana, 2 dates',
                        'calories' => 320,
                    ],
                    [
                        'meal_type' => 'dinner',
                        'recommended_time' => '21:00',
                        'meal_name' => 'Night Recovery Fuel',
                        'items_description' => '3 whole wheat rotis, 150g fish fillet / paneer bhurji, 1 big bowl mixed vegetable sabzi',
                        'calories' => 550,
                    ],
                ],
            ],
            [
                'title' => 'Pure Vegetarian Fitness (2,000 kcal)',
                'daily_calories' => 2000,
                'protein_grams' => 130,
                'carbs_grams' => 230,
                'fat_grams' => 60,
                'is_template' => true,
                'guidelines' => 'Focus on combining legumes with cereals for complete amino acid profiles. Add lemon to meals to boost non-heme iron absorption.',
                'meals' => [
                    [
                        'meal_type' => 'breakfast',
                        'recommended_time' => '08:30',
                        'meal_name' => 'Besan Chilla & Sprouts',
                        'items_description' => '2 paneer-stuffed besan chillas, 1 bowl steamed moong sprouts with lemon & chaat masala, green chutney',
                        'calories' => 450,
                    ],
                    [
                        'meal_type' => 'morning_snack',
                        'recommended_time' => '11:30',
                        'meal_name' => 'Nutty Fruit Mix',
                        'items_description' => '1 apple, 15g soaked almonds, 5 walnuts',
                        'calories' => 220,
                    ],
                    [
                        'meal_type' => 'lunch',
                        'recommended_time' => '13:30',
                        'meal_name' => 'Dal, Paneer & Brown Rice Bowl',
                        'items_description' => '150g brown rice or 2 multigrain rotis, 150g low-fat paneer curry, 1 bowl rajma or chana, crunchy salad',
                        'calories' => 620,
                    ],
                    [
                        'meal_type' => 'evening_snack',
                        'recommended_time' => '17:30',
                        'meal_name' => 'Roasted Chana & Whey Shake',
                        'items_description' => '1 scoop plant/whey protein, 30g roasted roasted chana (Bengal gram)',
                        'calories' => 260,
                    ],
                    [
                        'meal_type' => 'dinner',
                        'recommended_time' => '20:30',
                        'meal_name' => 'Soya / Tofu Curry & Rotis',
                        'items_description' => '2 whole wheat phulkas, 100g nutri soya chunks or tofu in light tomato gravy, cucumber salad',
                        'calories' => 450,
                    ],
                ],
            ],
        ];

        foreach ($presets as $preset) {
            $plan = DietPlan::create([
                'tenant_id' => $tenant->id,
                'member_id' => null,
                'trainer_id' => null,
                'title' => $preset['title'],
                'daily_calories' => $preset['daily_calories'],
                'protein_grams' => $preset['protein_grams'],
                'carbs_grams' => $preset['carbs_grams'],
                'fat_grams' => $preset['fat_grams'],
                'is_template' => true,
                'guidelines' => $preset['guidelines'],
            ]);

            $order = 1;
            foreach ($preset['meals'] as $meal) {
                DietMeal::create([
                    'diet_plan_id' => $plan->id,
                    'meal_type' => $meal['meal_type'],
                    'recommended_time' => $meal['recommended_time'],
                    'meal_name' => $meal['meal_name'],
                    'items_description' => $meal['items_description'],
                    'calories' => $meal['calories'],
                    'sort_order' => $order++,
                ]);
            }
        }

        ActivityLog::log('diet_seeded', 'Seeded starter diet templates');

        return back()->with('success', 'Starter diet templates created successfully! You can now assign them or send them via WhatsApp.');
    }

    public function generateAiDiet(Request $request, AiDietPlannerService $aiDietService): JsonResponse
    {
        $validated = $request->validate([
            'member_id' => 'nullable|exists:members,id',
            'name' => 'nullable|string|max:100',
            'age' => 'nullable|integer|min:10|max:100',
            'gender' => 'nullable|string|in:male,female,other',
            'height' => 'nullable|numeric|min:50|max:260',
            'weight' => 'nullable|numeric|min:20|max:300',
            'goal' => 'nullable|string|in:weight_loss,weight_gain,muscle_gain,fat_loss,maintenance,general_fitness',
            'activity_level' => 'nullable|string|in:sedentary,lightly_active,moderately_active,very_active,extremely_active',
            'diet_preference' => 'nullable|string|in:vegetarian,non_vegetarian,vegan,eggetarian',
            'meals_per_day' => 'nullable|integer|min:3|max:6',
            'workout_time' => 'nullable|string|in:early_morning,morning,afternoon,evening,night',
            'food_preferences' => 'nullable|string|max:500',
            'foods_to_avoid' => 'nullable|string|max:500',
            'allergies' => 'nullable|string|max:500',
            'additional_notes' => 'nullable|string|max:1000',
            'auto_save' => 'nullable|boolean',
        ]);

        if (! empty($validated['member_id'])) {
            $member = Member::find($validated['member_id']);
            if ($member) {
                $validated['name'] = $validated['name'] ?: $member->full_name;
                $validated['gender'] = $validated['gender'] ?: ($member->gender ?: 'male');
                if (empty($validated['age']) && $member->dob) {
                    $validated['age'] = $member->dob->age;
                }
            }
        }

        $planData = $aiDietService->generate($validated);

        if ($request->boolean('auto_save')) {
            try {
                $tenant = TenantContext::getTenant() ?? (auth()->check() ? auth()->user()->tenant : null);
                $createdPlan = DietPlan::create([
                    'tenant_id' => $tenant->id,
                    'member_id' => $validated['member_id'] ?? null,
                    'title' => $planData['plan_title'],
                    'daily_calories' => $planData['daily_totals']['calories'] ?? 2000,
                    'protein_grams' => $planData['daily_totals']['protein_grams'] ?? 100,
                    'carbs_grams' => $planData['daily_totals']['carbs_grams'] ?? 200,
                    'fat_grams' => $planData['daily_totals']['fat_grams'] ?? 50,
                    'is_template' => empty($validated['member_id']),
                    'guidelines' => implode("\n", $planData['guidelines'] ?? [])."\n\n⚠️ Medical Disclaimer:\n".($planData['medical_disclaimer'] ?? ''),
                ]);

                foreach ($planData['meals'] as $meal) {
                    $rawTime = $meal['recommended_time'] ?? null;
                    $formattedTime = null;
                    if (! empty($rawTime)) {
                        try {
                            $formattedTime = Carbon::parse(trim($rawTime))->format('H:i:s');
                        } catch (\Throwable $e) {
                            $formattedTime = '08:00:00';
                        }
                    }

                    DietMeal::create([
                        'diet_plan_id' => $createdPlan->id,
                        'meal_type' => in_array($meal['meal_type'], ['breakfast', 'morning_snack', 'lunch', 'evening_snack', 'dinner', 'post_workout']) ? $meal['meal_type'] : 'breakfast',
                        'recommended_time' => $formattedTime,
                        'meal_name' => $meal['meal_name'],
                        'items_description' => $meal['items_description'].(! empty($meal['alternatives']) ? "\n\n🔄 Alternative Options:\n".$meal['alternatives'] : ''),
                        'calories' => $meal['target_macros']['calories'] ?? null,
                        'sort_order' => $meal['sort_order'] ?? 1,
                    ]);
                }

                ActivityLog::log('diet_ai_generated', "AI generated and saved diet plan '{$createdPlan->title}'", $createdPlan);

                $planData['saved_plan_id'] = $createdPlan->id;
            } catch (\Throwable $e) {
                Log::error('Failed to auto-save AI diet plan: '.$e->getMessage(), ['exception' => $e]);

                return response()->json([
                    'success' => false,
                    'message' => 'Error saving plan: '.$e->getMessage(),
                ], 500);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $planData,
        ]);
    }

    public function crmDashboard(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $allLeads = Lead::with('assignedTo')->get();
        $totalLeads = $allLeads->count();
        $newThisMonth = $allLeads->filter(function ($l) {
            return $l->created_at && $l->created_at->isCurrentMonth();
        })->count();

        $activeConversions = $allLeads->filter(function ($l) {
            return in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED', 'NEGOTIATION']);
        })->count();

        $paidLeads = $allLeads->filter(function ($l) {
            return in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']);
        });

        $monthlyMrr = $paidLeads->sum(function ($l) {
            return $l->estimated_value > 0 ? (float) $l->estimated_value : 0;
        });

        $conversionRate = $totalLeads > 0 ? round(($paidLeads->count() / $totalLeads) * 100, 1) : 0.0;

        // Pipeline 8 Stages
        $pipelineStages = [
            'new_lead' => $allLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['NEW_LEAD', 'NEW']))->count(),
            'contacted' => $allLeads->filter(fn ($l) => strtoupper($l->effective_stage) === 'CONTACTED')->count(),
            'demo_booked' => $allLeads->filter(fn ($l) => strtoupper($l->effective_stage) === 'DEMO_BOOKED')->count(),
            'proposal_sent' => $allLeads->filter(fn ($l) => strtoupper($l->effective_stage) === 'PROPOSAL_SENT')->count(),
            'negotiation' => $allLeads->filter(fn ($l) => strtoupper($l->effective_stage) === 'NEGOTIATION')->count(),
            'trial' => $allLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['TRIAL', 'TRIAL_SCHEDULED']))->count(),
            'paid' => $paidLeads->count(),
            'lost' => $allLeads->filter(fn ($l) => strtoupper($l->effective_stage) === 'LOST')->count(),
        ];

        // 30 Days Trend Data
        $trendDates = [];
        $trendCounts = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $trendDates[] = $date->format('d M');
            $trendCounts[] = $allLeads->filter(function ($l) use ($date) {
                return $l->created_at && $l->created_at->toDateString() === $date->toDateString();
            })->count();
        }

        // Sources Breakdown
        $sources = [
            'website' => ['label' => 'Website Forms', 'color' => '#6366f1'],
            'walk_in' => ['label' => 'Walk-In Inquiry', 'color' => '#10b981'],
            'facebook' => ['label' => 'Meta / Facebook Ads', 'color' => '#3b82f6'],
            'instagram' => ['label' => 'Instagram DM / Ads', 'color' => '#ec4899'],
            'google' => ['label' => 'Google Maps / Search', 'color' => '#f59e0b'],
            'referral' => ['label' => 'Member Referral', 'color' => '#8b5cf6'],
            'other' => ['label' => 'Other / Events', 'color' => '#64748b'],
        ];

        $sourceBreakdown = [];
        foreach ($sources as $key => $info) {
            $count = $allLeads->filter(function ($l) use ($key) {
                $src = strtolower(str_replace([' ', '-'], '_', $l->source ?? 'other'));

                return $src === $key;
            })->count();

            $sourceBreakdown[$key] = [
                'label' => $info['label'],
                'count' => $count,
                'color' => $info['color'],
            ];
        }

        $recentLeads = Lead::with('assignedTo')->latest()->limit(8)->get();
        $demoBookedLeads = Lead::where('tenant_id', $tenant->id)
            ->where(function ($q) {
                $q->whereIn('stage', ['DEMO_BOOKED', 'demo_booked', 'TRIAL', 'trial'])
                    ->orWhereIn('status', ['DEMO_BOOKED', 'demo_booked', 'TRIAL_SCHEDULED', 'trial_scheduled']);
            })
            ->orderBy('name')
            ->get();
        $upcomingTrials = LeadTrial::with('lead', 'assignedTo')->whereDate('trial_date', '>=', today())->orderBy('trial_date')->limit(6)->get();
        $staffMembers = $tenant ? User::where('tenant_id', $tenant->id)->whereNotIn('role', ['member', 'trainer', 'super_admin', 'gym_owner'])->where('status', 'ACTIVE')->orderBy('name')->get() : collect();

        // Target progress calculation for Dashboard Widget
        $currentUser = Auth::user();
        $now = now();
        $thisMonthStart = $now->copy()->startOfMonth();
        $thisMonthEnd = $now->copy()->endOfMonth();

        $myTarget = $currentUser ? $currentUser->currentSalesTarget() : null;
        $myTargetProgress = $myTarget ? $myTarget->calculateProgress() : null;

        // Team targets leaderboard (for Owner & Managers)
        $monthTargets = \App\Models\StaffSalesTarget::where('tenant_id', $tenant->id)
            ->where('start_date', '<=', $thisMonthEnd->toDateString())
            ->where('end_date', '>=', $thisMonthStart->toDateString())
            ->get();

        $teamTargetLeaderboard = [];
        foreach ($staffMembers as $stf) {
            $tObj = $monthTargets->firstWhere('user_id', $stf->id) ?? $stf->currentSalesTarget();
            if ($tObj) {
                $prog = $tObj->calculateProgress();
                $teamTargetLeaderboard[] = array_merge($prog, [
                    'user_id' => $stf->id,
                    'name' => $stf->name,
                    'role' => $stf->role ?? 'Staff',
                    'has_target' => true,
                ]);
            } else {
                $leadRev = (float) \App\Models\Lead::where('tenant_id', $tenant->id)->where('assigned_to_user_id', $stf->id)->whereBetween('updated_at', [$thisMonthStart, $thisMonthEnd])->whereIn('stage', ['PAID', 'CONVERTED'])->sum('estimated_value');
                $payRev = (float) \App\Models\MemberPayment::where('tenant_id', $tenant->id)->where('received_by_user_id', $stf->id)->collected()->whereBetween('payment_date', [$thisMonthStart, $thisMonthEnd])->sum('amount');
                $leadAdm = (int) \App\Models\Lead::where('tenant_id', $tenant->id)->where('assigned_to_user_id', $stf->id)->whereBetween('updated_at', [$thisMonthStart, $thisMonthEnd])->whereIn('stage', ['PAID', 'CONVERTED'])->count();

                $teamTargetLeaderboard[] = [
                    'user_id' => $stf->id,
                    'name' => $stf->name,
                    'role' => $stf->role ?? 'Staff',
                    'has_target' => false,
                    'target_revenue' => 0,
                    'achieved_revenue' => $payRev,
                    'remaining_revenue' => 0,
                    'revenue_pct' => 0,
                    'target_admissions' => 0,
                    'achieved_admissions' => $leadAdm,
                    'remaining_admissions' => 0,
                    'days_left' => max(0, (int) now()->diffInDays($thisMonthEnd, false) + 1),
                ];
            }
        }

        $membershipPlans = $tenant ? MembershipPlan::where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('price', 'desc')->get() : collect();

        return view('app.crm.dashboard', compact(
            'totalLeads',
            'newThisMonth',
            'activeConversions',
            'monthlyMrr',
            'conversionRate',
            'pipelineStages',
            'trendDates',
            'trendCounts',
            'sourceBreakdown',
            'recentLeads',
            'demoBookedLeads',
            'upcomingTrials',
            'staffMembers',
            'tenant',
            'currentUser',
            'membershipPlans',
            'myTargetProgress',
            'teamTargetLeaderboard'
        ));
    }

    public function leads(Request $request)
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $query = Lead::with('assignedTo');

        // Search Filter
        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('remarks', 'like', "%{$s}%")
                    ->orWhere('notes', 'like', "%{$s}%");
            });
        }

        // Stage Filter
        if ($request->filled('stage') && $request->stage !== 'all') {
            $st = strtoupper($request->stage);
            if ($st === 'NEW_LEAD' || $st === 'NEW') {
                $query->whereIn('stage', ['NEW_LEAD', 'NEW', 'new_lead', 'new'])->orWhereIn('status', ['NEW', 'new']);
            } else {
                $query->where('stage', $request->stage)->orWhere('status', $request->stage);
            }
        }

        // Source Filter
        if ($request->filled('source') && $request->source !== 'all') {
            $query->where('source', $request->source);
        }

        // Staff Filter
        if ($request->filled('staff_id') && $request->staff_id !== 'all') {
            $query->where('assigned_to_user_id', $request->staff_id);
        }

        // Remarks Filter
        if ($request->filled('remarks_filter') && $request->remarks_filter !== 'all') {
            if ($request->remarks_filter === 'with_remarks') {
                $query->whereNotNull('remarks')->where('remarks', '!=', '');
            } elseif ($request->remarks_filter === 'no_remarks') {
                $query->where(function ($q) {
                    $q->whereNull('remarks')->orWhere('remarks', '');
                });
            }
        }

        // CSV Export check
        if ($request->has('export') && $request->export === 'csv') {
            $exportLeads = (clone $query)->latest()->get();
            $csvFileName = 'crm_leads_'.date('Y_m_d_His').'.csv';

            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename=\"{$csvFileName}\"",
            ];

            $callback = function () use ($exportLeads) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['ID', 'Name', 'Phone', 'Email', 'Stage', 'Source', 'Assigned To', 'Remarks', 'Next Action', 'Estimated MRR', 'Created At']);

                foreach ($exportLeads as $lead) {
                    fputcsv($handle, [
                        $lead->id,
                        $lead->name,
                        $lead->phone,
                        $lead->email ?? '',
                        $lead->formatted_stage,
                        ucwords(str_replace('_', ' ', $lead->source ?? 'walk_in')),
                        $lead->assignedTo?->name ?? 'Unassigned',
                        $lead->remarks ?? '',
                        $lead->next_action ?? '',
                        $lead->estimated_value ?? 0,
                        $lead->created_at ? $lead->created_at->format('d M Y') : '',
                    ]);
                }
                fclose($handle);
            };

            return response()->stream($callback, 200, $headers);
        }

        $leads = $query->with(['assignedTo', 'membershipPlan', 'convertedMember'])->latest()->paginate(20)->withQueryString();
        $totalLeadsCount = Lead::where('tenant_id', $tenant->id)->count();
        $staffMembers = $tenant ? User::where('tenant_id', $tenant->id)->whereNotIn('role', ['member', 'trainer', 'super_admin', 'gym_owner'])->where('status', 'ACTIVE')->orderBy('name')->get() : collect();
        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $membershipPlans = MembershipPlan::where('tenant_id', $tenant->id)->where('is_active', true)->get();

        return view('app.crm.leads', compact('leads', 'totalLeadsCount', 'staffMembers', 'branches', 'tenant', 'membershipPlans'));
    }

    public function createLead(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()?->tenant ?? (session('active_tenant_id') ? Tenant::find(session('active_tenant_id')) : null) ?? Tenant::first();
        $staffMembers = $tenant ? User::where('tenant_id', $tenant->id)->whereNotIn('role', ['member', 'trainer', 'super_admin', 'gym_owner'])->where('status', 'ACTIVE')->orderBy('name')->get() : collect();
        $branches = $tenant ? Branch::where('tenant_id', $tenant->id)->get() : collect();
        $membershipPlans = $tenant ? MembershipPlan::where('tenant_id', $tenant->id)->where('is_active', true)->get() : collect();

        return view('app.crm.create_lead', compact('tenant', 'staffMembers', 'branches', 'membershipPlans'));
    }

    public function editLead(Request $request, $id): View
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()?->tenant ?? (session('active_tenant_id') ? Tenant::find(session('active_tenant_id')) : null) ?? Tenant::first();
        $lead = Lead::when($tenant, fn ($q) => $q->where('tenant_id', $tenant->id))->findOrFail($id);
        $staffMembers = $tenant ? User::where('tenant_id', $tenant->id)->whereNotIn('role', ['member', 'trainer', 'super_admin', 'gym_owner'])->where('status', 'ACTIVE')->orderBy('name')->get() : collect();
        $branches = $tenant ? Branch::where('tenant_id', $tenant->id)->get() : collect();
        $membershipPlans = $tenant ? MembershipPlan::where('tenant_id', $tenant->id)->where('is_active', true)->get() : collect();

        return view('app.crm.edit_lead', compact('tenant', 'lead', 'staffMembers', 'branches', 'membershipPlans'));
    }

    public function storeLead(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()?->tenant ?? (session('active_tenant_id') ? Tenant::find(session('active_tenant_id')) : null) ?? Tenant::first();

        $validated = $request->validate([
            'first_name' => 'nullable|string|max:120',
            'last_name' => 'nullable|string|max:120',
            'name' => 'nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'alternate_phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'gender' => 'nullable|string|max:20',
            'instagram_handle' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'member_count' => 'nullable|integer|min:1',
            'membership_plan_id' => 'nullable|exists:membership_plans,id',
            'source' => 'nullable|string|max:50',
            'stage' => 'nullable|string|max:50',
            'assigned_to_user_id' => 'nullable|exists:users,id',
            'branch_id' => 'nullable|exists:branches,id',
            'follow_up_date' => 'nullable|date',
            'remarks' => 'nullable|string|max:255',
            'next_action' => 'nullable|string|max:255',
            'estimated_value' => 'nullable|numeric|min:0',
            'trial_date' => 'nullable|date',
            'trial_time' => 'nullable|string|max:50',
            'trial_status' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
        ]);

        $fullName = trim(($validated['first_name'] ?? '') . ' ' . ($validated['last_name'] ?? ''));
        if (empty($fullName)) {
            $fullName = $validated['name'] ?? ($validated['first_name'] ?? 'New Lead');
        }

        $stage = $validated['stage'] ?? 'NEW_LEAD';
        $source = $validated['source'] ?? 'walk_in';

        $status = match (strtoupper(str_replace(' ', '_', $stage))) {
            'PAID', 'CONVERTED' => 'CONVERTED',
            'LOST' => 'LOST',
            'CONTACTED' => 'CONTACTED',
            'TRIAL', 'TRIAL_SCHEDULED' => 'TRIAL_SCHEDULED',
            'DEMO_BOOKED' => 'DEMO_BOOKED',
            'PROPOSAL_SENT' => 'PROPOSAL_SENT',
            'NEGOTIATION' => 'NEGOTIATION',
            default => 'NEW',
        };

        $branches = $tenant ? Branch::where('tenant_id', $tenant->id)->get() : collect();
        $branchId = $validated['branch_id'] ?? null;
        if (empty($branchId) && $branches->count() === 1) {
            $branchId = $branches->first()->id;
        }

        $assignedToUserId = $validated['assigned_to_user_id'] ?? null;
        $currentUser = Auth::user();
        if (empty($assignedToUserId) && $currentUser && !$currentUser->isGymOwner() && !$currentUser->isSuperAdmin() && $currentUser->isStaff()) {
            $assignedToUserId = $currentUser->id;
        }

        $lead = Lead::create([
            'tenant_id' => $tenant?->id,
            'branch_id' => $branchId,
            'membership_plan_id' => $validated['membership_plan_id'] ?? null,
            'name' => $fullName,
            'phone' => $validated['phone'] ?? '',
            'alternate_phone' => $validated['alternate_phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'instagram_handle' => $validated['instagram_handle'] ?? null,
            'city' => $validated['city'] ?? null,
            'member_count' => $validated['member_count'] ?? 1,
            'source' => $source,
            'status' => $status,
            'stage' => $stage,
            'assigned_to_user_id' => $assignedToUserId,
            'follow_up_date' => $validated['follow_up_date'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
            'next_action' => $validated['next_action'] ?? null,
            'estimated_value' => $validated['estimated_value'] ?? 0,
            'trial_date' => $validated['trial_date'] ?? null,
            'trial_time' => $validated['trial_time'] ?? null,
            'trial_status' => $validated['trial_status'] ?? 'upcoming',
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityLog::log('lead_created', "Created CRM lead {$lead->name}".($lead->phone ? " ({$lead->phone})" : ''));

        return redirect()->route('app.leads.index')->with('success', "Lead {$lead->name} added successfully to pipeline!");
    }

    public function updateLead(Request $request, $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()?->tenant ?? (session('active_tenant_id') ? Tenant::find(session('active_tenant_id')) : null) ?? Tenant::first();
        $lead = Lead::when($tenant, fn ($q) => $q->where('tenant_id', $tenant->id))->findOrFail($id);

        $validated = $request->validate([
            'first_name' => 'nullable|string|max:120',
            'last_name' => 'nullable|string|max:120',
            'name' => 'nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'alternate_phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'gender' => 'nullable|string|max:20',
            'instagram_handle' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'member_count' => 'nullable|integer|min:1',
            'membership_plan_id' => 'nullable|exists:membership_plans,id',
            'source' => 'nullable|string|max:50',
            'stage' => 'nullable|string|max:50',
            'assigned_to_user_id' => 'nullable|exists:users,id',
            'branch_id' => 'nullable|exists:branches,id',
            'follow_up_date' => 'nullable|date',
            'remarks' => 'nullable|string|max:255',
            'next_action' => 'nullable|string|max:255',
            'estimated_value' => 'nullable|numeric|min:0',
            'trial_date' => 'nullable|date',
            'trial_time' => 'nullable|string|max:50',
            'trial_status' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
        ]);

        $fullName = trim(($validated['first_name'] ?? '') . ' ' . ($validated['last_name'] ?? ''));
        if (empty($fullName)) {
            $fullName = $validated['name'] ?? ($validated['first_name'] ?? $lead->name);
        }

        $stage = $validated['stage'] ?? $lead->stage;
        $source = $validated['source'] ?? $lead->source;

        $status = match (strtoupper(str_replace(' ', '_', $stage))) {
            'PAID', 'CONVERTED' => 'CONVERTED',
            'LOST' => 'LOST',
            'CONTACTED' => 'CONTACTED',
            'TRIAL', 'TRIAL_SCHEDULED' => 'TRIAL_SCHEDULED',
            'DEMO_BOOKED' => 'DEMO_BOOKED',
            'PROPOSAL_SENT' => 'PROPOSAL_SENT',
            'NEGOTIATION' => 'NEGOTIATION',
            default => 'NEW',
        };

        $branches = $tenant ? Branch::where('tenant_id', $tenant->id)->get() : collect();
        $branchId = $validated['branch_id'] ?? null;
        if (empty($branchId) && $branches->count() === 1) {
            $branchId = $branches->first()->id;
        }

        $lead->update([
            'name' => $fullName,
            'phone' => $validated['phone'] ?? '',
            'alternate_phone' => $validated['alternate_phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'instagram_handle' => $validated['instagram_handle'] ?? null,
            'city' => $validated['city'] ?? null,
            'member_count' => $validated['member_count'] ?? 1,
            'branch_id' => $branchId,
            'membership_plan_id' => array_key_exists('membership_plan_id', $validated) ? $validated['membership_plan_id'] : $lead->membership_plan_id,
            'source' => $source,
            'status' => $status,
            'stage' => $stage,
            'assigned_to_user_id' => $validated['assigned_to_user_id'] ?? null,
            'follow_up_date' => $validated['follow_up_date'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
            'next_action' => $validated['next_action'] ?? null,
            'estimated_value' => $validated['estimated_value'] ?? 0,
            'trial_date' => $validated['trial_date'] ?? null,
            'trial_time' => $validated['trial_time'] ?? null,
            'trial_status' => $validated['trial_status'] ?? $lead->trial_status ?? 'upcoming',
            'notes' => $validated['notes'] ?? null,
        ]);

        if (in_array(strtoupper(str_replace(' ', '_', $stage)), ['PAID', 'CONVERTED'])) {
            $this->convertLeadToMember($lead, (float) ($validated['estimated_value'] ?? $lead->estimated_value ?? 0));
        }

        ActivityLog::log('lead_updated', "Updated CRM lead {$lead->name}");

        return redirect()->route('app.leads.index')->with('success', "Lead {$lead->name} updated successfully.");
    }

    public function updateLeadStage(Request $request, $id): JsonResponse|RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()?->tenant ?? (session('active_tenant_id') ? Tenant::find(session('active_tenant_id')) : null) ?? Tenant::first();
        $lead = Lead::when($tenant, fn ($q) => $q->where('tenant_id', $tenant->id))->findOrFail($id);
        $stage = $request->input('stage', 'NEW_LEAD');

        $status = match (strtoupper(str_replace(' ', '_', $stage))) {
            'PAID', 'CONVERTED' => 'CONVERTED',
            'LOST' => 'LOST',
            'CONTACTED' => 'CONTACTED',
            'TRIAL', 'TRIAL_SCHEDULED' => 'TRIAL_SCHEDULED',
            'DEMO_BOOKED' => 'DEMO_BOOKED',
            'PROPOSAL_SENT' => 'PROPOSAL_SENT',
            'NEGOTIATION' => 'NEGOTIATION',
            default => 'NEW',
        };

        $updateData = [
            'stage' => $stage,
            'status' => $status,
        ];

        if (in_array(strtoupper(str_replace(' ', '_', $stage)), ['PAID', 'CONVERTED']) && $lead->trial_status === 'upcoming') {
            $updateData['trial_status'] = 'completed';
        }

        if ($request->has('paid_amount') || $request->has('estimated_value')) {
            $paidAmount = $request->input('paid_amount', $request->input('estimated_value'));
            if ($paidAmount !== null && is_numeric($paidAmount)) {
                $updateData['estimated_value'] = (float) $paidAmount;
            }
        }

        $lead->update($updateData);

        if (in_array(strtoupper(str_replace(' ', '_', $stage)), ['PAID', 'CONVERTED'])) {
            $conversionAmount = isset($updateData['estimated_value']) ? (float) $updateData['estimated_value'] : (float) ($lead->estimated_value ?? 0);
            $this->convertLeadToMember($lead, $conversionAmount);
        }

        ActivityLog::log('lead_stage_changed', "Moved lead {$lead->name} to {$stage}".(isset($updateData['estimated_value']) ? " with conversion value {$updateData['estimated_value']}" : ''));

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'stage' => $lead->formatted_stage,
                'status' => $lead->status,
                'estimated_value' => $lead->estimated_value,
            ]);
        }

        return back()->with('success', "Lead stage updated to {$lead->formatted_stage}".(isset($updateData['estimated_value']) && $updateData['estimated_value'] > 0 ? " (Paid: {$updateData['estimated_value']})" : '').'.');
    }

    protected function syncMatchingLeadsToPaidForMember(Member $member, ?float $paidAmount = null): ?Lead
    {
        $rawPhone = trim((string) ($member->phone ?? ''));
        $digits = preg_replace('/\D+/', '', $rawPhone);
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;
        $email = trim((string) ($member->email ?? ''));

        if ($last10 === '' && $email === '') {
            return null;
        }

        $matchingLeads = Lead::where('tenant_id', $member->tenant_id)
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereNotIn('status', ['CONVERTED']);
            })
            ->whereRaw("UPPER(COALESCE(stage, '')) NOT IN ('PAID', 'CONVERTED')")
            ->where(function ($q) use ($rawPhone, $last10, $email) {
                $hasCondition = false;
                if ($rawPhone !== '') {
                    $q->where('phone', $rawPhone);
                    $hasCondition = true;
                }
                if ($last10 !== '') {
                    $method = $hasCondition ? 'orWhere' : 'where';
                    $q->{$method}('phone', 'like', '%' . $last10);
                    $hasCondition = true;
                }
                if ($email !== '') {
                    $method = $hasCondition ? 'orWhere' : 'where';
                    $q->{$method}('email', $email);
                }
            })
            ->get();

        if ($matchingLeads->isEmpty()) {
            return null;
        }

        $firstMatched = null;
        foreach ($matchingLeads as $lead) {
            if (! $firstMatched) {
                $firstMatched = $lead;
            }
            $update = [
                'status' => 'CONVERTED',
                'stage' => 'PAID',
                'converted_member_id' => $member->id,
                'notes' => trim(($lead->notes ? $lead->notes . ' | ' : '') . "Auto-marked Paid from Member: {$member->full_name} ({$member->member_code})"),
            ];
            if ($lead->trial_status === 'upcoming') {
                $update['trial_status'] = 'completed';
            }
            if ($paidAmount !== null && $paidAmount > 0 && (float) ($lead->estimated_value ?? 0) <= 0) {
                $update['estimated_value'] = $paidAmount;
            }
            $lead->update($update);
        }

        if (! $member->lead_id && $firstMatched) {
            $member->update(['lead_id' => $firstMatched->id]);
        }

        return $firstMatched;
    }

    protected function convertLeadToMember(Lead $lead, ?float $paidAmount = null): ?Member
    {
        $tenant = $lead->tenant ?? TenantContext::getTenant() ?? auth()->user()?->tenant;
        if (! $tenant) {
            return null;
        }

        $branchId = $lead->branch_id ?? session('active_branch_id') ?? TenantContext::getBranchId() ?? $tenant->branches()->first()?->id;

        $leadPhone = trim((string) ($lead->phone ?? ''));
        $leadDigits = preg_replace('/\D+/', '', $leadPhone);
        $leadLast10 = strlen($leadDigits) >= 10 ? substr($leadDigits, -10) : $leadDigits;
        $leadEmail = trim((string) ($lead->email ?? ''));

        $member = null;
        if ($leadPhone !== '' || $leadLast10 !== '' || $leadEmail !== '') {
            $member = Member::withoutGlobalScope(BranchScope::class)
                ->where('tenant_id', $tenant->id)
                ->where(function ($q) use ($leadPhone, $leadLast10, $leadEmail) {
                    $hasCondition = false;
                    if ($leadPhone !== '') {
                        $q->where('phone', $leadPhone);
                        $hasCondition = true;
                    }
                    if ($leadLast10 !== '') {
                        $method = $hasCondition ? 'orWhere' : 'where';
                        $q->{$method}('phone', 'like', '%' . $leadLast10);
                        $hasCondition = true;
                    }
                    if ($leadEmail !== '') {
                        $method = $hasCondition ? 'orWhere' : 'where';
                        $q->{$method}('email', $leadEmail);
                    }
                })
                ->first();
        }

        $wasExistingMember = $member !== null;
        $nameParts = explode(' ', trim($lead->name), 2);
        $firstName = ! empty($nameParts[0]) ? $nameParts[0] : 'Lead';
        $lastName = ! empty($nameParts[1]) ? $nameParts[1] : $firstName;

        if (! $member) {
            $member = Member::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branchId,
                'member_code' => $tenant->generateNextMemberCode(),
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => $lead->phone ?: '0000000000',
                'email' => $lead->email,
                'join_date' => now()->toDateString(),
                'status' => 'ACTIVE',
                'notes' => null,
                'lead_id' => $lead->id,
                'qr_code_token' => Str::random(32),
            ]);
        } else {
            $member->update([
                'status' => 'ACTIVE',
                'lead_id' => $member->lead_id ?: $lead->id,
            ]);
        }

        if (! $lead->converted_member_id) {
            $lead->update(['converted_member_id' => $member->id]);
        }

        $amount = $paidAmount ?? (float) ($lead->estimated_value ?? 0);
        if ($amount > 0) {
            $activeMembership = $member->activeMembership;

            // If the member already has an active membership with payment(s) recorded,
            // do NOT double-charge or create a duplicate payment when marking the CRM lead Paid.
            $alreadyPaidInMembers = $wasExistingMember
                && $activeMembership
                && (
                    (float) $activeMembership->paid_amount > 0
                    || MemberPayment::withoutGlobalScope(BranchScope::class)
                        ->where('tenant_id', $tenant->id)
                        ->where('membership_id', $activeMembership->id)
                        ->exists()
                );

            if ($alreadyPaidInMembers) {
                if ((float) ($lead->estimated_value ?? 0) <= 0) {
                    $lead->update(['estimated_value' => (float) $activeMembership->paid_amount]);
                }

                return $member;
            }

            $leadPlan = $lead->membership_plan_id ? MembershipPlan::where('tenant_id', $tenant->id)->find($lead->membership_plan_id) : null;
            $defaultPlan = $leadPlan ?? MembershipPlan::where('tenant_id', $tenant->id)->first() ?? MembershipPlan::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branchId,
                'name' => 'General Membership',
                'price' => $amount > 0 ? $amount : 1000,
                'duration_type' => 'months',
                'duration_value' => 1,
                'is_active' => true,
            ]);
            $durationDays = match ($defaultPlan?->duration_type) {
                'days' => (int) ($defaultPlan->duration_value ?: 30),
                'months' => (int) ($defaultPlan->duration_value ?: 1) * 30,
                'years' => (int) ($defaultPlan->duration_value ?: 1) * 365,
                default => 30,
            };

            if (! $activeMembership) {
                $activeMembership = Membership::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branchId,
                    'member_id' => $member->id,
                    'membership_plan_id' => $defaultPlan?->id,
                    'start_date' => now()->toDateString(),
                    'end_date' => now()->addDays($durationDays)->toDateString(),
                    'price' => $amount,
                    'discount' => 0,
                    'tax' => 0,
                    'final_amount' => $amount,
                    'paid_amount' => $amount,
                    'status' => 'ACTIVE',
                    'notes' => null,
                ]);
            } else {
                $activeMembership->increment('paid_amount', $amount);
                if ($activeMembership->paid_amount > $activeMembership->final_amount) {
                    $activeMembership->update(['final_amount' => $activeMembership->paid_amount]);
                }
            }

            $recentPayment = MemberPayment::withoutGlobalScope(BranchScope::class)
                ->where('tenant_id', $tenant->id)
                ->where('member_id', $member->id)
                ->where('amount', $amount)
                ->where('created_at', '>=', now()->subMinutes(5))
                ->first();

            if (! $recentPayment) {
                $invoiceNumber = MemberPayment::generateInvoiceNumber((int) $tenant->id);

                MemberPayment::create([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branchId,
                    'member_id' => $member->id,
                    'membership_id' => $activeMembership?->id,
                    'invoice_number' => $invoiceNumber,
                    'amount' => $amount,
                    'payment_method' => 'cash',
                    'payment_date' => now()->toDateString(),
                    'received_by_user_id' => auth()->id(),
                    'notes' => null,
                ]);
            }
        }

        return $member;
    }

    public function deleteLead($id): RedirectResponse
    {
        $lead = Lead::findOrFail($id);
        $name = $lead->name;
        $lead->delete();

        ActivityLog::log('lead_deleted', "Deleted CRM lead {$name}");

        return back()->with('success', "Lead {$name} deleted successfully.");
    }

    public function crmTrials(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $month = (int) $request->input('month', date('n'));
        $year = (int) $request->input('year', date('Y'));

        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $trials = LeadTrial::with('lead', 'assignedTo')
            ->whereBetween('trial_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->get();

        $todayTrialsCount = LeadTrial::whereDate('trial_date', today())->count();
        $upcomingTrialsCount = LeadTrial::whereDate('trial_date', '>=', today())->where('status', 'upcoming')->count();
        $completedThisMonth = LeadTrial::whereMonth('trial_date', $month)->whereYear('trial_date', $year)->where('status', 'completed')->count();
        $cancelledThisMonth = LeadTrial::whereMonth('trial_date', $month)->whereYear('trial_date', $year)->where('status', 'cancelled')->count();

        $upcomingList = LeadTrial::with('lead', 'assignedTo')
            ->whereDate('trial_date', '>=', today())
            ->orderBy('trial_date')
            ->orderBy('trial_time')
            ->get();

        $leadsList = Lead::where('tenant_id', $tenant->id)
            ->where(function ($q) {
                $q->whereIn('stage', ['DEMO_BOOKED', 'demo_booked', 'TRIAL', 'trial'])
                    ->orWhereIn('status', ['DEMO_BOOKED', 'demo_booked', 'TRIAL_SCHEDULED', 'trial_scheduled']);
            })
            ->orderBy('name')
            ->get();
        $staffMembers = $tenant ? User::where('tenant_id', $tenant->id)->whereNotIn('role', ['member', 'trainer', 'super_admin', 'gym_owner'])->where('status', 'ACTIVE')->orderBy('name')->get() : collect();

        return view('app.crm.trials', compact(
            'trials',
            'month',
            'year',
            'startDate',
            'endDate',
            'todayTrialsCount',
            'upcomingTrialsCount',
            'completedThisMonth',
            'cancelledThisMonth',
            'upcomingList',
            'leadsList',
            'staffMembers',
            'tenant'
        ));
    }

    public function storeTrial(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'lead_id' => 'required|exists:leads,id',
            'trial_date' => 'required|date',
            'trial_time' => 'nullable|string|max:50',
            'assigned_to_user_id' => 'nullable|exists:users,id',
            'notes' => 'nullable|string',
        ]);

        $trial = LeadTrial::create([
            'lead_id' => $validated['lead_id'],
            'trial_date' => $validated['trial_date'],
            'trial_time' => $validated['trial_time'] ?? '10:00 AM',
            'assigned_to_user_id' => $validated['assigned_to_user_id'] ?? null,
            'status' => 'upcoming',
            'notes' => $validated['notes'] ?? null,
        ]);

        // Update lead stage to TRIAL
        $lead = Lead::find($validated['lead_id']);
        if ($lead) {
            $lead->update([
                'stage' => 'TRIAL',
                'trial_date' => $validated['trial_date'],
                'trial_time' => $validated['trial_time'] ?? '10:00 AM',
                'trial_status' => 'upcoming',
            ]);
        }

        ActivityLog::log('trial_booked', "Booked demo/trial for lead {$lead?->name} on {$trial->trial_date->format('d M Y')}");

        return back()->with('success', 'Trial & demo booked successfully on calendar!');
    }

    public function updateTrialStatus(Request $request, $id): RedirectResponse
    {
        $trial = LeadTrial::findOrFail($id);
        $status = $request->input('status', 'completed');

        $trial->update(['status' => $status]);

        if ($trial->lead) {
            $leadUpdates = ['trial_status' => $status];
            if ($status === 'completed') {
                $leadUpdates['stage'] = 'PAID';
                $leadUpdates['status'] = 'CONVERTED';
            } elseif ($status === 'cancelled') {
                $leadUpdates['stage'] = 'LOST';
                $leadUpdates['status'] = 'LOST';
            }
            $trial->lead->update($leadUpdates);
        }

        ActivityLog::log('trial_status_updated', "Updated trial status to {$status}");

        return back()->with('success', "Trial marked as {$status}.");
    }

    public function deleteTrial($id): RedirectResponse
    {
        $trial = LeadTrial::findOrFail($id);
        $trial->delete();

        return back()->with('success', 'Trial removed successfully.');
    }

    public function crmEnquiries(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()->tenant;
        $query = Lead::where('tenant_id', $tenant->id)
            ->with(['assignedTo', 'membershipPlan'])
            ->whereIn('source', ['website', 'walk_in', 'facebook', 'instagram', 'google', 'whatsapp', 'phone', 'referral', 'other']);

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('remarks', 'like', "%{$s}%")
                    ->orWhere('notes', 'like', "%{$s}%");
            });
        }

        if ($request->filled('source') && $request->source !== 'all') {
            $query->where('source', $request->source);
        }

        if ($request->filled('stage') && $request->stage !== 'all') {
            $stageFilter = strtoupper($request->stage);
            if ($stageFilter === 'NEW_LEAD') {
                $query->where(function ($q) {
                    $q->whereIn('stage', ['NEW_LEAD', 'NEW', 'new_lead', 'new'])
                        ->orWhereNull('stage');
                });
            } elseif ($stageFilter === 'PAID') {
                $query->whereIn('stage', ['PAID', 'CONVERTED', 'paid', 'converted']);
            } else {
                $query->where('stage', $stageFilter);
            }
        }

        $statsBase = Lead::where('tenant_id', $tenant->id)
            ->whereIn('source', ['website', 'walk_in', 'facebook', 'instagram', 'google', 'whatsapp', 'phone', 'referral', 'other']);

        $enquiryStats = [
            'total' => (clone $statsBase)->count(),
            'new' => (clone $statsBase)->where(function ($q) {
                $q->whereIn('stage', ['NEW_LEAD', 'NEW', 'new_lead', 'new'])->orWhereNull('stage');
            })->count(),
            'today' => (clone $statsBase)->whereDate('created_at', now()->toDateString())->count(),
            'converted' => (clone $statsBase)->whereIn('stage', ['PAID', 'CONVERTED', 'paid', 'converted'])->count(),
        ];

        $enquiries = $query->latest()->paginate(15)->withQueryString();
        $staffMembers = $tenant ? User::where('tenant_id', $tenant->id)->whereNotIn('role', ['member', 'trainer', 'super_admin', 'gym_owner'])->where('status', 'ACTIVE')->orderBy('name')->get() : collect();
        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $membershipPlans = $tenant ? MembershipPlan::where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('price', 'desc')->get() : collect();

        return view('app.crm.subpages', [
            'section' => 'enquiries',
            'title' => 'Enquiries & Walk-Ins',
            'subtitle' => 'Track walk-ins, calls, website forms, and social media leads',
            'enquiries' => $enquiries,
            'enquiryStats' => $enquiryStats,
            'staffMembers' => $staffMembers,
            'branches' => $branches,
            'membershipPlans' => $membershipPlans,
            'tenant' => $tenant,
        ]);
    }

    public function storeEnquiry(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()?->tenant ?? (session('active_tenant_id') ? Tenant::find(session('active_tenant_id')) : null) ?? Tenant::first();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'source' => 'nullable|string|max:50',
            'stage' => 'nullable|string|max:50',
            'branch_id' => 'nullable|exists:branches,id',
            'assigned_to_user_id' => 'nullable|exists:users,id',
            'membership_plan_id' => 'nullable|exists:membership_plans,id',
            'follow_up_date' => 'nullable|date',
            'estimated_value' => 'nullable|numeric|min:0',
            'remarks' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $stage = $validated['stage'] ?? 'NEW_LEAD';
        $source = $validated['source'] ?? 'walk_in';

        $status = match (strtoupper(str_replace(' ', '_', $stage))) {
            'PAID', 'CONVERTED' => 'CONVERTED',
            'LOST' => 'LOST',
            'CONTACTED' => 'CONTACTED',
            'TRIAL', 'TRIAL_SCHEDULED' => 'TRIAL_SCHEDULED',
            'DEMO_BOOKED' => 'DEMO_BOOKED',
            'PROPOSAL_SENT' => 'PROPOSAL_SENT',
            'NEGOTIATION' => 'NEGOTIATION',
            default => 'NEW',
        };

        $assignedToUserId = $validated['assigned_to_user_id'] ?? null;
        $currentUser = Auth::user();
        if (empty($assignedToUserId) && $currentUser && !$currentUser->isGymOwner() && !$currentUser->isSuperAdmin() && $currentUser->isStaff()) {
            $assignedToUserId = $currentUser->id;
        }

        $planId = $validated['membership_plan_id'] ?? null;
        $estValue = $validated['estimated_value'] ?? null;
        if ((empty($estValue) || (float) $estValue == 0) && $planId) {
            $plan = MembershipPlan::find($planId);
            $estValue = $plan?->price ?? 0;
        }

        $branches = $tenant ? Branch::where('tenant_id', $tenant->id)->get() : collect();
        $branchId = $validated['branch_id'] ?? null;
        if (empty($branchId)) {
            $branchId = $currentUser?->branch_id ?? $branches->first()?->id;
        }

        $lead = Lead::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branchId,
            'membership_plan_id' => $planId,
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? '',
            'email' => $validated['email'] ?? null,
            'source' => $source,
            'status' => $status,
            'stage' => $stage,
            'assigned_to_user_id' => $assignedToUserId,
            'follow_up_date' => $validated['follow_up_date'] ?? null,
            'remarks' => $validated['remarks'] ?? ($validated['notes'] ?? null),
            'notes' => $validated['notes'] ?? ($validated['remarks'] ?? null),
            'estimated_value' => $estValue ?? 0,
        ]);

        ActivityLog::log('enquiry_created', "Recorded direct enquiry/walk-in for {$lead->name}".($planId ? " (Pitched: {$lead->membershipPlan?->name})" : ''));

        return back()->with('success', "Enquiry for {$lead->name} recorded successfully!");
    }

    public function crmConversions(Request $request): View
    {
        $paidLeads = Lead::whereIn('stage', ['PAID', 'CONVERTED', 'paid', 'converted'])
            ->orWhereIn('status', ['CONVERTED', 'PAID', 'converted', 'paid'])
            ->latest()
            ->paginate(15);

        $totalRevenue = $paidLeads->sum('estimated_value');

        return view('app.crm.subpages', [
            'section' => 'conversions',
            'title' => 'Conversions & Won Leads',
            'subtitle' => 'Track successful member acquisitions and monthly recurring revenue generated',
            'paidLeads' => $paidLeads,
            'totalRevenue' => $totalRevenue,
        ]);
    }

    public function crmReports(Request $request): View|StreamedResponse|RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()?->tenant ?? (session('active_tenant_id') ? Tenant::find(session('active_tenant_id')) : null) ?? Tenant::first();

        if (! $tenant) {
            return redirect()->route('app.dashboard')->with('error', 'No active gym tenant found.');
        }

        $currency = $tenant->currency_symbol ?? '₹';

        $startDateInput = $request->input('start_date', now()->startOfMonth()->format('Y-m-d'));
        $endDateInput = $request->input('end_date', now()->format('Y-m-d'));
        $employeeId = $request->input('employee_id');
        $branchId = $request->input('branch_id');

        try {
            $startDate = Carbon::parse($startDateInput)->startOfDay();
        } catch (\Exception $e) {
            $startDate = now()->startOfMonth()->startOfDay();
            $startDateInput = $startDate->format('Y-m-d');
        }

        try {
            $endDate = Carbon::parse($endDateInput)->endOfDay();
        } catch (\Exception $e) {
            $endDate = now()->endOfDay();
            $endDateInput = $endDate->format('Y-m-d');
        }

        // Base query for leads within tenant
        $query = Lead::where('tenant_id', $tenant->id);

        if ($request->filled('start_date') || $request->filled('end_date')) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        if ($employeeId && $employeeId !== 'all') {
            $query->where('assigned_to_user_id', $employeeId);
        }

        if ($branchId && $branchId !== 'all') {
            $query->where('branch_id', $branchId);
        }

        // CSV Export if requested
        if ($request->input('export') === 'csv') {
            $exportLeads = $query->with(['assignedTo', 'branch'])->get();
            $csvFileName = 'crm_reports_'.now()->format('Y_m_d_His').'.csv';

            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename=\"{$csvFileName}\"",
            ];

            $callback = function () use ($exportLeads) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['ID', 'Name', 'Phone', 'Email', 'Stage', 'Conversion Value', 'Source', 'Assigned To', 'Branch', 'Created At']);

                foreach ($exportLeads as $lead) {
                    fputcsv($handle, [
                        $lead->id,
                        $lead->name,
                        $lead->phone,
                        $lead->email ?? '',
                        $lead->formatted_stage,
                        $lead->estimated_value ?? 0,
                        ucwords(str_replace('_', ' ', $lead->source ?? 'walk_in')),
                        $lead->assignedTo?->name ?? 'Unassigned',
                        $lead->branch?->name ?? 'Main Branch',
                        $lead->created_at ? $lead->created_at->format('d M Y') : '',
                    ]);
                }
                fclose($handle);
            };

            return response()->stream($callback, 200, $headers);
        }

        $allLeads = $query->with(['assignedTo', 'branch'])->get();

        // 1. KPI Cards
        $totalLeads = $allLeads->count();
        $convertedLeads = $allLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']));
        $convertedCount = $convertedLeads->count();
        $lostCount = $allLeads->filter(fn ($l) => strtoupper($l->effective_stage) === 'LOST')->count();
        $conversionRate = $totalLeads > 0 ? round(($convertedCount / $totalLeads) * 100, 1) : 0;
        $totalConversionValue = $convertedLeads->sum('estimated_value');

        // 2. Leads by Source
        $sourcesList = [
            'walk_in' => 'Walk In',
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'google' => 'Google',
            'referral' => 'Referral',
            'website' => 'Website',
            'whatsapp' => 'WhatsApp',
            'phone' => 'Phone',
            'email' => 'Email',
            'expired_list' => 'Expired List',
            'advertising' => 'Advertising',
            'other' => 'Other',
        ];

        $sourceCounts = [];
        foreach ($sourcesList as $key => $label) {
            $sourceCounts[$key] = [
                'label' => $label,
                'count' => $allLeads->filter(fn ($l) => strtolower($l->source ?? '') === $key)->count(),
            ];
        }
        $maxSourceCount = max(1, max(array_column($sourceCounts, 'count')));

        // 3. Leads by Stage (Distribution)
        $stagesList = [
            'NEW_LEAD' => ['label' => 'New Lead', 'color' => '#3b82f6', 'dot' => 'bg-blue-500', 'bg' => 'bg-blue-500', 'aliases' => ['NEW_LEAD', 'NEW']],
            'CONTACTED' => ['label' => 'Contacted', 'color' => '#8b5cf6', 'dot' => 'bg-purple-500', 'bg' => 'bg-purple-500', 'aliases' => ['CONTACTED']],
            'DEMO_BOOKED' => ['label' => 'Demo Booked', 'color' => '#f59e0b', 'dot' => 'bg-amber-500', 'bg' => 'bg-amber-500', 'aliases' => ['DEMO_BOOKED']],
            'PROPOSAL_SENT' => ['label' => 'Proposal Sent', 'color' => '#06b6d4', 'dot' => 'bg-cyan-500', 'bg' => 'bg-cyan-500', 'aliases' => ['PROPOSAL_SENT']],
            'NEGOTIATION' => ['label' => 'Negotiation', 'color' => '#ec4899', 'dot' => 'bg-pink-500', 'bg' => 'bg-pink-500', 'aliases' => ['NEGOTIATION']],
            'TRIAL' => ['label' => 'Trial', 'color' => '#a855f7', 'dot' => 'bg-purple-400', 'bg' => 'bg-purple-400', 'aliases' => ['TRIAL', 'TRIAL_SCHEDULED']],
            'PAID' => ['label' => 'Paid', 'color' => '#10b981', 'dot' => 'bg-emerald-500', 'bg' => 'bg-emerald-500', 'aliases' => ['PAID', 'CONVERTED']],
            'LOST' => ['label' => 'Lost', 'color' => '#ef4444', 'dot' => 'bg-rose-500', 'bg' => 'bg-rose-500', 'aliases' => ['LOST']],
        ];

        $stageCounts = [];
        foreach ($stagesList as $key => $stageInfo) {
            $count = $allLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), $stageInfo['aliases']))->count();
            $stageCounts[$key] = array_merge($stageInfo, [
                'count' => $count,
                'pct' => $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0,
            ]);
        }

        // 4. Conversion Funnel (Cumulative)
        $funnelStages = [
            ['label' => 'New Lead', 'color' => 'bg-blue-500', 'stages' => ['NEW_LEAD', 'NEW', 'CONTACTED', 'DEMO_BOOKED', 'PROPOSAL_SENT', 'NEGOTIATION', 'TRIAL', 'TRIAL_SCHEDULED', 'PAID', 'CONVERTED']],
            ['label' => 'Contacted', 'color' => 'bg-purple-500', 'stages' => ['CONTACTED', 'DEMO_BOOKED', 'PROPOSAL_SENT', 'NEGOTIATION', 'TRIAL', 'TRIAL_SCHEDULED', 'PAID', 'CONVERTED']],
            ['label' => 'Demo Booked', 'color' => 'bg-amber-500', 'stages' => ['DEMO_BOOKED', 'PROPOSAL_SENT', 'NEGOTIATION', 'TRIAL', 'TRIAL_SCHEDULED', 'PAID', 'CONVERTED']],
            ['label' => 'Proposal Sent', 'color' => 'bg-cyan-500', 'stages' => ['PROPOSAL_SENT', 'NEGOTIATION', 'TRIAL', 'TRIAL_SCHEDULED', 'PAID', 'CONVERTED']],
            ['label' => 'Negotiation', 'color' => 'bg-pink-500', 'stages' => ['NEGOTIATION', 'TRIAL', 'TRIAL_SCHEDULED', 'PAID', 'CONVERTED']],
            ['label' => 'Trial', 'color' => 'bg-purple-400', 'stages' => ['TRIAL', 'TRIAL_SCHEDULED', 'PAID', 'CONVERTED']],
            ['label' => 'Paid', 'color' => 'bg-emerald-500', 'stages' => ['PAID', 'CONVERTED']],
        ];

        $funnelData = [];
        foreach ($funnelStages as $f) {
            $count = $allLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), $f['stages']))->count();
            $pct = $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0;
            $funnelData[] = [
                'label' => $f['label'],
                'color' => $f['color'],
                'count' => $count,
                'pct' => $pct,
            ];
        }

        // 5. Daily Trend (for the selected period)
        $trendDates = [];
        $trendNewLeads = [];
        $trendConversions = [];

        $curr = $startDate->copy();
        while ($curr <= $endDate) {
            $dayStr = $curr->format('d/m');
            $dayStart = $curr->copy()->startOfDay();
            $dayEnd = $curr->copy()->endOfDay();

            $newOnDay = $allLeads->filter(fn ($l) => $l->created_at >= $dayStart && $l->created_at <= $dayEnd)->count();
            $convOnDay = $allLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']) && $l->updated_at >= $dayStart && $l->updated_at <= $dayEnd)->count();

            $trendDates[] = $dayStr;
            $trendNewLeads[] = $newOnDay;
            $trendConversions[] = $convOnDay;

            $curr->addDay();
        }

        // 6. Leads by Branch
        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $branchReports = [];
        foreach ($branches as $br) {
            $brLeads = $allLeads->filter(fn ($l) => $l->branch_id == $br->id);
            $brTotal = $brLeads->count();
            $brConverted = $brLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']))->count();
            $brPct = $brTotal > 0 ? round(($brConverted / $brTotal) * 100, 1) : 0;
            $brMrr = $brLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']))->sum('estimated_value');

            $branchReports[] = [
                'id' => $br->id,
                'name' => $br->name,
                'total_leads' => $brTotal,
                'converted' => $brConverted,
                'conversion_pct' => $brPct,
                'mrr' => $brMrr,
            ];
        }

        // Also add Unassigned / Main Branch if any
        $unassignedBrLeads = $allLeads->filter(fn ($l) => is_null($l->branch_id));
        if ($unassignedBrLeads->isNotEmpty() || empty($branchReports)) {
            $uTotal = $unassignedBrLeads->count();
            $uConverted = $unassignedBrLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']))->count();
            $uPct = $uTotal > 0 ? round(($uConverted / $uTotal) * 100, 1) : 0;
            $uMrr = $unassignedBrLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']))->sum('estimated_value');

            $branchReports[] = [
                'id' => null,
                'name' => $tenant->name ?? 'Main Branch',
                'total_leads' => $uTotal,
                'converted' => $uConverted,
                'conversion_pct' => $uPct,
                'mrr' => $uMrr,
            ];
        }

        // 7. Team Performance with Targets
        $staffMembers = $tenant ? User::where('tenant_id', $tenant->id)->whereNotIn('role', ['member', 'trainer', 'super_admin', 'gym_owner'])->where('status', 'ACTIVE')->orderBy('name')->get() : collect();
        
        $staffTargets = \App\Models\StaffSalesTarget::where('tenant_id', $tenant->id)
            ->where('start_date', '<=', $endDate->toDateString())
            ->where('end_date', '>=', $startDate->toDateString())
            ->get();

        $teamPerformance = [];
        $totalTeamTargetRevenue = 0;
        $totalTeamAchievedRevenue = 0;
        $totalTeamTargetAdmissions = 0;
        $totalTeamAchievedAdmissions = 0;

        foreach ($staffMembers as $staff) {
            $staffLeads = $allLeads->filter(fn ($l) => $l->assigned_to_user_id == $staff->id);
            $sTotal = $staffLeads->count();
            $sContacted = $staffLeads->filter(fn ($l) => ! in_array(strtoupper($l->effective_stage), ['NEW_LEAD', 'NEW']))->count();
            $sDemos = $staffLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['DEMO_BOOKED', 'TRIAL', 'TRIAL_SCHEDULED', 'PAID', 'CONVERTED']))->count();
            $sConverted = $staffLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']))->count();
            $sValue = (float) $staffLeads->filter(fn ($l) => in_array(strtoupper($l->effective_stage), ['PAID', 'CONVERTED']))->sum('estimated_value');
            $sPct = $sTotal > 0 ? round(($sConverted / $sTotal) * 100, 1) : 0;

            // Target resolution: specific period target or metadata fallback
            $matchedTarget = $staffTargets->firstWhere('user_id', $staff->id);
            $targetRev = $matchedTarget ? (float) $matchedTarget->target_revenue : (float) ($staff->metadata['monthly_sales_target'] ?? 0);
            $targetAdm = $matchedTarget ? (int) $matchedTarget->target_admissions : (int) ($staff->metadata['monthly_admissions_target'] ?? 0);

            $remainingRev = max(0, $targetRev - $sValue);
            $remainingAdm = max(0, $targetAdm - $sConverted);
            $targetRevPct = $targetRev > 0 ? min(100, round(($sValue / $targetRev) * 100, 1)) : 0;
            $targetAdmPct = $targetAdm > 0 ? min(100, round(($sConverted / $targetAdm) * 100, 1)) : 0;

            $totalTeamTargetRevenue += $targetRev;
            $totalTeamAchievedRevenue += $sValue;
            $totalTeamTargetAdmissions += $targetAdm;
            $totalTeamAchievedAdmissions += $sConverted;

            $teamPerformance[] = [
                'id' => $staff->id,
                'name' => $staff->name,
                'role' => $staff->role ?? 'Staff',
                'assigned_leads' => $sTotal,
                'contacted' => $sContacted,
                'demos' => $sDemos,
                'converted' => $sConverted,
                'conversion_value' => $sValue,
                'conversion_pct' => $sPct,
                'target_revenue' => $targetRev,
                'target_admissions' => $targetAdm,
                'remaining_revenue' => $remainingRev,
                'remaining_admissions' => $remainingAdm,
                'target_revenue_pct' => $targetRevPct,
                'target_admissions_pct' => $targetAdmPct,
                'target_id' => $matchedTarget?->id,
            ];
        }

        $teamTargetSummary = [
            'target_revenue' => $totalTeamTargetRevenue,
            'achieved_revenue' => $totalTeamAchievedRevenue,
            'remaining_revenue' => max(0, $totalTeamTargetRevenue - $totalTeamAchievedRevenue),
            'revenue_pct' => $totalTeamTargetRevenue > 0 ? min(100, round(($totalTeamAchievedRevenue / $totalTeamTargetRevenue) * 100, 1)) : 0,
            'target_admissions' => $totalTeamTargetAdmissions,
            'achieved_admissions' => $totalTeamAchievedAdmissions,
            'remaining_admissions' => max(0, $totalTeamTargetAdmissions - $totalTeamAchievedAdmissions),
            'admissions_pct' => $totalTeamTargetAdmissions > 0 ? min(100, round(($totalTeamAchievedAdmissions / $totalTeamTargetAdmissions) * 100, 1)) : 0,
        ];

        return view('app.crm.reports', compact(
            'tenant',
            'currency',
            'startDateInput',
            'endDateInput',
            'employeeId',
            'branchId',
            'staffMembers',
            'branches',
            'totalLeads',
            'convertedCount',
            'lostCount',
            'conversionRate',
            'totalConversionValue',
            'sourceCounts',
            'maxSourceCount',
            'stageCounts',
            'funnelData',
            'trendDates',
            'trendNewLeads',
            'trendConversions',
            'branchReports',
            'teamPerformance',
            'teamTargetSummary'
        ));
    }

    public function saveStaffTarget(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? Auth::user()?->tenant ?? Tenant::first();
        if (! $tenant) {
            return back()->with('error', 'No active gym tenant found.');
        }

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'period_type' => 'required|in:monthly,weekly,custom',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'target_revenue' => 'required|numeric|min:0',
            'target_admissions' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $staffUser = User::where('tenant_id', $tenant->id)->findOrFail($validated['user_id']);

        $startDate = Carbon::parse($validated['start_date'])->toDateString();
        $endDate = Carbon::parse($validated['end_date'])->toDateString();
        $periodKey = Carbon::parse($validated['start_date'])->format('Y-m');

        \App\Models\StaffSalesTarget::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'user_id' => $staffUser->id,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            [
                'period_type' => $validated['period_type'],
                'period_key' => $periodKey,
                'target_revenue' => $validated['target_revenue'],
                'target_admissions' => $validated['target_admissions'] ?? 0,
                'created_by_user_id' => Auth::id(),
                'notes' => $validated['notes'] ?? null,
            ]
        );

        // Also save to staff metadata as default monthly target
        if ($validated['period_type'] === 'monthly') {
            $meta = $staffUser->metadata ?? [];
            $meta['monthly_sales_target'] = (float) $validated['target_revenue'];
            $meta['monthly_admissions_target'] = (int) ($validated['target_admissions'] ?? 0);
            $staffUser->metadata = $meta;
            $staffUser->save();
        }

        $currency = $tenant->currency_symbol ?? '₹';
        ActivityLog::log('staff_target_updated', "Set {$validated['period_type']} sales target for {$staffUser->name}: {$currency}".number_format($validated['target_revenue'], 0)." and ".($validated['target_admissions'] ?? 0)." admissions.");

        return back()->with('success', "Sales target for {$staffUser->name} saved successfully!");
    }

    public function balanceSheet(Request $request): View|RedirectResponse
    {
        return $this->renderBalanceSheet($request, false);
    }

    public function balanceSheetPdf(Request $request): View|RedirectResponse
    {
        return $this->renderBalanceSheet($request, true);
    }

    private function renderBalanceSheet(Request $request, bool $pdf): View|RedirectResponse
    {
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return redirect()->route('app.dashboard')->with('error', 'No active gym tenant found.');
        }

        $filters = $request->validate([
            'period' => 'nullable|in:month,quarter,year',
            'year' => 'nullable|integer|min:1900|max:2100',
            'month' => 'nullable|integer|min:1|max:12',
            'quarter' => 'nullable|integer|min:1|max:4',
            'branch_id' => 'nullable',
        ]);
        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $selected = $filters['branch_id'] ?? session('active_branch_id') ?? TenantContext::getBranchId();
        $branchId = null;
        if ($selected !== null && $selected !== '' && $selected !== 'all') {
            abort_unless(is_scalar($selected) && ctype_digit((string) $selected) && $branches->contains('id', (int) $selected), 404);
            $branchId = (int) $selected;
        }
        $activeBranch = $branches->firstWhere('id', $branchId);
        $period = $filters['period'] ?? 'month';
        $year = (int) ($filters['year'] ?? now()->year);
        $month = (int) ($filters['month'] ?? now()->month);
        $quarter = (int) ($filters['quarter'] ?? now()->quarter);
        $service = app(\App\Services\BalanceSheetService::class);
        $data = $service->report((int) $tenant->id, $branchId, $period, $year, $month, $quarter, ! $pdf);
        $allCategories = ExpenseCategory::where('tenant_id', $tenant->id)->get();

        return view($pdf ? 'app.finance.balance_sheet_pdf' : 'app.finance.balance_sheet',
            $data + compact('tenant', 'branches', 'activeBranch', 'branchId', 'period', 'year', 'month', 'quarter', 'allCategories'));
    }

    public function expenseReport(Request $request): View|RedirectResponse
    {
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return redirect()->route('app.dashboard')->with('error', 'No active gym tenant found.');
        }
        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $branchId = $request->filled('branch_id') && $request->branch_id !== 'all' ? (int) $request->branch_id : null;
        abort_if($branchId !== null && ! $branches->contains('id', $branchId), 404);
        $activeBranch = $branches->firstWhere('id', $branchId);
        // Scope every query below to the chosen branch (or all), not the header's active branch.
        $headerBranch = TenantContext::getBranch();
        TenantContext::setBranch($activeBranch);

        $startDate = $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->get('end_date', now()->toDateString());

        $membersQuery = Member::where('tenant_id', $tenant->id);
        if ($branchId) {
            $membersQuery->where('branch_id', $branchId);
        }

        $totalMembers = (clone $membersQuery)->count();
        $activeMembers = (clone $membersQuery)->where('status', 'ACTIVE')->count();
        $expiredMembers = (clone $membersQuery)->where('status', 'EXPIRED')->count();
        $frozenMembers = (clone $membersQuery)->where('status', 'FROZEN')->count();
        $newThisMonth = (clone $membersQuery)->where('created_at', '>=', now()->startOfMonth())->count();

        $attendanceTodayQuery = Attendance::where('tenant_id', $tenant->id)
            ->whereDate('date', now()->toDateString());
        if ($branchId) {
            $attendanceTodayQuery->where('branch_id', $branchId);
        }
        $todayCheckins = (clone $attendanceTodayQuery)->count();
        $currentlyIn = (clone $attendanceTodayQuery)->whereNull('check_out')->count();
        $checkedOut = (clone $attendanceTodayQuery)->whereNotNull('check_out')->count();

        $uniqueThisWeek = Attendance::where('tenant_id', $tenant->id)
            ->where('date', '>=', now()->subDays(7)->toDateString())
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->distinct('member_id')
            ->count('member_id');

        $avgSession = app(\App\Services\FinancialCalculationService::class)->averageSessionMinutes((int) $tenant->id, $branchId, $startDate, $endDate);

        $plans = MembershipPlan::where('tenant_id', $tenant->id)
            ->withCount(['memberships' => function ($q) use ($branchId, $tenant) {
                $q->where('tenant_id', $tenant->id)->where('status', 'ACTIVE');
                if ($branchId) {
                    $q->where('branch_id', $branchId);
                }
            }])
            ->get();

        $maxPlanCount = max(1, $plans->max('memberships_count') ?? 1);

        $maleCount = (clone $membersQuery)->whereRaw('LOWER(gender) = ?', ['male'])->count();
        $femaleCount = (clone $membersQuery)->whereRaw('LOWER(gender) = ?', ['female'])->count();
        $otherCount = (clone $membersQuery)->where(function ($q) {
            $q->whereNotIn('gender', ['male', 'female', 'Male', 'Female'])
                ->orWhereNull('gender');
        })->count();

        $recentlyExpired = Membership::where('tenant_id', $tenant->id)
            ->with(['member', 'plan'])
            ->where(function ($q) {
                $q->where('status', 'EXPIRED')
                    ->orWhere('end_date', '<', now()->toDateString());
            })
            ->where('end_date', '>=', now()->subDays(14)->toDateString())
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->latest('end_date')
            ->take(10)
            ->get();

        $expiringSoon = Membership::where('tenant_id', $tenant->id)
            ->with(['member', 'plan'])
            ->where('status', 'ACTIVE')
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('end_date', 'asc')
            ->take(10)
            ->get();

        $newMembers = (clone $membersQuery)
            ->with(['activeMembership.plan'])
            ->whereBetween('created_at', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
            ->latest('created_at')
            ->take(10)
            ->get();

        $activeMemberIds = Membership::where('tenant_id', $tenant->id)->where('status', 'ACTIVE')->pluck('member_id');
        $recentAttendedMemberIds = Attendance::where('tenant_id', $tenant->id)
            ->where('date', '>=', now()->subDays(30)->toDateString())
            ->pluck('member_id')
            ->unique();

        $inactiveMemberIds = $activeMemberIds->diff($recentAttendedMemberIds);
        $inactiveMembers = Member::where('tenant_id', $tenant->id)
            ->whereIn('id', $inactiveMemberIds)
            ->with(['activeMembership.plan'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->take(10)
            ->get();

        TenantContext::setBranch($headerBranch);

        return view('app.finance.expense_report', compact(
            'tenant',
            'branches',
            'activeBranch',
            'branchId',
            'startDate',
            'endDate',
            'totalMembers',
            'activeMembers',
            'expiredMembers',
            'frozenMembers',
            'newThisMonth',
            'todayCheckins',
            'currentlyIn',
            'checkedOut',
            'uniqueThisWeek',
            'avgSession',
            'plans',
            'maxPlanCount',
            'maleCount',
            'femaleCount',
            'otherCount',
            'recentlyExpired',
            'expiringSoon',
            'newMembers',
            'inactiveMembers'
        ));
    }

    public function memberReportPdf(Request $request): View|RedirectResponse
    {
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return redirect()->route('app.dashboard')->with('error', 'No active gym tenant found.');
        }
        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $branchId = $request->filled('branch_id') && $request->branch_id !== 'all' ? (int) $request->branch_id : null;
        abort_if($branchId !== null && ! $branches->contains('id', $branchId), 404);
        $activeBranch = $branches->firstWhere('id', $branchId);
        // Scope every query below to the chosen branch (or all), not the header's active branch.
        $headerBranch = TenantContext::getBranch();
        TenantContext::setBranch($activeBranch);

        $startDate = $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->get('end_date', now()->toDateString());
        $startFormatted = Carbon::parse($startDate)->format('d M Y');
        $endFormatted = Carbon::parse($endDate)->format('d M Y');
        $periodLabel = "{$startFormatted} to {$endFormatted}";

        $membersQuery = Member::where('tenant_id', $tenant->id);
        if ($branchId) {
            $membersQuery->where('branch_id', $branchId);
        }

        $allMembers = (clone $membersQuery)->get();
        $totalMembers = $allMembers->count();
        $activeMembers = $allMembers->where('status', 'ACTIVE')->count();
        $expiredMembers = $allMembers->where('status', 'EXPIRED')->count();
        $frozenMembers = $allMembers->where('status', 'FROZEN')->count();
        $newThisMonth = $allMembers->where('created_at', '>=', now()->startOfMonth())->count();

        $attendanceTodayQuery = Attendance::where('tenant_id', $tenant->id)
            ->whereDate('date', now()->toDateString());
        if ($branchId) {
            $attendanceTodayQuery->where('branch_id', $branchId);
        }
        $todayCheckins = (clone $attendanceTodayQuery)->count();
        $currentlyIn = (clone $attendanceTodayQuery)->whereNull('check_out')->count();
        $checkedOut = (clone $attendanceTodayQuery)->whereNotNull('check_out')->count();

        $uniqueThisWeek = Attendance::where('tenant_id', $tenant->id)
            ->where('date', '>=', now()->subDays(7)->toDateString())
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->distinct('member_id')
            ->count('member_id');

        $avgSession = app(\App\Services\FinancialCalculationService::class)->averageSessionMinutes((int) $tenant->id, $branchId, $startDate, $endDate);

        $plans = MembershipPlan::where('tenant_id', $tenant->id)
            ->withCount(['memberships' => function ($q) use ($branchId, $tenant) {
                $q->where('tenant_id', $tenant->id)->where('status', 'ACTIVE');
                if ($branchId) {
                    $q->where('branch_id', $branchId);
                }
            }])
            ->get();

        $maleCount = $allMembers->filter(fn ($m) => strtolower($m->gender ?? '') === 'male')->count();
        $femaleCount = $allMembers->filter(fn ($m) => strtolower($m->gender ?? '') === 'female')->count();
        $otherCount = $totalMembers - ($maleCount + $femaleCount);

        $expiringSoon = Membership::where('tenant_id', $tenant->id)
            ->with(['member', 'plan'])
            ->where('status', 'ACTIVE')
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('end_date', 'asc')
            ->get();

        $newMembers = (clone $membersQuery)
            ->with(['activeMembership.plan', 'memberships.plan'])
            ->whereBetween('created_at', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
            ->latest('created_at')
            ->get();

        // Demographics: Age Groups
        $ageGroups = [
            '18-25' => 0,
            '26-35' => 0,
            '36-45' => 0,
            '46-55' => 0,
            '55+' => 0,
            'N/A (no DOB)' => 0,
        ];

        foreach ($allMembers as $m) {
            if (! $m->dob) {
                $ageGroups['N/A (no DOB)']++;

                continue;
            }
            try {
                $age = Carbon::parse($m->dob)->age;
                if ($age >= 18 && $age <= 25) {
                    $ageGroups['18-25']++;
                } elseif ($age >= 26 && $age <= 35) {
                    $ageGroups['26-35']++;
                } elseif ($age >= 36 && $age <= 45) {
                    $ageGroups['36-45']++;
                } elseif ($age >= 46 && $age <= 55) {
                    $ageGroups['46-55']++;
                } elseif ($age > 55) {
                    $ageGroups['55+']++;
                } else {
                    $ageGroups['N/A (no DOB)']++;
                }
            } catch (\Throwable $e) {
                $ageGroups['N/A (no DOB)']++;
            }
        }

        // Demographics: Referral Sources
        $sources = [];
        foreach ($allMembers as $m) {
            $meta = is_array($m->metadata) ? $m->metadata : (is_string($m->metadata) ? json_decode($m->metadata, true) : []);
            $src = $meta['referral_source'] ?? $meta['source'] ?? 'Not recorded';
            $sources[$src] = ($sources[$src] ?? 0) + 1;
        }

        // Demographics: Fitness Goals
        $goals = [];
        foreach ($allMembers as $m) {
            $meta = is_array($m->metadata) ? $m->metadata : (is_string($m->metadata) ? json_decode($m->metadata, true) : []);
            $g = $meta['fitness_goal'] ?? $meta['goal'] ?? null;
            if ($g) {
                $goals[$g] = ($goals[$g] ?? 0) + 1;
            }
        }

        TenantContext::setBranch($headerBranch);

        return view('app.finance.member_report_pdf', compact(
            'tenant',
            'branches',
            'activeBranch',
            'branchId',
            'startDate',
            'endDate',
            'startFormatted',
            'endFormatted',
            'periodLabel',
            'totalMembers',
            'activeMembers',
            'expiredMembers',
            'frozenMembers',
            'newThisMonth',
            'todayCheckins',
            'currentlyIn',
            'checkedOut',
            'uniqueThisWeek',
            'avgSession',
            'plans',
            'maleCount',
            'femaleCount',
            'otherCount',
            'expiringSoon',
            'newMembers',
            'ageGroups',
            'sources',
            'goals'
        ));
    }

    public function expenses(Request $request): View|RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return redirect()->route('app.dashboard')->with('error', 'No active gym tenant found.');
        }
        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $categories = ExpenseCategory::where('tenant_id', $tenant->id)->get();

        // Auto-seed default expense categories if empty
        if ($categories->isEmpty()) {
            $defaultCategories = [
                'Gym Rent & Property Lease',
                'Electricity & Utility Bills',
                'Trainer & Staff Salaries',
                'Equipment Maintenance & Repairs',
                'Cleaning, Housekeeping & Sanitization',
                'Water, Drinking & Pantry Supplies',
                'Marketing, Social Media & Advertising',
                'Software, Internet & Subscriptions',
                'Supplements & Pro Shop Stock',
                'Office, Stationary & Printing',
                'Miscellaneous & Petty Cash',
            ];
            foreach ($defaultCategories as $catName) {
                ExpenseCategory::firstOrCreate([
                    'tenant_id' => $tenant->id,
                    'name' => $catName,
                ]);
            }
            $categories = ExpenseCategory::where('tenant_id', $tenant->id)->get();
        }

        $period = $request->get('period', 'this_month');
        $query = Expense::where('tenant_id', $tenant->id)->with(['category', 'branch']);

        // Date Period Filtering
        if ($period === 'this_month') {
            $query->whereBetween('expense_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
        } elseif ($period === 'last_month') {
            $query->whereBetween('expense_date', [now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString()]);
        } elseif ($period === 'last_3_months') {
            $query->whereBetween('expense_date', [now()->subMonths(2)->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
        } elseif ($period === 'this_year') {
            $query->whereBetween('expense_date', [now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()]);
        } elseif ($period === 'custom') {
            if ($request->filled('date_from')) {
                $query->where('expense_date', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->where('expense_date', '<=', $request->date_to);
            }
        }

        if ($request->filled('branch_id') && $request->branch_id !== 'all') {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('category_id') && $request->category_id !== 'all') {
            $query->where('expense_category_id', $request->category_id);
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('title', 'like', "%{$s}%")
                    ->orWhere('notes', 'like', "%{$s}%");
            });
        }

        // CSV Export support
        if ($request->get('export') === 'csv') {
            $exportRows = (clone $query)->latest('expense_date')->get();
            $filename = 'gym_expenses_' . now()->format('Y_m_d_His') . '.csv';
            return response()->streamDownload(function () use ($exportRows) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['Title / Purpose', 'Category', 'Branch', 'Amount', 'Date', 'Payment Method', 'Notes']);
                foreach ($exportRows as $row) {
                    fputcsv($handle, [
                        $row->title,
                        $row->category->name ?? 'General',
                        $row->branch->name ?? 'Main',
                        $row->amount,
                        $row->expense_date ? $row->expense_date->format('Y-m-d') : '',
                        strtoupper((string) $row->payment_method),
                        $row->notes ?? '',
                    ]);
                }
                fclose($handle);
            }, $filename, ['Content-Type' => 'text/csv']);
        }

        // Stats & Totals
        $totalAmount = (float) Expense::where('tenant_id', $tenant->id)->sum('amount');
        $thisMonthAmount = (float) Expense::where('tenant_id', $tenant->id)
            ->whereBetween('expense_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->sum('amount');
        $lastMonthAmount = (float) Expense::where('tenant_id', $tenant->id)
            ->whereBetween('expense_date', [now()->subMonth()->startOfMonth()->toDateString(), now()->subMonth()->endOfMonth()->toDateString()])
            ->sum('amount');
        $todayAmount = (float) Expense::where('tenant_id', $tenant->id)
            ->whereDate('expense_date', now()->toDateString())
            ->sum('amount');

        $periodAmount = (float) (clone $query)->sum('amount');
        $expenses = $query->latest('expense_date')->latest('id')->paginate(15)->withQueryString();

        // Top Category Breakdown for This Month
        $categoryBreakdown = Expense::where('tenant_id', $tenant->id)
            ->whereBetween('expense_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->selectRaw('expense_category_id, sum(amount) as cat_total')
            ->groupBy('expense_category_id')
            ->orderByDesc('cat_total')
            ->with('category')
            ->get()
            ->map(function ($item) use ($thisMonthAmount) {
                $name = $item->category->name ?? 'General';
                $amt = (float) $item->cat_total;
                $pct = $thisMonthAmount > 0 ? round(($amt / $thisMonthAmount) * 100, 1) : 0;
                return [
                    'name' => $name,
                    'amount' => $amt,
                    'percentage' => $pct,
                ];
            });

        return view('app.expenses.index', compact(
            'tenant',
            'expenses',
            'categories',
            'branches',
            'totalAmount',
            'thisMonthAmount',
            'lastMonthAmount',
            'todayAmount',
            'periodAmount',
            'period',
            'categoryBreakdown'
        ));
    }

    public function importExpenses(Request $request): RedirectResponse
    {
        $tenant = $this->resolveTenant();
        abort_unless($tenant,403);
        $request->validate(['csv'=>'required|file|max:2048|extensions:csv']);
        $handle = fopen($request->file('csv')->getRealPath(),'rb');
        abort_unless($handle,422);
        $fail = static function (string $message) {
            throw \Illuminate\Validation\ValidationException::withMessages(['csv'=>$message]);
        };
        $expected = ['Title / Purpose','Category','Branch','Amount','Date','Payment Method','Notes'];
        $rows = [];
        $line = 0;
        try {
            $header = null;
            while (($row = fgetcsv($handle,0,',','"','')) !== false) {
                $line++;
                $row = array_map(fn($v)=>trim((string)$v),$row);
                $row[0] = preg_replace('/^\xEF\xBB\xBF/','',$row[0] ?? '');
                if (count($row) === 1 && $row[0] === '') continue;
                if ($header === null) {
                    $header = $row;
                    if ($header !== $expected) $fail('CSV headers must match the Expenses export template.');
                    continue;
                }
                if (count($rows) >= 1000) $fail('Import at most 1,000 expenses per file.');
                if (count($row) !== 7) $fail("Row {$line}: expected seven columns.");
                if (!mb_check_encoding(implode('',$row),'UTF-8')) $fail("Row {$line}: save the CSV as UTF-8.");
                [$title,$category,$branch,$amount,$date,$method,$notes] = $row;
                $method = strtolower(str_replace(' ','_',$method));
                $validator = \Illuminate\Support\Facades\Validator::make(compact('title','amount','date','method','notes'),[
                    'title'=>'required|string|max:255',
                    'amount'=>'required|numeric|min:0.01|max:99999999.99|decimal:0,2',
                    'date'=>'required|date_format:Y-m-d',
                    'method'=>'required|in:cash,bank_transfer,card,upi,other',
                    'notes'=>'nullable|string|max:10000',
                ]);
                if ($validator->fails()) $fail("Row {$line}: ".$validator->errors()->first());
                $rows[] = compact('line','title','category','branch','amount','date','method','notes');
            }
        } finally { fclose($handle); }
        if (!$rows) $fail('The CSV contains no expense records.');

        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($tenant,$rows,$fail) {
            \App\Models\Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $categories = ExpenseCategory::where('tenant_id',$tenant->id)->get();
            $branches = Branch::where('tenant_id',$tenant->id)->get();
            $added = 0;
            $skipped = 0;
            foreach ($rows as $row) {
                $line = $row['line'];
                $categoryMatches = $categories->filter(fn($c)=>strcasecmp(trim($c->name),$row['category'])===0);
                $branchMatches = $branches->filter(fn($b)=>strcasecmp(trim($b->name),$row['branch'])===0);
                if ($categoryMatches->count() > 1 || $branchMatches->count() > 1) $fail("Row {$line}: ambiguous category or branch name.");
                if ($categoryMatches->isEmpty() && !in_array(strtolower($row['category']),['','general'],true)) $fail("Row {$line}: category does not exist in this gym.");
                if ($branchMatches->isEmpty() && !in_array(strtolower($row['branch']),['','main'],true)) $fail("Row {$line}: branch does not exist in this gym.");
                $categoryId = $categoryMatches->first()?->id;
                $branchId = $branchMatches->first()?->id;
                // 'Main' is the export fallback for records without a branch, not an instruction to assign one.
                $values = [
                    'tenant_id'=>$tenant->id,'expense_category_id'=>$categoryId,'branch_id'=>$branchId,
                    'title'=>$row['title'],'amount'=>number_format((float)$row['amount'],2,'.',''),
                    'expense_date'=>$row['date'],'payment_method'=>$row['method'],'notes'=>$row['notes'] ?: null,
                ];
                $existing = Expense::where('tenant_id',$tenant->id)
                    ->where('expense_category_id',$categoryId)->where('branch_id',$branchId)
                    ->where('title',$values['title'])->where('amount',$values['amount'])
                    ->whereDate('expense_date',$values['expense_date'])->where('payment_method',$values['payment_method']);
                if ($values['notes'] === null) $existing->where(fn($q)=>$q->whereNull('notes')->orWhere('notes',''));
                else $existing->where('notes',$values['notes']);
                if ($existing->exists()) { $skipped++; continue; }
                Expense::create($values);
                $added++;
            }
            return [$added,$skipped];
        });
        return redirect()->route('app.expenses.index',['period'=>'all'])->with('success',"Import complete: {$result[0]} added, {$result[1]} identical records skipped.");
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return back()->with('error', 'No active gym tenant found.');
        }
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'expense_date' => 'required|date',
            'expense_category_id' => 'nullable|exists:expense_categories,id',
            'payment_method' => 'required|in:cash,bank_transfer,card,upi,other',
            'branch_id' => 'nullable|exists:branches,id',
            'notes' => 'nullable|string',
        ]);

        $defaultBranch = Branch::where('tenant_id', $tenant->id)->first();
        $validated['tenant_id'] = $tenant->id;
        $validated['branch_id'] = $validated['branch_id'] ?? $defaultBranch?->id;

        Expense::create($validated);

        return back()->with('success', 'Expense recorded successfully!');
    }

    public function updateExpense(Request $request, int $id): RedirectResponse
    {
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return back()->with('error', 'No active gym tenant found.');
        }

        $expense = Expense::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'expense_date' => 'required|date',
            'expense_category_id' => 'nullable|exists:expense_categories,id',
            'payment_method' => 'required|in:cash,bank_transfer,card,upi,other',
            'branch_id' => 'nullable|exists:branches,id',
            'notes' => 'nullable|string',
        ]);

        $defaultBranch = Branch::where('tenant_id', $tenant->id)->first();
        $validated['branch_id'] = $validated['branch_id'] ?? $defaultBranch?->id;

        $expense->update($validated);

        return back()->with('success', 'Expense updated successfully!');
    }

    public function deleteExpense(int $id): RedirectResponse
    {
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return back()->with('error', 'No active gym tenant found.');
        }
        $expense = Expense::where('tenant_id', $tenant->id)->findOrFail($id);
        $expense->delete();

        return back()->with('success', 'Expense deleted successfully!');
    }

    public function storeExpenseCategory(Request $request): RedirectResponse
    {
        $tenant = $this->resolveTenant();
        if (! $tenant) {
            return back()->with('error', 'No active gym tenant found.');
        }
        $validated = $request->validate([
            'name' => 'required|string|max:100',
        ]);

        ExpenseCategory::firstOrCreate([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
        ]);

        return back()->with('success', 'Expense category created successfully!');
    }

    public function subscription(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()?->isGymOwner() && $request->user()->tenant, 403);
        $tenant = $request->user()->tenant;

        $subscription = $tenant->activeSubscription ?? $tenant->latestSubscription;
        $plans = Plan::with('features')->where('is_active', true)->orderBy('sort_order')->get();
        $invoices = $tenant->subscriptions()->with('invoices')->get()->pluck('invoices')->flatten();
        $payments = $tenant->subscriptions()->with('payments')->get()->pluck('payments')->flatten();

        $quotas = [
            'members' => $this->featureGateService->checkQuota($tenant, 'members'),
            'branches' => $this->featureGateService->checkQuota($tenant, 'branches'),
            'staff' => $this->featureGateService->checkQuota($tenant, 'staff'),
        ];

        $user = auth()->user();
        $razorpayConfig = [];
        return view('app.subscription.index', compact('tenant', 'subscription', 'plans', 'invoices', 'payments', 'quotas', 'razorpayConfig'));
    }

    public function validateCoupon(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'plan_id' => 'nullable|exists:plans,id',
            'billing_cycle' => 'nullable|in:monthly,yearly',
        ]);

        $code = strtoupper(trim($request->code));
        $coupon = Coupon::with('plan')->where('code', $code)->first();

        if (! $coupon) {
            return response()->json([
                'valid' => false,
                'message' => 'Invalid or non-existent promo coupon code.',
            ], 422);
        }

        if (! $coupon->is_active) {
            return response()->json(['valid' => false, 'message' => 'This promo coupon is inactive or disabled.'], 422);
        }

        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            return response()->json(['valid' => false, 'message' => 'This promo coupon offer has not started yet.'], 422);
        }

        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            return response()->json(['valid' => false, 'message' => 'This promo coupon has expired.'], 422);
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            return response()->json(['valid' => false, 'message' => 'This promo coupon has reached its maximum redemption limit.'], 422);
        }

        return response()->json([
            'valid' => true,
            'code' => $coupon->code,
            'name' => $coupon->name,
            'discount_type' => $coupon->discount_type,
            'discount_value' => (float) $coupon->discount_value,
            'plan_id' => $coupon->plan_id,
            'plan_name' => $coupon->plan?->name,
            'min_amount' => (float) $coupon->min_amount,
            'max_discount_amount' => $coupon->max_discount_amount ? (float) $coupon->max_discount_amount : null,
            'message' => "Coupon '{$coupon->code}' applied successfully!",
        ]);
    }

    public function upgradePlan(Request $request): RedirectResponse
    {
        abort(410);
    }

    public function toggleMemberBiometricAccess(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $member = Member::where('tenant_id', $tenant->id)->findOrFail($id);

        $employeeNo = trim((string) ($member->metadata['biometric_id'] ?? $member->member_code ?? ''));
        if ($employeeNo === '') {
            return back()->with('error', 'Member does not have a biometric ID or member code linked.');
        }

        $devices = Device::where('tenant_id', $tenant->id)
            ->whereIn('type', ['hikvision_facial', 'hikvision_turnstile'])
            ->when($member->branch_id, fn ($q) => $q->where(function ($sub) use ($member) {
                $sub->where('branch_id', $member->branch_id)->orWhereNull('branch_id');
            }))
            ->get();

        if ($devices->isEmpty()) {
            return back()->with('error', 'No Hikvision access device is registered for this branch.');
        }

        $block = $request->filled('action')
            ? $request->input('action') === 'block'
            : ! (bool) $member->biometric_access_blocked;

        $action = $block ? 'block' : 'unblock';

        DB::transaction(function () use ($tenant, $member, $devices, $employeeNo, $block, $action): void {
            $member->update(['biometric_access_blocked' => $block]);

            \App\Models\DeviceAccessCommand::where('tenant_id', $tenant->id)
                ->where('member_id', $member->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);

            foreach ($devices as $device) {
                \App\Models\DeviceAccessCommand::create([
                    'tenant_id' => $tenant->id,
                    'device_id' => $device->id,
                    'member_id' => $member->id,
                    'employee_no' => $employeeNo,
                    'action' => $action,
                    'status' => 'pending',
                    'requested_by_user_id' => auth()->id(),
                ]);
            }
        });

        ActivityLog::log(
            $block ? 'member_biometric_blocked' : 'member_biometric_unblocked',
            ($block ? 'Queued machine access block' : 'Queued machine access unblock')." for {$member->full_name} (ID: {$employeeNo}) across {$devices->count()} Hikvision device(s)",
            $member
        );

        return back()->with('success', $block
            ? "Door access block queued for {$member->full_name}. Mac Mini sync will apply it to {$devices->count()} device(s) within 30 seconds."
            : "Door access unblock queued for {$member->full_name}. Mac Mini sync will restore access within 30 seconds.");
    }

    public function settings(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        if (empty($tenant->settings['mac_bridge_secret'])) {
            $settings = $tenant->settings ?? [];
            $settings['mac_bridge_secret'] = \Illuminate\Support\Str::random(40);
            $tenant->update(['settings' => $settings]);
        }
        $branches = $tenant->branches()->orderByDesc('is_main')->orderBy('id')->get();
        $branchQuota = $this->featureGateService->checkQuota($tenant, 'branches');
        $allowedBranchIds = $this->featureGateService->getAllowedBranches($tenant)->pluck('id')->all();
        $devices = Device::where('tenant_id', $tenant->id)->with('branch')->latest()->get();
        $accessLogs = AccessLog::where('tenant_id', $tenant->id)->with(['member', 'device'])->latest('event_time')->take(50)->get();
        $deviceMapMembers = Member::where('tenant_id', $tenant->id)
            ->orderBy('first_name')
            ->get(['id', 'member_code', 'first_name', 'last_name', 'phone']);

        return view('app.settings.index', compact('tenant', 'branches', 'branchQuota', 'allowedBranchIds', 'devices', 'accessLogs', 'deviceMapMembers'));
    }

    public function branches(Request $request): View
    {
        return $this->settings($request);
    }

    public function devices(Request $request): View
    {
        $request->query->set('tab', 'devices');

        return $this->settings($request);
    }

    public function storeDevice(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'model' => 'nullable|string|max:100',
            'type' => 'required|string|in:essl_desktop,hikvision_facial,hikvision_turnstile,zkteco_biometric,rfid_reader,qr_scanner,generic',
            'serial_number' => 'nullable|string|max:100',
            'ip_address' => 'nullable|string|max:45',
            'port' => 'nullable|integer|min:1|max:65535',
            'username' => 'nullable|string|max:100',
            'password' => 'nullable|string|max:100',
            'direction' => 'required|in:in,out,both',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $deviceSecret = 'dev_'.Str::random(32);
        $branchId = ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : ($tenant->branches()->where('is_main', true)->value('id') ?? $tenant->branches()->value('id'));

        $device = Device::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branchId,
            'name' => trim($validated['name']),
            'model' => $validated['model'] ?? null,
            'type' => $validated['type'],
            'serial_number' => $validated['serial_number'] ?? null,
            'ip_address' => $validated['ip_address'] ?? null,
            'port' => ! empty($validated['port']) ? (int) $validated['port'] : 80,
            'username' => $validated['username'] ?? null,
            'password' => $validated['password'] ?? null,
            'device_secret' => $deviceSecret,
            'direction' => $validated['direction'],
            'status' => 'ONLINE',
            'last_seen_at' => now(),
            'configuration' => [
                'sync_mode' => in_array($validated['type'], ['essl_desktop', 'zkteco_biometric']) ? 'desktop_agent_push' : 'direct_webhook',
                'ignore_before' => in_array($validated['type'], ['hikvision_facial', 'hikvision_turnstile'], true)
                    ? now()->startOfDay()->toDateTimeString()
                    : null,
                'created_by' => auth()->id(),
            ],
        ]);

        ActivityLog::log('device_created', "Registered biometric device '{$device->name}' ({$device->type})", $device);

        return redirect()->route('app.settings.index', ['tab' => 'devices'])->with('success', "Biometric Device '{$device->name}' registered successfully!");
    }

    public function testDevice(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $device = Device::where('tenant_id', $tenant->id)->findOrFail($id);

        $isPrivateIp = ! empty($device->ip_address)
            && filter_var($device->ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        $isCloudWeb = ! in_array(request()->getHost(), ['localhost', '127.0.0.1'], true);

        $driver = $this->accessControlService->getDriver($device);
        $online = $driver->checkHealth($device);
        $device->refresh();

        ActivityLog::log('device_pinged', "Tested connection to biometric device '{$device->name}' ({$device->status})", $device);

        if (! $online) {
            if ($isPrivateIp && $isCloudWeb) {
                $pushUrl = url('/api/v1/devices/events').'?device_secret='.$device->device_secret;

                return redirect()->route('app.settings.index', ['tab' => 'devices'])
                    ->with('warning', "Waiting for Cloud Push from '{$device->name}' ({$device->ip_address}). Configure terminal HTTP Listening URL to: {$pushUrl}");
            }

            return redirect()->route('app.settings.index', ['tab' => 'devices'])
                ->with('error', "Device '{$device->name}' ping failed ({$device->status}). Please verify IP, port, username, password, and ISAPI access.");
        }

        if ($isPrivateIp && $isCloudWeb && $device->last_seen_at) {
            return redirect()->route('app.settings.index', ['tab' => 'devices'])
                ->with('success', "Device '{$device->name}' is ONLINE via Direct Cloud Push (last active {$device->last_seen_at->diffForHumans()}).");
        }

        return redirect()->route('app.settings.index', ['tab' => 'devices'])->with('success', "Device '{$device->name}' ping check passed (ONLINE).");
    }

    public function syncDevice(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $device = Device::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'days' => 'nullable|integer|min:1|max:30',
        ]);
        $days = (int) ($validated['days'] ?? 1);

        $from = now()->subDays($days - 1)->startOfDay();
        $result = $this->accessControlService->syncDeviceEvents($device, $from, now());

        if (! $result['success']) {
            $isPrivateIp = ! empty($device->ip_address)
                && filter_var($device->ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;

            $hint = $isPrivateIp
                ? "Because {$device->ip_address} is a private gym LAN IP, the cloud server cannot pull logs directly. Use the Local LAN Auto-Sync Bridge on your gym PC to sync attendance to live."
                : "Ensure this app can reach the machine's LAN IP or run the local sync bridge.";

            return redirect()->route('app.settings.index', ['tab' => 'devices'])
                ->with('error', "Could not sync '{$device->name}' ({$device->ip_address}): {$result['error']}. {$hint}");
        }

        ActivityLog::log(
            'device_synced',
            "Synced {$result['synced']} scans from '{$device->name}' ({$result['granted']} granted, {$result['unmapped']} unmapped)",
            $device
        );

        $summary = "Synced '{$device->name}': {$result['fetched']} fetched, {$result['synced']} new ({$result['granted']} attendance marked, {$result['unmapped']} unmapped, {$result['skipped_duplicates']} already synced).";

        return redirect()->route('app.settings.index', ['tab' => 'devices'])->with('success', $summary);
    }

    public function linkDeviceLogMember(Request $request, int $logId): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $log = AccessLog::where('tenant_id', $tenant->id)->with('device')->findOrFail($logId);

        $validated = $request->validate([
            'member_id' => 'required|integer|exists:members,id',
        ]);

        $member = Member::where('tenant_id', $tenant->id)->findOrFail((int) $validated['member_id']);
        $result = $this->accessControlService->linkLogToMember($log, $member);

        ActivityLog::log(
            'device_member_mapped',
            "Mapped biometric credential to member '{$member->full_name}' ({$member->member_code}); updated {$result['updated_logs']} logs",
            $member
        );

        return redirect()->route('app.settings.index', ['tab' => 'devices'])
            ->with('success', "Mapped credential to {$member->full_name} ({$member->member_code}). Updated {$result['updated_logs']} log(s) and marked {$result['marked_attendance']} attendance record(s).");
    }

    public function deleteDevice(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $device = Device::where('tenant_id', $tenant->id)->findOrFail($id);
        $name = $device->name;
        $device->delete();

        ActivityLog::log('device_deleted', "Removed biometric device '{$name}'");

        return redirect()->route('app.settings.index', ['tab' => 'devices'])->with('success', "Biometric Device '{$name}' removed successfully.");
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $branchQuota = $this->featureGateService->checkQuota($tenant, 'branches');
        if (! $branchQuota['allowed']) {
            return back()->with('error', "Branch location limit reached ({$branchQuota['limit']} location(s) allowed on your current plan). Please upgrade your subscription to add more branch locations.")->withInput()->with('active_tab', 'branches');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'nullable|string|max:20',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'status' => 'nullable|in:ACTIVE,INACTIVE',
        ]);

        $code = ! empty($validated['code'])
            ? strtoupper(trim($validated['code']))
            : strtoupper(Str::slug(Str::substr($validated['name'], 0, 4)).rand(10, 99));

        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => trim($validated['name']),
            'code' => $code,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'state' => $validated['state'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'status' => $validated['status'] ?? 'ACTIVE',
            'is_main' => false,
        ]);

        // Auto-attach current gym owner to new branch
        $user = auth()->user();
        if ($user && $user->tenant_id === $tenant->id) {
            $user->branches()->syncWithoutDetaching([$branch->id]);
        }

        ActivityLog::log('branch_created', "Created new branch location '{$branch->name}' ({$branch->code})", $branch);

        return back()->with('success', "Branch '{$branch->name}' added successfully!")->with('active_tab', 'branches');
    }

    public function updateBranch(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branch = Branch::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:20',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'status' => 'required|in:ACTIVE,INACTIVE',
            'is_main' => 'nullable|boolean',
        ]);

        $isMain = $request->boolean('is_main');
        if ($isMain && ! $branch->is_main) {
            Branch::where('tenant_id', $tenant->id)->update(['is_main' => false]);
        }

        $branch->update([
            'name' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'state' => $validated['state'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'status' => $validated['status'],
            'is_main' => $isMain ? true : $branch->is_main,
        ]);

        ActivityLog::log('branch_updated', "Updated branch '{$branch->name}'", $branch);

        return back()->with('success', "Branch '{$branch->name}' updated successfully!")->with('active_tab', 'branches');
    }

    public function deleteBranch(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branch = Branch::where('tenant_id', $tenant->id)->findOrFail($id);

        if ($branch->is_main || $tenant->branches()->count() <= 1) {
            return back()->with('error', 'Cannot delete the primary/main branch location of your gym. Set another branch as main first.')->with('active_tab', 'branches');
        }

        $branchName = $branch->name;
        $branch->delete();

        ActivityLog::log('branch_deleted', "Deleted branch location '{$branchName}'");

        return back()->with('success', "Branch '{$branchName}' deleted successfully!")->with('active_tab', 'branches');
    }

    public function switchBranch(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $branch = Branch::where('tenant_id', $tenant->id)->findOrFail($id);

        if (! $this->featureGateService->isBranchAllowed($tenant, $branch->id)) {
            $quota = $this->featureGateService->checkQuota($tenant, 'branches');

            return back()->with('error', "Your current plan allows only {$quota['limit']} active branch(es). Please upgrade your subscription to switch to this branch.")->with('active_tab', 'branches');
        }

        session(['active_branch_id' => $branch->id]);
        TenantContext::setBranch($branch);

        return back()->with('success', "Switched active branch to '{$branch->name}'");
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'name' => 'nullable|string|max:150',
            'email' => 'nullable|email|max:150',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:10240',
            'logo_url' => 'nullable|string|max:500',
            'currency' => 'nullable|string|max:10',
            'timezone' => 'nullable|string|max:50',
            'gst_registered' => 'nullable',
            'gst_number' => 'nullable|string|max:50',
            'gst_rate' => 'nullable|numeric|min:0|max:100',
            'member_id_format' => 'nullable|in:coded,numeric',
            'member_id_prefix' => 'nullable|string|max:10',
            'member_id_padding' => 'nullable|integer|min:3|max:8',
            'app_welcome_message' => 'nullable|string|max:500',
            'allow_member_portal_checkin' => 'nullable',
            'operating_hours' => 'nullable|array',
        ]);

        $settings = $tenant->settings ?? [];

        if ($request->has('address')) {
            $newAddress = trim($request->address ?? '');
            $settings['address'] = $newAddress;
            if (! isset($settings['invoice']) || ! is_array($settings['invoice'])) {
                $settings['invoice'] = [];
            }
            $settings['invoice']['address'] = $newAddress;
            if ($tenant->mainBranch) {
                $tenant->mainBranch->update(['address' => $newAddress]);
            }
            $tenant->branches()->update(['address' => $newAddress]);
        }

        if ($request->has('gst_number')) {
            $settings['gst_number'] = trim($request->gst_number ?? '');
        }
        if ($request->has('gst_rate')) {
            $settings['gst_rate'] = (float) ($request->gst_rate ?? 18.0);
        }
        if ($request->has('gst_registered') || $request->input('tab') === 'general_gst') {
            $settings['gst_registered'] = $request->boolean('gst_registered');
        }

        if ($request->has('member_id_format')) {
            $settings['member_id_format'] = $request->input('member_id_format', 'coded');
        }
        if ($request->has('member_id_prefix')) {
            $settings['member_id_prefix'] = strtoupper(trim($request->input('member_id_prefix', 'GYM')));
        }
        if ($request->has('member_id_padding')) {
            $settings['member_id_padding'] = (int) $request->input('member_id_padding', 4);
        }

        if ($request->has('operating_hours')) {
            $settings['operating_hours'] = $request->input('operating_hours');
        }

        if ($request->has('app_welcome_message')) {
            $settings['app_welcome_message'] = trim($request->app_welcome_message ?? '');
        }
        if ($request->has('allow_member_portal_checkin')) {
            $settings['allow_member_portal_checkin'] = $request->boolean('allow_member_portal_checkin');
        }

        // Handle Gym Custom SMTP Settings
        if ($request->has('smtp') || $request->input('active_tab') === 'email_smtp') {
            $existingSmtp = $settings['smtp'] ?? [];
            $settings['smtp'] = [
                'enabled' => $request->boolean('smtp_enabled'),
                'mail_host' => trim($request->input('mail_host') ?? ''),
                'mail_port' => (int) ($request->input('mail_port') ?? 587),
                'mail_encryption' => $request->input('mail_encryption', 'tls'),
                'mail_username' => trim($request->input('mail_username') ?? ''),
                'mail_password' => $request->filled('mail_password') ? $request->input('mail_password') : ($existingSmtp['mail_password'] ?? ''),
                'mail_from_address' => trim($request->input('mail_from_address') ?? ''),
                'mail_from_name' => trim($request->input('mail_from_name') ?? ''),
            ];
        }

        // Handle Gym Invoice & Receipt Template Settings
        if ($request->has('invoice') || $request->input('active_tab') === 'invoice_settings') {
            $existingInvoice = $settings['invoice'] ?? [];
            $defaultPrefix = '#' . strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $tenant->name) ?: 'INV', 0, 3)) . '-';
            $invoiceData = [
                'title' => trim($request->input('invoice_title', 'TAX INVOICE')),
                'prefix' => trim($request->input('invoice_prefix', $defaultPrefix)),
                'gym_name' => trim($request->input('invoice_gym_name', $tenant->name)),
                'address' => trim($request->input('invoice_address', '')),
                'phone' => trim($request->input('invoice_phone', $tenant->phone ?? '')),
                'email' => trim($request->input('invoice_email', $tenant->email ?? '')),
                'website' => trim($request->input('invoice_website', $tenant->website ?? '')),
                'gstin' => trim($request->input('invoice_gstin', '')),
                'status_text' => trim($request->input('invoice_status_text', 'PAID IN FULL')),
                'verification_text' => trim($request->input('invoice_verification_text', 'Verified & Recorded')),
                'terms' => trim($request->input('invoice_terms', '')),
                'thank_you' => trim($request->input('invoice_thank_you', 'Thank you for training with ' . $tenant->name . '!')),
                'helpline' => trim($request->input('invoice_helpline', $tenant->phone ?? '')),
                'footer_email' => trim($request->input('invoice_footer_email', $tenant->email ?? '')),
                'footer_web' => trim($request->input('invoice_footer_web', $tenant->website ?? '')),
                'tagline' => trim($request->input('invoice_tagline', '')),
                'seal_text' => trim($request->input('invoice_seal_text', 'Authorized Signature / Seal')),
                'signatory_name' => trim($request->input('invoice_signatory_name', '')),
                'seal_url' => $request->boolean('remove_invoice_seal') ? null : ($existingInvoice['seal_url'] ?? null),
                'signature_url' => $request->boolean('remove_invoice_signature') ? null : ($existingInvoice['signature_url'] ?? null),
            ];

            // 1. Handle Custom Seal / Stamp Image Upload
            if ($request->hasFile('invoice_seal')) {
                $path = $this->imageOptimizerService->optimizeAndStore($request->file('invoice_seal'), 'seals', 800, 85);
                $invoiceData['seal_url'] = asset('storage/'.$path);
            }

            // 2. Handle Custom Authorized Signature Image Upload
            if ($request->hasFile('invoice_signature')) {
                $path = $this->imageOptimizerService->optimizeAndStore($request->file('invoice_signature'), 'signatures', 800, 85);
                $invoiceData['signature_url'] = asset('storage/'.$path);
            }

            $settings['invoice'] = $invoiceData;
        }

        // Handle Logo Upload
        if ($request->hasFile('logo')) {
            $path = $this->imageOptimizerService->optimizeAndStore($request->file('logo'), 'logos', 800, 85);
            $tenant->logo_url = asset('storage/'.$path);
        } elseif ($request->filled('logo_url')) {
            $tenant->logo_url = trim($request->logo_url);
        }

        if ($request->filled('name')) {
            $tenant->name = trim($request->name);
            if (empty($settings['invoice']['gym_name'])) {
                $settings['invoice']['gym_name'] = $tenant->name;
            }
        }
        if ($request->has('email')) {
            $tenant->email = trim($request->email ?? '');
            if (empty($settings['invoice']['email'])) {
                $settings['invoice']['email'] = $tenant->email;
            }
        }
        if ($request->has('phone')) {
            $tenant->phone = trim($request->phone ?? '');
            if (empty($settings['invoice']['phone'])) {
                $settings['invoice']['phone'] = $tenant->phone;
            }
        }
        if ($request->filled('currency')) {
            $tenant->currency = trim($request->currency);
        }
        if ($request->filled('timezone')) {
            $tenant->timezone = trim($request->timezone);
        }

        $tenant->settings = $settings;
        $tenant->save();

        ActivityLog::log('settings_updated', "Updated gym business settings for {$tenant->name}", $tenant);

        $activeTab = $request->input('active_tab', 'business_info');

        return back()->with('success', 'Settings updated successfully!')->with('active_tab', $activeTab);
    }

    public function sendGymTestEmail(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $request->validate([
            'test_email' => 'required|email',
        ]);

        $smtpConfig = TenantMailService::getTenantSmtpConfig($tenant);

        if (! $smtpConfig || empty($smtpConfig['host'])) {
            return back()->with('error', 'Please configure and enable your gym SMTP settings first before sending a test email.')->with('active_tab', 'email_smtp');
        }

        try {
            TenantMailService::testTenantSmtp($tenant, $request->test_email, $smtpConfig);
            ActivityLog::log('gym_test_email_sent', "Gym {$tenant->name} sent test verification email to {$request->test_email}", $tenant);

            return back()->with('success', "Test email successfully sent from {$smtpConfig['host']} to {$request->test_email}! Check your inbox/spam folder.")->with('active_tab', 'email_smtp');
        } catch (\Throwable $e) {
            return back()->with('error', 'SMTP Connection Failed: '.$e->getMessage())->with('active_tab', 'email_smtp');
        }
    }

    public function saveThemeSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => 'nullable|string',
            'accent' => 'nullable|string',
            'sidebarCaption' => 'nullable|boolean',
            'direction' => 'nullable|string',
            'layoutWidth' => 'nullable|string',
            'fontFamily' => 'nullable|string',
            'fontSize' => 'nullable|string',
        ]);

        $user = auth()->user();

        if ($user->isSuperAdmin()) {
            Setting::setGlobal('admin_theme_settings', $validated, 'json');
        } elseif ($user->tenant_id) {
            Setting::set('theme_settings', $validated, 'json', $user->tenant_id);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Theme settings saved successfully!',
            'theme' => $validated,
        ]);
    }

    // Staff & Team Management (for Gym Owners & Managers)
    public function staff(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $query = User::where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin'])
            ->whereDoesntHave('memberProfile')
            ->with(['branches', 'trainerProfile'])
            ->latest('id');

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%");
            });
        }

        if ($request->filled('role') && $request->role !== 'all') {
            $query->where('role', $request->role);
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $staffMembers = $query->paginate(15)->withQueryString();

        // Aggregates (excluding gym members and super admin)
        $allTenantUsers = User::where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin'])
            ->whereDoesntHave('memberProfile')
            ->get();
        $totalStaff = $allTenantUsers->count();
        $activeStaff = $allTenantUsers->where('status', 'ACTIVE')->count();
        $managerStaff = $allTenantUsers->whereIn('role', ['gym_manager', 'receptionist', 'sales'])->count();
        $trainerStaff = $allTenantUsers->where('role', 'trainer')->count();
        $totalMonthlySalary = $allTenantUsers->sum(function ($u) {
            $salary = $u->metadata['monthly_salary'] ?? 0;

            return is_numeric($salary) ? (float) $salary : 0;
        });

        $branches = $tenant->branches ?? Branch::all();
        $roles = Role::where('tenant_id', $tenant->id)->orderBy('display_name')->get();
        $staffQuota = $this->featureGateService->checkQuota($tenant, 'staff');
        $hikvisionDevicesCount = Device::where('tenant_id', $tenant->id)
            ->whereIn('type', ['hikvision_facial', 'hikvision_turnstile'])
            ->count();

        return view('app.staff.index', compact(
            'staffMembers',
            'branches',
            'roles',
            'totalStaff',
            'activeStaff',
            'managerStaff',
            'trainerStaff',
            'totalMonthlySalary',
            'staffQuota',
            'hikvisionDevicesCount'
        ));
    }

    public function storeStaff(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $staffQuota = $this->featureGateService->checkQuota($tenant, 'staff');
        if (! $staffQuota['allowed']) {
            return back()->with('error', "Staff limit reached ({$staffQuota['limit']} Staff/Trainers allowed on your current plan). Please upgrade your subscription to add more staff.")->withInput();
        }

        $allowedRoles = array_unique(array_merge(
            ['gym_manager', 'receptionist', 'trainer'],
            Role::where('tenant_id', $tenant->id)->whereNotIn('name',['gym_owner','super_admin','member'])->pluck('name')->toArray()
        ));

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'nullable|email|max:150|unique:users,email',
            'phone' => 'required|string|max:30',
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            'status' => 'required|in:ACTIVE,INACTIVE,SUSPENDED',
            'can_login' => 'nullable|boolean',
            'password' => 'nullable|string|min:6',
            'employee_id' => 'nullable|string|max:50',
            'device_emp_no' => 'nullable|string|max:50',
            'maid_id' => 'nullable|string|max:50',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'employee_category' => 'nullable|string|max:50',
            'joining_date' => 'nullable|date',
            'monthly_salary' => 'nullable|numeric|min:0',
            'monthly_sales_target' => 'nullable|numeric|min:0',
            'monthly_admissions_target' => 'nullable|integer|min:0',
            'payout_type' => 'nullable|string|max:50',
            'weekly_off_mode' => 'nullable|in:fixed,rotational,none',
            'can_review_staff_schedule' => 'sometimes|boolean',
            'weekly_off_days' => 'nullable|array|max:6',
            'weekly_off_days.*' => 'integer|between:0,6|distinct',
            'gender' => 'nullable|string|max:20',
            'dob' => 'nullable|date',
            'anniversary' => 'nullable|date',
            'pan_card' => 'nullable|string|max:50',
            'bank_account_no' => 'nullable|string|max:50',
            'bank_ifsc' => 'nullable|string|max:50',
            'bank_name' => 'nullable|string|max:100',
            'upi_id' => 'nullable|string|max:100',
            'branches' => 'nullable|array',
            'branches.*' => 'exists:branches,id',
            'address' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
        ]);

        abort_if(array_key_exists('can_review_staff_schedule', $validated) && !$request->user()->isGymOwner(),403);
        $canLogin = $request->boolean('can_login', true);

        // Prevent concurrent double submission
        $existingRecentUser = User::where('tenant_id', $tenant->id)
            ->where('phone', $validated['phone'])
            ->where('name', $validated['name'])
            ->where('created_at', '>=', now()->subSeconds(6))
            ->first();

        if ($existingRecentUser) {
            return redirect()->route('app.staff.index')->with('success', "Staff member '{$validated['name']}' added successfully!");
        }

        $empId = ! empty($validated['employee_id']) ? $validated['employee_id'] : ('EMP'.str_pad((User::where('tenant_id', $tenant->id)->count() + 1), 3, '0', STR_PAD_LEFT));

        $metadata = [
            'employee_id' => $empId,
            'device_emp_no' => $validated['device_emp_no'] ?? null,
            'maid_id' => $validated['maid_id'] ?? null,
            'designation' => $validated['designation'] ?? null,
            'department' => $validated['department'] ?? null,
            'employee_category' => $validated['employee_category'] ?? null,
            'joining_date' => $validated['joining_date'] ?? null,
            'monthly_salary' => $validated['monthly_salary'] ?? null,
            'monthly_sales_target' => $validated['monthly_sales_target'] ?? 0,
            'monthly_admissions_target' => $validated['monthly_admissions_target'] ?? 0,
            'payout_type' => $validated['payout_type'] ?? null,
            'can_review_staff_schedule' => $validated['role'] === 'trainer' && $request->user()->isGymOwner() && $request->boolean('can_review_staff_schedule'),
            'weekly_off_mode' => $validated['weekly_off_mode'] ?? 'none',
            'weekly_off_days' => ($validated['weekly_off_mode'] ?? 'none') === 'fixed' ? array_map('intval', $validated['weekly_off_days'] ?? []) : [],
            'gender' => $validated['gender'] ?? null,
            'dob' => $validated['dob'] ?? null,
            'anniversary' => $validated['anniversary'] ?? null,
            'pan_card' => $validated['pan_card'] ?? null,
            'bank_account_no' => $validated['bank_account_no'] ?? null,
            'bank_ifsc' => strtoupper(trim($validated['bank_ifsc'] ?? '')) ?: null,
            'bank_name' => $validated['bank_name'] ?? null,
            'upi_id' => $validated['upi_id'] ?? null,
            'address' => $validated['address'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'can_login' => $canLogin,
        ];

        $pwd = ! empty($validated['password']) ? Hash::make($validated['password']) : Hash::make(Str::random(12));

        $user = User::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'],
            'role' => $validated['role'],
            'status' => $validated['status'],
            'password' => $pwd,
            'metadata' => $metadata,
        ]);

        if (! empty($validated['branches'])) {
            $user->branches()->sync($validated['branches']);
        }

        // Sync role_user pivot
        $roleModel = Role::where('tenant_id', $tenant->id)->where('name', $validated['role'])->first();
        if ($roleModel) {
            $user->roles()->sync([$roleModel->id]);
        }

        // Auto-create monthly sales target if set
        if (!empty($validated['monthly_sales_target']) || !empty($validated['monthly_admissions_target'])) {
            \App\Models\StaffSalesTarget::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'user_id' => $user->id,
                    'period_key' => now()->format('Y-m'),
                    'start_date' => now()->startOfMonth()->toDateString(),
                    'end_date' => now()->endOfMonth()->toDateString(),
                ],
                [
                    'period_type' => 'monthly',
                    'target_revenue' => $validated['monthly_sales_target'] ?? 0,
                    'target_admissions' => $validated['monthly_admissions_target'] ?? 0,
                    'created_by_user_id' => Auth::id(),
                ]
            );
        }

        // If trainer role, auto-create or link Trainer record
        if ($validated['role'] === 'trainer') {
            $nameParts = explode(' ', $validated['name'], 2);
            $trainer = Trainer::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($validated) {
                    $q->where('phone', $validated['phone']);
                    if (! empty($validated['email'])) {
                        $q->orWhere('email', $validated['email']);
                    }
                })
                ->first();

            if ($trainer) {
                $trainer->update([
                    'user_id' => $user->id,
                    'first_name' => $nameParts[0],
                    'last_name' => $nameParts[1] ?? '',
                    'email' => $validated['email'] ?? $trainer->email,
                    'phone' => $validated['phone'],
                    'salary' => $validated['monthly_salary'] ?? $trainer->salary,
                    'salary_type' => $validated['payout_type'] ?? $trainer->salary_type,
                    'joining_date' => $validated['joining_date'] ?? $trainer->joining_date,
                    'specialization' => ($validated['designation'] ?? null) ?: ($trainer->specialization ?: 'Fitness Coach'),
                    'status' => $validated['status'],
                ]);
            } else {
                Trainer::create([
                    'tenant_id' => $tenant->id,
                    'user_id' => $user->id,
                    'first_name' => $nameParts[0],
                    'last_name' => $nameParts[1] ?? '',
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'],
                    'salary' => $validated['monthly_salary'] ?? 0.00,
                    'salary_type' => $validated['payout_type'] ?? 'Fixed Monthly',
                    'joining_date' => $validated['joining_date'] ?? now()->toDateString(),
                    'specialization' => ($validated['designation'] ?? null) ?: 'Fitness Coach',
                    'status' => $validated['status'],
                    'branch_id' => ! empty($validated['branches']) ? $validated['branches'][0] : null,
                ]);
            }
        }

        ActivityLog::log('staff_created', "Added new staff member '{$user->name}' ({$empId}) with role '{$user->role}'");

        return back()->with('success', "Staff member '{$user->name}' ({$empId}) added successfully!");
    }

    public function updateStaff(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = User::where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin'])
            ->whereDoesntHave('memberProfile')
            ->findOrFail($id);

        $allowedRoles = array_unique(array_merge(
            [$user->role, 'gym_manager', 'receptionist', 'trainer'],
            Role::where('tenant_id', $tenant->id)->whereNotIn('name',['gym_owner','super_admin','member'])->pluck('name')->toArray()
        ));

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'nullable|email|max:150|unique:users,email,'.$user->id,
            'phone' => 'required|string|max:30',
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            'status' => 'required|in:ACTIVE,INACTIVE,SUSPENDED',
            'can_login' => 'nullable|boolean',
            'password' => 'nullable|string|min:6',
            'employee_id' => 'nullable|string|max:50',
            'device_emp_no' => 'nullable|string|max:50',
            'maid_id' => 'nullable|string|max:50',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'employee_category' => 'nullable|string|max:50',
            'joining_date' => 'nullable|date',
            'monthly_salary' => 'nullable|numeric|min:0',
            'monthly_sales_target' => 'nullable|numeric|min:0',
            'monthly_admissions_target' => 'nullable|integer|min:0',
            'payout_type' => 'nullable|string|max:50',
            'weekly_off_mode' => 'nullable|in:fixed,rotational,none',
            'can_review_staff_schedule' => 'sometimes|boolean',
            'weekly_off_days' => 'nullable|array|max:6',
            'weekly_off_days.*' => 'integer|between:0,6|distinct',
            'gender' => 'nullable|string|max:20',
            'dob' => 'nullable|date',
            'anniversary' => 'nullable|date',
            'pan_card' => 'nullable|string|max:50',
            'bank_account_no' => 'nullable|string|max:50',
            'bank_ifsc' => 'nullable|string|max:50',
            'bank_name' => 'nullable|string|max:100',
            'upi_id' => 'nullable|string|max:100',
            'branches' => 'nullable|array',
            'branches.*' => 'exists:branches,id',
            'address' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
        ]);

        abort_if(array_key_exists('can_review_staff_schedule', $validated) && !$request->user()->isGymOwner(),403);
        $canLogin = $request->boolean('can_login', true);
        $currentMeta = $user->metadata ?? [];
        $empId = ! empty($validated['employee_id']) ? $validated['employee_id'] : ($currentMeta['employee_id'] ?? ('EMP'.str_pad($user->id, 3, '0', STR_PAD_LEFT)));

        $metadata = array_merge($currentMeta, [
            'employee_id' => $empId,
            'device_emp_no' => $validated['device_emp_no'] ?? null,
            'maid_id' => $validated['maid_id'] ?? null,
            'designation' => $validated['designation'] ?? null,
            'department' => $validated['department'] ?? null,
            'employee_category' => $validated['employee_category'] ?? null,
            'joining_date' => $validated['joining_date'] ?? null,
            'monthly_salary' => $validated['monthly_salary'] ?? null,
            'monthly_sales_target' => $validated['monthly_sales_target'] ?? 0,
            'monthly_admissions_target' => $validated['monthly_admissions_target'] ?? 0,
            'payout_type' => $validated['payout_type'] ?? null,
            'weekly_off_mode' => $validated['weekly_off_mode'] ?? 'none',
            'weekly_off_days' => ($validated['weekly_off_mode'] ?? 'none') === 'fixed' ? array_map('intval', $validated['weekly_off_days'] ?? []) : [],
            'gender' => $validated['gender'] ?? null,
            'dob' => $validated['dob'] ?? null,
            'anniversary' => $validated['anniversary'] ?? null,
            'pan_card' => $validated['pan_card'] ?? null,
            'bank_account_no' => $validated['bank_account_no'] ?? null,
            'bank_ifsc' => strtoupper(trim($validated['bank_ifsc'] ?? '')) ?: null,
            'bank_name' => $validated['bank_name'] ?? null,
            'upi_id' => $validated['upi_id'] ?? null,
            'address' => $validated['address'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'can_login' => $canLogin,
        ]);

        if ($validated['role'] !== 'trainer' || $user->role !== 'trainer') {
            $metadata['can_review_staff_schedule'] = false;
        }
        if ($request->user()->isGymOwner() && array_key_exists('can_review_staff_schedule', $validated)) {
            $metadata['can_review_staff_schedule'] = $validated['role'] === 'trainer' && $request->boolean('can_review_staff_schedule');
        }

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'status' => $validated['status'],
            'metadata' => $metadata,
        ];

        // Do not change role of primary gym owner
        if ($user->role !== 'gym_owner') {
            $updateData['role'] = $validated['role'];
        }

        if (! empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);

        if (isset($validated['branches'])) {
            $user->branches()->sync($validated['branches']);
        }

        // Sync role_user pivot
        $roleModel = Role::where('tenant_id', $tenant->id)->where('name', $validated['role'])->first();
        if ($roleModel) {
            $user->roles()->sync([$roleModel->id]);
        }

        // Auto-create monthly sales target if set
        if (!empty($validated['monthly_sales_target']) || !empty($validated['monthly_admissions_target'])) {
            \App\Models\StaffSalesTarget::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'user_id' => $user->id,
                    'period_key' => now()->format('Y-m'),
                    'start_date' => now()->startOfMonth()->toDateString(),
                    'end_date' => now()->endOfMonth()->toDateString(),
                ],
                [
                    'period_type' => 'monthly',
                    'target_revenue' => $validated['monthly_sales_target'] ?? 0,
                    'target_admissions' => $validated['monthly_admissions_target'] ?? 0,
                    'created_by_user_id' => Auth::id(),
                ]
            );
        }

        // Sync linked Trainer if user is a trainer
        if ($user->role === 'trainer') {
            $nameParts = explode(' ', $user->name, 2);
            $trainer = Trainer::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->orWhere('phone', $user->phone);
                    if ($user->email) {
                        $q->orWhere('email', $user->email);
                    }
                })
                ->first();

            if ($trainer) {
                $trainer->update([
                    'user_id' => $user->id,
                    'first_name' => $nameParts[0],
                    'last_name' => $nameParts[1] ?? '',
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'salary' => $validated['monthly_salary'] ?? $trainer->salary,
                    'salary_type' => $validated['payout_type'] ?? $trainer->salary_type,
                    'joining_date' => $validated['joining_date'] ?? $trainer->joining_date,
                    'specialization' => ($validated['designation'] ?? null) ?: ($trainer->specialization ?: 'Fitness Coach'),
                    'status' => $user->status,
                ]);
            }
        }

        ActivityLog::log('staff_updated', "Updated staff member details for '{$user->name}'");

        return back()->with('success', "Staff member '{$user->name}' updated successfully!");
    }

    public function deleteStaff(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = User::where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin'])
            ->whereDoesntHave('memberProfile')
            ->findOrFail($id);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own logged-in account.');
        }

        if ($user->role === 'gym_owner') {
            return back()->with('error', 'The primary Gym Owner account cannot be deleted.');
        }

        $name = $user->name;

        // If user is a trainer, also delete linked Trainer record
        if ($user->role === 'trainer') {
            Trainer::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->orWhere('phone', $user->phone);
                })
                ->delete();
        }

        $user->delete();

        ActivityLog::log('staff_deleted', "Deleted staff member '{$name}'");

        return back()->with('success', "Staff member '{$name}' deleted successfully.");
    }

    public function toggleStaffStatus(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = User::where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin'])
            ->whereDoesntHave('memberProfile')
            ->findOrFail($id);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot change the status of your own account.');
        }

        $newStatus = $user->status === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE';
        $user->update(['status' => $newStatus]);

        if ($user->role === 'trainer') {
            Trainer::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->orWhere('phone', $user->phone);
                })
                ->update(['status' => $newStatus]);
        }

        ActivityLog::log('staff_status_changed', "Changed status of staff '{$user->name}' to {$newStatus}");

        return back()->with('success', "Status for '{$user->name}' changed to {$newStatus}.");
    }

    public function toggleStaffBiometricAccess(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = User::where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin', 'gym_owner'])
            ->whereDoesntHave('memberProfile')
            ->findOrFail($id);

        $meta = $user->metadata ?? [];
        $employeeNo = trim((string) ($meta['device_emp_no'] ?? $user->attendance_machine_id ?? ''));
        if ($employeeNo === '') {
            return back()->with('error', 'Set the staff member\'s Biometric / Device ID in Edit Staff first.');
        }

        $branchIds = $user->branches()->pluck('branches.id')->all();
        $devices = Device::where('tenant_id', $tenant->id)
            ->whereIn('type', ['hikvision_facial', 'hikvision_turnstile'])
            ->when(! empty($branchIds), fn ($q) => $q->where(function ($sub) use ($branchIds) {
                $sub->whereIn('branch_id', $branchIds)->orWhereNull('branch_id');
            }))
            ->get();

        if ($devices->isEmpty()) {
            return back()->with('error', 'No Hikvision access device is registered for this branch.');
        }

        $currentlyBlocked = (bool) ($meta['biometric_access_blocked'] ?? false);
        $block = $request->filled('action')
            ? $request->input('action') === 'block'
            : ! $currentlyBlocked;

        $action = $block ? 'block' : 'unblock';
        $meta['biometric_access_blocked'] = $block;

        DB::transaction(function () use ($tenant, $user, $meta, $devices, $employeeNo, $block, $action): void {
            $user->update(['metadata' => $meta]);

            if ($user->trainerProfile) {
                $user->trainerProfile->update(['biometric_access_blocked' => $block]);
            }

            foreach ($devices as $device) {
                \App\Models\DeviceAccessCommand::create([
                    'tenant_id' => $tenant->id,
                    'device_id' => $device->id,
                    'trainer_id' => $user->trainerProfile?->id,
                    'employee_no' => $employeeNo,
                    'action' => $action,
                    'status' => 'pending',
                    'requested_by_user_id' => auth()->id(),
                ]);
            }
        });

        ActivityLog::log(
            $block ? 'staff_biometric_blocked' : 'staff_biometric_unblocked',
            ($block ? 'Queued machine access block' : 'Queued machine access unblock')." for staff {$user->name} (ID: {$employeeNo}) across {$devices->count()} Hikvision device(s)",
            $user
        );

        return back()->with('success', $block
            ? "Door access block queued for {$user->name}. Mac Mini sync will apply it within 30 seconds."
            : "Door access unblock queued for {$user->name}. Mac Mini sync will restore access within 30 seconds.");
    }

    public function resetStaffPassword(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = User::where('tenant_id', $tenant->id)
            ->whereNotIn('role', ['member', 'super_admin'])
            ->whereDoesntHave('memberProfile')
            ->findOrFail($id);

        $validated = $request->validate([
            'password' => 'required|string|min:6',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        ActivityLog::log('staff_password_reset', "Reset password for staff member '{$user->name}'");

        return back()->with('success', "Password for '{$user->name}' updated successfully!");
    }

    /**
     * Roles & Permission Matrix Management
     */
    public function roles(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        // Ensure default tenant roles exist
        $tenantService = app(TenantService::class);
        $tenantService->createDefaultTenantRoles($tenant);

        // Ensure all system permissions and default role bindings are auto-synced
        PermissionSeeder::sync();

        $roles = Role::where('tenant_id', $tenant->id)
            ->with(['permissions', 'users'])
            ->get();

        // Calculate staff count for each role (excluding gym members and super admin)
        foreach ($roles as $r) {
            $r->staff_count = User::where('tenant_id', $tenant->id)
                ->whereNotIn('role', ['member', 'super_admin'])
                ->whereDoesntHave('memberProfile')
                ->where(function ($q) use ($r) {
                    $q->where('role', $r->name)
                        ->orWhereHas('roles', function ($rq) use ($r) {
                            $rq->where('roles.id', $r->id);
                        });
                })->count();
        }

        $permissionGroups = PermissionSeeder::getPermissionsGrouped();
        $permFeatureMap = PermissionSeeder::getPermissionFeatureMap();

        // Filter permission groups to only include features enabled in tenant's active SaaS plan
        $filteredPermissionGroups = [];
        foreach ($permissionGroups as $groupKey => $groupData) {
            $allowedPerms = [];
            foreach ($groupData['permissions'] as $p) {
                $featureCode = $permFeatureMap[$p['name']] ?? null;
                if ($featureCode === null || $this->featureGateService->hasFeature($tenant, $featureCode)) {
                    $allowedPerms[] = $p;
                }
            }

            if (! empty($allowedPerms)) {
                $groupData['permissions'] = $allowedPerms;
                $filteredPermissionGroups[$groupKey] = $groupData;
            }
        }

        $allPermissions = Permission::all()->keyBy('name');
        $permissionGroups = $filteredPermissionGroups;

        return view('app.roles.index', compact('roles', 'permissionGroups', 'allPermissions', 'tenant'));
    }

    /**
     * Store new custom role
     */
    public function storeRole(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->isGymOwner(),403);
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'display_name' => 'required|string|max:100',
            'name' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:255',
        ]);

        $name = ! empty($validated['name']) ? Str::slug($validated['name'], '_') : Str::slug($validated['display_name'], '_');

        if (!$name || in_array($name,['gym_owner','super_admin','member','gym_manager','receptionist','trainer'],true)) return back()->with('error','This role identifier is reserved.');
        if (Role::where('tenant_id', $tenant->id)->where('name', $name)->exists()) {
            return back()->with('error', "A role with the identifier '{$name}' already exists.");
        }

        $role = Role::create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'display_name' => trim($validated['display_name']),
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            'is_system' => false,
        ]);

        ActivityLog::log('role_created', "Created custom role '{$role->display_name}' ({$role->name})", $role);

        return redirect()->route('app.roles.index')->with('success', "Custom role '{$role->display_name}' created successfully!");
    }

    /**
     * Update role details
     */
    public function updateRole(Request $request, int $id): RedirectResponse
    {
        abort_unless(auth()->user()->isGymOwner(),403);
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $role = Role::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'display_name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        $role->update([
            'display_name' => trim($validated['display_name']),
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
        ]);

        ActivityLog::log('role_updated', "Updated role '{$role->display_name}'", $role);

        return redirect()->route('app.roles.index')->with('success', "Role '{$role->display_name}' updated successfully!");
    }

    /**
     * Delete custom role
     */
    public function deleteRole(int $id): RedirectResponse
    {
        abort_unless(auth()->user()->isGymOwner(),403);
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $role = Role::where('tenant_id', $tenant->id)->findOrFail($id);

        if ($role->is_system) {
            return back()->with('error', 'System default roles cannot be deleted.');
        }

        if (User::where('tenant_id',$tenant->id)->where('role',$role->name)->exists() || $role->users()->exists()) return back()->with('error','Reassign staff before deleting this role.');
        $name = $role->display_name;
        $role->permissions()->detach();
        $role->delete();

        ActivityLog::log('role_deleted', "Deleted custom role '{$name}'");

        return redirect()->route('app.roles.index')->with('success', "Custom role '{$name}' deleted successfully.");
    }

    /**
     * Update entire permission matrix
     */
    public function updatePermissionMatrix(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->isGymOwner(),403);
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $validated = $request->validate(['role_id'=>'required|integer','matrix'=>'nullable|array','matrix.*'=>'array','matrix.*.*'=>'integer']);
        $matrix = $validated['matrix'] ?? [];
        $selectedRoleId = $validated['role_id'];

        $tenantRoles = Role::where('tenant_id', $tenant->id)->whereNotIn('name',['gym_owner','super_admin','member'])->whereKey($selectedRoleId)->get();
        abort_if($tenantRoles->isEmpty(),404);
        $permFeatureMap = PermissionSeeder::getPermissionFeatureMap();
        $allPerms = Permission::all()->keyBy('id');

        // Determine which permissions are allowed under tenant's current plan
        $allowedPermIds = [];
        foreach ($allPerms as $perm) {
            $featureCode = $permFeatureMap[$perm->name] ?? null;
            if ($featureCode === null || $this->featureGateService->hasFeature($tenant, $featureCode)) {
                $allowedPermIds[] = $perm->id;
            }
        }

        DB::transaction(function () use ($tenantRoles,$matrix,$allowedPermIds) {
        foreach ($tenantRoles as $role) {
            $submittedPermIds = isset($matrix[$role->id]) && is_array($matrix[$role->id]) ? $matrix[$role->id] : [];

            // Filter submitted permissions to only those allowed in tenant's plan
            $submittedAllowedPermIds = array_values(array_intersect(array_map('intval', $submittedPermIds), $allowedPermIds));

            // Keep permissions for features outside current plan
            $existingHiddenPermIds = $role->permissions()
                ->whereNotIn('permissions.id', $allowedPermIds)
                ->pluck('permissions.id')
                ->all();

            $finalPermIds = array_unique(array_merge($submittedAllowedPermIds, $existingHiddenPermIds));
            $role->permissions()->sync($finalPermIds);
        }
        });

        ActivityLog::log('permission_matrix_updated', 'Updated role permissions matrix');

        return redirect()->route('app.roles.index')->with('success', 'Permission matrix updated and saved successfully!');
    }

    public function services(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $services = GymService::where('tenant_id', $tenant->id)->latest()->get();
        $allBookings = GymServiceBooking::where('tenant_id', $tenant->id)
            ->with(['member', 'service'])
            ->latest('booking_date')
            ->latest('id')
            ->paginate(20);

        $bookingRequests = GymServiceBooking::where('tenant_id', $tenant->id)
            ->where('status', 'pending')
            ->with(['member', 'service'])
            ->latest()
            ->get();

        $members = Member::where('status', 'ACTIVE')->orderBy('first_name')->get();

        return view('app.services.index', compact('services', 'allBookings', 'bookingRequests', 'members'));
    }

    public function storeService(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'duration_minutes' => 'nullable|integer|min:0',
            'timeslot_availability' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|in:active,inactive',
            'is_visible_in_portal' => 'nullable',
            'is_locker_service' => 'nullable',
            'is_session_countable' => 'nullable',
            'session_count' => 'nullable|integer|min:1',
        ]);

        $service = GymService::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'amount' => $validated['amount'],
            'duration_minutes' => $validated['duration_minutes'] ?? 60,
            'timeslot_availability' => $validated['timeslot_availability'] ?? null,
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'] ?? 'active',
            'is_visible_in_portal' => $request->boolean('is_visible_in_portal', true),
            'is_locker_service' => $request->boolean('is_locker_service', false),
            'is_session_countable' => $request->boolean('is_session_countable', false),
            'session_count' => $request->boolean('is_session_countable') ? (int) ($validated['session_count'] ?? 1) : 1,
        ]);

        ActivityLog::log('service_created', "Created gym service '{$service->name}'", $service);

        return back()->with('success', "Service '{$service->name}' added successfully!");
    }

    public function updateService(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $service = GymService::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'duration_minutes' => 'nullable|integer|min:0',
            'timeslot_availability' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|in:active,inactive',
            'is_visible_in_portal' => 'nullable',
            'is_locker_service' => 'nullable',
            'is_session_countable' => 'nullable',
            'session_count' => 'nullable|integer|min:1',
        ]);

        $service->update([
            'name' => $validated['name'],
            'amount' => $validated['amount'],
            'duration_minutes' => $validated['duration_minutes'] ?? 60,
            'timeslot_availability' => $validated['timeslot_availability'] ?? null,
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'] ?? 'active',
            'is_visible_in_portal' => $request->boolean('is_visible_in_portal', false),
            'is_locker_service' => $request->boolean('is_locker_service', false),
            'is_session_countable' => $request->boolean('is_session_countable', false),
            'session_count' => $request->boolean('is_session_countable') ? (int) ($validated['session_count'] ?? 1) : 1,
        ]);

        ActivityLog::log('service_updated', "Updated gym service '{$service->name}'", $service);

        return back()->with('success', "Service '{$service->name}' updated successfully!");
    }

    public function toggleServiceVisibility(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $service = GymService::where('tenant_id', $tenant->id)->findOrFail($id);

        $service->update([
            'is_visible_in_portal' => ! $service->is_visible_in_portal,
        ]);

        $state = $service->is_visible_in_portal ? 'Visible in portal' : 'Hidden from portal';
        ActivityLog::log('service_visibility_changed', "Changed visibility of service '{$service->name}' to {$state}");

        return back()->with('success', "Service '{$service->name}' is now {$state}.");
    }

    public function deleteService(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $service = GymService::where('tenant_id', $tenant->id)->findOrFail($id);

        $name = $service->name;
        $service->delete();

        ActivityLog::log('service_deleted', "Deleted gym service '{$name}'");

        return back()->with('success', "Service '{$name}' deleted successfully.");
    }

    public function storeServiceBooking(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'gym_service_id' => 'required|exists:gym_services,id',
            'booking_date' => 'nullable|date',
            'booking_time' => 'nullable|string',
            'amount_paid' => 'nullable|numeric|min:0',
            'locker_number' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
        ]);

        $service = GymService::findOrFail($validated['gym_service_id']);
        $totalSessions = $service->is_session_countable ? max(1, $service->session_count) : 1;
        $amountPaid = isset($validated['amount_paid']) ? (float) $validated['amount_paid'] : (float) $service->amount;

        $bookingMember = Member::where('tenant_id', $tenant->id)->findOrFail($validated['member_id']);
        $booking = GymServiceBooking::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $bookingMember->branch_id,
            'paid_at' => $amountPaid > 0 ? now() : null,
            'member_id' => $validated['member_id'],
            'gym_service_id' => $validated['gym_service_id'],
            'booking_date' => $validated['booking_date'] ?? now()->toDateString(),
            'booking_time' => ! empty($validated['booking_time']) ? $validated['booking_time'] : null,
            'amount_paid' => $amountPaid,
            'total_sessions' => $totalSessions,
            'sessions_left' => $totalSessions,
            'locker_number' => $validated['locker_number'] ?? null,
            'status' => 'active',
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityLog::log('service_booking_created', "Created booking for '{$service->name}'", $booking);

        return back()->with('success', "Service '{$service->name}' booked successfully for member!");
    }

    public function deductServiceSession(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $booking = GymServiceBooking::where('tenant_id', $tenant->id)->with(['member', 'service'])->findOrFail($id);

        if ($booking->sessions_left <= 0) {
            return back()->with('error', 'No sessions remaining on this booking.');
        }

        $booking->sessions_left -= 1;
        if ($booking->sessions_left === 0) {
            $booking->status = 'completed';
        }
        $booking->save();

        $serviceName = $booking->service?->name ?? 'Service #' . $booking->gym_service_id;
        $memberName = $booking->member?->full_name ?? 'Member #' . $booking->member_id;
        ActivityLog::log('service_session_deducted', "Deducted 1 session of '{$serviceName}' for {$memberName}. Remaining: {$booking->sessions_left}", $booking);

        return back()->with('success', "1 session deducted. Remaining sessions: {$booking->sessions_left}/{$booking->total_sessions}");
    }

    public function updateBookingStatus(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $booking = GymServiceBooking::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:active,pending,completed,cancelled',
            'locker_number' => 'nullable|string|max:50',
        ]);

        $booking->status = $validated['status'];
        if ($request->filled('locker_number')) {
            $booking->locker_number = $validated['locker_number'];
        }
        $booking->save();

        ActivityLog::log('service_booking_status_updated', "Updated booking #{$booking->id} status to {$booking->status}", $booking);

        return back()->with('success', "Booking status updated to '{$booking->status}'.");
    }

    public function deleteServiceBooking(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $booking = GymServiceBooking::where('tenant_id', $tenant->id)->findOrFail($id);

        $booking->delete();

        ActivityLog::log('service_booking_deleted', "Deleted service booking #{$id}");

        return back()->with('success', 'Service booking deleted successfully.');
    }

    /**
     * Display the Inventory and Gym Equipment / AC Maintenance management page.
     */
    public function inventory(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $activeTab = $request->get('tab', 'inventory');

        // Inventory Items Query
        $itemsQuery = InventoryItem::where('tenant_id', $tenant->id);
        if ($request->filled('item_search')) {
            $search = trim((string) $request->get('item_search'));
            $itemsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }
        if ($request->filled('item_category')) {
            $itemsQuery->where('category', $request->get('item_category'));
        }
        if ($request->get('stock_filter') === 'low') {
            $itemsQuery->whereColumn('stock_quantity', '<=', 'reorder_threshold');
        } elseif ($request->get('stock_filter') === 'out') {
            $itemsQuery->where('stock_quantity', '<=', 0);
        }
        $items = $itemsQuery->latest()->paginate(15, ['*'], 'items_page')->withQueryString();

        // Inventory Statistics
        $allItems = InventoryItem::where('tenant_id', $tenant->id)->get();
        $totalItemsCount = $allItems->count();
        $totalStockUnits = $allItems->sum('stock_quantity');
        $totalCostValue = $allItems->sum(fn ($i) => (float) $i->cost_price * (int) $i->stock_quantity);
        $totalRetailValue = $allItems->sum(fn ($i) => (float) $i->selling_price * (int) $i->stock_quantity);
        $lowStockCount = $allItems->filter(fn ($i) => $i->stock_quantity <= $i->reorder_threshold)->count();
        $outOfStockCount = $allItems->filter(fn ($i) => $i->stock_quantity <= 0)->count();

        // Gym & AC Equipment Query
        $equipmentQuery = GymEquipment::where('tenant_id', $tenant->id)->with('maintenanceLogs');
        if ($request->filled('equipment_search')) {
            $search = trim((string) $request->get('equipment_search'));
            $equipmentQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model_number', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }
        if ($request->filled('equipment_category')) {
            $equipmentQuery->where('category', $request->get('equipment_category'));
        }
        if ($request->filled('equipment_status')) {
            $equipmentQuery->where('status', $request->get('equipment_status'));
        }
        if ($request->get('maintenance_filter') === 'overdue') {
            $equipmentQuery->whereNotNull('next_service_date')->where('next_service_date', '<', Carbon::today()->toDateString());
        } elseif ($request->get('maintenance_filter') === 'due_soon') {
            $equipmentQuery->whereNotNull('next_service_date')
                ->whereBetween('next_service_date', [Carbon::today()->toDateString(), Carbon::today()->addDays(7)->toDateString()]);
        } elseif ($request->get('maintenance_filter') === 'this_month') {
            $equipmentQuery->whereNotNull('next_service_date')
                ->whereBetween('next_service_date', [Carbon::today()->startOfMonth()->toDateString(), Carbon::today()->endOfMonth()->toDateString()]);
        }
        $equipment = $equipmentQuery->orderByRaw('CASE WHEN next_service_date IS NULL THEN 1 ELSE 0 END, next_service_date ASC')
            ->paginate(15, ['*'], 'equipment_page')
            ->withQueryString();

        // Equipment Statistics
        $allEquipment = GymEquipment::where('tenant_id', $tenant->id)->get();
        $totalEquipmentCount = $allEquipment->count();
        $operationalCount = $allEquipment->where('status', 'OPERATIONAL')->count();
        $acCount = $allEquipment->where('category', 'AC & HVAC')->count();
        $overdueMaintenanceCount = $allEquipment->filter(fn ($eq) => $eq->is_overdue && $eq->status !== 'OUT_OF_SERVICE')->count();
        $dueThisMonthCount = $allEquipment->filter(function ($eq) {
            if (! $eq->next_service_date) {
                return false;
            }

            return Carbon::parse($eq->next_service_date)->between(Carbon::today(), Carbon::today()->addDays(30));
        })->count();

        // Maintenance Logs Query
        $maintenanceLogs = EquipmentMaintenanceLog::where('tenant_id', $tenant->id)
            ->with('equipment')
            ->latest('service_date')
            ->paginate(15, ['*'], 'logs_page')
            ->withQueryString();

        $branches = Branch::where('tenant_id', $tenant->id)->get();
        $recentInventoryLogs = InventoryLog::where('tenant_id', $tenant->id)
            ->with('item')
            ->latest()
            ->limit(10)
            ->get();

        return view('app.inventory.index', compact(
            'tenant',
            'activeTab',
            'items',
            'totalItemsCount',
            'totalStockUnits',
            'totalCostValue',
            'totalRetailValue',
            'lowStockCount',
            'outOfStockCount',
            'equipment',
            'totalEquipmentCount',
            'operationalCount',
            'acCount',
            'overdueMaintenanceCount',
            'dueThisMonthCount',
            'maintenanceLogs',
            'branches',
            'recentInventoryLogs'
        ));
    }

    /**
     * Store a new inventory item.
     */
    public function storeInventoryItem(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'sku' => 'nullable|string|max:100',
            'category' => 'required|string|max:100',
            'cost_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'stock_quantity' => 'required|integer|min:0',
            'reorder_threshold' => 'required|integer|min:0',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $defaultBranchId = $tenant->mainBranch?->id ?? $tenant->branches()->first()?->id;

        $item = InventoryItem::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $validated['branch_id'] ?? $defaultBranchId,
            'sku' => ! empty($validated['sku']) ? trim($validated['sku']) : 'SKU-'.strtoupper(Str::random(6)),
            'name' => trim($validated['name']),
            'category' => trim($validated['category']),
            'cost_price' => $validated['cost_price'],
            'selling_price' => $validated['selling_price'],
            'stock_quantity' => $validated['stock_quantity'],
            'reorder_threshold' => $validated['reorder_threshold'],
        ]);

        if ($item->stock_quantity > 0) {
            InventoryLog::create([
                'tenant_id' => $tenant->id,
                'inventory_item_id' => $item->id,
                'type' => 'IN',
                'quantity' => $item->stock_quantity,
                'unit_price' => $item->cost_price,
                'notes' => 'Initial stock on item creation',
            ]);
        }

        ActivityLog::log('inventory_item_created', "Created inventory item '{$item->name}' with initial stock {$item->stock_quantity}", $item);

        return redirect()->route('app.inventory.index', ['tab' => 'inventory'])->with('success', "Item '{$item->name}' added to inventory!");
    }

    /**
     * Update an inventory item.
     */
    public function updateInventoryItem(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $item = InventoryItem::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'sku' => 'nullable|string|max:100',
            'category' => 'required|string|max:100',
            'cost_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'reorder_threshold' => 'required|integer|min:0',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $item->update([
            'branch_id' => $validated['branch_id'] ?? $item->branch_id,
            'sku' => ! empty($validated['sku']) ? trim($validated['sku']) : $item->sku,
            'name' => trim($validated['name']),
            'category' => trim($validated['category']),
            'cost_price' => $validated['cost_price'],
            'selling_price' => $validated['selling_price'],
            'reorder_threshold' => $validated['reorder_threshold'],
        ]);

        ActivityLog::log('inventory_item_updated', "Updated inventory item '{$item->name}'", $item);

        return redirect()->route('app.inventory.index', ['tab' => 'inventory'])->with('success', "Item '{$item->name}' updated successfully!");
    }

    /**
     * Adjust inventory stock (Add, Reduce, or Direct Set).
     */
    public function adjustInventoryStock(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $item = InventoryItem::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'type' => 'required|in:IN,OUT,ADJUSTMENT',
            'quantity' => 'required|integer|min:1',
            'unit_price' => 'nullable|numeric|min:0|required_if:is_sale,1',
            'is_sale' => 'nullable|boolean',
            'reference_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $isSale = $request->boolean('is_sale');
        abort_if($isSale && $validated['type'] !== 'OUT', 422, 'Only stock deductions can be recorded as sales.');

        $prevStock = $item->stock_quantity;
        $qty = (int) $validated['quantity'];

        if ($validated['type'] === 'IN') {
            $item->stock_quantity += $qty;
        } elseif ($validated['type'] === 'OUT') {
            if ($item->stock_quantity < $qty) {
                return redirect()->route('app.inventory.index', ['tab' => 'inventory'])->with('error', "Cannot reduce stock by {$qty} units. Current stock is only {$item->stock_quantity} units.");
            }
            $item->stock_quantity -= $qty;
        } elseif ($validated['type'] === 'ADJUSTMENT') {
            $item->stock_quantity = $qty;
        }

        $item->save();

        InventoryLog::create([
            'tenant_id' => $tenant->id,
            'inventory_item_id' => $item->id,
            'branch_id' => $item->branch_id,
            'is_sale' => $isSale,
            'type' => $validated['type'],
            'quantity' => $qty,
            'unit_price' => $validated['unit_price'] ?? $item->cost_price,
            'reference_number' => $validated['reference_number'] ?? null,
            'notes' => $validated['notes'] ?? "Stock adjusted from {$prevStock} to {$item->stock_quantity}",
        ]);

        ActivityLog::log('inventory_stock_adjusted', "Adjusted stock for '{$item->name}' ({$validated['type']} {$qty}). New stock: {$item->stock_quantity}", $item);

        return redirect()->route('app.inventory.index', ['tab' => 'inventory'])->with('success', "Stock updated for '{$item->name}'. Current stock: {$item->stock_quantity} units.");
    }

    /**
     * Delete an inventory item.
     */
    public function deleteInventoryItem(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $item = InventoryItem::where('tenant_id', $tenant->id)->findOrFail($id);
        $name = $item->name;

        $item->delete();

        ActivityLog::log('inventory_item_deleted', "Deleted inventory item '{$name}'");

        return redirect()->route('app.inventory.index', ['tab' => 'inventory'])->with('success', "Item '{$name}' deleted from inventory.");
    }

    /**
     * Store new gym equipment / AC unit.
     */
    public function storeEquipment(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'category' => 'required|string|max:100',
            'brand' => 'nullable|string|max:100',
            'model_number' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:100',
            'purchase_date' => 'nullable|date',
            'purchase_cost' => 'nullable|numeric|min:0',
            'warranty_expiry_date' => 'nullable|date',
            'maintenance_interval_days' => 'required|integer|min:1',
            'last_service_date' => 'nullable|date',
            'next_service_date' => 'nullable|date',
            'status' => 'required|in:OPERATIONAL,MAINTENANCE_DUE,UNDER_REPAIR,OUT_OF_SERVICE',
            'vendor_name' => 'nullable|string|max:150',
            'vendor_contact' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $interval = (int) $validated['maintenance_interval_days'];
        $nextDate = $validated['next_service_date'] ?? null;

        if (empty($nextDate)) {
            if (! empty($validated['last_service_date'])) {
                $nextDate = Carbon::parse($validated['last_service_date'])->addDays($interval)->toDateString();
            } elseif (! empty($validated['purchase_date'])) {
                $nextDate = Carbon::parse($validated['purchase_date'])->addDays($interval)->toDateString();
            } else {
                $nextDate = Carbon::today()->addDays($interval)->toDateString();
            }
        }

        $defaultBranchId = $tenant->mainBranch?->id ?? $tenant->branches()->first()?->id;

        $equipment = GymEquipment::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $validated['branch_id'] ?? $defaultBranchId,
            'name' => trim($validated['name']),
            'category' => trim($validated['category']),
            'brand' => ! empty($validated['brand']) ? trim($validated['brand']) : null,
            'model_number' => ! empty($validated['model_number']) ? trim($validated['model_number']) : null,
            'serial_number' => ! empty($validated['serial_number']) ? trim($validated['serial_number']) : null,
            'location' => ! empty($validated['location']) ? trim($validated['location']) : null,
            'purchase_date' => $validated['purchase_date'] ?? null,
            'purchase_cost' => $validated['purchase_cost'] ?? 0.00,
            'warranty_expiry_date' => $validated['warranty_expiry_date'] ?? null,
            'maintenance_interval_days' => $interval,
            'last_service_date' => $validated['last_service_date'] ?? null,
            'next_service_date' => $nextDate,
            'status' => $validated['status'],
            'vendor_name' => ! empty($validated['vendor_name']) ? trim($validated['vendor_name']) : null,
            'vendor_contact' => ! empty($validated['vendor_contact']) ? trim($validated['vendor_contact']) : null,
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        ActivityLog::log('gym_equipment_created', "Added equipment '{$equipment->name}' ({$equipment->category})", $equipment);

        return redirect()->route('app.inventory.index', ['tab' => 'equipment'])->with('success', "Equipment '{$equipment->name}' registered successfully!");
    }

    /**
     * Update gym equipment details.
     */
    public function updateEquipment(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $equipment = GymEquipment::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'category' => 'required|string|max:100',
            'brand' => 'nullable|string|max:100',
            'model_number' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:100',
            'purchase_date' => 'nullable|date',
            'purchase_cost' => 'nullable|numeric|min:0',
            'warranty_expiry_date' => 'nullable|date',
            'maintenance_interval_days' => 'required|integer|min:1',
            'last_service_date' => 'nullable|date',
            'next_service_date' => 'nullable|date',
            'status' => 'required|in:OPERATIONAL,MAINTENANCE_DUE,UNDER_REPAIR,OUT_OF_SERVICE',
            'vendor_name' => 'nullable|string|max:150',
            'vendor_contact' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $equipment->update([
            'branch_id' => $validated['branch_id'] ?? $equipment->branch_id,
            'name' => trim($validated['name']),
            'category' => trim($validated['category']),
            'brand' => ! empty($validated['brand']) ? trim($validated['brand']) : null,
            'model_number' => ! empty($validated['model_number']) ? trim($validated['model_number']) : null,
            'serial_number' => ! empty($validated['serial_number']) ? trim($validated['serial_number']) : null,
            'location' => ! empty($validated['location']) ? trim($validated['location']) : null,
            'purchase_date' => $validated['purchase_date'] ?? null,
            'purchase_cost' => $validated['purchase_cost'] ?? 0.00,
            'warranty_expiry_date' => $validated['warranty_expiry_date'] ?? null,
            'maintenance_interval_days' => (int) $validated['maintenance_interval_days'],
            'last_service_date' => $validated['last_service_date'] ?? null,
            'next_service_date' => $validated['next_service_date'] ?? null,
            'status' => $validated['status'],
            'vendor_name' => ! empty($validated['vendor_name']) ? trim($validated['vendor_name']) : null,
            'vendor_contact' => ! empty($validated['vendor_contact']) ? trim($validated['vendor_contact']) : null,
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        ActivityLog::log('gym_equipment_updated', "Updated equipment '{$equipment->name}'", $equipment);

        return redirect()->route('app.inventory.index', ['tab' => 'equipment'])->with('success', "Equipment '{$equipment->name}' updated successfully!");
    }

    /**
     * Record a maintenance / service event for gym equipment or AC.
     */
    public function recordEquipmentMaintenance(Request $request, int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $equipment = GymEquipment::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'maintenance_type' => 'required|string|max:100',
            'service_date' => 'required|date',
            'technician_name' => 'nullable|string|max:100',
            'technician_contact' => 'nullable|string|max:100',
            'cost' => 'nullable|numeric|min:0',
            'status_after_service' => 'required|in:OPERATIONAL,MAINTENANCE_DUE,UNDER_REPAIR,OUT_OF_SERVICE',
            'work_summary' => 'nullable|string|max:1000',
            'replaced_parts' => 'nullable|string|max:500',
            'next_service_date' => 'nullable|date',
            'auto_schedule_next' => 'nullable|boolean',
        ]);

        $serviceDate = Carbon::parse($validated['service_date']);
        $nextDate = $validated['next_service_date'] ?? null;

        if (empty($nextDate) && ($request->boolean('auto_schedule_next') || true)) {
            $nextDate = $serviceDate->copy()->addDays($equipment->maintenance_interval_days)->toDateString();
        }

        $log = EquipmentMaintenanceLog::create([
            'tenant_id' => $tenant->id,
            'gym_equipment_id' => $equipment->id,
            'maintenance_type' => trim($validated['maintenance_type']),
            'service_date' => $serviceDate->toDateString(),
            'technician_name' => ! empty($validated['technician_name']) ? trim($validated['technician_name']) : null,
            'technician_contact' => ! empty($validated['technician_contact']) ? trim($validated['technician_contact']) : null,
            'cost' => $validated['cost'] ?? 0.00,
            'status_after_service' => $validated['status_after_service'],
            'work_summary' => ! empty($validated['work_summary']) ? trim($validated['work_summary']) : null,
            'replaced_parts' => ! empty($validated['replaced_parts']) ? trim($validated['replaced_parts']) : null,
            'next_service_date' => $nextDate,
        ]);

        // Update equipment's last and next service dates and status
        $equipment->update([
            'last_service_date' => $serviceDate->toDateString(),
            'next_service_date' => $nextDate,
            'status' => $validated['status_after_service'],
            'vendor_name' => ! empty($validated['technician_name']) ? trim($validated['technician_name']) : $equipment->vendor_name,
            'vendor_contact' => ! empty($validated['technician_contact']) ? trim($validated['technician_contact']) : $equipment->vendor_contact,
        ]);

        ActivityLog::log('equipment_maintenance_recorded', "Recorded {$log->maintenance_type} for '{$equipment->name}'. Next service: {$equipment->next_service_date}", $log);

        return redirect()->route('app.inventory.index', ['tab' => 'equipment'])->with('success', "Maintenance recorded for '{$equipment->name}'. Next service scheduled for ".Carbon::parse($nextDate)->format('d M, Y').'!');
    }

    /**
     * Delete gym equipment.
     */
    public function deleteEquipment(int $id): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $equipment = GymEquipment::where('tenant_id', $tenant->id)->findOrFail($id);
        $name = $equipment->name;

        $equipment->delete();

        ActivityLog::log('gym_equipment_deleted', "Deleted equipment '{$name}'");

        return redirect()->route('app.inventory.index', ['tab' => 'equipment'])->with('success', "Equipment '{$name}' removed.");
    }

    /**
     * Display support tickets list for tenant.
     */
    public function supportTickets(Request $request): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = auth()->user();

        $query = SupportTicket::where('tenant_id', $tenant->id)
            ->with(['user', 'lastReplyBy', 'latestReply']);

        if ($status = $request->get('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $tickets = $query->latest('last_reply_at')->latest('id')->paginate(15);

        $counts = [
            'total' => SupportTicket::where('tenant_id', $tenant->id)->count(),
            'open' => SupportTicket::where('tenant_id', $tenant->id)->whereIn('status', ['open', 'in_progress'])->count(),
            'answered' => SupportTicket::where('tenant_id', $tenant->id)->where('status', 'answered')->count(),
            'resolved' => SupportTicket::where('tenant_id', $tenant->id)->whereIn('status', ['resolved', 'closed'])->count(),
        ];

        return view('app.support.index', compact('tickets', 'counts', 'tenant'));
    }

    /**
     * Store a new support ticket.
     */
    public function storeSupportTicket(Request $request, SupportTicketService $ticketService): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = auth()->user();

        $validated = $request->validate([
            'subject' => 'required|string|max:200',
            'category' => 'required|in:technical,billing,feature_request,account,general',
            'priority' => 'required|in:low,medium,high,urgent',
            'message' => 'required|string|max:5000',
            'attachment' => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf,doc,docx,zip|max:5120',
        ]);

        $ticket = $ticketService->createTicket(
            $tenant,
            $user,
            $validated,
            $request->file('attachment')
        );

        return redirect()->route('app.support.show', $ticket->id)
            ->with('success', "Support ticket #{$ticket->ticket_number} created successfully! Our team has been notified.");
    }

    /**
     * Show support ticket details and conversation thread.
     */
    public function showSupportTicket(int $id): View
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $ticket = SupportTicket::where('tenant_id', $tenant->id)
            ->with(['user', 'replies.user', 'tenant'])
            ->findOrFail($id);

        return view('app.support.show', compact('ticket', 'tenant'));
    }

    /**
     * Reply to a support ticket.
     */
    public function replySupportTicket(Request $request, int $id, SupportTicketService $ticketService): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = auth()->user();
        $ticket = SupportTicket::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'message' => 'required|string|max:5000',
            'attachment' => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf,doc,docx,zip|max:5120',
        ]);

        $ticketService->replyTicket(
            $ticket,
            $user,
            $validated['message'],
            $request->file('attachment'),
            false
        );

        return back()->with('success', 'Your reply has been posted successfully!');
    }

    /**
     * Close a support ticket.
     */
    public function closeSupportTicket(int $id, SupportTicketService $ticketService): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $ticket = SupportTicket::where('tenant_id', $tenant->id)->findOrFail($id);

        $ticket->update([
            'status' => 'closed',
            'resolved_at' => now(),
        ]);

        ActivityLog::log('support_ticket_closed', "Closed ticket #{$ticket->ticket_number}", $ticket);

        return back()->with('success', "Ticket #{$ticket->ticket_number} has been closed.");
    }

    /**
     * Get real-time operational notifications feed
     */
    public function notificationFeed(NotificationService $notificationService): JsonResponse
    {
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false, 'notifications' => [], 'unread_count' => 0], 401);
        }

        $feed = $notificationService->getFeed($user);

        return response()->json($feed);
    }

    /**
     * Mark a single notification as read
     */
    public function markNotificationRead(Request $request, NotificationService $notificationService): JsonResponse
    {
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false], 401);
        }

        $validated = $request->validate([
            'id' => 'required|string',
        ]);

        $notificationService->markAsRead($user, $validated['id']);

        return response()->json(['success' => true]);
    }

    /**
     * Mark all notifications as read
     */
    public function markAllNotificationsRead(Request $request, NotificationService $notificationService): JsonResponse
    {
        $user = auth()->user();
        if (! $user) {
            return response()->json(['success' => false], 401);
        }

        $ids = $request->input('ids', []);
        if (is_array($ids)) {
            $notificationService->markAllAsRead($user, $ids);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Change user's own password from top navigation profile dropdown.
     */
    public function changeOwnPassword(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = auth()->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'The provided current password does not match your account password.',
            'password.different' => 'The new password must be different from your current password.',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        ActivityLog::log('user_password_updated', "User {$user->name} ({$user->email}) updated their login password", $user);

        return back()->with('success', 'Your password has been changed successfully!');
    }

    public function generateMemberPortalLink(int $id): JsonResponse
    {
        abort(410, 'Manage member portal access from the member profile.');
    }

    public function resetMemberPortalPassword(Request $request, int $id): JsonResponse
    {
        $tenant = TenantContext::getTenant() ?? $request->user()->tenant;
        abort_unless($tenant && !$request->user()->isMember() && !$request->user()->isTrainer(), 403);
        $request->validate(['confirmed' => 'required|accepted']);

        DB::transaction(function () use ($tenant, $id) {
            $member = Member::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);
            $user = $member->user_id ? User::whereKey($member->user_id)->lockForUpdate()->first() : null;
            abort_unless($user && (int)$user->tenant_id === (int)$tenant->id && $user->role === 'member', 409, 'No valid member portal account.');
            abort_unless($user->status === 'ACTIVE' && $member->status !== 'SUSPENDED' && ($member->metadata['portal_access_enabled'] ?? true), 422, 'Enable portal access before resetting the password.');
            abort_if(Member::withoutGlobalScopes()->where('user_id', $user->id)->where('id', '!=', $member->id)->exists(), 409, 'Shared account requires administrator review.');
            $digits = preg_replace('/[^0-9]/', '', (string)$member->phone);
            if (strlen($digits) === 12 && str_starts_with($digits, '91')) $digits = substr($digits, 2);
            abort_unless(preg_match('/^[0-9]{10}$/D', $digits), 422, 'A valid 10-digit mobile number is required.');
            $meta = $user->metadata ?? [];
            $meta['portal_password_reset_at'] = now()->toIso8601String();
            $meta['portal_password_reset_version'] = Str::random(40);
            $user->forceFill(['password'=>Hash::make($digits),'remember_token'=>Str::random(60),'metadata'=>$meta])->save();
            $user->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            ActivityLog::log('member_portal_password_reset', 'Member portal password reset by authorized staff', $member);
        });

        return response()->json(['success'=>true,'message'=>'Password reset successfully. Ask the member to sign in using their registered mobile number and change their password.']);
    }

    public function updateMemberPassword(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        abort_unless($tenant && !auth()->user()->isMember(), 403);
        $validated = $request->validate(['enabled' => 'required|boolean']);
        $enabled = (bool) $validated['enabled'];

        DB::transaction(function () use ($tenant, $id, $enabled) {
            $member = Member::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);
            $user = $member->user_id ? User::whereKey($member->user_id)->lockForUpdate()->firstOrFail() : null;
            abort_if($user && ((int) $user->tenant_id !== (int) $tenant->id || $user->role !== 'member'), 409, 'Linked account requires administrator review.');
            abort_if($user && Member::withoutGlobalScopes()->where('user_id', $user->id)->where('id', '!=', $member->id)->exists(), 409, 'Shared account requires administrator review.');
            $meta = $member->metadata ?? [];
            if ($enabled) {
                abort_if($member->status === 'SUSPENDED', 422, 'Suspended members cannot receive portal access.');
                if (!$user || $user->status !== 'ACTIVE') {
                    $digits = preg_replace('/[^0-9]/', '', (string) $member->phone);
                    if (strlen($digits) === 12 && str_starts_with($digits, '91')) $digits = substr($digits, 2);
                    abort_unless(preg_match('/^[0-9]{10}$/D', $digits), 422, 'A valid 10-digit mobile number is required.');
                    if (!$user) {
                        $email = $member->email ?: ('member_'.$tenant->id.'_'.$member->id.'@gym.portal');
                        if (User::withoutGlobalScopes()->where('email', $email)->exists()) {
                            $email = 'member_'.$tenant->id.'_'.$member->id.'@gym.portal';
                        }
                        abort_if(User::withoutGlobalScopes()->where('email', $email)->exists(), 409, 'Account email already exists.');
                        $user = User::create(['tenant_id'=>$tenant->id,'name'=>$member->full_name ?: 'Member '.$member->member_code,'email'=>$email,'phone'=>$member->phone,'role'=>'member','status'=>'ACTIVE','password'=>Hash::make($digits)]);
                        $member->user_id = $user->id;
                    } else {
                        $user->forceFill(['status'=>'ACTIVE','password'=>Hash::make($digits),'remember_token'=>null])->save();
                        $user->tokens()->delete();
                    }
                }
            } elseif ($user) {
                $user->forceFill(['status'=>'SUSPENDED','remember_token'=>null])->save();
                $user->tokens()->delete();
            }
            $meta['portal_access_enabled'] = $enabled;
            unset($meta['portal_setup_token'], $meta['portal_setup_expires_at']);
            $member->metadata = $meta;
            $member->save();
            ActivityLog::log('member_portal_access_updated', $enabled ? 'Member portal access enabled' : 'Member portal access disabled', $member);
        });

        $message = $enabled ? 'Member portal access enabled.' : 'Member portal access disabled.';
        return $request->expectsJson() ? response()->json(['success'=>true,'enabled'=>$enabled,'message'=>$message]) : back()->with('success',$message);
    }

    /**
     * Resolve the member profile for feedback actions without matching another user's linked record.
     */
    protected function resolveFeedbackMember(User $user, int $tenantId): ?Member
    {
        return Member::where('tenant_id', $tenantId)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if (! empty($user->phone)) {
                    $q->orWhere(function ($unlinked) use ($user) {
                        $unlinked->whereNull('user_id')->where('phone', $user->phone);
                    });
                }
            })
            ->first();
    }

    /**
     * Display member feedbacks / suggestions (Gym Member view or Owner Management view).
     */
    public function memberFeedback(Request $request): View|RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = auth()->user();

        if ($user->isMember()) {
            $member = $this->resolveFeedbackMember($user, (int) $tenant->id);
            if ($member && $member->hasExpiredMembership()) {
                return redirect()->route('app.portal');
            }

            $myFeedbacks = CrmFeedback::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($user, $member) {
                    $q->where('user_id', $user->id);
                    if ($member) {
                        $q->orWhere('member_id', $member->id);
                    }
                })
                ->latest()
                ->paginate(15);

            return view('app.feedback.member', compact('tenant', 'user', 'member', 'myFeedbacks'));
        }

        // Gym Owner / Staff Feedback Management Desk
        $query = CrmFeedback::where('tenant_id', $tenant->id)->with(['member', 'user']);

        if ($category = $request->get('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        }

        if ($status = $request->get('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('member_name', 'like', "%{$search}%")
                    ->orWhere('member_phone', 'like', "%{$search}%")
                    ->orWhere('comments', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $feedbacks = $query->latest()->paginate(20)->withQueryString();

        $counts = [
            'total' => CrmFeedback::where('tenant_id', $tenant->id)->count(),
            'pending' => CrmFeedback::where('tenant_id', $tenant->id)->whereIn('status', ['new', 'pending', 'open'])->count(),
            'reviewed' => CrmFeedback::where('tenant_id', $tenant->id)->where('status', 'under_review')->count(),
            'resolved' => CrmFeedback::where('tenant_id', $tenant->id)->whereIn('status', ['resolved', 'action_taken', 'closed'])->count(),
            'avg_rating' => round((float) CrmFeedback::where('tenant_id', $tenant->id)->whereNotNull('rating')->avg('rating'), 1) ?: 5.0,
        ];

        return view('app.feedback.index', compact('tenant', 'user', 'feedbacks', 'counts'));
    }

    /**
     * Submit member feedback / suggestion to gym owner.
     */
    public function storeMemberFeedback(Request $request): RedirectResponse
    {
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $user = auth()->user();

        $validated = $request->validate([
            'category' => 'required|string|max:50',
            'rating' => 'nullable|integer|min:1|max:5',
            'comments' => 'required|string|max:2000',
            'is_anonymous' => 'nullable|boolean',
        ]);

        $member = $this->resolveFeedbackMember($user, (int) $tenant->id);
        if ($user->isMember() && $member && $member->hasExpiredMembership()) {
            return redirect()->route('app.portal');
        }

        $isAnon = $request->boolean('is_anonymous');

        $feedback = CrmFeedback::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $member?->branch_id ?? TenantContext::branchId(),
            'member_id' => $isAnon ? null : $member?->id,
            'user_id' => $isAnon ? null : $user->id,
            'member_name' => $isAnon ? 'Anonymous Member' : ($member?->full_name ?? $user->name),
            'member_phone' => $isAnon ? null : ($member?->phone ?? $user->phone),
            'rating' => $validated['rating'] ?? 5,
            'category' => $validated['category'],
            'comments' => $validated['comments'],
            'is_anonymous' => $isAnon,
            'status' => 'new',
        ]);

        ActivityLog::log('member_feedback_submitted', "Member feedback submitted: {$validated['category']}", $feedback);

        return back()->with('success', 'Thank you! Your feedback has been shared directly with gym management.');
    }

    /**
     * Update status and owner notes on a member feedback.
     */
    public function updateMemberFeedbackStatus(Request $request, int $id): RedirectResponse
    {
        abort_if(auth()->user()->isMember() || auth()->user()->isTrainer(), 403);
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $feedback = CrmFeedback::where('tenant_id', $tenant->id)->findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:new,under_review,action_taken,resolved,closed',
            'admin_notes' => 'nullable|string|max:2000',
        ]);

        $updateData = [
            'status' => $validated['status'],
        ];
        if ($request->has('admin_notes')) {
            $updateData['admin_notes'] = $validated['admin_notes'];
        }

        if (in_array($validated['status'], ['resolved', 'action_taken', 'closed'])) {
            $updateData['resolved_at'] = now();
        }

        $feedback->update($updateData);

        return back()->with('success', 'Feedback status updated successfully.');
    }

    /**
     * Delete a feedback entry.
     */
    public function deleteMemberFeedback(int $id): RedirectResponse
    {
        abort_if(auth()->user()->isMember() || auth()->user()->isTrainer(), 403);
        $tenant = TenantContext::getTenant() ?? auth()->user()->tenant;
        $feedback = CrmFeedback::where('tenant_id', $tenant->id)->findOrFail($id);
        $feedback->delete();

        return back()->with('success', 'Feedback entry removed.');
    }
}
