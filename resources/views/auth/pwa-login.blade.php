<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="#0D0E10">
    <link rel="manifest" href="{{ $manifest }}">
    <link rel="icon" href="{{ $icon }}">
    <link rel="apple-touch-icon" href="{{ $icon }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <x-pwa-startup-images :tenant="$tenant" :role="$role" :version="substr(hash('sha256', json_encode(['static-icon-v4', $tenant->logo_url, $tenant->settings['pwa_icon_path'] ?? null, $tenant->updated_at?->timestamp])), 0, 20)" />
    <meta name="apple-mobile-web-app-title" content="{{ $name }}">
    <title>{{ $name }} — {{ ucfirst($role) }} sign in</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <style>html,body{margin:0;background:#0D0E10}body{min-height:100vh}</style>
    @include('auth.partials.styles')
</head>
<body>
<main class="gdh-auth center">
    <div class="gdh-auth-stage">
        <section class="gdh-auth-card">
            <header class="gdh-auth-id">
                <div class="gdh-auth-logo"><img src="{{ $logo }}" alt="{{ $name }}"></div>
                <span class="gdh-auth-role">
                    @if($role === 'member')
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                    @else
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.5 6.5v11M17.5 6.5v11M3 9.5v5M21 9.5v5M6.5 12h11"/></svg>
                    @endif
                    {{ ucfirst($role) }} app
                </span>
                <h1>{{ $name }}</h1>
                <p class="gdh-auth-lead">{{ $role === 'member' ? 'Sign in to see your plan, attendance and workouts.' : 'Sign in to manage your sessions and members.' }}</p>
            </header>

            @if($errors->any())
                <div class="gdh-auth-msg error" role="alert"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span>{{ $errors->first() }}</span></div>
            @endif

            <form method="POST" action="{{ route('pwa.login.post', [$tenant->slug, $role]) }}" class="gdh-auth-form" id="login-form">
                @csrf
                <div>
                    <div class="gdh-auth-label-row"><label for="email" class="gdh-auth-label">{{ $role === 'member' ? 'Email, mobile or member ID' : 'Email or mobile number' }}</label></div>
                    <input id="email" name="email" type="text" required autocomplete="username" autocapitalize="none" spellcheck="false" value="{{ old('email') }}" class="gdh-auth-field" placeholder="{{ $role === 'member' ? 'Email, mobile or member ID' : 'Email or mobile number' }}">
                </div>
                <div>
                    <div class="gdh-auth-label-row"><label for="password" class="gdh-auth-label">Password</label></div>
                    <div class="gdh-auth-password">
                        <input id="password" name="password" type="password" required autocomplete="current-password" class="gdh-auth-field" placeholder="Enter your password">
                        <button type="button" id="toggle-password" class="gdh-auth-show" aria-controls="password" aria-pressed="false">Show</button>
                    </div>
                </div>
                <label class="gdh-auth-check"><input name="remember" type="checkbox" value="1"> Keep me signed in</label>
                <button type="submit" id="submit-btn" class="gdh-auth-btn">Sign in</button>
            </form>

            <p class="gdh-auth-help">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
                <span>Forgot your password? Ask your gym reception to reset it. They can send you a new one in a few seconds.</span>
            </p>
        </section>
        <div class="gdh-auth-powered">Powered by {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}</div>
    </div>
</main>
<script>
    const toggle=document.getElementById('toggle-password');
    toggle.addEventListener('click',()=>{const input=document.getElementById('password');const show=input.type==='password';input.type=show?'text':'password';toggle.textContent=show?'Hide':'Show';toggle.setAttribute('aria-pressed',String(show));});
    document.getElementById('login-form').addEventListener('submit',()=>{const b=document.getElementById('submit-btn');setTimeout(()=>{b.disabled=true;b.textContent='Signing in…';},0);});
    window.addEventListener('pageshow',e=>{if(e.persisted){const b=document.getElementById('submit-btn');b.disabled=false;b.textContent='Sign in';}});
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/pwa-worker.js', {scope:'/app/', updateViaCache:'none'}).catch(console.warn);
    }
</script>
</body>
</html>
