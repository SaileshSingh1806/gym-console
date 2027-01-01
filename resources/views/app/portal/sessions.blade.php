<x-app-layout header="Book a Session">
    <div class="member-portal mx-auto max-w-2xl space-y-4 pb-24 member-text-fg">
        <h1 class="text-2xl font-semibold">Train</h1><nav class="member-segment grid grid-cols-3 gap-1 rounded-xl member-bg-surface border member-border-line p-1"><a href="{{ route('app.portal',['tab'=>'workouts']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Workout</a><a href="{{ route('app.portal',['tab'=>'diets']) }}" class="min-h-11 flex items-center justify-center member-text-muted">Diet</a><a href="{{ route('app.portal.sessions') }}" aria-current="page" class="min-h-11 flex items-center justify-center rounded-lg member-bg-raised member-text-accent">Classes</a></nav>
        <h2 class="text-xl font-semibold">Classes</h2>
        @if(session('success'))<p role="status" class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ session('success') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-lg border border-red-500/30 p-3 text-sm text-red-300">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <nav class="member-segment grid grid-cols-2 gap-1 rounded-xl border member-border-line member-bg-surface p-1">
            @foreach(['discover'=>'Schedule','bookings'=>'My Bookings'] as $key=>$label)
                <a href="{{ route('app.portal.sessions',['view'=>$key]) }}" @if($sessionView===$key) aria-current="page" @endif class="rounded-lg p-3 text-center text-sm font-semibold {{ $sessionView===$key?'member-bg-brand member-text-on-brand':'member-text-muted' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <p id="session-live-message" role="status" aria-live="polite" class="text-sm member-text-muted" hidden></p>
        <div id="session-sync-warning" role="status" class="rounded-lg border member-border-line member-bg-surface p-3 text-sm member-text-muted" hidden>
            <p id="session-sync-text">Live availability could be out of date.</p>
            <button type="button" id="session-sync-retry" class="min-h-11 font-semibold member-text-accent">Refresh classes</button>
        </div>
        <div id="session-live-content" class="space-y-4">
            @include('app.portal.partials.session-content')
        </div>
    </div>
    <script>
        (() => {
            const content = document.getElementById('session-live-content');
            const message = document.getElementById('session-live-message');
            const warning = document.getElementById('session-sync-warning');
            const warningText = document.getElementById('session-sync-text');
            function setWarning(text = '') {
                warningText.textContent = text;
                warning.hidden = !text;
            }
            let refreshing = false;
            let submitting = false;
            let lastHtml = null;
            const announce = (text) => {
                message.textContent = text;
                message.hidden = !text;
            };
            async function refresh(force = false) {
                if (refreshing || (submitting && !force) || document.hidden || !navigator.onLine) return false;
                refreshing = true;
                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 15000);
                try {
                    const response = await fetch(window.location.href, {
                        cache: 'no-store', credentials: 'same-origin',
                        headers: {'X-Session-Content': '1'}, signal: controller.signal
                    });
                    if (response.redirected || [401, 403, 419].includes(response.status)) {
                        window.location.reload();
                        return false;
                    }
                    if (!response.ok || response.headers.get('X-Session-Content') !== '1') throw new Error();
                    const html = await response.text();
                    if (submitting && !force) return false;
                    if (html !== lastHtml) {
                        const focused = content.contains(document.activeElement) ? document.activeElement : null;
                        const focusKey = focused?.closest('[data-session-key]')?.dataset.sessionKey;
                        const focusTag = focused?.tagName;
                        const openDetails = new Set(Array.from(content.querySelectorAll('details[open]')).map(el => el.closest('[data-session-key]')?.dataset.sessionKey));
                        content.innerHTML = html;
                        content.querySelectorAll('details').forEach(el => {
                            if (openDetails.has(el.closest('[data-session-key]')?.dataset.sessionKey)) el.open = true;
                        });
                        if (focusKey && ['SUMMARY', 'BUTTON', 'A'].includes(focusTag)) {
                            const card = Array.from(content.querySelectorAll('[data-session-key]')).find(el => el.dataset.sessionKey === focusKey);
                            card?.querySelector(focusTag.toLowerCase())?.focus({preventScroll: true});
                        }
                        lastHtml = html;
                    }
                    setWarning();
                    return true;
                } catch (_) {
                    setWarning('Live availability may be out of date. Refresh classes to try again.');
                    return false;
                } finally {
                    clearTimeout(timer);
                    refreshing = false;
                }
            }
            content.addEventListener('submit', async (event) => {
                const form = event.target;
                if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') return;
                event.preventDefault();
                if (submitting) return;
                if (!navigator.onLine) { announce('You are offline. Reconnect before making a reservation.'); return; }
                submitting = true;
                const button = event.submitter || form.querySelector('button[type="submit"], button');
                const label = button?.textContent;
                if (button) { button.disabled = true; button.textContent = 'Please wait…'; }
                const controller = new AbortController();
                const timer = setTimeout(() => controller.abort(), 20000);
                try {
                    const response = await fetch(form.action, {
                        method: 'POST', credentials: 'same-origin', cache: 'no-store',
                        headers: {'Accept': 'application/json'}, body: new FormData(form), signal: controller.signal
                    });
                    if (response.redirected || [401, 403, 419].includes(response.status)) {
                        window.location.reload(); return;
                    }
                    const data = await response.json();
                    if (!response.ok) {
                        announce(Object.values(data.errors || {}).flat()[0] || data.message || 'Unable to update this reservation.');
                    } else {
                        announce(data.message || 'Reservation updated.');
                    }
                } catch (_) {
                    announce('Could not confirm the request. Check your current booking before trying again.');
                } finally {
                    clearTimeout(timer);
                    // An earlier poll can never overwrite the final server-authoritative state.
                    while (refreshing) await new Promise(resolve => setTimeout(resolve, 50));
                    lastHtml = null;
                    const synced = await refresh(true);
                    if (!synced) announce('Could not refresh bookings. Reconnect or reload before trying again.');
                    if (button) { button.disabled = !synced; button.textContent = label; }
                    submitting = false;
                }
            });
            setInterval(() => refresh(), 30000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
            document.getElementById('session-sync-retry').addEventListener('click', () => refresh());
            window.addEventListener('offline', () => setWarning('You are offline. Availability may be out of date.'));
            window.addEventListener('online', () => refresh());
            if (!navigator.onLine) setWarning('You are offline. Availability may be out of date.');
            window.addEventListener('pageshow', (event) => { if (event.persisted) refresh(true); });
        })();
    </script>
</x-app-layout>
