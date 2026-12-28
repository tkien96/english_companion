@props(['name'])
@php
    $paths = [
        'home' => 'M3 10.5 12 3l9 7.5V21H3z M9 21v-7h6v7',
        'road' => 'M4 20V4m0 3h12l3 3-3 3H4m0 4h8',
        'library' => 'M4 4h4v16H4z M11 4h4v16h-4z M18 5l3-1 3 15-3 1z',
        'chat' => 'M21 4H3v13h5l4 4v-4h9z M7 9h10m-10 4h7',
        'word' => 'M4 19 11 5l7 14m-11-5h8m3-5h4m-2-2v4',
        'review' => 'M4 11a8 8 0 1 1 2 6M4 5v6h6m2-4v5l3 2',
        'chart' => 'M4 4v16h16M8 16v-4m4 4V8m4 8V5',
        'settings' => 'M4 6h16M4 12h16M4 18h16M8 4v4m8 2v4m-6 2v4',
        'studio' => 'M4 5h16v14H4zM8 9h8m-8 4h5m-5 3h3',
        'audio' => 'M3 12v0m4-4v8m5-12v16m5-12v8m4-4v0',
        'theme' => 'M20.7 14.3A9 9 0 0 1 9.7 3.3a9 9 0 1 0 11 11z',
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'queue' => 'M4 6h16M4 11h16M4 16h9m3-1 4 3-4 3z',
        'previous' => 'M7 5v14m11-14-9 7 9 7z',
        'next' => 'M17 5v14M6 5l9 7-9 7z',
        'play' => 'M8 5v14l11-7z',
        'pause' => 'M7 5h3v14H7zM14 5h3v14h-3z',
        'back' => 'M4 11a8 8 0 1 1 2 7M4 5v6h6',
        'forward' => 'M20 11a8 8 0 1 0-2 7m2-13v6h-6',
    ];
@endphp
<svg {{ $attributes->class('ui-icon') }} width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    <path d="{{ $paths[$name] ?? $paths['audio'] }}"/>
</svg>

