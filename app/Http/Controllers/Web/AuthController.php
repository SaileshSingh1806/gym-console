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
use Illuminate\Support\Facades\Password;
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

        $linkedMembers = Member::where(function ($q) use ($loginInput, $digitsOnly, $suffix10) {
            $q->where('member_code', $loginInput);
            if (strlen($digitsOnly) >= 10) $q->orWhere('phone', $loginInput)->orWhere('phone', 'like', "%{$suffix10}");
        })->whereNotNull('user_id')->with('user')->get();
        foreach ($linkedMembers as $member) {
            if ($member->user && $member->user->role === 'member' && (int)$member->user->tenant_id === (int)$member->tenant_id) $candidateUsers->push($member->user);
        }
        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $candidateUsers = $candidateUsers->merge(User::where('email', $loginInput)->get());
        }
        if (strlen($digitsOnly) >= 10) {
            $candidateUsers = $candidateUsers->merge(User::where(function ($q) use ($loginInput,$suffix10) {
                $q->where('phone', $loginInput)->orWhere('phone', 'like', "%{$suffix10}");
            })->get());
        }
        $matches = $candidateUsers->unique('id')->filter(fn($u) => $u->status === 'ACTIVE' && Hash::check($password, $u->password))->values();
        if ($matches->count() > 1) {
            return back()->withErrors([
                'email' => 'Multiple accounts match this mobile number. Please sign in using your Member Code (e.g. ARM001) or Email address.',
            ])->onlyInput('email');
        }
        $user = $matches->first();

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

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function showOwnerForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendOwnerPasswordResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        Password::sendResetLink([
            'email' => $validated['email'],
            'role' => 'gym_owner',
            'status' => 'ACTIVE',
        ]);

        return back()
            ->withInput($request->only('email'))
            ->with('status', 'If an active gym owner account matches this email, a secure reset link has been sent.');
    }

    public function showOwnerResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'email' => $request->string('email')->toString(),
            'token' => $token,
        ]);
    }

    public function resetOwnerPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            [...$validated, 'role' => 'gym_owner', 'status' => 'ACTIVE'],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => __($status)])->withInput($request->only('email'));
        }

        return redirect()->route('login')->with('status', 'Password reset successfully. You can now sign in.');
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
        return redirect()->route('login')->withErrors(['email' => 'Self-service setup links are disabled. Please sign in or ask your gym front desk for your portal login credentials.']);
    }

    public function saveMemberPasswordSetup(string $token, Request $request): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => 'Self-service setup links are disabled. Please sign in or ask your gym front desk for your portal login credentials.']);
    }

    public function requestMemberSetupLink(Request $request): JsonResponse|RedirectResponse
    {
        $message = 'Self-service setup links are disabled. Please sign in or ask your gym front desk for your portal login credentials.';
        return $request->expectsJson() ? response()->json(['success' => false, 'message' => $message], 410) : back()->withErrors(['email' => $message]);
    }
}
