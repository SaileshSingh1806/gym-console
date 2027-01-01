<x-app-layout header="Notifications">
    <div class="m-inbox member-text-fg max-w-2xl mx-auto px-4 py-5 space-y-5" x-data="{settings:false}">
        <div class="flex items-center justify-between">
            <a href="{{ route('app.portal') }}" class="member-text-muted py-3">‹ Home</a>
            <button type="button" class="member-text-accent py-3" @click="settings=!settings" x-text="settings ? 'Done' : 'Settings'">Settings</button>
        </div>
        <h1 class="text-3xl font-bold tracking-tight">Notifications</h1>
        @if(session('saved'))<p role="status">{{ session('saved') }}</p>@endif
        <section x-show="settings" x-cloak class="space-y-4">
            <h2 class="text-lg font-semibold">Push on this device</h2>
            @if($public)
                <button id="push-enable" class="member-bg-brand member-text-on-brand rounded-xl px-4 py-3">Enable push</button>
                <button id="push-disable" class="member-bg-surface rounded-xl px-4 py-3">Disable push</button>
                <p class="text-sm member-text-muted" role="status" id="push-status">On iPhone, add this app to your Home Screen and open it there first.</p>
            @else
                <p class="member-text-muted">Push is unavailable. You can still receive updates here.</p>
            @endif
            <form method="POST" action="{{ route('member.alerts.save') }}">
                @csrf
                <input type="hidden" name="action" value="preferences">
                @foreach(\App\Services\MemberAlerts::TYPES as $key=>$label)
                    <label class="flex justify-between py-4 border-b member-border-line">{{ $label }}
                        <input type="checkbox" name="enabled[]" value="{{ $key }}" @checked(!in_array($key,$disabled,true))>
                    </label>
                @endforeach
                <button class="w-full rounded-xl member-bg-brand member-text-on-brand font-semibold p-3 mt-4">Save preferences</button>
            </form>
        </section>
        <section x-show="!settings">
            <div class="flex items-center gap-3 text-sm font-semibold">
                <a href="{{ route('member.alerts') }}" class="px-3 py-2 rounded-full {{ !request()->boolean('unread') ? 'member-bg-brand member-text-on-brand':'member-bg-raised' }}">All</a>
                <a href="{{ route('member.alerts',['unread'=>1]) }}" class="px-3 py-2 rounded-full {{ request()->boolean('unread') ? 'member-bg-brand member-text-on-brand':'member-bg-raised' }}">Unread ({{ $unread }})</a>
                @if($unread)
                    <form method="POST" action="{{ route('member.alerts.save') }}" class="ml-auto">
                        @csrf
                        <button name="action" value="read" class="member-text-accent min-h-11">Mark all as read</button>
                    </form>
                @endif
            </div>
            @php $lastGroup = null; @endphp
            @forelse($items as $item)
                @php
                    $date = \Illuminate\Support\Carbon::parse($item->created_at)->timezone($zone);
                    $group = $date->isToday() ? 'Today' : ($date->isYesterday() ? 'Yesterday' : 'Earlier');
                @endphp
                @if($lastGroup !== $group)
                    <h2 class="mt-6 uppercase text-xs tracking-wider member-text-muted font-semibold">{{ $group }}</h2>
                    @php $lastGroup = $group; @endphp
                @endif
                @if($item->broadcast_id)
                    <a class="block py-3" href="{{ route('member.alerts',['open'=>$item->id]) }}">
                        <div class="flex items-center gap-2 text-xs member-text-muted mb-2">
                            @if(!$item->read_at && !$selected)
                                <span class="w-2 h-2 rounded-full member-bg-brand"></span> Unread ·
                            @endif
                            <time>{{ $date->format('d M · g:i A') }}</time>
                        </div>
                        @include('app.alerts.card', [
                            'live'=>false, 'gymName'=>$tenant->name, 'announcement'=>$item,
                            'attachment'=>$images->get($item->broadcast_id),
                        ])
                    </a>
                    @continue
                @endif
                <a class="flex gap-3 py-4 border-b member-border-line" href="{{ route('member.alerts',['open'=>$item->id]) }}">
                    <span class="w-10 h-10 shrink-0 member-bg-raised rounded-full flex items-center justify-center relative">
                        <svg width="21" height="21" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.7" aria-hidden="true">
                            <path d="{{ match ($item->category) {
                                'pt'=>'M3 5h18v16H3zM3 10h18M8 2v6m8-6v6',
                                'payment','membership'=>'M2 5h20v14H2zM2 10h20M6 15h5',
                                'measurement'=>'M5 21V10m7 11V3m7 18V7',
                                'workout'=>'M2 10v4m3-8v12m0-6h14m0-6v12m3-8v4',
                                'diet'=>'M3 11h18a9 9 0 0 1-18 0M14 11l6-9',
                                default=>'M4 8h6l10-5v18l-10-5H4zM7 16l2 6',
                            } }}"/>
                        </svg>
                        @if(!$item->read_at && !$selected)<span class="absolute right-0 top-0 w-2 h-2 rounded-full member-bg-brand"></span>@endif
                    </span>
                    <div class="flex-1 min-w-0 break-words">
                        <time class="float-right text-xs member-text-muted ml-2">{{ $date->format($group==='Today'?'g:i A':'d M') }}</time>
                        <strong>{{ $item->title }}</strong>
                        <p class="text-sm member-text-muted mt-1">{{ $item->body }}</p>
                    </div>
                </a>
            @empty
                <p class="text-center py-12 member-text-muted">{{ request()->boolean('unread') ? 'You’re all caught up.' : 'No notifications yet.' }}</p>
            @endforelse
            {{ $items->links() }}
        </section>
    </div>
    @if($public)
    <script>
    (() => {
        const status = document.getElementById('push-status');
        const enable = document.getElementById('push-enable'), disable = document.getElementById('push-disable');
        if (!('PushManager' in window && 'Notification' in window && 'serviceWorker' in navigator)) {
            status.textContent = 'Push is unavailable in this browser. On iPhone, open the app from your Home Screen.';
            enable.disabled = disable.disabled = true;
            return;
        }
        const sync = async (action, sub) => {
            const response = await fetch(@js(route('member.alerts.save')), {
                method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@js(csrf_token())},
                body:JSON.stringify({action,...sub.toJSON()})
            });
            if (response.status !== 204) throw Error('Registration failed');
        };
        async function update(on) {
            enable.disabled = disable.disabled = true;
            try {
                if (on && await Notification.requestPermission() !== 'granted') {
                    status.textContent = 'Allow notifications in your browser settings to enable push.';
                    return;
                }
                await navigator.serviceWorker.register('/pwa-worker.js',{scope:'/'});
                const registration = await navigator.serviceWorker.ready;
                let sub = await registration.pushManager.getSubscription();
                if (on) {
                    const key = @js($public);
                    const bytes = Uint8Array.from(atob(key.replace(/-/g,'+').replace(/_/g,'/').padEnd(Math.ceil(key.length/4)*4,'=')), c => c.charCodeAt(0));
                    if (sub && String(new Uint8Array(sub.options.applicationServerKey)) !== String(bytes)) {
                        await sub.unsubscribe();
                        sub = null;
                    }
                    sub ||= await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:bytes});
                    await sync('enable',sub);
                } else if (sub) {
                    await sync('disable',sub);
                    await sub.unsubscribe();
                }
                status.textContent = on ? 'Push enabled on this device.' : 'Push disabled on this device.';
            } catch {
                status.textContent = 'Could not change push settings. Refresh and try again.';
            } finally {
                enable.disabled = disable.disabled = false;
            }
        }
        enable.onclick = () => update(true);
        disable.onclick = () => update(false);
    })();
    </script>
    @endif
</x-app-layout>
