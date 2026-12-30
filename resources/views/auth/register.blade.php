<x-guest-layout 
     :hide-nav="true" :hide-footer="true" title="Create an account — GymDeskHub"
    meta-description="Create your GymDeskHub workspace and choose a subscription plan."
>
    <style>
.gdh-register {
    font:400 15px/1.5 Inter,system-ui,sans-serif;color:#111;background:white;
    min-height:100dvh;color-scheme:light;overflow-wrap:anywhere;
}
.gdh-register h1 {font-size:clamp(34px,4vw,56px);font-weight:700;line-height:1.08;letter-spacing:-.05em}
.gdh-register h2 {font-size:23px;letter-spacing:-.035em}
.gdh-register :focus-visible,.gdh-register .register-plan:focus-within {outline:3px solid #2563eb;outline-offset:3px}
.gdh-register input:not([type=radio]):not([type=hidden]) {min-height:48px;font-size:16px;border:1px solid #949499;border-radius:12px;color:#111;background:white}
.gdh-register input::placeholder {color:#717175}
.gdh-register .register-plan {border-radius:20px;padding:22px;min-width:0}
.gdh-register .chosen-plan {background:#f5f5f7;border-color:#111;box-shadow:0 0 0 1px #111}
.gdh-register .other-plan {background:white;border-color:#ccc}
.gdh-register .other-plan:hover {border-color:#777}
.gdh-register .active-choice,.gdh-register button[type=submit] {background:#101010;color:white;border-color:#111}
.gdh-register button[type=submit],.gdh-register .register-plan button {min-height:46px;border-radius:99px;font-weight:600}
.gdh-register a {color:#111;text-decoration:underline;text-underline-offset:3px}
.gdh-register header,.gdh-register footer {flex-wrap:wrap;row-gap:10px}
.gdh-register form > div {padding-block:16px}
</style>
    <div class="gdh-register">
    <header class="max-w-6xl mx-auto px-5 sm:px-8 flex items-center justify-between gap-4 min-h-[72px] border-b border-gray-200">
        <a href="{{ route('home') }}" aria-label="Back to website"><img src="{{ asset('images/gymdeskhub-official-light.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}" class="h-8 w-auto object-contain max-w-[180px]"></a>
        <a href="{{ route('contact') }}" class="text-sm text-black hover:underline">Contact support</a>
    </header>
    <div class="py-8 sm:py-10 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 relative" x-data="{ 
        planId: '{{ (int) old('plan_id', $selectedPlan?->id ?? 1) }}', 
        showPassword: false,
        showConfirmPassword: false
    }">

        <!-- Header -->
        <div class="mb-6 sm:mb-8 relative z-10">
            <h1 class="text-2xl sm:text-3xl font-semibold text-black tracking-tight">
                Create your gym workspace
            </h1>
            <p class="text-sm text-gray-600 mt-2 max-w-xl leading-relaxed">
                Choose a plan, enter your details and verify your email to get started.
            </p>
        </div>

        <!-- Error Alerts -->
        @if ($errors->any())
            <div class="p-4 sm:p-5 rounded-lg bg-rose-500/10 border border-rose-500/25 text-red-800 text-xs sm:text-sm mb-6 sm:mb-8">
                <div class="font-medium mb-1 flex items-center gap-2 text-red-800">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>Please review the form:</span>
                </div>
                <ul class="list-disc list-inside space-y-0.5 pl-5 text-xs text-red-800">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('register.post') }}" method="POST" class="space-y-6 relative z-10">
            @csrf
            <!-- Strict Annual Billing Input -->
            <input type="hidden" name="billing_cycle" value="yearly">

            <!-- Plan Selection Section -->
            <div class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-2 border-b border-gray-200">
                    <div>
                        <h2 class="text-sm sm:text-base font-semibold text-black">1. Choose a plan</h2>
                        <p class="text-xs text-gray-600 mt-0.5">Compare annual prices and account limits.</p>
                    </div>

                    <span class="text-xs text-gray-600">Billed annually</span>
                </div>

                <!-- Plans Grid (Fully Responsive) -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-stretch">
                    @foreach($plans as $plan)
                        <div @click="planId = '{{ $plan->id }}'"
                             :class="planId == '{{ $plan->id }}' ? 'chosen-plan' : 'other-plan'"
                             class="register-plan p-4 rounded-lg border cursor-pointer transition-colors relative flex flex-col justify-between group">
                            
                            <input type="radio" name="plan_id" value="{{ $plan->id }}" x-model="planId" class="sr-only" aria-label="Select {{ $plan->name }}">
                            
                            @if($plan->is_popular)
                                <div class="text-xs text-black font-medium mb-2">
                                    Popular
                                </div>
                            @endif

                            <div>
                                <div class="flex items-center justify-between mb-3">
                                    <h3 class="font-semibold text-lg text-black group-hover:text-black transition-colors">{{ $plan->name }}</h3>
                                    <div class="w-5 h-5 rounded-full border-2 flex items-center justify-center transition-all shrink-0"
                                         :class="planId == '{{ $plan->id }}' ? 'active-choice' : 'border-slate-700'">
                                        <div class="w-2 h-2 rounded-full bg-white" x-show="planId == '{{ $plan->id }}'"></div>
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <div class="text-2xl font-semibold text-black">
                                        ₹{{ number_format($plan->price_yearly, 0) }}
                                        <span class="text-xs font-semibold text-gray-600">/ year</span>
                                    </div>
                                    @if($plan->price_yearly > 0)
                                        <span class="text-xs text-black font-semibold block mt-1">
                                            Equivalent to ₹{{ number_format(round($plan->price_yearly / 12), 0) }} / month
                                        </span>
                                    @else
                                        <span class="text-xs text-gray-600 font-semibold block mt-1">Free plan</span>
                                    @endif
                                    <span class="text-xs text-gray-600 block mt-1.5 leading-relaxed">{{ $plan->description ?? '' }}</span>
                                </div>

                                <div class="space-y-1.5 text-sm text-gray-600 border-t border-gray-200 pt-3 mb-3">
                                    <div class="flex items-center gap-2">
                                        <span class="text-gray-600 font-medium">✓</span>
                                        <span><strong>{{ $plan->member_limit === -1 ? 'Unlimited' : number_format($plan->member_limit) }}</strong> Active Members</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-gray-600 font-medium">✓</span>
                                        <span><strong>{{ $plan->branch_limit }}</strong> Branch Location{{ $plan->branch_limit > 1 ? 's' : '' }}</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-gray-600 font-medium">✓</span>
                                        <span><strong>{{ $plan->staff_limit }}</strong> Staff / Trainer Logins</span>
                                    </div>
                                </div>
                            </div>

                            <div class="pt-2">
                                <button type="button" @click="planId = '{{ $plan->id }}'" 
                                        :class="planId == '{{ $plan->id }}' ? 'active-choice' : 'bg-gray-100 text-black font-semibold hover:bg-gray-200'" 
                                        class="w-full py-2 rounded-md text-sm transition-colors cursor-pointer">
                                    <span x-text="planId == '{{ $plan->id }}' ? 'Selected' : 'Select plan'"></span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Gym & Account Details Section (Responsive Matte Form) -->
            <div class="p-4 sm:p-6 rounded-lg bg-gray-50 border border-gray-200 space-y-5">
                <div class="border-b border-gray-200 pb-4">
                    <h2 class="text-sm sm:text-base font-semibold text-black">2. Gym and account details</h2>
                    <p class="text-xs text-gray-600 mt-0.5">Use these details to sign in to your workspace.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="register-gym_name" class="block text-xs font-semibold text-gray-600 mb-1.5">Gym or business name <span class="text-black">*</span></label>
                        <input type="text" name="gym_name" id="register-gym_name" value="{{ old('gym_name', $pending['gym_name'] ?? '') }}" placeholder="e.g. Apex Fitness Studio" required 
                               class="w-full px-3 py-2.5 rounded-md bg-white border border-gray-200 text-black placeholder-slate-500 focus:border-black focus:outline-none text-sm transition-colors font-normal">
                    </div>

                    <div>
                        <label for="register-branch_name" class="block text-xs font-semibold text-gray-600 mb-1.5">Primary branch (optional)</label>
                        <input type="text" name="branch_name" id="register-branch_name" value="{{ old('branch_name', $pending['branch_name'] ?? '') }}" placeholder="e.g. Flagship Center" 
                               class="w-full px-3 py-2.5 rounded-md bg-white border border-gray-200 text-black placeholder-slate-500 focus:border-black focus:outline-none text-sm transition-colors font-normal">
                    </div>

                    <div>
                        <label for="register-owner_name" class="block text-xs font-semibold text-gray-600 mb-1.5">Full name <span class="text-black">*</span></label>
                        <input type="text" name="owner_name" id="register-owner_name" value="{{ old('owner_name', $pending['owner_name'] ?? '') }}" placeholder="e.g. Vikram Rathore" required 
                               class="w-full px-3 py-2.5 rounded-md bg-white border border-gray-200 text-black placeholder-slate-500 focus:border-black focus:outline-none text-sm transition-colors font-normal">
                    </div>

                    <div>
                        <label for="register-email" class="block text-xs font-semibold text-gray-600 mb-1.5">Email address <span class="text-black">*</span></label>
                        <input type="email" name="email" id="register-email" value="{{ old('email', $pending['email'] ?? '') }}" placeholder="owner@yourgym.com" required 
                               class="w-full px-3 py-2.5 rounded-md bg-white border border-gray-200 text-black placeholder-slate-500 focus:border-black focus:outline-none text-sm transition-colors font-normal">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="register-phone" class="block text-xs font-semibold text-gray-600 mb-1.5">Phone / WhatsApp (optional)</label>
                        <input type="tel" name="phone" id="register-phone" value="{{ old('phone', $pending['phone'] ?? '') }}" placeholder="+91 98765 43210" 
                               class="w-full px-3 py-2.5 rounded-md bg-white border border-gray-200 text-black placeholder-slate-500 focus:border-black focus:outline-none text-sm transition-colors font-normal">
                    </div>

                    <div>
                        <label for="register-password" class="block text-xs font-semibold text-gray-600 mb-1.5">Password <span class="text-black">*</span></label>
                        <div class="relative">
                            <input type="password" autocomplete="new-password" :type="showPassword ? 'text' : 'password'" name="password" id="register-password" required minlength="8" placeholder="At least 8 characters" 
                                   class="w-full pl-3 pr-16 py-2.5 rounded-md bg-white border border-gray-200 text-black placeholder-slate-500 focus:border-black focus:outline-none text-sm transition-colors font-normal">
                            <button type="button" @click="showPassword = !showPassword" class="absolute right-2 inset-y-1 px-2 text-gray-600 hover:text-black text-xs cursor-pointer" :aria-pressed="showPassword" :aria-label="showPassword ? 'Hide password' : 'Show password'">
                                <span x-text="showPassword ? 'Hide' : 'Show'">Show</span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="register-password_confirmation" class="block text-xs font-semibold text-gray-600 mb-1.5">Confirm password <span class="text-black">*</span></label>
                        <div class="relative">
                            <input type="password" autocomplete="new-password" :type="showConfirmPassword ? 'text' : 'password'" name="password_confirmation" id="register-password_confirmation" required minlength="8" placeholder="Repeat your password" 
                                   class="w-full pl-3 pr-16 py-2.5 rounded-md bg-white border border-gray-200 text-black placeholder-slate-500 focus:border-black focus:outline-none text-sm transition-colors font-normal">
                            <button type="button" @click="showConfirmPassword = !showConfirmPassword" class="absolute right-2 inset-y-1 px-2 text-gray-600 hover:text-black text-xs cursor-pointer" :aria-pressed="showConfirmPassword" :aria-label="showConfirmPassword ? 'Hide password' : 'Show password'">
                                <span x-text="showConfirmPassword ? 'Hide' : 'Show'">Show</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="pt-5 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <p class="text-xs text-gray-600 text-center sm:text-left">
                        By signing up, you agree to our <a href="{{ route('terms') }}" class="text-black hover:underline">Terms of Service</a> &amp; <a href="{{ route('privacy') }}" class="text-black hover:underline">Privacy Policy</a>.
                    </p>
                    <button type="submit" 
                            class="w-full sm:w-auto px-5 py-3 rounded-md active-choice font-medium text-sm transition-colors cursor-pointer flex items-center justify-center gap-2">
                        <span>Create account</span>
                    </button>
                </div>
            </div>
        </form>

        <div class="mt-8 text-center text-xs text-gray-600 relative z-10">
            <span>Already have an account?</span>
            <a href="{{ route('login') }}" class="text-black font-medium hover:underline ml-1">Sign in</a>
        </div>
    </div>
    <footer class="max-w-6xl mx-auto px-5 sm:px-8 py-5 border-t border-gray-200 flex justify-between gap-4 text-xs text-gray-600"><span>{{ $platformSettings['footer_copyright'] ?? ('© ' . date('Y') . ' GymDeskHub') }}</span><a href="{{ route('home') }}" class="text-black hover:underline">Back to website</a></footer>
    </div>
</x-guest-layout>
