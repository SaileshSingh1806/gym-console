@php
    $zone = ($tenant ?? auth()->user()->tenant)?->timezone ?: config('app.timezone');
    $first = $prospect->enquired_at?->copy()->tz($zone);
    $joined = $prospect->journey->joined;
    $days = $first ? (int)$first->copy()->startOfDay()->diffInDays(\Carbon\Carbon::parse($joined?->toDateString() ?? 'today',$zone)) : null;
@endphp
<div class="text-xs space-y-1 whitespace-nowrap">
    <a class="font-semibold underline" href="{{ route('crm.history',$prospect->id) }}">History · {{ $first?->format('d M Y, g:i A') }}</a>
    @if($prospect->last_contact_at)
        <div>Last contact {{ $prospect->last_contact_at->copy()->tz($zone)->format('d M, g:i A') }}</div>
    @endif
    @if($joined)
        <div>Joined {{ $joined->format('d M Y') }} · {{ $days >= 0 ? $days.' days' : 'Check dates' }}</div>
        <div>First payment {{ $prospect->journey->receipts->first()?->payment_date?->format('d M Y') ?? '—' }}</div>
        @if($prospect->journey->settled)
            <div>Paid in full {{ $prospect->journey->settled->format('d M Y') }}</div>
        @endif
    @elseif($prospect->status !== 'LOST')
        <div>{{ $days }} days open · {{ $prospect->acquisition['priority'] ?? '' }}</div>
    @endif
    @if($prospect->referrer)
        <div>From {{ $prospect->referrer->full_name }} · {{ $prospect->referrer->member_code }}</div>
    @endif
</div>
