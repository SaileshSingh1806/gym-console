<x-guest-layout :hide-nav="true" :hide-footer="true" :noindex="true" title="Choose a new password — {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}">
    @include('auth.partials.styles')
    @php($emailValue = old('email', $email))
    <main class="gdh-auth">
        <aside class="gdh-auth-photo" aria-label="Gym workspace">
            <a class="gdh-auth-brand" href="{{ route('home') }}" aria-label="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }} home"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
            <div class="gdh-auth-story">
                <span class="tag">Account recovery</span>
                <h2>One last step to secure your account.</h2>
                <p>Choose a strong password that you do not use anywhere else. You will sign in with it straight after.</p>
            </div>
        </aside>

        <section class="gdh-auth-panel">
            <div class="gdh-auth-top">
                <a class="m-brand" href="{{ route('home') }}" aria-label="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }} home" style="margin-left:0"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
                <a class="back" href="{{ route('login') }}" style="margin-left:auto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>Back to sign in</a>
            </div>

            <div class="gdh-auth-body" x-data="resetPasswordForm()">
                <div class="gdh-auth-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6v6c0 5 3.4 8.2 8 9 4.6-.8 8-4 8-9V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg></div>
                <span class="gdh-auth-eyebrow">Gym owner account</span>
                <h1>Choose a new password</h1>
                <p class="gdh-auth-lead">Pick something you have not used on another site. At least 8 characters.</p>

                @if ($errors->any())
                    <div class="gdh-auth-msg error" role="alert"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span>{{ $errors->first() }}</span></div>
                @endif

                <form method="POST" action="{{ route('password.update') }}" class="gdh-auth-form" @submit="submitting = true">@csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <div>
                        <div class="gdh-auth-label-row"><label for="email" class="gdh-auth-label">Owner email</label></div>
                        <input id="email" name="email" type="email" value="{{ $emailValue }}" required autocomplete="email" class="gdh-auth-field" @if($emailValue) readonly @endif>
                    </div>
                    <div>
                        <div class="gdh-auth-label-row"><label for="password" class="gdh-auth-label">New password</label></div>
                        <div class="gdh-auth-password">
                            <input id="password" name="password" :type="show ? 'text' : 'password'" type="password" x-model="password" required minlength="8" autocomplete="new-password" class="gdh-auth-field" placeholder="At least 8 characters">
                            <button type="button" @click="show = !show" :aria-pressed="show" aria-controls="password" :aria-label="show ? 'Hide password' : 'Show password'" class="gdh-auth-show"><span x-text="show ? 'Hide' : 'Show'">Show</span></button>
                        </div>
                        <div class="gdh-meter" :data-level="score" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
                        <p class="gdh-meter-label" aria-live="polite" x-text="password ? label : 'Password strength'">Password strength</p>
                    </div>
                    <div>
                        <div class="gdh-auth-label-row"><label for="password_confirmation" class="gdh-auth-label">Confirm new password</label></div>
                        <input id="password_confirmation" name="password_confirmation" :type="show ? 'text' : 'password'" type="password" x-model="confirm" required autocomplete="new-password" class="gdh-auth-field" placeholder="Type it once more">
                    </div>
                    <ul class="gdh-rules" aria-label="Password requirements" style="margin-top:-4px">
                        <template x-for="rule in rules" :key="rule.text">
                            <li :class="rule.ok && 'ok'"><span class="dot"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></span><span x-text="rule.text"></span></li>
                        </template>
                    </ul>
                    <button type="submit" :disabled="submitting || !canSubmit" :aria-busy="submitting" class="gdh-auth-btn"><span x-text="submitting ? 'Saving…' : 'Reset password'">Reset password</span></button>
                </form>
            </div>

            <div class="gdh-auth-copy">{{ $platformSettings['footer_copyright'] ?? ('© ' . date('Y') . ' ' . ($platformSettings['app_name'] ?? 'GymDeskHub')) }}</div>
        </section>
    </main>
    <script>
        function resetPasswordForm() {
            return {
                password: '', confirm: '', show: false, submitting: false,
                get rules() {
                    return [
                        { text: 'At least 8 characters', ok: this.password.length >= 8 },
                        { text: 'Tip: mix letters and numbers', ok: /[a-z]/i.test(this.password) && /\d/.test(this.password) },
                        { text: 'Both passwords match', ok: this.password.length > 0 && this.password === this.confirm },
                    ];
                },
                get score() {
                    const p = this.password;
                    if (!p) return 0;
                    let s = 0;
                    if (p.length >= 8) s++;
                    if (p.length >= 12) s++;
                    if (/[a-z]/.test(p) && /[A-Z]/.test(p)) s++;
                    if (/\d/.test(p) && /[^A-Za-z0-9]/.test(p)) s++;
                    return Math.max(1, s);
                },
                get label() { return ['', 'Weak', 'Fair', 'Good', 'Strong'][this.score]; },
                get canSubmit() { return this.password.length >= 8 && this.password === this.confirm; },
            };
        }
    </script>
</x-guest-layout>
