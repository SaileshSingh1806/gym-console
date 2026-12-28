<x-app-layout header="Inactive members">
    <div class="space-y-5 text-fg">
        <h1 class="text-xl font-semibold">Inactive members · {{ $members->total() }}</h1>
        <p class="text-sm text-fg-muted">Active memberships with no check-in for at least {{ $days }} days. New plans enter the list after {{ $days }} days.</p>
        <form class="flex flex-wrap gap-2 text-sm">
            <select name="days" class="rounded-lg bg-raised border-line" aria-label="Inactivity threshold">
                @foreach([7,15,30] as $period)
                    <option value="{{ $period }}" @selected($days===$period)>{{ $period }}+ days</option>
                @endforeach
            </select>
            <input class="bg-raised rounded-lg border-line max-w-full" placeholder="Name, mobile or ID" name="search" value="{{ request('search') }}">
            <button class="bg-amber-500 text-slate-950 font-semibold rounded-lg px-4 py-2">Apply</button>
        </form>
        <section class="rounded-xl border border-line bg-surface divide-y divide-line">
            @forelse($members as $person)
                @php
                    $since = max($person->last_visit ?? '',$person->active_since);
                    $gap = (int) \Carbon\Carbon::parse($since,$today->timezone)->diffInDays($today);
                @endphp
                <div class="flex flex-wrap justify-between gap-3 items-center p-4 text-sm">
                    <a href="{{ route('app.members.show',$person->id) }}" class="font-semibold hover:underline">{{ $person->full_name }} · {{ $person->member_code }}</a>
                    <div class="text-fg-muted">{{ $person->last_visit ? 'Last visit '.\Carbon\Carbon::parse($person->last_visit)->format('d M Y') : 'No check-in recorded' }} · {{ $gap }} days inactive</div>
                    <a class="underline" href="tel:{{ preg_replace('/[^0-9+]/','',$person->phone) }}">{{ $person->phone }}</a>
                </div>
            @empty
                <p class="p-5 text-sm text-fg-muted">No members match this filter.</p>
            @endforelse
        </section>
        {{ $members->links() }}
    </div>
</x-app-layout>
