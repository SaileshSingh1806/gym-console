<x-guest-layout :hide-nav="true" :hide-footer="true" :noindex="true" title="Sign in — {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}">
    @include('auth.partials.workspace-style')
    <div class="gdh-auth account-split">
        @include('auth.partials.workspace-photo')

        <section class="gdh-auth-panel">
            <div class="gdh-auth-top">
                <a class="m-brand" href="{{ route('home') }}" aria-label="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }} home" style="margin-left:0"><img src="{{ asset('images/gymdeskhub-official-light.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
                <a href="{{ route('home') }}">← Back to website</a>
            </div>

            <div class="gdh-auth-body" x-data="{ visible: false, submitting: false }">
                <h1>Welcome back.</h1>
                <p class="gdh-auth-lead">Sign in to GymDesk Hub.</p>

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
                        <input type="text" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" autocapitalize="none" spellcheck="false" class="gdh-auth-field">
                    </div>
                    <div>
                        <div class="gdh-auth-label-row">
                            <label for="password" class="gdh-auth-label">Password</label>
                            <a href="{{ route('password.request') }}" class="gdh-auth-link">Forgot password?</a>
                        </div>
                        <div class="gdh-auth-password">
                            <input type="password" :type="visible ? 'text' : 'password'" id="password" name="password" required autocomplete="current-password" class="gdh-auth-field">
                            @include('auth.partials.password-eye', ['inputId' => 'password'])
                        </div>
                    </div>
                    <label class="gdh-auth-check"><input type="checkbox" name="remember" @checked(old('remember'))><span>Keep me signed in</span></label>
                    <button type="submit" :disabled="submitting" :aria-busy="submitting" class="gdh-auth-btn"><span x-text="submitting ? 'Signing in…' : 'Sign in →'">Sign in →</span></button>
                </form>

                <p class="gdh-auth-foot">New to {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}? <a href="{{ route('register') }}">Create an account</a></p>
            </div>

            <div class="gdh-auth-copy">{{ $platformSettings['footer_copyright'] ?? ('© ' . date('Y') . ' ' . ($platformSettings['app_name'] ?? 'GymDeskHub')) }}</div>
        </section>
    </div>
</x-guest-layout>
