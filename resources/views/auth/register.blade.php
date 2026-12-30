<x-guest-layout 
     :hide-nav="true" :hide-footer="true" title="Create an account — GymDeskHub"
    meta-description="Create your GymDeskHub workspace and choose a subscription plan."
>
    @include('auth.partials.workspace-style')
    <div class="gdh-auth account-split">
        @include('auth.partials.workspace-photo')
        <section class="gdh-auth-panel">
            <div class="gdh-auth-top">
                <a class="m-brand" href="{{ route('home') }}" aria-label="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }} home" style="margin-left:0"><img src="{{ asset('images/gymdeskhub-official-light.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
                <a href="{{ route('home') }}">← Back to website</a>
            </div>
            <div class="gdh-auth-body signup-body">
                <h1>Create your gym account.</h1>
                <p class="gdh-auth-lead">Already registered? <a href="{{ route('login') }}">Sign in</a></p>
                @if ($errors->any())
                    <ul role="alert" class="gdh-auth-msg error">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif

                <form action="{{ route('register.post') }}" method="POST" class="gdh-auth-form">
                    @csrf
                    <input type="hidden" name="billing_cycle" value="yearly">
                    <div class="whole">
                        <div class="gdh-auth-label-row">
                            <label class="gdh-auth-label" for="plan_id">Annual plan</label>
                            <a href="{{ route('pricing') }}#compare-plans" target="_blank" rel="noopener">Compare plans ↗</a>
                        </div>
                        <select class="gdh-auth-field" name="plan_id" id="plan_id" required>
                            <option value="">Choose a plan</option>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" @selected((string) old('plan_id', $selectedPlan?->id ?? $pending['plan_id'] ?? '') === (string) $plan->id)>
                                    {{ $plan->name }} — ₹{{ number_format($plan->price_yearly, 0) }} / year{{ $plan->price_yearly > 0 ? ' + applicable taxes' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <div class="gdh-auth-label-row"><label class="gdh-auth-label" for="register-gym_name">Gym name</label></div>
                        <input type="text" name="gym_name" id="register-gym_name" value="{{ old('gym_name', $pending['gym_name'] ?? '') }}" required autocomplete="organization" class="gdh-auth-field">
                    </div>
                    <div>
                        <div class="gdh-auth-label-row"><label class="gdh-auth-label" for="register-branch_name">Primary branch (optional)</label></div>
                        <input type="text" name="branch_name" id="register-branch_name" value="{{ old('branch_name', $pending['branch_name'] ?? '') }}" autocomplete="off" class="gdh-auth-field">
                    </div>
                    <div>
                        <div class="gdh-auth-label-row"><label class="gdh-auth-label" for="register-owner_name">Full name</label></div>
                        <input type="text" name="owner_name" id="register-owner_name" value="{{ old('owner_name', $pending['owner_name'] ?? '') }}" required autocomplete="name" class="gdh-auth-field">
                    </div>
                    <div>
                        <div class="gdh-auth-label-row"><label class="gdh-auth-label" for="register-phone">Phone (optional)</label></div>
                        <input type="tel" name="phone" id="register-phone" value="{{ old('phone', $pending['phone'] ?? '') }}" autocomplete="tel" class="gdh-auth-field">
                    </div>
                    <div class="whole">
                        <div class="gdh-auth-label-row"><label class="gdh-auth-label" for="register-email">Email address</label></div>
                        <input type="email" name="email" id="register-email" value="{{ old('email', $pending['email'] ?? '') }}" required autocomplete="email" class="gdh-auth-field">
                    </div>
                    @foreach (['password' => 'Password', 'password_confirmation' => 'Confirm password'] as $key => $label)
                        <div x-data="{ visible: false }">
                            <div class="gdh-auth-label-row"><label class="gdh-auth-label" for="register-{{ $key }}">{{ $label }}</label></div>
                            <div class="gdh-auth-password">
                                <input class="gdh-auth-field" type="password" :type="visible ? 'text' : 'password'"
                                       id="register-{{ $key }}" name="{{ $key }}" required minlength="8" autocomplete="new-password">
                                @include('auth.partials.password-eye', ['inputId' => 'register-'.$key])
                            </div>
                        </div>
                    @endforeach
                    <p class="whole agreement">By signing up, you agree to the <a href="{{ route('terms') }}">Terms</a> and <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>
                    <button type="submit" class="whole gdh-auth-btn">Create account →</button>
                </form>
            </div>
            <div class="gdh-auth-copy">{{ $platformSettings['footer_copyright'] ?? ('© ' . date('Y') . ' ' . ($platformSettings['app_name'] ?? 'GymDeskHub')) }}</div>
        </section>
    </div>
</x-guest-layout>
