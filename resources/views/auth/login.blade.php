<x-guest-layout :hide-nav="true" :hide-footer="true" :noindex="true" title="Sign in — {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}">
    @include('auth.partials.styles')
    <main class="gdh-auth">
        <aside class="gdh-auth-photo" aria-label="Gym workspace">
            <a class="gdh-auth-brand" href="{{ route('home') }}" aria-label="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }} home"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
            <div class="gdh-auth-story">
                <span class="tag">Built for Indian gyms</span>
                <h2>Run your gym with confidence.</h2>
                <p>Members, attendance, fees and daily operations in one reliable workspace.</p>
                <ul class="gdh-auth-points">
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>Fee reminders on WhatsApp</li>
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>QR attendance</li>
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>Trainer plans</li>
                </ul>
            </div>
        </aside>

        <section class="gdh-auth-panel">
            <div class="gdh-auth-top">
                <a class="m-brand" href="{{ route('home') }}" aria-label="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }} home" style="margin-left:0"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
                <span>New here? <a href="{{ route('register') }}">Start free</a></span>
            </div>

            <div class="gdh-auth-body" x-data="{ showPassword: false, submitting: false }">
                <span class="gdh-auth-eyebrow">Welcome back</span>
                <h1>Sign in to your workspace</h1>
                <p class="gdh-auth-lead">Use your registered email, mobile number or member ID.</p>

                @if ($errors->any())
                    <div class="gdh-auth-msg error" role="alert"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span>{{ $errors->first() }}</span></div>
                @endif
                @if (session('status'))
                    <div class="gdh-auth-msg success" role="status"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg><span>{{ session('status') }}</span></div>
                @endif

                <form action="{{ route('login.post') }}" method="POST" @submit="submitting = true" class="gdh-auth-form">
                    @csrf
                    <div>
                        <div class="gdh-auth-label-row"><label for="email" class="gdh-auth-label">Email, mobile number or member ID</label></div>
                        <input type="text" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" autocapitalize="none" spellcheck="false" class="gdh-auth-field" placeholder="Enter your login details">
                    </div>
                    <div>
                        <div class="gdh-auth-label-row">
                            <label for="password" class="gdh-auth-label">Password</label>
                            <a href="{{ route('password.request') }}" class="gdh-auth-link">Forgot password?</a>
                        </div>
                        <div class="gdh-auth-password">
                            <input type="password" :type="showPassword ? 'text' : 'password'" id="password" name="password" required autocomplete="current-password" class="gdh-auth-field" placeholder="Enter your password">
                            <button type="button" @click="showPassword = !showPassword" :aria-pressed="showPassword" aria-controls="password" :aria-label="showPassword ? 'Hide password' : 'Show password'" class="gdh-auth-show"><span x-text="showPassword ? 'Hide' : 'Show'">Show</span></button>
                        </div>
                    </div>
                    <label class="gdh-auth-check"><input type="checkbox" name="remember" @checked(old('remember'))><span>Keep me signed in</span></label>
                    <button type="submit" :disabled="submitting" :aria-busy="submitting" class="gdh-auth-btn"><span x-text="submitting ? 'Signing in…' : 'Sign in'">Sign in</span></button>
                </form>

                <p class="gdh-auth-foot">New to {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}? <a href="{{ route('register') }}">Create a gym account</a></p>
            </div>

            <div class="gdh-auth-copy">{{ $platformSettings['footer_copyright'] ?? ('© ' . date('Y') . ' ' . ($platformSettings['app_name'] ?? 'GymDeskHub')) }}</div>
        </section>
    </main>
</x-guest-layout>
