<nav class="flex flex-wrap gap-2" aria-label="Catalog">
    <a href="{{ route('products', absolute: false) }}" wire:navigate @class(['chip', 'chip-on' => request()->routeIs('products')])>Products</a>
    <a href="{{ route('options', absolute: false) }}" wire:navigate @class(['chip', 'chip-on' => request()->routeIs('options')])>Option groups</a>
</nav>
