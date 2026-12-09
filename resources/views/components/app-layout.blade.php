@props(['header' => null, 'title' => null, 'hideBottomNav' => false])
@include('layouts.app', ['header' => $header, 'title' => $title, 'hideBottomNav' => $hideBottomNav, 'slot' => $slot])

