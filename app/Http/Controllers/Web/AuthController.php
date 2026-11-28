<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\RegistrationOtpMail;
use App\Models\Member;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantContext;
use App\Services\TenantService;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        protected TenantService $tenantService,
        protected SubscriptionService $subscriptionService
    ) {}

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $loginInput = trim($request->input('email') ?? $request->input('login') ?? '');
        $password = (string) $request->input('password');

        if (empty($loginInput) || empty($password)) {
            return back()->withErrors([
                'email' => 'Please provide your email, phone number, or member code along with your password.',
            ])->onlyInput('email');
        }

        $digitsOnly = preg_replace('/[^0-9]/', '', $loginInput);
        $suffix10 = strlen($digitsOnly) >= 10 ? substr($digitsOnly, -10) : $digitsOnly;

        $candidateUsers = collect();

        // 1. If login input matches an exact Member Code (e.g. GYM0004, ARM210)
        $memberByCode = Member::where('member_code', $loginInput)->first();
        if ($memberByCode) {
            if ($memberByCode->user_id && $memberByCode->user) {
                $candidateUsers->push($memberByCode->user);
            } else {
                $memberEmail = ! empty($memberByCode->email) ? $memberByCode->email : ('member_'.($memberByCode->phone ?: $memberByCode->id).'@gym.portal');
                $u = User::where('email', $memberEmail)->first();
                if ($u) {
                    $memberByCode->update(['user_id' => $u->id]);
                    $candidateUsers->push($u);
                }
            }
        }

        // 2. Direct email search on User
        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $userByEmail = User::where('email', $loginInput)->first();
            if ($userByEmail) {
                $candidateUsers->push($userByEmail);
            }
        }

        // 3. Search by Phone number (only when digits length >= 10)
        if (strlen($digitsOnly) >= 10) {
            $usersByPhone = User::where('phone', $loginInput)
                ->orWhere('phone', 'like', "%{$suffix10}")
                ->get();
            foreach ($usersByPhone as $u) {
                $candidateUsers->push($u);
            }

            $membersByPhone = Member::where('phone', $loginInput)
                ->orWhere('phone', 'like', "%{$suffix10}")
                ->get();
            foreach ($membersByPhone as $m) {
                if ($m->user_id && $m->user) {
                    $candidateUsers->push($m->user);
                } else {
                    $memberEmail = ! empty($m->email) ? $m->email : ('member_'.($m->phone ?: $m->id).'@gym.portal');
                    $u = User::where('email', $memberEmail)->first();
                    if ($u) {
                        $m->update(['user_id' => $u->id]);
                        $candidateUsers->push($u);
                    }
                }
            }
        }

        $candidateUsers = $candidateUsers->unique('id');

        // Check if any candidate user matches password
        $user = null;
        foreach ($candidateUsers as $candUser) {
            if (Hash::check($password, $candUser->password)) {
                $user = $candUser;
                break;
            }
        }

        // 4. Fallback: If no candidate matched, check if member exists without a User account yet (First-time password setup)
        if (! $user) {
            $memberQuery = Member::where('member_code', $loginInput)
                ->orWhere('email', $loginInput);
            if (strlen($digitsOnly) >= 10) {
                $memberQuery->orWhere('phone', $loginInput)
                            ->orWhere('phone', 'like', "%{$suffix10}");
            }
            $member = $memberQuery->first();

            if ($member) {
                if ($member->user_id && $member->user) {
                    if (Hash::check($password, $member->user->password)) {
                        $user = $member->user;
                    }
                } else {
                    $memberEmail = ! empty($member->email) ? $member->email : ('member_'.($member->phone ?: $member->id).'@gym.portal');
                    $user = User::where('email', $memberEmail)->first();

                    if (! $user) {
                        $user = User::create([
                            'tenant_id' => $member->tenant_id,
                            'name' => $member->full_name ?: ($member->phone ?? 'Member '.$member->member_code),
                            'email' => $memberEmail,
                            'phone' => $member->phone,
                            'role' => 'member',
                            'status' => $member->status === 'SUSPENDED' ? 'SUSPENDED' : 'ACTIVE',
                            'password' => Hash::make($password),
                        ]);
                    } elseif (! Hash::check($password, $user->password)) {
                        $user = null;
                    }

                    if ($user) {
                        $member->update(['user_id' => $user->id]);
                    }
                }
            }
        }

        // 5. Authenticate User if found
        if ($user) {
            $passwordMatches = Hash::check($password, $user->password);

            if ($passwordMatches) {
                if ($user->status !== 'ACTIVE') {
                    return back()->withErrors([
                        'email' => 'Your account is currently inactive or suspended. Please contact gym reception.',
                    ])->onlyInput('email');
                }

                Auth::login($user, $request->boolean('remember'));
                $request->session()->regenerate();

                if ($user->isSuperAdmin()) {
                    return redirect()->intended(route('admin.dashboard'));
                }

                if ($user->role === 'member') {
                    return redirect()->intended(route('app.portal'));
                }

                if ($user->role === 'trainer') {
                    return redirect()->intended(route('trainer.workspace'));
                }

                $tenant = $user->tenant;
                if ($tenant && ! $tenant->isSubscriptionActive()) {
                    session([
                        'checkout_plan_id' => $tenant->latestSubscription?->plan_id ?? Plan::where('slug', 'starter')->value('id') ?? Plan::first()->id,
                        'checkout_billing_cycle' => $tenant->latestSubscription?->billing_cycle ?? 'monthly',
                    ]);

                    return redirect()->route('auth.checkout')->with('warning', 'Please complete your subscription payment to activate your gym dashboard.');
                }

                return redirect()->intended(route('app.dashboard'));
            }
        }

        // Standard Laravel Auth fallback for valid email
        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            if (Auth::attempt(['email' => $loginInput, 'password' => $password], $request->boolean('remember'))) {
                $user = Auth::user();

                if ($user->status !== 'ACTIVE') {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return back()->withErrors([
                        'email' => 'Your account is inactive or suspended.',
                    ])->onlyInput('email');
                }

                $request->session()->regenerate();

                if ($user->isSuperAdmin()) {
                    return redirect()->intended(route('admin.dashboard'));
                }

                if ($user->role === 'member') {
                    return redirect()->intended(route('app.portal'));
                }

                if ($user->role === 'trainer') {
                    return redirect()->intended(route('trainer.workspace'));
                }

                return redirect()->intended(route('app.dashboard'));
            }
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function showRegister(Request $request): View
    {
        $selectedPlanSlug = $request->query('plan', 'starter');
        $plans = Plan::with('features')->where('is_active', true)->orderBy('sort_order')->get();
        if ($plans->isEmpty()) {
            (new PlanSeeder)->run();
            $plans = Plan::with('features')->where('is_active', true)->orderBy('sort_order')->get();
        }
        $selectedPlan = Plan::where('slug', $selectedPlanSlug)->first() ?? $plans->first();
        $pending = session('pending_registration', []);

        return view('auth.register', compact('plans', 'selectedPlan', 'pending'));
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'gym_name' => 'required|string|max:150',
            'branch_name' => 'nullable|string|max:150',
            'owner_name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:8|confirmed',
            'plan_id' => 'required|exists:plans,id',
            'billing_cycle' => 'required|in:monthly,yearly',
        ]);

        $otp = (string) random_int(100000, 999999);

        session([
            'pending_registration' => $validated,
            'registration_otp' => $otp,
            'registration_otp_expires_at' => now()->addMinutes(10)->timestamp,
            'registration_otp_resend_after' => now()->addSeconds(60)->timestamp,
            'registration_otp_attempts' => 0,
        ]);

        try {
            Mail::to($validated['email'])->send(new RegistrationOtpMail($otp, $validated['owner_name'], $validated['gym_name']));
        } catch (\Throwable $e) {
            Log::error('Registration OTP mail error: '.$e->getMessage());
        }

        return redirect()->route('register.verify-otp')->with('success', "A 6-digit verification code has been sent to {$validated['email']}.");
    }

    public function showVerifyOtp(Request $request): View|RedirectResponse
    {
        if (! session()->has('pending_registration') || ! session()->has('registration_otp')) {
            return redirect()->route('register')->with('warning', 'Please fill in your gym registration details first.');
        }

        $pending = session('pending_registration');
        $email = $pending['email'];
        $resendAfter = session('registration_otp_resend_after', 0);
        $remainingSeconds = max(0, $resendAfter - now()->timestamp);

        return view('auth.verify-otp', compact('email', 'pending', 'remainingSeconds'));
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        if (! session()->has('pending_registration') || ! session()->has('registration_otp')) {
            return redirect()->route('register')->with('error', 'Registration session expired. Please fill in your details again.');
        }

        $request->validate([
            'otp' => 'required|string|size:6',
        ], [
            'otp.required' => 'Please enter the 6-digit verification code.',
            'otp.size' => 'The verification code must be exactly 6 digits.',
        ]);

        $attempts = session('registration_otp_attempts', 0) + 1;
        session(['registration_otp_attempts' => $attempts]);

        if ($attempts > 5) {
            session()->forget(['registration_otp', 'registration_otp_expires_at']);

            return back()->withErrors(['otp' => 'Too many failed verification attempts. Please click "Resend Code" to receive a new code.']);
        }

        $expiresAt = session('registration_otp_expires_at', 0);
        if (now()->timestamp > $expiresAt) {
            return back()->withErrors(['otp' => 'This verification code has expired. Please click "Resend Code" to receive a new code.']);
        }

        $storedOtp = (string) session('registration_otp');
        $enteredOtp = trim((string) $request->input('otp'));

        if ($enteredOtp !== $storedOtp) {
            return back()->withErrors(['otp' => 'Incorrect verification code. Please check your email and try again.'])->onlyInput('otp');
        }

        $validated = session('pending_registration');

        // Check email uniqueness again to avoid race conditions
        if (User::where('email', $validated['email'])->exists()) {
            session()->forget(['pending_registration', 'registration_otp', 'registration_otp_expires_at', 'registration_otp_resend_after', 'registration_otp_attempts']);

            return redirect()->route('login')->withErrors(['email' => 'An account with this email already exists. Please log in.']);
        }

        $plan = Plan::findOrFail($validated['plan_id']);
        $isFreePlan = ($plan->price_monthly <= 0 && $plan->price_yearly <= 0) || $plan->slug === 'free-forever';
        $initialStatus = $isFreePlan ? 'ACTIVE' : 'PENDING_PAYMENT';

        $registration = $this->tenantService->registerGym($validated, $plan, $initialStatus, null, $validated['billing_cycle']);
        $owner = $registration['owner'];
        $tenant = $registration['tenant'];

        // Clear OTP & registration session data
        session()->forget([
            'pending_registration',
            'registration_otp',
            'registration_otp_expires_at',
            'registration_otp_resend_after',
            'registration_otp_attempts',
        ]);

        Auth::login($owner);

        if ($isFreePlan) {
            return redirect()->route('app.dashboard')->with('success', "Welcome to GymDeskHub! Your {$plan->name} plan is now active.");
        }

        // Store pending checkout details in session
        session([
            'checkout_plan_id' => $plan->id,
            'checkout_billing_cycle' => $validated['billing_cycle'],
        ]);

        return redirect()->route('auth.checkout')->with('success', 'Email verified successfully! Complete checkout to activate your gym console.');
    }

    public function resendOtp(Request $request): RedirectResponse
    {
        if (! session()->has('pending_registration')) {
            return redirect()->route('register')->with('warning', 'Please fill in your gym registration details first.');
        }

        $resendAfter = session('registration_otp_resend_after', 0);
        if (now()->timestamp < $resendAfter) {
            $wait = $resendAfter - now()->timestamp;

            return back()->with('warning', "Please wait {$wait} seconds before requesting a new code.");
        }

        $pending = session('pending_registration');
        $otp = (string) random_int(100000, 999999);

        session([
            'registration_otp' => $otp,
            'registration_otp_expires_at' => now()->addMinutes(10)->timestamp,
            'registration_otp_resend_after' => now()->addSeconds(60)->timestamp,
            'registration_otp_attempts' => 0,
        ]);

        try {
            Mail::to($pending['email'])->send(new RegistrationOtpMail($otp, $pending['owner_name'], $pending['gym_name']));
        } catch (\Throwable $e) {
            Log::error('Resend registration OTP mail error: '.$e->getMessage());
        }

        return back()->with('success', "A new 6-digit verification code has been sent to {$pending['email']}.");
    }

    public function showCheckout(Request $request): View|RedirectResponse
    {
        $user = Auth::user();
        $tenant = $user?->tenant;

        if ($tenant && strtolower($tenant->status) === 'active' && ! $tenant->isSubscriptionExpired()) {
            return redirect()->route('app.dashboard')->with('success', 'Your subscription is already active.');
        }

        abort_unless($user?->isGymOwner() && $tenant, 403);
        if (Plan::count() === 0) {
            (new PlanSeeder)->run();
        }

        $planId = session('checkout_plan_id', Plan::where('slug', 'starter')->value('id') ?? Plan::first()->id);
        $billingCycle = session('checkout_billing_cycle', 'monthly');
        $plan = Plan::findOrFail($planId);

        $price = $billingCycle === 'yearly' ? (float) $plan->price_yearly : (float) $plan->price_monthly;

        $razorpayEnabled = (new \App\Services\Payment\RazorpayPaymentAdapter())->configured();
        return view('auth.checkout', compact('plan', 'billingCycle', 'price', 'razorpayEnabled', 'tenant', 'user'));
    }

    public function processCheckout(Request $request): RedirectResponse
    {
        abort(410);
    }

    public function autoDetectPayment(Request $request): JsonResponse
    {
        return response()->json(['success'=>false,'message'=>'Use the subscription checkout.'],410);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        $role = $user && in_array($user->role, ['member', 'trainer'], true) ? $user->role : null;
        $slug = $role ? $user->tenant?->slug : null;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        TenantContext::reset();

        if ($slug && $role) return redirect()->route('pwa.login', [$slug, $role]);
        return redirect()->route('login');
    }

    public function showMemberPasswordSetup(string $token): View|RedirectResponse
    {
        $hashedToken = hash('sha256', $token);
        $member = Member::where('metadata->portal_setup_token', $hashedToken)->first();

        if (! $member) {
            $member = Member::all()->first(function ($m) use ($hashedToken) {
                $meta = is_array($m->metadata) ? $m->metadata : json_decode($m->metadata ?? '', true);

                return ($meta['portal_setup_token'] ?? null) === $hashedToken;
            });
        }

        if (! $member) {
            return redirect()->route('login')->withErrors(['email' => 'This password setup link is invalid or has already been used. Please request a new link.']);
        }

        $meta = is_array($member->metadata) ? $member->metadata : json_decode($member->metadata ?? '', true);
        $expiresAt = isset($meta['portal_setup_expires_at']) ? Carbon::parse($meta['portal_setup_expires_at']) : null;
        if ($expiresAt && $expiresAt->isPast()) {
            return redirect()->route('login')->withErrors(['email' => 'This password setup link has expired. Please request a new link.']);
        }

        $tenant = $member->tenant;

        return view('auth.member_setup_password', compact('member', 'tenant', 'token'));
    }

    public function saveMemberPasswordSetup(string $token, Request $request): RedirectResponse
    {
        $request->validate([
            'password' => 'required|string|min:6|confirmed',
        ], [
            'password.confirmed' => 'Passwords do not match.',
            'password.min' => 'Password must be at least 6 characters long.',
        ]);

        $hashedToken = hash('sha256', $token);
        $member = Member::where('metadata->portal_setup_token', $hashedToken)->first();

        if (! $member) {
            $member = Member::all()->first(function ($m) use ($hashedToken) {
                $meta = is_array($m->metadata) ? $m->metadata : json_decode($m->metadata ?? '', true);

                return ($meta['portal_setup_token'] ?? null) === $hashedToken;
            });
        }

        if (! $member) {
            return redirect()->route('login')->withErrors(['email' => 'This setup link is invalid or expired.']);
        }

        $meta = is_array($member->metadata) ? $member->metadata : (json_decode($member->metadata ?? '', true) ?? []);
        $expiresAt = isset($meta['portal_setup_expires_at']) ? Carbon::parse($meta['portal_setup_expires_at']) : null;
        if ($expiresAt && $expiresAt->isPast()) {
            return redirect()->route('login')->withErrors(['email' => 'This setup link has expired.']);
        }

        $user = $member->user;
        if (! $user) {
            $memberEmail = ! empty($member->email) ? $member->email : ('member_'.($member->phone ?: $member->id).'@gym.portal');
            $user = User::where('email', $memberEmail)->first();
            if (! $user) {
                $user = User::create([
                    'tenant_id' => $member->tenant_id,
                    'name' => $member->full_name ?: ($member->phone ?? 'Member '.$member->member_code),
                    'email' => $memberEmail,
                    'phone' => $member->phone,
                    'role' => 'member',
                    'status' => 'ACTIVE',
                    'password' => Hash::make($request->password),
                ]);
            } else {
                $user->password = Hash::make($request->password);
                $user->role = 'member';
                $user->status = 'ACTIVE';
                $user->save();
            }
            $member->update(['user_id' => $user->id]);
        } else {
            $user->password = Hash::make($request->password);
            $user->status = 'ACTIVE';
            $user->save();
        }

        unset($meta['portal_setup_token'], $meta['portal_setup_expires_at']);
        $member->metadata = $meta;
        $member->save();

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->route('app.portal')->with('success', 'Your password has been set successfully! Welcome to your Member Portal.');
    }

    public function requestMemberSetupLink(Request $request): JsonResponse|RedirectResponse
    {
        $input = trim($request->input('identifier', $request->input('phone', '')));
        if (empty($input)) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Please enter your Mobile Number or Member ID.'], 422);
            }

            return back()->withErrors(['email' => 'Please enter your Mobile Number or Member ID.']);
        }

        $cleanDigits = preg_replace('/[^0-9]/', '', $input);
        $suffix10 = strlen($cleanDigits) >= 10 ? substr($cleanDigits, -10) : $cleanDigits;

        $member = Member::where(function ($q) use ($input, $suffix10) {
            $q->where('member_code', $input)
                ->orWhere('email', $input);
            if (! empty($suffix10)) {
                $q->orWhere('phone', $input)
                    ->orWhere('phone', 'like', "%{$suffix10}");
            }
        })->first();

        if (! $member) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'No active member profile found with this Mobile Number or Member ID. Please contact gym reception.'], 404);
            }

            return back()->withErrors(['email' => 'No active member profile found with this Mobile Number or Member ID. Please contact gym reception.']);
        }

        $token = Str::random(40);
        $meta = is_array($member->metadata) ? $member->metadata : (json_decode($member->metadata ?? '', true) ?? []);
        $meta['portal_setup_token'] = hash('sha256', $token);
        $meta['portal_setup_expires_at'] = now()->addDays(7)->toIso8601String();
        $member->metadata = $meta;
        $member->save();

        $setupUrl = route('portal.setup', ['token' => $token]);
        $gymName = $member->tenant?->name ?? 'GymDeskHub';
        $cleanPhone = preg_replace('/[^0-9]/', '', $member->phone ?? '');
        $waPhone = strlen($cleanPhone) === 10 ? ('91'.$cleanPhone) : $cleanPhone;
        $waMessage = "Hello {$member->first_name},\n\nHere is your secure link to set your password for your {$gymName} Member Portal:\n\n{$setupUrl}\n\nThis link is confidential and valid for 7 days.";
        $waUrl = 'https://wa.me/'.$waPhone.'?text='.urlencode($waMessage);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Password setup link generated for {$member->full_name}.",
                'setup_url' => $setupUrl,
                'whatsapp_url' => $waUrl,
                'member_phone' => $member->phone,
                'member_name' => $member->full_name,
            ]);
        }

        return redirect($waUrl);
    }
}
