<x-guest-layout :hide-nav="true" :hide-footer="true" :noindex="true" title="Sign in — {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap');
        .gdh-auth { --ink:#111315; --muted:#686d75; --line:#dfe2e6; --accent:#f5a623; min-height:100vh; min-height:100dvh; display:grid; grid-template-columns:minmax(0,1.06fr) minmax(430px,.94fr); background:#f5f5f3; color:var(--ink); font-family:'Plus Jakarta Sans',system-ui,sans-serif; color-scheme:light; }
        .gdh-auth * { box-sizing:border-box; }
        .gdh-auth :focus-visible { outline:3px solid rgba(245,166,35,.35); outline-offset:2px; }
        .gdh-auth-visual { position:relative; min-height:100vh; overflow:hidden; background:#17191b url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=1800&q=88') center/cover no-repeat; }
        .gdh-auth-visual::after { content:''; position:absolute; inset:0; background:linear-gradient(180deg,rgba(8,9,10,.1) 25%,rgba(8,9,10,.88) 100%); }
        .gdh-auth-brand { position:absolute; z-index:2; top:38px; left:42px; display:inline-flex; padding:12px 15px; border-radius:10px; background:rgba(10,11,12,.72); backdrop-filter:blur(12px); }
        .gdh-auth-brand img { display:block; height:29px; width:auto; max-width:190px; }
        .gdh-auth-story { position:absolute; z-index:2; left:clamp(32px,5vw,72px); right:48px; bottom:clamp(38px,7vh,76px); max-width:610px; color:#fff; }
        .gdh-auth-story span { display:inline-flex; align-items:center; gap:8px; font-size:12px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
        .gdh-auth-story span::before { content:''; width:28px; height:2px; background:var(--accent); }
        .gdh-auth-story h2 { max-width:570px; margin:16px 0 14px; font-size:clamp(38px,4.5vw,66px); line-height:1.02; letter-spacing:-.055em; font-weight:700; }
        .gdh-auth-story p { margin:0; max-width:500px; color:rgba(255,255,255,.72); font-size:15px; line-height:1.7; }
        .gdh-auth-panel { min-height:100vh; min-height:100dvh; display:flex; flex-direction:column; background:#fff; }
        .gdh-auth-panel-top { display:flex; justify-content:flex-end; align-items:center; min-height:78px; padding:0 clamp(28px,5vw,64px); border-bottom:1px solid #eceeed; color:var(--muted); font-size:13px; }
        .gdh-auth-panel-top a { color:var(--ink); font-weight:600; margin-left:7px; text-decoration:none; }
        .gdh-auth-form-wrap { width:100%; max-width:500px; margin:auto; padding:50px clamp(28px,5vw,64px); }
        .gdh-auth-eyebrow { color:#9a650d; font-size:12px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
        .gdh-auth h1 { margin:10px 0 8px; font-size:clamp(32px,3vw,43px); line-height:1.12; letter-spacing:-.045em; font-weight:700; }
        .gdh-auth-description { margin:0 0 32px; color:var(--muted); font-size:14px; line-height:1.65; }
        .gdh-auth-notice { margin-bottom:20px; border:1px solid #e0e2e5; border-left:3px solid currentColor; border-radius:9px; background:#fafafa; padding:12px 14px; font-size:13px; }
        .gdh-auth-form { display:grid; gap:20px; }
        .gdh-auth-label-row { display:flex; align-items:baseline; justify-content:space-between; gap:12px; margin-bottom:8px; }
        .gdh-auth-label { color:#292c30; font-size:13px; font-weight:600; }
        .gdh-auth-owner-reset { color:#8a5a0a; font-size:12px; font-weight:600; text-decoration:none; }
        .gdh-auth-owner-reset:hover { text-decoration:underline; text-underline-offset:3px; }
        .gdh-auth-field { display:block; width:100%; min-height:50px; border:1px solid var(--line); border-radius:9px; background:#fff; color:var(--ink); padding:13px 14px; font:inherit; font-size:14px; transition:border-color .15s,box-shadow .15s; }
        .gdh-auth-field::placeholder { color:#9ca1a8; }
        .gdh-auth-field:focus { border-color:#c78417; box-shadow:0 0 0 3px rgba(245,166,35,.12); outline:0; }
        .gdh-auth-password { position:relative; }
        .gdh-auth-password input { padding-right:68px; }
        .gdh-auth-show { position:absolute; top:7px; right:7px; bottom:7px; border:0; border-radius:6px; background:#f1f2f2; color:#545960; padding:0 11px; font:inherit; font-size:12px; font-weight:600; cursor:pointer; }
        .gdh-auth-remember { display:flex; align-items:center; gap:9px; color:#545960; font-size:13px; cursor:pointer; }
        .gdh-auth-remember input { width:16px; height:16px; accent-color:#c98516; }
        .gdh-auth-submit { width:100%; min-height:50px; border:0; border-radius:9px; background:#16181a; color:#fff; font:inherit; font-size:14px; font-weight:700; cursor:pointer; transition:background .15s,transform .15s; }
        .gdh-auth-submit:hover:not(:disabled) { background:#292c30; }
        .gdh-auth-submit:active:not(:disabled) { transform:translateY(1px); }
        .gdh-auth-submit:disabled { opacity:.65; cursor:wait; }
        .gdh-auth-foot { margin:28px 0 0; padding-top:22px; border-top:1px solid #eceeed; color:var(--muted); font-size:13px; }
        .gdh-auth-foot a { color:var(--ink); font-weight:700; text-decoration:none; }
        .gdh-auth-copyright { padding:20px clamp(28px,5vw,64px); color:#8b9097; font-size:12px; }
        @media(max-width:800px) {
            .gdh-auth { display:block; min-height:100dvh; background:#111315 url('https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=1100&q=86') center/cover fixed no-repeat; padding:18px; }
            .gdh-auth::before { content:''; position:fixed; inset:0; background:rgba(7,8,9,.64); }
            .gdh-auth-visual { display:none; }
            .gdh-auth-panel { position:relative; min-height:calc(100dvh - 36px); border-radius:18px; background:rgba(255,255,255,.96); overflow:hidden; box-shadow:0 24px 70px rgba(0,0,0,.32); }
            .gdh-auth-panel-top { min-height:68px; padding:0 24px; }
            .gdh-auth-form-wrap { max-width:460px; padding:42px 24px 28px; }
            .gdh-auth h1 { font-size:34px; }
            .gdh-auth-field { font-size:16px; }
            .gdh-auth-copyright { padding:18px 24px 22px; }
        }
        @media(max-width:390px) { .gdh-auth { padding:0; } .gdh-auth-panel { min-height:100dvh; border-radius:0; } .gdh-auth-panel-top { padding:0 20px; } .gdh-auth-form-wrap { padding:34px 20px 24px; } }
    </style>
    <main class="gdh-auth">
        <aside class="gdh-auth-visual" aria-label="Modern gym workspace">
            <a class="gdh-auth-brand" href="{{ route('home') }}" aria-label="GymDeskHub home"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="{{ $platformSettings['app_name'] ?? 'GymDeskHub' }}"></a>
            <div class="gdh-auth-story"><span>Built for modern gyms</span><h2>Run your gym with confidence.</h2><p>Members, attendance, billing and daily operations—organized in one reliable workspace.</p></div>
        </aside>
        <section class="gdh-auth-panel">
            <div class="gdh-auth-panel-top">Need an account? <a href="{{ route('register') }}">Start free</a></div>
            <div class="gdh-auth-form-wrap" x-data="{ showPassword: false, submitting: false }">
                <span class="gdh-auth-eyebrow">Welcome back</span>
                <h1>Sign in to your workspace</h1>
                <p class="gdh-auth-description">Use your registered email, mobile number or member ID.</p>
                @if ($errors->any())<div class="gdh-auth-notice text-rose-700" role="alert">{{ $errors->first() }}</div>@endif
                @if (session('status'))<div class="gdh-auth-notice text-emerald-700" role="status">{{ session('status') }}</div>@endif
                <form action="{{ route('login.post') }}" method="POST" @submit="submitting = true" class="gdh-auth-form">
                    @csrf
                    <div><div class="gdh-auth-label-row"><label for="email" class="gdh-auth-label">Email, mobile number or member ID</label></div><input type="text" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" autocapitalize="none" spellcheck="false" class="gdh-auth-field" placeholder="Enter your login details"></div>
                    <div>
                        <div class="gdh-auth-label-row"><label for="password" class="gdh-auth-label">Password</label><a href="{{ route('password.request') }}" class="gdh-auth-owner-reset">Gym owner? Reset password</a></div>
                        <div class="gdh-auth-password"><input type="password" :type="showPassword ? 'text' : 'password'" id="password" name="password" required autocomplete="current-password" class="gdh-auth-field" placeholder="Enter your password"><button type="button" @click="showPassword = !showPassword" :aria-pressed="showPassword" aria-controls="password" :aria-label="showPassword ? 'Hide password' : 'Show password'" class="gdh-auth-show"><span x-text="showPassword ? 'Hide' : 'Show'">Show</span></button></div>
                    </div>
                    <label class="gdh-auth-remember"><input type="checkbox" name="remember" @checked(old('remember'))><span>Keep me signed in</span></label>
                    <button type="submit" :disabled="submitting" :aria-busy="submitting" class="gdh-auth-submit"><span x-text="submitting ? 'Signing in…' : 'Sign in'">Sign in</span></button>
                </form>
                <p class="gdh-auth-foot">New to GymDeskHub? <a href="{{ route('register') }}">Create a gym account</a></p>
            </div>
            <div class="gdh-auth-copyright">{{ $platformSettings['footer_copyright'] ?? ('© ' . date('Y') . ' ' . ($platformSettings['app_name'] ?? 'GymDeskHub')) }}</div>
        </section>
    </main>
</x-guest-layout>
