@props(['name'])

@php
    $paths = [
        'dashboard' => 'M3 13h4v8H3zm7-6h4v14h-4zm7-4h4v18h-4z',
        'cashier' => 'M3 3h2l2.4 12.2a2 2 0 0 0 2 1.8h7.7a2 2 0 0 0 2-1.6L21 8H6M9 21h.01M18 21h.01',
        'pre-orders' => 'M5 5h14v15H5zM5 9h14M8 3v4m8-4v4',
        'history' => 'M9 5h10M9 12h10M9 19h10M5 5h.01M5 12h.01M5 19h.01',
        'customers' => 'M16 8a4 4 0 1 0-8 0 4 4 0 0 0 8 0ZM4 21v-2a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4v2',
        'products' => 'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
        'more' => 'M5 12h.01M12 12h.01M19 12h.01',
        'search' => 'M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0m2 9-4-4',
        'bread' => 'M5 11a4 4 0 0 1 2-7.5h10A4 4 0 0 1 19 11v8a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1zM9 8v1m3-1v1m3-1v1',
        'cake' => 'M4 21h16v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2zM4 16c2 1.3 4 1.3 6 0s4-1.3 6 0 3 1 4 .5M12 11V7m0-3v.01',
        'cup' => 'M5 8h12v6a5 5 0 0 1-5 5h-2a5 5 0 0 1-5-5zM17 10h1.5a2.5 2.5 0 0 1 0 5H17M9 2v3m4-3v3',
        'wallet' => 'M3 7a2 2 0 0 1 2-2h13v4M3 7v11a2 2 0 0 0 2 2h15V9H5a2 2 0 0 1-2-2zM16 14h.01',
        'clock' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v5l3 2',
        'bag' => 'M6 8h12l-1 12H7zM9 8V6a3 3 0 0 1 6 0v2',
        'plus' => 'M12 5v14M5 12h14',
        'minus' => 'M5 12h14',
        'close' => 'm6 6 12 12M18 6 6 18',
        'logout' => 'M10 4H4v16h6m4-12 4 4-4 4m4-4H9',
    ];
    $path = $paths[$name] ?? throw new \InvalidArgumentException("Unknown icon: {$name}");
@endphp

<svg {{ $attributes->merge(['aria-hidden' => 'true', 'viewBox' => '0 0 24 24', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => '1.8', 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round']) }}>
    <path d="{{ $path }}"/>
</svg>
