<x-guest-layout :hide-nav="true" :hide-footer="true" :noindex="true" title="Reset owner password — {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}">
    <main class="min-h-screen bg-[#f5f5f3] text-[#151618] flex items-center justify-center p-5" style="font-family:'Plus Jakarta Sans',system-ui,sans-serif;color-scheme:light">
        <section class="w-full max-w-md rounded-2xl border border-black/10 bg-white p-7 sm:p-9 shadow-xl shadow-black/5">
            <a href="{{ route('login') }}"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="GymDeskHub" class="h-8 w-auto mb-10"></a>
            <p class="text-xs font-bold uppercase tracking-widest text-amber-700">Gym owners only</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">Reset your password</h1>
            <p class="mt-3 text-sm leading-6 text-gray-600">Enter the email registered with your gym owner account. We’ll send a secure reset link if it matches.</p>
            @if (session('status'))<div class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800" role="status">{{ session('status') }}</div>@endif
            @if ($errors->any())<div class="mt-5 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('password.email') }}" class="mt-7 space-y-5">@csrf
                <div><label for="email" class="mb-2 block text-sm font-semibold">Owner email</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" class="block min-h-12 w-full rounded-lg border border-gray-300 bg-white px-3.5 text-base text-gray-950 focus:border-amber-600 focus:outline-none focus:ring-4 focus:ring-amber-100" placeholder="owner@example.com"></div>
                <button class="min-h-12 w-full rounded-lg bg-[#17191b] px-4 text-sm font-bold text-white hover:bg-[#292c30]">Send reset link</button>
            </form>
            <a href="{{ route('login') }}" class="mt-6 inline-block text-sm font-semibold text-gray-700 hover:text-black">← Back to sign in</a>
        </section>
    </main>
</x-guest-layout>
