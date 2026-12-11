@props([
    'photo' => null,
    'name' => '',
    'initials' => '',
    'size' => 48,
])
@php
    $size = (int) $size;
    $fontSize = $size >= 56 ? 18 : ($size >= 44 ? 15 : 13);
    $label = trim((string) $initials) !== '' ? $initials : mb_strtoupper(mb_substr(trim((string) $name), 0, 2));
@endphp
<span x-data="{ failed: false }"
      {{ $attributes->class(['relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full border border-[#26282D] bg-[#0D0E10] font-semibold text-neutral-300']) }}
      style="width: {{ $size }}px; height: {{ $size }}px; font-size: {{ $fontSize }}px;">
    @if($photo)
        <img src="{{ $photo }}"
             alt="{{ $name }}"
             width="{{ $size }}"
             height="{{ $size }}"
             loading="lazy"
             decoding="async"
             x-show="!failed"
             @error="failed = true"
             class="h-full w-full object-cover">
        <span x-show="failed" x-cloak aria-hidden="true">{{ $label }}</span>
    @else
        <span aria-hidden="true">{{ $label }}</span>
    @endif
</span>
