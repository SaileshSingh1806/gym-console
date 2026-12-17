@php $contactPhone = preg_replace('/[^0-9+]/', '', (string) ($tenant?->phone ?? '')); @endphp
@if(preg_match('/^\+?[0-9]{7,15}$/', $contactPhone))
    <div class="grid {{ str_starts_with($contactPhone, '+') ? 'grid-cols-2' : 'grid-cols-1' }} gap-2">
        <a class="min-h-12 flex items-center justify-center gap-2 rounded-xl border member-border-brand-30 member-bg-brand-10 member-text-accent px-3 py-3 text-sm font-semibold" href="tel:{{ $contactPhone }}">
            <svg aria-hidden="true" class="w-5 h-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3.1-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7l.6 3a2 2 0 0 1-.6 2.1L7.8 10a16 16 0 0 0 6 6l1.2-1.3a2 2 0 0 1 2.1-.6l3 .6a2 2 0 0 1 1.9 2.2Z"/></svg>
            Call gym
        </a>
        @if(str_starts_with($contactPhone, '+'))
            <a class="min-h-12 flex items-center justify-center gap-2 rounded-xl border member-border-line member-bg-raised member-text-fg px-3 py-3 text-sm font-semibold" href="https://wa.me/{{ ltrim($contactPhone, '+') }}" target="_blank" rel="noopener noreferrer">
                <svg aria-hidden="true" class="w-5 h-5 shrink-0 member-text-accent" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a9.5 9.5 0 0 1-14.1 8.3L3 21l1.2-3.9A9.5 9.5 0 1 1 21 11.5Z"/><path d="M8 8.5c0 3.7 3 6.5 6.5 7l1.5-1.7-2.4-1.1-1 1a7 7 0 0 1-2.6-2.6l1-1L9.8 7.6 8 8.5Z"/></svg>
                WhatsApp
            </a>
        @endif
    </div>
@else
    <p class="text-sm member-text-muted">Contact your gym front desk.</p>
@endif
