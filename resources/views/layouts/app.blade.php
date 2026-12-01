<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#059669">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icon-192.png">
    <link rel="apple-touch-icon" href="/icon-192.png">
    <title>{{ ($title ?? null) ? $title.' · ' : '' }}GraciaBakeHouse</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 font-sans text-slate-800 antialiased">
@auth
    @php
        $nav = [
            [route('dashboard', absolute: false), 'Dashboard', 'M3 13h4v8H3zm7-6h4v14h-4zm7-4h4v18h-4z'],
            [route('cashier', absolute: false), 'Cashier', 'M3 3h2l2.4 12.2a2 2 0 0 0 2 1.8h7.7a2 2 0 0 0 2-1.6L21 8H6M9 21h.01M18 21h.01'],
            [route('pre-orders', absolute: false), 'Pre-orders', 'M5 5h14v15H5zM5 9h14M8 3v4m8-4v4'],
            [route('sales', absolute: false), 'History', 'M9 5h10M9 12h10M9 19h10M5 5h.01M5 12h.01M5 19h.01'],
            [route('customers', absolute: false), 'Customers', 'M16 8a4 4 0 1 0-8 0 4 4 0 0 0 8 0ZM4 21v-2a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4v2'],
            [route('products', absolute: false), 'Products', 'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8'],
        ];
    @endphp

    {{-- desktop sidebar --}}
    <aside class="fixed inset-y-0 left-0 hidden w-56 flex-col border-r border-slate-200 bg-white p-4 md:flex print:hidden">
        <div class="mb-6 px-2 text-lg font-bold text-emerald-700">GraciaBakeHouse</div>
        <nav class="flex flex-1 flex-col gap-1">
            @foreach ($nav as [$href, $label, $icon])
                <a href="{{ $href }}" wire:navigate wire:current.exact="bg-emerald-50 text-emerald-700"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <form method="POST" action="{{ route('logout', absolute: false) }}">
            @csrf
            <button class="w-full rounded-lg px-3 py-2 text-left text-sm text-slate-500 hover:bg-slate-50">Sign out</button>
        </form>
    </aside>

    {{-- mobile top bar --}}
    <header class="sticky top-0 z-20 flex items-center justify-between border-b border-slate-200 bg-white/90 px-4 py-3 backdrop-blur md:hidden print:hidden">
        <span class="font-bold text-emerald-700">GraciaBakeHouse</span>
    </header>
@endauth

<main class="@auth md:pl-56 pb-24 md:pb-8 @endauth print:p-0">
    <div class="mx-auto max-w-6xl p-4 md:p-8 print:p-0">
        {{ $slot }}
    </div>
</main>

@auth
    {{-- mobile bottom nav --}}
    <nav x-data="{ more: false }" class="fixed inset-x-0 bottom-0 z-20 grid grid-cols-5 border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden print:hidden">
        @foreach (array_slice($nav, 0, 4) as [$href, $label, $icon])
            <a href="{{ $href }}" wire:navigate wire:current.exact="text-emerald-700"
               class="flex flex-col items-center gap-0.5 py-2 text-xs text-slate-500">
                <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                {{ $label }}
            </a>
        @endforeach
        <button type="button" x-on:click="more = true" :aria-expanded="more" aria-controls="mobile-more"
                class="flex flex-col items-center gap-0.5 py-2 text-xs text-slate-500">
            <svg class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M5 12h.01M12 12h.01M19 12h.01"/></svg>
            More
        </button>
        <template x-if="more">
            <div class="fixed inset-0 flex items-end bg-slate-900/40" x-on:click.self="more = false" x-on:keydown.escape.window="more = false">
                <div id="mobile-more" role="dialog" aria-modal="true" aria-label="More navigation" x-trap.inert.noscroll="more" class="w-full space-y-1 rounded-t-2xl bg-white p-4 pb-6">
                    @foreach (array_slice($nav, 4) as [$href, $label])
                        <a href="{{ $href }}" wire:navigate x-on:click="more = false" class="btn w-full justify-start">{{ $label }}</a>
                    @endforeach
                    <form method="POST" action="{{ route('logout', absolute: false) }}">
                        @csrf
                        <button class="btn w-full justify-start text-slate-600">Sign out</button>
                    </form>
                    <button class="btn w-full border border-slate-200" x-on:click="more = false">Close</button>
                </div>
            </div>
        </template>
    </nav>
@endauth
</body>
</html>
