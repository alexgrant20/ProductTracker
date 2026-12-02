<nav {{ $attributes->class('flex flex-wrap gap-2')->merge(['aria-label' => 'Catalog']) }}>
    <x-chip :href="route('products', absolute: false)" :active="request()->routeIs('products')" wire:navigate>Products</x-chip>
    <x-chip :href="route('options', absolute: false)" :active="request()->routeIs('options')" wire:navigate>Option groups</x-chip>
</nav>
