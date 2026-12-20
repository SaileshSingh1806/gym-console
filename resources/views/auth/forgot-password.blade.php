<x-guest-layout :hide-nav="true" :hide-footer="true" :noindex="true" title="Reset password — {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}">
    @include('auth.partials.styles')
    @php($sent = session('status') && ! $errors->any())
    <main class="gdh-auth">
        <aside class="gdh-auth-photo" aria-label="Gym workspace">
            <a class="gdh-auth-brand" href="{{ route('home') }}" aria-label="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }} home"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
            <div class="gdh-auth-story">
                <span class="tag">Account recovery</span>
                <h2>Back in your workspace in a minute.</h2>
                <p>We email a secure, single-use link to the address registered on your gym owner account.</p>
            </div>
        </aside>

        <section class="gdh-auth-panel">
            <div class="gdh-auth-top">
                <a class="m-brand" href="{{ route('home') }}" aria-label="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }} home" style="margin-left:0"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
                <a class="back" href="{{ route('login') }}" style="margin-left:auto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>Back to sign in</a>
            </div>

            <div class="gdh-auth-body" x-data="{ submitting: false }">
                @if ($sent)
                    <div class="gdh-auth-mark ok" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></div>
                    <span class="gdh-auth-eyebrow">Check your inbox</span>
                    <h1>Reset link on its way</h1>
                    <p class="gdh-auth-lead">
                        @if (old('email'))If a gym owner account matches <strong>{{ old('email') }}</strong>, we have sent a secure reset link to it.@else{{ session('status') }}@endif
                        The link works for 60 minutes and can be used once.
                    </p>
                    <ul class="gdh-rules" aria-label="If the email does not arrive">
                        <li><span class="dot" aria-hidden="true"></span>Look in your spam or promotions folder</li>
                        <li><span class="dot" aria-hidden="true"></span>Make sure you used the email on your owner account</li>
                    </ul>
                    <div class="gdh-auth-form" style="margin-top:24px">
                        @if (old('email'))
                            <form method="POST" action="{{ route('password.email') }}" @submit="submitting = true">@csrf
                                <input type="hidden" name="email" value="{{ old('email') }}">
                                <button type="submit" :disabled="submitting" class="gdh-auth-btn secondary"><span x-text="submitting ? 'Sending…' : 'Send the link again'">Send the link again</span></button>
                            </form>
                        @endif
                        <a href="{{ route('login') }}" class="gdh-auth-btn">Back to sign in</a>
                    </div>
                @else
                    <div class="gdh-auth-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></div>
                    <span class="gdh-auth-eyebrow">Gym owners</span>
                    <h1>Forgot your password?</h1>
                    <p class="gdh-auth-lead">Enter the email on your gym owner account and we will send you a secure link to choose a new password.</p>

                    @if ($errors->any())
                        <div class="gdh-auth-msg error" role="alert"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span>{{ $errors->first() }}</span></div>
                    @endif

                    <form method="POST" action="{{ route('password.email') }}" class="gdh-auth-form" @submit="submitting = true">@csrf
                        <div>
                            <div class="gdh-auth-label-row"><label for="email" class="gdh-auth-label">Owner email</label></div>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" class="gdh-auth-field" placeholder="owner@yourgym.com">
                        </div>
                        <button type="submit" :disabled="submitting" :aria-busy="submitting" class="gdh-auth-btn"><span x-text="submitting ? 'Sending…' : 'Send reset link'">Send reset link</span></button>
                    </form>

                    <p class="gdh-auth-foot">Member or trainer? Ask your gym reception to reset your password. They can do it from the console in a few seconds.</p>
                @endif
            </div>

            <div class="gdh-auth-copy">{{ $platformSettings['footer_copyright'] ?? ('© ' . date('Y') . ' ' . ($platformSettings['app_name'] ?? 'GymDeskHub')) }}</div>
        </section>
    </main>
</x-guest-layout>
