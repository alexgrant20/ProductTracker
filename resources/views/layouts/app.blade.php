<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1E2A1C">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icon-192.png">
    <link rel="apple-touch-icon" href="/icon-192.png">
    <title>{{ ($title ?? null) ? $title.' · ' : '' }}GraciaBakeHouse</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-ink font-sans antialiased print:bg-white print:text-black">
@auth
    @php
        $nav = [
            ['route' => 'dashboard', 'label' => 'Dashboard', 'short' => 'Home', 'icon' => 'dashboard', 'match' => ['dashboard']],
            ['route' => 'cashier', 'label' => 'Cashier', 'short' => 'Cashier', 'icon' => 'cashier', 'match' => ['cashier']],
            ['route' => 'pre-orders', 'label' => 'Pre-orders', 'short' => 'Orders', 'icon' => 'pre-orders', 'match' => ['pre-orders', 'pre-orders.*']],
            ['route' => 'sales', 'label' => 'History', 'short' => 'History', 'icon' => 'history', 'match' => ['sales', 'sales.*']],
            ['route' => 'customers', 'label' => 'Customers', 'short' => 'Customers', 'icon' => 'customers', 'match' => ['customers', 'customers.*']],
            ['route' => 'products', 'label' => 'Products', 'short' => 'Products', 'icon' => 'products', 'match' => ['products', 'options']],
        ];

        foreach ($nav as $index => $item) {
            $active = request()->routeIs(...$item['match']);
            $nav[$index]['link'] = new \Illuminate\View\ComponentAttributeBag([
                'href' => route($item['route'], absolute: false),
                'wire:navigate' => true,
                'aria-current' => $active ? 'page' : null,
                'class' => $active ? 'bg-leaf text-ink' : 'text-panel',
            ]);
        }
    @endphp

    <aside class="fixed inset-y-3.5 left-3.5 z-20 hidden w-16 flex-col items-center overflow-y-auto rounded-[18px] bg-ink p-2.5 md:flex print:hidden">
        <div class="mb-4 grid size-10 shrink-0 place-items-center rounded-xl bg-leaf font-extrabold text-ink" aria-label="GraciaBakeHouse">G</div>
        <nav class="flex flex-1 flex-col gap-1.5" aria-label="Main navigation">
            @foreach ($nav as $item)
                <a aria-label="{{ $item['label'] }}" title="{{ $item['label'] }}"
                   {{ $item['link']->class(['grid size-10 place-items-center whitespace-nowrap rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-leaf focus-visible:ring-offset-2 focus-visible:ring-offset-ink', 'hover:bg-panel/10' => $item['link']->get('aria-current') === null]) }}>
                    <x-icon :name="$item['icon']" class="size-5" />
                </a>
            @endforeach
        </nav>
        <form method="POST" action="{{ route('logout', absolute: false) }}" class="mt-3">
            @csrf
            <button type="submit" aria-label="Sign out" title="Sign out" class="grid size-10 place-items-center rounded-xl text-panel hover:bg-panel/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-leaf">
                <x-icon name="logout" class="size-5" />
            </button>
        </form>
    </aside>
@endauth

<main class="p-3.5 @auth md:pl-[92px] pb-28 md:pb-3.5 @endauth print:p-0">
    {{ $slot }}
</main>

@auth
    <nav x-data="{ more: false }" aria-label="Main navigation" class="fixed inset-x-3 bottom-3 z-20 grid grid-cols-5 gap-1 rounded-[20px] bg-ink px-1.5 pt-1.5 pb-[env(safe-area-inset-bottom)] md:hidden print:hidden">
        @foreach (array_slice($nav, 0, 4) as $item)
            <a {{ $item['link']->class('mb-1.5 flex flex-col items-center justify-center gap-1 rounded-xl py-2 text-xs font-extrabold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-leaf') }}>
                <x-icon :name="$item['icon']" class="size-5" />
                {{ $item['short'] }}
            </a>
        @endforeach
        <button type="button" x-on:click="more = true" :aria-expanded="more" aria-controls="mobile-more"
                class="mb-1.5 flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl py-2 text-xs font-extrabold text-panel focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-leaf">
            <x-icon name="more" class="size-5" />
            More
        </button>
        <template x-if="more">
            <div class="fixed inset-0 flex items-end bg-ink/40" x-on:click.self="more = false" x-on:keydown.escape.window="more = false">
                <div id="mobile-more" role="dialog" aria-modal="true" aria-label="More navigation" x-trap.inert.noscroll="more" class="w-full space-y-2 rounded-t-[26px] bg-surface p-4 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-[0_-10px_30px_rgba(30,42,28,.18)]">
                    <div class="mx-auto mb-3 h-1 w-9 rounded-full bg-line"></div>
                    @foreach (array_slice($nav, 4) as $item)
                        <x-button :href="route($item['route'], absolute: false)" wire:navigate x-on:click="more = false" :icon="$item['icon']" class="w-full justify-start">{{ $item['label'] }}</x-button>
                    @endforeach
                    <form method="POST" action="{{ route('logout', absolute: false) }}">
                        @csrf
                        <x-button type="submit" icon="logout" class="w-full justify-start">Sign out</x-button>
                    </form>
                    <x-button variant="ghost" class="w-full" x-on:click="more = false">Close</x-button>
                </div>
            </div>
        </template>
    </nav>
@endauth
</body>
</html>
