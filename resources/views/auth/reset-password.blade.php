<x-guest-layout :hide-nav="true" :hide-footer="true" :noindex="true" title="Choose a new password — {{ $platformSettings['app_name'] ?? 'GymDeskHub' }}">
    <main class="min-h-screen bg-[#f5f5f3] text-[#151618] flex items-center justify-center p-5" style="font-family:'Plus Jakarta Sans',system-ui,sans-serif;color-scheme:light">
        <section class="w-full max-w-md rounded-2xl border border-black/10 bg-white p-7 sm:p-9 shadow-xl shadow-black/5">
            <a href="{{ route('login') }}"><img src="{{ asset('images/gymdeskhub-official-dark.svg') }}" alt="GymDeskHub" class="h-8 w-auto mb-10"></a>
            <p class="text-xs font-bold uppercase tracking-widest text-amber-700">Gym owner account</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">Choose a new password</h1>
            <p class="mt-3 text-sm leading-6 text-gray-600">Use at least 8 characters and keep it different from passwords you use elsewhere.</p>
            @if ($errors->any())<div class="mt-5 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('password.update') }}" class="mt-7 space-y-5">@csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div><label for="email" class="mb-2 block text-sm font-semibold">Owner email</label><input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email" class="block min-h-12 w-full rounded-lg border border-gray-300 bg-white px-3.5 text-base text-gray-950 focus:border-amber-600 focus:outline-none focus:ring-4 focus:ring-amber-100"></div>
                <div><label for="password" class="mb-2 block text-sm font-semibold">New password</label><input id="password" name="password" type="password" required autocomplete="new-password" class="block min-h-12 w-full rounded-lg border border-gray-300 bg-white px-3.5 text-base text-gray-950 focus:border-amber-600 focus:outline-none focus:ring-4 focus:ring-amber-100"></div>
                <div><label for="password_confirmation" class="mb-2 block text-sm font-semibold">Confirm new password</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="block min-h-12 w-full rounded-lg border border-gray-300 bg-white px-3.5 text-base text-gray-950 focus:border-amber-600 focus:outline-none focus:ring-4 focus:ring-amber-100"></div>
                <button class="min-h-12 w-full rounded-lg bg-[#17191b] px-4 text-sm font-bold text-white hover:bg-[#292c30]">Reset password</button>
            </form>
        </section>
    </main>
</x-guest-layout>
