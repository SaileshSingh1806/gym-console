@props(['name'])
<svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@switch($name)
@case('gym') <path d="M6 7v10M3 9v6M18 7v10M21 9v6M6 12h12M3 12H1m22 0h-2"/> @break
@case('layers') <path d="m12 3 10 5-10 5L2 8l10-5ZM2 12l10 5 10-5M2 16l10 5 10-5"/> @break
@case('building') <path d="M3 21h18M5 21V4h10v17M15 10h4v11M8 8h1m3 0h1M8 12h1m3 0h1M8 16h1m3 0h1"/> @break
@case('users') <circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M17 4a4 4 0 0 1 0 8m2 3a6 6 0 0 1 3 6"/> @break
@case('card') <rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/> @break
@case('scan') <path d="M3 8V3h5m8 0h5v5m0 8v5h-5m-8 0H3v-5"/> @break
@case('chart') <path d="M5 20v-7m7 7V8m7 12V3" stroke-width="3"/> @break
@endswitch
</svg>
